export type DameMarital = "single" | "married" | "widowed";
export type DameClient = { name: string; age: number; marital: DameMarital; children: number };
export type DameProtection = { monthly: number; asset: number };
export type DameAsset = { type: string; value: number };
export type DameEducationChild = { name: string; age: number; uniAge: number; target: number };
export type DameTap = { type: string; tap: number };
export type DameStrategy = { allocate: number; takaful: number; taps: DameTap[] };

export type DameState = {
  id: string | null;
  client: DameClient;
  protection: DameProtection;
  assets: DameAsset[];
  education: DameEducationChild[];
  strategy: DameStrategy;
};

export type SavedDameAnalysis = Omit<DameState, "id"> & { id: string; savedAt: number; gap: number };

export const DAME_ASSET_TYPES = ["ASB", "Tabung Haji", "Simpanan Bank", "Fixed Deposit", "Unit Trust", "Hartanah", "KWSP", "Lain-lain"];
export const DAME_EDU_TARGETS = [50000, 100000, 250000, 500000];
export const DAME_SESSION_KEY = "nakhoda_dame_session";
export const DAME_ANALYSES_KEY = "nakhoda_dame_analyses";
export const DAME_MYPUSAKA_COVERAGE = 500000;

export function freshDameState(): DameState {
  return {
    id: null,
    client: { name: "", age: 0, marital: "married", children: 0 },
    protection: { monthly: 0, asset: 0 },
    assets: [],
    education: [],
    strategy: { allocate: 0, takaful: 0, taps: [] },
  };
}

export function totalDameAsset(state: DameState): number {
  return state.assets.reduce((sum, a) => sum + (a.value || 0), 0);
}

export function totalDameEdu(state: DameState): number {
  return state.education.reduce((sum, e) => sum + (e.target || 0), 0);
}

export function calculateDameMetrics(state: DameState) {
  const annual = state.protection.monthly * 12;
  const totalAssets = totalDameAsset(state) || state.protection.asset;
  const totalEducation = totalDameEdu(state);
  const totalNeed = annual + totalEducation;
  const gap = Math.max(0, totalNeed - totalAssets);

  return {
    annual,
    totalAssets,
    totalEducation,
    totalNeed,
    gap,
  };
}

export function updateDameTapStrategy(
  currentTaps: DameTap[],
  assetType: string,
  value: number,
  maxValue: number
): DameStrategy {
  const clamped = Math.min(Math.max(0, value), maxValue);
  const taps = currentTaps.filter((t) => t.type !== assetType);
  if (clamped > 0) taps.push({ type: assetType, tap: clamped });
  const allocate = taps.reduce((sum, t) => sum + t.tap, 0);
  return {
    taps,
    allocate,
    takaful: allocate > 0 ? DAME_MYPUSAKA_COVERAGE : 0,
  };
}
