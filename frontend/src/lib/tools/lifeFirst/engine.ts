import {
  getAddRiderMonthly,
  LIFE_FIRST_ADD_SUM_COVERED_K,
  LIFE_FIRST_CUSTOM_BASE_MAX_K,
  LIFE_FIRST_CUSTOM_BASE_MIN_K,
  LIFE_FIRST_CUSTOM_HAJJ_MAX_K,
  LIFE_FIRST_CUSTOM_HAJJ_MIN_K,
  LIFE_FIRST_MAX_AGE,
  LIFE_FIRST_MIN_AGE,
  LIFE_FIRST_PRESET_HAJJ_K,
  LIFE_FIRST_RATES,
  type LifeFirstGender,
} from "./rates";

export type LifeFirstAgeInput =
  | { mode: "age"; age: number }
  | { mode: "birthYear"; birthYear: number; referenceYear?: number };

export type LifeFirstRiders = {
  hajj: boolean;
  ci: boolean;
  ciWaiver: boolean;
  add: boolean;
};

export type LifeFirstQuoteRequest = {
  gender: LifeFirstGender;
  age: number;
  baseSumCoveredK: number;
  hajjSumCoveredK: number;
  riders?: Partial<LifeFirstRiders>;
};

export type LifeFirstQuote = {
  gender: LifeFirstGender;
  age: number;
  baseSumCovered: number;
  hajjSumCovered: number;
  addSumCovered: number;
  hibahTotal: number;
  bonusCashBenefit: number;
  basePlanMonthly: number;
  hajjRiderMonthly: number;
  ciRiderMonthly: number;
  ciWaiverMonthly: number;
  addRiderMonthly: number;
  totalMonthly: number;
  riders: LifeFirstRiders;
};

export type LifeFirstPresetPlan = {
  id: string;
  tierLabel: string;
  quote: LifeFirstQuote;
};

const DEFAULT_RIDERS: LifeFirstRiders = {
  hajj: true,
  ci: true,
  ciWaiver: true,
  add: true,
};

function round2(n: number): number {
  return Math.round((n + Number.EPSILON) * 100) / 100;
}

export function resolveLifeFirstAge(input: LifeFirstAgeInput): { age: number | null; error: string | null } {
  const refYear = input.mode === "birthYear" ? (input.referenceYear ?? new Date().getFullYear()) : 0;

  if (input.mode === "age") {
    if (!Number.isFinite(input.age) || !Number.isInteger(input.age)) {
      return { age: null, error: "Sila masukkan umur bulat antara 17 hingga 60 tahun." };
    }
    if (input.age < LIFE_FIRST_MIN_AGE || input.age > LIFE_FIRST_MAX_AGE) {
      return {
        age: null,
        error: `Jadual Life First hanya menyokong umur ${LIFE_FIRST_MIN_AGE} hingga ${LIFE_FIRST_MAX_AGE} tahun.`,
      };
    }
    return { age: input.age, error: null };
  }

  if (!Number.isFinite(input.birthYear) || !Number.isInteger(input.birthYear)) {
    return { age: null, error: "Sila masukkan tahun lahir yang sah (cth. 1990)." };
  }
  const age = refYear - input.birthYear;
  const minYear = refYear - LIFE_FIRST_MAX_AGE;
  const maxYear = refYear - LIFE_FIRST_MIN_AGE;
  if (age < LIFE_FIRST_MIN_AGE || age > LIFE_FIRST_MAX_AGE) {
    return {
      age: null,
      error: `Tahun lahir ${input.birthYear} memberi umur ${age} tahun. Julat yang disokong ialah ${LIFE_FIRST_MIN_AGE}–${LIFE_FIRST_MAX_AGE} tahun (tahun lahir ${minYear}–${maxYear}).`,
    };
  }
  return { age, error: null };
}

export function normalizeCustomSumCovered(baseK: number, hajjK: number): { baseK: number; hajjK: number } {
  const safeBase = Number.isFinite(baseK)
    ? Math.min(LIFE_FIRST_CUSTOM_BASE_MAX_K, Math.max(LIFE_FIRST_CUSTOM_BASE_MIN_K, Math.round(baseK)))
    : LIFE_FIRST_CUSTOM_BASE_MIN_K;
  const safeHajj = Number.isFinite(hajjK)
    ? Math.min(LIFE_FIRST_CUSTOM_HAJJ_MAX_K, Math.max(LIFE_FIRST_CUSTOM_HAJJ_MIN_K, Math.round(hajjK)))
    : LIFE_FIRST_CUSTOM_HAJJ_MIN_K;
  return { baseK: safeBase, hajjK: safeHajj };
}

export function calculateLifeFirstQuote(request: LifeFirstQuoteRequest): LifeFirstQuote {
  const ageRate = LIFE_FIRST_RATES[request.gender]?.[request.age];
  if (!ageRate) {
    throw new RangeError(`Unsupported age/gender: ${request.gender} ${request.age}`);
  }

  const riders: LifeFirstRiders = {
    ...DEFAULT_RIDERS,
    ...request.riders,
  };

  const baseK = Math.max(0, request.baseSumCoveredK);
  const hajjK = riders.hajj ? Math.max(0, request.hajjSumCoveredK) : 0;
  const addK = riders.add ? LIFE_FIRST_ADD_SUM_COVERED_K : 0;

  const basePlanMonthly = round2((ageRate.baseAnnualPer1k * baseK) / 12);
  const hajjRiderMonthly = riders.hajj ? round2((ageRate.hajjAnnualPer1k * hajjK) / 12) : 0;
  const ciRiderMonthly = riders.ci ? ageRate.ciRiderMonthly : 0;
  const addRiderMonthly = riders.add ? getAddRiderMonthly(request.age) : 0;

  // Waiver covers Base Plan + Hajj Rider + ADD Rider; CI Rider does not waive itself.
  const waivablePremium = basePlanMonthly + hajjRiderMonthly + addRiderMonthly;
  const ciWaiverMonthly = riders.ciWaiver ? round2(ageRate.waiverRate * waivablePremium) : 0;

  const totalMonthly = round2(
    basePlanMonthly + hajjRiderMonthly + ciRiderMonthly + ciWaiverMonthly + addRiderMonthly
  );

  return {
    gender: request.gender,
    age: request.age,
    baseSumCovered: baseK * 1000,
    hajjSumCovered: hajjK * 1000,
    addSumCovered: addK * 1000,
    hibahTotal: (baseK + hajjK + addK) * 1000,
    bonusCashBenefit: hajjK * 30,
    basePlanMonthly,
    hajjRiderMonthly,
    ciRiderMonthly,
    ciWaiverMonthly,
    addRiderMonthly,
    totalMonthly,
    riders,
  };
}

export function buildLifeFirstPresets(
  gender: LifeFirstGender,
  age: number,
  riders?: Partial<LifeFirstRiders>
): LifeFirstPresetPlan[] {
  const ageRate = LIFE_FIRST_RATES[gender]?.[age];
  if (!ageRate) {
    throw new RangeError(`Unsupported age/gender: ${gender} ${age}`);
  }

  const labels = ["Pelan Asas", "Pelan Sederhana", "Pelan Optimum"];

  return LIFE_FIRST_PRESET_HAJJ_K.map((hajjK, idx) => ({
    id: `preset_${hajjK}`,
    tierLabel: labels[idx] ?? `Pelan ${idx + 1}`,
    quote: calculateLifeFirstQuote({
      gender,
      age,
      baseSumCoveredK: ageRate.presetBaseK[idx],
      hajjSumCoveredK: hajjK,
      riders,
    }),
  }));
}

function fmtRM(value: number, decimals = 2): string {
  return (
    "RM " +
    value.toLocaleString("en-MY", {
      minimumFractionDigits: decimals,
      maximumFractionDigits: decimals,
    })
  );
}

export function formatLifeFirstWhatsApp(quote: LifeFirstQuote, birthYear?: number | null): string {
  const genderLabel = quote.gender === "female" ? "Wanita (Female)" : "Lelaki (Male)";
  const ageLine = birthYear ? `Umur: ${quote.age} tahun (Lahir ${birthYear})` : `Umur: ${quote.age} tahun`;

  const lines = [
    "FWD Life First — Ringkasan Sebut Harga",
    "",
    `Jantina: ${genderLabel}`,
    ageLine,
    `Jumlah Hibah: ${fmtRM(quote.hibahTotal, 0)}`,
    ...(quote.riders.hajj ? [`Cash Benefit (Bonus Hajj): ${fmtRM(quote.bonusCashBenefit, 0)}`] : []),
    "",
    "Pecahan Sumbangan Bulanan:",
    `• Base Plan (${fmtRM(quote.baseSumCovered, 0)}): ${fmtRM(quote.basePlanMonthly)}`,
    ...(quote.riders.hajj ? [`• Hajj Rider (${fmtRM(quote.hajjSumCovered, 0)}): ${fmtRM(quote.hajjRiderMonthly)}`] : []),
    ...(quote.riders.ci ? [`• Critical Illness (CI) Rider: ${fmtRM(quote.ciRiderMonthly)}`] : []),
    ...(quote.riders.ciWaiver ? [`• CI Waiver: ${fmtRM(quote.ciWaiverMonthly)}`] : []),
    ...(quote.riders.add ? [`• ADD Rider (${fmtRM(quote.addSumCovered, 0)}): ${fmtRM(quote.addRiderMonthly)}`] : []),
    "",
    `Jumlah Sumbangan: ${fmtRM(quote.totalMonthly)} sebulan`,
    "",
    "Hubungi saya untuk maklumat lanjut.",
  ];

  return lines.join("\n");
}
