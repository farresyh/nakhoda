<?php

namespace App\Http\Controllers;

use App\Models\ClientRecord;
use App\Services\ClientImportMatches;
use App\Services\ClientRecordDirectory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * docs/adr.md ADR-077 — Client Tracker, generic for every org (not
 * module-gated). Agent+leader accessible via the bare route group — #2's
 * visibility split is enforced inside each method, same pattern as
 * SupportTicketController (ADR-070 #1):
 *
 * - index(): agent sees own records only; leader sees the whole org, eager
 *   loaded with the owner so the leader-only Owner column can render.
 * - store(): anyone can create their own record (created_by = the caller).
 * - import(): bulk CSV-driven insert, same ownership semantics as store()
 *   — every imported row gets created_by = the caller. Duplicate handling
 *   is keyed on ic_number against records the caller owns (leader cannot
 *   overwrite an agent's row — ADR-077 #2); three modes: create_all,
 *   skip_duplicates, overwrite. Invalid rows are skipped and reported,
 *   never block the valid ones (ADR-083).
 * - update()/destroy(): owner-only — a leader is NOT the owner of an
 *   agent's record, so those 403 even though the leader can read them
 *   (view-only, enforced server-side, not just hidden in the UI).
 *
 * Route-model binding is already org-confined by OrganizationScope — a
 * record belonging to another organization 404s before these methods run.
 */
class ClientRecordController extends Controller
{
    public function index(Request $request, ClientRecordDirectory $directory)
    {
        // An older API ignores the opt-in and the namespaced filters, so a
        // newer frontend can page that complete legacy response locally.
        if (! $request->has('directory')) {
            $filters = array_filter($request->only('search', 'policy_status', 'payment_status'), is_string(...));

            return response()->json($directory->legacy($request->user(), $filters));
        }

        $input = $request->validate([
            'directory' => ['required', 'in:1'],
            'filter' => ['nullable', 'array:search,policy_status,payment_status'],
            'filter.search' => ['nullable', 'string', 'max:120'],
            'filter.policy_status' => ['nullable', Rule::in(['inforce', 'lapsed', 'pending'])],
            'filter.payment_status' => ['nullable', Rule::in(['done', 'pending'])],
            'sort' => ['nullable', Rule::in(ClientRecordDirectory::SORT_FIELDS)],
            'direction' => ['nullable', 'in:asc,desc'],
            'page' => ['nullable', 'integer', 'between:1,100000'],
            'per_page' => ['nullable', 'integer', Rule::in(ClientRecordDirectory::PAGE_SIZES)],
        ]);

        return response()->json($directory->page(
            $request->user(),
            $input['filter'] ?? [],
            $input['sort'] ?? 'date',
            $input['direction'] ?? 'desc',
            (int) ($input['page'] ?? 1),
            (int) ($input['per_page'] ?? 10),
        ));
    }

    public function previewImport(Request $request, ClientImportMatches $matches)
    {
        $input = $request->validate([
            'ic_numbers' => ['required', 'array', 'min:1', 'max:'.ClientImportMatches::BATCH_SIZE],
            'ic_numbers.*' => ['required', 'string', 'max:20'],
        ]);

        return response()->json([
            'matches' => $matches->find($request->user(), $input['ic_numbers'])->map(fn (ClientRecord $record) => [
                'id' => $record->id,
                'created_by' => $record->created_by,
                'client_name' => $record->client_name,
                'ic_number' => trim((string) $record->ic_number),
            ]),
        ]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);

        $record = ClientRecord::create($data + ['created_by' => $request->user()->id]);

        return response()->json(['client_record' => $record->load('creator:id,name')], 201);
    }

    /**
     * docs/adr.md ADR-083 — bulk import. The frontend normalizes CSV rows
     * into ClientRecordInput[] and already ran a client-side preview; this
     * endpoint re-validates every row (defense-in-depth, never trust the
     * client) and re-derives duplicate classification from the DB (an agent
     * could have created records between preview and submit).
     *
     * Duplicate scope = records the caller owns (created_by = caller) with a
     * non-empty ic_number. A leader importing a row whose IC matches an
     * agent's record treats it as a new insert — overwriting someone else's
     * record is exactly the ownership rule update()/destroy() enforce (403),
     * and import must not bypass it. Valid rows are inserted/updated inside
     * one transaction; invalid rows are collected and returned, not fatal.
     */
    public function import(Request $request, ClientImportMatches $matches)
    {
        $data = $request->validate([
            'mode' => ['required', Rule::in(['create_all', 'skip_duplicates', 'overwrite'])],
            'records' => ['required', 'array', 'min:1', 'max:'.ClientImportMatches::BATCH_SIZE],
            'records.*' => ['array'],
        ]);

        $user = $request->user();
        $mode = $data['mode'];

        // Keep the write authoritative: recheck only the requested, owned
        // identities, regardless of what was visible during the preview.
        $ownByIc = $mode === 'create_all' ? [] : $matches->find($user, array_column($data['records'], 'ic_number'), ownOnly: true)
            ->mapWithKeys(fn (ClientRecord $record) => [trim((string) $record->ic_number) => $record->id])->all();

        $created = 0;
        $updated = 0;
        $duplicatesSkipped = 0;
        $skipped = [];

        DB::transaction(function () use ($data, $mode, $user, $ownByIc, &$created, &$updated, &$duplicatesSkipped, &$skipped) {
            foreach ($data['records'] as $i => $raw) {
                $rowNumber = $i + 1;

                $validator = Validator::make($raw, $this->rules());
                if ($validator->fails()) {
                    $skipped[] = ['row' => $rowNumber, 'reason' => implode('; ', $validator->errors()->all())];

                    continue;
                }

                $payload = $validator->validated() + ['created_by' => $user->id];
                $ic = isset($payload['ic_number']) ? trim((string) $payload['ic_number']) : '';

                if ($mode === 'create_all') {
                    ClientRecord::create($payload);
                    $created++;

                    continue;
                }

                $existingId = $ic !== '' ? ($ownByIc[$ic] ?? null) : null;

                if ($existingId !== null) {
                    if ($mode === 'skip_duplicates') {
                        $duplicatesSkipped++;

                        continue;
                    }
                    if ($mode === 'overwrite') {
                        ClientRecord::whereKey($existingId)->update($payload);
                        $updated++;

                        continue;
                    }
                }

                ClientRecord::create($payload);
                $created++;
            }
        });

        return response()->json([
            'created' => $created,
            'updated' => $updated,
            'duplicates_skipped' => $duplicatesSkipped,
            'skipped' => $skipped,
        ]);
    }

    public function update(Request $request, ClientRecord $clientRecord)
    {
        abort_if($clientRecord->created_by !== $request->user()->id, 403, 'Not your client record.');

        $data = $this->validated($request, forUpdate: true);

        $clientRecord->update($data);

        return response()->json(['client_record' => $clientRecord->load('creator:id,name')]);
    }

    public function destroy(Request $request, ClientRecord $clientRecord)
    {
        abort_if($clientRecord->created_by !== $request->user()->id, 403, 'Not your client record.');

        $clientRecord->delete();

        return response()->json(status: 204);
    }

    /**
     * Shared validation rules for store()/update()/import(). Every field
     * except client_name/date is optional (ADR-077 #4). Import reuses the
     * non-update shape (client_name/date required) — an import row without
     * either is malformed regardless of mode.
     */
    private function rules(bool $forUpdate = false): array
    {
        $base = $forUpdate ? 'sometimes' : 'required';

        return [
            'client_name' => [$base, 'string', 'max:255'],
            'date' => [$base, 'date'],
            'ic_number' => ['nullable', 'string', 'max:20'],
            'certificate_number' => ['nullable', 'string', 'max:255'],
            'phone_number' => ['nullable', 'string', 'max:20'],
            'payment_status' => ['nullable', Rule::in(['done', 'pending'])],
            'monthly_sen' => ['nullable', 'integer', 'min:0'],
            'payment_collected' => ['nullable', Rule::in([1, 2, 3])],
            'payment_method' => ['nullable', Rule::in(['biro_angkasa', 'card', 'bank'])],
            'due_date' => ['nullable', 'date'],
            'issue_date' => ['nullable', 'date'],
            'policy_status' => ['nullable', Rule::in(['inforce', 'lapsed', 'pending'])],
            'wasiat' => ['nullable', 'boolean'],
            'birthday' => ['nullable', 'date'],
            'area' => ['nullable', 'string', 'max:255'],
            'school_name' => ['nullable', 'string', 'max:255'],
            'retired' => ['nullable', 'boolean'],
        ];
    }

    private function validated(Request $request, bool $forUpdate = false): array
    {
        return $request->validate($this->rules($forUpdate));
    }
}
