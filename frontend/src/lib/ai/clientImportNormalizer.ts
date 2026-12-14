import { generateObject } from "ai";
import { NextRequest } from "next/server";
import { z } from "zod";
import { COMPLETION_MODEL_ID, completionModel } from "@/lib/ai/provider";
import { getLlmCredentials } from "@/lib/ai/credentials";
import { createRouteAbortSignal } from "@/lib/ai/routeError";
import { recordLlmUsage } from "@/lib/llmUsage";
import { CLIENT_IMPORT_FIELDS, ClientImportFieldKey } from "@/lib/clientImport/fields";

// docs/adr.md ADR-088 — Zero-PII AI normalizer for Client Tracker CSV imports.
// Only unmapped headers + generic sample values, and unique enum strings are sent.
// Customer names, IC numbers, phone numbers are NEVER sent to the LLM.

export type UnmappedHeaderInput = {
  colIndex: number;
  header: string;
  samples: string[];
};

export type UnmappedEnumInput = {
  field: ClientImportFieldKey;
  rawValues: string[];
};

export type ClientImportSuggestRequest = {
  unmappedHeaders: UnmappedHeaderInput[];
  unmappedEnumValues: UnmappedEnumInput[];
};

export type ClientImportSuggestResponse = {
  header_mappings: Array<{ colIndex: number; field: ClientImportFieldKey | "ignore" }>;
  value_mappings: Record<string, Record<string, string | number | boolean | null>>;
};

const suggestionSchema = z.object({
  header_mappings: z.array(
    z.object({
      colIndex: z.number(),
      field: z.string().describe("The suggested field key from the allowed list, or 'ignore' if irrelevant"),
    })
  ),
  value_mappings: z.record(
    z.string(),
    z.record(z.string(), z.union([z.string(), z.number(), z.boolean()]).nullable())
  ),
});

const ALLOWED_FIELDS_DESCRIPTION = CLIENT_IMPORT_FIELDS.map((f) => `- ${f.key}: ${f.label}`).join("\n");

export async function suggestClientImportNormalizations(
  request: NextRequest,
  input: ClientImportSuggestRequest
): Promise<ClientImportSuggestResponse> {
  // If nothing unmapped and no enum values to normalize, return empty immediately.
  if (input.unmappedHeaders.length === 0 && input.unmappedEnumValues.length === 0) {
    return { header_mappings: [], value_mappings: {} };
  }

  const credentials = await getLlmCredentials(request, "member", ["deepseek"]);

  const promptSections: string[] = [
    "You are an expert assistant helping a Malaysian insurance/takaful agency normalize and map data imported from client spreadsheets (CSV).",
    "You MUST respond strictly matching the required JSON schema.",
    "",
    "### Allowed Target Field Keys:",
    ALLOWED_FIELDS_DESCRIPTION,
    "",
    "### Target Enum Values Guidelines:",
    "- payment_method: 'biro_angkasa' (Biro Angkasa, Potongan Gaji, BPA), 'card' (Credit Card, Debit Card, Kad), 'bank' (Direct Debit, Autodebit, FPX, Bank Transfer, Maybank, CIMB, Bank Islam, etc.)",
    "- policy_status: 'inforce' (Aktif, Berkuatkuasa, Berjalan, Lulus), 'lapsed' (Mati, Luput, Tamat, Batal, NTU, Gagal), 'pending' (Menunggu, Dalam Proses, Underwriting, KIV, Baru)",
    "- payment_status: 'done' (Sudah, Bayar, Dibayar, Lunas, Settled, Clear, Ok), 'pending' (Belum, Belum Bayar, Tunggak, Tertunggak, Unpaid)",
    "- payment_collected: 1 | 2 | 3 (number of months)",
    "- wasiat: true (Ada, Ya, Wasiat, Hibah, '/', '✓') | false (Tiada, Tidak, Belum, 'X')",
    "- retired: true (Pesara, Pencen, Ya) | false (Bekerja, Tidak, Belum)",
    "",
    "### Unmapped Headers to Suggest Fields for:",
    input.unmappedHeaders.length > 0
      ? JSON.stringify(input.unmappedHeaders, null, 2)
      : "(None)",
    "",
    "### Raw Values to Map to Target Enum Values:",
    input.unmappedEnumValues.length > 0
      ? JSON.stringify(input.unmappedEnumValues, null, 2)
      : "(None)",
    "",
    "Rules:",
    "1. For unmapped headers: choose the exact field key from Allowed Target Field Keys, or 'ignore' if it represents an unneeded column (e.g. agent notes, row numbers, sequence, timestamps).",
    "2. For value_mappings: map each raw string to the allowed enum option value, or null if it cannot be mapped.",
  ];

  const { object: suggestion, usage } = await generateObject({
    model: completionModel(credentials.deepseek),
    abortSignal: createRouteAbortSignal(request.signal),
    schema: suggestionSchema,
    prompt: promptSections.join("\n"),
  });

  // Record usage safely (fail-open)
  try {
    if (usage) {
      await recordLlmUsage(request, {
        provider: "deepseek",
        model: COMPLETION_MODEL_ID,
        purpose: "chat", // folded into chat per ADR-088 / ADR-069
        prompt_tokens: usage.inputTokens,
        cached_tokens: usage.inputTokenDetails?.cacheReadTokens ?? undefined,
        completion_tokens: usage.outputTokens,
      });
    }
  } catch {
    // Fail-open: usage log failure should never break import normalizer
  }

  // Sanitize header_mappings so that only valid field keys or "ignore" are returned
  const validKeys = new Set<string>([...CLIENT_IMPORT_FIELDS.map((f) => f.key), "ignore"]);
  const sanitizedHeaders = suggestion.header_mappings.map((m) => ({
    colIndex: m.colIndex,
    field: (validKeys.has(m.field) ? m.field : "ignore") as ClientImportFieldKey | "ignore",
  }));

  return {
    header_mappings: sanitizedHeaders,
    value_mappings: suggestion.value_mappings as Record<string, Record<string, string | number | boolean | null>>,
  };
}
