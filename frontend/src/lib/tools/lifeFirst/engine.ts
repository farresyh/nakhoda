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
  | { mode: "currentAge"; age: number; birthdayPassedThisYear: boolean }
  | { mode: "birthDate"; birthDate: string; referenceDate?: string }
  | { mode: "birthYear"; birthYear: number; referenceYear?: number };

export type LifeFirstBirthDateResult = {
  anb: number | null;
  currentAge: number | null;
  birthdayPassedThisYear: boolean;
  error: string | null;
};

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

export function getTodayLocalIsoDate(now = new Date()): string {
  const y = now.getFullYear();
  const m = String(now.getMonth() + 1).padStart(2, "0");
  const d = String(now.getDate()).padStart(2, "0");
  return `${y}-${m}-${d}`;
}

function parseIsoDate(iso: string): { year: number; month: number; day: number } | null {
  const match = /^(\d{4})-(\d{2})-(\d{2})$/.exec(iso.trim());
  if (!match) return null;
  const year = Number(match[1]);
  const month = Number(match[2]);
  const day = Number(match[3]);
  const check = new Date(Date.UTC(year, month - 1, day));
  if (check.getUTCFullYear() !== year || check.getUTCMonth() !== month - 1 || check.getUTCDate() !== day) {
    return null;
  }
  return { year, month, day };
}

export function formatDisplayBirthDate(iso: string): string | null {
  const parsed = parseIsoDate(iso);
  if (!parsed) return null;
  return `${String(parsed.day).padStart(2, "0")}/${String(parsed.month).padStart(2, "0")}/${parsed.year}`;
}

/** Computes Malaysian Takaful Age Next Birthday (ANB) from an ISO birth date (`YYYY-MM-DD`). */
export function resolveLifeFirstBirthDate(birthDate: string, referenceDate?: string): LifeFirstBirthDateResult {
  const dob = parseIsoDate(birthDate);
  if (!dob) {
    return { anb: null, currentAge: null, birthdayPassedThisYear: false, error: "Sila pilih tarikh lahir yang sah." };
  }
  const ref = parseIsoDate(referenceDate ?? getTodayLocalIsoDate());
  if (!ref) {
    return { anb: null, currentAge: null, birthdayPassedThisYear: false, error: "Tarikh rujukan tidak sah." };
  }

  const dobNum = dob.year * 10000 + dob.month * 100 + dob.day;
  const refNum = ref.year * 10000 + ref.month * 100 + ref.day;
  if (dobNum > refNum) {
    return {
      anb: null,
      currentAge: null,
      birthdayPassedThisYear: false,
      error: "Tarikh lahir tidak boleh melebihi tarikh hari ini.",
    };
  }

  const birthdayPassedOrToday = ref.month > dob.month || (ref.month === dob.month && ref.day >= dob.day);
  const yearDiff = ref.year - dob.year;
  const currentAge = birthdayPassedOrToday ? yearDiff : yearDiff - 1;
  const anb = currentAge + 1;

  if (anb < LIFE_FIRST_MIN_AGE || anb > LIFE_FIRST_MAX_AGE) {
    return {
      anb: null,
      currentAge,
      birthdayPassedThisYear: birthdayPassedOrToday,
      error: `Jadual Life First hanya menyokong umur kiraan FWD (ANB) ${LIFE_FIRST_MIN_AGE}–${LIFE_FIRST_MAX_AGE} tahun (tarikh lahir ini memberi ANB ${anb} tahun).`,
    };
  }

  return {
    anb,
    currentAge,
    birthdayPassedThisYear: birthdayPassedOrToday,
    error: null,
  };
}

export function resolveLifeFirstAge(input: LifeFirstAgeInput): { age: number | null; error: string | null } {
  if (input.mode === "birthDate") {
    const res = resolveLifeFirstBirthDate(input.birthDate, input.referenceDate);
    return { age: res.anb, error: res.error };
  }

  if (input.mode === "currentAge") {
    if (!Number.isFinite(input.age) || !Number.isInteger(input.age) || input.age < 0) {
      return { age: null, error: "Sila masukkan umur bulat yang sah." };
    }
    const anb = input.age + (input.birthdayPassedThisYear ? 1 : 0);
    if (anb < LIFE_FIRST_MIN_AGE || anb > LIFE_FIRST_MAX_AGE) {
      return {
        age: null,
        error: `Jadual Life First hanya menyokong umur kiraan FWD (ANB) ${LIFE_FIRST_MIN_AGE}–${LIFE_FIRST_MAX_AGE} tahun (ANB dikira: ${anb} tahun).`,
      };
    }
    return { age: anb, error: null };
  }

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

  const refYear = input.referenceYear ?? new Date().getFullYear();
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

export function formatLifeFirstWhatsApp(
  quote: LifeFirstQuote,
  birthInfo?: number | { birthYear?: number | null; birthDateDisplay?: string | null } | null
): string {
  const genderLabel = quote.gender === "female" ? "Wanita (Female)" : "Lelaki (Male)";
  const birthYear = typeof birthInfo === "number" ? birthInfo : birthInfo?.birthYear ?? null;
  const birthDateDisplay = typeof birthInfo === "object" && birthInfo !== null ? birthInfo.birthDateDisplay : null;

  const ageLine = birthDateDisplay
    ? `Umur: ${quote.age} tahun ANB (Tarikh Lahir ${birthDateDisplay})`
    : birthYear
      ? `Umur: ${quote.age} tahun (Lahir ${birthYear})`
      : `Umur: ${quote.age} tahun (ANB)`;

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
