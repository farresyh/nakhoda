declare const publicSearchText: unique symbol;

/** A short, standalone query that passed the local public-search policy. */
export type PublicSearchText = string & { readonly [publicSearchText]: true };

// Reject rather than guess how to rewrite customer-specific requests. These
// checks guard common identifiers, not arbitrary free-form personal details.
const MAX_QUERY_CHARS = 500;
const PRIVATE_QUERY_PATTERNS = [
  /(?:@|https?:\/\/|www\.)/iu,
  /\p{Nd}(?:[\s().+/-]*\p{Nd}){7,}/u,
  /\b(?:no\.?|nombor|number|id)\s*(?:ic|mykad|nric|kad pengenalan|pasport|passport|telefon|phone|polisi|policy|sijil|certificate|akaun|account|claim|tuntutan)\b/iu,
  /\b(?:ic|mykad|nric|pasport|passport|telefon|phone|polisi|policy|sijil|certificate|akaun|account|claim|tuntutan)\s*(?:(?:no|nombor|number|id)\b\.?|[#:=])/iu,
  /\b(?:nama|name|alamat|address|tarikh lahir|date of birth)\b\s*(?:pelanggan|klien|prospek|customer|client|prospect|[:=])/iu,
  /\b(?:(?:pelanggan|klien|prospek)\s+(?:saya|kami|bernama)|(?:my|our)\s+(?:client|customer|prospect)|(?:customer|client|prospect)\s+named)\b/iu,
  /\b(?:encik|puan|cik|tuan|mr|mrs|ms|miss|dr|dato|datuk)\.?\s+\p{L}/iu,
  /\p{L}\s+(?:bin|binti|a\/[lp])\s+\p{L}/iu,
  /\b(?=[a-z0-9-]*[a-z])(?=[a-z0-9-]*\d{5})[a-z0-9]+(?:-[a-z0-9]+)*\b/iu,
];

export function preparePublicSearchText(input: string): PublicSearchText | null {
  if (input.length > MAX_QUERY_CHARS || /[\p{Cf}\p{Cc}]/u.test(input)) return null;
  const query = input.normalize("NFKC").trim();
  if (query.length > MAX_QUERY_CHARS || /^[{[]/.test(query) || !/\p{L}/u.test(query)) return null;
  if (query.toUpperCase() === "NO_SAFE_QUERY" || PRIVATE_QUERY_PATTERNS.some(pattern => pattern.test(query))) {
    return null;
  }
  return query as PublicSearchText;
}
