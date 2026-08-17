<?php

namespace Tests\Unit\Faraid;

use App\Faraid\Domain\ResiduePolicy\SelangorBaitulmalResiduePolicy;
use App\Faraid\Domain\Rules\AsabahResolver;
use App\Faraid\Domain\Rules\FardResolver;
use App\Faraid\Domain\Rules\HijabResolver;
use App\Faraid\Domain\Rules\RuleExplanations;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * docs/adr.md ADR-057 — full-coverage guard for the rule explanation
 * register. The canonical rule-ID set is derived from the resolvers'
 * constants via reflection (so the map can't drift from the actual
 * constants) plus the explicit SPECIAL and IMPEDIMENT literal IDs the
 * FaraidEngine emits (they're string literals, not constants — see
 * FaraidEngine.php buildAkdariyyahResult/buildAulResult etc.).
 */
class RuleExplanationsTest extends TestCase
{
    /**
     * The dynamic IMPEDIMENT-{TYPE}-DISQUALIFIED-001 IDs, one per
     * ImpedimentType (FaraidEngine::resolveConfirmedImpediments builds the
     * ruleId as "IMPEDIMENT-{$type}-DISQUALIFIED-001").
     *
     * @return list<string>
     */
    private static function impedimentRuleIds(): array
    {
        return array_map(
            fn (string $type) => "IMPEDIMENT-{$type}-DISQUALIFIED-001",
            ['MURDER', 'DIFFERENT_RELIGION', 'APOSTASY', 'SLAVERY_LEGACY'],
        );
    }

    /**
     * @return list<string>
     */
    private static function canonicalRuleIds(): array
    {
        $constants = [];
        foreach ([FardResolver::class, HijabResolver::class, AsabahResolver::class] as $class) {
            $reflection = new ReflectionClass($class);
            foreach ($reflection->getConstants() as $value) {
                if (is_string($value)) {
                    $constants[] = $value;
                }
            }
        }
        $constants[] = SelangorBaitulmalResiduePolicy::RULE_ID;

        // The 11 SPECIAL-* literals the engine emits (FaraidEngine.php):
        return array_merge($constants, [
            'SPECIAL-AUL-001',
            'SPECIAL-UMARIYYATAIN-MOTHER-001',
            'SPECIAL-UMARIYYATAIN-FATHER-001',
            'SPECIAL-MUSYTARIKAH-POOL-001',
            'SPECIAL-GRANDFATHER-SIBLINGS-MUQASAMAH-001',
            'SPECIAL-GRANDFATHER-SIBLINGS-RESIDUE-001',
            'SPECIAL-SIBLING-PATERNAL-TIER-BLOCKED-001',
            'SPECIAL-AKDARIYYAH-HUSBAND-001',
            'SPECIAL-AKDARIYYAH-MOTHER-001',
            'SPECIAL-AKDARIYYAH-GRANDFATHER-001',
            'SPECIAL-AKDARIYYAH-SISTER-001',
        ], self::impedimentRuleIds());
    }

    public function test_every_emitted_rule_id_has_an_entry(): void
    {
        foreach (self::canonicalRuleIds() as $ruleId) {
            $this->assertArrayHasKey($ruleId, RuleExplanations::ALL, "Rule ID {$ruleId} is emitted by the engine but has no explanation entry.");
        }
    }

    public function test_register_has_no_orphan_entries(): void
    {
        $canonical = self::canonicalRuleIds();
        foreach (RuleExplanations::ALL as $ruleId => $entry) {
            $this->assertContains($ruleId, $canonical, "Rule ID {$ruleId} has an explanation entry but no engine rule emits it (orphan).");
        }
    }

    public function test_total_rule_count_is_62(): void
    {
        // 58 (ADR-057 + ADR-059) + 4 this build: RULE_PATERNAL_SISTER_COMPLEMENT,
        // RULE_PATERNAL_SISTER_EXHAUSTED, RULE_SIBLING_BLOCKED_BY_SONS_SON,
        // SPECIAL-SIBLING-PATERNAL-TIER-BLOCKED-001.
        $this->assertCount(62, RuleExplanations::ALL);
    }

    public function test_every_entry_has_name_explanation_and_non_empty_source_ids(): void
    {
        foreach (RuleExplanations::ALL as $ruleId => $entry) {
            $this->assertArrayHasKey('name', $entry, "{$ruleId} missing name");
            $this->assertArrayHasKey('explanation', $entry, "{$ruleId} missing explanation");
            $this->assertArrayHasKey('source_ids', $entry, "{$ruleId} missing source_ids");

            $this->assertNotSame('', $entry['name'], "{$ruleId} has empty name");
            $this->assertNotSame('', $entry['explanation'], "{$ruleId} has empty explanation");
            $this->assertNotEmpty($entry['source_ids'], "{$ruleId} has empty source_ids");
        }
    }

    public function test_get_returns_entry_or_null(): void
    {
        $this->assertNotNull(RuleExplanations::get('FARD-HUSBAND-NORMAL-001'));
        $this->assertNull(RuleExplanations::get('FARD-NO-SUCH-RULE-999'));
    }
}
