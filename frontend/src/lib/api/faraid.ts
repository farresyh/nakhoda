import { leaderFetch, type Paginated } from "./helpers";

// docs/adr.md ADR-049 — Faraid Calculator, Release 1A. Mirrors the backend
// FaraidController's hand-written JSON contract exactly (snake_case, see
// backend/app/Faraid/Http/FaraidCaseSerializer.php) —
// keep the two in sync by hand, same as FEATURE_MODULES.

export type FaraidDeceasedGender = "MALE" | "FEMALE";

// PRD-faraid.md §8.1-§8.3's full V1 taxonomy — kept as the complete 23-case
// union to match the backend HeirType enum exactly (case detail/result
// display need every value, even ones the input picker no longer offers).
// docs/adr.md ADR-054/ADR-055: 17 of 23 are exposed as inputs and computed
// for at least some case shapes today (SONS_SON/SONS_DAUGHTER since ADR-055
// slice 1 — isolated cases only, other combinations still UNSUPPORTED_CASE
// server-side); the 6 remote-agnate types are deliberately NOT offered as
// inputs (FARAID_HEIR_TYPES' engineSupported: false below) per PRD §8.3's
// own instruction to only expose "verified practical categories" in V1.
export type FaraidHeirType =
  | "HUSBAND" | "WIFE" | "FATHER" | "MOTHER" | "SON" | "DAUGHTER"
  | "PATERNAL_GRANDFATHER" | "PATERNAL_GRANDMOTHER" | "MATERNAL_GRANDMOTHER" | "SONS_SON" | "SONS_DAUGHTER"
  | "FULL_BROTHER" | "PATERNAL_BROTHER" | "MATERNAL_BROTHER"
  | "FULL_SISTER" | "PATERNAL_SISTER" | "MATERNAL_SISTER"
  | "FULL_BROTHERS_SON" | "PATERNAL_BROTHERS_SON"
  | "FATHERS_FULL_BROTHER" | "FATHERS_PATERNAL_BROTHER"
  | "FATHERS_FULL_BROTHERS_SON" | "FATHERS_PATERNAL_BROTHERS_SON";

export type FaraidHeirTypeMeta = {
  type: FaraidHeirType;
  label: string;
  group: "main" | "alternate" | "secondary";
  // "toggle" = single-selection 0/1 (HeirType::maxCount() === 1 on the
  // backend); "counter" = unbounded 0+.
  input: "toggle" | "counter";
  // HUSBAND/WIFE only make sense against the opposite deceased gender
  // (CalculationInput::validate() 422s the wrong one server-side too —
  // this is a UI convenience, not the only guard).
  onlyForDeceased?: FaraidDeceasedGender;
  // docs/adr.md ADR-054 #1/#2. Omitted = true. false means the backend
  // engine (FaraidEngine::SUPPORTED_TYPES) always resolves this type to
  // UNSUPPORTED_CASE today — kept in this list (so labels/case-detail
  // display stay complete for any pre-existing data) but filtered out of
  // every heir-picking UI (grid + impediment declarations) so a user can't
  // pick something the server can't compute. SONS_SON/SONS_DAUGHTER is a
  // temporary flip pending ADR-054 #1's build (PRD §12.7 mandates V1
  // support); the 6 remote-agnate types are a permanent UI cut per PRD
  // §8.3's own instruction ("UI should only expose verified practical
  // categories for V1"), not a temporary gap.
  engineSupported?: boolean;
};

export const FARAID_HEIR_TYPES: FaraidHeirTypeMeta[] = [
  { type: "HUSBAND", label: "Suami", group: "main", input: "toggle", onlyForDeceased: "FEMALE" },
  { type: "WIFE", label: "Isteri", group: "main", input: "counter", onlyForDeceased: "MALE" },
  { type: "FATHER", label: "Bapa", group: "main", input: "toggle" },
  { type: "MOTHER", label: "Ibu", group: "main", input: "toggle" },
  { type: "SON", label: "Anak Lelaki", group: "main", input: "counter" },
  { type: "DAUGHTER", label: "Anak Perempuan", group: "main", input: "counter" },
  { type: "PATERNAL_GRANDFATHER", label: "Datuk (Bapa kepada Bapa)", group: "alternate", input: "toggle" },
  { type: "PATERNAL_GRANDMOTHER", label: "Nenek (Ibu kepada Bapa)", group: "alternate", input: "toggle" },
  { type: "MATERNAL_GRANDMOTHER", label: "Nenek (Ibu kepada Ibu)", group: "alternate", input: "toggle" },
  // docs/adr.md ADR-055 slice 1 — engine now computes the isolated (no
  // daughter/father/paternal-grandfather/sibling) cases for real; other
  // combinations still fail safe to UNSUPPORTED_CASE server-side rather
  // than being hidden client-side (same bar as e.g. grandfather+sibling
  // combinations, which were never UI-gated either).
  { type: "SONS_SON", label: "Cucu Lelaki (Anak Lelaki kepada Anak Lelaki)", group: "alternate", input: "counter" },
  { type: "SONS_DAUGHTER", label: "Cucu Perempuan (Anak Perempuan kepada Anak Lelaki)", group: "alternate", input: "counter" },
  { type: "FULL_BROTHER", label: "Saudara Lelaki Seibu Sebapa", group: "secondary", input: "counter" },
  { type: "PATERNAL_BROTHER", label: "Saudara Lelaki Sebapa", group: "secondary", input: "counter" },
  { type: "MATERNAL_BROTHER", label: "Saudara Lelaki Seibu", group: "secondary", input: "counter" },
  { type: "FULL_SISTER", label: "Saudara Perempuan Seibu Sebapa", group: "secondary", input: "counter" },
  { type: "PATERNAL_SISTER", label: "Saudara Perempuan Sebapa", group: "secondary", input: "counter" },
  { type: "MATERNAL_SISTER", label: "Saudara Perempuan Seibu", group: "secondary", input: "counter" },
  { type: "FULL_BROTHERS_SON", label: "Anak Saudara Lelaki (anak kepada Saudara Lelaki Seibu Sebapa)", group: "secondary", input: "counter", engineSupported: false },
  { type: "PATERNAL_BROTHERS_SON", label: "Anak Saudara Lelaki (anak kepada Saudara Lelaki Sebapa)", group: "secondary", input: "counter", engineSupported: false },
  { type: "FATHERS_FULL_BROTHER", label: "Bapa Saudara (Saudara Lelaki Seibu Sebapa kepada Bapa)", group: "secondary", input: "counter", engineSupported: false },
  { type: "FATHERS_PATERNAL_BROTHER", label: "Bapa Saudara (Saudara Lelaki Sebapa kepada Bapa)", group: "secondary", input: "counter", engineSupported: false },
  { type: "FATHERS_FULL_BROTHERS_SON", label: "Sepupu (anak kepada Bapa Saudara Seibu Sebapa)", group: "secondary", input: "counter", engineSupported: false },
  { type: "FATHERS_PATERNAL_BROTHERS_SON", label: "Sepupu (anak kepada Bapa Saudara Sebapa)", group: "secondary", input: "counter", engineSupported: false },
];

export const FARAID_HEIR_TYPE_LABELS: Record<FaraidHeirType, string> = Object.fromEntries(
  FARAID_HEIR_TYPES.map((h) => [h.type, h.label])
) as Record<FaraidHeirType, string>;

export type FaraidRational = {
  numerator: number;
  denominator: number;
  display: string;
  percentage: number;
};

// docs/adr.md ADR-051, PRD-faraid.md §13.1/§9. SLAVERY_LEGACY exists on the
// backend enum but is deliberately not offered as a UI option (PRD §3.1/
// §8.4 — "not a practical modern consumer input").
export type FaraidImpedimentType = "MURDER" | "DIFFERENT_RELIGION" | "APOSTASY" | "SLAVERY_LEGACY";
export type FaraidImpedimentDetermination = "CONFIRMED_BY_AUTHORITY" | "DISPUTED" | "UNKNOWN";

// Covers all 4 backend values for display purposes — the input UI
// (FaraidImpedimentDeclarations) only offers the first 3 (PRD §3.1/§8.4).
export const FARAID_IMPEDIMENT_TYPE_LABELS: Record<FaraidImpedimentType, string> = {
  MURDER: "Pembunuhan",
  DIFFERENT_RELIGION: "Beza Agama",
  APOSTASY: "Murtad",
  SLAVERY_LEGACY: "Perhambaan (Sejarah)",
};

export const FARAID_IMPEDIMENT_DETERMINATION_LABELS: Record<FaraidImpedimentDetermination, string> = {
  CONFIRMED_BY_AUTHORITY: "Disahkan oleh Pihak Berkuasa",
  DISPUTED: "Dipertikaikan",
  UNKNOWN: "Tidak Diketahui",
};

export type FaraidHeirImpedimentInput = {
  type: FaraidHeirType;
  count: number;
  impediment_type: FaraidImpedimentType;
  impediment_determination: FaraidImpedimentDetermination;
};

// docs/adr.md ADR-060, PRD-faraid.md §9 — one named heir, mirroring the
// backend NamedHeirInput exactly.
export type FaraidAliveAtDeathStatus = "YES" | "NO" | "UNKNOWN";
export type FaraidReligionStatus = "MUSLIM" | "NON_MUSLIM" | "DISPUTED" | "UNKNOWN";
export type FaraidLineageStatus = "CONFIRMED" | "DISPUTED" | "UNKNOWN";

export type FaraidNamedHeirInput = {
  type: FaraidHeirType;
  name?: string | null;
  alive_at_death_status: FaraidAliveAtDeathStatus;
  religion_status: FaraidReligionStatus;
  lineage_status: FaraidLineageStatus;
  impediment_type?: FaraidImpedimentType | null;
  impediment_determination?: FaraidImpedimentDetermination | null;
};

export const FARAID_ALIVE_AT_DEATH_LABELS: Record<FaraidAliveAtDeathStatus, string> = {
  YES: "Hidup",
  NO: "Meninggal sebelum si mati",
  UNKNOWN: "Tidak Diketahui",
};

export const FARAID_RELIGION_LABELS: Record<FaraidReligionStatus, string> = {
  MUSLIM: "Muslim",
  NON_MUSLIM: "Bukan Islam",
  DISPUTED: "Dipertikaikan",
  UNKNOWN: "Tidak Diketahui",
};

export const FARAID_LINEAGE_LABELS: Record<FaraidLineageStatus, string> = {
  CONFIRMED: "Disahkan",
  DISPUTED: "Dipertikaikan",
  UNKNOWN: "Tidak Diketahui",
};

export type FaraidHeirResult = {
  heir_type: FaraidHeirType;
  // docs/adr.md ADR-060 #11 — per-individual results carry the person's
  // name; null in quick mode (grouped by type).
  name: string | null;
  status: "ELIGIBLE" | "BLOCKED" | "DISQUALIFIED" | "REVIEW_REQUIRED";
  method: string | null;
  original_share: FaraidRational | null;
  final_share: FaraidRational | null;
  blocked_by: FaraidHeirType | null;
  rule_ids: string[];
  explanation_keys: string[];
  amount_sen: number | null;
};

export type FaraidCalculationResult = {
  status: "INPUT_ERROR" | "CALCULATED" | "REVIEW_REQUIRED" | "UNSUPPORTED_CASE";
  profile: string;
  profile_version: string;
  heirs: FaraidHeirResult[];
  blocked_heirs: FaraidHeirResult[];
  case_flags: string[];
  assumptions: string[];
  warnings: string[];
  residue_recipient: string | null;
  residue_share: FaraidRational | null;
  residue_amount_sen: number | null;
  net_estate_sen: number | null;
  trace: Array<{
    sequence: number;
    stage: string;
    message_key: string;
    rule_id: string | null;
    data: Record<string, unknown>;
    source_ids: string[];
  }>;
  source_ids: string[];
};

export type FaraidCaseHeirRow = {
  id: number;
  heir_type: FaraidHeirType;
  count: number;
  impediment_type: FaraidImpedimentType | null;
  impediment_determination: FaraidImpedimentDetermination | null;
  // docs/adr.md ADR-060 #6 — null for quick-mode aggregate rows; set for
  // named-mode person rows.
  person_name: string | null;
  alive_at_death_status: FaraidAliveAtDeathStatus | null;
  religion_status: FaraidReligionStatus | null;
  lineage_status: FaraidLineageStatus | null;
};

// docs/adr.md ADR-050 #1/#2 — Release 1B estate workflow types. Mirrors
// FaraidController's validation/serialization exactly.
export type FaraidAssetType = "CASH" | "BANK" | "PROPERTY" | "VEHICLE" | "INVESTMENT" | "KWSP" | "TAKAFUL" | "OTHER";
export type FaraidAssetStatus = "INCLUDED" | "EXCLUDED" | "PENDING_REVIEW";
export type FaraidObligationType = "FUNERAL" | "BANK" | "PERSONAL" | "ZAKAT" | "NAZAR" | "OTHER";
export type FaraidObligationStatus = "CONFIRMED" | "DISPUTED" | "PENDING";
export type FaraidWasiatValidationStatus = "NONE" | "VALIDATED" | "PENDING" | "DISPUTED";
export type FaraidYesNoUnknown = "YES" | "NO" | "UNKNOWN";
export type FaraidConsentStatus = "YES" | "NO" | "NOT_APPLICABLE" | "UNKNOWN";
export type FaraidHartaSepencarianStatus = "NONE" | "PENDING" | "CONFIRMED" | "REJECTED";

export type FaraidAsset = {
  id?: number;
  type: FaraidAssetType;
  description: string;
  estimated_value_sen: number;
  estate_status: FaraidAssetStatus;
  ownership_numerator?: number | null;
  ownership_denominator?: number | null;
  source_reference?: string | null;
};

export type FaraidObligation = {
  id?: number;
  type: FaraidObligationType;
  amount_sen: number;
  status: FaraidObligationStatus;
  reference?: string | null;
};

export type FaraidCase = {
  id: number;
  organization_id: number;
  owner_id: number;
  case_number: string;
  // docs/adr.md ADR-058 — verified_internal = a leader attested the case.
  status: "draft" | "calculated" | "review_required" | "verified_internal";
  // docs/adr.md ADR-060 #5 — per-case input mode (quick | named).
  mode: "quick" | "named";
  deceased_gender: FaraidDeceasedGender;
  rule_profile_key: string;
  net_estate_sen: number | null;
  net_estate_status: "unresolved" | "final";
  wasiat_amount_sen: number | null;
  wasiat_validation_status: FaraidWasiatValidationStatus;
  wasiat_beneficiary_is_heir: FaraidYesNoUnknown;
  wasiat_heirs_consented: FaraidConsentStatus;
  harta_sepencarian_claim_status: FaraidHartaSepencarianStatus;
  harta_sepencarian_confirmed_amount_sen: number | null;
  harta_sepencarian_reference: string | null;
  // docs/adr.md ADR-058 — VERIFIED_INTERNAL review stamp.
  reviewed_by: number | null;
  reviewed_by_name: string | null;
  reviewed_at: string | null;
  review_note: string | null;
  // docs/adr.md ADR-061 #3 — Munasakhat chain links (null for root cases).
  parent_case_id: number | null;
  origin_entitlement_id: number | null;
  origin_snapshot_id: number | null;
  death_sequence: number;
  // docs/adr.md ADR-061 #3/#10 — the chain, loaded in both directions on
  // show() so any node can render A → B → C.
  parent_case?: Pick<FaraidCase, "id" | "case_number" | "status" | "mode" | "deceased_gender" | "death_sequence" | "created_at"> | null;
  child_cases?: Array<Pick<FaraidCase, "id" | "case_number" | "status" | "mode" | "deceased_gender" | "death_sequence" | "origin_entitlement_id" | "origin_snapshot_id" | "created_at">>;
  owner?: { id: number; name: string };
  created_at: string;
  updated_at: string;
  heirs?: FaraidCaseHeirRow[];
  assets?: FaraidAsset[];
  obligations?: FaraidObligation[];
  settlements?: Array<{
    id: number;
    case_id: number;
    snapshot_id: number;
    settlement_number: string;
    type: string;
    status: FaraidSettlementStatus;
    created_at: string;
    updated_at: string;
  }>;
  snapshots?: Array<{
    id: number;
    engine_version: string;
    rule_profile_version: string;
    result_json: FaraidCalculationResult;
    created_at: string;
  }>;
};

export type FaraidCalculateInput = {
  deceased_gender: FaraidDeceasedGender;
  // docs/adr.md ADR-060 — exactly one of the two heir shapes (backend
  // validates `prohibits`): aggregate counts (quick) OR named persons.
  heirs?: Array<{ type: FaraidHeirType; count: number } | FaraidHeirImpedimentInput>;
  named_heirs?: FaraidNamedHeirInput[];
  net_estate_sen?: number | null;
};

export async function calculateFaraidCase(
  input: FaraidCalculateInput
): Promise<{ case: FaraidCase; result: FaraidCalculationResult }> {
  return leaderFetch("/api/faraid/calculate", { method: "POST", body: JSON.stringify(input) });
}

// PRD §31.2 — live preview while the stepper is filled in, never persisted.
export async function validateFaraidCalculation(input: FaraidCalculateInput): Promise<FaraidCalculationResult> {
  const data = await leaderFetch<{ result: FaraidCalculationResult }>("/api/faraid/validate", {
    method: "POST",
    body: JSON.stringify(input),
  });
  return data.result;
}

export async function listFaraidCases(): Promise<Paginated<FaraidCase>> {
  const data = await leaderFetch<{ faraid_cases: Paginated<FaraidCase> }>("/api/faraid/cases");
  return data.faraid_cases;
}

// docs/adr.md ADR-058 — leader-only review surface: org-wide cases eligible
// for verification (calculated/review_required + locked), review_required
// first. Mirrors FaraidController::reviewQueue().
export async function listFaraidReviewQueue(): Promise<Paginated<FaraidCase>> {
  const data = await leaderFetch<{ faraid_cases: Paginated<FaraidCase> }>("/api/faraid/review-queue");
  return data.faraid_cases;
}

// docs/adr.md ADR-058 — VERIFIED_INTERNAL transition (leader-only, org-scoped).
export async function verifyFaraidCase(id: number, reviewNote?: string | null): Promise<FaraidCase> {
  const data = await leaderFetch<{ faraid_case: FaraidCase }>(`/api/faraid/cases/${id}/verify`, {
    method: "POST",
    body: JSON.stringify({ review_note: reviewNote ?? null }),
  });
  return data.faraid_case;
}

export async function getFaraidCase(id: number): Promise<FaraidCase> {
  const data = await leaderFetch<{ faraid_case: FaraidCase }>(`/api/faraid/cases/${id}`);
  return data.faraid_case;
}

// docs/adr.md ADR-054 #4/#5, PRD-faraid.md §31.3/§7. Mirrors
// FaraidCaseSerializer::serializeProfile() / FaraidController::showProfile() exactly.
export type FaraidRuleProfileSummary = {
  key: string;
  version: string;
  akdariyyah_enabled: boolean;
  engine_version: string;
};

export type FaraidRuleSourceRow = {
  id: number;
  title: string;
  authority: string;
  domain: string;
  jurisdiction: string;
  source_tier: string;
  reviewed_at: string | null;
  notes: string | null;
};

export type FaraidRuleProfileDetail = FaraidRuleProfileSummary & {
  sources: FaraidRuleSourceRow[];
};

export async function listFaraidProfiles(): Promise<FaraidRuleProfileSummary[]> {
  const data = await leaderFetch<{ profiles: FaraidRuleProfileSummary[] }>("/api/faraid/profiles");
  return data.profiles;
}

export async function getFaraidProfile(key: string): Promise<FaraidRuleProfileDetail> {
  const data = await leaderFetch<{ profile: FaraidRuleProfileDetail }>(`/api/faraid/profiles/${key}`);
  return data.profile;
}

// docs/adr.md ADR-057 #3 — rule explanation register ("Mengapa bahagian
// ini?"). Platform-level static content, fetched once per client session and
// looked up by rule_id in the result view. Mirrors FaraidController::rules().
export type FaraidRuleExplanation = {
  rule_id: string;
  name: string;
  explanation: string;
  source_ids: string[];
};

let ruleExplanationsCache: FaraidRuleExplanation[] | null = null;

// ADR-057 #3 — module-level cache: the register is static (~10-20KB) and
// identical for every org, so fetch it once per client session and reuse.
// Deliberately NOT gated by the faraid module (an org without the module
// still sees rules in old results/snapshots).
export async function getFaraidRuleExplanations(): Promise<FaraidRuleExplanation[]> {
  if (ruleExplanationsCache !== null) {
    return ruleExplanationsCache;
  }
  const data = await leaderFetch<{ rules: FaraidRuleExplanation[] }>("/api/faraid/rules");
  ruleExplanationsCache = data.rules;
  return ruleExplanationsCache;
}

export async function deleteFaraidCase(id: number): Promise<void> {
  await leaderFetch(`/api/faraid/cases/${id}`, { method: "DELETE" });
}

// docs/adr.md ADR-050 — Release 1B, draft-then-lock lifecycle.

export async function createFaraidDraftCase(
  deceasedGender: FaraidDeceasedGender,
  mode?: "quick" | "named"
): Promise<FaraidCase> {
  const data = await leaderFetch<{ faraid_case: FaraidCase }>("/api/faraid/cases", {
    method: "POST",
    body: JSON.stringify({ deceased_gender: deceasedGender, mode }),
  });
  return data.faraid_case;
}

export type FaraidDraftUpdateInput = {
  deceased_gender: FaraidDeceasedGender;
  // docs/adr.md ADR-060 — the draft's mode (set at store) decides which
  // shape update() accepts: heirs for quick, named_heirs for named.
  heirs?: Array<{ type: FaraidHeirType; count: number } | FaraidHeirImpedimentInput>;
  named_heirs?: FaraidNamedHeirInput[];
  assets?: FaraidAsset[];
  obligations?: FaraidObligation[];
  wasiat_amount_sen?: number | null;
  wasiat_validation_status?: FaraidWasiatValidationStatus;
  wasiat_beneficiary_is_heir?: FaraidYesNoUnknown;
  wasiat_heirs_consented?: FaraidConsentStatus;
  harta_sepencarian_claim_status?: FaraidHartaSepencarianStatus;
  harta_sepencarian_confirmed_amount_sen?: number | null;
  harta_sepencarian_reference?: string | null;
};

// Replace-style — the whole editable draft state is submitted each call
// (FaraidController::update()'s own contract, ADR-050 #5). Before the
// case's first lock, everything is freely editable; after, the backend
// 422s if deceased_gender/heirs differ from what's already stored.
export async function updateFaraidDraftCase(id: number, input: FaraidDraftUpdateInput): Promise<FaraidCase> {
  const data = await leaderFetch<{ faraid_case: FaraidCase }>(`/api/faraid/cases/${id}`, {
    method: "PUT",
    body: JSON.stringify(input),
  });
  return data.faraid_case;
}

// "Kira & Kunci" — runs the engine + net-estate calculation + (once fully
// resolved) exact-conservation money allocation, and persists a new
// immutable snapshot. Safe to call again later on the same case once
// unresolved financial facts get resolved (re-lock, ADR-050 #7).
export async function lockFaraidCase(id: number): Promise<{ faraid_case: FaraidCase; result: FaraidCalculationResult }> {
  return leaderFetch(`/api/faraid/cases/${id}/lock`, { method: "POST" });
}

// ---------------------------------------------------------------------------
// docs/adr.md ADR-061 — Release 2 (Munasakhat + Takharuj).
// ---------------------------------------------------------------------------

export type FaraidSettlementMethod =
  | "EQUAL_SPLIT"
  | "PER_FARAID_RATIO"
  | "PER_CONTRIBUTION"
  | "DESIGNATED_RECIPIENT"
  | "PROPORTIONAL_RENORMALIZE";

export type FaraidCompensationSource = "EXTERNAL" | "ESTATE";

export type FaraidSettlementStatus = "DRAFT" | "CONSENT_PENDING" | "AGREED" | "CANCELLED";

export type FaraidSettlementResult = {
  net_estate_sen: number;
  total_compensation_sen: number;
  is_conserved: boolean;
  invariant_message: string;
  original_amount_sen: Record<string, number>;
  adjustment_sen: Record<string, number>;
  final_amount_sen: Record<string, number>;
  final_share: Record<string, string>;
};

export type FaraidSettlement = {
  id: number;
  case_id: number;
  snapshot_id: number;
  settlement_number: string;
  type: "TAKHARUJ";
  status: FaraidSettlementStatus;
  method: {
    value: FaraidSettlementMethod;
    label: string;
    explanation: string;
    source_ids: string[];
  };
  compensation_source: {
    value: FaraidCompensationSource;
    label: string;
    explanation: string;
    source_ids: string[];
  };
  participants: Array<{ name: string; heir_type: FaraidHeirType; role: string }>;
  withdrawals: Record<string, string>;
  compensation: Record<string, number>;
  contributions?: Record<string, number> | null;
  designated_fractions?: Record<string, string> | null;
  consent_records: Array<{
    name: string;
    role: string;
    consented: boolean;
    note: string | null;
    consented_at: string | null;
  }>;
  result: FaraidSettlementResult;
  created_by: number;
  created_at: string;
  updated_at: string;
};

export type FaraidSettlementInput = {
  method: FaraidSettlementMethod;
  compensation_source: FaraidCompensationSource;
  withdrawals: Record<string, string>;
  compensation?: Record<string, number>;
  contributions?: Record<string, number>;
  designated_fractions?: Record<string, string>;
};

export type FaraidConsentRecordInput = {
  name: string;
  role: string;
  consented: boolean;
  note?: string | null;
};

// docs/adr.md ADR-061 #9 — auto-creates a child draft for named heir X of a
// locked, final parent case.
export async function createMunasakhatCase(parentId: number, originEntitlementId: number): Promise<FaraidCase> {
  const data = await leaderFetch<{ faraid_case: FaraidCase }>(`/api/faraid/cases/${parentId}/munasakhat`, {
    method: "POST",
    body: JSON.stringify({ origin_entitlement_id: originEntitlementId }),
  });
  return data.faraid_case;
}

// docs/adr.md ADR-061 #14/#15 — create a settlement (DRAFT) on a locked, final case.
export async function createFaraidSettlement(caseId: number, input: FaraidSettlementInput): Promise<FaraidSettlement> {
  const data = await leaderFetch<{ settlement: FaraidSettlement }>(`/api/faraid/cases/${caseId}/settlements`, {
    method: "POST",
    body: JSON.stringify(input),
  });
  return data.settlement;
}

export async function listFaraidSettlements(caseId: number): Promise<FaraidSettlement[]> {
  const data = await leaderFetch<{ settlements: FaraidSettlement[] }>(`/api/faraid/cases/${caseId}/settlements`);
  return data.settlements;
}

export async function getFaraidSettlement(id: number): Promise<FaraidSettlement> {
  const data = await leaderFetch<{ settlement: FaraidSettlement }>(`/api/faraid/settlements/${id}`);
  return data.settlement;
}

export async function updateFaraidSettlement(id: number, input: FaraidSettlementInput): Promise<FaraidSettlement> {
  const data = await leaderFetch<{ settlement: FaraidSettlement }>(`/api/faraid/settlements/${id}`, {
    method: "PUT",
    body: JSON.stringify(input),
  });
  return data.settlement;
}

export async function transitionFaraidSettlement(
  id: number,
  status: Exclude<FaraidSettlementStatus, "DRAFT">,
  consentRecords?: FaraidConsentRecordInput[]
): Promise<FaraidSettlement> {
  const data = await leaderFetch<{ settlement: FaraidSettlement }>(`/api/faraid/settlements/${id}/status`, {
    method: "PATCH",
    body: JSON.stringify({ status, consent_records: consentRecords }),
  });
  return data.settlement;
}

export async function deleteFaraidSettlement(id: number): Promise<void> {
  await leaderFetch(`/api/faraid/settlements/${id}`, { method: "DELETE" });
}
