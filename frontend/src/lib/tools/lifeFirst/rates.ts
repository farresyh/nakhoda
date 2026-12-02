/**
 * Official FWD Life First (Plan Asas) rate parameters — Male & Female, ages 17–60.
 *
 * Derived deterministically from the 264-row agency rate sheet:
 * - baseAnnualPer1k: 2dp annual rate per RM1,000 Base Sum Covered (monthly = round(rate * baseK / 12, 2))
 * - hajjAnnualPer1k: 2dp annual rate per RM1,000 Hajj Rider Sum Covered
 * - ciRiderMonthly: fixed monthly Critical Illness rider premium in the official sheet package
 * - waiverRate: decimal proportion of (Base + Hajj + ADD) for (CI) Waiver
 * - presetBaseK: [opt1, opt2, opt3] minimum Base Sum Covered (in RM thousands) for Bonus 1500/2100/3000
 *
 * Source errata corrected in presetBaseK:
 * - Female age 47 option 3 HIBAH typo 25000 -> 250000 (Base_k = 100k, matching 128.00 vs 80k = 102.40)
 * - Male age 22 option 1 HIBAH typo 210000 -> 190000 (Base_k = 90k, matching 101.63 and ages 21, 23–39)
 */

export type LifeFirstGender = "female" | "male";

export type LifeFirstAgeRate = {
  readonly baseAnnualPer1k: number;
  readonly hajjAnnualPer1k: number;
  readonly ciRiderMonthly: number;
  readonly waiverRate: number;
  readonly presetBaseK: readonly [number, number, number];
};

export const LIFE_FIRST_MIN_AGE = 17;
export const LIFE_FIRST_MAX_AGE = 60;
export const LIFE_FIRST_ADD_SUM_COVERED_K = 50;
export const LIFE_FIRST_PRESET_HAJJ_K = [50, 70, 100] as const;

export const LIFE_FIRST_CUSTOM_BASE_MIN_K = 50;
export const LIFE_FIRST_CUSTOM_BASE_MAX_K = 500;
export const LIFE_FIRST_CUSTOM_HAJJ_MIN_K = 50;
export const LIFE_FIRST_CUSTOM_HAJJ_MAX_K = 250;

export function getAddRiderMonthly(age: number): number {
  if (age <= 17) return 10.73;
  if (age <= 25) return 7.77;
  if (age <= 35) return 8.55;
  if (age <= 45) return 9.22;
  if (age <= 55) return 10.58;
  return 23.68;
}


export const LIFE_FIRST_RATES: Record<LifeFirstGender, Record<number, LifeFirstAgeRate>> = {
  female: {
    17: { baseAnnualPer1k: 11.08, hajjAnnualPer1k: 21.2897, ciRiderMonthly: 9.83, waiverRate: 0.041529, presetBaseK: [110, 110, 110] },
    18: { baseAnnualPer1k: 11.31, hajjAnnualPer1k: 21.31, ciRiderMonthly: 10.08, waiverRate: 0.041516, presetBaseK: [110, 110, 110] },
    19: { baseAnnualPer1k: 11.34, hajjAnnualPer1k: 21.31, ciRiderMonthly: 10.33, waiverRate: 0.041593, presetBaseK: [110, 110, 110] },
    20: { baseAnnualPer1k: 11.38, hajjAnnualPer1k: 21.31, ciRiderMonthly: 10.58, waiverRate: 0.04175, presetBaseK: [110, 110, 110] },
    21: { baseAnnualPer1k: 11.41, hajjAnnualPer1k: 21.32, ciRiderMonthly: 10.83, waiverRate: 0.041913, presetBaseK: [110, 110, 110] },
    22: { baseAnnualPer1k: 11.59, hajjAnnualPer1k: 21.33, ciRiderMonthly: 11.17, waiverRate: 0.042069, presetBaseK: [110, 110, 110] },
    23: { baseAnnualPer1k: 11.59, hajjAnnualPer1k: 21.34, ciRiderMonthly: 11.5, waiverRate: 0.042235, presetBaseK: [110, 110, 110] },
    24: { baseAnnualPer1k: 11.65, hajjAnnualPer1k: 21.34, ciRiderMonthly: 11.83, waiverRate: 0.042388, presetBaseK: [110, 110, 110] },
    25: { baseAnnualPer1k: 11.69, hajjAnnualPer1k: 22.7803, ciRiderMonthly: 12.17, waiverRate: 0.042653, presetBaseK: [110, 110, 110] },
    26: { baseAnnualPer1k: 11.69, hajjAnnualPer1k: 22.8, ciRiderMonthly: 12.5, waiverRate: 0.042869, presetBaseK: [110, 110, 110] },
    27: { baseAnnualPer1k: 11.72, hajjAnnualPer1k: 22.82, ciRiderMonthly: 13.13, waiverRate: 0.043638, presetBaseK: [110, 110, 110] },
    28: { baseAnnualPer1k: 11.72, hajjAnnualPer1k: 22.8506, ciRiderMonthly: 13.75, waiverRate: 0.045001, presetBaseK: [110, 110, 110] },
    29: { baseAnnualPer1k: 11.72, hajjAnnualPer1k: 22.88, ciRiderMonthly: 14.42, waiverRate: 0.046429, presetBaseK: [110, 110, 110] },
    30: { baseAnnualPer1k: 11.72, hajjAnnualPer1k: 23.25, ciRiderMonthly: 15.04, waiverRate: 0.048141, presetBaseK: [110, 110, 110] },
    31: { baseAnnualPer1k: 11.85, hajjAnnualPer1k: 23.3, ciRiderMonthly: 15.67, waiverRate: 0.049903, presetBaseK: [110, 110, 110] },
    32: { baseAnnualPer1k: 11.92, hajjAnnualPer1k: 23.3502, ciRiderMonthly: 16.54, waiverRate: 0.051692, presetBaseK: [110, 110, 110] },
    33: { baseAnnualPer1k: 11.85, hajjAnnualPer1k: 23.4, ciRiderMonthly: 17.42, waiverRate: 0.053655, presetBaseK: [110, 110, 110] },
    34: { baseAnnualPer1k: 11.95, hajjAnnualPer1k: 23.46, ciRiderMonthly: 18.25, waiverRate: 0.055777, presetBaseK: [110, 110, 110] },
    35: { baseAnnualPer1k: 12.06, hajjAnnualPer1k: 24.0403, ciRiderMonthly: 19.13, waiverRate: 0.058186, presetBaseK: [100, 100, 100] },
    36: { baseAnnualPer1k: 12.2, hajjAnnualPer1k: 24.1106, ciRiderMonthly: 20, waiverRate: 0.060746, presetBaseK: [100, 100, 100] },
    37: { baseAnnualPer1k: 12.3, hajjAnnualPer1k: 24.21, ciRiderMonthly: 21.54, waiverRate: 0.063491, presetBaseK: [100, 100, 100] },
    38: { baseAnnualPer1k: 12.46, hajjAnnualPer1k: 24.3102, ciRiderMonthly: 23.08, waiverRate: 0.066434, presetBaseK: [100, 100, 100] },
    39: { baseAnnualPer1k: 12.64, hajjAnnualPer1k: 24.4302, ciRiderMonthly: 24.63, waiverRate: 0.069662, presetBaseK: [100, 100, 100] },
    40: { baseAnnualPer1k: 12.84, hajjAnnualPer1k: 25.4, ciRiderMonthly: 26.17, waiverRate: 0.073078, presetBaseK: [100, 100, 100] },
    41: { baseAnnualPer1k: 13.6, hajjAnnualPer1k: 25.56, ciRiderMonthly: 27.71, waiverRate: 0.076709, presetBaseK: [90, 90, 100] },
    42: { baseAnnualPer1k: 13.76, hajjAnnualPer1k: 25.7306, ciRiderMonthly: 29.38, waiverRate: 0.081332, presetBaseK: [90, 90, 100] },
    43: { baseAnnualPer1k: 14.1101, hajjAnnualPer1k: 25.9302, ciRiderMonthly: 31.04, waiverRate: 0.086148, presetBaseK: [90, 90, 100] },
    44: { baseAnnualPer1k: 14.41, hajjAnnualPer1k: 26.1403, ciRiderMonthly: 32.71, waiverRate: 0.090803, presetBaseK: [90, 90, 100] },
    45: { baseAnnualPer1k: 14.72, hajjAnnualPer1k: 26.3906, ciRiderMonthly: 34.38, waiverRate: 0.118251, presetBaseK: [90, 90, 100] },
    46: { baseAnnualPer1k: 14.95, hajjAnnualPer1k: 26.7012, ciRiderMonthly: 36.04, waiverRate: 0.123825, presetBaseK: [90, 90, 100] },
    47: { baseAnnualPer1k: 15.36, hajjAnnualPer1k: 27.07, ciRiderMonthly: 38.5, waiverRate: 0.129845, presetBaseK: [80, 80, 100] },
    48: { baseAnnualPer1k: 15.77, hajjAnnualPer1k: 27.5004, ciRiderMonthly: 41, waiverRate: 0.136292, presetBaseK: [80, 80, 100] },
    49: { baseAnnualPer1k: 16.25, hajjAnnualPer1k: 28.0212, ciRiderMonthly: 43.46, waiverRate: 0.143191, presetBaseK: [80, 80, 100] },
    50: { baseAnnualPer1k: 17.43, hajjAnnualPer1k: 28.65, ciRiderMonthly: 45.96, waiverRate: 0.150596, presetBaseK: [70, 70, 100] },
    51: { baseAnnualPer1k: 22.19, hajjAnnualPer1k: 29.35, ciRiderMonthly: 48.42, waiverRate: 0.15851, presetBaseK: [60, 70, 100] },
    52: { baseAnnualPer1k: 22.87, hajjAnnualPer1k: 30.09, ciRiderMonthly: 51.58, waiverRate: 0.167001, presetBaseK: [60, 70, 100] },
    53: { baseAnnualPer1k: 23.65, hajjAnnualPer1k: 30.8897, ciRiderMonthly: 54.71, waiverRate: 0.17609, presetBaseK: [60, 70, 100] },
    54: { baseAnnualPer1k: 24.37, hajjAnnualPer1k: 31.8, ciRiderMonthly: 57.83, waiverRate: 0.185913, presetBaseK: [50, 70, 100] },
    55: { baseAnnualPer1k: 25.29, hajjAnnualPer1k: 32.19, ciRiderMonthly: 60.96, waiverRate: 0.196417, presetBaseK: [50, 70, 100] },
    56: { baseAnnualPer1k: 26.1, hajjAnnualPer1k: 33.2503, ciRiderMonthly: 63.58, waiverRate: 0.207768, presetBaseK: [50, 70, 100] },
    57: { baseAnnualPer1k: 27.02, hajjAnnualPer1k: 34.42, ciRiderMonthly: 66.17, waiverRate: 0.219969, presetBaseK: [50, 70, 100] },
    58: { baseAnnualPer1k: 28.24, hajjAnnualPer1k: 35.68, ciRiderMonthly: 69.17, waiverRate: 0.233044, presetBaseK: [50, 70, 100] },
    59: { baseAnnualPer1k: 29.73, hajjAnnualPer1k: 37.04, ciRiderMonthly: 72.21, waiverRate: 0.24722, presetBaseK: [50, 70, 100] },
    60: { baseAnnualPer1k: 31.92, hajjAnnualPer1k: 37.68, ciRiderMonthly: 75.67, waiverRate: 0.262472, presetBaseK: [50, 70, 100] },
  },
  male: {
    17: { baseAnnualPer1k: 12.26, hajjAnnualPer1k: 21.54, ciRiderMonthly: 10, waiverRate: 0.042339, presetBaseK: [100, 100, 100] },
    18: { baseAnnualPer1k: 12.63, hajjAnnualPer1k: 21.56, ciRiderMonthly: 10, waiverRate: 0.042338, presetBaseK: [100, 100, 100] },
    19: { baseAnnualPer1k: 13.04, hajjAnnualPer1k: 21.58, ciRiderMonthly: 10, waiverRate: 0.042338, presetBaseK: [100, 100, 100] },
    20: { baseAnnualPer1k: 13.31, hajjAnnualPer1k: 21.59, ciRiderMonthly: 10, waiverRate: 0.042333, presetBaseK: [100, 100, 100] },
    21: { baseAnnualPer1k: 13.52, hajjAnnualPer1k: 21.6, ciRiderMonthly: 10, waiverRate: 0.042339, presetBaseK: [90, 90, 100] },
    22: { baseAnnualPer1k: 13.55, hajjAnnualPer1k: 21.6, ciRiderMonthly: 10.33, waiverRate: 0.042339, presetBaseK: [90, 90, 100] },
    23: { baseAnnualPer1k: 13.72, hajjAnnualPer1k: 21.6, ciRiderMonthly: 10.67, waiverRate: 0.042343, presetBaseK: [90, 90, 100] },
    24: { baseAnnualPer1k: 13.72, hajjAnnualPer1k: 21.6, ciRiderMonthly: 11, waiverRate: 0.042343, presetBaseK: [90, 90, 100] },
    25: { baseAnnualPer1k: 13.72, hajjAnnualPer1k: 23.05, ciRiderMonthly: 11.33, waiverRate: 0.042388, presetBaseK: [90, 90, 100] },
    26: { baseAnnualPer1k: 13.79, hajjAnnualPer1k: 23.05, ciRiderMonthly: 11.67, waiverRate: 0.042376, presetBaseK: [90, 90, 100] },
    27: { baseAnnualPer1k: 13.79, hajjAnnualPer1k: 23.05, ciRiderMonthly: 12.21, waiverRate: 0.042571, presetBaseK: [90, 90, 100] },
    28: { baseAnnualPer1k: 13.82, hajjAnnualPer1k: 23.05, ciRiderMonthly: 12.71, waiverRate: 0.042727, presetBaseK: [90, 90, 100] },
    29: { baseAnnualPer1k: 13.92, hajjAnnualPer1k: 23.07, ciRiderMonthly: 13.25, waiverRate: 0.04294, presetBaseK: [90, 90, 100] },
    30: { baseAnnualPer1k: 13.92, hajjAnnualPer1k: 23.47, ciRiderMonthly: 13.75, waiverRate: 0.04401, presetBaseK: [90, 90, 100] },
    31: { baseAnnualPer1k: 13.92, hajjAnnualPer1k: 23.5, ciRiderMonthly: 14.29, waiverRate: 0.045438, presetBaseK: [90, 90, 100] },
    32: { baseAnnualPer1k: 13.92, hajjAnnualPer1k: 23.55, ciRiderMonthly: 15.21, waiverRate: 0.047072, presetBaseK: [90, 90, 100] },
    33: { baseAnnualPer1k: 14.03, hajjAnnualPer1k: 23.6, ciRiderMonthly: 16.13, waiverRate: 0.048874, presetBaseK: [90, 90, 100] },
    34: { baseAnnualPer1k: 14.1, hajjAnnualPer1k: 23.67, ciRiderMonthly: 17.08, waiverRate: 0.050964, presetBaseK: [90, 90, 100] },
    35: { baseAnnualPer1k: 14.1, hajjAnnualPer1k: 24.6, ciRiderMonthly: 18, waiverRate: 0.053224, presetBaseK: [90, 90, 100] },
    36: { baseAnnualPer1k: 14.13, hajjAnnualPer1k: 24.7106, ciRiderMonthly: 18.92, waiverRate: 0.055713, presetBaseK: [90, 90, 100] },
    37: { baseAnnualPer1k: 14.23, hajjAnnualPer1k: 24.84, ciRiderMonthly: 20.5, waiverRate: 0.058508, presetBaseK: [90, 90, 100] },
    38: { baseAnnualPer1k: 14.5, hajjAnnualPer1k: 24.99, ciRiderMonthly: 22.08, waiverRate: 0.061652, presetBaseK: [90, 90, 100] },
    39: { baseAnnualPer1k: 14.54, hajjAnnualPer1k: 25.1502, ciRiderMonthly: 23.67, waiverRate: 0.065131, presetBaseK: [90, 90, 100] },
    40: { baseAnnualPer1k: 14.71, hajjAnnualPer1k: 26.31, ciRiderMonthly: 25.25, waiverRate: 0.069018, presetBaseK: [90, 90, 100] },
    41: { baseAnnualPer1k: 15.35, hajjAnnualPer1k: 26.6, ciRiderMonthly: 26.83, waiverRate: 0.073345, presetBaseK: [80, 80, 100] },
    42: { baseAnnualPer1k: 15.45, hajjAnnualPer1k: 26.94, ciRiderMonthly: 29.92, waiverRate: 0.078453, presetBaseK: [80, 80, 100] },
    43: { baseAnnualPer1k: 15.8, hajjAnnualPer1k: 27.37, ciRiderMonthly: 33.04, waiverRate: 0.083737, presetBaseK: [80, 80, 100] },
    44: { baseAnnualPer1k: 16.37, hajjAnnualPer1k: 27.8604, ciRiderMonthly: 36.13, waiverRate: 0.089182, presetBaseK: [80, 80, 100] },
    45: { baseAnnualPer1k: 16.62, hajjAnnualPer1k: 28.48, ciRiderMonthly: 39.21, waiverRate: 0.117826, presetBaseK: [80, 80, 100] },
    46: { baseAnnualPer1k: 22.81, hajjAnnualPer1k: 29.1804, ciRiderMonthly: 42.33, waiverRate: 0.125609, presetBaseK: [60, 70, 100] },
    47: { baseAnnualPer1k: 23.42, hajjAnnualPer1k: 29.98, ciRiderMonthly: 46.04, waiverRate: 0.134159, presetBaseK: [60, 70, 100] },
    48: { baseAnnualPer1k: 24.2, hajjAnnualPer1k: 30.9, ciRiderMonthly: 49.79, waiverRate: 0.143621, presetBaseK: [50, 70, 100] },
    49: { baseAnnualPer1k: 25.22, hajjAnnualPer1k: 31.92, ciRiderMonthly: 53.54, waiverRate: 0.153969, presetBaseK: [50, 70, 100] },
    50: { baseAnnualPer1k: 25.8, hajjAnnualPer1k: 33.0703, ciRiderMonthly: 57.29, waiverRate: 0.165405, presetBaseK: [50, 70, 100] },
    51: { baseAnnualPer1k: 26.16, hajjAnnualPer1k: 34.3404, ciRiderMonthly: 61.04, waiverRate: 0.177944, presetBaseK: [50, 70, 100] },
    52: { baseAnnualPer1k: 27.39, hajjAnnualPer1k: 35.62, ciRiderMonthly: 66.67, waiverRate: 0.191686, presetBaseK: [50, 70, 100] },
    53: { baseAnnualPer1k: 28.41, hajjAnnualPer1k: 37.07, ciRiderMonthly: 72.29, waiverRate: 0.206806, presetBaseK: [50, 70, 100] },
    54: { baseAnnualPer1k: 29.9, hajjAnnualPer1k: 38.64, ciRiderMonthly: 77.92, waiverRate: 0.223393, presetBaseK: [50, 70, 100] },
    55: { baseAnnualPer1k: 31.83, hajjAnnualPer1k: 39.44, ciRiderMonthly: 83.54, waiverRate: 0.241533, presetBaseK: [50, 70, 100] },
    56: { baseAnnualPer1k: 32.7901, hajjAnnualPer1k: 41.2706, ciRiderMonthly: 87.88, waiverRate: 0.261501, presetBaseK: [50, 70, 100] },
    57: { baseAnnualPer1k: 34.35, hajjAnnualPer1k: 43.35, ciRiderMonthly: 92.63, waiverRate: 0.283414, presetBaseK: [50, 70, 100] },
    58: { baseAnnualPer1k: 35.99, hajjAnnualPer1k: 45.66, ciRiderMonthly: 97.83, waiverRate: 0.307392, presetBaseK: [50, 70, 100] },
    59: { baseAnnualPer1k: 37.4101, hajjAnnualPer1k: 48.26, ciRiderMonthly: 103, waiverRate: 0.333605, presetBaseK: [50, 70, 100] },
    60: { baseAnnualPer1k: 40.34, hajjAnnualPer1k: 49.5, ciRiderMonthly: 109.08, waiverRate: 0.362305, presetBaseK: [50, 70, 100] },
  },
};
