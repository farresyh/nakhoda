const test = require("node:test");
const assert = require("node:assert/strict");
const { load } = require("./recording-loader.cjs");

const origin = "http://localhost:3000";
const fixture = { title: "Fictional Amber", version_number: 2, is_official_fact: true,
  excerpts: [{ field: "approved_content", index: 0, content: "Fixture ten-year option." },
    { field: "approved_content", index: 1, content: "Fixture twenty-year option." }] };
const body = { itemId: 7, versionId: 3, revision: "c".repeat(64), question: "Which options does the fictional Amber plan offer?" };

async function call({ draft = fixture, request = body, from = origin, verdict = "answer", stale = false,
  denied = 0, incomplete = false, fundingError = false, customHeader = true, fetchSite = null } = {}) {
  const reads = [], prompts = [], usage = [], funding = [], callbacks = [];
  const overrides = {
    "next/server": { after: f => callbacks.push(f), NextResponse: { json: (data, opts) => Response.json(data, opts) } },
    "@/lib/ai/provider": { completionModel: k => { assert.equal(k, "synthetic"); return {}; }, COMPLETION_MODEL_ID: "synthetic" },
    "@/lib/ai/credentials": { getLlmCredentials: async (_, role, providers) => { funding.push([role, providers]); if(fundingError) throw Error("synthetic private error"); return {deepseek:"synthetic"}; } },
    "@/lib/ai/usageReporter": { recordAiSdkUsageSafe: async (_, meta, __, tag, signal) => { assert.ok(signal instanceof AbortSignal); usage.push([meta.purpose, tag]); } },
    "@/lib/chat/completion": { getOrgLanguage: async () => "en" },
    "@/lib/chat/reRanker": { reRankChunks: async (q, options, _, lang, __, budget) => {
      assert.equal(q,request.question); assert.equal(lang, "en");
      assert.deepEqual(options.map(s => s.content), fixture.excerpts.map(s => s.content));
      await budget.reportUsage({});
      return { sufficient: verdict === "answer", missing_product_name: verdict === "clarify", relevant_chunk_indices: verdict === "answer" ? [1,0] : [] };
    } },
    "@/lib/server/backendFetch": { backendFetch: async (_, path, opts) => {
      assert.equal(path, "/api/leader/knowledge-items/7/draft-preview"); const data = JSON.parse(opts.body); reads.push(data);
      if(denied) return new Response(null,{status:denied});
      if (data.verify_only) return new Response(null, { status: stale ? 409 : 204 });
      return Response.json(draft);
    } },
    ai: { generateText: async o => { prompts.push(o); return { text: "Ten or twenty years.", finishReason: incomplete ? "length" : "stop", usage: {} }; } },
  };
  const route = load("src/app/llm/knowledge-draft-preview/route.ts", overrides);
  const res = await route.POST({ nextUrl: new URL(origin), headers: new Headers({ Origin: from, ...(fetchSite ? { 'Sec-Fetch-Site':fetchSite } : {}), ...(customHeader ? { "X-Nakhoda-Preview": "1" } : {}) }),
    signal: new AbortController().signal, json:async()=>request });
  assert.equal(usage.length,0,"usage telemetry must not block the reply");
  await Promise.all(callbacks.map(f => f()));
  return { status:res.status, data:await res.json(), cache:res.headers.get("Cache-Control"), prompts, reads, funding, usage };
}

test("saved draft checks current revision before and after; approved excerpts match source and both tested options", async () => {
  const r = await call(); assert.equal(r.status,200); assert.deepEqual(r.reads.map(d=>d.verify_only), [false,true]);
  for (const d of r.reads) assert.deepEqual([d.version_id, d.revision], [3, body.revision]);
  assert.equal(r.cache,"private, no-store"); assert.equal(r.data.status,"answered"); assert.equal(r.data.version,2);
  assert.equal(r.data.answer,"Ten or twenty years."); assert.deepEqual(r.data.sources.map(s=>s.content), fixture.excerpts.map(s=>s.content).reverse());
  assert.equal(r.prompts.length,1); assert.deepEqual(r.funding,[["leader",["deepseek"]]]); assert.equal(r.usage.length,2);
  assert.ok(r.prompts[0].system.includes(fixture.excerpts[1].content)); assert.ok(r.prompts[0].system.includes("Never invent"));
  assert.equal(r.prompts[0].tools,undefined); assert.equal(r.prompts[0].maxRetries,0);
});

test("nonanswers are labeled without citations or an answer-generation call", async () => {
  for(const [verdict,status] of [["missing","insufficient"],["clarify","clarify"]]) {
    const r = await call({verdict}); assert.equal(r.data.status,status); assert.deepEqual(r.data.sources,[]); assert.equal(r.prompts.length,0);
  }
  const empty = await call({draft:{...fixture,excerpts:[]}}); assert.equal(empty.data.status,"insufficient"); assert.equal(empty.funding.length,0);
  const hello = await call({request:{...body,question:"hello"}}); assert.equal(hello.data.status,"canned"); assert.equal(hello.funding.length,0);
});

test("cannot display stale or unfinished answers; sensitive backend and provider errors stay out of the response",async()=>{
  const stale = await call({stale:true}); assert.equal(stale.status,409); assert.ok(!("answer" in stale.data));
  for (const args of [{incomplete:true},{fundingError:true},{draft:{...fixture,excerpts:[{...fixture.excerpts[0],field:"customer_response_example"}]}}]) {
    const r=await call(args); assert.equal(r.status,502); assert.ok(!("sources" in r.data)); assert.ok(!r.data.message.includes("private error"));
  }
  for(const denied of [401,403,404,409,422,429]){ const r=await call({denied});assert.equal(r.status,denied);assert.equal(r.funding.length,0); }
});

test("requires explicit same-origin editor action and refuses caller-supplied fields or web search",async()=>{
  const proxy = await call({from:"https://portal.example.invalid",fetchSite:"same-origin"});
  assert.equal(proxy.status,200,"browser-visible origin can differ from Next's internal origin");
  for(const args of [{from:"https://example.invalid"},{fetchSite:"cross-site"},{fetchSite:"same-site"},{customHeader:false},{request:{...body,content:"outside"}},{request:{...body,webSearch:true}},{request:{...body,question:" "}}]) {
    const r=await call(args); assert.ok([403,422].includes(r.status)); assert.equal(r.reads.length,0); assert.equal(r.prompts.length,0);
  }
});
