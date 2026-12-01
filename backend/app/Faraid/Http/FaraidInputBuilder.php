<?php

namespace App\Faraid\Http;

use App\Faraid\Domain\AliveAtDeathStatus;
use App\Faraid\Domain\CalculationInput;
use App\Faraid\Domain\DeceasedGender;
use App\Faraid\Domain\HeirInput;
use App\Faraid\Domain\HeirType;
use App\Faraid\Domain\ImpedimentDetermination;
use App\Faraid\Domain\ImpedimentType;
use App\Faraid\Domain\LineageStatus;
use App\Faraid\Domain\NamedHeirInput;
use App\Faraid\Domain\ReligionStatus;
use App\Models\FaraidCase;
use App\Models\FaraidCaseHeir;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;

/**
 * Request validation, domain input reconstruction, heir persistence, and
 * lock-freeze heir equality checks for Faraid endpoints.
 */
final class FaraidInputBuilder
{
    public const IMPEDIMENT_TYPES = ['MURDER', 'DIFFERENT_RELIGION', 'APOSTASY', 'SLAVERY_LEGACY'];

    public const IMPEDIMENT_DETERMINATIONS = ['CONFIRMED_BY_AUTHORITY', 'DISPUTED', 'UNKNOWN'];

    public function buildFromRequest(Request $request): CalculationInput
    {
        $data = $request->validate(array_merge([
            'deceased_gender' => ['required', new Enum(DeceasedGender::class)],
            'heirs' => ['nullable', 'array', 'min:1', 'prohibits:named_heirs'],
            'heirs.*.type' => ['required', new Enum(HeirType::class)],
            'heirs.*.count' => ['required', 'integer', 'min:0'],
            'named_heirs' => ['nullable', 'array', 'min:1', 'prohibits:heirs'],
            'named_heirs.*.type' => ['required', new Enum(HeirType::class)],
            'named_heirs.*.name' => ['nullable', 'string', 'max:255'],
            'named_heirs.*.alive_at_death_status' => ['required', new Enum(AliveAtDeathStatus::class)],
            'named_heirs.*.religion_status' => ['required', new Enum(ReligionStatus::class)],
            'named_heirs.*.lineage_status' => ['required', new Enum(LineageStatus::class)],
            'net_estate_sen' => ['nullable', 'integer', 'min:0'],
        ], $this->impedimentValidationRules()));

        abort_if(! isset($data['heirs']) && ! isset($data['named_heirs']), 422, 'Sediakan senarai waris (heirs atau named_heirs).');

        $heirs = isset($data['heirs'])
            ? array_map(fn (array $heir) => $this->toHeirInput($heir), $data['heirs'])
            : [];

        $namedHeirs = isset($data['named_heirs'])
            ? array_map(fn (array $heir) => $this->toNamedHeirInput($heir), $data['named_heirs'])
            : [];

        return new CalculationInput(
            DeceasedGender::from($data['deceased_gender']),
            $heirs,
            $data['net_estate_sen'] ?? null,
            $namedHeirs,
        );
    }

    public function buildFromCase(FaraidCase $faraidCase): CalculationInput
    {
        $heirs = [];
        $namedHeirs = [];

        foreach ($faraidCase->heirs as $heir) {
            if ($heir->person_name !== null) {
                $namedHeirs[] = new NamedHeirInput(
                    HeirType::from($heir->heir_type),
                    $heir->person_name,
                    AliveAtDeathStatus::from($heir->alive_at_death_status),
                    ReligionStatus::from($heir->religion_status),
                    LineageStatus::from($heir->lineage_status),
                    $heir->impediment_type !== null ? ImpedimentType::from($heir->impediment_type) : null,
                    $heir->impediment_determination !== null ? ImpedimentDetermination::from($heir->impediment_determination) : null,
                );

                continue;
            }

            $heirs[] = new HeirInput(
                HeirType::from($heir->heir_type),
                $heir->count,
                $heir->impediment_type !== null ? ImpedimentType::from($heir->impediment_type) : null,
                $heir->impediment_determination !== null ? ImpedimentDetermination::from($heir->impediment_determination) : null,
            );
        }

        return new CalculationInput(
            DeceasedGender::from($faraidCase->deceased_gender),
            $heirs,
            null,
            $namedHeirs,
        );
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function impedimentValidationRules(): array
    {
        return [
            'heirs.*.impediment_type' => ['nullable', Rule::in(self::IMPEDIMENT_TYPES), 'required_with:heirs.*.impediment_determination'],
            'heirs.*.impediment_determination' => ['nullable', Rule::in(self::IMPEDIMENT_DETERMINATIONS), 'required_with:heirs.*.impediment_type'],
            'named_heirs.*.impediment_type' => ['nullable', Rule::in(self::IMPEDIMENT_TYPES), 'required_with:named_heirs.*.impediment_determination'],
            'named_heirs.*.impediment_determination' => ['nullable', Rule::in(self::IMPEDIMENT_DETERMINATIONS), 'required_with:named_heirs.*.impediment_type'],
        ];
    }

    public function persistCalculatedHeirs(FaraidCase $case, CalculationInput $input): void
    {
        if ($input->namedHeirs === []) {
            foreach ($input->heirCounts as $heirTypeValue => $count) {
                if ($count > 0) {
                    FaraidCaseHeir::create([
                        'case_id' => $case->id,
                        'heir_type' => $heirTypeValue,
                        'count' => $count,
                    ]);
                }
            }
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

            return;
        }

        foreach ($input->namedHeirs as $named) {
            FaraidCaseHeir::create([
                'case_id' => $case->id,
                'heir_type' => $named->type->value,
                'count' => 1,
                'person_name' => $named->name,
                'alive_at_death_status' => $named->aliveAtDeath->value,
                'religion_status' => $named->religionStatus->value,
                'lineage_status' => $named->lineageStatus->value,
                'impediment_type' => $named->impedimentType?->value,
                'impediment_determination' => $named->impedimentDetermination?->value,
            ]);
        }
    }

    /**
     * @param  array<int, array{type: string, count: int, impediment_type?: string|null, impediment_determination?: string|null}>  $submittedHeirs
     */
    public function heirsMatchExisting(array $submittedHeirs, FaraidCase $faraidCase): bool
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
     * @param  array<int, array{type: string, name?: string|null, alive_at_death_status: string, religion_status: string, lineage_status: string, impediment_type?: string|null, impediment_determination?: string|null}>  $submittedHeirs
     */
    public function namedHeirsMatchExisting(array $submittedHeirs, FaraidCase $faraidCase): bool
    {
        $key = fn (array $h) => implode('|', [
            $h['type'],
            $h['name'] ?? '',
            $h['alive_at_death_status'],
            $h['religion_status'],
            $h['lineage_status'],
            $h['impediment_type'] ?? '',
            $h['impediment_determination'] ?? '',
        ]);

        $existing = $faraidCase->heirs()->get()
            ->filter(fn (FaraidCaseHeir $heir) => $heir->person_name !== null)
            ->map(fn (FaraidCaseHeir $heir) => $key([
                'type' => $heir->heir_type,
                'name' => $heir->person_name,
                'alive_at_death_status' => $heir->alive_at_death_status,
                'religion_status' => $heir->religion_status,
                'lineage_status' => $heir->lineage_status,
                'impediment_type' => $heir->impediment_type,
                'impediment_determination' => $heir->impediment_determination,
            ]))
            ->sort()
            ->values()
            ->all();

        $submitted = collect($submittedHeirs)->map($key)->sort()->values()->all();

        return $existing === $submitted;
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

    /**
     * @param  array{type: string, name?: string|null, alive_at_death_status: string, religion_status: string, lineage_status: string, impediment_type?: string|null, impediment_determination?: string|null}  $heir
     */
    private function toNamedHeirInput(array $heir): NamedHeirInput
    {
        return new NamedHeirInput(
            HeirType::from($heir['type']),
            $heir['name'] ?? null,
            AliveAtDeathStatus::from($heir['alive_at_death_status']),
            ReligionStatus::from($heir['religion_status']),
            LineageStatus::from($heir['lineage_status']),
            isset($heir['impediment_type']) ? ImpedimentType::from($heir['impediment_type']) : null,
            isset($heir['impediment_determination']) ? ImpedimentDetermination::from($heir['impediment_determination']) : null,
        );
    }
}
