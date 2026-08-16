<?php

namespace App\Http\Controllers;

use App\Faraid\Domain\CalculationInput;
use App\Faraid\Domain\CalculationResult;
use App\Faraid\Domain\CalculationStatus;
use App\Faraid\Domain\DeceasedGender;
use App\Faraid\Domain\FaraidEngine;
use App\Faraid\Domain\HeirInput;
use App\Faraid\Domain\HeirResult;
use App\Faraid\Domain\HeirType;
use App\Faraid\Domain\ImpedimentDetermination;
use App\Faraid\Domain\ImpedimentType;
use App\Faraid\Domain\Invariants;
use App\Faraid\Domain\MoneyAllocator;
use App\Faraid\Domain\Rational;
use App\Faraid\Domain\RuleProfile;
use App\Faraid\Domain\Rules\RuleExplanations;
use App\Faraid\Profiles\SelangorMaisSyafiiV1;
use App\Models\FaraidCalculationSnapshot;
use App\Models\FaraidCase;
use App\Models\FaraidCaseHeir;
use App\Models\FaraidRuleSource;
use App\Services\FaraidNetEstateCalculator;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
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
    private const ASSET_TYPES = ['CASH', 'BANK', 'PROPERTY', 'VEHICLE', 'INVESTMENT', 'KWSP', 'TAKAFUL', 'OTHER'];

    private const ASSET_STATUSES = ['INCLUDED', 'EXCLUDED', 'PENDING_REVIEW'];

    private const OBLIGATION_TYPES = ['FUNERAL', 'BANK', 'PERSONAL', 'ZAKAT', 'NAZAR', 'OTHER'];

    private const OBLIGATION_STATUSES = ['CONFIRMED', 'DISPUTED', 'PENDING'];

    private const WASIAT_VALIDATION_STATUSES = ['NONE', 'VALIDATED', 'PENDING', 'DISPUTED'];

    private const WASIAT_BENEFICIARY_STATUSES = ['YES', 'NO', 'UNKNOWN'];

    private const WASIAT_CONSENT_STATUSES = ['YES', 'NO', 'NOT_APPLICABLE', 'UNKNOWN'];

    private const HARTA_SEPENCARIAN_STATUSES = ['NONE', 'PENDING', 'CONFIRMED', 'REJECTED'];

    private const IMPEDIMENT_TYPES = ['MURDER', 'DIFFERENT_RELIGION', 'APOSTASY', 'SLAVERY_LEGACY'];

    private const IMPEDIMENT_DETERMINATIONS = ['CONFIRMED_BY_AUTHORITY', 'DISPUTED', 'UNKNOWN'];

    public function calculate(Request $request)
    {
        $input = $this->buildInput($request);
        $result = FaraidEngine::calculate($input, SelangorMaisSyafiiV1::make());

        if ($result->status === CalculationStatus::INPUT_ERROR) {
            return response()->json(['status' => $result->status->value, 'warnings' => $result->warnings], 422);
        }

        $violations = Invariants::check($result);
        abort_if($violations !== [], 500, 'Faraid engine produced an invariant-violating result: '.implode('; ', $violations));

        $user = $request->user();

        $case = DB::transaction(function () use ($user, $input, $result) {
            $case = FaraidCase::create([
                'owner_id' => $user->id,
                'case_number' => $this->nextCaseNumber($user->organization_id),
                'status' => $result->status === CalculationStatus::CALCULATED ? 'calculated' : 'review_required',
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
            ]);

            foreach ($input->heirCounts as $heirTypeValue => $count) {
                if ($count > 0) {
                    FaraidCaseHeir::create([
                        'case_id' => $case->id,
                        'heir_type' => $heirTypeValue,
                        'count' => $count,
                    ]);
                }
            }
            $this->persistImpedimentDeclaredHeirs($case, $input);

            $inputJson = $this->serializeInput($input);

            FaraidCalculationSnapshot::create([
                'case_id' => $case->id,
                'engine_version' => FaraidEngine::VERSION,
                'rule_profile_version' => SelangorMaisSyafiiV1::VERSION,
                'input_hash' => hash('sha256', json_encode($inputJson)),
                'input_json' => $inputJson,
                'result_json' => $this->serializeResult($result),
                'created_by' => $user->id,
            ]);

            return $case;
        });

        $case->load('heirs', 'snapshots');

        return response()->json([
            'case' => $case,
            'result' => $this->serializeResult($result),
        ], 201);
    }

    /**
     * PRD §31.2 — live preview while the stepper is being filled in, no
     * persistence. Same engine call and Invariants guard as calculate().
     */
    public function validateCalculation(Request $request)
    {
        $input = $this->buildInput($request);
        $result = FaraidEngine::calculate($input, SelangorMaisSyafiiV1::make());

        if ($result->status !== CalculationStatus::INPUT_ERROR) {
            $violations = Invariants::check($result);
            abort_if($violations !== [], 500, 'Faraid engine produced an invariant-violating result: '.implode('; ', $violations));
        }

        return response()->json(['result' => $this->serializeResult($result)]);
    }

    /**
     * PRD §31.3, §7 IA "Rule / Source Information" — only one profile
     * exists today (ADR-049 #7), but the endpoint itself must exist so the
     * frontend never hard-codes the active rule version (§4.1's own V1
     * scope item, unwired until now — ADR-054 #4).
     */
    public function profiles(Request $request)
    {
        return response()->json(['profiles' => [$this->serializeProfile(SelangorMaisSyafiiV1::make())]]);
    }

    public function showProfile(Request $request, string $key)
    {
        abort_unless($key === SelangorMaisSyafiiV1::KEY, 404);

        $profile = $this->serializeProfile(SelangorMaisSyafiiV1::make());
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

    /**
     * @return array<string, mixed>
     */
    private function serializeProfile(RuleProfile $profile): array
    {
        return [
            'key' => $profile->key,
            'version' => $profile->version,
            'akdariyyah_enabled' => $profile->akdariyyahEnabled,
            'engine_version' => FaraidEngine::VERSION,
        ];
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

        $faraidCase->load('heirs', 'assets', 'obligations', 'snapshots', 'reviewer:id,name');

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
        ]);

        $user = $request->user();

        $case = FaraidCase::create([
            'owner_id' => $user->id,
            'case_number' => $this->nextCaseNumber($user->organization_id),
            'status' => 'draft',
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
        ]);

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

        $data = $request->validate(array_merge([
            'deceased_gender' => ['required', new Enum(DeceasedGender::class)],
            'heirs' => ['required', 'array'],
            'heirs.*.type' => ['required', new Enum(HeirType::class)],
            'heirs.*.count' => ['required', 'integer', 'min:0'],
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
        ], $this->impedimentValidationRules()));

        if ($locked) {
            abort_if(
                $data['deceased_gender'] !== $faraidCase->deceased_gender,
                422,
                'Jantina si mati tidak boleh diubah selepas kes dikunci. Cipta kes baharu.',
            );
            abort_unless(
                $this->heirsMatchExisting($data['heirs'], $faraidCase),
                422,
                'Senarai waris tidak boleh diubah selepas kes dikunci. Cipta kes baharu.',
            );
        }

        DB::transaction(function () use ($faraidCase, $data, $locked) {
            if (! $locked) {
                $faraidCase->deceased_gender = $data['deceased_gender'];
                $faraidCase->heirs()->delete();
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

            $faraidCase->assets()->delete();
            foreach ($data['assets'] ?? [] as $asset) {
                $faraidCase->assets()->create($asset);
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

        $heirs = $faraidCase->heirs
            ->map(fn (FaraidCaseHeir $heir) => new HeirInput(
                HeirType::from($heir->heir_type),
                $heir->count,
                $heir->impediment_type !== null ? ImpedimentType::from($heir->impediment_type) : null,
                $heir->impediment_determination !== null ? ImpedimentDetermination::from($heir->impediment_determination) : null,
            ))
            ->all();
        $input = new CalculationInput(DeceasedGender::from($faraidCase->deceased_gender), $heirs);

        $result = FaraidEngine::calculate($input, SelangorMaisSyafiiV1::make());

        if ($result->status === CalculationStatus::INPUT_ERROR) {
            return response()->json(['status' => $result->status->value, 'warnings' => $result->warnings], 422);
        }

        $violations = Invariants::check($result);
        abort_if($violations !== [], 500, 'Faraid engine produced an invariant-violating result: '.implode('; ', $violations));

        $estate = (new FaraidNetEstateCalculator)->calculate($faraidCase);

        $serialized = $this->serializeResult($result);
        if ($estate['is_final'] && $estate['net_estate_sen'] !== null) {
            $serialized = $this->applyConservedAmounts($serialized, $result, $estate['net_estate_sen']);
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

            $inputJson = array_merge($this->serializeInput($input), [
                'assets' => $this->assetsToArray($faraidCase->assets),
                'obligations' => $this->obligationsToArray($faraidCase->obligations),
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
     * PRD §13, ADR-051. Only entries carrying a declared impediment — clean
     * (no-impediment) counts are already persisted by the caller's own
     * heirCounts loop, same as before ADR-051.
     */
    private function persistImpedimentDeclaredHeirs(FaraidCase $case, CalculationInput $input): void
    {
        foreach ($input->heirs as $heir) {
            if ($heir->impedimentType === null) {
                continue;
            }
            FaraidCaseHeir::create([
                'case_id' => $case->id,
                'heir_type' => $heir->type->value,
                'count' => $heir->count,
                'impediment_type' => $heir->impedimentType->value,
                'impediment_determination' => $heir->impedimentDetermination->value,
            ]);
        }
    }

    /**
     * Grouped by (type, impediment_type, impediment_determination) rather
     * than type alone — an impediment declaration is part of "the heir list"
     * for lock-freeze purposes (ADR-050 #8), same as a plain count change.
     *
     * @param  array<int, array{type: string, count: int, impediment_type?: string|null, impediment_determination?: string|null}>  $submittedHeirs
     */
    private function heirsMatchExisting(array $submittedHeirs, FaraidCase $faraidCase): bool
    {
        $key = fn (string $type, ?string $impedimentType, ?string $impedimentDetermination) => implode('|', [$type, $impedimentType ?? '', $impedimentDetermination ?? '']);

        $existing = $faraidCase->heirs()->get()
            ->reduce(function (array $carry, FaraidCaseHeir $heir) use ($key) {
                $k = $key($heir->heir_type, $heir->impediment_type, $heir->impediment_determination);
                $carry[$k] = ($carry[$k] ?? 0) + $heir->count;

                return $carry;
            }, []);

        $submitted = [];
        foreach ($submittedHeirs as $heir) {
            if ($heir['count'] > 0) {
                $k = $key($heir['type'], $heir['impediment_type'] ?? null, $heir['impediment_determination'] ?? null);
                $submitted[$k] = ($submitted[$k] ?? 0) + $heir['count'];
            }
        }

        ksort($existing);
        ksort($submitted);

        return $existing === $submitted;
    }

    /**
     * docs/adr.md ADR-050 #3. Overrides the fraction-only floor-approx
     * amounts (deriveAmountSen(), still used by calculate()/validate()
     * below for the no-estate-module display case) with MoneyAllocator's
     * exact-conservation amounts — every heir plus the residue (if any),
     * so the total always sums to exactly $netEstateSen.
     *
     * @param  array<string, mixed>  $serialized
     * @return array<string, mixed>
     */
    private function applyConservedAmounts(array $serialized, CalculationResult $result, int $netEstateSen): array
    {
        $shares = [];
        foreach ($result->heirs as $i => $heir) {
            $shares[$i] = $heir->finalShare ?? Rational::zero();
        }
        if ($result->residueShare !== null) {
            $shares['residue'] = $result->residueShare;
        }

        if ($shares === []) {
            $serialized['net_estate_sen'] = $netEstateSen;

            return $serialized;
        }

        $amounts = MoneyAllocator::allocate($shares, $netEstateSen);

        foreach ($serialized['heirs'] as $i => &$heirRow) {
            $heirRow['amount_sen'] = $amounts[$i] ?? 0;
        }
        unset($heirRow);

        if (array_key_exists('residue', $amounts)) {
            $serialized['residue_amount_sen'] = $amounts['residue'];
        }

        $serialized['net_estate_sen'] = $netEstateSen;

        return $serialized;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function assetsToArray(Collection $assets): array
    {
        return $assets->map(fn ($asset) => [
            'type' => $asset->type,
            'description' => $asset->description,
            'estimated_value_sen' => $asset->estimated_value_sen,
            'estate_status' => $asset->estate_status,
            'ownership_numerator' => $asset->ownership_numerator,
            'ownership_denominator' => $asset->ownership_denominator,
            'source_reference' => $asset->source_reference,
        ])->all();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function obligationsToArray(Collection $obligations): array
    {
        return $obligations->map(fn ($obligation) => [
            'type' => $obligation->type,
            'amount_sen' => $obligation->amount_sen,
            'status' => $obligation->status,
            'reference' => $obligation->reference,
        ])->all();
    }

    private function buildInput(Request $request): CalculationInput
    {
        $data = $request->validate(array_merge([
            'deceased_gender' => ['required', new Enum(DeceasedGender::class)],
            'heirs' => ['required', 'array', 'min:1'],
            'heirs.*.type' => ['required', new Enum(HeirType::class)],
            'heirs.*.count' => ['required', 'integer', 'min:0'],
            'net_estate_sen' => ['nullable', 'integer', 'min:0'],
        ], $this->impedimentValidationRules()));

        $heirs = array_map(fn (array $heir) => $this->toHeirInput($heir), $data['heirs']);

        return new CalculationInput(
            DeceasedGender::from($data['deceased_gender']),
            $heirs,
            $data['net_estate_sen'] ?? null,
        );
    }

    /**
     * PRD §13, ADR-051 — shared between calculate()/validate() (buildInput())
     * and update() (draft-then-lock's heir replace). `required_with` resolves
     * per array index for wildcard rules, so a heir row with only one of the
     * two impediment fields set fails validation without needing a closure.
     *
     * @return array<string, array<int, mixed>>
     */
    private function impedimentValidationRules(): array
    {
        return [
            'heirs.*.impediment_type' => ['nullable', Rule::in(self::IMPEDIMENT_TYPES), 'required_with:heirs.*.impediment_determination'],
            'heirs.*.impediment_determination' => ['nullable', Rule::in(self::IMPEDIMENT_DETERMINATIONS), 'required_with:heirs.*.impediment_type'],
        ];
    }

    /**
     * @param  array{type: string, count: int, impediment_type?: string|null, impediment_determination?: string|null}  $heir
     */
    private function toHeirInput(array $heir): HeirInput
    {
        return new HeirInput(
            HeirType::from($heir['type']),
            $heir['count'],
            isset($heir['impediment_type']) ? ImpedimentType::from($heir['impediment_type']) : null,
            isset($heir['impediment_determination']) ? ImpedimentDetermination::from($heir['impediment_determination']) : null,
        );
    }

    private function nextCaseNumber(int $organizationId): string
    {
        $sequence = FaraidCase::withoutGlobalScopes()->where('organization_id', $organizationId)->count() + 1;

        return sprintf('FRD-%05d', $sequence);
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeInput(CalculationInput $input): array
    {
        $impedimentDeclarations = [];
        foreach ($input->heirs as $heir) {
            if ($heir->impedimentType !== null) {
                $impedimentDeclarations[] = [
                    'heir_type' => $heir->type->value,
                    'count' => $heir->count,
                    'impediment_type' => $heir->impedimentType->value,
                    'impediment_determination' => $heir->impedimentDetermination->value,
                ];
            }
        }

        return [
            'deceased_gender' => $input->deceasedGender->value,
            'heirs' => $input->heirCounts,
            // PRD §26/NFR-05 auditability — kept separate from `heirs`
            // (which stays the plain type=>count map every existing
            // snapshot reader already expects) rather than reshaping it.
            'heirs_with_impediment' => $impedimentDeclarations,
            'net_estate_sen' => $input->netEstateSen,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeResult(CalculationResult $result): array
    {
        $netEstateSen = $result->netEstateSen;

        return [
            'status' => $result->status->value,
            'profile' => $result->profile,
            'profile_version' => $result->profileVersion,
            'heirs' => array_map(fn ($heir) => $this->serializeHeir($heir, $netEstateSen), $result->heirs),
            'blocked_heirs' => array_map(fn ($heir) => $this->serializeHeir($heir, $netEstateSen), $result->blockedHeirs),
            'case_flags' => $result->caseFlags,
            'assumptions' => $result->assumptions,
            'warnings' => $result->warnings,
            'residue_recipient' => $result->residueRecipient,
            'residue_share' => $result->residueShare !== null ? $this->serializeRational($result->residueShare) : null,
            'residue_amount_sen' => $result->residueAmountSen ?? $this->deriveAmountSen($result->residueShare, $netEstateSen),
            'net_estate_sen' => $netEstateSen,
            'trace' => array_map(fn ($entry) => [
                'sequence' => $entry->sequence,
                'stage' => $entry->stage,
                'message_key' => $entry->messageKey,
                'rule_id' => $entry->ruleId,
                'data' => $entry->data,
                'source_ids' => $entry->sourceIds,
            ], $result->trace),
            'source_ids' => $result->sourceIds,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeHeir(HeirResult $heir, ?int $netEstateSen): array
    {
        return [
            'heir_type' => $heir->heirType->value,
            'status' => $heir->status->value,
            'method' => $heir->method?->value,
            'original_share' => $heir->originalShare !== null ? $this->serializeRational($heir->originalShare) : null,
            'final_share' => $heir->finalShare !== null ? $this->serializeRational($heir->finalShare) : null,
            'blocked_by' => $heir->blockedBy?->value,
            'rule_ids' => $heir->ruleIds,
            'explanation_keys' => $heir->explanationKeys,
            'amount_sen' => $heir->amountSen ?? $this->deriveAmountSen($heir->finalShare, $netEstateSen),
        ];
    }

    /**
     * ADR-049 #6 — "papar RM sekali dengan fraction kalau diisi". The domain
     * engine deliberately never computes money amounts itself (Rational.php's
     * own docblock: "Money conversion is a separate later concern") — this is
     * a display-only derivation over the engine's already-verified fraction,
     * never fed back into Invariants::check() or the persisted snapshot.
     * Floor division (PRD §25.2 doesn't mandate a specific rounding rule for
     * V1, and under-distributing by a few sen is safer to display than
     * over-distributing).
     */
    private function deriveAmountSen(?Rational $share, ?int $netEstateSen): ?int
    {
        if ($share === null || $netEstateSen === null || $share->isZero()) {
            return null;
        }

        return intdiv($share->numerator * $netEstateSen, $share->denominator);
    }

    /**
     * @return array{numerator: int, denominator: int, display: string, percentage: float}
     */
    private function serializeRational(Rational $rational): array
    {
        return [
            'numerator' => $rational->numerator,
            'denominator' => $rational->denominator,
            'display' => $rational->toDisplayString(),
            'percentage' => round(($rational->numerator / $rational->denominator) * 100, 4),
        ];
    }
}
