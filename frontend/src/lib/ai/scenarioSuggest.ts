import { generateObject } from "ai";
import { NextRequest } from "next/server";
import { z } from "zod";
import { COMPLETION_MODEL_ID, completionModel } from "@/lib/ai/provider";
import { getLlmCredentials } from "@/lib/ai/credentials";
import { createRouteAbortSignal } from "@/lib/ai/routeError";
import { recordLlmUsage } from "@/lib/llmUsage";
import { backendFetch } from "@/lib/server/backendFetch";

/**
 * docs/adr.md ADR-089 Slice 1 — "Kembangkan dengan AI" for Role-play Scenarios.
 * Generates a rich, realistic Malaysian customer backstory from minimal
 * inputs (title, training type, product, personality, rough notes).
 */

export class ScenarioSuggestError extends Error {
  constructor(
    message: string,
    public status: number
  ) {
    super(message);
  }
}

export type ScenarioSuggestInput = {
  title?: string;
  training_type_name?: string | null;
  product_name?: string | null;
  customer_personality?: string | null;
  rough_brief?: string | null;
};

const suggestSchema = z.object({
  customer_personality: z
    .string()
    .describe(
      "Refined, realistic customer personality (e.g. 'Skeptikal, berhati-hati dengan komitmen bulanan, mementingkan kata sepakat bersama suami')."
    ),
  situation_brief: z
    .string()
    .describe(
      "A comprehensive, realistic backstory (100-200 words in natural Bahasa Melayu) containing: customer profile (age, profession, family/children), daily financial reality & commitments (e.g. salary deductions, cooperative loans/Angkasa, LPPSA, school expenses), past experiences or specific fears (e.g. claim issues, relying on government GL/pension), and what they genuinely need from the agent before committing."
    ),
});

async function getOrgLanguage(request: NextRequest): Promise<string> {
  try {
    const res = await backendFetch(request, "/api/system-settings", { method: "GET" });
    if (res.ok) {
      const data = await res.json();
      const enabled = data?.enabled_languages ?? null;
      return enabled?.[0] ?? "ms";
    }
  } catch {
    // Fail open
  }
  return "ms";
}

export async function suggestScenarioBrief(request: NextRequest, input: ScenarioSuggestInput) {
  const credentials = await getLlmCredentials(request, "member", ["deepseek"]);
  const orgLanguage = await getOrgLanguage(request);

  const prompt = [
    "Anda ialah pakar reka bentuk latihan jualan takaful dan insurans di Malaysia.",
    "Tugas anda adalah untuk mengembangkan idea senario roleplay yang ringkas menjadi watak dan latar belakang situasi (situation brief) yang sangat hidup, realistik, dan mencerminkan kehidupan masyarakat Malaysia sebenar.",
    "",
    "Input sedia ada:",
    `- Tajuk Senario: ${input.title || "(belum diisi)"}`,
    `- Jenis Latihan (Focus): ${input.training_type_name || "Umum"}`,
    `- Produk Terlibat: ${input.product_name || "Umum (Tiada produk khusus)"}`,
    `- Personaliti Semasa: ${input.customer_personality || "(belum diisi)"}`,
    `- Draf / Nota Asas: ${input.rough_brief || "(kosong)"}`,
    "",
    "Garis panduan penghasilan watak & latar belakang:",
    "1. Profil Realistik: Berikan watak nama panggilan, anggaran umur, pekerjaan yang lazim di Malaysia (contoh: guru sekolah/penjawat awam, kerani, juruteknik, peniaga kecil), dan bilangan anak/tanggungan.",
    "2. Realiti Kewangan & Komitmen Tempatan: Masukkan komitmen sebenar seperti potongan slip gaji (Biro ANGKASA, pinjaman koperasi guru/bank), pembiayaan LPPSA/rumah, belanja persekolahan anak, yuran van/taska, atau perbelanjaan kecemasan terkini.",
    "3. Punca Keraguan / Salah Faham Sebenar: Mengapa pelanggan ini teragak-agak? Contohnya rasa sudah terjamin dengan Surat Jaminan (GL) hospital kerajaan, rasa pencen terbitan JPA sudah cukup, trauma kisah kawan susah buat claim, atau takut dimarahi suami jika memandai-mandai menambah komitmen bulanan.",
    "4. Apa yang Diperlukan: Nyatakan apa yang pelanggan ini sebenarnya perlukan daripada ejen (contoh: perlukan ejen yang mendengar dan beri bajet bawah RM120, bukan ejen yang menakut-nakutkan kematian atau mendesak meminta IC).",
    `5. Bahasa: Tuliskan keseluruhan situation_brief dan customer_personality dalam Bahasa Melayu yang natural dan lancar (kod bahasa: ${orgLanguage}).`,
  ].join("\n");

  const { object: suggestion, usage } = await generateObject({
    model: completionModel(credentials.deepseek),
    abortSignal: createRouteAbortSignal(request.signal),
    schema: suggestSchema,
    system: "Hasilkan senario latihan jualan Malaysia yang mendalam dan hidup dalam format JSON mengikut skema yang ditetapkan.",
    prompt,
  });

  try {
    await recordLlmUsage(request, {
      provider: "deepseek",
      model: COMPLETION_MODEL_ID,
      purpose: "knowledge_builder",
      prompt_tokens: usage.inputTokens,
      cached_tokens: usage.inputTokenDetails?.cacheReadTokens,
      completion_tokens: usage.outputTokens,
    });
  } catch (error) {
    console.error("[llm/roleplay-scenario-suggest] failed to record llm usage", error);
  }

  return suggestion;
}
