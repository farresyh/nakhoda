<?php

namespace App\Http\Controllers;

use App\Faraid\Domain\AliveAtDeathStatus;
use App\Faraid\Domain\CalculationStatus;
use App\Faraid\Domain\DeceasedGender;
use App\Faraid\Domain\FaraidEngine;
use App\Faraid\Domain\HeirType;
use App\Faraid\Domain\Invariants;
use App\Faraid\Domain\LineageStatus;
use App\Faraid\Domain\ReligionStatus;
use App\Faraid\Domain\Rules\RuleExplanations;
use App\Faraid\Http\FaraidCaseSerializer;
use App\Faraid\Http\FaraidInputBuilder;
use App\Faraid\Profiles\SelangorMaisSyafiiV1;
use App\Models\FaraidCalculationSnapshot;
use App\Models\FaraidCase;
use App\Models\FaraidCaseHeir;
use App\Models\FaraidRuleSource;
use App\Services\FaraidNetEstateCalculator;
use App\Support\OrgSequenceNumber;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;

/**
 * docs/adr.md ADR-049 (Release 1A) / ADR-050 (Release 1B — estate workflow).
 * Every method here is scoped to "belongs to the requesting user"
 * (owner_id), the same stricter-than-org bar ConversationController/
 * RoleplaySessionController use — a case holds a real family's inheritance
 * detail. Only one rule profile exists (MY_SELANGOR_MAIS_SYAFII_V1,
 * ADR-049 #7) so it is never taken from the request — always resolved
 * server-side.
 *
 * Two case-creation paths share the same `faraid_cases` table:
 * calculate() (1A, single-shot, org needs only `faraid_calculator`) and
 * store()+update()+lock() (1B, draft-then-lock, org needs BOTH
 * `faraid_calculator` AND `faraid_estate` — enforced at the route level,
 * not here).
 */
class FaraidController extends Controller
{
    private const ASSET_TYPES = ['CASH', 'BANK', 'PROPERTY', 'VEHICLE', 'INVESTMENT', 'KWSP', 'TAKAFUL', 'OTHER', 'INHERITED_ENTITLEMENT'];

    private const ASSET_STATUSES = ['INCLUDED', 'EXCLUDED', 'PENDING_REVIEW'];

    private const OBLIGATION_TYPES = ['FUNERAL', 'BANK', 'PERSONAL', 'ZAKAT', 'NAZAR', 'OTHER'];

    private const OBLIGATION_STATUSES = ['CONFIRMED', 'DISPUTED', 'PENDING'];

    private const WASIAT_VALIDATION_STATUSES = ['NONE', 'VALIDATED', 'PENDING', 'DISPUTED'];

    private const WASIAT_BENEFICIARY_STATUSES = ['YES', 'NO', 'UNKNOWN'];

    private const WASIAT_CONSENT_STATUSES = ['YES', 'NO', 'NOT_APPLICABLE', 'UNKNOWN'];

    private const HARTA_SEPENCARIAN_STATUSES = ['NONE', 'PENDING', 'CONFIRMED', 'REJECTED'];

    public function __construct(
        private readonly FaraidInputBuilder $inputs,
        private readonly FaraidCaseSerializer $serializer,
    ) {}

    public function calculate(Request $request)
    {
        $input = $this->inputs->buildFromRequest($request);
        $result = FaraidEngine::calculate($input, SelangorMaisSyafiiV1::make());

        if ($result->status === CalculationStatus::INPUT_ERROR) {
            return response()->json(['status' => $result->status->value, 'warnings' => $result->warnings], 422);
        }

        $violations = Invariants::check($result);
        abort_if($violations !== [], 500, 'Faraid engine produced an invariant-violating result: '.implode('; ', $violations));

        $user = $request->user();

        $case = DB::transaction(function () use ($user, $input, $result) {
            $case = OrgSequenceNumber::createWithNextNumber(
                FaraidCase::class,
                $user->organization_id,
                'case_number',
                'FRD',
                fn (string $caseNumber) => FaraidCase::create([
                    'owner_id' => $user->id,
                    'case_number' => $caseNumber,
                    'status' => $result->status === CalculationStatus::CALCULATED ? 'calculated' : 'review_required',
                    // docs/adr.md ADR-060 #5 — mode derived from which heir shape
                    // the request carried (named_heirs → named, else quick).
                    'mode' => $input->namedHeirs !== [] ? 'named' : 'quick',
                    'deceased_gender' => $input->deceasedGender->value,
                    'rule_profile_key' => SelangorMaisSyafiiV1::KEY,
                    'net_estate_sen' => $input->netEstateSen,
                    // Explicit for the same reason as store() below (ADR-050) —
                    // 1A has no estate module, but the JSON contract should
                    // still be complete rather than silently missing keys.
                    'net_estate_status' => $input->netEstateSen !== null ? 'final' : 'unresolved',
                    'wasiat_validation_status' => 'NONE',
                    'wasiat_beneficiary_is_heir' => 'UNKNOWN',
                    'wasiat_heirs_consented' => 'UNKNOWN',
                    'harta_sepencarian_claim_status' => 'NONE',
                ]),
            );

            $this->inputs->persistCalculatedHeirs($case, $input);

            $inputJson = $this->serializer->serializeInput($input);

            FaraidCalculationSnapshot::create([
                'case_id' => $case->id,
                'engine_version' => FaraidEngine::VERSION,
                'rule_profile_version' => SelangorMaisSyafiiV1::VERSION,
                'input_hash' => hash('sha256', json_encode($inputJson)),
                'input_json' => $inputJson,
                'result_json' => $this->serializer->serializeResult($result),
                'created_by' => $user->id,
            ]);

            return $case;
        });

        $case->load('heirs', 'snapshots');

        return response()->json([
            'case' => $case,
            'result' => $this->serializer->serializeResult($result),
        ], 201);
    }

    /**
     * PRD §31.2 — live preview while the stepper is being filled in, no
     * persistence. Same engine call and Invariants guard as calculate().
     */
    public function validateCalculation(Request $request)
    {
        $input = $this->inputs->buildFromRequest($request);
        $result = FaraidEngine::calculate($input, SelangorMaisSyafiiV1::make());

        if ($result->status !== CalculationStatus::INPUT_ERROR) {
            $violations = Invariants::check($result);
            abort_if($violations !== [], 500, 'Faraid engine produced an invariant-violating result: '.implode('; ', $violations));
        }

        return response()->json(['result' => $this->serializer->serializeResult($result)]);
    }

    /**
     * PRD §31.3, §7 IA "Rule / Source Information" — only one profile
     * exists today (ADR-049 #7), but the endpoint itself must exist so the
     * frontend never hard-codes the active rule version (§4.1's own V1
     * scope item, unwired until now — ADR-054 #4).
     */
    public function profiles(Request $request)
    {
        return response()->json(['profiles' => [$this->serializer->serializeProfile(SelangorMaisSyafiiV1::make())]]);
    }

    public function showProfile(Request $request, string $key)
    {
        abort_unless($key === SelangorMaisSyafiiV1::KEY, 404);

        $profile = $this->serializer->serializeProfile(SelangorMaisSyafiiV1::make());
        $profile['sources'] = FaraidRuleSource::orderBy('title')->get(
            ['id', 'title', 'authority', 'domain', 'jurisdiction', 'source_tier', 'reviewed_at', 'notes']
        );

        return response()->json(['profile' => $profile]);
    }

    /**
     * docs/adr.md ADR-057 #3 — the rule explanation register ("Mengapa
     * bahagian ini?"). Platform-level static content (RuleExplanations.php,
     * zero DB), returned whole; the frontend fetches once per client session
     * and looks up by rule_id. Deliberately NOT module-gated (route lives in
     * the plain auth group, not `module:faraid_calculator`) — an org without
     * the module must still be able to explain the rules it sees in old
     * snapshots/results, same reasoning as faraid_rule_sources (ADR-054 #5).
     * Cacheable (Cache-Control: public, immutable) — ~10-20KB static JSON.
     */
    public function rules(Request $request)
    {
        return response()->json([
            'rules' => array_map(
                fn (string $ruleId, array $entry) => [
                    'rule_id' => $ruleId,
                    'name' => $entry['name'],
                    'explanation' => $entry['explanation'],
                    'source_ids' => $entry['source_ids'],
                ],
                array_keys(RuleExplanations::all()),
                array_values(RuleExplanations::all()),
            ),
        ])->withHeaders(['Cache-Control' => 'public, max-age=3600']);
    }

    public function index(Request $request)
    {
        $cases = FaraidCase::query()
            ->where('owner_id', $request->user()->id)
            ->with('reviewer:id,name')
            ->orderByDesc('created_at')
            ->paginate(20);

        return response()->json(['faraid_cases' => $cases]);
    }

    public function show(Request $request, FaraidCase $faraidCase)
    {
        abort_if($faraidCase->owner_id !== $request->user()->id, 403, 'Not your case.');

        $faraidCase->load(
            'heirs',
            'assets',
            'obligations',
            'snapshots',
            'reviewer:id,name',
            // docs/adr.md ADR-061 #3/#10 — the Munasakhat chain in both
            // directions so the UI can render A → B → C from any node.
            // Note: eager-load column lists MUST include the FK used to match
            // the relation back (parent_case_id / id), or the relation
            // resolves empty despite the rows existing.
            'parentCase:id,case_number,owner_id,status,mode,deceased_gender,death_sequence,created_at',
            'childCases:id,parent_case_id,case_number,owner_id,status,mode,deceased_gender,death_sequence,origin_entitlement_id,origin_snapshot_id,created_at',
            'settlements:id,case_id,snapshot_id,settlement_number,type,status,created_at,updated_at',
        );

        return response()->json(['faraid_case' => $faraidCase]);
    }

    /**
     * docs/adr.md ADR-058 #3 — leader-only review surface. Org-scoped (the
     * global OrganizationScope on FaraidCase enforces tenant isolation), but
     * NOT owner-scoped — this is the deliberate exception that lets a leader
     * review any case in their org. Shows every case eligible for
     * verification: status `review_required`/`calculated` AND locked (a
     * snapshot exists — draft cases are not verifiable), `review_required`
     * first since that's the "needs a human" queue.
     */
    public function reviewQueue(Request $request)
    {
        $cases = FaraidCase::query()
            ->whereIn('status', ['calculated', 'review_required'])
            ->whereHas('snapshots')
            ->with('reviewer:id,name', 'owner:id,name')
            ->orderByRaw("CASE WHEN status = 'review_required' THEN 0 ELSE 1 END")
            ->orderByDesc('created_at')
            ->paginate(20);

        return response()->json(['faraid_cases' => $cases]);
    }

    /**
     * docs/adr.md ADR-058 — VERIFIED_INTERNAL transition, the first
     * human-initiated status write on faraid_cases (every prior write is the
     * engine's calculated/review_required ternary). Deliberately no owner
     * check (reviewer ≠ owner) — tenant isolation stays enforced by the
     * OrganizationScope global scope on route model binding. Point-in-time
     * stamp: reviewed_by/reviewed_at/review_note recorded, status becomes
     * verified_internal. The persisted snapshot is untouched (immutable) —
     * verification attests the case as it currently stands; a later re-lock
     * (ADR-058 #5) clears the stamp and recomputes from the engine.
     */
    public function verify(Request $request, FaraidCase $faraidCase)
    {
        abort_unless($faraidCase->isLocked(), 422, 'Kes belum dikira — sahkan selepas lock.');
        abort_unless(
            in_array($faraidCase->status, ['calculated', 'review_required'], true),
            422,
            "Kes dengan status {$faraidCase->status} tidak layak disahkan.",
        );

        $data = $request->validate([
            'review_note' => ['nullable', 'string', 'max:2000'],
        ]);

        $faraidCase->status = 'verified_internal';
        $faraidCase->reviewed_by = $request->user()->id;
        $faraidCase->reviewed_at = now();
        $faraidCase->review_note = $data['review_note'] ?? null;
        $faraidCase->save();

        $faraidCase->load('heirs', 'assets', 'obligations', 'snapshots', 'reviewer:id,name');

        return response()->json(['faraid_case' => $faraidCase]);
    }

    public function destroy(Request $request, FaraidCase $faraidCase)
    {
        abort_if($faraidCase->owner_id !== $request->user()->id, 403, 'Not your case.');

        // docs/adr.md ADR-061 #12 — a parent with children can't be deleted
        // (would orphan the chain and corrupt the audit trail).
        abort_if(
            FaraidCase::query()->where('parent_case_id', $faraidCase->id)->exists(),
            422,
            'Kes ini ialah kes induk Munasakhat — padam kes anak dahulu.',
        );

        // docs/adr.md ADR-061 #22 — a case with a settlement can't be deleted
        // (family consent history must stay intact).
        abort_if(
            $faraidCase->settlements()->exists(),
            422,
            'Kes ini ada rekod persetujuan (settlement) — tidak boleh dipadam.',
        );

        $faraidCase->delete();

        return response()->json(null, 204);
    }

    /**
     * docs/adr.md ADR-050 #5 — draft-then-lock lifecycle, step 1. Creates an
     * empty draft case; heirs/estate facts are added via update() below,
     * calculation+locking happens in lock().
     */
    public function store(Request $request)
    {
        $data = $request->validate([
            'deceased_gender' => ['required', new Enum(DeceasedGender::class)],
            // docs/adr.md ADR-060 #5 — input mode chosen at case creation,
            // default quick for backward compatibility.
            'mode' => ['sometimes', Rule::in(['quick', 'named'])],
        ]);

        $user = $request->user();

        $case = OrgSequenceNumber::createWithNextNumber(
            FaraidCase::class,
            $user->organization_id,
            'case_number',
            'FRD',
            fn (string $caseNumber) => FaraidCase::create([
                'owner_id' => $user->id,
                'case_number' => $caseNumber,
                'status' => 'draft',
                'mode' => $data['mode'] ?? 'quick',
                'deceased_gender' => $data['deceased_gender'],
                'rule_profile_key' => SelangorMaisSyafiiV1::KEY,
                // Explicit, not relying on the DB column defaults — Eloquent's
                // create() does not re-fetch the row, so any column left unset
                // here would simply be absent from the JSON response (the same
                // gap already fixed once for net_estate_status below).
                'net_estate_status' => 'unresolved',
                'wasiat_validation_status' => 'NONE',
                'wasiat_beneficiary_is_heir' => 'UNKNOWN',
                'wasiat_heirs_consented' => 'UNKNOWN',
                'harta_sepencarian_claim_status' => 'NONE',
            ]),
        );

        return response()->json(['faraid_case' => $case], 201);
    }

    /**
     * docs/adr.md ADR-050 #5/#7/#8 — draft-then-lock lifecycle, step 2.
     * Replace-style: the whole editable draft state is submitted each call
     * (matching how a stepper naturally saves progress), not per-row PATCH.
     * Before the case's first lock, everything here is freely editable.
     * After the first lock (a snapshot exists), deceased_gender and heirs
     * are frozen — only estate facts (assets/obligations/wasiat/harta
     * sepencarian) can still change, which is exactly what makes a re-lock
     * (lock() below) meaningful.
     */
    public function update(Request $request, FaraidCase $faraidCase)
    {
        abort_if($faraidCase->owner_id !== $request->user()->id, 403, 'Not your case.');

        $locked = $faraidCase->isLocked();
        $isNamed = $faraidCase->mode === 'named';

        // docs/adr.md ADR-060 #5 — the draft's input mode is fixed at case
        // creation (store()); update() only accepts the shape that matches.
        $heirRules = $isNamed ? [
            'named_heirs' => ['required', 'array', 'min:1'],
            'named_heirs.*.type' => ['required', new Enum(HeirType::class)],
            'named_heirs.*.name' => ['nullable', 'string', 'max:255'],
            'named_heirs.*.alive_at_death_status' => ['required', new Enum(AliveAtDeathStatus::class)],
            'named_heirs.*.religion_status' => ['required', new Enum(ReligionStatus::class)],
            'named_heirs.*.lineage_status' => ['required', new Enum(LineageStatus::class)],
        ] : [
            'heirs' => ['required', 'array'],
            'heirs.*.type' => ['required', new Enum(HeirType::class)],
            'heirs.*.count' => ['required', 'integer', 'min:0'],
        ];

        $data = $request->validate(array_merge($heirRules, [
            'deceased_gender' => ['required', new Enum(DeceasedGender::class)],
            'assets' => ['array'],
            'assets.*.type' => ['required', Rule::in(self::ASSET_TYPES)],
            'assets.*.description' => ['required', 'string', 'max:255'],
            'assets.*.estimated_value_sen' => ['required', 'integer', 'min:0'],
            'assets.*.estate_status' => ['required', Rule::in(self::ASSET_STATUSES)],
            'assets.*.ownership_numerator' => ['nullable', 'integer', 'min:1'],
            'assets.*.ownership_denominator' => ['nullable', 'integer', 'min:1'],
            'assets.*.source_reference' => ['nullable', 'string', 'max:255'],
            'obligations' => ['array'],
            'obligations.*.type' => ['required', Rule::in(self::OBLIGATION_TYPES)],
            'obligations.*.amount_sen' => ['required', 'integer', 'min:0'],
            'obligations.*.status' => ['required', Rule::in(self::OBLIGATION_STATUSES)],
            'obligations.*.reference' => ['nullable', 'string', 'max:255'],
            'wasiat_amount_sen' => ['nullable', 'integer', 'min:0'],
            'wasiat_validation_status' => ['sometimes', Rule::in(self::WASIAT_VALIDATION_STATUSES)],
            'wasiat_beneficiary_is_heir' => ['sometimes', Rule::in(self::WASIAT_BENEFICIARY_STATUSES)],
            'wasiat_heirs_consented' => ['sometimes', Rule::in(self::WASIAT_CONSENT_STATUSES)],
            'harta_sepencarian_claim_status' => ['sometimes', Rule::in(self::HARTA_SEPENCARIAN_STATUSES)],
            'harta_sepencarian_confirmed_amount_sen' => ['nullable', 'integer', 'min:0'],
            'harta_sepencarian_reference' => ['nullable', 'string'],
        ], $this->inputs->impedimentValidationRules()));

        if ($locked) {
            abort_if(
                $data['deceased_gender'] !== $faraidCase->deceased_gender,
                422,
                'Jantina si mati tidak boleh diubah selepas kes dikunci. Cipta kes baharu.',
            );
            abort_unless(
                $isNamed
                    ? $this->inputs->namedHeirsMatchExisting($data['named_heirs'], $faraidCase)
                    : $this->inputs->heirsMatchExisting($data['heirs'], $faraidCase),
                422,
                'Senarai waris tidak boleh diubah selepas kes dikunci. Cipta kes baharu.',
            );
        }

        // docs/adr.md ADR-061 #13 — INHERITED_ENTITLEMENT assets are
        // protected: the agent can add OTHER assets for the deceased's own
        // estate, but can never edit/delete/resubmit the inherited one (FT-025
        // conservation must not be manually corruptible).
        $inherited = $faraidCase->assets()->where('type', 'INHERITED_ENTITLEMENT')->get();
        $submittedInherited = collect($data['assets'] ?? [])->filter(fn ($asset) => ($asset['type'] ?? null) === 'INHERITED_ENTITLEMENT');
        abort_if(
            $submittedInherited->isNotEmpty(),
            422,
            'Aset pusaka warisan (INHERITED_ENTITLEMENT) tidak boleh diubah. Tambah aset lain untuk harta si mati sendiri.',
        );

        DB::transaction(function () use ($faraidCase, $data, $locked, $isNamed, $inherited) {
            if (! $locked) {
                $faraidCase->deceased_gender = $data['deceased_gender'];
                $faraidCase->heirs()->delete();
                if ($isNamed) {
                    foreach ($data['named_heirs'] as $heir) {
                        $faraidCase->heirs()->create([
                            'heir_type' => $heir['type'],
                            'count' => 1,
                            'person_name' => $heir['name'] ?? null,
                            'alive_at_death_status' => $heir['alive_at_death_status'],
                            'religion_status' => $heir['religion_status'],
                            'lineage_status' => $heir['lineage_status'],
                            'impediment_type' => $heir['impediment_type'] ?? null,
                            'impediment_determination' => $heir['impediment_determination'] ?? null,
                        ]);
                    }
                } else {
                    foreach ($data['heirs'] as $heir) {
                        if ($heir['count'] > 0) {
                            $faraidCase->heirs()->create([
                                'heir_type' => $heir['type'],
                                'count' => $heir['count'],
                                'impediment_type' => $heir['impediment_type'] ?? null,
                                'impediment_determination' => $heir['impediment_determination'] ?? null,
                            ]);
                        }
                    }
                }
            }

            $faraidCase->assets()->delete();
            foreach ($data['assets'] ?? [] as $asset) {
                $faraidCase->assets()->create($asset);
            }
            // ADR-061 #13 — re-create the protected inherited asset unchanged
            // (delete-then-recreate above would otherwise drop it).
            foreach ($inherited as $asset) {
                $faraidCase->assets()->create($asset->only([
                    'type', 'description', 'estimated_value_sen', 'estate_status',
                    'ownership_numerator', 'ownership_denominator', 'source_reference',
                ]));
            }

            $faraidCase->obligations()->delete();
            foreach ($data['obligations'] ?? [] as $obligation) {
                $faraidCase->obligations()->create($obligation);
            }

            $faraidCase->fill(array_intersect_key($data, array_flip([
                'wasiat_amount_sen', 'wasiat_validation_status', 'wasiat_beneficiary_is_heir', 'wasiat_heirs_consented',
                'harta_sepencarian_claim_status', 'harta_sepencarian_confirmed_amount_sen', 'harta_sepencarian_reference',
            ])));
            $faraidCase->save();
        });

        $faraidCase->load('heirs', 'assets', 'obligations', 'snapshots');

        return response()->json(['faraid_case' => $faraidCase]);
    }

    /**
     * docs/adr.md ADR-050 #5/#6/#7 — draft-then-lock lifecycle, step 3.
     * "Kira & Kunci": runs the engine against the case's current heirs,
     * derives net_estate_sen from confirmed assets/obligations/wasiat/harta
     * sepencarian (FaraidNetEstateCalculator), and — only once every
     * financial fact is resolved — allocates exact conserved RM amounts
     * (MoneyAllocator) before persisting a new immutable snapshot. Callable
     * again later on the same case once unresolved facts get resolved
     * (re-lock, ADR-050 #7) — update() above already guarantees heirs/
     * deceased_gender cannot have changed by the time this runs again.
     */
    public function lock(Request $request, FaraidCase $faraidCase)
    {
        abort_if($faraidCase->owner_id !== $request->user()->id, 403, 'Not your case.');

        $faraidCase->load('heirs', 'assets', 'obligations');

        $input = $this->inputs->buildFromCase($faraidCase);

        $result = FaraidEngine::calculate($input, SelangorMaisSyafiiV1::make());

        if ($result->status === CalculationStatus::INPUT_ERROR) {
            return response()->json(['status' => $result->status->value, 'warnings' => $result->warnings], 422);
        }

        $violations = Invariants::check($result);
        abort_if($violations !== [], 500, 'Faraid engine produced an invariant-violating result: '.implode('; ', $violations));

        $estate = (new FaraidNetEstateCalculator)->calculate($faraidCase);

        $serialized = $this->serializer->serializeResult($result);
        if ($estate['is_final'] && $estate['net_estate_sen'] !== null) {
            $serialized = $this->serializer->applyConservedAmounts($serialized, $result, $estate['net_estate_sen']);
        }

        $user = $request->user();

        DB::transaction(function () use ($faraidCase, $input, $serialized, $estate, $user, $result) {
            $faraidCase->status = $result->status === CalculationStatus::CALCULATED ? 'calculated' : 'review_required';
            $faraidCase->net_estate_sen = $estate['net_estate_sen'];
            $faraidCase->net_estate_status = $estate['is_final'] ? 'final' : 'unresolved';
            // docs/adr.md ADR-058 #5 — re-lock invalidates any previous
            // VERIFIED_INTERNAL stamp: the case is being recomputed from the
            // engine, so the old attestation no longer describes it. The
            // snapshot that WAS verified stays immutable in history.
            $faraidCase->reviewed_by = null;
            $faraidCase->reviewed_at = null;
            $faraidCase->review_note = null;
            $faraidCase->save();

            $inputJson = array_merge($this->serializer->serializeInput($input), [
                'assets' => $this->serializer->assetsToArray($faraidCase->assets),
                'obligations' => $this->serializer->obligationsToArray($faraidCase->obligations),
                'wasiat_amount_sen' => $faraidCase->wasiat_amount_sen,
                'wasiat_validation_status' => $faraidCase->wasiat_validation_status,
                'wasiat_beneficiary_is_heir' => $faraidCase->wasiat_beneficiary_is_heir,
                'wasiat_heirs_consented' => $faraidCase->wasiat_heirs_consented,
                'harta_sepencarian_claim_status' => $faraidCase->harta_sepencarian_claim_status,
                'harta_sepencarian_confirmed_amount_sen' => $faraidCase->harta_sepencarian_confirmed_amount_sen,
                'net_estate_sen' => $estate['net_estate_sen'],
            ]);

            FaraidCalculationSnapshot::create([
                'case_id' => $faraidCase->id,
                'engine_version' => FaraidEngine::VERSION,
                'rule_profile_version' => SelangorMaisSyafiiV1::VERSION,
                'input_hash' => hash('sha256', json_encode($inputJson)),
                'input_json' => $inputJson,
                'result_json' => $serialized,
                'created_by' => $user->id,
            ]);
        });

        $faraidCase->load('heirs', 'assets', 'obligations', 'snapshots');

        return response()->json(['faraid_case' => $faraidCase, 'result' => $serialized], 201);
    }

    /**
     * docs/adr.md ADR-061 #9/#10/#11. Munasakhat — full chained monetary
     * settlement. Auto-creates a child draft case for a named heir X of a
     * locked, final parent case, where X died before the earlier estate was
     * distributed (PRD-faraid.md §20). The child is a normal named-mode draft
     * that the agent fills in (X's own heirs/assets/obligations) and locks
     * like any other case; the chain is recorded explicitly via
     * parent_case_id / origin_entitlement_id / origin_snapshot_id /
     * death_sequence.
     *
     * Guards (ADR-061 #5/#6/#11): parent must be named-mode, locked, and
     * net_estate_status final; X must be an ELIGIBLE named heir with a
     * non-zero share in the parent's latest snapshot; and one entitlement can
     * only ever spawn one child (unique index).
     */
    public function munasakhat(Request $request, FaraidCase $faraidCase)
    {
        abort_if($faraidCase->owner_id !== $request->user()->id, 403, 'Not your case.');
        abort_if($faraidCase->mode !== 'named', 422, 'Kes induk mesti menggunakan mod Bernama (named) untuk Munasakhat.');
        abort_unless($faraidCase->isLocked(), 422, 'Kes induk belum dikira dan dikunci.');
        abort_unless($faraidCase->net_estate_status === 'final', 422, 'Kes induk belum final — selesaikan semua fakta kewangan dahulu.');

        $data = $request->validate([
            'origin_entitlement_id' => ['required', 'integer'],
        ]);

        $faraidCase->load('heirs', 'snapshots');

        $heir = $faraidCase->heirs()->find($data['origin_entitlement_id']);
        abort_unless($heir !== null, 422, 'Waris asal tidak ditemui dalam kes induk.');
        abort_unless($heir->person_name !== null, 422, 'Waris asal mesti waris bernama.');

        $snapshot = $faraidCase->latestSnapshot();
        abort_unless($snapshot !== null, 422, 'Kes induk tiada snapshot.');

        $entitlement = $this->findEntitlementInSnapshot($snapshot->result_json, $heir);
        abort_unless(
            $entitlement !== null && $entitlement['status'] === 'ELIGIBLE' && ($entitlement['amount_sen'] ?? 0) > 0,
            422,
            'Waris asal tidak layak (share sifar / tersekat) — tidak boleh dijadikan kes Munasakhat.',
        );

        $exists = FaraidCase::query()
            ->where('parent_case_id', $faraidCase->id)
            ->where('origin_entitlement_id', $heir->id)
            ->exists();
        abort_if($exists, 422, 'Entitlement ini sudah menjadi kes Munasakhat.');

        $user = $request->user();
        $deceased = HeirType::from($heir->heir_type);

        $child = DB::transaction(function () use ($user, $faraidCase, $heir, $snapshot, $entitlement, $deceased) {
            $child = OrgSequenceNumber::createWithNextNumber(
                FaraidCase::class,
                $user->organization_id,
                'case_number',
                'FRD',
                fn (string $caseNumber) => FaraidCase::create([
                    'organization_id' => $user->organization_id,
                    'owner_id' => $user->id,
                    'case_number' => $caseNumber,
                    'status' => 'draft',
                    'mode' => 'named',
                    'parent_case_id' => $faraidCase->id,
                    'origin_entitlement_id' => $heir->id,
                    'origin_snapshot_id' => $snapshot->id,
                    'death_sequence' => $faraidCase->death_sequence + 1,
                    'deceased_gender' => $deceased->sex()->value,
                    'rule_profile_key' => SelangorMaisSyafiiV1::KEY,
                    'net_estate_status' => 'unresolved',
                    'wasiat_validation_status' => 'NONE',
                    'wasiat_beneficiary_is_heir' => 'UNKNOWN',
                    'wasiat_heirs_consented' => 'UNKNOWN',
                    'harta_sepencarian_claim_status' => 'NONE',
                ]),
            );

            // docs/adr.md ADR-061 #7/#8 — INHERITED_ENTITLEMENT asset,
            // snapped at link time from the parent's latest snapshot.
            $child->assets()->create([
                'type' => 'INHERITED_ENTITLEMENT',
                'description' => "Pusaka dari {$faraidCase->case_number}",
                'estimated_value_sen' => $entitlement['amount_sen'],
                'estate_status' => 'INCLUDED',
                'ownership_numerator' => 1,
                'ownership_denominator' => 1,
                'source_reference' => "snapshot#{$snapshot->id}",
            ]);

            return $child;
        });

        $child->load('heirs', 'assets', 'obligations', 'snapshots');

        return response()->json(['faraid_case' => $child], 201);
    }

    /**
     * @param  array<string, mixed>  $resultJson
     * @return array<string, mixed>|null
     */
    private function findEntitlementInSnapshot(array $resultJson, FaraidCaseHeir $heir): ?array
    {
        $heirs = $resultJson['heirs'] ?? [];
        foreach ($heirs as $row) {
            if (($row['name'] ?? null) === $heir->person_name && ($row['heir_type'] ?? null) === $heir->heir_type) {
                return $row;
            }
        }

        return null;
    }
}
