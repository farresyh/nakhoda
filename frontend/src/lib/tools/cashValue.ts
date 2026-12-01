export function calculateCashValue(input: { monthly: number; startYear: number; endYear: number }) {
  const isInvalidRange = input.startYear > input.endYear;
  const years = !isInvalidRange ? Math.max(1, input.endYear - input.startYear + 1) : 0;
  const totalPaid = input.monthly * 12 * years;
  const cashValue = totalPaid * 0.4;

  return {
    isInvalidRange,
    years,
    totalPaid,
    cashValue,
  };
}
