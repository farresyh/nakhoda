const malaysiaDate = new Intl.DateTimeFormat("en-MY", {
  timeZone: "Asia/Kuala_Lumpur",
  year: "numeric",
  month: "2-digit",
  day: "2-digit",
});

/** A calendar date for <input type="date">, not a UTC timestamp. */
export function malaysiaDateInput(now = new Date()): string {
  const parts = Object.fromEntries(malaysiaDate.formatToParts(now).map(({ type, value }) => [type, value]));
  return `${parts.year}-${parts.month}-${parts.day}`;
}
