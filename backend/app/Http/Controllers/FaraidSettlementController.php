<?php

namespace App\Http\Controllers;

use App\Faraid\Domain\Rational;
use App\Faraid\Domain\Settlement\CompensationSource;
use App\Faraid\Domain\Settlement\SettlementMethod;
use App\Faraid\Domain\Settlement\TakharujCalculator;
use App\Faraid\Domain\Settlement\TakharujInput;
use App\Faraid\Domain\Settlement\TakharujResult;
use App\Models\FaraidCase;
use App\Models\FaraidSettlement;
use App\Support\OrgSequenceNumber;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * docs/adr.md ADR-061 — Release 2 Takharuj settlement workflow (PRD-faraid.md
 * §21). Owner-scoped the same way every Faraid endpoint is (settlement →
 * owning case → owner_id). Lifecycle per ADR-061 #16: DRAFT → CONSENT_PENDING
 * → AGREED | CANCELLED.
 *
 * The settlement rides on one immutable snapshot (auto = the case's latest at
 * creation time, ADR-061 #21); the domain math (TakharujCalculator) is pure
 * and unit-tested separately — this controller only validates input, wires
 * snapshot data into the calculator, persists decisions, and enforces the
 * consent/transition gates.
 */
class FaraidSettlementController extends Controller
{
    private const METHODS = ['EQUAL_SPLIT', 'PER_FARAID_RATIO', 'PER_CONTRIBUTION', 'DESIGNATED_RECIPIENT', 'PROPORTIONAL_RENORMALIZE'];

    private const COMPENSATION_SOURCES = ['EXTERNAL', 'ESTATE'];

    /**
     * docs/adr.md ADR-061 #14/#15/#21 — create a settlement for a locked,
     * final case. Auto-attaches the case's latest snapshot (each settlement
     * freezes its own snapshot; a later re-lock keys newer settlements to the
     * new snapshot while this one stays on the old). Computes the settlement
     * math immediately (DRAFT), persisted with the decisions.
     */
    public function store(Request $request, FaraidCase $faraidCase)
    {
        abort_if($faraidCase->owner_id !== $request->user()->id, 403, 'Not your case.');
        abort_unless($faraidCase->isLocked(), 422, 'Kes belum dikira dan dikunci.');
        abort_unless($faraidCase->net_estate_status === 'final', 422, 'Kes belum final — selesaikan semua fakta kewangan dahulu.');

        $snapshot = $faraidCase->latestSnapshot();
        abort_unless($snapshot !== null, 422, 'Kes tiada snapshot.');

        $data = $this->validated($request);
        $this->ensureNamesAreEligible($snapshot->result_json, $data);

        $participants = $this->participantsFromSnapshot($snapshot->result_json);
        $shares = [];
        $originalAmounts = [];
        foreach ($participants as $name => $p) {
            $shares[$name] = new Rational($p['final_share']['numerator'], $p['final_share']['denominator']);
            $originalAmounts[$name] = $p['amount_sen'];
        }

        $input = new TakharujInput(
            shares: $shares,
            withdrawals: $this->withdrawalsToRational($data['withdrawals'] ?? []),
            compensationSource: CompensationSource::from($data['compensation_source']),
            method: SettlementMethod::from($data['method']),
            compensationSen: $data['compensation'] ?? [],
            contributions: $data['contributions'] ?? [],
            designatedFractions: $this->withdrawalsToRational($data['designated_fractions'] ?? []),
        );

        try {
            $result = TakharujCalculator::distribute($input, $snapshot->result_json['net_estate_sen'] ?? 0, $originalAmounts);
        } catch (\InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        $user = $request->user();

        $settlement = DB::transaction(function () use ($user, $faraidCase, $snapshot, $data, $participants, $result) {
            return OrgSequenceNumber::createWithNextNumber(
                FaraidSettlement::class,
                $user->organization_id,
                'settlement_number',
                'STL',
                fn (string $settlementNumber) => FaraidSettlement::create([
                    'organization_id' => $user->organization_id,
                    'case_id' => $faraidCase->id,
                    'snapshot_id' => $snapshot->id,
                    'settlement_number' => $settlementNumber,
                    'type' => 'TAKHARUJ',
                    'status' => 'DRAFT',
                    'method' => ['value' => $result->method->value, 'label' => $result->method->label(), 'explanation' => $result->method->explanation(), 'source_ids' => $result->method->sourceIds()],
                    'compensation_source' => ['value' => $result->compensationSource->value, 'label' => $result->compensationSource->label(), 'explanation' => $result->compensationSource->explanation(), 'source_ids' => $result->compensationSource->sourceIds()],
                    'participants' => array_map(fn (string $name, array $p) => [
                        'name' => $name,
                        'heir_type' => $p['heir_type'],
                        'role' => $p['role'],
                    ], array_keys($participants), array_values($participants)),
                    'withdrawals' => $data['withdrawals'] ?? [],
                    'compensation' => $data['compensation'] ?? [],
                    'consent_records' => [],
                    'result' => $this->serializeResult($result),
                    'created_by' => $user->id,
                ]),
            );
        });

        return response()->json(['settlement' => $this->serializeSettlement($settlement)], 201);
    }

    /**
     * @return Collection<int, FaraidSettlement>
     */
    public function index(Request $request, FaraidCase $faraidCase)
    {
        abort_if($faraidCase->owner_id !== $request->user()->id, 403, 'Not your case.');

        $settlements = $faraidCase->settlements()
            ->orderByDesc('created_at')
            ->get();

        return response()->json(['settlements' => $settlements->map(fn ($s) => $this->serializeSettlement($s))]);
    }

    public function show(Request $request, FaraidSettlement $settlement)
    {
        $this->assertOwner($request, $settlement);

        $settlement->load('case:id,case_number', 'snapshot');

        return response()->json(['settlement' => $this->serializeSettlement($settlement)]);
    }

    /**
     * docs/adr.md ADR-061 #16 — only DRAFT can be edited. AGREED is
     * immutable (final family record); CONSENT_PENDING is past the edit
     * point (only cancel or agree from there).
     */
    public function update(Request $request, FaraidSettlement $settlement)
    {
        $this->assertOwner($request, $settlement);
        abort_unless($settlement->status === 'DRAFT', 422, 'Settlement hanya boleh dikemaskini dalam status DRAFT.');

        $snapshot = $settlement->snapshot;
        $data = $this->validated($request);
        $this->ensureNamesAreEligible($snapshot->result_json, $data);

        $participants = $this->participantsFromSnapshot($snapshot->result_json);
        $shares = [];
        $originalAmounts = [];
        foreach ($participants as $name => $p) {
            $shares[$name] = new Rational($p['final_share']['numerator'], $p['final_share']['denominator']);
            $originalAmounts[$name] = $p['amount_sen'];
        }

        $input = new TakharujInput(
            shares: $shares,
            withdrawals: $this->withdrawalsToRational($data['withdrawals'] ?? []),
            compensationSource: CompensationSource::from($data['compensation_source']),
            method: SettlementMethod::from($data['method']),
            compensationSen: $data['compensation'] ?? [],
            contributions: $data['contributions'] ?? [],
            designatedFractions: $this->withdrawalsToRational($data['designated_fractions'] ?? []),
        );

        try {
            $result = TakharujCalculator::distribute($input, $snapshot->result_json['net_estate_sen'] ?? 0, $originalAmounts);
        } catch (\InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        $settlement->method = ['value' => $result->method->value, 'label' => $result->method->label(), 'explanation' => $result->method->explanation(), 'source_ids' => $result->method->sourceIds()];
        $settlement->compensation_source = ['value' => $result->compensationSource->value, 'label' => $result->compensationSource->label(), 'explanation' => $result->compensationSource->explanation(), 'source_ids' => $result->compensationSource->sourceIds()];
        $settlement->participants = array_map(fn (string $name, array $p) => [
            'name' => $name,
            'heir_type' => $p['heir_type'],
            'role' => $p['role'],
        ], array_keys($participants), array_values($participants));
        $settlement->withdrawals = $data['withdrawals'] ?? [];
        $settlement->compensation = $data['compensation'] ?? [];
        $settlement->result = $this->serializeResult($result);
        $settlement->save();

        return response()->json(['settlement' => $this->serializeSettlement($settlement)]);
    }

    /**
     * docs/adr.md ADR-061 #16/#20 — the only status writes on a settlement.
     * DRAFT → CONSENT_PENDING (records the agent's consent declarations),
     * CONSENT_PENDING → AGREED (must satisfy the all-consent gate), and
     * DRAFT/CONSENT_PENDING → CANCELLED. AGREED is terminal — no further
     * transitions.
     *
     * @param  Request  $request  body: { status, consent_records? }
     */
    public function transition(Request $request, FaraidSettlement $settlement)
    {
        $this->assertOwner($request, $settlement);

        $data = $request->validate([
            'status' => ['required', Rule::in(['CONSENT_PENDING', 'AGREED', 'CANCELLED'])],
            'consent_records' => ['nullable', 'array'],
            'consent_records.*.name' => ['required', 'string'],
            'consent_records.*.role' => ['required', 'string'],
            'consent_records.*.consented' => ['required', 'boolean'],
            'consent_records.*.note' => ['nullable', 'string'],
        ]);

        abort_if($settlement->status === 'AGREED', 422, 'Settlement yang sudah AGREED tidak boleh diubah.');

        // Only legal transitions per ADR-061 #16.
        $legal = match ($settlement->status) {
            'DRAFT' => in_array($data['status'], ['CONSENT_PENDING', 'CANCELLED'], true),
            'CONSENT_PENDING' => in_array($data['status'], ['AGREED', 'CANCELLED'], true),
            default => false,
        };
        abort_unless($legal, 422, "Transisi {$settlement->status} → {$data['status']} tidak sah.");

        if (isset($data['consent_records'])) {
            $settlement->consent_records = array_map(function (array $r) {
                return [
                    'name' => $r['name'],
                    'role' => $r['role'],
                    'consented' => $r['consented'],
                    'note' => $r['note'] ?? null,
                    'consented_at' => now()->toISOString(),
                ];
            }, $data['consent_records']);
        }

        // docs/adr.md ADR-061 #20 — reaching AGREED requires every named
        // eligible heir in the snapshot to have a consent_record with
        // consented = true (MAIS point 6: all heirs must consent). Fail → 422,
        // stay CONSENT_PENDING.
        if ($data['status'] === 'AGREED') {
            $snapshot = $settlement->snapshot;
            $missing = $this->unconsentedHeirs($snapshot->result_json, $settlement->consent_records ?? []);
            abort_if($missing !== [], 422, 'Semua waris layak mesti bersetuju sebelum settlement boleh dimuktamadkan. Belum bersetuju: '.implode(', ', $missing));
        }

        $settlement->status = $data['status'];
        $settlement->save();

        $settlement->load('case:id,case_number');

        return response()->json(['settlement' => $this->serializeSettlement($settlement)]);
    }

    /**
     * docs/adr.md ADR-061 #16/#22 — only DRAFT can be deleted. AGREED is
     * immutable; CANCELLED is kept as history (a settlement, even cancelled,
     * is a family consent record).
     */
    public function destroy(Request $request, FaraidSettlement $settlement)
    {
        $this->assertOwner($request, $settlement);
        abort_unless($settlement->status === 'DRAFT', 422, 'Settlement hanya boleh dipadam dalam status DRAFT.');

        $settlement->delete();

        return response()->json(null, 204);
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request): array
    {
        return $request->validate([
            'method' => ['required', Rule::in(self::METHODS)],
            'compensation_source' => ['required', Rule::in(self::COMPENSATION_SOURCES)],
            'withdrawals' => ['required', 'array', 'min:1'],
            'withdrawals.*' => ['required', 'string', 'regex:/^\d+\/\d+$/'],
            'compensation' => ['nullable', 'array'],
            'compensation.*' => ['required', 'integer', 'min:0'],
            'contributions' => ['nullable', 'array'],
            'contributions.*' => ['required', 'integer', 'min:1'],
            'designated_fractions' => ['nullable', 'array'],
            'designated_fractions.*' => ['required', 'string', 'regex:/^\d+\/\d+$/'],
        ]);
    }

    /**
     * Every withdrawal / compensation / contribution / designated name must
     * reference an ELIGIBLE heir in the snapshot (ADR-061 #17 — only eligible
     * heirs participate; the calculator rejects the rest).
     *
     * @param  array<string, mixed>  $resultJson
     * @param  array<string, mixed>  $data
     */
    private function ensureNamesAreEligible(array $resultJson, array $data): void
    {
        $eligible = array_keys($this->participantsFromSnapshot($resultJson));

        foreach (array_merge(
            array_keys($data['withdrawals'] ?? []),
            array_keys($data['compensation'] ?? []),
            array_keys($data['contributions'] ?? []),
            array_keys($data['designated_fractions'] ?? []),
        ) as $name) {
            abort_unless(in_array($name, $eligible, true), 422, "Waris '{$name}' bukan waris layak dalam snapshot ini.");
        }
    }

    /**
     * @param  array<string, mixed>  $resultJson
     * @return array<string, array{heir_type: string, role: string, amount_sen: int, final_share: array{numerator: int, denominator: int}}>
     */
    private function participantsFromSnapshot(array $resultJson): array
    {
        $participants = [];
        foreach ($resultJson['heirs'] ?? [] as $row) {
            if (($row['status'] ?? null) !== 'ELIGIBLE' || ($row['amount_sen'] ?? 0) <= 0) {
                continue;
            }
            $name = $row['name'] ?? null;
            if ($name === null) {
                continue;
            }
            $participants[$name] = [
                'heir_type' => $row['heir_type'],
                'role' => $name,
                'amount_sen' => $row['amount_sen'],
                'final_share' => $row['final_share'],
            ];
        }

        return $participants;
    }

    /**
     * @param  array<string, string>  $withdrawals
     * @return array<string, Rational>
     */
    private function withdrawalsToRational(array $withdrawals): array
    {
        $out = [];
        foreach ($withdrawals as $name => $fraction) {
            [$num, $den] = explode('/', $fraction);
            $out[$name] = new Rational((int) $num, (int) $den);
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $resultJson
     * @param  array<int, array{name: string, consented: bool}>  $consentRecords
     * @return string[]
     */
    private function unconsentedHeirs(array $resultJson, array $consentRecords): array
    {
        $consented = [];
        foreach ($consentRecords as $record) {
            if ($record['consented']) {
                $consented[] = $record['name'];
            }
        }

        $missing = [];
        foreach ($this->participantsFromSnapshot($resultJson) as $name => $p) {
            if (! in_array($name, $consented, true)) {
                $missing[] = $name;
            }
        }

        return $missing;
    }

    private function assertOwner(Request $request, FaraidSettlement $settlement): void
    {
        $ownerId = $settlement->case()->value('owner_id');
        abort_if($ownerId !== $request->user()->id, 403, 'Not your settlement.');
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeResult(TakharujResult $result): array
    {
        return [
            'net_estate_sen' => $result->netEstateSen,
            'total_compensation_sen' => $result->totalCompensationSen,
            'is_conserved' => $result->isConserved,
            'invariant_message' => $result->invariantMessage,
            'original_amount_sen' => $result->originalAmountSen,
            'adjustment_sen' => $result->adjustmentSen,
            'final_amount_sen' => $result->finalAmountSen,
            'final_share' => array_map(fn (Rational $r) => $r->toDisplayString(), $result->finalShare),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeSettlement(FaraidSettlement $settlement): array
    {
        $data = $settlement->toArray();

        return $data;
    }
}
