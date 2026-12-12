"use strict";
const assert = require("node:assert/strict");
const { test } = require("node:test");
const { load } = require("./recording-loader.cjs");
const { preparePublicSearchText } = load("src/lib/chat/webSearchPrivacy.ts");

test("public query policy accepts ordinary Malay and English insurance questions", () => {
  for (const text of [
    "Cara membuat tuntutan hospital di Malaysia?",
    "What is the usual process for a takaful claim?",
    "Apakah syarat polisi normal untuk tuntutan?",
    "Pelepasan cukai insurans untuk tahun taksiran 2026",
  ]) {
    assert.equal(preparePublicSearchText("  " + text + "  "), text);
  }
});

test("public query policy blocks privately identifying information and non-queries", () => {
  for (const text of [
    "", "1234", "NO_SAFE_QUERY", "A".repeat(501),
    "Dokumen untuk nombor polisi DEMO-XY",
    "Semak nama pelanggan Contoh",
    "Bagaimana cara tuntutan untuk Puan Contoh?",
    "Semak tuntutan Contoh bin Fiksyen",
    "Semak claim my client",
    "Semak 000000-00-0000",
    "Hubungi +60 (00) 0000 0000",
    "Semak e-mel synthetic@example.invalid",
    "Lihat https://example.invalid/record",
    "Semak ００００００-００-００００",
    "Cari web\u200b sekarang",
  ]) {
    assert.equal(preparePublicSearchText(text), null);
  }
});

test("the optimizer sees one clean question and rejects unsafe or missing output", async () => {
  const inputs = [];
  let result = "Proses tuntutan hospital Malaysia";
  const { sanitizeSearchQuery } = load("src/lib/chat/webSearch.ts", {
    ai: { generateText: async (args) => {
      inputs.push(args.prompt);
      return { text: result };
    } },
    "@/lib/ai/provider": { completionModel: () => ({}) },
  });
  const raw = "Cara buat tuntutan hospital di Malaysia?";
  assert.equal(await sanitizeSearchQuery(raw), "Proses tuntutan hospital Malaysia");
  assert.deepEqual(inputs, [raw]);
  for (const output of ["", '"NO_SAFE_QUERY"', "Semak polisi no. DEMO-XY", "Semak synthetic@example.invalid"]) {
    result = output;
    assert.equal(await sanitizeSearchQuery(raw), null);
  }
  const priorCalls = inputs.length;
  assert.equal(await sanitizeSearchQuery("Semak nombor polisi DEMO-XY"), null);
  assert.equal(inputs.length, priorCalls);
});

test("the optimizer preserves request cancellation without falling back to raw input", async () => {
  const ac = new AbortController();
  ac.abort();
  const { sanitizeSearchQuery } = load("src/lib/chat/webSearch.ts", {
    ai: { generateText: async () => assert.fail("unexpected provider call") },
    "@/lib/ai/provider": { completionModel: () => ({}) },
  });
  await assert.rejects(sanitizeSearchQuery("Soalan umum yang selamat?", undefined, ac.signal), { name: "AbortError" });
});

test("unsafe query is rejected at the search adapter before accessing provider credentials", async () => {
  const { performOpenAiWebSearch } = load("src/lib/chat/webSearch.ts", {
    ai: { generateText: async () => assert.fail("unexpected provider call") },
    "@/lib/ai/provider": { completionModel: () => ({}) },
  });
  await assert.rejects(performOpenAiWebSearch("nombor polisi DEMO-XY"), /safe public query/);
});
