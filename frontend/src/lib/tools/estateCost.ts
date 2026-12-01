export type EstateChannelStatus = { label: string; tone: "success" | "warning" | "error" };

// Skala ARB mengikut Akta Pemegang Amanah Raya:
// RM 25k pertama = 5%, RM 225k seterusnya = 4%, RM 250k seterusnya = 3%, baki = 2%
export function calculateARBScale(value: number): number {
  let fee = 0;
  let rem = value;

  if (rem > 0) {
    const chunk = Math.min(rem, 25000);
    fee += chunk * 0.05;
    rem -= chunk;
  }
  if (rem > 0) {
    const chunk = Math.min(rem, 225000);
    fee += chunk * 0.04;
    rem -= chunk;
  }
  if (rem > 0) {
    const chunk = Math.min(rem, 250000);
    fee += chunk * 0.03;
    rem -= chunk;
  }
  if (rem > 0) {
    fee += rem * 0.02;
  }

  return fee;
}

export function calculateEstateCost(input: { estateValue: number; hasImmovable: boolean; hasDispute: boolean }) {
  const val = input.estateValue;

  const jkptgNormal = val > 0 ? Math.max(300, val * 0.003 + 100) : 0;
  const jkptgWorst = val > 0 ? Math.max(5000, jkptgNormal + 8000) : 0;
  let jkptgStatus: EstateChannelStatus = {
    label: "Layak (≤ RM 5J & Ada Hartanah)",
    tone: "success",
  };
  if (!input.hasImmovable) {
    jkptgStatus = { label: "Tidak Layak (Tiada Hartanah)", tone: "error" };
  } else if (val > 5000000) {
    jkptgStatus = { label: "Tidak Layak (> RM 5 Juta)", tone: "error" };
  } else if (input.hasDispute) {
    jkptgStatus = { label: "Beresiko (Ada Pertikaian)", tone: "warning" };
  }

  const arbScale = calculateARBScale(val);
  const arbNormal = val > 0 ? arbScale + 100 : 0;
  const arbWorst = val > 0 ? Math.max(val > 100000 ? 10000 : 0, arbScale + 12000) : 0;
  let arbStatus: EstateChannelStatus = {
    label: "Terhad / Wasiat ARB Sahaja",
    tone: "warning",
  };
  if (val <= 600000 && !input.hasImmovable) {
    arbStatus = { label: "Layak Penuh (Harta Alih ≤ RM 600k)", tone: "success" };
  } else if (val <= 600000) {
    arbStatus = { label: "Pilihan (Harta Alih Sahaja)", tone: "warning" };
  }

  const hcNormal = val > 0 ? Math.max(3000, val * 0.015) : 0;
  const valuationFee = val * 0.0035;
  const hcWorst = val > 0 ? Math.max(30000, hcNormal + valuationFee + 35000) : 0;
  const hcStatus: EstateChannelStatus =
    val > 5000000 || input.hasDispute
      ? { label: "Saluran Wajib (> RM 5J / Pertikaian)", tone: "success" }
      : { label: "Pilihan / Peguam Sivil", tone: "warning" };

  const recommendedChannel =
    val > 5000000 || input.hasDispute
      ? "Mahkamah Tinggi Sivil"
      : input.hasImmovable && val <= 5000000
        ? "JKPTG (Pusaka Kecil)"
        : "Amanah Raya Berhad (ARB)";

  const recommendedWorstCost =
    recommendedChannel === "Mahkamah Tinggi Sivil"
      ? hcWorst
      : recommendedChannel === "JKPTG (Pusaka Kecil)"
        ? jkptgWorst
        : arbWorst;

  return {
    jkptgNormal,
    jkptgWorst,
    jkptgStatus,
    arbNormal,
    arbWorst,
    arbStatus,
    hcNormal,
    hcWorst,
    hcStatus,
    recommendedChannel,
    recommendedWorstCost,
  };
}
