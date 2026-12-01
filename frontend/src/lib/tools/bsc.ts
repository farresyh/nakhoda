export type BscTone = "success" | "warning" | "error";

export type BscMetricScore = {
  score: number;
  label: string;
  tone: BscTone;
};

export const BSC_PR_SNAPSHOTS: Record<number, { date: string; next: string }> = {
  1: { date: "31 December", next: "Q2" },
  2: { date: "31 March", next: "Q3" },
  3: { date: "30 June", next: "Q4" },
  4: { date: "30 September", next: "Q1 (next year)" },
};

export const BSC_CASE_TIERS = [
  { label: "0 cases", score: 0 },
  { label: "1–2 cases", score: 1 },
  { label: "3 cases", score: 1.25 },
  { label: "4+ cases", score: 1.5 },
] as const;

export function scoreCFF(cases: number): BscMetricScore {
  if (cases <= 0) return { score: 0, label: "0%", tone: "error" };
  if (cases <= 2) return { score: 1, label: "100%", tone: "success" };
  if (cases === 3) return { score: 1.25, label: "125%", tone: "success" };
  return { score: 1.5, label: "150%", tone: "success" };
}

export function scorePR1(pr: number): BscMetricScore {
  if (pr >= 95) return { score: 1.5, label: "150%", tone: "success" };
  if (pr >= 92.5) return { score: 1.25, label: "125%", tone: "success" };
  if (pr >= 90) return { score: 1, label: "100%", tone: "success" };
  if (pr >= 85) return { score: 0.75, label: "75%", tone: "warning" };
  return { score: 0, label: "0%", tone: "error" };
}

export function scorePR2(pr: number): BscMetricScore {
  if (pr >= 90) return { score: 1.5, label: "150%", tone: "success" };
  if (pr >= 85) return { score: 1.25, label: "125%", tone: "success" };
  if (pr >= 80) return { score: 1, label: "100%", tone: "success" };
  if (pr >= 75) return { score: 0.75, label: "75%", tone: "warning" };
  return { score: 0, label: "0%", tone: "error" };
}

export function calculateBscQuote(input: {
  ace: number;
  cases: number;
  pr1: number;
  pr2: number;
  hasComplaints: boolean;
  cpdDone: boolean;
}) {
  const casesNum = Math.max(0, Math.floor(input.cases || 0));
  const cff = scoreCFF(casesNum);
  const kpi2a = scorePR1(input.pr1);
  const kpi2b = scorePR2(input.pr2);
  const comp: BscMetricScore = {
    score: input.hasComplaints ? 0 : 1,
    label: input.hasComplaints ? "0%" : "100%",
    tone: input.hasComplaints ? "error" : "success",
  };
  const cpd: BscMetricScore = {
    score: input.cpdDone ? 1 : 0,
    label: input.cpdDone ? "100%" : "0%",
    tone: input.cpdDone ? "success" : "error",
  };

  const bscScore = cff.score * 0.2 + kpi2a.score * 0.25 + kpi2b.score * 0.3 + comp.score * 0.1 + cpd.score * 0.15;
  const baseComm = input.ace * 0.32;
  const adjComm = baseComm * bscScore;
  const diff = adjComm - baseComm;
  const otherScore = kpi2a.score * 0.25 + kpi2b.score * 0.3 + comp.score * 0.1 + cpd.score * 0.15;
  const currentTierIdx = casesNum <= 0 ? 0 : casesNum <= 2 ? 1 : casesNum === 3 ? 2 : 3;
  const scoreTone: BscTone = bscScore >= 1 ? "success" : bscScore >= 0.75 ? "warning" : "error";

  return {
    casesNum,
    cff,
    kpi2a,
    kpi2b,
    comp,
    cpd,
    bscScore,
    baseComm,
    adjComm,
    diff,
    isSurplus: diff >= 0,
    otherScore,
    currentTierIdx,
    scoreTone,
  };
}
