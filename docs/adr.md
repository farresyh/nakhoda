# Nakhoda — Architecture Decision Records

Rekod keputusan seni bina dan rasional di sebaliknya. Ditulis sebelum baris kod pertama (pre-scaffold), hasil sesi perbincangan/grilling penuh dengan founder — bukan retrofit selepas kod wujud. Baca ni dulu sebelum ubah apa-apa yang bersentuhan dengan keputusan di bawah; kalau nak reverse satu keputusan, tambah ADR baru yang supersede, jangan edit ADR lama.

---

## Index

Every decision in this file, in order, with its status. Update the affected row when you add an
ADR or back-fill a status — the ADR text below stays append-only. Use `grep "## ADR-042"` to jump;
headings carry punctuation, so no anchor links are generated here.

| # | Decision | Status |
| --- | --- | --- |
| ADR-001 | Backend dan frontend dipisahkan — Laravel API + Next.js, bukan monolith | accepted |
| ADR-002 | Next.js cover KEDUA-DUA portal, bukan Filament+Next.js split | accepted |
| ADR-003 | Auth — Sanctum SPA cookie-based, via Next.js proxy/rewrite (bukan bearer token, bukan subdom… | accepted |
| ADR-004 | LLM completion call asal dari Next.js; Laravel hanya sedia retrieval + embedding | accepted |
| ADR-005 | PostgreSQL + pgvector (bukan MySQL + vector DB berasingan) | accepted |
| ADR-006 | DeepSeek untuk completion, OpenAI `text-embedding-3-small` untuk embedding | accepted |
| ADR-007 | Platform tanggung kos LLM by default, BYOK optional per organization | accepted |
| ADR-008 | Generic/white-label vertical scope dari hari satu (bukan takaful-only MVP) | accepted |
| ADR-009 | Full functional MVP dibina sequentially (Phase 1→9) sebelum sebarang outreach — bukan protot… | accepted |
| ADR-010 | Multi-app repo (bukan monorepo tooling sebenar) | accepted |
| ADR-011 | TailAdmin free components sebagai asas; layout Pro-tier (chat, ai-settings) dibina semula cu… | accepted |
| ADR-012 | Gatekeeper 3 lapisan sebelum panggilan LLM/embedding (kawalan kos) | accepted |
| ADR-013 | `content_type` field ditambah pada `knowledge_versions` | accepted |
| ADR-014 | `resolution_answer_text` field ditambah pada `unanswered_questions` | accepted |
| ADR-015 | `creation_method` field ditambah pada `knowledge_versions` | accepted |
| ADR-016 | Infra Notifications minimum dibina awal (Phase 5), polish penuh kekal Phase 8 | accepted |
| ADR-017 | Leader CRUD untuk `roleplay_scenarios` ditambah (bukan FR eksplisit dalam PRD) | accepted |
| ADR-018 | Build order — thin vertical slice (backend + UI serentak, wire ke API sebenar dari awal), bu… | accepted |
| ADR-019 | TailAdmin kekal satu-satunya asas UI untuk keseluruhan MVP; sebarang penggabungan template l… | accepted |
| ADR-020 | Dedicated `nakhoda_authed` indicator cookie for proxy.ts; hard navigation (not `router.push`… | accepted |
| ADR-021 | Knowledge item lifecycle — derived version state, delete/archive/restore semantics, Duplicat… | accepted |
| ADR-022 | Document Ingestion — extraction/AI dua peringkat berasingan, satu document = satu draft, AI-… | accepted |
| ADR-023 | RAG Knowledge Assistant — pgvector library, chunk lifecycle, reliability tanpa fail-closed,… | accepted |
| ADR-024 | Unanswered Questions — titik cipta record, mekanik grouping/merge, penghantaran resolution,… | accepted |
| ADR-025 | `lucide-react` ditambah sebagai icon library kedua (bukan penggantian); audit UX pra-Phase 6… | accepted |
| ADR-026 | Sales Role-play — schema berasingan, state machine ringkas (tanpa "paused"), scenario owners… | accepted |
| ADR-027 | Roleplay-turn completion — GPT-4o untuk beta testing (bukan DeepSeek), coaching report kekal… | accepted |
| ADR-028 | Feedback & Dashboard — dashboard satu route branch-by-role, Answer Feedback review dedicated… | accepted |
| ADR-029 | Deployment target (Vercel + DigitalOcean) dan Usage Metering/Tier Enforcement — dikunci sebe… | accepted |
| ADR-030 | Cross-Org Knowledge Sharing Groups — content dikongsi merentasi organisasi, `OrganizationSco… | accepted |
| ADR-031 | Production readiness audit — performance/ops posture dan security hardening sebelum 24/7 kom… | accepted |
| ADR-032 | Usage-metering implementation specifics — pre-code grilling untuk ADR-029 #5-14 | accepted |
| ADR-033 | Sales Role-play "Quick Drill" mode — variant pada schema sedia ada (bukan feature/table bera… | accepted |
| ADR-034 | Leader-authored sales methodology injection (Training Type default + Scenario override) — du… | accepted |
| ADR-035 | Phase 8 (Settings, BYOK real key-routing, AI Knowledge Builder, Audit-log viewer) — skop dik… | accepted |
| ADR-036 | Retrieval ordering bug fix + Knowledge Library filter simplification — **dibina + verified** | accepted |
| ADR-037 | Phase 9 (QA) — skop dikunci, ADR ringkas (senarai slice + kriteria pass/fail), plus keputusa… | accepted |
| ADR-038 | Hybrid Retrieval — LLM semantic re-ranker menggantikan similarity-threshold numeric gate | accepted |
| ADR-039 | Sales Role-play — "Quick Drill" diganti "On-the-Spot Coach", methodology jadi embedded defau… | accepted |
| ADR-040 | Voice Recording & Transcription — Groq Whisper untuk universal voice-to-text + "Analyze a Re… | accepted |
| ADR-041 | UI/UX consistency audit + responsive refactor — skop app-wide dibenarkan sebagai lanjutan AD… | accepted |
| ADR-042 | Voice Transcription provider swap — Groq → DeepInfra (whisper-large-v3-turbo, hosted alterna… | accepted |
| ADR-043 | Auth indicator cookie expiry mismatch — `nakhoda_authed` diselaraskan dengan session lifetim… | accepted |
| ADR-044 | Platform Admin Panel — role `platform_admin` baharu, subscription tracking manual (trial + p… | accepted |
| ADR-045 | Sharing Group management — pindah dari PM-manual (`tinker`) ke Platform Admin UI, satu group… | accepted |
| ADR-046 | Org-specific custom feature module (JW Agency's calculator suite) — `enabled_modules` flag,… | accepted |
| ADR-047 | "Obsidian Gold" dark-luxury redesign — token system lock, main app dulu, Platform Admin ikut… | accepted |
| ADR-048 | Bottom-tab-bar mobile nav shell — gantikan hamburger drawer di bawah 640px, kedua-dua role | accepted |
| ADR-049 | Faraid Calculator module — Release 1A dikunci (deterministic engine backend, aggregate-count… | accepted |
| ADR-050 | Faraid Calculator Release 1B — estate workflow (asset/debt/wasiat itemized, money-conservati… | accepted |
| ADR-051 | Faraid impediment engine — FT-021/FT-022 ditutup, sub-set kecil ADR-049 #9's "ditangguh" dib… | accepted |
| ADR-052 | Faraid impediment — wire end-to-end (migration + API + UI), tutup gap ADR-051 punya Consequence | accepted |
| ADR-053 | Faraid V1 diluluskan untuk kegunaan dalaman TANPA menunggu external Syariah sign-off — super… | accepted |
| ADR-054 | Faraid V1 — audit penuh PRD §4.1 vs kod sebenar, kunci baki kerja supaya betul-betul ikut `d… | accepted |
| ADR-055 | Son's son / son's daughter (cucu) engine support, Slice 1 — isolated patterns sahaja, gabung… | accepted |
| ADR-056 | Family tree visual — dibina + verified (item terakhir ADR-054's 6-item audit) | accepted |
| ADR-057 | Rule explanations ("Mengapa bahagian ini?") — rule register dibina + verified, menggantikan… | accepted |
| ADR-058 | VERIFIED_INTERNAL — reviewer workflow, item terakhir PRD §4.1 "Case governance" V1 | accepted |
| ADR-059 | Cucu Slice 2 — son's daughter 1/6 complement dengan anak perempuan + compound asabah (PRD §1… | accepted |
| ADR-060 | Named-person mode — heir input per-individu dengan person-level facts (religion/lineage/aliv… | accepted |
| ADR-061 | Release 2 — Munasakhat (chained estate) + Takharuj (post-entitlement settlement) workflow | accepted |
| ADR-062 | Recording analysis transcription — full `whisper-large-v3` + language hint untuk long-path,… | accepted |
| ADR-063 | Faraid engine — datuk+saudara §15.3 (fard heir lain) + §15.4 (pool berbobot saudara perempua… | accepted |
| ADR-064 | Git workflow — GitHub remote + trunk-based branching + CI gate, dikunci sebelum deploy runbo… | accepted |
| ADR-065 | Account credential delivery (Plunk email) + trial-vs-bayar-terus pada org creation — passwor… | accepted |
| ADR-066 | List-manager UI standard app-wide — breakpoint iPad, stale-while-refetch, touch-target/a11y… | accepted |
| ADR-067 | Card/table split-point dikunci `lg:1024px` (bukan `md:768px`) — implementation-detail correc… | accepted |
| ADR-068 | Self-service forgot-password (reset-link via email) — buka semula ADR-065 #5's deferral | accepted |
| ADR-069 | Platform Admin — "Usage Analytics" (cross-org usage reporting, date-range) dan "Balance Prov… | accepted |
| ADR-070 | Support Ticket — agent/leader hantar isu (bug/feature request) terus kepada platform owner,… | accepted |
| ADR-071 | Scenario Builder — extend "Teach the Assistant" (BUILD-1..9) untuk turut bina `roleplay_scen… | accepted |
| ADR-072 | Public surface minimization — pre-auth bundle tak boleh bawa endpoint modul lain | accepted |
| ADR-073 | Network perimeter hardening — `api.appnakhoda.com` diletak belakang Cloudflare + DigitalOcea… | accepted |
| ADR-074 | Builder Sessions — senarai + resume untuk conversation "Teach the Assistant" yang tergantung… | accepted |
| ADR-075 | Knowledge Builder usage logging + cost breakdown "Details" per-purpose di Usage Analytics | accepted |
| ADR-076 | PrimeReact (free/MIT) diterima sebagai lapisan primitif UI kedua, app-wide, foundation-first… | accepted |
| ADR-077 | Client Tracker — tracker "Client Manager" tslagroup dibina sebagai feature generic default-s… | accepted |
| ADR-078 | ADR-073's firewall SSH-rule terlepas pandang keperluan Forge sendiri — Laravel push-to-deplo… | accepted |
| ADR-079 | ADR-038 re-ranker non-determinism — `temperature: 0` + `re_ranker_logs` table (follow-up #52) | accepted |
| ADR-080 | Agent-assisted disambiguation — re-ranker insufficient tawar pilihan chunk hampir sebelum es… | accepted |
| ADR-081 | Dynamic follow-up prompts — ganti CHAT-11's static suggestion dengan soalan susulan dijana L… | accepted |
| ADR-082 | Knowledge Assistant — conversation memory (multi-turn context) + query condensation untuk re… | accepted |
| ADR-083 | Client Tracker CSV import — header pairing ikut nama (bukan posisi) + preview + 3 mode dupli… | accepted |
| ADR-084 | Transcription provider swap — DeepInfra whisper → OpenAI `gpt-transcribe` (kedua-dua path),… | accepted |
| ADR-085 | Analyze a Recording — Multi-Stage Dialogue Structuring & Consultative Coaching Pipeline (sup… | accepted |
| ADR-086 | Integration of ElevenLabs Scribe v2 for Recording Analysis & Live Balance Provider (supersed… | accepted |
| ADR-087 | Web Search Fallback & Self-Learning Knowledge Ingestion Pipeline via OpenAI | accepted |
| ADR-088 | Smart AI-Assisted CSV Importer untuk Client Tracker — Normalisasi Semantik Zero-PII dan Dasa… | accepted |
| ADR-089 | Humanized Sales Role-play Ecosystem — AI Scenario Enhancement, Pembumian Sosioekonomi Guru M… | accepted |
| ADR-090 | Smart Document Ingestion Pipeline — OpenAI Vision OCR Fallback, AI Multi-Topic Splitting, Qu… | accepted |
| ADR-091 | Recording lifecycle ownership, idempotent confirmation and conservative recovery | accepted |
| ADR-092 | Grounded chat verdicts and truthful streaming completion | released |
| ADR-093 | One authoritative writer for message state | released |
| ADR-094 | Source visibility mirrors retrieval visibility (first-publication mark) | released |
| ADR-095 | Chat turn outcome metrics — counts from the message table, durations from a bounded per-turn… | released |
| ADR-096 | Chunk granularity — 600-character units, one owner, atomic swap (supersedes ADR-023 #3/#4 nu… | released |
| ADR-097 | Builder answers are born terminal; chat answers are not | released |
| ADR-098 | A turn's fate is recorded by one owner, and no request may lose or fake it | released |
| ADR-099 | An off-provider backup is only a backup when its artifact is verified, and the restore path… | released |
| ADR-100 | A release that moves the schema needs a verified checkpoint before it runs, or it does not run | accepted |
| ADR-101 | One transcription request per recording; speaker roles come from the provider, not from speaker order | released |
| ADR-102 | JW Calculators — Life First v2 parametric rate engine (`src/lib/tools/lifeFirst/`) + `test:tools` CI gate (supersedes ADR-046 #4 verbatim static lookup for Life First) | accepted |
| ADR-103 | Correct manual subscription payments with an append-only audit trail | released |
| ADR-104 | Attach a missing receipt without another payment or mutable evidence | merged |
| ADR-105 | Page the platform organization directory without dropping exact payment coverage | merged |
| ADR-106 | Roleplay turn staging, paired persistence and replay | merged |
| ADR-107 | Bound Client Tracker reads without making import depend on a page | merged |
| ADR-108 | Preview paid subscription expiry without changing access | merged |
| ADR-109 | Enforce recorded paid expiry with opt-in access ownership | released |
| ADR-110 | Current, approved answer evidence and serialized index lifecycle | merged |
| ADR-111 | Issue account setup links and enforce first-login state on the server | merged |
| ADR-112 | Clarify unspecified plans before using plan-specific facts | merged |
| ADR-113 | Versioned renewal receipt deadline, separate from generated answers | released |
| ADR-114 | Align browser routing with the verified Laravel session | merged |
| ADR-115 | Verified tenant funding before interactive AI calls | merged |
| ADR-116 | Recording-to-roleplay: reviewed fictional objection presets | released |
| ADR-117 | Atomic instant FAQ answer and source | released |
| ADR-118 | Drain the legacy FAQ writer in two releases | released |
| ADR-119 | Approved Content as evidence; examples as scripts | released |
| ADR-120 | Test one saved draft without making it retrievable | released |
| ADR-121 | Manual payments: separate recording from the Malaysia service period | released |
| ADR-122 | Explicit per-account ACP decisions | released; individual enrollment separate |

## ADR-001: Backend dan frontend dipisahkan — Laravel API + Next.js, bukan monolith

**Status:** Accepted

**Decision:** `backend/` ialah Laravel yang berfungsi sebagai API sahaja (tiada Blade view untuk UI produk). `frontend/` ialah satu Next.js (React) app yang menjadi satu-satunya UI untuk kedua-dua Agent Portal dan Leader/Admin Portal.

**Rationale:** Founder eksplisit nak stack dipisahkan (bukan Laravel+Livewire/Inertia sebagai satu unit) sebab sistem ni "bermain dengan integration LLM, RAG, knowledge library" — React/Next.js ekosistem (Vercel AI SDK) jauh lebih matang untuk UX streaming chat berbanding cuba streaming SSE dari PHP. Laravel kekal sebagai system of record (auth, knowledge lifecycle, audit) sebab itu kekuatan dia (Eloquent, migration, queue).

**Consequence:** Dua deployment berasingan, dua `package.json`/`composer.json`, kena jaga API contract antara keduanya secara manual (tiada shared type-gen automatik di MVP — lihat ADR-010).

---

## ADR-002: Next.js cover KEDUA-DUA portal, bukan Filament+Next.js split

**Status:** Accepted (menggantikan alternatif yang dipertimbang: Next.js untuk Agent Portal sahaja + Laravel/Filament untuk Leader/Admin)

**Decision:** Satu Next.js app deploy semua UI — Agent chat/roleplay DAN Leader dashboard/knowledge library/agent management.

**Rationale:** Founder pilih pendekatan ni walaupun alternatif (Filament untuk Leader/Admin) lebih laju untuk CRUD out-of-the-box. Keputusan founder: satu design system konsisten, satu stack untuk maintain, lebih penting daripada kelajuan awal CRUD scaffolding.

**Consequence:** Semua table/form/filter untuk Leader Portal (Knowledge Library, Product management, Unanswered Questions queue, dsb) kena dibina dalam React dari asas TailAdmin free (lihat ADR-011) — tiada CRUD generator percuma macam Filament bagi.

---

## ADR-003: Auth — Sanctum SPA cookie-based, via Next.js proxy/rewrite (bukan bearer token, bukan subdomain custom)

**Status:** Accepted

**Decision:** Auth guna Laravel Sanctum SPA mode (httponly cookie + CSRF token). Next.js `next.config.js` rewrite semua panggilan `/api/*` supaya browser nampak ia same-origin dengan Next.js app — Laravel dipanggil secara dalaman melalui proxy ni, bukan cross-origin terus dari browser.

**Rationale:** Dipertimbangkan bearer-token (ikut pattern project sedia ada founder, kedairuncitsoloz) tapi ditolak sebab: (1) kedairuncitsoloz punya bearer-token dipilih atas sebab konteks berbeza (guest-checkout storefront tanpa akaun customer sebenar — ADR-011 project tu), bukan analisis keselamatan mendalam; (2) sistem Nakhoda setiap user ada akaun sebenar dengan data sensitif (customer info yang agent masukkan), jadi bar keselamatan lebih tinggi — cookie httponly elak token disentuh JS (elak XSS-token-theft). Proxy/rewrite dipilih berbanding subdomain custom (`app.domain.com`+`api.domain.com`) sebab domain/branding produk belum settle (masih codename "Nakhoda") — proxy berfungsi terus atas default preview URL Vercel/Railway semasa dev/demo tanpa perlu domain dikunci awal.

**Consequence:** Semua panggilan Laravel dari Next.js client-side WAJIB laluan proxy (`/api/*` relative path), bukan URL Laravel terus. Migrate ke subdomain custom kemudian (bila domain settle) adalah trivial — tukar config rewrite sahaja, tak sentuh kod business logic.

---

## ADR-004: LLM completion call asal dari Next.js; Laravel hanya sedia retrieval + embedding

**Status:** Accepted

**Decision:** Bila agent hantar mesej — Next.js API route panggil Laravel `/api/retrieve` (pgvector search) dapatkan context, assemble prompt, **panggil LLM provider terus dari Next.js** guna Vercel AI SDK (`streamText`), stream terus ke UI. Selepas siap, Next.js POST balik transkrip + `knowledge_version_id` yang digunakan ke Laravel untuk disimpan (`messages`, `message_sources`).

**Rationale:** Vercel AI SDK direka khusus untuk pattern streaming chat ni (`useChat`, `streamText`, `generateObject`) — PHP/Laravel boleh buat SSE tapi kurang ergonomic dan CORS/cookie untuk streaming cross-origin tambah kerja. Embedding (untuk indexing knowledge & query-time retrieval) kekal di Laravel sebab Laravel yang memiliki DB/pgvector — dua panggilan AI berbeza (embedding di Laravel, completion di Next.js), masing-masing di belakang service layer sendiri untuk AI Provider Portability (NFR).

**Consequence:** Reliability risk — POST balik ke Laravel (`onFinish`) berlaku SELEPAS agent dah nampak jawapan penuh. Kalau POST gagal, jawapan sampai tapi `message_sources` traceability boleh hilang senyap. **Wajib** ada retry-with-backoff pada POST ni; kalau gagal juga, log sebagai `sync_failed` untuk reconcile — jangan silently drop (lihat NFR Reliability dalam prd.md).

---

## ADR-005: PostgreSQL + pgvector (bukan MySQL + vector DB berasingan)

**Status:** Accepted

**Decision:** Database ialah PostgreSQL dengan extension `pgvector` untuk vector search. Satu database untuk data relational DAN embedding — bukan MySQL+Pinecone/Qdrant.

**Rationale:** Tenant-isolation (org-scoping) adalah NFR paling kritikal dalam sistem ni — dengan Postgres+pgvector, setiap retrieval query (org filter + status filter + similarity search) adalah **satu SQL query atomic**. Dengan MySQL+vector DB berasingan, retrieval jadi dua round-trip (vector DB → MySQL metadata), dan setiap perubahan knowledge (archive/edit) kena disync manual ke dua sistem — risiko sync-consistency tepat di kawasan paling safety-critical (contoh: knowledge archived di MySQL tapi masih ada di vector DB = KNOW-5 dilanggar senyap). Skala sistem ni (ratusan/ribuan chunk per organization) jauh di bawah had pgvector, jadi tiada keperluan sebenar untuk vector DB dedicated.

**Consequence:** Perlu managed Postgres yang sokong pgvector extension (Supabase/Neon/Railway/RDS — semua sokong). Tiada kerja tambahan untuk sync dua sistem.

---

## ADR-006: DeepSeek untuk completion, OpenAI `text-embedding-3-small` untuk embedding

**Status:** Accepted

**Decision:** LLM completion (chat, roleplay, coaching report, knowledge builder) guna **DeepSeek**. Embedding (indexing + query retrieval) guna **OpenAI `text-embedding-3-small`**.

**Rationale:** Founder pilih DeepSeek berbanding Claude Haiku 4.5 (kedua-dua dipertimbang) atas sebab kos — belum ada committed paying customer (lihat prd.md §7 Assumptions), jadi kos operasi paling rendah jadi keutamaan berbanding margin kualiti BM/EN yang Claude mungkin ada. Anthropic sendiri tiada model embedding, jadi provider embedding sentiasa berasingan dari completion provider — OpenAI dipilih sebab piawai industri, murah, dan sokongan multilingual solid.

**Consequence:** Kedua-dua provider WAJIB di belakang service layer berasingan (AI Provider Portability NFR) — tukar DeepSeek ke provider lain kemudian (contoh bila revenue masuk, upgrade untuk kualiti) tak patut sentuh business logic, hanya config.

---

## ADR-007: Platform tanggung kos LLM by default, BYOK optional per organization

**Status:** Accepted

**Decision:** `organizations`/`system_settings` ada field `llm_mode` (`platform` | `byok`) dan `byok_api_key_encrypted` (nullable, encrypted at rest). Default `platform` — kos token ditanggung platform, dibundle dalam subscription. Leader boleh toggle ke `byok` dalam Settings kalau nak guna API key sendiri.

**Rationale:** Buyer sasaran (leader insurance/property/MLM, kebanyakan tak teknikal) akan terhalang kalau dipaksa setup akaun LLM provider sendiri sebagai default — friction besar yang boleh bunuh sign-up. Platform tanggung cost by default memudahkan onboarding; BYOK kekal sebagai opsyen untuk org yang cost-conscious/teknikal.

**Consequence:** Perlu metering usage per organization (NFR Cost Control) untuk elak platform mode jadi kos tak terkawal — cap/tier pricing perlu dirancang sebelum production launch sebenar (masih open question, lihat prd.md §16).

---

## ADR-008: Generic/white-label vertical scope dari hari satu (bukan takaful-only MVP)

**Status:** Accepted

**Decision:** Skema (`organization_id` + `vertical` field) dan build target dirancang generic (insurance, property, MLM, financial advisory) sejak permulaan — bukan fokus takaful sahaja dulu, walaupun hanya SATU contact (kawan takaful, status "interested belum committed") yang wujud semasa keputusan ni dibuat.

**Rationale:** Founder pilih ni walaupun disyorkan sebaliknya (fokus takaful dulu, generalize lepas ada validation). Justifikasi founder: nak produk yang boleh terus jual/scale lepas demo pertama, tak nak bina dua kali.

**Consequence — risiko yang direkodkan secara eksplisit**: kombinasi "generic scope + full MVP + belum ada committed customer" bermakna 1-2 bulan build effort berdasarkan spec yang **belum divalidate** oleh sesiapa di luar satu perbualan tak formal. Mitigation yang disyorkan (belum tentu dilaksana): discovery call ringkas dengan 2-3 prospect semasa fasa build untuk validate feature priority sebelum scope dikunci sepenuhnya.

---

## ADR-009: Full functional MVP dibina sequentially (Phase 1→9) sebelum sebarang outreach — bukan prototype-first

**Status:** Accepted

**Decision:** Semua 9 phase (Foundation → Knowledge Library → Document Ingestion → RAG Assistant → Unanswered Questions → Roleplay → Feedback/Dashboard → Notifications/Settings/Knowledge Builder/White-label → QA) dibina penuh dan berurutan sebelum demo/outreach pertama kepada mana-mana prospect, termasuk kawan takaful yang jadi sumber idea asal.

**Rationale:** Founder pilih ni tiga kali berturutan walaupun disyorkan sebaliknya (prototype ringkas dulu untuk validate, atau reorder phase supaya dua feature yang dah confirmed — RAG Assistant + Roleplay — siap dulu untuk demo awal ~3-4 minggu). Justifikasi founder: nak produk "terus boleh jual/scale", tak nak bina dua kali.

**Consequence**: Jarak masa antara idea asal dan demo pertama berpotensi panjang (1-2 bulan minimum, lebih kalau ada delay solo-build biasa). Disyorkan check-in berkala dengan kawan takaful (bukan demo, sekadar update status) supaya interest dia tak sejuk sebelum siap.

---

## ADR-010: Multi-app repo (bukan monorepo tooling sebenar)

**Status:** Accepted

**Decision:** `nakhoda/backend` (Laravel) dan `nakhoda/frontend` (Next.js) sebagai folder sibling dalam SATU git repo, masing-masing dengan `composer.json`/`package.json`, `node_modules`, install dan deploy sendiri. **Tiada** root `package.json`, `pnpm-workspace.yaml`, `turbo.json`, atau `nx.json`.

**Rationale:** Ikut pattern yang founder dah guna dalam project sedia ada (kedairuncitsoloz — `backend/`, `admin/`, `storefront/` sebagai sibling folder tanpa workspace tooling). Ini **bukan** monorepo dalam erti teknikal (tiada shared dependency graph/build orchestration) — istilah tepat: "multi-app repo" atau polyrepo-layout-dalam-satu-git-repo. Sesuai untuk solo builder: senang urus (satu tempat), tanpa overhead workspace tooling yang tak diperlukan pada skala projek ni.

**Consequence:** Tiada shared type-generation automatik antara Laravel API dan Next.js client — kontrak API perlu dijaga manual (atau tambah OpenAPI/type-gen kemudian kalau perlu, bukan keperluan MVP).

---

## ADR-011: TailAdmin free components sebagai asas; layout Pro-tier (chat, ai-settings) dibina semula custom, BUKAN dibeli atau di-scrape

**Status:** Accepted

**Decision:** Frontend guna `free-nextjs-admin-dashboard-main` (TailAdmin FREE v2.3.0) sebagai component library asas (layout shell, table, form, button, modal, calendar, auth pages). Layout `/text-generator` (chat UI) dan `/ai-settings` yang dipaparkan di `demo.tailadmin.com` **disahkan tiada** dalam free package (di-verify terus dengan scan `src/app` — tiada route berkaitan). Layout ni dibina semula dari asas guna komponen free package + Tailwind, dengan demo site sekadar rujukan visual struktur (bukan sumber kod/aset).

**Rationale:** Dua alternatif lain ditolak: (1) beli TailAdmin Pro — kos tambahan tak perlu sebab struktur yang kita perlukan (sidebar history, panel chat, tab settings) tak kompleks untuk dibina sendiri guna component asas yang free package dah ada; (2) scrape/salin HTML terus dari demo site — ditolak sebab risiko lesen (kandungan Pro-tier dipaparkan untuk tujuan jualan, bukan untuk disalin oleh bukan-pembeli).

**Consequence — penyesuaian yang WAJIB, bukan pilihan**: layout rujukan tak boleh disalin verbatim walaupun ada akses — dua elemen dalam demo TailAdmin **bercanggah** dengan reka bentuk sistem Nakhoda dan mesti diubah semasa bina semula:
1. Dropdown "model selector" (GPT/Claude/Grok) dalam demo → di Nakhoda, slot yang sama jadi **knowledge scope selector** (CHAT-4). Agent tak memilih LLM.
2. Tab "Personalization — AI Behavior sliders" (tone/creativity/output length) dalam demo → **tidak dibina** di Nakhoda, sebab bercanggah dengan NFR AI Grounding (jawapan mesti grounded pada approved knowledge, bukan "creative").

---

## ADR-012: Gatekeeper 3 lapisan sebelum panggilan LLM/embedding (kawalan kos)

**Status:** Accepted

**Decision:** Sebelum retrieval+LLM completion dipanggil untuk setiap mesej agent, tiga semakan berurutan dijalankan:
1. **Off-topic/prompt-injection keyword block** (Next.js, paling awal) — tolak terus mesej yang jelas cubaan keluar skop atau prompt injection, zero cost.
2. **Greeting/small-talk regex match** (Next.js) — balas canned reply untuk mesej macam "hi"/"terima kasih", zero cost, tetap disimpan ke `messages` dengan `response_status=canned`.
3. **Exact/near-match kat `question_variations`** (dalam endpoint `/api/retrieve` Laravel, sebelum embedding+vector search) — guna index `pg_trgm` pada column `question_variations`; kalau match, pulangkan `customer_response_example` terus, skip embedding DAN LLM completion sepenuhnya.

**Rationale:** Kos LLM completion (bukan embedding — embedding sangat murah berbanding completion) adalah pembelanjaan token terbesar per mesej. Tiga lapisan ni menjimatkan kos untuk kes well-defined tanpa cuba menggantikan semantic retrieval untuk soalan genuine terbuka — cubaan buat keyword filter umum untuk tentukan "boleh dijawab atau tidak" akan pecah pada bahasa campuran BM/EN dan reintroduce masalah asal (leader kena manually define setiap kemungkinan cara tanya).

**Consequence:** `question_variations` (field sedia ada dalam `knowledge_versions` sejak PRD asal) kini ada fungsi operasi konkrit (fast-path cache), bukan sekadar metadata. Tiada migration tambahan — cuma tambah index `pg_trgm`.

---

## ADR-013: `content_type` field ditambah pada `knowledge_versions`

**Status:** Accepted

**Decision:** Tambah enum `content_type` (`product_fact` | `sales_guidance` | `general`) pada `knowledge_versions`, tiada dalam skema PRD v1.0 asal.

**Rationale:** KNOW-12 ("bila product fact bercanggah dengan sales guidance, prioritize official product source") tak boleh dikuatkuasakan semasa Phase 4 (RAG retrieval/prompt assembly) tanpa cara untuk bezakan jenis kandungan. Murah tambah semasa Phase 2 (sebelum ada data sebenar), mahal retrofit lepas knowledge library dah penuh.

---

## ADR-014: `resolution_answer_text` field ditambah pada `unanswered_questions`

**Status:** Accepted

**Decision:** Tambah field `resolution_answer_text` (nullable) pada `unanswered_questions`, tiada dalam skema PRD v1.0 asal.

**Rationale:** UQ-8 ("leader boleh resolve tanpa publish sebagai knowledge") dan UQ-12 ("jawapan resolved boleh diakses dari conversation asal agent") tak boleh functional tanpa tempat simpan jawapan sebenar bila leader pilih untuk TIDAK convert jadi knowledge_item. PRD asal senyap tentang ni — gap yang perlu ditutup sebelum Phase 5 boleh dianggap lengkap.

---

## ADR-015: `creation_method` field ditambah pada `knowledge_versions`

**Status:** Accepted

**Decision:** Tambah enum `creation_method` (`manual` | `document_upload` | `ai_knowledge_builder` | `unanswered_question_resolution`) pada `knowledge_versions`, tiada dalam skema PRD v1.0 asal.

**Rationale:** BUILD-9 ("retain the creation method and approval record") secara literal hanya rujuk AI Knowledge Builder (Phase 8), tapi keperluan traceability yang sama sebenarnya merentasi EMPAT phase (Phase 2 manual, Phase 3 document, Phase 5 UQ resolution, Phase 8 knowledge builder). Satu field ni menutup keperluan traceability across kesemua laluan penciptaan knowledge, bukan hanya satu.

---

## ADR-016: Infra Notifications minimum dibina awal (Phase 5), polish penuh kekal Phase 8

**Status:** Accepted

**Decision:** Table `notifications` + logik cipta notification untuk event unanswered-question (baru/resolved) dibina semasa Phase 5, bukan tunggu Phase 8 (susunan asal PRD).

**Rationale:** UQ-11 (agent notified bila resolved) dan bahagian NOTI-2 yang berkaitan unanswered-question adalah **Mandatory** dan tak boleh functional tanpa sistem notification wujud — tapi sistem Notification PENUH (announcement, preferences, bulk actions — NOTI-1 hingga NOTI-6 sepenuhnya) kekal Phase 8 ikut urutan asal. Ini bukan reorder phase, sekadar extract keperluan minimum yang blocking Phase 5.

---

## ADR-017: Leader CRUD untuk `roleplay_scenarios` ditambah (bukan FR eksplisit dalam PRD)

**Status:** Accepted

**Decision:** Tambah CRUD ringkas (`GET/POST/PUT/DELETE /api/roleplay-scenarios` + UI `/admin/roleplay-scenarios`) untuk leader urus scenario roleplay, walaupun PRD tak listkan ni sebagai functional requirement eksplisit di Section 7.5 (ROLE-1 hingga ROLE-11 semua dari perspektif agent MEMILIH scenario, bukan leader MENCIPTA).

**Rationale:** PRD sengaja letak "Scenario Authoring" (custom scenario, customer behaviour rules, difficulty rules) sebagai Future Phase — tapi tanpa SEBARANG cara leader tambah scenario asas (title, training_type, product, personality, difficulty, language), setiap scenario baru perlukan campur tangan developer secara terus, yang tak praktikal secara operasi selepas MVP live. CRUD ringkas ni BUKAN "Scenario Authoring" penuh (tiada custom behaviour rules) — cuma keperluan operasi minimum.

---

## ADR-018: Build order — thin vertical slice (backend + UI serentak, wire ke API sebenar dari awal), bukan UI-first-then-wire

**Status:** Accepted

**Decision:** Untuk setiap phase (1–9), backend endpoint dan skrin UI untuk feature yang sama dibina serentak dan diwire terus ke API sebenar dari permulaan — bukan bina keseluruhan UI/UX dengan mock data dulu, pastu wire ke backend kemudian sebagai langkah berasingan.

**Rationale:** Dipertimbangkan pendekatan UI/UX → functionality → wire-to-backend, tapi ditolak atas dua sebab: (1) risiko/ketidakpastian sebenar sistem ni terletak di backend (sufficiency gate, tenant isolation, versioning, gatekeeper 3 lapisan — lihat ADR-012), bukan di UI — UI/UX sistem ni relatif standard (admin dashboard + chat) dan TailAdmin free dah bagi struktur asas (lihat ADR-011), jadi tiada banyak "UX belum pasti" yang perlu divalidate secara visual dulu; (2) UI dibina against mock data hampir pasti perlukan rework bila diwire ke API sebenar (shape response jarang sepadan 100% dengan andaian mock) — ini bercanggah dengan sebab founder pilih full-MVP dari awal (ADR-009: "tak nak bina dua kali"). Auth (Phase 1) khususnya hampir mustahil dibina bermakna secara UI-first — flow cookie+CSRF Sanctum (ADR-003) perlukan backend sebenar untuk diuji.

**Consequence:** Setiap phase breakdown dalam `prd.md` §15 disusun sebagai backend+frontend bersama, bukan fasa backend berasingan diikuti fasa frontend berasingan. Spike visual throwaway (explore komposisi komponen/branding TailAdmin) dibenarkan sebelum Phase 1 kalau perlu, tapi tidak dianggap sebahagian urutan build sebenar.

---

## ADR-019: TailAdmin kekal satu-satunya asas UI untuk keseluruhan MVP; sebarang penggabungan template lain (contoh NeedMCP) atau rebuild UI/UX ditangguh selepas MVP disahkan oleh pilot sebenar

**Status:** Accepted

**Decision:** Sepanjang Phase 1–9, TailAdmin free (ADR-011) kekal sebagai SATU-SATUNYA asas visual/component untuk seluruh aplikasi. Tiada penggabungan dengan sistem template/style lain (contoh: needmcp.com — MCP server pihak ketiga yang menyediakan 90+ UI style dan wireframe siap) semasa fasa MVP ni.

**Rationale:** Founder bertanya sama ada nak gabungkan TailAdmin dengan salah satu style dari needmcp.com (khususnya untuk isi jurang chat/ai-settings UI yang dikenal pasti dalam ADR-011). Ditolak untuk fasa MVP atas tiga sebab: (1) menambah sistem design kedua serentak dengan usaha vertical-slice (ADR-018) menambah risiko ketidakkonsistenan visual (dua "bahasa design" berbeza dalam satu app) pada masa yang patut fokus kat wiring logic; (2) belum ada pilot sebenar — melabur masa polish/gabung UI sebelum tahu macam mana pengguna sebenar guna sistem adalah pelaburan awal yang berisiko sia-sia, berbanding refine selepas dapat feedback sebenar; (3) needmcp adalah MCP server pihak ketiga yang generate/fetch kod — memerlukan penilaian trust/supply-chain berasingan (apa sebenarnya `npx needmcp setup` install/akses) sebelum diguna pakai, bukan keputusan yang patut dibuat tergesa-gesa semasa scaffold.

**Consequence:** Sebarang penilaian NeedMCP (atau template/style lain) untuk mengisi jurang chat/ai-settings UI, atau rebuild UI/UX yang lebih menyeluruh, ditangguh sebagai aktiviti berasingan **selepas** MVP disahkan dengan pilot sebenar — bukan sebahagian skop Phase 1–9 dalam `prd.md`.

---

## ADR-020: Dedicated `nakhoda_authed` indicator cookie for proxy.ts; hard navigation (not `router.push`) on login/logout

**Status:** Accepted — ditemui semasa Phase 1 scaffold melalui manual browser testing (bukan direka awal, jadi direkodkan sebagai nota amaran untuk phase akan datang)

**Decision:**
1. `AuthController::login()` menetapkan cookie `nakhoda_authed=1` (httponly, tiada tarikh luput/forever) selepas login berjaya. `AuthController::logout()` dan `EnsureAccountIsActive` middleware memadam cookie ni (`Cookie::forget`). `frontend/src/proxy.ts` check kewujudan cookie NI sahaja untuk optimistic auth check — **bukan** cookie session Laravel (`nakhoda-session`).
2. Selepas login berjaya (`SignInForm.tsx`) dan selepas logout (`UserDropdown.tsx`), guna **hard navigation** (`window.location.href`) — bukan `router.push()` Next.js.

**Rationale:**
1. **Kenapa bukan cookie session Laravel**: `StartSession` middleware Laravel mengeluarkan cookie session untuk **setiap** pelawat, log in atau tidak — kewujudan cookie tu sendiri tak bermakna authenticated. Bug sebenar dijumpai semasa testing: lepas logout, `session()->invalidate()` cipta session ID baru (anonymous) yang disertakan sebagai cookie pada response yang sama — jadi `nakhoda-session` cookie **masih wujud** lepas logout, cuma tak authenticated. Proxy yang check kewujudan cookie ni akan silap anggap user masih login, redirect balik ke `/` bila cuba ke `/signin`.
2. **Kenapa hard navigation, bukan `router.push`**: Walaupun cookie indicator dah betul, `router.push()` selepas login/logout still tak konsisten redirect — Next.js App Router punya **Router Cache** boleh simpan keputusan proxy yang lama (contoh: keputusan "redirect ke /signin" untuk `/` yang di-cache dari sebelum login) dan sajikan semula tanpa re-evaluate proxy.ts dengan cookie terkini. Hard navigation (`window.location.href`) paksa document request penuh, proxy.ts wajib re-run dengan cookie yang betul-betul terkini — tiada risiko cache basi untuk transition sensitif keselamatan macam ni.

**Consequence:** Sebarang endpoint/logic akan datang yang mengubah status authentication (contoh: force-logout bila account dihapus, session expire handling) **wajib** turut kemaskini/padam `nakhoda_authed` cookie yang sama, dan sebarang redirect selepas perubahan authentication state (bukan navigasi biasa dalam app) patut guna hard navigation, bukan `router.push`/`Link`. Ini pattern yang mudah terlupa — tiada compiler/linter akan tangkap kesilapan ni, hanya testing manual end-to-end yang dedahkan bug ni pada Phase 1.

---

## ADR-021: Knowledge item lifecycle — derived version state, delete/archive/restore semantics, Duplicate dibuang dari skop KNOW-6

**Status:** Accepted — dikunci semasa sesi "grilling" plan Phase 2, sebelum skema/kod ditulis

**Decision:**
1. `knowledge_versions` **tiada** column `status` sendiri. Status setiap version (current/pending/superseded) di-derive semata-mata daripada `knowledge_items.current_version_id` + `version_number`: current = `version_number` bersamaan `current_version_id`; pending = `version_number` terbesar tapi bukan current (bermakna ada draft edit belum publish); superseded = `version_number` lebih kecil dari current.
2. Edit pada item `published` cipta version *pending* baharu bila leader save perubahan buat kali pertama (bukan setiap keystroke); edit seterusnya sebelum publish/discard mengemaskini version pending yang sama (bukan cipta row baharu tiap kali save). Action **"Discard draft changes"** hard-delete version pending tu terus — tiada nilai audit sebab tak pernah live.
3. Hard **delete** hanya dibenarkan untuk item yang **tak pernah** published (tiada sejarah `current_version_id` pernah di-set). Item yang pernah published hanya boleh **archive**, bukan delete, supaya version history + audit trail kekal utuh. `knowledge_items` guna Laravel `SoftDeletes`; `knowledge_versions` dan `knowledge_audit_logs` (jadual baharu, lihat #6) tidak pernah hard-delete.
4. Action **restore** (`archived` → `draft`) ditambah — tiada dalam KNOW-6 asal — untuk bawa balik item YANG SAMA (id sama, version history sama, audit continuity terjaga) selepas archive, berbeza daripada "duplicate" (id baharu, history baharu). Restore letak balik ke `draft` (bukan terus `published`) supaya leader wajib re-review sebelum content lama live semula.
5. Action **duplicate** (KNOW-6, ditandakan Mandatory dalam PRD asal) **dibuang** dari skop Phase 2. Founder nilai manual copy-paste content dalam form create yang sedia ada dah memadai — bina/maintain endpoint+UI berasingan untuk ni tak sepadan dengan value tambahan. Boleh ditambah semula kemudian kalau keperluan sebenar timbul (belum ada bukti keperluan operasi setakat ni, sama semangat dengan ADR-017).
6. `AuditLogService::record($action, $model, array $metadata = [])` — satu service tunggal untuk semua entry `knowledge_audit_logs` (jadual polymorphic baharu: `organization_id`, `user_id`, `action`, `auditable_type`, `auditable_id`, `metadata` json — memenuhi AUDIT-1..3), dipanggil dari setiap controller action (create/edit/publish/unpublish/archive/restore/delete). Ikut pattern `NotificationService` sedia ada (NOTI-6).

**Rationale:** `current_version_id` + `status='published'` KEKAL satu-satunya enforcement mechanism untuk KNOW-5 (bukan sekadar UI filter) — sebarang state tambahan yang boleh out-of-sync dengan pointer ni (contoh: column `status` berasingan pada version) ditolak sebab risiko dua sumber kebenaran yang boleh diam-diam tak sync. Delete dihadkan pada draft-never-published sebab AUDIT-1..3 perlukan audit trail durable untuk apa-apa yang PERNAH sampai ke agent — delete penuh akan musnahkan trail tu. Restore ditambah sebab gap sebenar dikenal pasti dalam PRD (archive tiada laluan balik eksplisit), tapi duplicate dibuang sebab overhead build tak sepadan dengan value — keputusan founder, deviation eksplisit dari KNOW-6.

**Consequence:** Action set `knowledge_items` jadi: **create, open, edit, archive, publish, unpublish, restore, delete** — bukan create/open/edit/**duplicate**/archive/publish/unpublish/delete macam KNOW-6 asal. Sebarang UI/test yang rujuk "duplicate" untuk knowledge item dialih ke flow copy-paste manual dalam form create. `AuditLogService` wajib digunakan (bukan insert terus `DB::table()`) untuk sebarang event audit baharu akan datang, supaya Phase 8 (AUDIT-8 UI) tak perlu grep berbilang tempat untuk cari mana audit log ditulis.

---

## ADR-022: Document Ingestion — extraction/AI dua peringkat berasingan, satu document = satu draft, AI-suggestion dipanggil dari Next.js (bukan Laravel, ikut ADR-004)

**Status:** Accepted — dikunci semasa sesi "grilling" plan Phase 3, sebelum skema/kod ditulis

**Decision:**
1. **Extraction dan AI-suggestion adalah DUA peringkat berasingan, bukan satu step, dan berlaku di DUA app berlainan.** Peringkat 1 (traditional parsing — `smalot/pdfparser`/`phpoffice/phpword`, zero token, sentiasa jalan) berlaku dalam **Laravel async job**, keluarkan raw text dari fail, set `source_documents.status = 'extracted'`. Peringkat 2 (AI suggestion — satu completion call, guna text yang **dah** di-extract, bukan fail/gambar asal) berlaku di **Next.js** (bukan Laravel — lihat #5), dipanggil **automatik** bila leader punya ingestion review page detect status `extracted` (bukan button klik, tapi juga bukan literally "dalam job Laravel yang sama" — lihat #5 untuk sebab). Kalau extraction gagal, `status = 'failed'` terus, tiada AI call langsung berlaku (zero token cost pada kegagalan) — Laravel job **tidak pernah** memanggil LLM completion.
2. **Scanned/image-only PDF (tiada text layer) — reject terus**, `source_documents.status = failed` dengan mesej error jelas, leader diarah paste text terus (DOC-2) sebagai alternatif. Tiada OCR/vision model ditambah dalam Phase 3 — konsisten dengan DOC-1 ("text-based PDF" sahaja) dan §17 (scanned-document support kekal future phase).
3. **Satu document = satu knowledge draft**, bukan berbilang draft ikut section, dan draft tu **dicipta serta-merta lepas Peringkat 1** (bukan tunggu AI) — Laravel job cipta **satu** `knowledge_items` row (`status: draft`, `creation_method: document_upload` — value ni dah wujud dalam enum sejak ADR-015, `source_document_id` diisi, `title` = nama fail, `approved_content` = raw extracted text) + satu version. Ini bermakna DOC-3 (Mandatory) dipenuhi 100% oleh Laravel sahaja, tanpa bergantung pada Next.js/AI langsung sempurna. Bila Peringkat 2 (Next.js) siap generate cadangan, ia **enrich** draft yang SAMA tu guna endpoint `PUT /leader/knowledge-items/{id}` yang sedia ada (Phase 2) — bukan cipta row baharu. Kalau leader buka ingestion review sebelum AI-enrich sempat jalan, atau AI gagal/timeout, draft raw-text tu tetap wujud dan boleh terus di-edit manual — tiada dead-end.
4. DOC-5 punya empat action ("edit, reject, merge, atau approve") mapped kepada mekanisme Phase 2 yang sedia ada, **tiga** daripada empat tiada kod baharu langsung:
   - **Edit** → form edit knowledge item sedia ada.
   - **Reject** → action delete-draft sedia ada (hanya wujud untuk item yang tak pernah published, ADR-021 #3).
   - **Approve** → action Publish sedia ada.
   - **Merge** (SATU-satunya laluan baharu) → satu endpoint baca-sahaja baharu (`GET /leader/knowledge-items/{id}/similar`) jalankan `pg_trgm` similarity check (DOC-9) terhadap knowledge sedia ada dalam org yang sama, dipanggil oleh Next.js **lepas** draft di-enrich (title/content dah bermakna, bukan nama fail mentah — lebih tepat berbanding check sebelum enrich). Leader pilih "merge into [item sedia ada]" → content draf baharu jadi asas *pending version* pada item **sedia ada** tu (guna mekanisme pending-version ADR-021 #1/#2 yang dah ada), draf baharu yang dicipta di #3 dibuang.
5. **AI-suggestion call (Peringkat 2) berlaku di Next.js, BUKAN Laravel** — ikut ADR-004 (LLM completion asal dari Next.js, guna Vercel AI SDK). Laravel **tidak** ada `LlmCompletionService` untuk ni. Bentuk konkrit: leader punya ingestion review page (Next.js) poll/detect `source_documents.status = 'extracted'`, automatik (bukan button) panggil satu Next.js API route yang buat `generateObject` (Vercel AI SDK, structured output — title/tags/category name/product name/language/content_type/question_variations/customer_response_example) ke DeepSeek, resolve category/product **nama** yang AI bagi kepada `category_id`/`product_id` sedia ada dalam org (fetch list org punya categories/products dulu, match by name — kalau tiada match, biar null, leader pilih manual; kedua-dua field dah nullable dalam skema Phase 2), lepas tu panggil `PUT /leader/knowledge-items/{id}` (Laravel, sedia ada) untuk enrich draft. Satu completion call per document, text-only (extracted text yang dihantar, bukan file/gambar asal).
6. **`organizations.llm_mode`/`byok_api_key_encrypted`** (ADR-007) dan Settings UI untuk BYOK toggle **KEKAL Phase 8** ikut susunan asal PRD §15 — Phase 3/4 guna satu provider platform-default global (Next.js env config, bukan per-organization) sehingga Phase 8 tambah routing per-org.
7. Fail sumber (`source_documents`) disimpan di Laravel `local` filesystem disk (private), diproses via `database` queue driver — kedua-dua dah default config scaffold sedia ada, tiada infra baharu diputuskan (object storage sebenar untuk production kekal TBD, PRD §16).

**Rationale:** Extraction dan AI-suggestion dipisah supaya kos token TIDAK wajib untuk setiap upload — DOC-3 (proses jadi draft, Mandatory) dipenuhi sepenuhnya oleh Peringkat 1 sahaja (dan draft dicipta serta-merta lepas Peringkat 1, bukan tunggu AI, supaya kegagalan/ketiadaan Peringkat 2 tak pernah blocking DOC-3); DOC-4 (cadangan title/summary/dll, Important — bukan Mandatory) adalah layer bantuan di atas, bukan prasyarat. Founder nyatakan risau jimat token secara eksplisit — pemisahan dua peringkat ni jawapan langsung: dokumen yang extraction gagal tak pernah sampai ke LLM. Satu-document-satu-draft dipilih berbanding per-section splitting sebab kerumitan (table/state baharu untuk "draft candidates", UI review berbilang draf) tak sepadan dengan value untuk MVP — leader tetap boleh manual pecah content dalam form edit kalau perlu. AI-suggestion diletak di Next.js (bukan Laravel) sebab ADR-004 dah lock keputusan ni untuk SEMUA completion call, atas sebab AI Provider Portability yang sama — Phase 3 nak buat pengecualian (batch/async, tiada UI streaming) akan cipta dua pattern berlainan untuk perkara yang sama, lebih baik ikut pattern sedia ada (Next.js panggil LLM, POST/PUT balik ke Laravel untuk simpan) walaupun guna `generateObject` bukan `streamText`. BYOK routing kekal Phase 8 sebab PRD dah scope Settings UI di situ secara eksplisit — tak nak tarik scope awal tanpa sebab kukuh.

**Consequence:** `source_documents` table baharu (`organization_id`, `uploaded_by`, `original_filename`, `file_path`, `mime_type`, `size`, `status` [`pending`/`processing`/`extracted`/`completed`/`failed`], `error_message` nullable, `extracted_text` nullable). Reka bentuk AI-suggestion (Next.js `generateObject` + service module) diletak di lokasi yang Phase 4 (RAG chat) dan Phase 6 (roleplay) dan Phase 8 (knowledge builder) semua akan reuse pattern yang sama (bukan kod yang sama secara literal, tapi lokasi/convention "semua completion call di Next.js" yang konsisten) — sebarang penambahan provider baharu (contoh Gemini) lepas ni hanya tambah config/binding baharu di Next.js, tak sentuh Laravel langsung. Kalau Phase 8 kemudian tukar provider platform-default (ADR-006 masih lock DeepSeek buat masa ni), itu memerlukan ADR baharu yang supersede ADR-006, bukan edit terus.

**Nota implementasi ditemui semasa build (kekal untuk Phase 4/6/8 rujuk balik)**: `src/lib/server/backendFetch.ts` (Route Handler → Laravel, first caller ni) mula-mula 401 pada setiap call walaupun cookie sudah betul di-forward — puncanya Sanctum punya `EnsureFrontendRequestsAreStateful` hanya anggap request cookie-authenticated bila Referer/Origin host request tu sepadan `SANCTUM_STATEFUL_DOMAINS`; server-side `fetch()` biasa tak set header tu langsung. Fix: set `Referer`/`Origin` header pada outbound fetch ke asal origin request masuk (`incoming.nextUrl.origin`). Sebarang Route Handler akan datang yang panggil Laravel server-side (Phase 4 `/api/retrieve`, dll) WAJIB reuse `backendFetch.ts` yang sama, bukan tulis fetch baharu — elak bug 401 yang sama berulang.

---

## ADR-023: RAG Knowledge Assistant — pgvector library, chunk lifecycle, reliability tanpa fail-closed, threshold sufficiency, gatekeeper 1-2, scope Phase 4 dikemaskini

**Status:** Accepted — dikunci semasa sesi "grilling" plan Phase 4, sebelum skema/kod ditulis

**Decision:**

1. **Integrasi pgvector guna library rasmi `pgvector/pgvector-php`** (bukan raw SQL tulis tangan) — library ni diselenggara oleh organisasi pgvector sendiri, sedia Eloquent cast + query helper untuk cosine distance. Dipilih atas sebab maintainability/scale berbanding kos satu dependency tambahan.

2. **Conversation model ikut pattern ChatGPT/Gemini — user-triggered, bukan auto-timeout.** Satu `conversations` row kekal "terbuka" selama-lamanya secara logik; conversation baharu **hanya** dicipta bila agent klik "New Chat" secara eksplisit (atau mula chat kali pertama tanpa conversation aktif). Tiada session-timeout/idle-detection logic — lebih ringkas untuk dibina dan sepadan dengan mental model yang agent/leader dah biasa guna.

3. **Mekanik chunking:** saiz chunk dianggarkan guna kiraan huruf (bukan tokenizer library sebenar — anggaran ~4 huruf = 1 token, cukup tepat untuk keperluan ni, elak dependency tambahan). Target ~300–500 token (~1,200–2,000 huruf) setiap chunk, overlap ~50 token (~200 huruf) antara chunk bersebelahan bila `approved_content` perlu dipotong berbilang bahagian. `question_variations` dan `customer_response_example` (biasanya pendek) masing-masing jadi **satu** chunk penuh (tak dipotong lagi); semua chunk dari satu version warisi `content_type` version tu (untuk KNOW-12 priority di `/api/retrieve`).

4. **Soft-cap ~2,000 huruf pada `approved_content`**, ditunjuk sebagai amaran/cadangan dalam UI form (bukan hard block) — menggalakkan leader tulis knowledge item yang fokus/atomic (satu topik setiap item, amalan RAG yang baik) tanpa risiko sekat content yang genuinely perlu panjang (contoh: klausa T&C penuh yang tak boleh dipendekkan atas sebab compliance). Content yang melebihi soft-cap tetap diterima, cuma masuk laluan "dipotong + overlap" di #3 sebagai kes minoriti, bukan default.

5. **Chunk hanya wujud sepanjang version tu `published` DAN masih `current_version_id`.** Chunking berlaku hanya bila status jadi `published` (publish pertama kali ATAU publish satu pending version) — tidak pernah pada draft/edit yang belum approved. Bila `current_version_id` berpindah ke version lain (republish), atau item di-unpublish/archive, chunk version yang tak lagi current/published **dipadam terus** (bukan soft-hide) — chunk ialah hasil kerja embedding yang boleh dijana semula bila-bila, bukan data asal yang perlu disimpan kekal (beza dengan `knowledge_items` yang guna `SoftDeletes`). Restore (`archived` → `draft`, ADR-021 #4) diikuti publish semula akan jana chunk baharu dari content yang (mungkin) dah berbeza, bukan reuse chunk lama.

6. **`message_sources` rujuk `knowledge_version_id` + `chunk_source_field` (`approved_content`/`question_variations`/`customer_response_example`) + `chunk_index` + `similarity_score` — BUKAN `knowledge_chunk_id` terus, dan tiada column snapshot teks.** Ini selamat sebab `knowledge_versions` row yang PERNAH `published`+`current` dijamin tak pernah diubah lagi selepas itu (`KnowledgeItemController::applyVersionEdit()` — edit lepas publish sentiasa cipta/kemaskini version *pending* baharu, tak pernah mutate version yang sedang current), dan item yang pernah published tak boleh hard-delete (ADR-021 #3) — jadi `knowledge_versions` row sendiri dah jadi "snapshot kekal" secara semula jadi, tak perlu duplicate teks. Ini juga elak `message_sources` bergantung pada lifecycle `knowledge_chunks` yang sengaja dipadam-cipta-semula (#5) — audit trail (Traceability/Auditability NFR) kekal utuh walau chunk asal dah lama dipadam.

7. **Reliability — tiada "fail-closed"; write-ahead + retry-dengan-jitter secara background + sweep job sebagai jaring terakhir.** Sebelum AI mula streaming jawapan, satu `messages` row (status `in_progress`) dicipta dulu. AI terus streaming jawapan kat agent tanpa langsung menunggu/bergantung pada langkah ni berjaya — tiada apa-apa yang boleh sekat/tunda jawapan sampai kat agent. Selepas streaming siap, Next.js (guna Next.js 16's `after()`) kemaskini row tu dengan kandungan penuh + `message_sources`, secara background (invisible kat user). Kalau gagal, cuba semula sehingga 5–6 kali merentasi ~1 minit dengan *jittered backoff* (elak "thundering herd" bila banyak retry cuba serentak lepas outage pendek). Kalau semua percubaan gagal, row `in_progress` tu kekal wujud — satu scheduled job Laravel jalan berkala, detect row yang tersekat `in_progress` lebih lama dari threshold (contoh 5 minit), tanda `sync_failed` untuk reconciliation kemudian. Tiada UI leader-facing khas untuk `sync_failed` dibina di Phase 4 — cukup pastikan status tu boleh di-query untuk Phase 7 punya dashboard nanti.

8. **Sufficiency gate (`sufficient: true/false`) guna skor similarity chunk #1 sahaja** (bukan pendekatan adaptif macam jurang skor #1 vs #2) — approach ringkas dipilih sebab tiada data pilot sebenar lagi untuk tune pendekatan lebih kompleks (ADR-009). Nilai cut-off bermula **0.75** (skala 0–1) sebagai *starting point*, **disimpan sebagai setting yang boleh diubah** (bukan hardcode dalam logic) — dijangka perlu dilaraskan lepas ada data penggunaan sebenar. Threshold ni cuma kawal keputusan "jawab atau tidak"; bilangan chunk yang dihantar kat LLM sebagai konteks (top-N, bukan cuma #1) satu perkara berasingan.

9. **`answer_feedback` (CONV-4/5/6 — Helpful/Not-Helpful, report-incorrect, jadi leader review item) masuk skop Phase 4**, bukan ditangguh ke Phase 7 — PRD's implementation table sendiri sebut Phase 7 "reuse of **Phase 4's** `answer_feedback`", jadi capture mechanism (button/form) sepatutnya dibina sekali dengan chat, Phase 7 cuma tambah dashboard aggregation di atasnya. Ini bukan automated learning — leader tetap yang review dan buat keputusan berdasarkan signal ni, sistem tak auto-ubah threshold/content sendiri.

10. **Gatekeeper lapisan 1 (off-topic/prompt-injection, Next.js) skop sengaja SEMPIT** — hanya tangkap dua corak yang jelas: (a) percubaan prompt-injection yang dikenali (contoh "ignore your instructions/role", "reveal your system prompt"), (b) permintaan yang jelas di luar domain produk/jualan (contoh minta puisi, kod, soalan geografi am). Tidak cuba menilai "boleh dijawab atau tidak" secara umum (itu kerja #8) — elak jerat yang ADR-012 dah beri amaran ("reintroduce keperluan leader predict setiap cara tanya"). Mesej yang tak match mana-mana corak **terus lepas** ke retrieval (fail-open by default). Senarai kata kunci/corak **hardcoded dalam code** (bukan per-organization/database-driven) — corak serangan/off-topic bersifat universal merentasi vertical, bukan business-specific content. Lapisan 2 (greeting/small-talk) sama pendekatan — senarai kata kunci BM/EN/campuran hardcoded, balas canned reply.

11. **CHAT-14 (compliance reminder text, Mandatory) perlukan `system_settings` table versi minima dibina AWAL di Phase 4**, bukan tunggu Phase 8 penuh — ikut pattern ADR-016 (extract infra minimum yang blocking, tangguh polish penuh). Table minima ni cuma bawa `compliance_reminder_text` (default generic kalau leader belum customize); Settings UI penuh (welcome message, enabled languages, LLM mode/BYOK toggle, dll — AUDIT-4) kekal Phase 8 macam dirancang asal.

12. **Skop Phase 4 dikemaskini merangkumi 4 keperluan yang mudah terlepas pandang** (bukan cuma "chunking+retrieval+chat" macam garis besar PRD §15): CHAT-4 (selector skop knowledge All/General/produk tertentu dalam chat UI — slot yang sama dengan "model selector" dalam demo TailAdmin, ikut ADR-011 #1), CONV-2 (skrin sejarah conversation — senarai/cari/rename/padam, berasingan dari skrin chat aktif), CONV-3 (auto-generate tajuk ringkas conversation), CONV-7 (indikator "ada soalan pending review" pada senarai conversation, bersambung `answer_feedback.review_status`).

13. **Susunan build-slice (vertical-slice style, ADR-018):** 0. Schema+infra (`knowledge_chunks` + extension `vector`, `conversations`, `messages`, `message_sources`, `answer_feedback`, `system_settings` minima; install `pgvector-php`) → 1. Chunking+embedding pipeline (on-publish) → 2. `/api/retrieve` (pgvector search + threshold gate #8 + gatekeeper lapisan 3 + filter produk/kategori untuk CHAT-4) → 3. Gatekeeper lapisan 1–2 (Next.js) → 4. Chat streaming endpoint+UI aktif (`streamText()`/`useChat()`, "New Chat" #2, knowledge-scope selector, follow-up prompts/copy/typing-state, reliability #7) → 5. Conversation history UI (CONV-2/3/7) → 6. Feedback UI (#9) → 7. Reliability sweep job (Laravel scheduled task) → 8. Compliance reminder (#11, dipaparkan dekat input chat).

**Rationale:** Setiap keputusan di atas timbul dari mengesan kebergantungan yang tak eksplisit dalam PRD v1.0/§10/§13 — contoh #6 (message_sources) hanya jelas selepas cross-check dengan tingkah laku sebenar `applyVersionEdit()` yang dibina di Phase 2; #11 (system_settings minima) timbul dari percanggahan CHAT-14 (Mandatory) vs sequencing PRD sendiri yang letak Settings di Phase 8; #12 timbul dari cross-check senarai penuh CHAT-1..15/CONV-1..7 berbanding garis besar ringkas PRD §15's implementation table. #7 (reliability) sengaja elak "fail-closed" selepas dipertimbangkan risiko UX/adoption — window risiko yang tinggal (rekod hilang) disempitkan ke tahap "seluruh sistem down berterusan", situasi di mana kehilangan satu log chat bukan lagi isu utama.

**Consequence:** `knowledge_chunks` table baharu (`organization_id`, `knowledge_version_id`, `content`, `content_type` [warisan dari version], `chunk_source_field`, `chunk_index`, `embedding vector(1536)`) — row dicipta/dipadam mengikut lifecycle #5, **tiada** soft-delete/`deleted_at` padanya. `conversations`/`messages`/`message_sources`/`answer_feedback` table baharu ikut struktur #2/#6/#9. `system_settings` table baharu tapi **sengaja tak lengkap** (cuma `compliance_reminder_text` buat masa ni) — Phase 8 akan `ALTER TABLE` tambah column lain, bukan redesign. Sebarang Route Handler Next.js yang panggil Laravel server-side (`/api/retrieve`, dll) WAJIB reuse `backendFetch.ts` (nota implementasi ADR-022). `frontend/.env.local` punya `DEEPSEEK_API_KEY` kini diisi (dipindah dari key yang sebelum ni tersalah letak dalam `backend/.env`) — Phase 4 boleh diuji end-to-end sebenar (real browser + real completion call), bukan graceful-degradation sahaja macam Phase 3.

---

## ADR-024: Unanswered Questions — titik cipta record, mekanik grouping/merge, penghantaran resolution, dan notification infra minimum, skop Phase 5 dikemaskini

**Status:** Accepted — dikunci semasa sesi "grilling" plan Phase 5, sebelum skema/kod ditulis

**Decision:**

1. **Enum status penuh (6 nilai ikut UQ-4) dimodelkan dari awal**, walaupun `draft_prepared` (AI Knowledge Builder) hanya reachable di Phase 8: `pending_review` (default), `in_review`, `draft_prepared`, `published_as_knowledge`, `resolved_without_knowledge`, `rejected`. Dipilih berbanding definekan 4-5 status Phase-5-only sebab enum ni dah rasmi di-spec penuh dalam PRD (bukan spekulasi hipothetikal) — elak `ALTER TYPE`/ubah check-constraint bila Phase 8 sampai.

2. **Titik cipta record: panggilan berasingan dari Next.js (`completion.ts`) ke `POST /api/unanswered-questions` (Laravel) selepas `/api/retrieve` pulangkan `sufficient=false`** — BUKAN dalam `RetrievalController` sendiri. Ini sepadan dengan dua nota yang dah sedia ada dalam kod sebelum ADR ni ditulis: `RetrievalController`'s docblock ("this endpoint does not create an unanswered_questions record itself... today, sufficient=false is simply returned for the caller to handle") dan TODO comment dalam `completion.ts` pada titik `!retrieval.sufficient`. Kos: query di-*embed* dua kali (sekali untuk carian chunk, sekali lagi untuk grouping di #3) — kos OpenAI embedding call kecil, dipilih atas kesederhanaan (kekalkan `/api/retrieve` stateless/read-only) berbanding micro-optimize satu embedding call.

3. **Grouping (UQ-3, Important) — cipta row baharu setiap kali, similarity jadi *suggestion* untuk leader manual merge, bukan auto-merge senyap.** `unanswered_questions.embedding vector(1536)` (pattern sama `knowledge_chunks`, fallback text+JSON-cast di sqlite). Threshold baharu `system_settings.unanswered_similarity_threshold` (nullable, default **0.85** — lebih ketat dari retrieval's 0.75 sebab ni perbandingan soalan-ke-soalan/paraphrase, bukan soalan-ke-jawapan). Bila soalan baharu Q dicipta: cari best match di kalangan row `pending_review`/`in_review` sedia ada (skop sama organization) yang similarity >= threshold; kalau jumpa — row **sedia ada** punya `similar_question_count` di-increment +1, dan Q sendiri simpan `best_match_id`/`best_match_similarity` supaya leader nampak "soalan ni serupa dengan #X" dari kedua-dua arah. Setiap soalan tetap dapat row sendiri (full audit trail — "berapa kali soalan ni betul-betul ditanya" kekal boleh dikira), leader yang buat keputusan explicit untuk Merge (aksi #4).

4. **Merge tak tambah status ke-7.** `merged_into_id` (self-referencing FK, nullable) jadi penanda — row yang di-merge hilang dari senarai aktif via query filter (`whereNull('merged_into_id')`), elak langgar enum tertutup #1. Merge cuma dibenarkan untuk row berstatus `pending_review`/`in_review` (belum resolved), pattern sama macam Phase 3's knowledge-item merge (`docs/adr.md` ADR-022 #4) — sekali resolved/rejected, dah final.

5. **Resolution disampaikan ke agent via notification + skrin agent-facing berasingan — BUKAN inject mesej baharu terus dalam thread chat.** `resolution_answer_text` (ADR-014) atau link ke `knowledge_item_id` (kalau publish-path) dipaparkan pada satu page ringkas read-only (contoh `/chat/questions/{id}`), bukan sebagai row `messages` baharu — elak sentuh/reka semula semantik `messages` table Phase 4 (yang designed penuh untuk turn LLM, ADR-023 #6/#7) untuk kes yang bukan LLM turn. UQ-12 ("accessible from the agent's original conversation") dipenuhi dengan meletakkan link/badge ke page resolution yang sama pada row conversation berkaitan dalam `/chat/history` (`ConversationHistoryManager` sedia ada, sambungan pattern `review_state` badge Phase 4 slice 5/6) — bukan dengan grafting ke dalam `messages`.

6. **Assign (UQ-5) — `assigned_to` nullable FK `users`, sesiapa `role=leader` dalam org boleh claim; set `assigned_to` auto-flip status `pending_review` → `in_review`.** Tiada assignment wajib/automatik semasa cipta (kes biasa: satu org satu leader, extra klik tak berbaloi). Auto-transition bila di-assign (bukan aksi status berasingan) ikut pattern ticketing biasa — assign = "saya sedang uruskan ni".

7. **Notification infra minimum (ADR-016) — satu `notifications` table + `NotificationService` (`notify()`), channel-agnostic dari awal ikut NOTI-6.** `type` column kekal **plain string** (bukan DB enum/check-constraint tertutup) — beza sengaja dari #1's status enum, sebab `type` dijangka bertambah di Phase 8 (`incorrect_answer_report`, announcement events, dll — NOTI-2/NOTI-4) manakala #1's 6 status dah closed-set rasmi. Dua titik trigger sahaja untuk Phase 5: (a) soalan baharu dicipta → notify **semua** user `role=leader` dalam org (belum ada assignee untuk target lebih spesifik); (b) soalan resolved (publish-as-knowledge ATAU resolve-without-knowledge) → notify **agent asal sahaja**. Reject **tidak** trigger notification — bukan "resolved" ikut definisi UQ-4/NOTI-3.
   - **Multi-leader race handled tanpa lock/invalidation logic**: notification cuma "something happened", bukan snapshot/lock — leader yang klik through notification lepas soalan tu dah di-resolve oleh leader lain akan nampak status **live** terus dari DB (`/leader/unanswered-questions/{id}` baca semasa, bukan cache notification), sama pattern Jira/Zendesk. List + detail page sentiasa papar `assigned_to` dengan jelas ("Unassigned" kalau tiada) untuk minimize kerja berganda tanpa perlu mekanisme lock formal.

8. **Redirect target notification:** leader's notification (soalan baharu) → `/leader/unanswered-questions/{id}` (dedicated page, bukan modal — UQ-6 perlukan ruang papar transkrip conversation penuh, sepadan pattern `/leader/knowledge-items/{id}/edit`). Agent's notification (resolved) → `/chat/questions/{id}` (page baharu dari #5).

9. **UI notification reuse TailAdmin's `NotificationDropdown.tsx` yang sedia ada** (wired ke `AppHeader.tsx` tapi 100% dummy data buat masa ni — nama palsu, teks "requests permission to change") — replace terus dengan data real (`GET /api/notifications`, `PUT /api/notifications/{id}/read`) dari awal (ADR-018), bukan reka komponen baharu. Sama dropdown untuk leader dan agent (kandungan berbeza ikut recipient, shell UI sama).

10. **AUDIT-2 (assignment + resolution events) reuse `AuditLogService` sedia ada** (dibina Phase 2, dipakai Phase 2/3) — tiada mekanisme audit baharu untuk Phase 5.

11. **Susunan build-slice (vertical-slice style, ADR-018):** 0. Schema+model+org-isolation tests (`unanswered_questions`, `notifications`, `NotificationService` skeleton, `unanswered_similarity_threshold` column) → 1. `POST /api/unanswered-questions` (embed+grouping #3, notify leaders) diwire dari `completion.ts`'s `!retrieval.sufficient` branch → 2. Leader review UI (`/leader/unanswered-questions` list+detail, UQ-5/6/13 — search/filter/sort/assign/merge/reject) → 3. Resolve action (publish-as-knowledge reuse Phase 2, resolve-without-knowledge, UQ-9 checkbox gate, notify agent, audit log) → 4. Notification UI real (`NotificationDropdown` diwire, mark-read individu) → 5. Agent-facing resolution view (`/chat/questions/{id}`) + badge pada `/chat/history` row (UQ-12).

**Rationale:** #2 timbul dari cross-check dua komen kod Phase 4 yang dah sedia menunjuk arah yang sama sebelum satu baris kod Phase 5 ditulis — bukan keputusan sebarangan, sekadar mengesahkan niat yang dah tersirat. #5 (notification+page berasingan, bukan inject message) dipilih berbanding graft terus dalam `messages` table sebab elak overload semantik `response_status`/reliability-retry infra (ADR-023 #7) yang designed khusus untuk LLM streaming turn, untuk kes yang secara asasnya bukan turn LLM. #7's pemisahan `type` (string longgar) vs #1's status (enum tertutup) timbul dari cross-check NOTI-2/NOTI-4 yang eksplisit sebut event Phase 8 tambahan bakal guna sistem notification yang sama.

**Consequence:** `unanswered_questions` table baharu (`organization_id`, `conversation_id` nullOnDelete, `message_id` nullOnDelete, `agent_id`, `question_text` [snapshot, bukan rujuk `messages.content` terus], `scope`/`product_id`/`category_id` [snapshot skop soalan ditanya], `status`, `assigned_to` nullOnDelete, `embedding vector(1536)`, `similar_question_count`, `best_match_id`/`best_match_similarity` self-FK nullOnDelete, `merged_into_id` self-FK nullOnDelete, `knowledge_item_id` nullOnDelete, `resolution_answer_text` [ADR-014], `resolved_by`/`resolved_at`). `notifications` table baharu (`organization_id`, `user_id` cascadeOnDelete, `type` string, `title`, `body` nullable, `link` nullable, `unanswered_question_id` nullable nullOnDelete, `read_at` nullable). `system_settings` dapat column baharu `unanswered_similarity_threshold` (Phase 8 akan `ALTER TABLE` tambah column lain macam ADR-023 #11, bukan redesign). Route baharu: `POST /api/unanswered-questions`, `GET/PUT /api/leader/unanswered-questions[/{id}]`, `POST /api/leader/unanswered-questions/{id}/{assign,merge-into/{target},reject,resolve}`, `GET /api/unanswered-questions/{id}` (agent-facing, ownership-checked), `GET /api/notifications`, `PUT /api/notifications/{id}/read`.

---

## ADR-025: `lucide-react` ditambah sebagai icon library kedua (bukan penggantian); audit UX pra-Phase 6 kekal dalam skop ADR-019

**Status:** Accepted — hasil audit UX yang founder minta sebelum Phase 6 bermula, 2026-08-06. Butiran penuh setiap fix ada di `docs/progress.md`'s "Frontend UX cleanup" — ADR ni cuma rekod dua keputusan yang perlu jelas untuk sesi akan datang, bukan ulang senarai fix.

**Decision:**
1. **`lucide-react` ditambah sebagai dependency npm baharu** — digunakan buat masa ni cuma untuk 2 icon (`ThumbsUp`/`ThumbsDown` dalam chat feedback controls). `frontend/src/icons/` (set SVG hand-rolled dari TailAdmin asal, BUKAN npm package) tiada padanan thumbs, jadi `CheckLineIcon`/`CloseLineIcon` (✓/✕) dipakai sebagai ganti sebelum ni — secara semantik salah, ditemui semasa audit. Icon sedia ada yang dah betul (`AlertIcon`, `CopyIcon`, dll) **tidak** digantikan — ini penambahan bertujuan untuk satu jurang konkrit, bukan migrasi menyeluruh ke Lucide.
2. **Audit + cleanup hari ni kekal dalam skop ADR-019, bukan "rebuild UI/UX yang lebih menyeluruh"** yang ADR-019 sengaja tangguh sampai lepas pilot sebenar. Tiada design system kedua ditambah, tiada NeedMCP/template lain digunakan — TailAdmin free tier kekal SATU-SATUNYA asas. Kerja hari ni: buang demo TailAdmin pages/nav yang tak dipakai, fix bug konkrit (logo 404, RBAC nav leakage ke agent, missing aria-label, table column wrap, badge contrast gagal WCAG), dan padankan chat feedback controls dengan pattern biasa (always-visible, bukan hover-only) — semua boleh disahkan objektif (broken/tidak, contrast lulus/gagal WCAG), bukan keputusan citarasa/redesign estetik.

**Rationale:** Founder secara eksplisit minta review sebelum Phase 6, dan isu yang ditemui adalah bug/gap konkrit (setanding dengan pattern "found via testing, fixed before it bites next phase" yang dah berulang sejak ADR-020), bukan aktiviti redesign spekulatif yang ADR-019 elak sebelum ada pilot sebenar. Membezakan dua jenis kerja ni penting supaya sesi akan datang tak salah anggap ADR-019 telah dilanggar, atau sebaliknya salah anggap audit UX menyeluruh dah selesai (ia tak — banyak item Tier 2 di `progress.md` masih belum dilaksana, cuma dikenal pasti).

**Consequence:** `package.json` kini ada satu dependency icon npm (`lucide-react`) di samping set SVG hand-rolled asal. Sesi akan datang yang perlukan icon baharu yang tiada dalam `frontend/src/icons/` boleh guna Lucide terus (elak tambah SVG manual satu-satu), tapi jangan migrate icon sedia ada yang dah betul tanpa sebab — dua sistem icon kekal bersama, bukan satu digantikan sepenuhnya. Keputusan "bila nak buat rebuild UI/UX sepenuhnya" (ADR-019) masih tertangguh sampai lepas pilot sebenar — tidak diubah oleh ADR ni.

---

## ADR-026: Sales Role-play — schema berasingan, state machine ringkas (tanpa "paused"), scenario ownership hybrid (leader-shared + agent-private), grounding tanpa gatekeeper Phase 4, skop Phase 6 dikunci

**Status:** Accepted — dikunci semasa sesi "grilling" plan Phase 6, sebelum skema/kod ditulis

**Decision:**

1. **4 table baharu berasingan sepenuhnya dari `conversations`/`messages` (Phase 4)** — bukan reuse dengan discriminator column. Sebab: `conversations`/`messages` designed khusus untuk turn shape Knowledge Assistant (`response_status` enum penuh konsep gatekeeper/sufficiency-gate yang tak relevan untuk roleplay); paksa reuse akan overload semantik sama macam ADR-024 sengaja elak untuk `notifications`.

2. **State machine sengaja ringkas — `roleplay_sessions.status` cuma 3 nilai: `active`, `ended`, `abandoned`. Tiada `paused`.** ROLE-7's "pause" dipenuhi secara *implicit* oleh sifat row `active` yang tak ada auto-timeout (sama pattern `conversations` Phase 4 — "stays open indefinitely otherwise") — agent tinggalkan session (= pause), balik semula terus sambung (= resume), tiada aksi/status eksplisit diperlukan. **Restart** (ROLE-7) ≠ reset in-place — row lama ditanda `abandoned` (tiada coaching report dijana, sebab tak settle), row baharu `active` dicipta dengan config sama (snapshot fields di-copy terus). **Repeat scenario yang sama / mula versi difficulty lebih tinggi** (ROLE-11, dari history page selepas `ended`) guna mekanik cipta-session-baharu yang **sama** — bukan flow kod berasingan, cuma entry point UI lain (history page vs active session) yang boleh override `difficulty` semasa create.

3. **Grounding (ROLE-6) reuse core pgvector search `/api/retrieve` punya, TAPI Phase 4's 3-layer gatekeeper (`gatekeeper.ts` layer 1/2 + `/api/retrieve`'s exact-match layer 3) TIDAK dipakai untuk turn roleplay.** Layer 1/2 (off-topic block, greeting canned) designed untuk protect kos bila **agent** tanya AI assistant terus — dalam roleplay, mesej agent ialah dialog jualan sah (contoh "Hi, macam mana saya boleh bantu?" ialah greeting yang *disengajakan*, bukan filler nak diblok), reuse terus akan salah-block dialog sah. Layer 3 (exact-match `question_variations` → `customer_response_example`) reka untuk short-circuit jawapan **kepada agent**, tak masuk akal untuk AI-sebagai-customer bercakap. Setiap giliran balas AI, core chunk-search `/api/retrieve` (scoped `product_id` dari session snapshot) dipanggil terus untuk grounding context dalam system prompt — tiada sufficiency-gate refusal (`insufficient` tak masuk akal untuk customer, dia improvise dalam personaliti kalau fakta tak cukup, bukan refuse). **ROLE-5** (anti break-character) dikuatkuasa via **system prompt hardening** eksplisit (bukan regex gatekeeper) — bila mesej agent cuba jailbreak, AI kekal balas *dalam watak* (contoh customer keliru/menolak), bukan refusal keluar watak.

4. **Coaching report (ROLE-8/9) simpan sebagai column terus pada `roleplay_sessions`** (`coaching_strengths`/`coaching_improvement_areas`/`coaching_missed_concerns` json, `coaching_better_response_example`/`coaching_recommended_next_step` text, `coaching_score` int — semua nullable, diisi lepas `ended`) — **bukan** table `roleplay_coaching_reports` berasingan. Sebab: hubungan 1:1 ketat (satu session `ended` = paling banyak satu report, tiada versioning/history macam `knowledge_versions`), join tambahan tak berbaloi tanpa use-case cari report independent dari session.

5. **Flow "End" session — sync, satu round-trip, bukan async job+polling** (beza dengan Phase 3's document-parsing yang perlukan job sebab langkah extract PDF/queue worker lambat — tiada langkah setanding di sini): (a) Laravel `POST /api/roleplay-sessions/{id}/end` set `status=ended`, pulangkan transkrip; (b) Next.js route baharu (contoh `POST /llm/roleplay-coaching`) fetch transkrip + fakta approved relevan (`/api/retrieve` scoped product, untuk fact-check apa agent cakap dalam sesi) → `generateObject` fixed shape → `PUT` hasil balik ke Laravel isi kolum #4. UI papar spinner ringkas ("Generating coaching report…"), tiada status enum/polling infra tambahan diperlukan.

6. **"Training type" (ROLE-2) jadi table config org-scoped `roleplay_training_types`** (`organization_id`, `name`, `status` (active/inactive)), bukan field/enum bebas pada scenario — konsisten dengan pattern `products`/`knowledge_categories` sedia ada (table org-scoped, bukan string bebas rawan typo/drift), dan sepadan Section 4 PRD yang letak "role-play training-type labels" sebagai config org-level. Seed 6 default (Objection Handling, Product Explanation, Cold Approach, Follow-up, Closing, Difficult Customer) bila organisasi dicipta.

7. **Scenario ownership hybrid — `roleplay_scenarios.created_by` (nullable FK `users`).** `null` = shared/org-wide, leader-authored (ADR-017's CRUD asal kekal fungsi sama, tambah field ni je). Ada value = **private** punya agent tu sahaja — tak muncul dalam senarai pilih agent lain, leader boleh nampak untuk audit/QA je (read-only, bukan senarai pilih utama). Keputusan ni timbul dari trade-off eksplisit: leader-only CRUD (ADR-017 asal) buat agent kena minta leader setiap kali nak scenario baharu (hassle operasi); agent-free-form pula risiko clutter bila berpuluh/beratus agent masing-masing cipta scenario sendiri dalam satu senarai kongsi. Hybrid ni selesai kedua-dua — agent self-serve cipta scenario sendiri (form CRUD sama, scoped diri sendiri, **tiada** approval/draft-publish gate — beza dengan Knowledge Library, sebab scenario roleplay situasi latihan, bukan fakta yang perlu governance), tanpa mencemar senarai shared leader punya. Skala: table ni ringan (label/text fields je, tiada `embedding vector`), index `(organization_id, created_by)` cukup untuk sokong beratus agent tanpa isu prestasi.

8. **`roleplay_scenarios` perlukan field `situation_brief` (text)** — backstory konkrit (contoh: "Customer dah ada policy competitor, nak bandingkan harga, skeptical dengan agen insurans") supaya AI ada bahan berlakon bermakna. Label sahaja (`customer_personality`+`difficulty`) tanpa brief teks tak cukup konkrit untuk system prompt.

9. **`roleplay_sessions` snapshot semua field scenario yang relevan masa dicipta** (`scenario_title`, `training_type_name`, `product_id`, `customer_personality`, `difficulty`, `language`, `situation_brief`) — bukan baca live via `roleplay_scenario_id` FK. Sebab: kalau scenario diedit/deactivate lepas session bermula/`ended`, report/history lama kena tetap reflect apa yang **betul-betul digunakan** masa tu — prinsip sama `unanswered_questions.question_text` snapshot (ADR-024 #2). `roleplay_scenario_id` sendiri kekal nullOnDelete (rujukan longgar, bukan sumber-of-truth untuk paparan historical).

**Rationale:** #2's penyingkiran status `paused` timbul terus dari cadangan founder semasa sesi grilling ni — dinilai sebagai simplification sah (bukan pengurangan skop), sebab `ROLE-7` sendiri Important bukan Mandatory, dan sifat "session kekal aktif tanpa timeout" dah cukup penuhi keperluan praktikal pause/resume tanpa mesin status tambahan. #7's hybrid ownership timbul dari concern founder yang eksplisit dua hala (hassle single-leader-CRUD vs clutter free-for-all) — diselesaikan dengan scoping visibility (`created_by`), bukan dengan pilih salah satu ekstrem. #3's keputusan untuk TIDAK reuse gatekeeper Phase 4 penting direkod jelas — sesi akan datang mungkin secara refleks nak "reuse gatekeeper sedia ada" tanpa sedar semantik dia (block soalan agent kepada AI) terbalik sepenuhnya untuk kes roleplay (agent BERCAKAP sebagai jurujual, bukan bertanya).

**Consequence:** 4 table baharu — `roleplay_training_types` (`organization_id`, `name`, `status` (active/inactive)); `roleplay_scenarios` (`organization_id`, `created_by` nullable FK `users` cascadeOnDelete, `training_type_id` FK, `product_id` nullable FK `products`, `title`, `customer_personality`, `difficulty` enum easy/medium/hard, `language`, `situation_brief` text, `status` (active/inactive — matches products/knowledge_categories' convention, not a boolean), index `(organization_id, created_by)`); `roleplay_sessions` (`organization_id`, `agent_id` FK `users`, `roleplay_scenario_id` nullOnDelete, snapshot fields dari #9, `status` enum active/ended/abandoned, coaching columns dari #4, `ended_at` nullable, index `(organization_id, agent_id)` + `(organization_id, status)`); `roleplay_messages` (`organization_id` denormalized, `roleplay_session_id` cascadeOnDelete, `role` enum agent/simulated_customer, `content` longText, index `roleplay_session_id`). Tiada `embedding vector` column pada mana-mana table baharu ni — tiada sqlite-guard migration pattern (ADR-023 #0) diperlukan untuk Phase 6. Route baharu dijangka: `GET/POST/PUT/DELETE /api/roleplay-scenarios` (ADR-017, extend dengan ownership scoping), `GET/POST/PUT/DELETE /api/roleplay-training-types` (leader-only), `POST /api/roleplay-sessions`, `POST /api/roleplay-sessions/{id}/messages`, `POST /api/roleplay-sessions/{id}/end`, `POST /api/roleplay-sessions/{id}/restart`, `GET /api/roleplay-sessions[/{id}]` (history), dan Next.js `POST /llm/roleplay-turn` (grounding+completion tiap giliran) + `POST /llm/roleplay-coaching` (#5). Susunan build-slice (vertical-slice style, ADR-018): 0. Schema+model+org-isolation tests (semua 4 table) → 1. Training-types seed + scenario CRUD leader-shared+agent-private (backend+frontend) → 2. Session start + turn-by-turn chat grounding (backend+frontend) → 3. End action + coaching report generation (`generateObject`) + display UI → 4. History list (past sessions/reports) + Restart/Repeat wiring.

---

## ADR-027: Roleplay-turn completion — GPT-4o untuk beta testing (bukan DeepSeek), coaching report kekal DeepSeek, key OpenAI berasingan

**Status:** Accepted — keputusan founder selepas sesi Phase 6 ditutup, 2026-08-06

**Decision:** Panggilan LLM untuk **giliran roleplay** (`/llm/roleplay-turn`, AI-sebagai-customer bercakap) tukar dari `completionModel()` (DeepSeek, platform-default ADR-006) kepada **GPT-4o**, khas untuk fasa beta testing. **Coaching report** (`/llm/roleplay-coaching`) dan **Knowledge Assistant chat** kekal DeepSeek — tiada perubahan. Key OpenAI untuk roleplay ni (`OPENAI_ROLEPLAY_API_KEY`, `frontend/.env.local`) sengaja **berasingan** dari key OpenAI embedding sedia ada (`OPENAI_API_KEY` — backend untuk `text-embedding-3-small`, dan satu salinan tak dipakai dalam `frontend/.env.local`) — bukan sebab akaun lain, tapi untuk cost-tracking berasingan antara embedding dan feature roleplay beta ni.

**Rationale:** Founder mulanya condong GPT-5.5 (research sendiri sebut GPT/Claude bagus untuk roleplay), tapi selepas dibentangkan (a) perbandingan harga (GPT-5.5 $5/$30 per 1M — **paling mahal** berbanding Sonnet 5 $2-3/$10-15 dan GPT-4o $2.50/$10) dan (b) research khusus roleplay (Claude disyorkan sebagai default untuk konsistensi watak + instruction-following; GPT-5.5 "loses steam past 50 messages", filter unpredictable) — founder pilih **GPT-4o untuk beta testing** sebagai kompromi: bukan model paling optimal (Sonnet 5 lebih baik dari segi kualiti+harga ikut research), tapi keputusan explicit founder untuk **kurangkan bilangan provider/key** semasa fasa beta (satu provider tambahan — OpenAI, yang dah pun dipakai untuk embedding — berbanding tambah provider ketiga, Anthropic, untuk satu use-case je). Grounding (ROLE-6, `/api/retrieve` core search disuntik dalam system prompt) **tidak berubah** — mekanik tu model-agnostic, sudah dibina dalam ADR-026 #3 sebelum keputusan model ni dibuat, terpakai sama ada DeepSeek/GPT-4o/Sonnet.

**Consequence:** `frontend/package.json` dapat dependency baharu `@ai-sdk/openai`. `src/lib/ai/provider.ts` dapat swap-point kedua, `roleplayCompletionModel()` (guna `createOpenAI({apiKey: OPENAI_ROLEPLAY_API_KEY})` + model id `"gpt-4o"`), **berasingan** dari `completionModel()` (DeepSeek) — bukan parameter tambahan pada function sama, sebab ni pengecualian beta-test untuk satu call site je (`src/lib/roleplay/completion.ts`), bukan perubahan platform-default. `OPENAI_ROLEPLAY_API_KEY` baharu dalam `frontend/.env.local`/`.env.local.example`. Kalau beta testing selesai dan keputusan muktamad nak tukar balik ke DeepSeek atau ke Sonnet 5, itu ADR baharu yang supersede ni, bukan edit terus.

---

## ADR-028: Feedback & Dashboard — dashboard satu route branch-by-role, Answer Feedback review dedicated dengan thread penuh, Agent Management UI (gap Phase 1) dipull-forward, skop Phase 7 dikunci

**Status:** Accepted — **dibina + verified (2026-08-06/07, Phase 7 semua 5 slice done, live browser QA, 250/250 test)**. Status line dikemaskini 2026-08-16 (konvensyen status-line back-fill baharu, lihat `docs/progress.md`; keputusan dalam ADR ni tak berubah). Dikunci semasa sesi "grilling" plan Phase 7, sebelum skema/kod ditulis. Nota asal masa design-lock: kod belum ditulis, sambung ikut susunan slice #22.

**Decision:**

1. **Dashboard route: satu route `/`, component branch ikut role** (`AgentHomeDashboard` vs `LeaderDashboard`) — bukan dua route berasingan (`/dashboard/agent` vs `/dashboard/leader`). Konsisten ADR-002 (satu app untuk dua portal).

2. **Sidebar "Dashboard" kekal group dropdown** (bukan flatten ke single link) — forward-compatible untuk sub-page dashboard masa depan (keputusan founder eksplisit semasa grilling). subItem "Ecommerce" (nama demo TailAdmin, tak masuk akal untuk real page) ditukar nama (contoh "Overview"), kekal tuju `/`.

3. **Backend endpoint: `GET /api/dashboard` (agent-facing, bare path) + `GET /api/leader/dashboard`** (leader middleware+prefix) — ikut convention sedia ada. Dicek eksplisit: tiada prefix `/agent/*` wujud dalam `routes/api.php` sepanjang 6 phase lepas (semua route agent-facing/shared letak bare path, hanya leader-exclusive dapat `prefix('leader')`) — pilih kekalkan symmetry berbanding perkenal prefix baharu untuk satu endpoint je.

4. **DASH-5/CONV-6 (`answer_feedback` type=incorrect) dapat skrin review dedicated**, bukan widget dashboard je — nav **"Reported Answers"** (route `/leader/answer-feedback`), **fold dalam group sidebar "Knowledge Management"** sedia ada (dibina sesi sebelum grilling ni — bukan entry top-level baharu, domain sama: leader review content-quality issue).

5. **Skrin review papar thread conversation PENUH** (bukan exchange tunggal message+jawapan je) — leader perlu nampak flow perbualan sebelum jawapan diflag (keputusan founder eksplisit: "boleh nampak macam mana agent tengah sembang dgn AI untuk dapat soalan tu"). Ini perlukan capability leader **baharu**: baca conversation agent lain (tiada wujud sebelum ni — `ConversationController` selama ni ketat kepada agent pemilik sahaja). **Skop sengaja dibataskan sempit**: leader boleh baca conversation **hanya** melalui `answer_feedback` row yang wujud dan valid terhadapnya — BUKAN general "leader boleh baca mana-mana conversation dalam org" punya tool. Endpoint: `GET /api/leader/answer-feedback/{answerFeedback}` pulangkan report tu + `message.conversation.messages` (thread) sekali dalam satu response — authorization check terikat kepada laporan yang wujud, bukan blanket read-access.

6. **Skrin review turut papar knowledge item/version yang dipetik** untuk jawapan diflag — join sedia ada `message.sources` (`MessageSource` → `knowledge_version_id`) → `KnowledgeVersion::knowledgeItem()`, setiap satu link terus ke `/leader/knowledge-items/{id}/edit` supaya leader boleh terus lompat fix kalau tu punca. **Graceful empty-state** bila `message_sources` kosong — sebab `MessageFeedbackControls` (Phase 4) muncul pada **semua** mesej assistant yang ada `dbId`, termasuk outcome blocked/canned/insufficient yang memang tiada sumber untuk dipetik (bukan hanya real LLM-answer). Papar notis jelas "bukan real AI-generated answer" bila kosong, bukan biar kelihatan macam data hilang.

7. **Skop "review" ringan — acknowledgment sahaja, bukan resolution workflow.** Leader baca thread+sources → optional internal note → "Mark Reviewed" (`review_status=reviewed`, stamp `reviewed_by`/`reviewed_at`). **Tiada** forced remediation action serentak (contoh wajib publish knowledge baharu). Kalau leader nampak knowledge perlu dibetulkan, dia pergi Knowledge Library edit secara berasingan — pattern review ni **sengaja tak** re-invent resolution mechanism macam Unanswered Questions punya publish/resolve-without-knowledge (ADR-024), sebab trigger dia lain (quality complaint pada jawapan yang **memang** diberi, bukan knowledge gap).

8. **Query list review filter `feedback_type='incorrect'` sahaja** — `helpful`/`not_helpful` bukan review item sebenar (rating je, agent tak lapor masalah), walaupun schema `answer_feedback.review_status` default `pending` untuk **semua** jenis feedback (dicek migration — tiada scoping di level DB, kena filter di query).

9. **List screen ikut pattern Unanswered Questions** (Phase 5) — stat cards (Total/Pending/Reviewed) + tabs (All/Pending/Reviewed) + table (agent, snippet soalan/jawapan, reason, status, tarikh) → klik row masuk detail. Konsisten UX leader dah biasa, tak reka pattern baharu.

10. **Gap ditemui semasa grilling: langsung tiada frontend Agent Management UI** (USER-1..5, PRD §8.12) walaupun backend `AgentController` (index/store/update/deactivate/reactivate) siap penuh sejak Phase 1 — tiada satu phase pun (dokumen implementation-plan §15, Phase 1-9) explicitly assign kerja frontend ni. **Pull forward bina minimal UI dalam Phase 7 ni** (list+modal create/edit/deactivate/reactivate, reuse pattern sama Products/Knowledge Categories Phase 2) — sebab USER-1/2/3/5 **Mandatory** (bukan "boleh inert sampai Phase 8" macam Teach the Assistant yang PRD sendiri bagi lesen eksplisit), dan DASH-4's "Add Agent" quick action perlukan destinasi real, bukan inert selama-lamanya. **Tiada backend baharu diperlukan** — route `/api/leader/agents[/{agent}]` + `.../deactivate`/`.../reactivate` dah wujud penuh sejak Phase 1, kerja Phase 7 di sini 100% frontend.

11. **Sidebar: "Team"** — standalone top-level link leaderOnly (bukan masuk group Knowledge Management — domain lain, pengurusan orang bukan knowledge content; bukan pula group dropdown baharu — cuma satu page, tiada sub-page dijangka), route `/leader/agents`.

12. **USER-4 (Important, "basic agent summary") skop minimal** — modal/expand row dalam Team list (bilangan conversations, roleplay sessions selesai+skor purata, unanswered questions dihantar — per-agent filter, reuse query style sama dengan dashboard punya counts logic), **bukan** page detail berasingan. Keputusan founder eksplisit: "buat dulu details simple, in the future bila dah cukup data kita akan kembangkan."

13. **DASH-4 Quick Actions** — 4 button navigasi **keluar** dari dashboard (bukan inline/modal dalam dashboard): Add Knowledge → `/leader/knowledge-items/new`; Teach the Assistant → inert/disabled (PRD kunci sampai Phase 8, AI Knowledge Builder); Review Questions → `/leader/unanswered-questions`; Add Agent → `/leader/agents` (real, sebab #10/#11 — bukan inert lagi).

14. **DASH-1 counts**: active agents, published knowledge, draft knowledge, pending unanswered questions, total conversations, completed roleplay sessions — semua `count()` org-scoped mudah.

15. **DASH-2 recent items**: 5 unanswered questions pending terkini + 5 knowledge item terkini di-update, setiap satu link terus ke item/page berkaitan.

16. **DASH-3 activity summary — reuse chart infra TailAdmin sedia ada** (`apexcharts`/`react-apexcharts` dah installed sejak demo dashboard, `BarChartOne.tsx`/`LineChartOne.tsx` component sedia wujud di `src/components/charts/` — dicek fakta semasa grilling, bukan tambah dependency baharu untuk keperluan Important je): bar chart conversations-per-hari (7-14 hari lepas), guna `BarChartOne` dengan data real gantikan data demo. Category breakdown (unanswered questions group by `category_id`) kekal **list/table ringkas** — data kategorikal bukan trend, tak natural jadi bar/line chart.

17. **HOME-3 quick-start prompts**: column baharu `system_settings.quick_start_prompts` (json, nullable) — ikut pattern `compliance_reminder_text` (Phase 4, ADR-023 #11's "minimal, deliberately incomplete" convention). Hardcode default array (3-4 prompt contoh) bila null. **Tiada** Settings UI untuk edit sekarang — tunggu Phase 8's Settings UI (sama status dengan compliance reminder & kedua-dua similarity threshold, semua masih `tinker`-only setakat ni).

18. **HOME-4**: 5 conversation terkini + 5 roleplay session terkini, **scoped `agent_id = auth()->id()` sahaja** (bukan org-wide) — reuse `ConversationController::index`/`RoleplaySessionController::index` sedia ada punya ownership-check pattern (Phase 4/6), bukan endpoint baharu.

19. **HOME-5**: unread notifications count widget + link ke `NotificationDropdown` sedia ada (Phase 5) — bahagian **announcements** deferred Phase 8, PRD sendiri dah sebut dependency ni (HOME-5's priority note).

20. **HOME-6**: pending questions status widget, reuse Phase 5's `UnansweredQuestion::showOwn`/`Conversation::resolved_question` data sedia ada, link ke `/chat/history`.

21. **Dashboard freshness — fetch-on-load sahaja + button refresh manual** (icon, re-fetch data tanpa reload page penuh), **tiada polling** (beza dengan `NotificationDropdown`'s 60s). Sebab: query aggregation dashboard jauh lebih berat dari notification-count tunggal (banyak table merentasi org), polling bermakna beban DB berterusan proportional kepada bilangan user online serentak, bukan usage sebenar — dan dashboard bukan real-time monitoring tool macam bell notification yang perlu rasa "hidup".

22. **Build-slice order (vertical-slice style, ADR-018):** 0. Schema (`system_settings.quick_start_prompts` column — satu-satunya migration baharu phase ni) → 1. Team/Agent Management (frontend sahaja, backend Phase 1 dah cukup) → 2. Leader Dashboard (`GET /api/leader/dashboard` + page: counts, recent items, quick actions, activity chart, category list) → 3. Agent Home Dashboard (`GET /api/dashboard` + page: greeting, start-chat CTA, quick-start prompts, recent conversations/roleplay, pending-questions widget, notification count) → 4. Answer Feedback review (backend `GET/PUT /api/leader/answer-feedback[/{id}]` + frontend list+detail dengan thread penuh+sources).

**Rationale:** #10 (Agent Management gap) timbul dari audit routing semasa sesi grilling ni — dicek `find src/app -iname "page.tsx"`, tiada file frontend untuk agent management langsung wujud, dan `docs/prd.md` §15's implementation-plan table tak sekali pun explicitly claim kerja frontend ni untuk mana-mana phase, walaupun backend siap sejak Phase 1. Diputuskan pull-forward sebab match pattern project yang dah established berulang kali (ADR-023 #9 pull `answer_feedback` capture masuk Phase 4 awal dari Phase 7 asal; bug `/api/products` 403-untuk-agent dibaiki serta-merta masa Phase 6, bukan dibiar) — tutup gap Mandatory bila jumpa semasa kerja berkaitan, bukan biar defer tanpa hujung yang jelas. #5's skop sempit (leader baca thread **hanya** melalui laporan wujud, bukan capability umum) sengaja dipilih untuk elak permukaan risiko privasi baharu (leader boleh baca semua conversation semua agent tanpa sebab konkrit) — sejajar semangat USER-5 (Mandatory: "one agent's private conversations never exposed to another agent"), prinsip proteksi yang sama patut terpakai kepada akses-baca leader, dibataskan kepada kes yang ada justifikasi eksplisit (laporan incorrect wujud) sahaja. #16's reuse chart infra sedia ada timbul dari semakan fakta terus (`grep` `package.json` + `find src/components -iname "*chart*"` semasa grilling, confirm `apexcharts` dah installed & `BarChartOne.tsx` dah wujud) — bukan andaian, keputusan asal (list-only, elak "kos tambahan") direvisi terus lepas fakta ni disahkan.

**Consequence:** Satu migration baharu (`system_settings.quick_start_prompts` json nullable). Route baharu: `GET /api/dashboard`, `GET /api/leader/dashboard`, `GET /api/leader/answer-feedback`, `GET /api/leader/answer-feedback/{answerFeedback}`, `PUT /api/leader/answer-feedback/{answerFeedback}` (mark reviewed). **Tiada** route baharu untuk Team — `POST/PUT /api/leader/agents[/{agent}]` + `.../deactivate`/`.../reactivate` (Phase 1) dipakai terus, kerja 100% frontend. `frontend/src/app/(admin)/page.tsx` (dashboard demo TailAdmin — `EcommerceMetrics`/`MonthlySalesChart`/`StatisticsChart`/`DemographicCard`/`RecentOrders`, 5 component 100% data palsu) direplace sepenuhnya dengan `AgentHomeDashboard`/`LeaderDashboard` — component demo tu boleh dibuang lepas replace siap (semak dulu tiada laluan lain guna sebelum padam, ikut disiplin "delete entirely kalau confirm tak dipakai" AGENTS.md). `AppSidebar.tsx` nav dikemas kini: "Dashboard" punya subItem dinamakan semula (bukan "Ecommerce"), **"Team"** (baharu, standalone leaderOnly, `/leader/agents`) ditambah selepas User Profile atau posisi sesuai, **"Reported Answers"** (baharu, `/leader/answer-feedback`) masuk sebagai subItem ke-6 dalam group "Knowledge Management" sedia ada. Tiada perubahan skema pada `answer_feedback`/`message_sources`/`conversations`/`messages` — semua relation sedia ada (Phase 4) cukup sepenuhnya untuk skrin review baharu, hanya query/endpoint baharu di controller.

---

## ADR-029: Deployment target (Vercel + DigitalOcean) dan Usage Metering/Tier Enforcement — dikunci sebelum onboard client komersial pertama

**Status:** Accepted — **dibina + verified (2026-08-07/10, deployment target dikekalkan, usage-metering + tier enforcement + leader Usage page dibina via ADR-032/044)**. Status line dikemaskini 2026-08-16 (konvensyen status-line back-fill baharu, lihat `docs/progress.md`; keputusan dalam ADR ni tak berubah). Dikunci semasa sesi "grilling" khas 2026-08-07 (bukan pre-Phase-8 seperti phase lain, tapi pre-*komersial-launch* — dipicu oleh founder sedang approach client agency sebenar, 10 leader, 5-20 agent seorang). PRD §16 ("Hosting — Deliberately deferred") dan §18 ("Pricing tiers/usage caps — needed before any real commercial launch") kedua-duanya di-resolve oleh ADR ni.

**Decision:**

1. **Deployment target dikunci**: Frontend (Next.js) di **Vercel** (Pro plan — pelan Hobby untuk personal/non-commercial sahaja ikut ToS Vercel, tak sah untuk client bayar). Backend (Laravel, termasuk `queue:work`+`schedule:work` yang WAJIB jalan berterusan) di **DigitalOcean Basic Droplet** (4GB RAM/2vCPU/80GB SSD, $24/bulan) + **Laravel Forge** (pelan Hobby, ~$12/bulan — automate deploy/queue-supervisor/scheduler/SSL). Database di **DO Managed PostgreSQL** (1GB tier, $15.15/bulan) — pgvector **disahkan disokong** (extension `vector`, PostgreSQL 14-18 Standard Edition, `CREATE EXTENSION vector` standard), jadi tiada keperluan fallback self-host Postgres atas droplet sama.
2. **Object storage untuk `source_documents`** (Phase 3, PRD §16 punya baris TBD) dipindah dari local Laravel disk ke **Cloudflare R2** (S3-compatible) — egress sentiasa percuma (beza besar dari S3/DO Spaces), free tier (10GB storan + 1 juta write-op + 10 juta read-op/bulan) realistik menutup kos sepenuhnya pada skala client sekarang (leader-driven manual upload, bukan traffic tinggi automated).
3. **Droplet TIDAK perlu backup berasingan** — app-server dianggap stateless by design (kod deploy dari git via Forge, `.env` secrets disimpan berasingan, fail dah pindah R2 #2) — recovery method = provision droplet baharu + redeploy, bukan restore-dari-snapshot. **Managed Postgres kekal default retention 7 hari** (automatic daily backup, dah termasuk harga #1) — boleh dinaikkan kemudian kalau keperluan compliance/audit client insurance timbul (belum confirm keperluan tu, PRD §18's baris "Backup frequency..." masih separuh terbuka untuk retention lagi panjang).
4. **Model tenancy dikunci PERMANENT (bukan khusus satu client)**: **1 leader = 1 `organization_id`**. Setiap leader dapat knowledge library/agent-pool/roleplay-scenario/billing terasing sepenuhnya dari leader lain — fit terus dengan `OrganizationScope` sedia ada (ADR-005) tanpa kod baharu. Kes client agency 10-leader yang **explicitly perlukan shared knowledge library merentasi 10 org tu** (blocking requirement untuk close deal) **sengaja TIDAK diselesaikan dalam ADR ni** — ia sentuh `OrganizationScope`, rule paling safety-critical dalam codebase (AGENTS.md), dan didokumenkan sebagai skop **ADR-030 berasingan** (design cadangan awal: lapisan "sharing group" opt-in yang share **hanya** `knowledge_items`/`knowledge_versions` published merentasi org ahli, `agents`/`conversations`/`roleplay_sessions`/billing/usage-metering kekal isolated 100% per-org).
5. **Kaedah kira usage — derived `COUNT()` query terus dari `messages`/`roleplay_sessions` sedia ada, BUKAN table counter berasingan yang di-increment manual.** Ikut prinsip yang codebase ni dah established (ADR-021's "derived state, elak dua sumber kebenaran yang boleh out-of-sync") — pada skala 10 org/~200 agent, `COUNT()` berindeks `(organization_id, created_at)` trivial dari segi prestasi, dan mustahil desync dari data sebenar sebab bukan state berasingan.
6. **Struktur quota — pool org-level, DUA pool berasingan (chat/roleplay), tiada borrow-antara.** Chat dan roleplay punya kos-per-unit jauh berbeza (DeepSeek chat ~$0.0007/turn vs GPT-4o roleplay ~$0.10/session, ~140× beza) — gabung jadi satu "unit" perlukan exchange-rate konsep tambahan tanpa keperluan jelas; berasingan lagi straightforward untuk enforce DAN untuk explain kat client.
7. **Unit metering**: chat quota dikira **per-turn** (satu `messages` row `role=assistant` yang genuinely kena real LLM cost — **bukan** row `canned`/`blocked`/`gatekeeper_match` yang zero-cost ikut ADR-012, dan **bukan** per-conversation/thread — satu thread panjang 50-turn kena 50× lebih dari thread 1-turn, kira per-thread akan langsung tak reflect cost sebenar). Roleplay quota dikira **per-session** (satu `roleplay_sessions` row dicipta — gate di **session-start**, bukan per-turn dalam session, sekali session dibenarkan mula semua turn dalamnya tak dikira berasingan).
8. **Fair-use per-agent (contoh 40% pool org) — ALERT-ONLY kat leader, BUKAN enforcement/block automatik kat agent tu.** Keputusan berubah dari draf awal sesi grilling (yang mulanya cadang block agent individu) — sebab block automatik berisiko punish agent yang genuinely produktif/aktif (bukan semestinya abuse), dan risiko dua lapisan enforcement (pool-level + per-agent-level) confuse punca bila agent tanya "kenapa saya kena block". Hard-enforcement kekal **satu titik sahaja**: pool-level (#9).
9. **Grace/degradation bila pool org quota dicapai**: notify **leader** (`NotificationService` sedia ada, `type=quota_warning` — string longgar ikut ADR-024 #7's pattern) bila **80%** pool bulanan dicapai; **hard block** (instant JSON, zero LLM cost, mesej "had penggunaan bulanan team anda dah dicapai" — tak reveal nombor exact kat agent, privacy info leader) bila **100%** dicapai. **Bukan** overage-billing (opsyen "allow lepas 100% tapi charge lebih") — tu perlukan infra metered-billing/invoicing yang belum wujud, lebih kompleks dari keperluan sekarang.
10. **Org `llm_mode=byok` (ADR-007) — usage-quota (chat/roleplay) di-BYPASS sepenuhnya; `agent_limit` TETAP applicable.** Rasional: bila org bayar API key sendiri, kos LLM dah bukan risiko platform lagi — enforce message-quota terhadap diorang cuma jadi friction tak berfungsi. Agent-count cap tetap applicable sebab tu soal seat/akaun sistem, bukan soal kos LLM.
11. **Agent-count cap (`agent_limit`) — HARD BLOCK (422)** bila leader cuba create agent lebih dari had tier dia, beza dengan usage-quota's soft-warn-dulu (#9) — sebab agent-count deterministic dan leader punya kawalan penuh (dia yang klik create), hard block elak "silent scope creep" (dapat lebih agent dari apa dibayar tanpa upgrade formal).
12. **Nombor quota — formula per-agent baseline × `agent_limit`, DENGAN multiplier per-tier (bukan flat baseline sama semua tier).** Divalidasikan terhadap cara ChatGPT (Plus rate-limited vs Business/Team "unlimited Instant + 3000 Thinking/minggu" vs Enterprise virtually unlimited) dan Claude (Team Standard seat 1.25× usage Pro, Team Premium seat 6.25× usage Pro) — dua-dua confirm tier lagi tinggi bagi per-seat allowance lagi tinggi, bukan sekadar lagi ramai seat. Starting values (**belum divalidate data pilot sebenar** — sama class risiko dengan retrieval threshold 0.75 yang `progress.md` dah rekod, WAJIB adjust lepas data client sebenar masuk):

    | Tier | `agent_limit` | Chat/agent/bulan | Roleplay/agent/bulan | Pool chat | Pool roleplay |
    |---|---|---|---|---|---|
    | 1 | 5 | 300 | 10 | 1,500 | 50 |
    | 2 | 10 | 400 | 13 | 4,000 | 130 |
    | 3 | 20 | 500 | 15 | 10,000 | 300 |
    | custom | PM-adjust | PM-adjust | PM-adjust | PM-adjust | PM-adjust |

13. **`tier` (enum `1`/`2`/`3`/`custom`) cuma label/UI** — nombor enforcement (`agent_limit`, `monthly_message_quota`, `monthly_roleplay_quota`) **sentiasa dibaca terus dari column atas row `organizations`**, tak pernah derived dari enum dalam kod. Custom deal (>20 agent, PM adjust harga khas) cuma PM edit terus nombor row org tu — **tiada logic "custom-mode" berasingan**, satu jalan enforcement untuk semua org tanpa kira tier.
14. **Reset period — calendar month (1hb setiap bulan), TIADA pro-rating** untuk org baharu dicipta tengah bulan (dapat quota penuh terus dari hari cipta, reset macam biasa 1hb bulan depan) — kos marginal jimat dari pro-rate tak berbaloi dengan kerumitan kod tambahan.

**Rationale:** #1-3 (deployment) dipilih atas pertimbangan skala sebenar (10 org, ~200 agent — moderate, bukan heavy load) dan keperluan operasi Laravel yang spesifik (`queue:work`/`schedule:work` persistent process, tak sesuai serverless) — Forge dipilih atas DO droplet sebab ia purpose-built untuk exactly masalah ni (dibina Laravel creator sendiri). #4 timbul dari keperluan client sebenar yang ditemui semasa sesi grilling ni (shared-knowledge across 10 leader) — dipisah ke ADR-030 sebab risiko permukaan (leader boleh baca knowledge org lain tanpa isolation) memerlukan reka bentuk teliti berasingan, tak patut digrill sekali dengan usage-metering yang scope-nya berbeza. #5 ikut terus prinsip ADR-021 yang codebase ni dah established. #8's perubahan dari "block agent" ke "alert-only" adalah revision eksplisit semasa sesi grilling selepas trade-off risiko dipertimbangkan — direkod sebab keputusan awal (draf pertama) berbeza dari keputusan akhir, penting untuk sesi akan datang tak assume "fair-use = block" tanpa baca ni. #12's multiplier-per-tier (bukan flat) adalah revision dari struktur awal sesi grilling (flat baseline semua tier) selepas founder tanya perbandingan ChatGPT/Claude — external validation confirm assumption founder betul, keputusan diubah berdasarkan fakta tu, bukan spekulasi.

**Consequence:** `organizations` table dapat column baharu: `tier` (enum, label sahaja), `agent_limit` (int), `monthly_message_quota` (int), `monthly_roleplay_quota` (int), `per_agent_fair_use_pct` (int, default 40). Endpoint baharu: `GET /api/usage/check` (dipanggil dari `completion.ts` sebelum gatekeeper untuk chat-quota check, dan dari `POST /api/roleplay-sessions` untuk roleplay-quota check di session-start). `AgentController::store()` (Phase 1, sedia ada) dapat check tambahan terhadap `agent_limit` sebelum create (422 kalau exceed). `NotificationService` (ADR-016/024, sedia ada) dapat `type` baharu `quota_warning`, trigger di 80% pool. `frontend/.env`/deployment config dapat `BACKEND_URL` point ke domain droplet (bukan Vercel/Railway preview URL default ADR-003 asalnya anggap). Kerja ni **belum ada slot dalam Phase 1-9** sedia ada — dicadangkan jadi slice baharu **sejajar/sebelum Phase 8** (bukan tunggu Phase 8 penuh siap), sebab commercially blocking untuk onboard client bayar sebenar. Harga RM sebenar (contoh RM199/349/699 cadangan) **sengaja TAK direkod dalam ADR ni** — itu keputusan business/commercial, bukan architecture, direkod dalam `docs/progress.md` sebaliknya (ikut AGENTS.md's skop `adr.md` — architecture decision sahaja). **ADR-030** (Cross-Org Knowledge Sharing Groups) kekal terbuka, belum digrill — jangan anggap keperluan shared-knowledge client 10-leader ni dah selesai hanya sebab ADR-029 dah locked.

---

## ADR-030: Cross-Org Knowledge Sharing Groups — content dikongsi merentasi organisasi, `OrganizationScope` global TIDAK disentuh

**Status:** Accepted — **dibina + verified (2026-08-07, implementation complete, live QA + 3-org demo seed)**. Status line dikemaskini 2026-08-16 (konvensyen status-line back-fill baharu, lihat `docs/progress.md`; keputusan dalam ADR ni tak berubah). Dikunci semasa sesi "grilling" sambungan terus dari ADR-029, 2026-08-07. Dipicu oleh keperluan **blocking** untuk close deal client agency sebenar (10 leader dalam satu group besar, nak knowledge library sama tapi bayar berasingan) — bukan speculative feature.

**Decision:**

1. **Skop dikongsi = SELURUH domain "content" Knowledge Management**: `knowledge_items`/`knowledge_versions` **DAN** `products`/`knowledge_categories` — bukan knowledge sahaja. Sebab client ni satu agency besar, produk/kategori mereka pun kemungkinan besar sama merentasi 10 leader (bukan sekadar fakta knowledge, struktur organizational produk pun sama) — pisahkan produk/kategori dari knowledge akan cipta UX pincang (item shared tapi rujukan produk dia "N/A" kat viewer org lain).
2. **HANYA content `published` yang dikongsi.** `draft`/`document_ingestion` (proses upload/edit sebelum publish) **kekal PRIVATE** kat leader yang create — elak multi-leader edit-conflict atas draft yang sama, dan patuh AGENTS.md's rule non-negotiable "knowledge stays draft until explicit leader publish". Bila leader **publish** (tak kira punca — manual, document upload, resolve unanswered-question, AI knowledge builder — semua laluan ADR-015's `creation_method`), item tu **automatik** masuk shared pool, tiada toggle "share" berasingan diperlukan — publish = share, sebab keahlian group tersirat maksud "semua published content saya nak kongsi".
3. **`unanswered_questions` (Phase 5) dan `answer_feedback` (Phase 4/7's Reported Answers) KEKAL SILOED per-org, TIDAK dikongsi** — beza dari #1/#2 sebab dua-dua terikat terus ke `conversations`/`messages` (transkrip chat sebenar agent, privacy-sensitive per ADR-028 #5's semangat "leader baca thread lain hanya via laporan valid, bukan capability umum"). Extend visibility tu merentasi 10 org lain (leader B baca transkrip agent leader A yang bukan downline dia) satu pengembangan privasi jauh lebih besar dari sekadar kongsi content, tanpa value setanding — hasil akhir (knowledge yang di-publish lepas resolve) dah cukup sampai ke group via #2. **Pengecualian eksplisit**: laluan "resolve without knowledge" (ADR-014, UQ-8 — leader jawab terus tanpa cipta `knowledge_item` rasmi) **sengaja TAK** sampai ke group — ni **bukan gap**, ia governance yang betul: leader kena sengaja pilih "publish as knowledge" untuk sesuatu jadi shared official content; jawapan situational yang leader nilai tak patut jadi rujukan rasmi patut kekal privat.
4. **Model kontribusi — many-to-many, bukan satu "sumber rasmi".** Sesiapa leader dalam group boleh publish content baharu yang terus shared ke semua ahli group — match rasional utama founder ("1 leader tolong updatekan, semua leader dah 'update'", elak 10× kerja berulang untuk knowledge yang genuinely universal kat group tu).
5. **Governance edit — READ-ONLY untuk item bukan-kepunyaan sendiri.** Edit/Publish/Archive/Unpublish sesuatu item **kekal terhad** kat `organization_id` yang punya (leader yang originally create). Leader lain dalam group nampak/guna item tu (browsable, masuk retrieval), tapi **tiada** butang edit pada item bukan-kepunyaan dia — elak governance kabur (siapa akauntabiliti bila item jadi salah/outdated) dan audit trail confusing (`AuditLogService` tetap rekod actor VS owning-org yang jelas). Kalau perlu "fix" item leader lain, laluan yang betul: create item baharu sendiri, atau reach leader tu terus di luar sistem — bukan cross-edit terbina dalam sistem.
6. **Attribution — nampak kat LEADER (Knowledge Library), TAK nampak kat AGENT (chat citation).** Leader lihat badge "Shared — [Nama Leader X]'s library" pada item bukan-kepunyaan dia (perlu, sebab justify kenapa tiada butang edit). Agent-facing `message_sources`/citation dalam chat kekal neutral, tiada label organizational asal — tak relevan untuk keputusan agent, cuma noise.
7. **Retrieval (RAG chat) automatik span SELURUH group, TIADA scope-selector baharu.** `/api/retrieve` yang scoped `organization_id` tunggal berubah kepada `organization_id IN (own_org, semua org group sama)` untuk model yang di-whitelist (#1) sahaja. CHAT-4's `scope` selector (All/General/Product) kekal SAMA persis dari sudut agent — dia tak pilih/perasan "library mana", cuma dapat manfaat content lebih kaya secara automatik.
8. **Membership — PM-manual sahaja untuk MVP, TIADA self-serve UI.** `organizations.knowledge_sharing_group_id` (FK nullable ke table baharu `knowledge_sharing_groups`) diisi terus oleh founder/PM (tinker/admin action) bila deal client confirm — sejajar pattern custom-tier ADR-029 #13. **Idea self-serve** (leader create/join group sendiri via email berdaftar) **sengaja ditangguh** — dicatat sebagai future consideration kalau shared-knowledge feature ni terbukti demand bila dijual publicly kelak, bukan dibina sekarang (belum ada bukti keperluan di luar client ni, sama semangat ADR-017/019).
9. **Implementation safety — `OrganizationScope` global TIDAK disentuh langsung, ZERO perubahan pada default behaviour.** Group-sharing dilaksana sebagai **query helper eksplisit BAHARU**, dipanggil **HANYA** di call-site yang memang perlu (`KnowledgeItemController::index` untuk leader browsing, `/api/retrieve`'s chunk search, product/category listing) — model lain (`conversations`, `messages`, `roleplay_sessions`, `unanswered_questions`, `answer_feedback`, `notifications`, `users`) **tak pernah** sentuh helper ni, kekal `OrganizationScope` default (single-org strict) tanpa pengecualian. Ini keputusan safety **tegas**, bukan preference stylistic — ubah scope global letak satu titik kegagalan berpotensi bocorkan SEMUA data sensitif (conversation/roleplay/unanswered-question) merentasi 10 org client sebenar untuk manfaat yang cuma perlu 4 model content; whitelist eksplisit jauh lebih auditable dan selamat.
10. **Alur operasi — tak perlu "kumpul semua leader dulu baru activate".** Setiap leader onboard macam biasa (dapat `organization_id` sendiri, standalone), `knowledge_sharing_group_id` boleh di-assign PM bila-bila masa selepas tu (satu-satu atau serentak) — group-sharing "on" untuk ahli yang dah masuk, tanpa kacau leader lain yang belum/tak masuk group. Support phased rollout tanpa redesign.

**Rationale:** #1 (products/categories turut shared) timbul dari klarifikasi founder eksplisit semasa sesi grilling — skop asal saya cadang (knowledge sahaja) tak cukup, sebab keperluan sebenar client ni "everything berkaitan Knowledge Library/Assistant function". #2/#3's pembezaan content (shared) vs review-workflow (siloed) adalah keputusan paling material dalam ADR ni — dua-dua nampak serupa ("Knowledge Management" group dalam sidebar sama) tapi bawa risiko privasi sangat berbeza (content = tiada personal data, review-workflow = terikat transkrip conversation sebenar). Founder confirm faham dan setuju pembezaan ni selepas dijelaskan tradeoff (bukan auto-share semua sekadar sebab dalam group sidebar sama). #9's tegas "jangan sentuh OrganizationScope" terus rujuk AGENTS.md's rule eksplisit — keputusan safety yang tak boleh nego walau demi kesederhanaan implementation.

**Consequence:** Table baharu `knowledge_sharing_groups` (`id`, `name` — untuk PM label deal, contoh "Agency X Group"). `organizations` dapat column baharu `knowledge_sharing_group_id` (nullable FK, nullOnDelete). Query helper baharu (contoh `KnowledgeItem::visibleToOrganization($orgId)`, sama pattern untuk `Product`/`KnowledgeCategory`) — mengembalikan `organization_id = $orgId OR ($orgId punya group ahli DAN status='published')`, dipanggil eksplisit di `KnowledgeItemController::index`, `ProductController::index`, `KnowledgeCategoryController::index`, dan `/api/retrieve`'s chunk-search query. Knowledge Library frontend (`KnowledgeItemsListManager`, Phase 2) dapat badge "Shared — [nama leader]" + sembunyikan action button untuk item bukan-kepunyaan. `message_sources`/chat citation (Phase 4) **tiada** perubahan — kekal neutral. **Tiada** perubahan pada `unanswered_questions`/`answer_feedback`/`conversations`/`messages`/`roleplay_sessions` controllers — kekal isolated 100% ikut `OrganizationScope` default, tiada kod baharu sentuh model-model ni. Kerja ni **belum ada slot dalam Phase 1-9**, sama macam ADR-029 — dicadangkan jadi slice tersendiri, urutan disyorkan: ADR-030 (ni) dahulu sebab blocking untuk close deal, kemudian usage-metering (ADR-029 #5-14), kemudian Phase 8. Self-serve group create/join (email-based) dicatat sebagai idea future, **bukan** skop kerja sekarang.

---

## ADR-031: Production readiness audit — performance/ops posture dan security hardening sebelum 24/7 komersial launch

**Status:** Accepted — **B#7 (indexing) dan E#21 (`$fillable`) dibina + verified sebelum ini; D#16 (Sentry) dibina + verified 2026-08-18** (backend `sentry/sentry-laravel` + frontend `@sentry/nextjs` installed, DSN wired kedua-dua projek, test event confirmed sent). A/C items kekal deferred ke provisioning sebenar (belum sentuh server); B#6/#9/#12 (deploy script, worker count, Redis driver switch) turut belum dilaksana — semua server-side config, bukan kod. Status line dikemaskini 2026-08-18 (konvensyen status-line back-fill, lihat `docs/progress.md`; keputusan dalam ADR ni tak berubah). Dikunci semasa sesi audit lanjutan dari ADR-029/030, 2026-08-07. Berbeza dari ADR lain (bukan reka bentuk feature baharu) — ni **audit** infra/kod sedia ada terhadap senarai konsep production-readiness founder bawa (caching, indexing, queue, load balancing, retry, observability, query optimization, read-write split, connection pooling, reverse proxy, process-manager tuning, protokol moden, autoloader, eager loading, asset compression, opcache, driver cache/session) **plus** security (mass assignment, validation, CSRF, XSS, SQL injection) — setiap item disemak terhadap skala sebenar sistem (1 droplet 4GB/2vCPU, DO Managed Postgres 1GB, 10 organisasi, ~200 agent, moderate traffic — bukan enterprise high-concurrency) dan kod sedia ada (bukan generic best-practice checklist tanpa konteks).

**Decision:**

**A — Automatik/percuma via stack yang dah dipilih (ADR-029), tiada kerja tambahan, cuma verify semasa provision**:
1. Reverse proxy — Forge auto-config Nginx depan PHP-FPM (Unix socket, bukan TCP).
2. OPcache — **enabled by default** setiap server Forge provision baharu (disahkan dokumentasi rasmi Forge).
3. Protokol moden (HTTP/2) — Nginx SSL vhost Forge biasanya include `http2` bila SSL disetup.
4. Compress/minify asset — Next.js production build auto-minify, Vercel serve dengan gzip/brotli automatic; backend API-only (ADR-001) tak serve static asset besar pun.
5. Redis — **Forge install Redis by default** atas SETIAP server baharu, tiada addon/infra tambahan perlu.

**B — Perlu buat, murah, standard hygiene**:
6. Route/config cache (`artisan route:cache`/`config:cache`) + composer autoloader optimize (`composer install --optimize-autoloader --no-dev`) — masuk Forge deploy script.
7. DB indexing — ongoing discipline; index BAHARU diperlukan khusus untuk query yang ADR-029/030 perkenalkan: `messages(organization_id, created_at)` (usage-quota `COUNT()`, ADR-029 #5), `roleplay_sessions(organization_id, created_at)` (sama), `knowledge_items`/`products`/`knowledge_categories`'s `(organization_id, status)` (group-sharing visibility query, ADR-030 #9).
8. Query/eager-loading — `Model::preventLazyLoading(!app()->isProduction())` di `AppServiceProvider::boot()` sebagai **dev-time guard sahaja** (throw error masa dev/test bila lazy-load jadi, **OFF sepenuhnya dalam production** — zero runtime overhead, termasuk tak sentuh proses queue worker langsung). Audit pass manual khusus list/dashboard endpoint (Phase 7 dashboard aggregation, Knowledge Library group-sharing join baharu) untuk N+1 sebenar — **fixing** N+1 (tambah `with()`) sentiasa **tingkatkan** throughput (kurang round-trip DB), tak pernah lambatkan.
9. Queue — **dah wujud** (Phase 3-5 async job) — verify worker concurrency sesuai 4GB droplet (2 worker process cukup untuk skala ni).
10. Retry mechanism — **dah wujud** (ADR-023 #7: write-ahead + retry-jitter + sweep job untuk chat completion) — verify job lain (Phase 3 extraction, Phase 4 chunking) ada `tries`/`backoff` eksplisit pada Job class.
11. PHP-FPM tuning — light-touch verify Forge default sesuai spec 4GB (bukan deep-tuning, traffic jauh bawah keperluan tu).
12. Driver cache/session — **tukar ke Redis** (dari `database`/`file` default) untuk `SESSION_DRIVER`/`CACHE_DRIVER`/`QUEUE_CONNECTION` — sebab Redis dah percuma tersedia (A#5), kurangkan beban write Postgres setiap authenticated request (session touch), lagi laju dari DB-backed session.

**C — TAK dibina sekarang, overkill untuk skala ni (keputusan sedar, bukan lupa)**:
13. Load balancing — perlukan **>1 server**; kita satu droplet, traffic 10 org/~200 agent jauh bawah keperluan multi-server. Revisit hanya bila real horizontal-scale signal wujud.
14. Read-write splitting — perlukan volume WRITE sangat tinggi, jauh dari skala sistem ni.
15. DB connection pooling (PgBouncer) — belum critical; **watch-metric approach** (pantau connection-limit error dari DO Managed Postgres), tambah bila signal sebenar wujud — bukan bina spekulatif.

**D — Observability (gap sebenar, keputusan baharu)**:
16. **Sentry** (free tier — cukup untuk skala 10 org) untuk error tracking, dua-dua Laravel (`sentry/sentry-laravel`) dan Next.js (`@sentry/nextjs`), **plus** Forge's built-in server monitoring/alert (CPU/disk/deploy-fail, dah percuma). **Bukan** full APM/Datadog — overkill/kos tak berbaloi skala ni.

**E — Security audit (kod sebenar disemak, bukan andaian)**:
17. **SQL injection — CLEAN, disahkan.** Semua `whereRaw`/`selectRaw` dalam codebase (`RetrievalController`, `KnowledgeItemController::similar()`, `UnansweredQuestionController`) guna parameter-binding `?` betul untuk nilai user-supplied (vector/query text); bahagian yang di-interpolate terus (`{$similarityExpr}`/`{$perLineSimilarity}`) ialah template SQL **hardcoded oleh developer** (bukan user-controllable), pattern sama konsisten merentasi semua fail.
18. **XSS — CLEAN, disahkan.** `grep -rn "dangerouslySetInnerHTML" frontend/src/` — **zero match**. React's default JSX escaping automatik lindungi seluruh frontend; backend API-only, tiada server-rendered HTML dengan user content.
19. **CSRF — CLEAN, dah locked sejak ADR-003/ADR-020.** Sanctum SPA mode (cookie httponly + CSRF token via `SANCTUM_STATEFUL_DOMAINS`) — tiada kerja baharu, cuma restate sebagai confirmed-clean dalam audit ni.
20. **Validation — CLEAN, disahkan baik.** 29 controller guna `$request->validate()` inline (bukan FormRequest class, tapi ni pilihan gaya, bukan security gap). **Praktik lebih baik dari sekadar cukup** ditemui: sebahagian rule dah guna `Rule::exists(...)->where('organization_id', $request->user()->organization_id)` — cross-reference validation yang tenant-aware (contoh `KnowledgeItemController::store()`'s `category_id`/`product_id` rule), elak leader link ke `product_id`/`category_id` org lain. Tiada gap ditemui.
21. **Mass assignment — SAFE SETAKAT NI, tapi FRAGILE, satu action item sebenar.** `grep` disahkan **tiada satu model pun** declare `$fillable`/`$guarded`. Tiada instance `::create($request->all())` ditemui (kesemua `::create()` guna array eksplisit dibina dari `$data` yang dah divalidate) — jadi **tiada vulnerability aktif sekarang**. Tapi ni bergantung **disiplin setiap controller** (bukan framework-enforced allowlist) — satu controller akan datang yang tersilap tulis `::create($request->all())` akan senyap-senyap mass-assignable (`$guarded=[]` implicit bila `$fillable` tak declare, ni default Eloquent). **Cadangan: tambah `$fillable` eksplisit atas SEMUA model** sebagai defense-in-depth murah — tak fix apa-apa yang rosak sekarang, tapi elak kelas bug ni timbul senyap kemudian.

**Rationale:** Majoriti item (A, sebahagian besar B) **dah** diselesaikan secara percuma oleh keputusan stack ADR-029 (Forge+Vercel) — ADR ni kebanyakannya **dokumentasikan** apa yang dah automatik/betul, bukan bina baharu besar-besaran. C's tiga item sengaja SKIP ikut prinsip yang codebase ni dah established berulang (ADR-017/019/030's "jangan bina tanpa bukti keperluan") — overhead kerja/kerumitan untuk skala yang tak wujud. D (observability) satu-satunya gap **baharu** — sistem 24/7 client bayar sebenar tanpa error-tracking ialah risiko operasi sebenar, bukan spekulatif. E (security) diaudit terhadap **kod sebenar** (grep-verified, bukan textbook checklist) — 4/5 topik confirmed clean, cuma mass-assignment defense-in-depth yang jadi action item konkrit.

**Consequence:** Forge deploy script dapat command tambahan (`route:cache`, `config:cache`, `composer install --optimize-autoloader --no-dev`). `.env` production: `SESSION_DRIVER`/`CACHE_DRIVER`/`QUEUE_CONNECTION` tukar ke `redis`. `AppServiceProvider::boot()` dapat `Model::preventLazyLoading(!app()->isProduction())`. Migration baharu (index sahaja, tiada schema baharu) — **kena gandingkan dengan migration ADR-029/030 sendiri**, bukan migration berasingan. `composer.json` dapat `sentry/sentry-laravel`; `frontend/package.json` dapat `@sentry/nextjs`. Setiap model (`KnowledgeItem`, `User`, `Organization`, dll — semua yang guna `::create()`) dapat `protected $fillable = [...]` eksplisit. **Tiada** perubahan pada CSRF/XSS/SQL-query pattern sedia ada — audit sahaja confirm dah betul. Kerja ni **belum ada slot Phase 1-9** — dicadangkan sebagai one-time server-setup/hardening task dijalankan **sekali gus dengan** provisioning droplet (ADR-029) dan implementation ADR-030 (index tambahan tu), bukan phase feature slice berasingan.

**ADR-031 index list (updated per Phase 9 Slice 7 analysis):**

```
-- pgvector (critical — linear scan without this)
CREATE INDEX ON knowledge_chunks USING hnsw (embedding vector_cosine_ops);

-- organization_id on 10 tables missing it (OrganizationScope hot path)
CREATE INDEX ON products (organization_id);
CREATE INDEX ON knowledge_categories (organization_id);
CREATE INDEX ON knowledge_items (organization_id);
CREATE INDEX ON knowledge_versions (organization_id);
CREATE INDEX ON knowledge_audit_logs (organization_id);
CREATE INDEX ON source_documents (organization_id);
CREATE INDEX ON conversations (organization_id);
CREATE INDEX ON messages (organization_id);
CREATE INDEX ON roleplay_messages (organization_id);
CREATE INDEX ON users (organization_id);

-- Composite: usage COUNT (every API call)
CREATE INDEX ON messages (organization_id, role, response_status, created_at);

-- FK/filter indexes
CREATE INDEX ON knowledge_items (status);
CREATE INDEX ON knowledge_items (product_id);
CREATE INDEX ON knowledge_items (category_id);
CREATE INDEX ON conversations (agent_id);

-- ILIKE search
CREATE INDEX ON knowledge_items USING gin (title gin_trgm_ops);
```

---

## ADR-032: Usage-metering implementation specifics — pre-code grilling untuk ADR-029 #5-14

**Status:** Accepted — **dibina + verified (2026-08-07/08, semua slice done, live browser QA)**. Status line dikemaskini 2026-08-16 (konvensyen status-line back-fill baharu, lihat `docs/progress.md`; keputusan dalam ADR ni tak berubah). Dikunci semasa sesi grilling 2026-08-07, sambungan terus dari ADR-029 (yang kunci reka bentuk usage-metering di peringkat tinggi tapi sengaja tinggalkan beberapa butiran implementation terbuka). Sesi ni ikut pattern pre-code grilling yang sama setiap phase 2+ dalam repo ni (ADR-021/022/023/024/026/028) — kunci butiran sebelum schema/kod ditulis, bukan re-derive semasa build. Trigger: client agency sebenar (ADR-029/030's target) dah ~80% setuju workflow, cuma concern harga — usage-metering makin mendesak dibina supaya boleh onboard sebenar.

**Decision:**

1. **`GET /api/usage/check` — Laravel kira status siap, bukan raw angka.** Endpoint pulangkan `{ status: "ok"|"warning"|"blocked", pool, used, limit }` — threshold math (80%/100%) dikira **sekali sahaja** dalam PHP; Next.js (`completion.ts`) dan `RoleplaySessionController::store()` cuma baca `status`, tak duplicate logic threshold dalam TypeScript. Sama prinsip `RetrievalController` kira `sufficient` sendiri (ADR-023 #8) — satu punca kebenaran untuk logic threshold, bukan dua bahasa boleh drift.
2. **Leader-facing "Usage" page — skop baharu, ditambah semasa sesi ni** (bukan sebahagian ADR-029's Consequence asal). Progress bar dua pool berasingan (Chat/Roleplay), "Resets in X hari" (calendar-month, ADR-029 #14), jadual breakdown per-agent — jadi tempat leader **lihat** terus siapa punca fair-use alert (#8's notification cuma bagitahu, page ni bagi context). Dipilih sebab enforcement tanpa visibility buat leader rasa "kena block tiba-tiba" — client tengah concern harga, transparency usage tolong justify value, bukan overhead speculative.
3. **Agent-facing indicator — banner bukan-nombor pada 80%, bukan senyap sampai 100%.** ADR-029 #9's rule "tak reveal nombor exact kat agent" **kekal kukuh** (agent tak nampak peratus/angka bila-bila masa) — tapi agent kini dapat heads-up neutral (contoh: "Penggunaan bulan ni tinggi, hubungi leader anda kalau perlu") bila org capai 80%, dibaca dari `status=warning` response yang sama `/api/usage/check` call yang dah jalan sebelum gatekeeper setiap turn (ADR-029's Consequence asal) — tiada round-trip tambahan, cuma UI baca field yang dah wujud.
4. **Notification dedup (80% org-level, 40% per-agent fair-use) — derived check terhadap `notifications` table, TIADA column baharu.** Sebelum `NotificationService::notifyLeaders(type: quota_warning)` fire, query dulu ada tak row `type=quota_warning` untuk org (atau `type=fair_use_alert` untuk kombinasi org+agent) **dalam bulan kalendar semasa** — kalau ada, skip. Ikut terus prinsip "derived state, elak dua sumber kebenaran" (ADR-021, disebut ADR-029 #5's rationale sendiri). **Residual risk diterima secara sedar**: dua check konkuren tepat pada garis 80% (race condition, notification row belum commit lagi bila check kedua jalan) boleh hasilkan 2 notification berganda — kesan minimum (leader dapat 1 mesej berlebihan, bukan data salah/kebocoran), sama kelas risiko yang ADR-023 #7 dah terima untuk reliability chat.
5. **`agent_limit` kira agent AKTIF sahaja** (bukan active+inactive). Deactivate lepaskan slot untuk create ganti — match `AgentController::deactivate()`/`reactivate()` (Phase 1) punya semantik lifecycle sedia ada; kira semua (termasuk inactive) akan hukum leader atas staff turnover biasa (industri insurance) tanpa manfaat platform yang jelas.
6. **Org demo/dev — `tier=custom`+limit tinggi diset EKSPLISIT, bukan depend DB column default.** `Demo Insurance Agency` (org dev/demo sedia ada) **dan** mana-mana org yang `SeedDemoPresentation.php` cipta (`Agensi Warisan Utara`/`Agensi Warisan Selatan`, atau sibling akan datang untuk pitch client lain) kena eksplisit set `tier=custom`+limit besar (contoh 99999) dalam seeder/command tu sendiri — **bukan** warisi Tier 1 punya nombor sebenar (300/10) dari migration column default. Gap ni ditemui semasa solidity-check akhir sesi grilling: kalau tak explicit, `demo:seed` masa depan (untuk pitch client lain) akan cipta org yang boleh accidentally kena block tengah live demo — sama risiko Q5 asal cuba elak, cuma terlepas pandang laluan `demo:seed` pada mulanya. Org **baharu sebenar** (real client, PM cipta terus) kekal warisi Tier 1 default dari migration column (`tier=1`, `agent_limit=5`, `monthly_message_quota=300`, `monthly_roleplay_quota=10`) — PM naik taraf terus row tu ikut deal, sama pattern ADR-030 #8.
7. **Fair-use 40% (ADR-029 #8) dikira BERASINGAN setiap pool** — satu agent boleh tinggi chat tapi rendah roleplay (atau sebaliknya), dua-dua track independent, bukan digabung jadi satu nombor gabungan. Konsisten dengan ADR-029 #6's "dua pool berasingan, tiada borrow" — fair-use pun ikut pemisahan yang sama.
8. **Titik masuk quota check — SEBELUM write-ahead `messages` row dicipta** (ADR-023 #7). Outcome baharu `quota_exceeded` sertai kelas `blocked`/`canned`/`gatekeeper_match` yang sedia ada dalam `completion.ts`'s discriminated union — semua kelas ni **tak pernah** cipta row streaming/write-ahead, jadi quota check yang gagal pun tak tinggalkan row separuh-jadi untuk di-rollback. Roleplay sama — check jalan sebelum `RoleplaySessionController::store()` cipta row `roleplay_sessions`, bukan lepas.

**Build order** (0-5, ikut precedent setiap ADR lain — follow, jangan re-derive):
0. Schema — column baharu `organizations` (`tier`, `agent_limit`, `monthly_message_quota`, `monthly_roleplay_quota`, `per_agent_fair_use_pct` default 40) + migration backfill `Demo Insurance Agency` → custom/tinggi (#6). Org-isolation + default-value tests.
1. `UsageService` — logic `COUNT()` derived dua pool + status compute (#1) + fair-use per-pool (#7) + notification dedup (#4). `GET /api/usage/check`.
2. Wiring enforcement — `completion.ts` panggil check sebelum gatekeeper (outcome `quota_exceeded`, #8); `RoleplaySessionController::store()` check inline sebelum cipta session. BYOK (`llm_mode=byok`, ADR-029 #10) bypass kedua-dua laluan.
3. Agent-count hard block — `AgentController::store()` (422 bila active-count ≥ `agent_limit`, #5).
4. Fair-use/warning notifications — 80% org-level + 40% per-agent, fire sebagai side-effect query #1 (tiada cron berasingan).
5. Frontend — agent-side 80% banner non-numeric (#3); leader-side Usage page baharu (#2). `SeedDemoPresentation.php` dikemaskini eksplisit set `tier=custom` untuk org yang dia cipta (#6).

**Rationale:** #1 ikut prinsip "satu punca kebenaran logic threshold" yang `RetrievalController` dah established. #2 skop tambahan berbanding ADR-029 asal — dipicu keperluan sebenar (client concern harga, transparency usage bantu cerita value, bukan spekulatif). #3 kekalkan ADR-029 #9's privasi-agent tegas, cuma tambah signal neutral supaya block tak rasa mengejut. #4's residual-risk race condition didedah eksplisit (bukan disembunyi) ikut budaya ADR repo ni (ADR-023 #7, ADR-024's race condition notes) — dokumentasikan risiko yang diterima, bukan andaikan sempurna. #6 satu-satunya gap yang solidity-check akhir sesi jumpa sebelum kunci — nota eksplisit supaya sesi akan datang faham *kenapa* `SeedDemoPresentation.php` kena sentuh tier secara langsung, bukan sekadar "ikut je code sedia ada".

**Consequence:** Column `organizations` baharu (`tier`/`agent_limit`/`monthly_message_quota`/`monthly_roleplay_quota`/`per_agent_fair_use_pct`) — sama seperti disebut dalam ADR-029's Consequence, dikunci konkrit di sini. `GET /api/usage/check` (baharu). `completion.ts` dapat outcome `quota_exceeded` baharu dalam discriminated union sedia ada. `AgentController::store()` dapat check `agent_limit` tambahan (422). `RoleplaySessionController::store()` dapat check quota inline. `NotificationService` dapat `type` baharu `quota_warning`/`fair_use_alert` (string longgar, ikut pattern ADR-016/024 #7). Leader nav dapat halaman baharu "Usage" (route + sidebar entry, letak sekali dengan grouping leader-only sedia ada). `SeedDemoPresentation.php`/`ResetDemoPresentation.php` dikemaskini untuk set `tier=custom` eksplisit pada setiap org yang mereka cipta. **Tiada** perubahan pada `OrganizationScope`/tenant-isolation — kerja ni murni enforcement kuantiti (COUNT threshold), bukan visibility data, tiada overlap dengan ADR-030's safety-critical scope. Build order 0-5 di atas jadi authoritative slice sequence untuk kerja ni — ikut, jangan re-derive.

---

## ADR-033: Sales Role-play "Quick Drill" mode — variant pada schema sedia ada (bukan feature/table berasingan), per-round coaching selari, quota sama pool

**Status:** Accepted — dikunci semasa sesi grilling 2026-08-07, dipicu client feedback (semasa presentation, client cuba sendiri satu prompt ChatGPT ad-hoc yang tiru satu-objection-satu-masa/5-pusingan/skor-akhir, dan lebih suka struktur cepat ni berbanding full-scenario roleplay sedia ada, ADR-026). Sesi ni ikut pattern pre-code grilling yang sama (ADR-021/022/023/024/026/028/032) — kunci butiran sebelum schema/kod ditulis. Dua bug real (document-ingestion stuck di `processing`, roleplay-history unordered) turut dibetulkan sesi yang sama, direkod berasingan dalam `docs/progress.md`, bukan sebahagian ADR ni.

**Decision:**

1. **Quick Drill reuse `roleplay_scenarios` sepenuhnya — bukan concept ad-hoc/tanpa-scenario.** Client punya prompt rujukan tiada scenario library (customer AI reka objection spontan), tapi `situation_brief`/`customer_personality`/`product_id` leader-authored yang ADR-026 #8 dah bina beri konteks jauh lebih bermakna berbanding AI improvise dari kosong — buang keperluan governance/QA (leader boleh audit scenario) untuk cuba tiru "spontanity" yang sebenarnya boleh dicapai cara lain. UX: pilihan scenario Quick Drill **default random** dari pool aktif (bukan wajib pilih manual) — dapat rasa "cepat/spontan" tanpa lepaskan struktur.
2. **Schema — SATU kolum baharu `roleplay_sessions.mode` (enum `full_scenario`/`quick_drill`, default `full_scenario`). Tiada table baharu.** Sebab #1's keputusan (Quick Drill tetap guna scenario penuh) bermakna SEMUA kolum snapshot sedia ada (`scenario_title`/`training_type_name`/`product_id`/`customer_personality`/`difficulty`/`language`/`situation_brief`) tetap relevan untuk kedua-dua mode — tiada nullable-bloat yang biasanya jadi alasan pisah table. Table berasingan akan duplicate join/relation/history-query logic untuk beza yang sebenarnya kecil.
3. **Turn cap 5 round — backend-enforced, derived `COUNT()`, bukan counter column.** Satu round = satu objection AI + satu jawapan agent (customer mula dulu, flow sedia ada `completion.ts` "founder-requested flow change" tak berubah). `storeMessage()` reject (422) percubaan mesej agent ke-6 bila `mode=quick_drill` dan `COUNT()` mesej `role=agent` sedia ada dah 5 — ikut prinsip derived-state established (ADR-021, ADR-029 #5).
4. **Per-round coaching tip — DUA call selari (bukan berturutan) setiap round, hasil disimpan pada kolum baharu `roleplay_messages.round_feedback` (nullable text).** GPT-4o kekal 100% in-character jana objection round seterusnya (ADR-027's model-separation TAK disentuh — customer dialogue tak pernah bercampur dengan coaching). DeepSeek (model sama coaching report guna) jana satu tip pendek khas jawapan round tu, dipanggil serentak (`Promise.all`, bukan tunggu-punya-tunggu) dalam **request `/llm/roleplay-turn` yang sama** — tiada endpoint/round-trip baharu. Founder secara eksplisit pilih real-time-per-round (bukan report akhir sahaja) sebab tujuan drill ialah agent boleh terus apply input round awal pada round seterusnya dalam sesi yang sama — deliberate practice loop, bukan retrospective-only review macam full-scenario.
5. **Wrap-up akhir lepas round 5 — auto-end, reuse flow coaching-report sedia ada (ADR-026 #5), versi ringkas.** Round ke-5 punya balasan AI selesai → backend auto `status=ended` → frontend auto-trigger `/llm/roleplay-coaching` sedia ada (satu round-trip sync, tiada job/polling baharu) → prompt `coaching.ts` untuk mode `quick_drill` rujuk 5 `round_feedback` yang **dah wujud** (bukan re-analyze transkrip penuh dari kosong) untuk hasilkan skor + satu ringkasan keseluruhan. `coachingSchema`/kolum DB sedia ada direuse terus (semua dah nullable, ADR-026 #4) — paparan skor `/10` di frontend cuma transform (`score / 10` bulat), storan DB kekal 0-100 untuk consistency reporting merentasi mode.
6. **History UI — skrin `/roleplay/history` sedia ada, tambah filter/badge mode. Tiada skrin berasingan (buat masa ni).** Tiada data usage sebenar lagi untuk justify UI khas volume-tinggi (sama kelas keputusan dengan threshold-threshold uncalibrated dalam `progress.md`'s Open Items) — senang tambah kemudian kalau volume real bukti perlu.
7. **Quota — Quick Drill session kira SATU unit terhadap `monthly_roleplay_quota`, pool SAMA dengan full-scenario. Tiada pool ke-3, tiada weighting.** Beza kos GPT-4o Quick Drill (5 round bounded) vs full-scenario (open-ended, ~$0.10/session anggaran ADR-029) tak sebesar 140× yang justify pemisahan chat/roleplay asal (ADR-029 #6) — tak cukup justify exchange-rate concept tambahan. Mekanik `COUNT()` sedia ada (`UsageService`) automatik cover Quick Drill sebab dia tetap satu row `roleplay_sessions`, zero kod tambahan. **Trade-off business didedah eksplisit kat founder** (agent yang banyak guna Quick Drill akan cepat habiskan pool sama yang gate full-scenario, atau paksa upgrade tier lebih awal dari kos $ sebenar justify) — diterima sebagai keputusan sedar, senang adjust (pool berasingan/weighted) lepas ada data usage sebenar, bukan diselesaikan sekarang.
8. **Accept/soften behavior ("adakah AI customer boleh terima kalau jawapan cukup bagus") — global system-prompt rule keyed off kolum `difficulty` sedia ada (easy/medium/hard). Tiada schema baharu, applies KEDUA-DUA mode (full-scenario + quick-drill) secara uniform, bukan logic Quick-Drill-specific.** `buildSystemPrompt` (`completion.ts`) sekarang cuma selit `difficulty` sebagai raw text tanpa mapping ke behavior — gap ni ditemui semasa perbincangan grilling ni sendiri (bukan sebahagian skop asal ADR-026). Ikut pattern established ADR-026 #3 (anti break-character diselesaikan via system-prompt hardening, bukan gatekeeper/field berasingan) — extend prompt dengan rule eksplisit per difficulty (contoh: `easy` terima lepas satu objection di-handle baik; `medium` perlu 2-3; `hard` perlu hampir semua objection genuinely di-address sepanjang session). Wording tepat keputusan build-time, bukan dikunci kata-demi-kata dalam ADR ni.

**Build order** (0-4, ikut precedent setiap ADR lain — follow, jangan re-derive):
0. Schema — migration `roleplay_sessions.mode` (enum, default `full_scenario`) + `roleplay_messages.round_feedback` (nullable text). Org-isolation + default-value tests.
1. Backend turn-cap enforcement (#3) + `RoleplaySessionController::store()` terima `mode` param, default random-scenario pick untuk Quick Drill (#1).
2. `/llm/roleplay-turn` — tambah call DeepSeek selari untuk `round_feedback` bila `mode=quick_drill` (#4), simpan pada mesej agent.
3. Auto-end + wrap-up ringkas lepas round 5 (#5) — backend auto-flip status, frontend auto-trigger coaching flow sedia ada, prompt `coaching.ts` dikemaskini untuk rujuk `round_feedback` bila mode Quick Drill.
4. Frontend — pilihan mode di flow "Start" (random-scenario default untuk Quick Drill), papar tip per-round dalam chat, filter/badge mode di history (#6). Global `difficulty`-keyed accept/soften prompt rule (#8) dikemaskini serentak — bukan gated di belakang slice lain, sebab ia sentuh `buildSystemPrompt` yang sama dua-dua mode guna.

**Rationale:** #1/#2 sambung terus prinsip "reuse over new" yang konsisten sepanjang sesi grilling ni — setiap kali ditimbang, pisah table/concept baharu tak pernah justify sebab data-shape overlap terlalu besar. #4's keputusan real-time-per-round (bukan report-akhir-sahaja yang asalnya dicadang) adalah revision eksplisit semasa sesi — founder tolak cadangan awal (report akhir breakdown-per-round) memihak feedback-loop dalam-sesi, dinilai sebagai keputusan pedagogi sah (deliberate practice > retrospective review untuk konteks "drill"), bukan sekadar tiru rujukan client punya secara literal (rujukan client sendiri report-akhir-sahaja). #7's keputusan pool-sama adalah teknikal-conservative dengan trade-off business didedah eksplisit — bukan diselesaikan unilateral, founder pilih terus dengan mata terbuka. #8 timbul organik dari soalan awal conversation ni (bukan skop asal grilling session) — direkod di sini sebab ia keputusan architecture (di mana logic accept/reject patut duduk), bukan hanya wording prompt.

**Consequence:** `roleplay_sessions` dapat kolum `mode`. `roleplay_messages` dapat kolum `round_feedback`. `RoleplaySessionController::store()`/`storeMessage()` dapat logic mode-aware (random-scenario pick, turn-cap 422, auto-end trigger). `/llm/roleplay-turn` (`completion.ts`) dapat call DeepSeek selari tambahan bila `mode=quick_drill`, dan `buildSystemPrompt` dapat rule accept/soften keyed-`difficulty` baharu (applies semua mode). `coaching.ts` dapat cabang prompt untuk mode Quick Drill (rujuk `round_feedback`). Frontend: mode-selector di flow Start, tip-per-round dalam chat UI, filter/badge di `/roleplay/history`. **Tiada** perubahan `UsageService`/quota-counting logic (#7 reuse mekanik `COUNT()` sedia ada tanpa ubah). **Tiada** overlap `OrganizationScope`/tenant-isolation. Build order 0-4 di atas jadi authoritative slice sequence — ikut, jangan re-derive.

---

## ADR-034: Leader-authored sales methodology injection (Training Type default + Scenario override) — dua titik suntik prompt, dua-dua roleplay mode

**Status:** Accepted — dikunci semasa sesi diskusi 2026-08-08 (chat-based, bukan sesi `AskUserQuestion` berstruktur — founder tolak soalan berstruktur pertama, minta faham workflow sedia ada dulu sebelum putuskan skop; conversation itu sendiri jadi grilling session). Dipicu perbandingan founder buat antara `coaching.ts`'s coaching report dengan satu ChatGPT shared-link (`https://chatgpt.com/share/6a75a2d1-bc00-83ec-a68f-8c4eac2de017`) yang client tunjuk semasa presentation — client punya prompt ad-hoc bina-sendiri satu consultative-selling methodology (permission → household/dependants → income pattern → commitments → biggest pressure → existing protection → gap → priority → affordable premium → recommendation) dan grade ejen terhadap kepatuhan kepada urutan tu (contoh: tegur bila ejen "statement" bukan "question"). Founder eksplisit nak keupayaan ni **tanpa** kena minta kod setiap kali client bagi methodology baharu.

**Decision:**

1. **Skop content: HANYA methodology/framework, BUKAN arahan format/meta.** Prompt rujukan client bercampur dua jenis arahan — (a) arahan format (`"role-play a client, throw one objection at a time"`, `"Total 5 questions"`, `"score me /10"`, `"Coach in melayu"`) yang Nakhoda sendiri **dah** kawal (flow turn-by-turn, Quick Drill's 5-round cap ADR-033 #3, `coachingSchema` yang dipaksa, `session.language` snapshot) — dan (b) kandungan methodology sebenar (`"I do not begin with a product. I first ask permission..."`). Field baharu **hanya** simpan (b) — paste (a) sekali akan redundant/berpotensi contradict arahan sistem sedia ada dalam prompt yang sama.
2. **Schema — DUA-TINGKAT (bukan satu tempat je), TIGA kolum nullable text, tiada table baharu.** `roleplay_training_types.evaluation_method` (default reusable, satu methodology untuk semua scenario dalam kategori sama — leader isi sekali, semua scenario baharu bawah type tu warisi automatik) + `roleplay_scenarios.evaluation_method` (override, `null` = warisi dari training type) + `roleplay_sessions.evaluation_method` (resolved+snapshot masa session dicipta — scenario punya override kalau ada, else training type punya default, else `null`). Kolum ketiga (`roleplay_sessions`) ikut ADR-026 #9's snapshot rule sedia ada ketat — semua field displayed/dipakai roleplay session lain (`scenario_title`/`difficulty`/dll) sudah snapshot supaya edit kemudian pada scenario/training-type tak retroactively ubah session yang dah/sedang jalan; `evaluation_method` kena ikut prinsip sama, bukan live-join setiap turn.
3. **Resolusi: scenario override, kalau `null` fallback ke training type punya default, kalau dua-dua `null` tiada arahan disuntik langsung — sama macam tiada field ni wujud.** Fully backward-compatible — scenario/training-type sedia ada (semua `null` buat masa ni) berkelakuan tepat sama macam sekarang, zero regression pada roleplay sedia ada.
4. **DUA titik suntik prompt, applies KEDUA-DUA roleplay mode (full_scenario + quick_drill) — sama pattern ADR-033 #8's difficulty-keyed rule (satu field, prompt rujuk terus, tiada logic backend baharu per-scenario).**
   - `buildSystemPrompt()` (`completion.ts`, GPT-4o customer roleplay) — supaya simulated customer react authentic bila ejen ikut/langgar methodology (contoh client punya transkrip: customer push back bila ejen "statement" bukan "question") — bukan sekadar wording pasif, tapi behavioral input macam accept/soften rule.
   - Prompt coaching — `generateRoundFeedback()` (`completion.ts`, tip per-round Quick Drill) DAN `coaching.ts` (report akhir, kedua mod) — methodology jadi rubric grading tambahan bila wujud, **menambah** (bukan menggantikan) kriteria coaching generic sedia ada.
5. **Tiada endpoint baharu, tiada validation/parsing pada content leader taip.** Text mentah disuntik terus (verbatim) ke prompt — Nakhoda tak cuba "faham"/proses struktur khas, model (GPT-4o/DeepSeek) yang baca dia macam sebarang arahan natural-language lain. Implikasi: kualiti hasil terus bergantung kualiti text yang di-paste (sama risiko class dengan isu bahasa yang dibetulkan hari sama — LLM tak 100% guaranteed ikut arahan, lagi jelas arahan lagi konsisten patuh).
6. **UI — textarea baharu di form Training Type DAN Scenario (`RoleplayTrainingTypesManager.tsx`/`RoleplayScenariosManager.tsx` sedia ada, tiada skrin baharu), dengan blok prompt siap-paste (bukan penerangan prosa) + butang Copy sebagai authoring aid.** Revision semasa build (founder feedback lepas tengok versi prosa pertama): terangkan proses 2-langkah dalam ayat still bebankan leader nak susun prompt sendiri — ditukar jadi satu blok prompt literal yang leader copy terus ke ChatGPT (atau AI lain), isi bahagian `[Describe your situation here]` dengan situasi sebenar, hantar, copy balik jawapan terus ke field `evaluation_method`. Prompt tu sendiri eksplisit exclude arahan role-play/format-skor/bilangan-round/bahasa (per #1), supaya output ChatGPT terus sedia-pakai tanpa leader kena edit. Template/blok ni authoring **aid** (UI sahaja, `EVALUATION_METHOD_PROMPT_TEMPLATE` constant di frontend) — bukan feature terkod, tak pernah dihantar/diproses oleh Nakhoda sendiri.

**Build order** (0-3, ikut precedent ADR lain — follow, jangan re-derive):
0. Schema — migration 3 kolum nullable text (`roleplay_training_types.evaluation_method`, `roleplay_scenarios.evaluation_method`, `roleplay_sessions.evaluation_method`). `RoleplaySessionController::store()`/`restart()` resolve (#3) dan snapshot pada session masa dicipta. Org-isolation + default-null + resolution-order tests.
1. Prompt injection — `buildSystemPrompt()` (#4a) dan `generateRoundFeedback()`/`coaching.ts` (#4b) baca `session.evaluation_method`, sisip conditional block bila tak `null`, no-op (sama seperti sekarang) bila `null`.
2. UI — textarea + template helper (#6) di kedua form (Training Type/Scenario), update `RoleplayTrainingType`/`RoleplayScenario` types + API payload.
3. Verify — real browser test, satu methodology sebenar (versi client punya, dah dibersihkan dari arahan format per #1) applied kat satu training type, confirm customer react ke method-deviation dan coaching report grade terhadap dia, kedua-dua mode (full_scenario + quick_drill).

**Rationale:** #1 adalah pembezaan paling penting sesi ni — tanpa pisah format vs content, field ni jadi berbahaya (redundant instruction stacking, bukan sekadar tak berguna). #2/#3's dua-tingkat+snapshot design terus sambung disiplin snapshot ADR-026 #9 yang dah established — tiada exception baharu dicipta untuk field ni. #4's dua titik suntik (bukan satu je) penting sebab client punya contoh sendiri tunjuk customer PUN kena react kepada method-deviation (bukan sekadar coach grade lepas fakta) — kalau cuma suntik ke coaching prompt, roleplay sendiri takkan terasa beza walau methodology wujud. #5's "tiada parsing" adalah keputusan sedar untuk elak over-engineering — founder eksplisit nak sistem yang leader boleh guna terus dari panel tanpa developer campur tangan setiap kali, jadi verbatim-injection (bukan structured-template-parsing) adalah trade-off yang betul untuk keperluan ni.

**Consequence:** `roleplay_training_types` dan `roleplay_scenarios` dapat kolum `evaluation_method` (nullable text) masing-masing; `roleplay_sessions` dapat kolum sama, resolved+snapshot masa session dicipta (bukan live-read). `RoleplaySessionController::store()`/`restart()` dapat resolution logic (#3). `buildSystemPrompt()`/`generateRoundFeedback()`/`coaching.ts` dapat conditional prompt block baharu, applies dua-dua mode. Frontend: textarea + template helper di Training Type form dan Scenario form. **Tiada** perubahan `OrganizationScope`/tenant-isolation, **tiada** perubahan `UsageService`/quota, **tiada** endpoint baharu. Backward-compatible sepenuhnya — scenario/training-type sedia ada (`evaluation_method` semua `null`) tak berubah kelakuan. Build order 0-3 di atas jadi authoritative slice sequence — ikut, jangan re-derive.

---

## ADR-035: Phase 8 (Settings, BYOK real key-routing, AI Knowledge Builder, Audit-log viewer) — skop dikunci

**Status:** Accepted — **dibina + verified (2026-08-08, Phase 8 lengkap + live browser QA)**. Status line dikemaskini 2026-08-16 (konvensyen status-line back-fill baharu, lihat `docs/progress.md`; keputusan dalam ADR ni tak berubah). Sesi grilling pra-kod 2026-08-08, dipicu founder secara eksplisit nak "firm" habiskan 9-phase MVP asal sebelum sebarang adjustment baharu (lihat ADR-009 — keputusan asal untuk bina sequential, bukan prototype-first, masih dipegang). Empat fork keputusan sebenar diajukan kepada founder secara berasingan (`AskUserQuestion`); selebihnya dikunci ikut precedent pattern sedia ada dalam codebase tanpa perlu tanya semula.

**Nota koreksi, sesi sama (selepas build siap):** Announcements (NOTI-4) asalnya masuk skop ADR ni (keputusan #4 asal, table `announcements` + fan-out + UI) — dibina penuh, verified end-to-end, kemudian **dicabut sepenuhnya** atas permintaan eksplisit founder ("satu feature yang setakat ni tidak perlu, saya terlepas pandang") sebelum commit. Bulk mark-read (NOTI-5, `PUT /api/notifications/read-all`) **dikekalkan** — keputusan berasingan dari Announcements, tetap berguna walau tanpa announcement untuk di-mark-read. Keputusan #4 asal (Announcements) dibuang dari senarai di bawah, bukan dipadam sunyi — direkodkan di sini supaya jelas ia pernah dikunci+dibina, bukan terlepas pandang semasa grilling.

**Decision:**

1. **BYOK (ADR-007) — real per-request key-routing, bukan honor-system quota-bypass sahaja.** Founder pilih opsyen lebih dalam (bukan cadangan default yang lebih murah). `organizations` dapat `llm_mode` (enum `platform`/`byok`, default `platform` — letak sini bukan `system_settings`, sebab `UsageService::isBypassed()` [ADR-032] **dah** baca `organizations.llm_mode` sejak ditulis, walaupun kolum tu belum wujud lagi masa tu) + **DUA** kolum key berasingan, kedua-dua `encrypted` cast Eloquent (AES via `APP_KEY`, sama seperti ADR-007 asal cadangkan): `byok_deepseek_api_key_encrypted` (cover chat/coaching-report/knowledge-builder/ingestion-suggest — semua yang guna `completionModel()`) dan `byok_openai_api_key_encrypted` (cover **dua-dua** embedding [`OpenAiEmbeddingService`] DAN roleplay GPT-4o [`roleplayCompletionModel()`]) — **satu** key OpenAI sahaja untuk org, bukan dua macam platform punya `OPENAI_API_KEY`/`OPENAI_ROLEPLAY_API_KEY` yang sengaja dipisah (ADR-027) semata untuk cost-tracking dalaman platform; pemisahan tu tak relevan untuk akaun sendiri org. Toggle ke `byok` disekat validation-level — tak boleh set `llm_mode=byok` tanpa kedua-dua key non-blank *dalam request sama atau sudah tersimpan* — **fail closed**, bukan fallback senyap ke platform key kalau key hilang/kosong masa call-time (berbeza dengan gatekeeper/usage-metering punya fail-open philosophy — di sini organisasi yang dah declare "saya bayar sendiri" tak patut still diam-diam kena bill platform).
2. **Laluan key sampai ke titik panggilan sebenar.** `src/lib/ai/provider.ts`'s `completionModel()`/`roleplayCompletionModel()` (fail ni dah eksplisit tulis komen sejak awal: *"Phase 8 adding per-organization BYOK routing, only ever touches this file"* — precedent dikunci sebelum Phase 8 pun bermula) terima parameter `apiKey?: string` optional — bila diberi, `createDeepSeek`/`createOpenAI` baharu dicipta per-call guna key tu; bila tiada, fallback ke module-level client platform sedia ada, tiada regresi. Laravel dapat endpoint baharu `GET /api/llm-credentials` (agent+leader accessible — agent yang trigger chat/roleplay turn, bukan setakat leader) pulangkan `{llm_mode, deepseek_api_key, openai_api_key}` (decrypted, `null` bila `platform`) — **hanya** dipanggil server-ke-server dari Next.js (`backendFetch.ts`, sama pattern ADR-022 #2 punya cookie-forwarding), **tak pernah** terdedah ke browser. Setiap titik panggilan Next.js (`completion.ts` chat, `roleplay/completion.ts` turn+opening+round-feedback, `coaching.ts` dua cabang, `ingestionSuggestion.ts`) fetch credentials sekali di awal request, hantar terus ke `completionModel()`/`roleplayCompletionModel()`. `OpenAiEmbeddingService::embed()` (Laravel) dapat parameter `?Organization $organization = null` — baca `$organization->byok_openai_api_key_encrypted` bila `llm_mode=byok`, else `config('services.openai.key')` macam sekarang — empat call-site (`RetrievalController`, `KnowledgeChunkingService`, `UnansweredQuestionController`, `SeedDemoPresentation`) hantar org context yang mereka semua dah ada.
3. **Settings — `system_settings` sambung pattern "null = platform default" sedia ada, bukan reka pattern baharu.** Tiga kolum nullable baharu: `welcome_message`, `fallback_message`, `enabled_languages` (json array, cth `["ms","en"]`). `fallback_message` gantikan `frontend/src/lib/chat/completion.ts`'s hardcoded `INSUFFICIENT_KNOWLEDGE_REPLY` constant bila diset (dipetik agent bila retrieval `sufficient=false`) — pemetaan paling tepat untuk AUDIT-4's "fallback message" sebab itu satu-satunya "fallback text" sedia ada dalam sistem buat masa ni. `welcome_message` dipaparkan di header Agent Home Dashboard (`AgentHomeDashboard.tsx`, Phase 7). `enabled_languages` **informational sahaja untuk MVP ni** — CHAT-2/3 dah handle BM/EN/campuran tanpa restriction functional; tiada enforcement dibina, cuma disimpan+dipapar (consequence direkodkan eksplisit, bukan oversight).
4. **AI Knowledge Builder (BUILD-1..9) — reuse struktur sedia ada seagresif mungkin, elak cipta pipeline penciptaan-knowledge kedua yang berlainan bentuk dari Phase 2/3/5 punya.** `conversations` dapat kolum `mode` (enum `knowledge_assistant`/`knowledge_builder`, default `knowledge_assistant` — zero regresi Phase 4 punya conversations sedia ada). Leader-only halaman `/leader/knowledge-builder` — chat bebas (assistant tanya clarifying question, `generateText()` mudah, **tiada** gatekeeper — sama rationale ADR-026 #3's roleplay: ini leader mengajar, bukan agent bertanya, gatekeeper untuk kes lain). Bila leader klik **"Generate Draft"** (eksplisit, bukan auto — keputusan `AskUserQuestion` #2) — satu `generateObject` call (transkrip chat + senarai category/product org, sama resolusi nama→ID macam `ingestionSuggestion.ts` sedia ada) hasilkan struktur draft penuh (title/approved_content/category/product/language/tags/question_variations/customer_response_example), **terus** `POST` ke `KnowledgeItemController::store()` sedia ada (`creation_method=ai_knowledge_builder` — value ni **dah** wujud dalam enum sejak ADR-015, tak perlu migration untuk field tu) — leader mendarat di halaman edit Phase 2 punya (`EditKnowledgeItemClient.tsx`) yang **dah** ada seluruh lifecycle (edit/publish/version-history/preview) tanpa satu baris kod baharu di situ. "Leader notes" (BUILD-4) diselesaikan bukan dengan kolum teks baharu tapi `knowledge_versions.source_conversation_id` (nullable FK → `conversations`, `nullOnDelete` — **pattern sama** `source_document_id` [Phase 3, ADR-022 DOC-7] tepat-tepat) — transkrip chat *itu sendiri* jadi "notes", dipautkan balik dari halaman edit, bukan diduplikasi ke field lain. BUILD-6 (regenerate satu seksyen) — satu butang "Regenerate with AI" kecil per-field pada halaman edit sedia ada (bukan skrin/table baharu), panggil satu route Next.js kecil (`generateObject` dengan draft semasa + field yang nak regenerate sahaja sebagai context, pulangkan satu nilai field).
5. **Audit-log viewer (AUDIT-8) — masuk skop Phase 8 (founder pilih "masuk" bila ditanya).** Data `audit_logs` dah capture sejak Phase 2 (`AuditLogService`); halaman baharu `/leader/audit-log` + `AuditLogController::index` (filter user/action/entity/date, paginate) — **read-only surface**, tiada schema baharu.
6. **Bulk mark-read (NOTI-5)** — satu endpoint baharu `PUT /api/notifications/read-all` di `NotificationController` sedia ada, tiada schema baharu. Dikekalkan walaupun Announcements (NOTI-4, keputusan #4 asal) dicabut — dua keperluan berasingan, bulk mark-read tetap berguna untuk notification sedia ada (unanswered-question/usage-alert/dll).
7. **"Sweep hardcoded strings into configuration" — eksplisit BUKAN task berasingan (founder pilih "anggap dah cukup" bila ditanya).** `welcome_message`/`fallback_message` (#3) sambung pattern null-default sedia ada; tiada dedicated audit dijalankan atas string lain (canned gatekeeper reply, `QUOTA_EXCEEDED_REPLY`, dll) — kekal hardcoded, direkodkan sebagai keputusan sedar untuk elak scope creep, bukan gap yang terlepas pandang.

**Build order** (0-5, ikut precedent setiap ADR lain — follow, jangan re-derive; slice 3 asal [Announcements] dicabut lepas siap, lihat nota koreksi di atas):
0. Schema — `organizations` (`llm_mode` + 2 kolum key encrypted), `system_settings` (`welcome_message`/`fallback_message`/`enabled_languages`), `conversations.mode`, `knowledge_versions.source_conversation_id`. Org-isolation + default-value tests untuk semua.
1. Settings backend+frontend — `/leader/settings` (leader-only), `display_name` (sedia ada) + BYOK toggle+dua key (dengan validation #1) + tiga field `system_settings` (#3).
2. BYOK real routing (#2) — endpoint `GET /api/llm-credentials`, `provider.ts` param, setiap titik panggilan Next.js dikemaskini, `OpenAiEmbeddingService` org-aware, empat call-site Laravel dikemaskini.
3. AI Knowledge Builder (#4) — backend (`conversations.mode`, orkestrasi draft-generation reuse `store()`, `source_conversation_id`), frontend (halaman chat + butang Generate Draft + Regenerate-per-field pada halaman edit sedia ada). (Bulk mark-read, #6, dibina serentak dalam slice ni juga — kecil, tiada schema.)
4. Audit-log viewer (#5).
5. Verify — real browser end-to-end merentasi semua bahagian di atas, kemaskini `docs/progress.md`.

**Rationale:** #1's keputusan founder (real key-routing, bukan opsyen lebih murah yang disyorkan) sengaja **tidak** dipertikai selepas dipilih — sama seperti ADR-033 #7's pool-sama, ini trade-off business/scope yang founder pilih dengan mata terbuka lepas dua opsyen didedah jelas, bukan keputusan teknikal semata untuk dinilai semula. #2's reuse `provider.ts`'s sedia-tersedia swap-point (komennya secara literal sebut Phase 8 BYOK sejak fail tu ditulis) mengelakkan reka pattern baharu untuk masalah yang codebase **dah** rancang tempatnya. #4's disiplin "reuse seagresif mungkin" terus sambung tema berulang merentasi setiap ADR sejak ADR-033/034 (pisah struktur baharu jarang justify bila overlap data-shape besar) — hasil konkrit: Knowledge Builder cuma perlu SATU laluan penciptaan baharu (chat→generate→store), bukan lifecycle/edit/publish/version-history kedua yang berasingan dari Phase 2. #5/#7 kedua-duanya keputusan founder terus (`AskUserQuestion`) — direkodkan verbatim, bukan dinilai semula di sini. Announcements (#4 asal) turut keputusan founder terus, tapi selepas dibina — reversal jenis ni tak ditolak, direkodkan telus dalam nota koreksi di atas.

**Consequence:** `organizations` dapat `llm_mode`+2 kolum key encrypted. `system_settings` dapat 3 kolum baharu. `conversations` dapat `mode`. `knowledge_versions` dapat `source_conversation_id`. Endpoint baharu: `GET /api/llm-credentials`, `PUT /api/notifications/read-all`, `AuditLogController::index`. `provider.ts`'s dua fungsi dapat parameter `apiKey?`. `OpenAiEmbeddingService::embed()` dapat parameter `?Organization`. Frontend: `/leader/settings`, `/leader/knowledge-builder`, `/leader/audit-log`, "Regenerate with AI" pada `EditKnowledgeItemClient.tsx` sedia ada. **Tiada** table `announcements` (dibina lepas tu dicabut — lihat nota koreksi). **Tiada** perubahan `OrganizationScope`/tenant-isolation. **Tiada** perubahan skema `roleplay_*`/ADR-032/033/034 punya kerja. Backward-compatible sepenuhnya — setiap kolum baharu nullable/berdefault, org sedia ada (`llm_mode=platform`, `mode=knowledge_assistant`, dll) tak berubah kelakuan. Build order 0-5 di atas jadi authoritative slice sequence — ikut, jangan re-derive.

---

## ADR-036: Retrieval ordering bug fix + Knowledge Library filter simplification — **dibina + verified**

**Status:** Accepted — **dibina + verified (2026-08-07, semua 5 slice, live browser QA)**. Status line dikemaskini 2026-08-16 (konvensyen status-line back-fill baharu, lihat `docs/progress.md`; Decision/Rationale/Consequence di bawah tak berubah). Konteks design-lock asal: punca founder cuba live test soalan sebenar ("fwd majestic") kat `leader@nakhoda.test` selepas ADR-035 selesai, dapat jawapan "insufficient" walaupun content dah published. Debug langsung (Log-based, bukan tekaan) jumpa punca sebenar — bukan sekadar threshold uncalibrated (isu lama yang dah direkod), tapi satu **bug ordering yang lebih serius**. Perbualan susulan pasal kenapa Knowledge Library ada begitu banyak field/filter (category/product/content_type) berkembang jadi keputusan simplifikasi turut-serta. Sesi ni bukan `AskUserQuestion` berstruktur — perbualan chat terus jadi grilling, sama pattern ADR-034.

**Decision:**

1. **Bug ordering retrieval (fix keutamaan tertinggi, kecil, tiada schema).** `RetrievalController::retrieve()`'s query pgvector semasa buat `ORDER BY (content_type='product_fact' ? 0 : 1), distance` — ni bermakna **SEBARANG** chunk `product_fact` (tak kira relevan ke tak) sentiasa menang top-5/top-1 berbanding chunk `general`/`sales_guidance` yang jauh lagi relevan (similarity lagi tinggi). Dibuktikan langsung via `tinker`+`Log::info` real: soalan "fwd majestic" — chunk FWD Majestic+ sebenar (`content_type=general`) score **0.589**, tapi 5 chunk yang betul-betul dipulangkan semua `product_fact` produk **lain**, score serendah **0.33-0.38** — punca `sufficient=false` biarpun threshold diturunkan ke 0.5. Ni salah tafsir KNOW-12 ("bila product fact bercanggah dengan sales guidance, utamakan product fact") — asal maksud dia priority/tie-break bila dua chunk sama-sama relevan bercanggah maklumat, bukan override total relevance ranking. **Fix**: pisah dua concern — (a) pilih top-N/topSimilarity untuk sufficiency-gate berdasarkan `distance` SAHAJA (relevance tulen, tiada content_type bias), (b) lepas top-N dipilih, baru re-sort SENARAI YANG SAMA tu untuk paparan/prompt LLM supaya `product_fact` muncul dulu — kedua-dua langkah tetap wujud, tapi urutan dibalik: relevance pilih dulu, content_type susun kemudian, bukan sebaliknya.
2. **Buang scope selector agent-facing (CHAT-4) dari Knowledge Assistant UI.** Founder eksplisit: CHAT-4 (Mandatory PRD) boleh diubah — ni bukan buang keupayaan produk-scoping dari sistem, tapi buang **beban keputusan dari agent** setiap kali chat (ADR-034/033's "reduce agent friction" tema sambung). `/chat`'s dropdown "All Knowledge/General/Product X" dibuang; Knowledge Assistant retrieval sentiasa scope='all' (cari merentasi seluruh knowledge org tanpa agent pilih). **Roleplay grounding (ROLE-6) TAK terjejas** — `session.product_id` snapshot leader-set semasa cipta scenario, automatik, bukan agent punya filter manual, jadi kekal macam sekarang.
3. **`content_type` — tukar dari enum 3-nilai (`product_fact`/`sales_guidance`/`general`) kepada satu boolean `is_official_fact`.** Leader authoring (manual create, Knowledge Builder, ingestion-suggest) senang faham "ini fakta rasmi produk?" ya/tak berbanding tiga label semantik kabur. Migration: kolum baharu `is_official_fact` (boolean, default `false`), backfill data sedia ada (`product_fact`→`true`, selebihnya→`false`), kolum `content_type` lama dibuang selepas migrate — **ADR-013 (yang cipta `content_type` asal) disupersede oleh ADR ni untuk bahagian ni**, ADR-013 sendiri kekal tak diubah (append-only). Setiap tempat `content_type` dirujuk kena dikemaskini: `KnowledgeChunkingService` (kolum chunk), prompt-building (`completion.ts`/`roleplay/completion.ts`'s `[${chunk.content_type}]` tag → `[FAKTA RASMI]`/tiada tag), `RetrievalController`'s ordering (#1 di atas, guna `is_official_fact` bukan `content_type='product_fact'`), `ingestionSuggestion.ts`/`knowledgeBuilder.ts`'s zod schema (enum 3-nilai → boolean), `KnowledgeItemForm.tsx` (dropdown Select → checkbox).
4. **`category_id` — KEKAL dalam schema, TAPI leader tak payah pilih manual setiap kali.** Extend keupayaan AI-suggest yang **dah wujud** (ingestion-suggest, Knowledge Builder) ke laluan "Add Knowledge" manual juga — leader taip title+content, klik satu butang "Suggest category" (guna senarai category sedia ada org, sama `resolveByName()` pattern), leader confirm/tolak sahaja. Field sendiri tak dibuang (masih berguna untuk Knowledge Library punya UI browse/filter, dan ADR-030's cross-org sharing struktur), cuma laluan "leader kena fikir & pilih dari dropdown panjang" yang dibuang.
5. **`product_id` — KEKAL sepenuhnya, TIADA perubahan.** Founder eksplisit setuju field ni bukan "filter yang menyusahkan" — dia data pasif leader tag sekali semasa authoring, digunakan sistem di belakang tabir (retrieval boleh guna untuk elak cross-product mix-up, walaupun belum ada logic eksplisit guna dia lagi selain scope-selector yang baru dibuang #2) — tiada beban berulang pada agent. Tiada migration/kod berkaitan field ni dalam ADR ni.

**Build order** (belum dibina — untuk sesi lain, ikut urutan ni bila mula):
0. Fix #1 (ordering bug) — kecil, tiada schema, kesan tertinggi (betulkan bug live yang founder baru jumpa). **Buat ni DULU, berasingan dari #2-4**, sebab ia satu correctness bug, bukan simplifikasi UX — patut masuk secepat mungkin tak kira bila #2-4 dibina.
1. #2 — buang CHAT-4 selector dari `KnowledgeAssistantChat.tsx` + default `completion.ts`'s retrieve call ke `scope: 'all'` selalu.
2. #3 — migration `is_official_fact`, backfill, kemaskini setiap call-site content_type disebut (senarai penuh di #3 atas).
3. #4 — butang "Suggest category" pada manual Add Knowledge form, reuse mesin AI-suggest sedia ada.
4. Verify — real browser end-to-end, terutama re-test soalan "fwd majestic" yang mulakan sesi ni, pastikan `sufficient=true` dengan jawapan betul kali ni.

**Rationale:** #1 dikunci berasingan dari #2-4 sebab natijah dia berbeza kelas — #1 ialah bug (jawapan salah walaupun data betul), #2-4 ialah pilihan UX/scope (trade-off kesederhanaan lawan fleksibiliti, founder pilih dengan mata terbuka lepas risiko didedah — sama pattern setiap keputusan founder-override lain dalam dokumen ni, contoh ADR-033 #7/#8). #2's "buang friction dari titik agent paling kerap berinteraksi" konsisten dengan prinsip "malas agent" founder sebut terus — pemilihan scope setiap chat message ialah kos kognitif berulang tinggi, manakala `product_id`/`category_id` sekadar authoring-time cost (sekali sahaja, per knowledge item, bukan per soalan). #3's boolean-bukan-enum ikut disiplin "senangkan authoring UI tanpa hilang fungsi keselamatan" — keupayaan priority KNOW-12 kekal, cuma representasi data lagi mudah faham.

**Consequence:** `RetrievalController::retrieve()`'s query restructure (tiada schema, logic sahaja). `knowledge_versions` kehilangan `content_type` (3-nilai), dapat `is_official_fact` (boolean) — migration + backfill data sedia ada. `/chat` UI kehilangan scope-selector dropdown. Setiap prompt-building call-site (2 tempat) dan setiap AI-schema call-site (2 tempat) kena dikemaskini serentak dengan #3 supaya tiada satu tempat tertinggal guna `content_type` lama. `category_id`/`product_id` schema **tiada perubahan langsung** — cuma UX di sekeliling dia (auto-suggest, scope-selector dibuang). **Belum ada kod ditulis untuk ADR ni** — build order 0-4 di atas jadi authoritative slice sequence bila sesi lain mula, jangan re-derive.

---

## ADR-037: Phase 9 (QA) — skop dikunci, ADR ringkas (senarai slice + kriteria pass/fail), plus keputusan baharu: language centralization

**Status:** Accepted — **dibina + verified (2026-08-07/08, Phase 9 semua 10 slice done, live browser QA)**. Status line dikemaskini 2026-08-16 (konvensyen status-line back-fill baharu, lihat `docs/progress.md`; Decision/Rationale/Consequence di bawah tak berubah). Konteks design-lock asal: sesi grilling `AskUserQuestion` penuh dengan founder, 2026-08-08, khusus untuk Phase 9 sebelum handover ke opencode untuk build. Berbeza dari ADR feature-phase lain (021-030, 032-036) — Phase 9 ialah audit/QA phase per PRD §15, bukan feature design, jadi founder eksplisit minta ceremony lebih ringan: senarai slice + kriteria pass/fail sahaja, bukan narrative penuh setiap keputusan. Satu pengecualian: **language centralization** (Slice 1) muncul time sesi ni sebagai keputusan produk baharu sebenar (bukan sekadar test), jadi didokumentasikan lebih penuh macam ADR biasa.

**Decision — 10 slice, urutan authoritative:**

**Slice 0 — ADR-036 build (blocking, wajib dulu).** Jalankan build order 0-4 ADR-036 penuh (fix ordering bug retrieval, buang CHAT-4 selector, `content_type`→`is_official_fact`, auto-suggest category) sebelum mana-mana slice lain Phase 9 bermula. Sebab: regression/reliability pass tak bermakna kalau jalan atas retrieval yang tahu-tahu salah order. **Pass:** re-test soalan "fwd majestic" (ADR-036's own trigger case) pulang `sufficient=true` dengan jawapan betul.

**Slice 1 — Language centralization (keputusan baharu).** Dua mekanisme sedia ada tapi tak selaras: roleplay (`session.language` → `languageInstruction()` helper, terbukti jalan sejak bug fix 2026-08-08) berbanding chat (`completion.ts:152`, soft "match agent's language style" — 100% LLM auto-detect, punca ketidakkonsistenan bahasa yang founder observe). Dua column schema sedia ada tapi tak berfungsi: `system_settings.enabled_languages` (json, "informational only for MVP — no functional gate" per migration `2026_08_08_160001`'s doc-comment sendiri) dan `users.language_preference` (ada UI di `TeamManager.tsx`, tak pernah dibaca kod manapun).

Keputusan:
1. **Satu sumber authoritative sahaja**: `system_settings.enabled_languages` (org-level, leader set kat Settings page). Tiada migration schema baharu — column json sedia ada dikekalkan, cuma UI checkbox (multi-select) ditukar jadi single-select (radio/dropdown), nilai disimpan sebagai array satu elemen (`["en"]` atau `["ms"]`) untuk kekal serasi dengan cast `array` sedia ada di `SystemSetting.php`.
2. **2 nilai sahaja**: English atau Bahasa Malaysia. **Tiada pilihan "auto/mixed"** — paksa satu, hapus ambiguity language-matching terus.
3. **Terpakai universal**: satu keputusan leader terpakai kat SEMUA agent dalam org DAN semua roleplay session/scenario dalam org tu — tiada per-agent override, tiada per-scenario override.
4. **Wiring**: `completion.ts` (chat) sambung ke helper `languageInstruction()` yang roleplay dah pakai (`frontend/src/lib/roleplay/language.ts`), baca nilai dari `enabled_languages` bukan dari `session.language`/auto-detect. `roleplay/completion.ts` dan `roleplay/coaching.ts` tukar sumber dari `session.language` ke `enabled_languages` yang sama.
5. **Buang terus** (bukan sekadar disable): `roleplay_scenarios.language` (column + UI picker masa cipta scenario) dan `users.language_preference` (column + UI di `TeamManager.tsx`) — migration drop kedua-dua column. **Verify dulu sebelum drop**: grep pastikan `roleplay_scenarios.language`/`users.language_preference` tak dirujuk di tempat lain (contoh laporan/filtering) selain language-instruction yang dah digantikan.

**Pass:** set org ke "English" → satu mesej chat customer BM dan satu roleplay session (scenario mana-mana) kedua-dua jawab dalam English. Set ke "Bahasa Malaysia" → kedua-dua jawab BM, tak kira input bahasa apa. `roleplay_scenarios.language`/`users.language_preference` punya UI dan column dah hilang, tiada rujukan tertinggal dalam kod (`grep` bersih).

**Slice 2 — RBAC matrix.** Automated test sweep — satu test file, loop setiap route x kedua-dua role (leader/agent), assert 403/200 betul. **Pass:** setiap endpoint dalam `routes/api.php` diliputi, semua assertion lulus, ditambah ke `php artisan test` punya suite kekal (bukan one-off script).

**Slice 3 — Org-isolation + sharing-boundary matrix.** Automated tests cover DUA boundary: (a) isolation asal (org A tak nampak org B punya data langsung untuk resource yang tak dikongsi), (b) ADR-030's sharing correctness (group member nampak `knowledge_items`/`products`/`knowledge_categories` **published sahaja**, draft kekal privat; `unanswered_questions`/`answer_feedback` kekal siloed strict walaupun dalam group sama). **Pass:** matrix liputi setiap resource yang disenaraikan ADR-030 (shared) dan sekurang-kurangnya `users`/`roleplay_sessions`/`messages`/`conversations`/`audit_logs` (tak dikongsi), semua assertion lulus.

**Slice 4 — Reliability/retry simulation.** Dua bahagian: (a) automated test force-fail `retryWithJitter` (mock network failure, semua 6 attempt gagal), verify `SweepStuckMessages` command betul flip `in_progress`→`sync_failed` selepas 5 minit; (b) satu manual real-kill — trigger completion sebenar, kill proses Next.js dev dalam retry window (~63s), verify sweep job (jadual `everyFiveMinutes`) tangkap dan flip status betul dalam keadaan sebenar. **Pass:** (a) automated, boleh re-run; (b) sekali sahaja, browser+DB diperiksa terus lepas sweep command jalan.

**Slice 5 — Consolidated regression.** (a) `php artisan test` full suite jalan, semua lulus (baseline: 135+ di Phase 4, tambah semua test Phase 5-9 sejak itu). (b) Manual browser click-through golden path **setiap** phase 1-8 (login→knowledge CRUD→publish→chat→unanswered-question→roleplay→dashboard→settings/BYOK/knowledge-builder), fokus pada apa yang automated test tak liputi (UI-level, bukan endpoint-level). **Pass:** (a) 100% lulus; (b) tiada regression UI dijumpai, atau setiap yang dijumpai direkod+fixed sebelum Phase 9 ditutup.

**Slice 6 — Security pass.** Jalankan `/security-review` skill, scoped ke diff sejak baseline terkini (fokus realistik: Phase 8's BYOK/audit-log/Knowledge Builder — attack surface baharu yang ADR-031's audit asal, sebelum Phase 8 dibina, tak liputi). ADR-031's audit asal (SQL injection/XSS/CSRF/validation — 4/5 clean) kekal sah, tak perlu ulang. **Pass:** tiada finding severity tinggi/kritikal tak-diselesaikan; setiap finding direkod dengan outcome (fixed/skipped-dengan-sebab).

**Slice 7 — Performance pass.** Seeder data sintetik ikut skala andaian ADR-031 (10 organisasi, ~200 agent, beratus `knowledge_items`/chunks, beribu `messages`). `EXPLAIN ANALYZE` atas query kritikal: pgvector retrieval search, ADR-030's group-sharing visibility join, usage-quota `COUNT()` (ADR-029 #5). **Pass:** setiap query guna index yang betul (tiada sequential scan tak dijangka atas jadual besar), tiada query >1s pada skala seed ni.

**Slice 8 — Backup/restore drill.** Local `pg_dump` dev DB penuh → drop/recreate → `pg_restore` → verify data integriti (row count, spot-check beberapa jadual). Dokumen jadi runbook (`docs/` atau README ops) yang applicable terus bila DO Managed Postgres provision sebenar (command sama, cuma connection string berbeza). **Pass:** restore berjaya, data sepadan sebelum/lepas, runbook ditulis.

**Slice 9 — Accessibility spot-check.** Manual — keyboard navigation, kontras warna, label untuk screen-reader — pada 4 skrin sahaja: Knowledge Assistant chat, Knowledge Library (leader), Dashboard, Roleplay session. **Bukan** full WCAG audit setiap page, ikut wording PRD "spot-check". **Pass:** setiap 4 skrin boleh navigate penuh guna keyboard sahaja, kontras teks/background lulus semakan asas (bukan automated Lighthouse score threshold khusus), setiap interactive element ada label bermakna.

**Di luar skop Phase 9 (deferred ke deploy-time, bukan lupa):** ADR-031's item B/D/E (`$fillable` semua model, Sentry Laravel+Next.js, `Model::preventLazyLoading()`, index baharu, tukar session/cache/queue driver ke Redis) — audit dah locked (ADR-031), tapi build tunggu droplet provision sebenar, sebab founder eksplisit: deploy production ialah langkah TERAKHIR lepas seluruh MVP/feature siap, bukan sebahagian Phase 9.

**Rationale:** Slice 0 diasingkan sama pattern ADR-036 sendiri (#1 vs #2-4) — bug correctness mesti dulu, tak kira apa lagi jadual. Slice 1 (language) muncul dari perbualan "language test" PRD punya wording — bila disiasat, isu sebenar bukan "perlu test lagi", tapi "mekanisme yang betul dah wujud (roleplay) tapi tak centralized (chat tak guna, dua column dead)" — jadi ia keputusan wiring/cleanup, bukan feature besar, tapi cukup besar kesan produk untuk didokumentasikan penuh berbanding slice 2-9 yang audit tulen. Slice 2-9's urutan (RBAC/isolation dulu, performance/backup/accessibility kemudian) ikut PRD's standing note — org-isolation dan reliability ialah dua item paling kritikal untuk trust demo pilot, diletak awal supaya kalau masa terhad, dua ni yang siap dulu.

**Consequence:** `system_settings.enabled_languages`'s UI (`SettingsManager.tsx`) tukar dari checkbox multi-select ke single-select. `completion.ts`, `roleplay/completion.ts`, `roleplay/coaching.ts` kena kemaskini sumber language instruction. Migration baharu: drop `roleplay_scenarios.language` (dan `roleplay_sessions.language` snapshot column jika turut wujud — verify masa build) + drop `users.language_preference`, buang UI berkaitan di `RoleplayScenariosManager.tsx` dan `TeamManager.tsx`. Test suite Phase 1-9 bertambah besar (RBAC sweep + isolation/sharing matrix + reliability sim, semua kekal dalam suite lepas Phase 9 tutup, bukan one-off). Tiada perubahan pada ADR-031's status — kekal locked, belum dibina, dijadualkan semula bila deploy sebenar bermula. **Belum ada kod ditulis untuk ADR ni** — 10 slice di atas (0-9) jadi authoritative build order bila sesi lain (termasuk opencode) mula, jangan re-derive dari PRD §15 punya satu-baris wording sahaja.

---

## ADR-038: Hybrid Retrieval — LLM semantic re-ranker menggantikan similarity-threshold numeric gate

**Status:** Accepted — **dibina + verified (2026-08-08, LLM re-ranker built + verified, browser QA done)**. Status line dikemaskini 2026-08-16 (konvensyen status-line back-fill baharu, lihat `docs/progress.md`; keputusan dalam ADR ni tak berubah). Dikunci semasa sesi diskusi 2026-08-08, selepas benchmark 12-query retrieval terhadap 21-item FWD Takaful knowledge base (real OpenAI embeddings) mendedahkan tiga kelemahan threshold numerik: BM queries score rendah (embedding bias language), short queries kurang semantic signal ("fwd majestic" = 0.32), dan threshold statik tak fleksibel merentasi query type/bahasa. Dipicu founder question: "adakah cara kita guna embedding lebih bagus, atau beri AI kebebasan fahamkan dan cari di knowledge?" — jawapan: hybrid, embedding narrowing + LLM reasoning.

**Decision:**

1. **LLM semantic re-ranker menggantikan threshold numerik `retrieval_similarity_threshold`.** Flow baru: `/api/retrieve` sentiasa return top-5 chunks (pgvector, unchanged) → `completion.ts` panggil re-ranker (`generateObject`, structured output) → re-ranker tentukan chunk mana relevan → baru `streamText` guna chunk relevan sahaja. Kalau re-ranker kata insufficient, instant JSON + unanswered question (sama flow sekarang), tapi dengan `reasoning` dari re-ranker tentang apa yang missing.

2. **Re-ranker lives di Next.js** (ADR-004 — semua LLM completion dari Next.js). File baharu: `frontend/src/lib/chat/reRanker.ts`. Satu `generateObject` call (zod schema: `{sufficient, relevant_chunk_indices, reasoning}`) — bukan `streamText`, bukan route handler berasingan, cuma satu function call dari `completion.ts`'s `handleChatMessage`. System prompt suruh LLM baca 5 chunk + soalan, tentukan mana betul-betul relevan, be strict tentang wrong product / tangentially related topics.

3. **Model re-ranker: DeepSeek** (keputusan founder). Task simple — klasifikasi binari relevan/tidak — tak perlu reasoning tinggi, DeepSeek lebih dari cukup. Kos: ~300-500 input token + ~50-100 output token ≈ **$0.0003 per call**. Tambahan $0.05/hari untuk 50 agent × 10 soalan × 30% insufficient rate.

4. **`RetrievalController` stop compute `sufficient`.** Field `sufficient` dibuang dari response JSON — caller (Next.js) sendiri yang decide via re-ranker, bukan Laravel via threshold math. Gatekeeper layer 3 (pg_trgm exact match pada `question_variations`) kekal untouched — zero-cost short-circuit masih berlaku sebelum embedding dipanggil. Roleplay grounding (Phase 6, ROLE-6 — `roleplay/completion.ts` panggil `/api/retrieve`) tak terjejas — ia tak pernah baca `sufficient` field, cuma perlukan `chunks` array.

5. **Answer generation hanya guna chunk yang re-ranker pilih** — bukan semua 5. `buildSystemPrompt()` terima filtered chunk array. `message_sources` hanya attach source untuk chunk yang actually digunakan. Kalau re-ranker kata insufficient, `relevant_chunk_indices` kosong dan `reasoning` explain gap: contoh "No chunk mentions FWD Majestic — closest is Medical Care+ which is a different product."

6. **`unanswered_questions` dapat column baharu `missing_context` (nullable text).** Diisi re-ranker's `reasoning` bila insufficient. Dipapar di **kedua-dua** agent-facing `ResolvedQuestionView` (agent tahu "soalan saya tak dapat jawab sebab knowledge base tak cover produk ni") dan leader review screen (leader tahu exactly apa knowledge gap untuk diisi). Founder pilih papar kedua-dua belah — transparency.

7. **`retrieval_similarity_threshold` column + `system_settings` field TIDAK disentuh.** Column kekal dalam schema (untuk rollback safety), tapi tak dibaca oleh mana-mana code path lagi. Drop dalam cleanup migration berasingan kemudian — bukan sebahagian ADR ni. Founder pilih "biar dulu".

**Build order** (3 slice, ikut precedent setiap ADR lain — follow, jangan re-derive):

0. **Backend** — migration `unanswered_questions.missing_context` (nullable text). `RetrievalController::retrieve()` buang `$sufficient` computation + `$threshold` read — sentiasa return `chunks` array penuh (top-5) dengan `similarity_score` metadata, cuma `sufficient` field dikeluarkan dari response. Gatekeeper layer 3 untouched. Tests: verify response shape baru (chunks sentiasa ada bila retrieval berjaya), verify roleplay grounding `/api/retrieve` call still works.

1. **Re-ranker + wiring** — `frontend/src/lib/chat/reRanker.ts` (`generateObject` + zod schema + system prompt). `completion.ts`'s `handleChatMessage`: selepas `/api/retrieve` return, panggil re-ranker; kalau sufficient, terus ke `streamText` dengan chunk terpilih sahaja; kalau insufficient, instant JSON + `after()` cipta unanswered question dengan `missing_context`. `buildSystemPrompt()` terima filtered chunk array. `message_sources` hanya attach chunk indices dari re-ranker. `completion.ts`'s `INSUFFICIENT_KNOWLEDGE_REPLY` kekal (agent-facing message), tapi unanswered question record dapat context tambahan.

2. **Verify** — full backend test suite. Real browser end-to-end: test BM query yang sebelum ni gagal (score bawah 0.65), confirm sekarang lulus bila LLM judge relevan; test "fwd majestic" → confirm dapat insufficient dengan reasoning berguna ("no chunk about FWD Majestic"); test "rendang"/unrelated → confirm masih insufficient. `tsc --noEmit` + `npm run lint` clean. Kemaskini `docs/progress.md`. *(Built 2026-08-08 — backend suite 540/540, re-ranker verified against real DeepSeek via scratch script, full browser click-through pending. See `docs/progress.md`'s ADR-038 section.)*

**Rationale:** #1's hybrid approach selesai tiga kelemahan threshold numerik secara fundamental — bukan tweak parameter (turunkan threshold lagi), tapi tukar paradigma gate dari "math comparison" ke "semantic reasoning". LLM boleh faham BM native, boleh infer "fwd majestic" adalah nama produk walaupun 2 patah perkataan, dan boleh explain KENAPA insufficient (bukan sekadar "score bawah cut-off"). #2's "re-ranker in Next.js, not Laravel" ikut ADR-004 strictly — semua LLM completion dari Next.js, termasuk re-ranking. #3's DeepSeek untuk re-ranker ikut prinsip "jangan tambah provider ketiga" yang founder dah establish (ADR-027 pilih GPT-4o untuk roleplay instead of Anthropic explicitly untuk kurangkan bilangan provider). #4's decision untuk stop compute `sufficient` di Laravel (bukan sekadar ignore) sengaja — elak dua punca kebenaran untuk satu keputusan yang sama (Laravel kata sufficient=true tapi LLM kata insufficient, atau sebaliknya). #7's "jangan drop column dulu" ikut prinsip defensive — senang rollback ke old behavior kalau re-ranker approach ada isu critical dalam real-world testing.

**Consequence:** `unanswered_questions` dapat column `missing_context` (nullable text). `RetrievalController::retrieve()` response shape berubah — `sufficient` field hilang, `chunks` sentiasa populated bila ada hasil pgvector. `completion.ts`'s `handleChatMessage` dapat call re-ranker antara retrieval dan answer generation; outcome 4 (insufficient) berubah dari "instant JSON, zero LLM cost" ke "instant JSON, satu `generateObject` re-ranker call". `buildSystemPrompt()` signature berubah — terima filtered chunks, bukan all-5. Frontend `ResolvedQuestionView.tsx` dapat papar `missing_context`. **Tiada** perubahan pada gatekeeper layers 1-3, **tiada** perubahan pada roleplay grounding, **tiada** perubahan pada `system_settings` table/Settings UI. Backward-compatible sepenuhnya untuk roleplay — `/api/retrieve` response masih ada `chunks` array dengan shape sama, cuma `sufficient` field optional yang roleplay tak pernah baca. Build order 0-2 di atas jadi authoritative slice sequence — ikut, jangan re-derive.

---

## ADR-039: Sales Role-play — "Quick Drill" diganti "On-the-Spot Coach", methodology jadi embedded default global, training type jadi optional

**Status:** Accepted — **dibina + verified (2026-08-08, On-the-Spot Coach shipped + live browser QA)**. Status line dikemaskini 2026-08-16 (konvensyen status-line back-fill baharu, lihat `docs/progress.md`; keputusan dalam ADR ni tak berubah). Dikunci selepas sesi grilling berfasa (chat-based, bukan `AskUserQuestion` berstruktur) 2026-08-08, dipicu feedback client FWD Takaful semasa presentation. Client kagum dengan prompt ChatGPT yang mereka bina sendiri (consultative-selling methodology + roleplay coach) dan mahu keupayaan yang sama dalam Nakhoda. Menyebelahi keputusan ADR-033 (Quick Drill) dan ADR-034 (evaluation_method) — supersede dua-dua.

### Konteks

Client FWD Takaful menghantar ejen ke sekolah untuk bantu cikgu restructure hutang sambil jual insurans. Keperluan sebenar yang dinyatakan: **selepas sesi sebenar dengan cikgu** (agent pergi tandas/keluar sekejap), ejen nak tanya LLM "jawapan mana yang lebih baik untuk close customer" terhadap situasi yang berlaku — **bantuan hidup, bukan latihan**. Ini berbeza dari Quick Drill (ADR-033, roleplay pendek 5-round) yang masih "berlatih lawan customer simulated". Tiga isu dikenal pasti semasa grilling:
1. Quick Drill adalah **latihan**, bukan bantuan — struktur AI-customer + 5-round + per-round tip tidak padan dengan keperluan "beri saya jawapan yang lebih baik untuk situasi sebenar saya".
2. Methodology `evaluation_method` (ADR-034, 3 kolum + injection di training type/scenario/session) menjadi berlebihan — client mahu methodology **sentiasa** digunakan, bukan konfigurasi per-org yang leader kena isi.
3. Terlalu banyak field/filter yang agent/leader kena isi — friction menolak penggunaan.

### Decision

1. **Mode `quick_drill` diganti `on_the_spot`** (bukan mode ketiga — Quick Drill dibuang sepenuhnya). On-the-Spot = perbualan coaching langsung di mana AI jadi **coach** (bukan customer), berbeza dari ROLE-5's "AI selalu customer" yang kekal untuk full_scenario. Satu klik mula — tiada pilihan scenario, tiada form.
2. **Flow On-the-Spot**: coach buka dengan "Apa masalah/situasi awak yang boleh saya bantu? Terangkan, saya cuba bantu." → agent terangkan situasi (opsional + jawapan yang dia dah bagi ke cikgu) → coach fahamkan dulu (clarify kalau kabur; kalau jawapan agent tak diberikan, tanya "apa jawapan awak bagi?") → coach bagi 2-3 cadangan konkrit siap-guna, grounded pada approved knowledge + ikut methodology.
3. **Model: GPT-4o** (`roleplayCompletionModel()`, `OPENAI_ROLEPLAY_API_KEY` sedia ada ADR-027) — model yang client kagum. Bukan DeepSeek. Coaching report kekal DeepSeek.
4. **Methodology jadi embedded default global** — constant `DEFAULT_SALES_METHODOLOGY` dalam `frontend/src/lib/roleplay/methodology.ts` (versi dilaras dari methodology client, ~175 patah perkataan, imperative, tiada arahan format — format/round/skor/bahasa dikawal Nakhoda). Disuntik ke **3 titik**: (a) prompt on-the-spot coach, (b) full-scenario `buildSystemPrompt()` — customer react bila ejen langgar method, (c) coaching report `coaching.ts` — jadi rubric grading. **Menggantikan** mekanik `evaluation_method` ADR-034 sepenuhnya.
5. **`evaluation_method` dibuang** (3 kolum: `roleplay_training_types`, `roleplay_scenarios`, `roleplay_sessions`) + conditional block injection di `completion.ts`/`coaching.ts`/`generateRoundFeedback`. `generateRoundFeedback` sendiri mati bersama Quick Drill.
6. **`roleplay_messages.round_feedback` dibuang** (redundant selepas Quick Drill mati). `roleplay_messages.role` tambah nilai `coach`.
7. **Training type jadi OPTIONAL** (ADR-026 #6's `roleplay_scenarios.training_type_id` → nullable). Dropdown kekal dalam form Add/Edit Scenario tapi tak wajib — kosong = "—" dalam table/history. Kategori (Objection Handling, Cold Approach, dll) masih boleh guna; friction minimum. On-the-Spot tiada kaitan training type langsung.
8. **Snapshot columns nullable** (`scenario_title`, `training_type_name`, `customer_personality`, `difficulty`, `situation_brief`) — on-the-spot tiada scenario, nilai null. Full_scenario tetap isi macam biasa.
9. **Tiada coaching report** untuk on-the-spot (transkrip = hasil; end manual). `storeCoachingReport()` kekal untuk full_scenario sahaja.
10. **Turn cap + rate limit per-agent** (server-side, tiada UI friction): on-the-spot dihad 15 turn agent/sesi (derived `COUNT()`, 422 bila capai — end manual, bukan auto-end); `POST .../messages` kena rate limit 10 turn/minit/agent (Laravel `RateLimiter`, 429). Sebab: satu GPT-4o key dikongsi seluruh platform; quota bulanan (1 unit/sesi) bukan gate masa-nyata.
11. **Kapasiti GPT-4o: satu key + tier upgrade** — bukan multi-key rotation. Fakta teknikal: OpenAI rate limit ikut organisation/project, BUKAN per-key; berapa banyak key pun dalam account sama kongsi bucket yang sama. Multi-project berasingan satu-satunya cara failover sebenar, ditolak atas complexity (provider.ts rotation + retry pada 429) tanpa bukti keperluan. Tier upgrade adalah penyelesaian betul.
12. **Quota**: on-the-spot = 1 unit `monthly_roleplay_quota`, pool sama (pattern ADR-033 #7 dikekalkan, `UsageService` COUNT tak berubah).
13. **Voice transcription ditangguh** — keperluan infra (rakaman MediaRecorder, STT provider, R2 storage, async job) + isu consent untuk rakam customer sebenar. ADR future berasingan.

### Rationale

- #1/#2/#3: Keperluan client adalah **bantuan hidup**, bukan latihan. Quick Drill berulang masalah yang ADR-033 cuba selesaikan — masih roleplay. On-the-Spot sebagai coach-conversation adalah satu-satunya bentuk yang betul-betul padan ("lepas sesi, taip situasi, dapat cadangan").
- #4/#5: Methodology `evaluation_method` bawa beban konfigurasi (3 kolum, inherit/override, prompt template) tanpa nilai berbeza untuk MVP — client mahu method FWD **sentiasa** jadi asas. Satu constant global lebih mudah dilaras dan zero config, selari prinsip "automate, kurangkan friction" founder. Risiko didedah eksplisit: non-FWD org (multi-vertical, ADR-008) dapat method FWD juga — diterima sebagai keputusan MVP, senang naik taraf ke org-level setting kemudian.
- #10/#11: Koncurrency untuk "berpuluh-ratus agent" — bottleneck sebenar ialah satu GPT-4o key (rate limit per-org, bukan per-key). Turn cap + rate limit per-agent ratakan beban automatik; tier upgrade naikkan kapasiti sebenar. Kedua-dua server-side, tidak menambah friction UI.

### Consequence

**Backend:**
- Migration 1: `roleplay_sessions.mode` enum `quick_drill` → `on_the_spot` (Postgres `ALTER TYPE`, sqlite driver-guard); `roleplay_messages.role` tambah `coach`; drop `round_feedback`.
- Migration 2: drop 3 kolum `evaluation_method`; jadikan 5 snapshot columns nullable; `roleplay_scenarios.training_type_id` → nullable.
- `RoleplaySessionController::store()`: terima `mode=on_the_spot` tanpa scenario (tiada random pick, snapshot null); buang resolution evaluation_method.
- `storeMessage()`: allow `role=coach`; buang 5-round cap + auto-end quick_drill; tambah turn-cap on_the_spot (15) + rate limiter (10/minit/agent).
- `RoleplayScenarioController`/`RoleplayTrainingTypeController`: buang validation/fill `evaluation_method`; buang required `training_type_id`.
- Models: buang `evaluation_method` dari `#[Fillable]`.
- Tests: schema (enum/nullable/drop), store mode-aware, turn cap, rate limit, org-isolation, `role=coach`, training-type optional.

**Frontend:**
- `methodology.ts` baharu: `DEFAULT_SALES_METHODOLOGY`.
- `completion.ts`: `buildOnTheSpotCoachPrompt()` + `handleOnTheSpotTurn()` + `generateOnTheSpotOpening()` (GPT-4o, embed methodology + grounding + org language); full-scenario `buildSystemPrompt()` ganti block evaluation_method dengan `DEFAULT_SALES_METHODOLOGY`; buang `generateRoundFeedback`.
- `coaching.ts`: buang `methodologyRubric` + cabang quick_drill; embed `DEFAULT_SALES_METHODOLOGY`.
- `RoleplaySessionChat.tsx`: mode-aware coach bubble (bukan customer), tiada round badge/tip, End tanpa report.
- `RoleplayScenariosManager.tsx`: butang "On-the-Spot" (ganti "Quick Drill"); form training-type optional.
- `RoleplayTrainingTypesManager.tsx`: buang textarea methodology + prompt template.
- `RoleplayHistoryManager.tsx`: filter/badge "On-the-Spot".
- `api.ts`: `createOnTheSpotSession()`, types update.

**Docs:** supersede ADR-033 + ADR-034, update `progress.md`.

**Build order (ADR-018 vertical-slice):**
0. Schema migration (mode rename, role coach, drop round_feedback/evaluation_method, nullable columns) + tests
1. Backend store/storeMessage mode-aware + turn cap + rate limit + tests
2. Frontend methodology.ts + on-the-spot prompts (completion.ts) + routes
3. Frontend UI (session chat mode-aware, scenarios button, history badge, form cleanup)
4. Full-scenario methodology embed + coaching.ts cleanup
5. Docs + verify

---

## ADR-040: Voice Recording & Transcription — Groq Whisper untuk universal voice-to-text + "Analyze a Recording" (On-the-Spot Coach)

**Status:** Accepted — dikunci selepas sesi grilling berfasa (chat-based, `AskUserQuestion`-style tapi manual) 2026-08-08, memenuhi ADR-039 #13's deferral eksplisit ("Voice transcription ditangguh... ADR future berasingan"). Dipicu client FWD Takaful mahu role-play "lebih real" berbanding taip — dibandingkan sendiri dengan ChatGPT punya voice-to-text mic button.

### Konteks

Dua keperluan berbeza timbul semasa grilling, jangan campur:
1. **Voice-to-text pantas** — ganti taip dengan cakap, untuk **semua** 4 permukaan chat app ni (On-the-Spot Coach, Full Scenario roleplay, Knowledge Assistant, Knowledge Builder/"Teach the AI"). Klip pendek (~saat ke minit), sama fungsi macam ChatGPT punya mic button — bukan real-time streaming caption.
2. **"Analyze a Recording"** — agent rakam/simpan perbualan client sebenar (30-90 minit, contoh lepas jumpa cikgu sekolah) di luar app, **upload** lepas balik untuk transkrip + analysis penuh terhadap `DEFAULT_SALES_METHODOLOGY` (ADR-039), khas untuk On-the-Spot Coach. Ni **bukan** sekadar voice-to-text — output dia laporan berstruktur (moment demi moment: apa salah, kenapa, ayat lebih baik), bukan satu mesej chat.

Dua use-case ni kongsi mekanik transcription yang sama (rakam/upload → Groq → teks) tapi flow lepas tu jauh berbeza — perlu dirawat sebagai dua sub-feature dalam ADR yang sama, bukan satu feature tunggal.

### Decision

1. **UX rakam: batch, bukan streaming.** Tekan record → cakap → tekan stop → satu call transcribe → teks masuk. Tiada live caption semasa cakap (Advanced-Voice-Mode-style) — infra realtime (websocket) tak berbaloi untuk keperluan "isi teks lepas cakap", bukan conversation live.
2. **Provider: Groq (hosted `whisper-large-v3-turbo`)** — bukan self-host Whisper (droplet DO tiada GPU, ADR-029/031's "jangan over-engineer skala sekarang"), bukan OpenAI punya endpoint sendiri (`gpt-4o-transcribe`/`whisper-1`). Groq akaun **berasingan sepenuhnya** dari OpenAI (`OPENAI_API_KEY`/`OPENAI_ROLEPLAY_API_KEY` sedia ada) — selesai dua masalah serentak: (a) kos — $0.04/jam audio (~$0.0007/minit) jauh lebih murah dari OpenAI punya ~$0.003-0.006/minit, (b) concurrency — OpenAI rate-limit ikut akaun bukan per-key (fakta sama yang ADR-039 #11 dah rekod), jadi tambah transcription atas akaun OpenAI sama akan percepatkan hit limit bila ramai agent serentak; Groq punya bucket rate-limit sendiri (free tier 20 req/min, 7200 saat-audio/jam) tak bersaing langsung.
3. **Voice-to-text universal — satu component reusable, 4 titik pasang.** On-the-Spot Coach, Full Scenario roleplay, Knowledge Assistant, Knowledge Builder — semua guna component sama (rakam/isi teks ke input box sedia ada, agent boleh edit sebelum hantar, tiada auto-send paksa). Tiada schema baharu untuk ni — reuse flow "hantar mesej" sedia ada tiap surface, transcription cuma cara isi textarea.
4. **"Analyze a Recording" — feature berasingan, khas On-the-Spot Coach page sahaja** (entry kedua sebelah butang "Start On-the-Spot", bukan Full Scenario/Knowledge Assistant/Knowledge Builder — mekanisme surface lain tu memang lain, contoh Knowledge Assistant retrieval Q&A, letak "Analyze" kat situ akan mengelirukan agent tentang apa sebenarnya ia buat).
5. **Architecture upload panjang: browser → R2 terus (presigned URL), bukan lalu Next.js Route Handler.** Fakta keras: Vercel Function/Route Handler ada had **4.5MB request body, tak boleh naikkan, streaming pun tak bypass** (Pro plan, disahkan dokumentasi Vercel semasa grilling) — mana-mana klip lebih ~1-2 minit akan exceed. Voice-to-text pendek (#3, <3 minit) boleh terus lalu Route Handler (bawah had); upload panjang (#4, sampai 90 minit) **wajib** guna presigned R2 upload (pattern sama `source_documents`, Phase 3/ADR-029 #2), Next.js/Laravel cuma terima reference lepas upload siap.
6. **Chunking untuk transcribe panjang** — fail besar dipecah segmen sebelum dihantar ke Groq (had saiz/fail per-request provider), transkrip dicantum balik. Keperluan teknikal, bukan keputusan reka bentuk berasingan.
7. **Review wajib sebelum analysis (long-mode sahaja).** Voice-to-text pendek — teks terus isi input box, agent edit macam biasa sebelum hantar (tiada langkah tambahan). Long recording — **wajib** paparan transkrip penuh untuk agent semak/betulkan dulu sebelum langkah analysis dipanggil (transkrip 60-90 minit tinggi risiko salah-dengar, kos re-analyze kalau transkrip rosak tinggi).
8. **Engine analysis: `DEFAULT_SALES_METHODOLOGY` sama (ADR-039 #4), model GPT-4o sama (ADR-039 #3/#7).** Bukan mekanisme baharu — reuse constant + model yang client dah kagum dengannya untuk On-the-Spot. Output: laporan berstruktur span **seluruh** perbualan (senarai moment: petikan ayat agent, apa masalah/apa yang baik terhadap methodology, cadangan ayat lebih baik + kenapa) — bukan skor tunggal macam `coaching_*` columns full_scenario punya (ROLE-9), sebab tujuan beza: full_scenario nilai satu sesi practice, ni review perbualan sebenar cari moment spesifik untuk diperbaiki.
9. **Audio buang terus lepas transcribe — kedua-dua mod.** R2 object (long-mode) dipadam sejurus transcript diekstrak; short-clip audio tak pernah tersimpan (dalam memori browser/request sahaja). Sebab: kandungan perbualan customer sebenar, privacy-sensitive — sama semangat ADR-030 #3 kenapa `conversations`/`messages` kekal siloed, tiada keperluan explicit untuk replay audio, simpan raw audio = permukaan risiko baharu tanpa faedah jelas.
10. **Hasil analysis (teks) DISIMPAN — table baharu `recording_analyses`.** Berbeza dari audio (dibuang), laporan analysis itu value-add sebenar agent nak rujuk balik. Skema kasar: `organization_id`, `agent_id`, `label` (nullable, macam `source_documents.original_filename`), `duration_seconds`, `status` (`uploaded`→`transcribing`→`ready_for_review`→`analyzing`→`completed`/`failed`, pattern sama `source_documents.status` punya pipeline), `transcript` (text, boleh disunting agent semasa `ready_for_review`), `analysis_summary` (text), `analysis_moments` (json array — tiap satu `{quote, issue, suggestion, why}`), `error_message` (nullable). Butiran tepat migration ditentukan semasa build, bukan dikunci penuh dalam ADR ni.
11. **Had masa: short clip 3 minit, long upload 90 minit.** Short — cukup untuk "ganti taip satu mesej", elak abuse/kos melambung tanpa sebab (ChatGPT sendiri tak umumkan had rasmi untuk mic-button feature, kita tetapkan sendiri). Long — client kata rakaman mereka mostly 30min-1jam; 90 minit bagi buffer tanpa terima fail ekstrem.
12. **Usage metering — tiada pool baharu.** Voice-to-text pendek: kos remeh (~sub-sen), gabung dalam counting per-turn sedia ada tiap surface (chat/roleplay quota, ADR-029/032) — mesej yang dihantar lepas voice-fill dikira macam mesej biasa, tiada logic tambahan. "Analyze a Recording": kos setanding 1 roleplay session (~$0.10-0.20, transcribe+analysis GPT-4o gabung) — consume 1 unit dari **pool roleplay sedia ada** (`monthly_roleplay_quota`, `UsageService` COUNT tak berubah struktur), bukan dimensi quota ketiga untuk kos yang setanding sesi sedia ada.
13. **BYOK: column baharu `byok_groq_api_key_encrypted` pada `organizations`, ikut toggle `llm_mode` sedia ada** (ADR-035 #1) — satu flag kawal DeepSeek+OpenAI+Groq serentak (org sama ada full self-key atau full platform, tiada granularity per-provider). Konsisten dengan setiap call-site yang sentuh key luar sedia ada.
14. **Bahasa: reuse `enabled_languages` sedia ada, tiada mekanisme baharu.** Hint eksplisit ke Groq bila org cuma enable 1 bahasa (BM untuk kebanyakan client sekarang); auto-detect bila BM+EN dua-dua enabled. Design sedia ada (ADR-023/037's language centralization) dah cukup — tiada keputusan tambahan diperlukan.
15. **Mobile — keperluan keras untuk permukaan On-the-Spot Coach** (rakaman/upload), bukan cuma "boleh guna" macam rest of app. Client punya agent guna iPad/phone dalam field (ADR-039's cerita school-visit) — beza dari accessibility spot-check (Phase 9 Slice 9) yang anggap "real usage desktop/office context" untuk permukaan lain. `MediaRecorder` browser API disokong meluas mobile moden (iOS Safari 14.3+, Chrome Android) — perlu verify betul semasa build, bukan unknown yang menghalang keputusan.
16. **Consent/disclaimer untuk long-upload — dipertimbang, sengaja TAK dibina.** Draf awal cadang papar reminder persistent (pattern sama `compliance_reminder_text`) setiap kali agent buka "Analyze a Recording", atas andaian rakaman tu sentiasa perbualan dengan customer sebenar (isu consent, dua pihak). Founder betulkan andaian ni semasa grilling — rakaman boleh jadi suara agent sendiri sahaja (refleksi/nota lisan lepas meeting), bukan sentiasa rakaman customer. App tiada cara tahu isi kandungan sebelum transcribe, jadi reminder generic akan jadi noise tak relevan sebahagian besar masa. Tanggungjawab consent (bila benar-benar berkaitan) kekal 100% kat agent — **tiada** UI/reminder khusus dibina untuk ni.
17. **`recording_analyses` — fully private ke agent yang upload, ZERO akses leader** (bukan setakat "leader baca via laporan sahaja" macam Answer Feedback ADR-028 #5 — leader **langsung tiada** laluan ke laporan/transkrip/skor ni, tiada pengecualian). Lebih ketat dari `conversations`/`messages`'s privacy stance (ADR-030 #3) sebab kandungan lagi sensitive (real customer meeting, bukan simulasi). Agent dapat page sendiri **"Recording Analysis History"** (list+skor+view, struktur sama Role-play History) untuk rujuk balik laporan lepas dia. **Keputusan MVP sahaja** — founder nyatakan explicit kemungkinan masa depan bina dashboard overview (agent **dan** leader) dari data agregat/anonymized ni bila data pilot sebenar wujud dan jelas apa yang berbaloi dipapar — **bukan** skop/dibina sekarang, sama semangat ADR-030 #8's self-serve group (dicatat sebagai future consideration, bukan janji).

### Rationale

- #2's Groq (bukan OpenAI, bukan self-host) adalah keputusan paling material — founder sendiri angkat concern concurrency ("system ni dipakai oleh agent sekaligus dalam satu-satu masa") semasa grilling, dan fakta ADR-039 #11 (OpenAI rate-limit per-akaun bukan per-key) terus applicable di sini: tambah beban transcription atas akaun OpenAI sedia ada akan percepatkan masalah yang sama yang ADR-039 dah cuba elak untuk roleplay. Provider berasingan menyelesaikan concurrency DAN kos serentak, bukan trade-off.
- #4's "On-the-Spot Coach sahaja" (bukan semua surface) untuk long-recording adalah keputusan skop eksplisit founder ("basically itu lebih kepada on the spot coach punya feature") selepas klarifikasi use-case sebenar (rakaman lepas jumpa client) — match tepat trigger ADR-039 asal, elak scope creep bina "universal call-analysis tool" tanpa keperluan dinyatakan untuk surface lain.
- #5's R2-presigned-upload BUKAN pilihan gaya — fakta keras Vercel (4.5MB hard cap, disahkan dokumentasi rasmi semasa grilling, bukan andaian) memaksa architecture ni untuk apa-apa klip lebih dari sesaat. Reuse pattern `source_documents` (Phase 3) sebab masalah sama (fail besar, perlu staging storage) dah pernah diselesaikan dalam codebase ni.
- #8's reuse `DEFAULT_SALES_METHODOLOGY` + GPT-4o (bukan mekanisme/model baharu) ikut prinsip project ni yang sudah established (ADR-038 #3, ADR-039 #4) — jangan tambah provider/logic ketiga tanpa sebab, dan client memang kagum dengan kualiti GPT-4o khusus untuk methodology ni (ADR-039 #7), konsisten kekal kualiti sama untuk kes guna yang related.
- #9/#10's pembezaan "audio dibuang, transcript+analysis disimpan" ikut logik sama ADR-030 #2/#3 punya pembezaan content-vs-privacy-sensitive-data — audio mentah = risiko privasi tinggi tanpa nilai tersimpan (transcript dah capture kandungan), analysis = value-add yang agent explicitly nak rujuk.
- #12's "tiada pool baharu" ikut prinsip yang sama ADR-029 #6 guna (dua pool sahaja, chat+roleplay, kos-per-unit jauh beza justify pool berasingan) — tapi voice-to-text/analyze tak punya kos-per-unit yang cukup jauh beza dari mesej/sesi sedia ada untuk justify pool ketiga; lebih mudah fold ke struktur sedia ada.
- #16's "jangan bina reminder" adalah revision eksplisit semasa grilling — draf awal (recommended jawapan assistant) andaikan long-upload sentiasa dua-pihak (customer terlibat), founder betulkan andaian tu terus (kandungan boleh jadi suara agent sendiri sahaja). Direkod sebab keputusan awal berbeza dari keputusan akhir — penting untuk sesi akan datang tak assume "ada isu consent = kena bina UI untuk dia" tanpa fakta konkrit keperluan.
- #17's privacy lagi ketat dari precedent sedia ada (Answer Feedback ADR-028 #5's "leader baca via laporan wujud sahaja") sengaja — kandungan `recording_analyses` (perbualan customer sebenar) beza kelas risiko dari `answer_feedback` (satu jawapan AI kena flag). Founder eksplisit terima trade-off "tiada visibility leader buat masa ni" demi privasi, dengan future-consideration jelas dicatat (dashboard agregat/anonymized bila data cukup) — bukan keputusan tertutup selama-lamanya, cuma bukan skop MVP.

### Consequence

**Backend (Laravel):**
- Table baharu `recording_analyses` (skema kasar per Decision #10, migration penuh ditentukan semasa build) — `BelongsToOrganization`, org+agent scoped macam setiap model lain. **Semua endpoint (`index`/`show`) scoped ketat `agent_id = auth()->id()`** (bukan sekadar `organization_id`), sama disiplin `ConversationController`'s "own conversations only" (ADR-023 #2) — leader-role request kena 403/404 macam agent lain, **tiada** endpoint `leader/*` untuk table ni langsung (Decision #17).
- `organizations` dapat column `byok_groq_api_key_encrypted` (encrypted cast, sama pattern `byok_deepseek`/`byok_openai`, `$hidden` untuk serialization — ikut `Organization.php`'s docblock warning tentang bug ADR-035 slice 3, jangan ulang).
- Endpoint baharu untuk presigned R2 upload URL (pattern sama `source_documents` upload flow, Phase 3), endpoint untuk create/poll/update `recording_analyses` (status pipeline) — agent-scoped sahaja, per atas.
- `LlmCredentialsController`/`getLlmCredentials()`-equivalent perlu extend untuk hantar Groq key (platform atau BYOK) — ikut pattern sedia ada, termasuk security fix 2026-08-08's `internal` middleware kalau route ni pun server-to-server-only.

**Frontend (Next.js):**
- Component voice-input reusable baharu (rakam via `MediaRecorder`, batch upload, terima teks balik) — dipasang 4 titik (On-the-Spot, Full Scenario, Knowledge Assistant, Knowledge Builder). **Tiada** reminder/disclaimer UI (Decision #16).
- Route `/llm/transcribe` (atau serupa, ikut namespace `/llm/*` sedia ada ADR-004) — panggil Groq API, guna `getLlmCredentials()`-style routing untuk BYOK.
- "Analyze a Recording" page/flow baharu di bawah On-the-Spot Coach — upload → presigned R2 → poll status → review/edit transkrip → trigger analysis (`generateObject`/`streamText` DEFAULT_SALES_METHODOLOGY + GPT-4o) → papar laporan.
- **"Recording Analysis History" page baharu, agent-facing sahaja** (struktur sama `RoleplayHistoryManager.tsx` — list+skor+view), tiada nav/route leader untuk data ni (Decision #17).
- Usage-quota check (`checkChatQuota()`-equivalent) untuk "Analyze a Recording" consume roleplay pool — reuse `UsageService`/`GET /api/usage/check` sedia ada, bukan endpoint baharu.

**Build order** (ikut precedent ADR-018 vertical-slice, urutan disyorkan — bukan wajib strict sebab dua sub-feature agak independent):
0. Groq API key provisioning (platform-level) + `byok_groq_api_key_encrypted` migration + credential routing.
1. Voice-to-text reusable component + `/llm/transcribe` route + pasang di satu surface dulu (On-the-Spot Coach, paling relevan) untuk verify pipeline end-to-end.
2. Pasang voice-to-text di 3 surface lain (Full Scenario, Knowledge Assistant, Knowledge Builder).
3. R2 presigned-upload flow + `recording_analyses` schema (agent-scoped, tiada leader endpoint) + status pipeline backend.
4. Frontend "Analyze a Recording" UI (upload, review/edit transkrip, trigger analysis, papar laporan) + "Recording Analysis History" list page.
5. Usage-quota wiring (roleplay pool) + verify + docs.

**Dibina + verified (2026-08-08/09, 6/6 slice, live browser QA kedua-dua sub-feature)**. Status line dikemaskini 2026-08-16 (konvensyen status-line back-fill baharu, lihat `docs/progress.md`; keputusan dalam ADR ni tak berubah). Nota asal masa design-lock: ADR ni kunci keputusan sahaja, ikut disiplin project (setiap fasa/feature besar grilling dulu sebelum kod, ADR-021 hingga ADR-039's pattern).

---

## ADR-041: UI/UX consistency audit + responsive refactor — skop app-wide dibenarkan sebagai lanjutan ADR-025, bukan pelanggaran ADR-019

**Status:** Accepted — **dibina + verified (2026-08-09, app-wide refactor siap, `tsc`/lint/build clean)**. Status line dikemaskini 2026-08-16 (konvensyen status-line back-fill baharu, lihat `docs/progress.md`; keputusan dalam ADR ni tak berubah). Dikunci semasa sesi grilling ringkas (chat-based, `AskUserQuestion`-style) 2026-08-09, sebelum sebarang kod diubah.

### Konteks

Founder minta audit UI/UX menyeluruh + refactor responsif merentasi **kesemua ~30 halaman** admin panel (desktop/tablet/mobile) — masalahnya proportion/spacing/grid/typography tak konsisten antara halaman yang serupa fungsi, buat app rasa macam beberapa halaman berasingan bukan satu produk. Ini berbeza skala dari **ADR-025** (audit UX sebelum Phase 6, 2026-08-06) yang sengaja dihadkan kepada 6 halaman produk sebenar + shared infra, dan **ADR-019** secara eksplisit tangguh "rebuild UI/UX yang lebih menyeluruh" sampai lepas pilot sebenar disahkan — belum ada pilot committed (`docs/progress.md`, semasa ADR ni ditulis).

### Decision

1. **Skop app-wide ni DIBENARKAN teruskan sekarang, bukan ditangguh.** Diuji dengan kayu ukur yang sama ADR-025 guna untuk kekal dalam ADR-019's boundary: adakah kerja ni **fix konkrit/boleh disahkan objektif** (broken/tidak, contrast lulus/gagal, proportion konsisten/tidak) atau **redesign estetik spekulatif** (citarasa, palette baharu, direction baharu)? Skop founder minta eksplisit "CONSISTENCY > VISUAL REDESIGN" — tiada warna/font/jenama baharu, TailAdmin free tetap satu-satunya asas (ADR-011/019 tak berubah). Ni lulus ujian yang sama macam ADR-025, cuma skala lebih besar (semua halaman, bukan 6) — bukan kategori kerja baharu.
2. **Design system didokumentasikan di `design-system/MASTER.md`** — source of truth tunggal untuk layout shell, breakpoints, spacing, typography, radius, komponen (Button/Card/Modal/StatCard/DataTableContainer baharu; `PageBreadcrumb` sedia ada extend dengan `description` prop, bukan komponen `PageHeader` baharu — audit asal silap anggap tiada shared page-title component wujud), grid pattern. Setiap keputusan dalam fail tu di-trace balik ke inconsistency konkrit yang audit jumpa (file:line), bukan best-practice generik diimport membuta tuli.
3. **Mobile/iPad ialah device utama client sebenar, bukan edge-case** — founder sahkan agent guna mobile/iPad sebagai cara utama akses sistem ni (konsisten dengan ADR-040 #15's fakta sedia ada untuk On-the-Spot Coach, tapi founder luaskan kenyataan ni kepada keseluruhan sistem semasa sesi ni). Ini terus ubah dua keputusan design-system:
   - Strategi table mobile (§9 `MASTER.md`) naik dari "terima horizontal-scroll apa adanya" kepada **touch-hardened scroll** (sticky first/action column, row tap-target lebih besar, affordance scroll jelas) — bukan rebuild table jadi stacked-card penuh (11 table × keputusan priority-column berasingan tiap satu = feature build berasingan, bukan consistency pass). Stacked-card table ditandakan sebagai follow-up item bernama, bukan dibina sekarang.
   - Keutamaan verifikasi (Phase F) naik: 6 halaman representative (dashboard/form-heavy/table-heavy/detail/settings/modal) disahkan penuh click-through di SETIAP breakpoint (320 hingga 1920px); baki 24 halaman disahkan visual di 375px + 768px sahaja (dua viewport paling berisiko pecah akibat perubahan shell/sidebar/grid) — bukan diskip, tapi lebih ringan dari 6 halaman utama.
4. **Radius dikumpul jadi 3 tier bernama** (control 8px, surface 12px, overlay 16px) — Card turun dari `2xl`(16px) ke `xl`(12px), Modal turun dari `3xl`(24px) ke `2xl`(16px), Alert/table-wrapper kekal `xl` sebab dah betul. Hierarki correlate dengan saiz permukaan (lagi besar permukaan, lagi besar radius), bukan pilihan sewenang-wenangnya.
5. **Double-card root cause diselesaikan dengan buang wrap luar** pada 7 halaman (`products`, `agents`, `knowledge-items`, `knowledge-categories`, `roleplay-training-types`, `source-documents`, `usage`) yang bungkus `ComponentCard` di sekeliling manager yang dah ada card sendiri — ikut pattern majoriti (5 halaman lain dah self-card, pattern lebih baharu).
6. **Button height dijadikan eksplisit** (`sm` 36px, `md` 44px — padan `Input`/`Select` punya `h-11`) — bukan emergent dari padding macam sekarang, walaupun ini perubahan visual paling ketara (setiap butang dalam app).
7. **Tiada perubahan fungsi/logic/API/schema** — murni CSS/markup/component-structure. Ikut AGENTS.md §9 disiplin sedia ada.

### Rationale

- Keputusan #1 penting direkod eksplisit sebab sesi akan datang boleh salah anggap kerja app-wide ni melanggar ADR-019 tanpa baca ADR ni dulu — ujian "boleh disahkan objektif vs citarasa" yang ADR-025 dah tetapkan kekal sah kayu ukur, bukan digantikan.
- #3 timbul terus dari founder punya koreksi semasa grilling — draf awal assistant (Q7's cadangan asal) andaikan table ni "leader-facing, desktop-heavy" berdasarkan siapa yang guna (leader/admin), tapi fakta sebenar peranti yang dipakai (bukan siapa) yang patut tentukan strategi responsif; direkod sebab keputusan awal tersasar dari fakta sebenar, sama kelas isu macam ADR-040 #16's revision.
- #4/#5/#6 masing-masing traced kepada bukti konkrit audit (file:line dalam `design-system/MASTER.md`), bukan preference tanpa asas — kayu ukur "boleh disahkan objektif" (#1) dikuatkuasakan dalam setiap keputusan komponen sendiri.

### Consequence

- `design-system/MASTER.md` jadi source of truth UI untuk app ni bermula sekarang — sebarang halaman/komponen baharu akan datang patut rujuk fail ni dulu sebelum pilih spacing/radius/typography sendiri.
- Diffs merentasi hampir semua fail `frontend/src/app/(admin)/**` dan `frontend/src/components/**` dijangka — bukan satu commit kecil. Tiada perubahan `backend/`, tiada migration, tiada perubahan route/API.
- Follow-up bernama, **bukan** skop sesi ni: table stacked-card mobile alternative (§3 di atas) — perlu grilling/scoping session sendiri bila benar-benar nak dibina, terutama sekarang mobile/iPad disahkan sebagai device utama (justifikasi lebih kuat dari sebelum ni untuk melabur dalam ni kemudian).
- Keputusan "bila nak buat rebuild UI/UX yang lebih radikal" (warna/font/direction baharu) — ADR-019's deferral untuk itu **tidak berubah**, ADR ni cuma meluaskan skop kerja *consistency* (bukan *redesign*) yang ADR-025 dah mulakan.

---

## ADR-042: Voice Transcription provider swap — Groq → DeepInfra (whisper-large-v3-turbo, hosted alternative), supersedes ADR-040 #2

**Status:** Accepted — **dibina + verified (2026-08-10, code swap penuh + live QA, 550/550 test)**. Status line dikemaskini 2026-08-16 (konvensyen status-line back-fill baharu, lihat `docs/progress.md`; keputusan dalam ADR ni tak berubah). Dikunci selepas live API testing terus (curl, bukan dokumentasi sahaja) 2026-08-10. **Nota supersede (2026-08-17): ADR-062 menukar model long-path transcription ke `whisper-large-v3` penuh + wiring language hint — supersede #1 untuk long recording sahaja; short-clip path (`/llm/transcribe`) kekal turbo seperti ADR ni.**

### Konteks

Groq (dipilih ADR-040 #2 sebagai provider transcription) tutup pay-as-you-go untuk akaun baharu/kecil — "high demand", cuma tinggal free tier (20 req/min, 7200 saat-audio/jam) atau enterprise tier yang kena contact sales, tiada laluan self-serve topup wallet. Founder dah register DeepInfra sebagai calon ganti, dibandingkan terhadap Fireworks AI dan Together AI (kedua-dua host model whisper-v3 yang sama). Keputusan disahkan melalui ujian API sebenar (curl terus ke endpoint, bukan sekadar baca dokumentasi), termasuk satu insiden salah-baca cost yang direkodkan di bawah sebagai amaran untuk sesi akan datang.

### Decision

1. **Provider: DeepInfra (`openai/whisper-large-v3-turbo`) menggantikan Groq.** Model asas kekal sama (whisper-large-v3-turbo — ADR-040 #2's pilihan model asal tidak berubah, cuma host berbeza). Dua sebab asal ADR-040 #2 pilih Groq (kos rendah, rate-limit bucket berasingan dari akaun OpenAI) kedua-duanya lebih kuat kat DeepInfra: (a) kos **$0.0002/min, confirmed dashboard billing sebenar** (`deepinfra.com/dash/usage`, bukan anggaran) — ~3.5x lagi murah dari Groq punya $0.0007/min; (b) naik concurrency limit (default 200 concurrent/model) **self-serve** — dashboard → Account → form isi konteks use-case, **tiada** keperluan contact sales/enterprise macam Groq sekarang.
2. **Dua provider lain ditolak, direkod sebab supaya tak diulang tanya:**
   - **Fireworks AI** — harga $0.0009/min (4.5x DeepInfra), dokumentasi endpoint format/rate-limit-increase tak surface langsung semasa research, extra due-diligence diperlukan sebelum boleh pertimbang.
   - **Together AI** — harga $0.0015/min (7.5x DeepInfra), tapi endpoint **OpenAI-compatible** (`/v1/audio/transcriptions`) dan sokongan fail >1GB/30+ minit dalam satu request tanpa chunking client-side. Ditolak buat masa ni sebab kos, **bukan** sebab teknikal — worth revisit kalau buang chunking pipeline (ADR-040 #6) jadi keutamaan lain hari.
3. **Verified langsung (curl, kunci silent-audio + kunci speech nanti) sebelum kunci keputusan ni** — bukan andaian dari dokumentasi:
   - **WebM/opus (output default browser `MediaRecorder`) diterima terus**, `200 OK` — walaupun dokumentasi DeepInfra cuma nyatakan mp3/wav secara eksplisit. **Tiada keperluan transcode client-side** sebelum upload, kontra dengan risiko yang dibangkitkan semasa research awal.
   - **`language=ms` hint berfungsi** (response balik `"language":"ms"` bila dihantar) — konsisten dengan reka bentuk sedia ada ADR-040 #14 (hint eksplisit bila org cuma enable satu bahasa).
   - **Fail 30 minit (27MB, CBR 128kbps, simulasi saiz rakaman sebenar) berjaya dalam satu request**, ~16.5 saat response time, tiada duration-cap error. Upper bound sebenar (60 minit+) **tidak** diuji — fail ujian sengaja dibuang sebelum spend tambahan tanpa confirm founder dulu. ADR-040 #6's chunking pipeline (`TranscribeRecordingAnalysis` job) **kekal**, tidak dibuang — 30 minit jalan lancar tak bermakna tiada upper bound wujud, chunking terus jadi safety net untuk fail lebih besar.
4. **Amaran teknikal untuk sesi akan datang: field `cost` dalam response JSON DeepInfra ("$0.5994" untuk 30 minit dalam satu ujian) BUKAN cost sebenar yang dicaj** — dashboard billing sebenar tunjuk $0.01 untuk usage yang sama (match tepat dengan rate $0.0002/min advertised). Field tu punca amaran-palsu "100x lebih mahal dari advertised" semasa proses research ni sebelum dibetulkan check dashboard. **Guna `deepinfra.com/dash/usage` sebagai source kebenaran kos, bukan field `cost` dalam response API.**
5. **Endpoint format DeepInfra BUKAN OpenAI-compatible** — `POST https://api.deepinfra.com/v1/inference/openai/whisper-large-v3-turbo`, `Authorization: Bearer` header, body multipart (`audio` field). Beza struktur request/response dari Groq/OpenAI's `/v1/audio/transcriptions` — call-site code (`/llm/transcribe` route, `src/lib/ai/transcription.ts`) perlu tulis parsing baharu, bukan sekadar tukar base-URL.
6. **Env var baharu `DEEPINFRA_API_KEY`** (backend `.env` + frontend `.env.local`, pattern sama `GROQ_API_KEY`, dua lokasi berasingan sebab tiap app baca `.env` sendiri — sila rujuk ADR-040 #2's nota asal). `GROQ_API_KEY` **kekal** dalam kedua-dua `.env` (tidak dibuang) sebagai rollback path sehingga swap production disahkan stabil.
7. **BYOK column baharu diperlukan: `byok_deepinfra_api_key_encrypted`** pada `organizations`, menggantikan `byok_groq_api_key_encrypted` (ADR-040 #13) dalam toggle `llm_mode` sedia ada. Butiran migration ditentukan semasa build, ikut pattern encrypted cast + `$hidden` sedia ada (rujuk amaran docblock `Organization.php` dari ADR-035 slice 3).

### Rationale

- #1's DeepInfra bukan trade-off — kos DAN concurrency dua-dua lebih baik dari Groq, model asas (whisper-large-v3-turbo) tidak berubah jadi tiada risiko regresi kualiti transcribe yang perlu divalidasi semula dari awal.
- #3 penting direkod sebab dua risiko konkrit yang dibangkitkan semasa research (webm rejected, upper-bound duration tak jelas) diuji terus dengan curl sebelum kunci keputusan — bukan diterima berdasarkan dokumentasi vendor sahaja, yang terbukti tak lengkap (mp3/wav sahaja disebut, webm sebenarnya diterima).
- #4 direkod eksplisit sebab insiden sebenar berlaku semasa sesi ni (alert-palsu "100x mahal" disebar sebelum dibetulkan) — risiko sama boleh berulang untuk provider lain kalau field serupa wujud, jadi amaran ni patut jadi tabiat: verify cost claim terhadap dashboard/invoice, bukan field response API.

### Consequence

- Code diperlukan (belum dibina, sesi build akan datang): `config/services.php` tambah entry DeepInfra, `LlmCredentialsController`/`getLlmCredentials()`-equivalent extend untuk route DeepInfra key (platform atau BYOK), `/llm/transcribe` route (backend) + `src/lib/ai/transcription.ts` (frontend) tulis parsing request/response baharu (format tak compatible terus dengan Groq's).
- Migration baharu: `byok_deepinfra_api_key_encrypted` column pada `organizations`.
- ADR-040's keputusan lain (#1 batch UX, #3 component reusable 4-titik, #5 audio dibuang lepas transcribe, #9/#10 privacy/storage split, #12 usage metering, #14 bahasa, #16 consent) **semua kekal tidak berubah** — ADR ni cuma supersede #2's pilihan provider spesifik, bukan reka bentuk feature keseluruhan.
- `GROQ_API_KEY` dan `byok_groq_api_key_encrypted` boleh dibuang dalam cleanup lepas swap disahkan stabil di production — **belum** dibuang sekarang, kekal sebagai rollback path.

## ADR-043: Auth indicator cookie expiry mismatch — `nakhoda_authed` diselaraskan dengan session lifetime, `/logout` dikeluarkan dari `auth:sanctum`

**Status:** Accepted — **dibina + verified (2026-08-10, bug fix + `/logout` moved, live iOS Simulator QA)**. Status line dikemaskini 2026-08-16 (konvensyen status-line back-fill baharu, lihat `docs/progress.md`; keputusan dalam ADR ni tak berubah). Dikunci selepas live debugging terus (iOS Simulator, Web Inspector Network/Storage tab) 2026-08-10.

### Konteks

Ditemui semasa test app di iOS Simulator (VS Code): dashboard render (shell nampak logged-in) tapi semua panggilan API pulang 401 "Unauthenticated", dan cuba logout sekadar refresh/loop kat page yang sama tanpa apa-apa berubah. Live inspection (Safari Web Inspector disambung ke simulator, Storage > Cookies + Network > Request/Response headers) confirm punca: `nakhoda_authed` (indicator cookie untuk `proxy.ts`'s optimistic check, ADR-020) di-set guna `Cookie::forever()` (~5 tahun) di `AuthController::login()`, manakala session Laravel sebenar (`nakhoda-session`) cuma hidup 2 jam (`SESSION_LIFETIME=120`). Bila session sebenar invalid/expired di server (Laravel senyap-senyap issue session baharu bila session ID lama tak match rekod DB — bukan error terang), `nakhoda_authed` yang jauh lebih tahan lama terus wujud, jadi `proxy.ts` sentiasa fikir user log masuk walaupun server dah tak recognize session tu. `/logout` (`routes/api.php`) pula diletak dalam group `auth:sanctum` — bila session dah invalid, request logout sendiri kena block 401 oleh middleware **sebelum** sempat sampai `AuthController::logout()`, jadi `Cookie::forget('nakhoda_authed')` tak pernah execute. Kombinasi dua ni cipta stuck-state yang tak boleh self-recover melalui UI — bukan setakat isu simulator/dev-testing, akan kena real user juga bila session mati secara semula jadi (idle >2 jam) sambil tab/app kekal terbuka.

### Decision

1. **`nakhoda_authed` expiry ditukar dari `Cookie::forever()` kepada `config('session.lifetime')`** (`AuthController::login()`) — selaras terus dengan tempoh session sebenar, elak indicator cookie survive lama lepas session mati.
2. **`/logout` dikeluarkan dari group `auth:sanctum`/`account.active`** (`routes/api.php`), jadi route public macam `/login` — supaya sentiasa boleh clear `nakhoda_authed` walaupun session server dah invalid. `AuthController::logout()` selamat dipanggil unauthenticated (`Auth::guard('web')->logout()` + `session()->invalidate()` no-op yang selamat untuk guest). CSRF protection kekal terpakai melalui `statefulApi()` (`bootstrap/app.php`), tidak bergantung pada `auth:sanctum` guard.
3. **`SESSION_LIFETIME` kekal 2 jam** — bukan skop fix ni, keputusan berasingan kalau nak dilanjutkan kemudian (belum ada keperluan konkrit yang bangkit).

### Rationale

Bug ni ditemui melalui live debugging session sebenar (bukan code review sahaja) — Web Inspector Network tab tunjuk Laravel issue `Set-Cookie` session **baharu** dalam response 401, confirm session lama silently rejected (bukan CSRF/CORS/cookie-transport issue macam disyak awal). Fix diarah kepada punca sebenar (expiry mismatch + logout route tersekat), bukan symptom (contoh: force-clear cookie client-side setiap 401, yang akan menyembunyikan masalah tanpa membetulkan punca).

### Consequence

- `backend/app/Http/Controllers/Auth/AuthController.php` — `login()`'s `Cookie::queue()` call.
- `backend/routes/api.php` — `/logout` dipindah keluar dari `Route::middleware(['auth:sanctum', 'account.active'])->group()`, jadi route public sebaris dengan `/login`.
- Diuji end-to-end di iOS Simulator: logout dari stuck-state berjaya (bukan 401 lagi), login semula issue `nakhoda_authed` dengan expiry ~2 jam (bukan 2027), dashboard load normal lepas tu.
- Tiada migration/schema berubah — auth flow logic sahaja.

---

## ADR-044: Platform Admin Panel — role `platform_admin` baharu, subscription tracking manual (trial + payment history), lanjutan cross-org sharing ke roleplay scenario

**Status:** Accepted — **dibina + verified (2026-08-10/11, semua 4 build order + frontend `/platform/*` UI siap, live browser QA, 580/580 test)**. Status line dikemaskini 2026-08-16 (konvensyen status-line back-fill baharu, lihat `docs/progress.md`; keputusan dalam ADR ni tak berubah). Dikunci selepas sesi grilling penuh (chat-based, 21 soklan, 4 pusingan) dengan founder, 2026-08-10. Dipicu oleh dua benda serentak: (1) client sebenar "JW" (10 leader kerja sebagai satu team, nak knowledge library **dan** roleplay scenario sama-sama dikongsi antara mereka — lanjutan terus dari ADR-030 yang hanya cover knowledge/product/category), dan (2) ketiadaan cara sistematik founder onboard/track client — tiada sign-up portal, tiada payment gateway, setiap org/sharing-group setup sekarang laluan `tinker` manual sepenuhnya (ADR-030 #8). Founder pada mulanya pertimbang pisah 2 server (satu untuk JW, satu untuk Nakhoda generic b2b) atas risiko "custom feature client kacau produk core" — ditolak selepas dibincang: 2 codebase = 2x kerja maintain/patch, isolation sebenar yang founder nak (JW punya bloat tak nampak kat client lain) dicapai dalam SATU codebase melalui feature-flag/module pattern, bukan pisah infra.

**Decision:**

1. **Role `platform_admin` reuse table `users` sedia ada** (bukan table/guard berasingan) — `organization_id=null`, situasi yang schema **sengaja** dah anticipate sejak migration asal (komen eksplisit "nullable only so the same table could one day hold a platform-level superadmin"). Satu Sanctum guard je (ADR-003 tak berubah, tiada auth system kedua).
2. **`OrganizationScope` bypass DIKURUNG kat SATU tempat sahaja** — route group baharu `/api/platform/*`, controller sendiri (contoh `PlatformOrganizationController`) guna eksplisit `Organization::withoutGlobalScope(OrganizationScope::class)` (atau setara). Controller leader/agent sedia ada **tak disentuh langsung** — bypass ni tak reachable dari mana-mana laluan lain, auditable di satu lokasi. Middleware baharu `EnsurePlatformAdmin` (alias `platform_admin`, pattern sama `EnsureUserIsLeader`) check `role==='platform_admin' && organization_id===null`.
3. **Frontend — route segment baharu (`/platform/*`) dalam Next.js app SAMA** (bukan deployment/app berasingan) — konsisten ADR-002. Login page berasingan (`/platform/login`), role-mismatch check dua-hala (platform_admin cuba `/signin` biasa = ditolak; leader/agent cuba `/platform/login` = ditolak). **Subdomain fizikal** (`console.nakhoda.com` vs `accounts.nakhoda.com`) **ditangguhkan** sampai domain custom dibeli — bila settle nanti, cuma DNS + middleware hostname-check, ikut rasional ADR-003 asal ("migrate ke subdomain kemudian adalah trivial, tukar config sahaja") — bukan keputusan kod sekarang.
4. **Subscription tracking manual sepenuhnya** (tiada payment gateway/webhook integration dalam ADR ni) tapi **proper record-keeping**, bukan sekadar status field: table baharu `subscription_payments` (history, satu row setiap period/renewal — `organization_id`, `period_start`, `period_end`, `amount` nullable, `receipt_path` (R2 key) nullable, `tier_at_payment`, `recorded_by` FK `users` (platform admin yang rekod), timestamps). Bila payment-gateway sebenar diintegrate kelak (ADR berasingan, bukan skop ni), sejarah lama tak hilang — tinggal sambung laluan input baharu ke table sama.
5. **Resit pembayaran disimpan di R2** (reuse `league/flysystem-aws-s3-v3` + disk config dari ADR-040 Slice 3), bucket/prefix **berasingan** dari recording audio (contoh `nakhoda-receipts` atau prefix `receipts/{org_id}/`) — privacy class lain, jangan campur.
6. **Dua action berasingan dalam panel, bukan satu**: "Record Payment" (tambah row baharu `subscription_payments`, minta tier dipilih explicit setiap kali — boleh kekal atau tukar tier) dan "Suspend Account" (toggle `organizations.status` sedia ada terus, active/inactive) — dua lever tak bergantung sesama sendiri, founder boleh suspend sebab lain (bukan pasal bayaran).
7. **Column baharu `subscription_status`** (enum: `trial`/`active`/`overdue`/`cancelled`) pada `organizations`, **berasingan** dari `status` (active/inactive) sedia ada yang kekal kawal akses operational — supaya founder boleh kekalkan org "active" operational walau `subscription_status=overdue` (grace period), independent dari suspend manual sebab lain.
8. **Overdue (client sedia ada bayar, lambat renew) = flag visual sahaja dalam panel, TIADA auto-suspend.** Founder discretion sepenuhnya (grace period, hubungi client) — auto-lockout pada client aktif yang cuma lambat sikit ialah pengalaman teruk tanpa keperluan konkrit tervalidate.
9. **Trial (org baharu, belum pernah rekod bayaran) = KES BERBEZA — DIBENARKAN auto-suspend** bila `trial_ends_at` lepas TANPA row `subscription_payments` wujud (`organizations.status` auto-set `inactive`, `subscription_status` auto-set `overdue` atau kekal `trial`-expired). Rasional beza dari #8: tiada hubungan bayaran established untuk dilindungi, dan setiap hari trial berlanjutan tanpa had ialah kos LLM completion percuma tanpa kawalan kat founder — satu-satunya kes enforcement automatik dalam ADR ni, sengaja tegas kerana risiko kos, bukan risiko UX.
10. **Tier (1/2/3/Unlimited) auto-fill quota columns** (`agent_limit`/`monthly_message_quota`/`monthly_roleplay_quota`) dari nombor sedia ada didokumentasi (`docs/progress.md`'s pricing section: 5/300/10, 10/400/13, 20/500/15) bila dipilih dalam panel, tapi kekal **editable** lepas — sokong override per-org tanpa reka UI dua kali.
11. **Enum `custom` sedia ada (`organizations.tier`) direpurpose sebagai label "Unlimited"** dalam UI — bila dipilih, quota columns (`agent_limit`/`monthly_message_quota`/`monthly_roleplay_quota`) diset **NULL** (bukan nombor arbitrary custom). `UsageService`'s quota-check logic kena extend handle `null = tiada had` (skip block check). Tiada enum value baharu ditambah, tiada UI input nombor custom dibina — YAGNI, elak kerumitan yang belum terbukti perlu.
12. **Org baharu dari panel start `subscription_status='trial'`, `organizations.status='active'`** (boleh log in & guna sistem serta-merta — padan cara JW sendiri sedang onboard sekarang, guna dulu sebelum bayaran formal). Founder pilih **tempoh trial per-org** (dropdown 7 atau 14 hari) masa create — bukan fixed satu nombor untuk semua. Quota semasa trial **sentiasa Tier 2** punya nombor (fixed, tak configurable per-trial) — bila convert ke bayaran, founder **wajib** pilih tier sebenar explicit (boleh kekal Tier 2, boleh naik/turun), tak automatic inherit dari trial.
13. **Bootstrap akaun `platform_admin` pertama (founder sendiri) via artisan command/seeder, sekali sahaja** — chicken-egg (panel sendiri tak boleh cipta admin pertama sebab belum ada sesiapa log in). **Tiada UI multi-admin-management dibina buat MVP** — satu akaun founder cukup sekarang; admin kedua (kalau ambil staff ops kelak) guna command bootstrap sama, bukan skrin baharu — YAGNI, sama semangat ADR-030 #8's "self-serve ditangguh sampai terbukti perlu".
14. **Sharing group extend ke roleplay scenario, BUNDLED dengan knowledge** (bukan per-feature toggle) — satu `organizations.knowledge_sharing_group_id` sedia ada (nama column KEKAL, tak di-rename walaupun sekarang cover lebih dari knowledge — rename cuma cosmetic churn, tak worth migration tambahan) cover kedua-dua domain untuk MVP. `RoleplayScenario` model dapat trait `VisibleAcrossSharingGroup` (pattern **sama persis** ADR-030: status `active`/published sahaja visible group-wide automatic, draft/inactive kekal private, **tiada** flag "share" tambahan per-item), consumed di `RoleplayScenarioController::index` macam `KnowledgeItemController::index`. Per-feature independent toggle (org share knowledge tapi bukan scenario) **tak dibina sekarang** — belum ada client kedua yang minta partial share; extend bila keperluan sebenar timbul, bukan speculative.

**Rationale:** #1-#3 pilih reuse struktur sedia ada (table `users`, satu Next.js app, proxy pattern ADR-003) berbanding bina sistem berasingan — konsisten dengan cara projek ni asalnya reject "2 server" untuk isu scope-creep JW (lihat sesi perbincangan sebelum grilling ni): isolation yang diperlukan dicapai melalui route/middleware/flag yang terkurung, bukan infra fizikal berasingan, sebab infra berasingan bawa kos maintain 2x tanpa benefit keselamatan tambahan (tenant-isolation dah architectural via `OrganizationScope`, bukan bergantung pada server fizikal). #4-#9's subscription design sengaja **elak** bina payment-gateway integration sekarang (tiada keperluan tervalidate — belum ada self-serve signup pun) tapi tetap bina **history table** (bukan single-status column) supaya kerja ni tak perlu buang bila payment gateway sebenar diintegrate kelak — audit trail (`recorded_by`, resit) adalah keperluan eksplisit founder ("proper", "macam payment gateway biasa", "workflow sama, semua manual"). #9's satu-satunya automatic-enforcement dalam ADR ni (trial expiry) dipilih sebab kelas risiko berbeza dari #8 (overdue existing client) — cost-exposure tanpa had ke platform vs UX-risk kepada client sedia ada yang genuinely bayar, dua risiko tak setanding. #14 extend pattern ADR-030 tepat (bukan reka pattern baharu) sebab konsisten lebih mudah audit/maintain, dan bundled-not-per-feature ikut prinsip YAGNI yang projek ni pegang konsisten (ADR-017/019/030 #8) — bina untuk keperluan sebenar (JW nak share semua), bukan speculative flexibility.

**Consequence:**

- **Migration baharu**: `users.role` enum tambah `platform_admin`; `organizations` dapat `subscription_status` enum (default `trial`) + `trial_ends_at` (nullable timestamp); table baharu `subscription_payments` (kolum di atas, FK `organization_id` cascadeOnDelete, FK `recorded_by` → `users`).
- **Backend**: `EnsurePlatformAdmin` middleware (`bootstrap/app.php` alias `platform_admin`); route group `/api/platform/*` (`routes/api.php`) — `PlatformOrganizationController` (index/store/show/suspend, guna `withoutGlobalScope`), `SubscriptionPaymentController` (store, nested bawah org, terima upload resit → R2 presign macam pattern ADR-040). Scheduled command baharu (contoh `app:expire-trials`, Laravel Scheduler harian) — cari org `subscription_status=trial` dengan `trial_ends_at < now()` DAN tiada row `subscription_payments`, auto-set `organizations.status=inactive`. `UsageService`'s quota-check extend handle quota column `null` = unlimited (skip block).
- **Frontend**: route group baharu (contoh `app/(platform)/platform/*`) — org list, create-org form (tier dropdown auto-fill quota + trial-duration dropdown 7/14 hari), org detail (subscription history list, "Record Payment" form dengan resit upload + tier picker, "Suspend Account" button), login page berasingan `/platform/login`.
- **`RoleplayScenario` model**: dapat trait `VisibleAcrossSharingGroup`; `RoleplayScenarioController::index` consume query helper sama pattern `KnowledgeItemController::index`.
- **Seeder/Artisan command baharu**: bootstrap satu akaun `platform_admin` (founder), one-time, dijalankan manual selepas migration.
- Kerja ni **belum ada slot dalam Phase 1-9** — dicadangkan jadi slice tersendiri (sama kelas dengan ADR-029/030), build order disyorkan: schema+role+middleware dulu (#1-#2), subscription_payments+R2 resit (#4-#6), trial/tier logic (#9-#13), scenario-sharing extension terakhir (#14, paling isolated, tak bergantung pada mana-mana bahagian lain).

---

## ADR-045: Sharing Group management — pindah dari PM-manual (`tinker`) ke Platform Admin UI, satu group setiap org kekal

**Status:** Accepted — **dibina + verified (2026-08-11, frontend + backend siap, live browser QA end-to-end)**. Status line dikemaskini 2026-08-16 (konvensyen status-line back-fill baharu, lihat `docs/progress.md`; keputusan dalam ADR ni tak berubah). Dikunci semasa sesi grilling ringkas (3 soklan, AskUserQuestion) dengan founder, 2026-08-11, terus lepas ADR-044's frontend disiapkan. Nota asal masa design-lock: build ditangguh ke sesi akan datang.

**Konteks:** ADR-030 #8 kunci keputusan "membership PM-manual sahaja untuk MVP, tiada self-serve UI" — sengaja, sebab masa tu tiada bukti keperluan self-serve **leader-facing**. ADR-045 ni **tidak** membatalkan keputusan tu — leader tetap tiada capability self-serve, ADR-030 #8 kekal. Apa yang berubah: proses PM-manual founder SENDIRI (buat group, assign org) berpindah dari `tinker`/seeder terus ke UI dalam Platform Admin Panel (ADR-044) yang baru siap dibina — sebab founder sekarang dah ada panel sebenar untuk uruskan org, jadi letak sharing-group management situ juga lebih koheren dari terus tinker manual setiap kali ada client baharu macam JW.

**Decision:**

1. **Dua tempat interaksi, satu tempat actual-assign** — page baharu "Sharing Groups" (`/platform/sharing-groups`) untuk create/rename/delete group + tengok roster (senarai ahli, read-only dari page ni), **dan** dropdown "Sharing Group" pada Organization detail page (ADR-044) untuk assign/unassign/tukar group org tu — assign sebenar cuma berlaku SATU tempat (org detail), elak logic berulang.
2. **Delete group guna type-to-confirm** (taip nama group tepat untuk sahkan) — bukan confirm ringkas biasa, sebab delete detach SEMUA ahli group serentak (`knowledge_sharing_group_id` FK `nullOnDelete` — DB dah handle auto-null, tapi kesan dia besar/tak boleh undo mudah, jadi UI patut lebih berhati-hati dari delete biasa).
3. **Roster papar nama+code org sahaja**, TIADA count content shared (bilangan knowledge item/scenario) — founder boleh semak Knowledge Library/Scenario list terus kalau nak detail, elak query/join tambahan yang tiada keperluan konkrit lagi (YAGNI, sama semangat ADR-044 #3's "Nama org sahaja" roster keputusan).
4. **Satu org = satu group** kekal (schema sedia ada, FK tunggal `organizations.knowledge_sharing_group_id`) — bukan many-to-many. Tiada keperluan sebenar untuk org masuk >1 group ditemui, tak reka kapasiti tu sekarang.
5. **Group `name` validated unique** pada `store()` — belum ada constraint DB (`knowledge_sharing_groups` cuma `id, name`), tapi sekarang founder sendiri create group berulang kali via UI (bukan sekali sahaja via seeder terkawal), risiko nama pertindihan/typo naik — validation-level check cukup, tak perlu migration tambah unique index (boleh tambah lain kali kalau collision sebenar jadi masalah).
6. **Route/UI baharu platform_admin-only** (`EnsurePlatformAdmin` middleware sedia ada, ADR-044 #2) — tiada laluan leader-facing baharu, ADR-030 #8's larangan self-serve leader kekal utuh.

**Rationale:** #1's pemisahan (CRUD group vs assign org) elak duplicate-build assign-flow di dua tempat — org detail dah jadi tempat founder urus SATU org, jadi assign group dia situ natural; page Sharing Groups fokus kat entiti group itu sendiri (create/rename/delete/roster-view). #2's type-to-confirm (lebih strict dari cadangan asal saya, "confirm ringkas") founder pilih sendiri sebab kesan delete besar — walau DB dah `nullOnDelete` (tiada data hilang secara teknikal), UX kena defensif kerana ini operasi yang boleh confuse founder bila banyak org disebabkan (contoh: 10 leader JW tiba-tiba semua "ungrouped" tanpa disedari). #4/#6 sengaja tak buka skop baharu (many-to-many, self-serve) — kekal ketat kepada apa yang betul-betul diminta (pindahkan proses tinker ke UI), bukan reka keupayaan baharu tanpa bukti keperluan.

**Consequence (untuk build sesi akan datang, TIADA kod ditulis sesi ni):**

- **Backend baharu**: `PlatformSharingGroupController` (`index`/`store`/`update` [rename]/`destroy`) di bawah `/api/platform/sharing-groups`, guna `EnsurePlatformAdmin` middleware sama macam route platform lain. `store()`/`update()` validate `name` unique (`Rule::unique('knowledge_sharing_groups', 'name')`, ignore self bila update). `destroy()` — tiada logic tambahan diperlukan (FK `nullOnDelete` dah handle unassign automatik), controller cuma perlu return senarai org yang terjejas SEBELUM delete (untuk frontend papar dalam confirm modal type-to-confirm).
- **`PlatformOrganizationController`**: kaedah baharu (contoh `assignSharingGroup`) terima `knowledge_sharing_group_id: int|null`, update terus — dropdown org detail page panggil endpoint ni.
- **Frontend baharu**: page `/platform/(guarded)/sharing-groups` (list + create modal + roster per group + delete dengan type-to-confirm), dropdown "Sharing Group" ditambah pada `PlatformOrganizationDetailClient.tsx` sedia ada, nav item "Sharing Groups" ditambah pada `PlatformSidebar.tsx` (item kedua, lepas "Organizations").
- **Tiada migration/schema baharu** — semua column/table (`knowledge_sharing_groups`, `organizations.knowledge_sharing_group_id`) dah wujud sejak ADR-030.

---

## ADR-046: Org-specific custom feature module (JW Agency's calculator suite) — `enabled_modules` flag, client-side only, satu route `/tools`

**Status:** Accepted — **dibina + verified (2026-08-11, locked AND built AND live-verified end-to-end)**. Status line dikemaskini 2026-08-16 (konvensyen status-line back-fill baharu, lihat `docs/progress.md`; keputusan dalam ADR ni tak berubah). Dikunci semasa sesi grilling ringkas (AskUserQuestion, beberapa round) dengan founder, 2026-08-11, terus lepas ADR-045. **Nota deviation (2026-08-17): tweak founder-authorised — Gaji Calculator status band ditukar ke 2-tier (≥40% Layak / <40% Tak Layak, ganti band 90/70/70 source) dan Hibah Calculator tambah opsyen "Married — 5 years" (`married_5`, baseYears 3/5/10, additive; formula math kekal sama). Kedua-dua menyimpang dari "formula port verbatim source" (#4) — direkod sebagai nota bukan ADR baharu sebab perubahan presentation/opsyen, formula kalkulasi teras tidak berubah. Butiran penuh: `docs/progress.md`.

**Konteks:** Sesi 2026-08-10 (rujuk `docs/progress.md`) dah rekod founder punya kebimbangan asal — JW (client agency 10-leader) minta kerja client-specific (contoh disebut waktu tu: "salary/commission calculator") yang risiko "pollute" produk generic Nakhoda. Keputusan waktu tu: **tolak server berasingan**, pilih single-codebase + feature-flag/module pattern — tapi belum pernah direalisasikan jadi mechanism sebenar. Sesi ni founder confirm keperluan konkrit: JW nak tiru **semua calculator** dari `https://tslagroup.my/index.html` (site sedia ada agency tu guna), dipaparkan sebagai page khas dalam Nakhoda yang **tak nampak** kepada organization lain. Site sumber disemak terus (bukan andaian) — 14 tool jumpa, dipecah kepada 3 kategori asal (AE Portal, AE Tools, AE Plan). Analisis mendedahkan 14 tool tu **tak homogen**: 7 (Life First, Gaji, Cash Value, BSC, Hibah, DAME Strategy, Family Survival — kategori "AE Tools" + "AE Plan") adalah calculator tulen (client-side JS murni di source, tiada backend/API panggilan langsung — disahkan baca terus source HTML/JS setiap satu, bukan ringkasan AI); 7 lagi (Client Manager, Daily Activity Tracker, Agent PR Report, Two1two Dashboard, Start-Up Tracker, APA Tracker, Startup Payout — kategori "AE Portal") + Recruitment Pitch adalah tracker/dashboard/CRM yang perlukan data persist merentas hari/agent — schema/backend tersendiri, tak match keputusan "client-side" untuk kumpulan pertama.

**Decision:**

1. **Mechanism flag: `organizations.enabled_modules` (JSON array of string keys)** — bukan boolean tunggal, bukan hardcode org-code check. Dipilih explicit oleh founder berbanding boolean (`has_custom_tools`) sebab client lain lepas ni mungkin nak module custom lain (bukan calculator) — array module-key scale tanpa migration baharu setiap kali. Class baharu `App\Support\FeatureModules` (pattern sama `SubscriptionTierDefaults`) simpan senarai key→label yang diketahui (`jw_calculators` => "JW Agency — Calculator Suite" buat masa ni), dipakai untuk validation di backend dan render checkbox options di frontend — elak typo/magic string bertaburan.
2. **Skop Phase 1 = 7 calculator tulen sahaja** (Life First, Gaji, Cash Value, BSC, Hibah, DAME Strategy, Family Survival). 7 tracker/dashboard/CRM + Recruitment Pitch **sengaja TIDAK dibina dalam ADR ni** — perlukan reka schema/backend/tenant-isolation sendiri (data tracker JW ni pun kena `organization_id`-scoped macam data lain, bukan share dengan sesiapa), jadi ADR berasingan bila keperluan tu benar-benar nak dibina.
3. **Logic pengiraan client-side sepenuhnya, tiada backend endpoint/table baharu** untuk 7 calculator ni — padan sifat sumber asal (semua 7 disahkan pure client-side JS, tiada `fetch`/API call dalam mana-mana source file). DAME Strategy (calculator ke-6, sebenarnya 6-langkah wizard needs-analysis) simpan sejarah "analisis disimpan" guna `localStorage` browser semata-mata (padan tepat mechanism asal di source) — **bukan** disegerak/backup ke server, hilang bila browser data dikosongkan; ini diterima sebab padan tingkah laku asal yang JW dah biasa guna, bukan regresi.
4. **Formula setiap calculator di-port verbatim dari source sebenar** (bukan re-derive/anggaran) — disahkan baca kod JS penuh setiap satu file (`gaji-calculator.html`, `cash-value-calculator.html`, `bsc-calculator.html`, `hibah-calculator.html`, `family-survival-calculator.html`, `dame-strategy.html`, `price-checker.html` a.k.a "Life First") sebab ini nombor kewangan/komisen sebenar yang agent sampaikan kepada klien sebenar — silap formula ialah risiko bisnes, bukan sekadar bug UI.
5. **UI: satu route (`/tools`), pill/tab selector berkategori** — bukan 14 (atau 7) nav item berasingan, dan bukan flat single-row pill (overflow di mobile/iPad, device utama agent — rujuk memory "mobile/ipad primary device"). Kategori pill ikut struktur asal site (AE Tools: Life First/Gaji/Cash Value; AE Plan: BSC/Hibah/DAME/Family Survival) — bukan reka struktur baharu. Collapse ke dropdown/accordion di skrin kecil, pill/tab di desktop. Calculator aktif dikekalkan via query param (`?calc=gaji`) supaya boleh refresh/share terus ke calculator tertentu.
6. **Nav visibility: sidebar item ditapis client-side** (`user.organization.enabled_modules.includes('jw_calculators')`) — **level protection sama** dengan precedent sedia ada leader/agent split (ADR-044's investigation sahkan: sidebar-visibility-only, tiada hard route guard pun untuk leader/agent hari ni). Diterima untuk kes ni sebab kandungan (calculator formula generik, bukan data client/PII) tak bawa risiko kebocoran data sebenar walau org lain cuba access URL terus — beza dengan data tenant-scoped (knowledge/conversation) yang `OrganizationScope` lindung.
7. **Toggle module: checkbox pada Organization detail page sedia ada** (`PlatformOrganizationDetailClient.tsx`) — bukan `tinker` manual, bukan page berasingan — pattern sama persis dropdown "Sharing Group" ADR-045 #1, endpoint baharu `assignModules` pada `PlatformOrganizationController` (pattern sama `assignSharingGroup`).

**Rationale:** #1's array-key (bukan boolean/hardcode) direct tindak-balas kepada fear founder sendiri sesi 2026-08-10 — kalau hardcode org-code, setiap client baharu nak module custom sendiri kena edit code + deploy; array flag toggle-able dari panel je. #2/#4 pisah skop tegas sebab dua kelas tool ni technically berbeza (stateless calc vs data-persist tracker) — cuba paksa kedua-dua dalam satu keputusan "client-side je" akan pecah untuk kelas kedua (Daily Activity Tracker hilang data setiap refresh tanpa backend), jadi lebih jujur declare skop sekarang dan defer yang tak match. #6 terima level protection rendah (sidebar-only) sebab precedent sedia ada dalam codebase ni untuk pembahagian role serupa, dan risiko sebenar (calculator generik, tiada data sensitif) jauh lebih rendah dari kes yang `OrganizationScope` reka untuk lindung — tak over-engineer guard yang tak match risiko sebenar.

**Consequence:**

- **Migration baharu**: `organizations` dapat `enabled_modules` (json, nullable, default null).
- **Backend**: `App\Support\FeatureModules` (const array key→label); `Organization` model — cast `enabled_modules` ke `array`, tambah ke `Fillable`; `PlatformOrganizationController::assignModules()` (validate array of string, setiap value mesti dalam `FeatureModules::keys()`); `index()`'s `select()` tambah `enabled_modules`; route baharu `POST /api/platform/organizations/{organization}/assign-modules`.
- **Frontend**: `AuthUser.organization`/`PlatformOrganization` type tambah `enabled_modules: string[]`; `api.ts` tambah `assignModules()` + `FEATURE_MODULES` const (label mirror backend); `PlatformOrganizationDetailClient.tsx` dapat checkbox section "Feature Modules"; `AppSidebar.tsx`'s `NavItem` type tambah `requiresModule?: string`, nav item "Calculators" (`/tools`) ditapis ikut flag tu; page baharu `/tools` (route group `(admin)/(others-pages)`) + client component dengan kategori-pill selector + 7 calculator sub-component (satu fail per calculator, logic client-side murni, formula verbatim dari source).
- 7 tracker/dashboard/CRM tool + Recruitment Pitch **tiada slot dalam ADR ni** — ADR berasingan bila keperluan sebenar nak dibina, perlu reka schema tenant-scoped sendiri dulu.

---

## ADR-047: "Obsidian Gold" dark-luxury redesign — token system lock, main app dulu, Platform Admin ikut lepas

**Status:** Accepted — **dibina + verified (2026-08-11/12, app-wide + Platform Admin console, live browser QA)**. Status line dikemaskini 2026-08-16 (konvensyen status-line back-fill baharu, lihat `docs/progress.md`; keputusan dalam ADR ni tak berubah). Dikunci semasa sesi grilling 3 round (AskUserQuestion, 11 soalan) dengan founder, 2026-08-11, terus lepas ADR-046.

**Konteks:** Rujuk memory `project-figma-redesign-pending` — founder dah lama merancang redesign visual (client request, bukan sekadar consistency pass ADR-041), reka luar melalui Stitch. Sesi ni founder serah export Stitch sebenar (`obsidian_gold_narrative/DESIGN.md` + 4 screen-family: Leader Dashboard, Agent Dashboard, Knowledge Assistant, Products Management — setiap satu ada varian desktop/refined/mobile). Sebelum apa-apa kod ditulis, dijalankan audit penuh (bukan skim): baca DESIGN.md punya token spec, screenshot setiap varian, kira WCAG contrast ratio sebenar (formula relative-luminance, bukan agak) untuk pasangan warna utama, bandingkan terus dengan `design-system/MASTER.md` dan `frontend/src/app/globals.css` sedia ada.

**Penemuan audit:**
1. Contrast Obsidian Gold punya token — solid: body text on bg 14.3:1, gold on bg 10.9:1, on-primary (teks gelap) on gold-500 7.7:1 — semua pass AA (≥4.5:1) dengan margin besar. Satu je bawah 3:1 (`outline-variant` divider, ~2:1) — tapi itu memang sengaja untuk garis halus (bukan teks), DESIGN.md sendiri panggil "low-contrast outline", bukan bug.
2. **Gold cerah (`#e9c176`) FAIL kalau pasang teks putih** (1.7:1) — App sedia ada punya `Button`/`Badge` solid variant dan 20+ komponen lain assume `bg-brand-500` + `text-white` sentiasa selamat (betul untuk biru lama `#465fff`, 4.84:1 — tapi gagal total untuk gold). Ini bermakna tukar token `brand-*` ke gold **automatik pecah contrast di serata app**, bukan setakat satu page, melainkan setiap site `bg-brand-500`/`600` + `text-white` turut ditukar ke teks gelap (`on-primary`, padan DESIGN.md's `#412d00`).
3. Stitch punya "refined" desktop Leader Dashboard **buang** 6-stat-tile row yang versi mobile kekalkan — dibandingkan dengan `LeaderDashboard.tsx` sebenar, stat row (`DASH-1`) tu memang sedia ada dalam kod semasa; keputusan ialah kekalkan (bukan "restore" literal, cuma pastikan tak hilang bila reskin).
4. Stitch **dark-mode sahaja** (`<html class="dark">` hardcoded) — tiada token light-mode terus, walaupun setiap screen ada toggle icon (bulatan separuh) yang tersirat maksudkan light/dark kekal wujud. App sedia ada light-first (`ThemeContext.tsx`, default `"light"`).
5. Token naming Stitch ialah Material3 role-based (`surface-container-high`, `on-primary`, dll) — app sedia ada guna numeric scale (`brand-25→950`, `success-*`, `error-*`, `warning-*`). Tak boleh drop-in terus, perlu mapping.
6. Radius Stitch jauh lebih kecil/tajam (4px base, max ~12–16px) berbanding `MASTER.md §5`'s locked 3-tier (8/12/16px, dikunci ADR-041).
7. Mobile nav pattern **tak consistent** dalam export Stitch sendiri — Dashboard/Products guna bottom tab bar (4 item), Knowledge Assistant mobile guna hamburger menu je.
8. `products_management_mobile` punya stacked-card list (bukan horizontal-scroll table) — ini padan tepat dengan `MASTER.md §11`'s "named follow-up" (mobile stacked-card table alternative) yang belum pernah dibina.

**Decision:**

1. **Scope: main app (Leader/Agent Portal) dulu sesi ni, Platform Admin console (`/platform/*`) ikut kemudian** — satu design system/token set dikongsi, tapi dua rollout berasingan supaya risiko tak serentak.
2. **Kekalkan light DAN dark mode** — tak buang light mode. Dark mode ambil hampir verbatim dari `DESIGN.md`'s Obsidian tonal-layer system (surface/surface-container tiers, on-surface off-white). Light mode **tidak** cuba terjemah "premium cinematic dark" secara literal (konsep tu inherently dark-mode) — light mode kekal struktur neutral gray/white TailAdmin sedia ada, gold jadi satu-satunya accent token yang berubah. Stitch tak bagi light spec pun, jadi ini bukan buang kerja founder, ini isi jurang yang Stitch sendiri tak lengkapkan.
3. **Icon sistem KEKAL** (`src/icons/` hand-rolled + `lucide-react`, ADR-025) — tak swap ke Material Symbols Outlined. Re-skin warna/stroke je bila perlu, tak redraw/replace icon.
4. **Font KEKAL Outfit** — tak swap ke Hanken Grotesk.
5. **`--color-brand-*` (globals.css) direcolor gold, ganti biru `#465fff` sepenuhnya** — satu source of truth (bukan token parallel baharu). 500 = `#e9c176` (DESIGN.md punya "hero" gold, dipetik terus), ramp 25–950 diinterpolasi dari anchor DESIGN.md sendiri (`primary-container` #c9a35b, `inverse-primary` #785918, `on-primary-fixed-variant` #5d4200, `on-primary` #412d00). **Setiap site `bg-brand-500`/`600` solid-fill + `text-white`** (~24 fail: Button, Badge solid, Pagination, Radio/RadioSm/Checkbox/Switch, kalkulator JW, chat send button, PlatformSidebar, dll) **ditukar ke teks gelap (`text-brand-950`, padan on-primary)** — bukan pilihan estetik, keperluan accessibility (§ Penemuan #2).
6. **Radius: adopt scale Stitch punya, supersede `MASTER.md §5`** — 3-tier lama (8/12/16px) digantikan skala lebih kecil/tajam padan "architectural, disciplined" brief DESIGN.md. Ditukar di peringkat shared component (`ComponentCard`, `Modal`, `Button`, `Input`/`Select`, `Badge`, `StatCard`, `DataTableContainer`) supaya cascade automatik, bukan per-page.
7. **Stacked-card mobile table pattern diadopt** — menutup `MASTER.md §11`'s named-follow-up gap. Diguna pakai bila-bila table di app disentuh lepas ni (bukan retrofit semua 11 table serentak sesi ni — itu kerja besar per-table sendiri, tetap tercatat sebagai arah, bukan siap sesi ni).
8. **Bottom-tab-bar mobile nav DITANGGUH sebagai follow-up bernama** — walaupun dikunci sebagai arah (ganti pattern hamburger yang tak consistent), ini perubahan *shell* (`AppSidebar`/`AppHeader`) yang sentuh setiap route/role, bukan kerja "satu page" yang jadi skop sesi ni. Direkod di sini supaya tak silap anggap dah settle.
9. **Proof-of-concept sesi ni: Leader Dashboard** (`LeaderDashboard.tsx` + shell `AppSidebar`/`AppHeader` yang membungkusnya) — dibina penuh dengan token/radius baharu, live-verified browser (light **dan** dark), plus spot-check 2–3 page lain (Settings, Knowledge Assistant chat) untuk pastikan swap token global `brand-*` tak pecah contrast di tempat yang sweep #5 mungkin terlepas.

**Rationale:** #2 elak dua kesilapan serentak — buang kerja UX sedia ada (light mode) semata sebab Stitch tak sempat reka satu, atau cuba paksa "dark cinematic" jadi light mode yang sebenarnya tak masuk akal secara konsep. #5's dark-text-on-gold bukan preference, ia keperluan WCAG matematik (1.7:1 vs keperluan 4.5:1) — DESIGN.md sendiri dah reka `on-primary` untuk sebab yang sama, jadi ikut spec asal, bukan cuba cari gold gelap yang "cukup gelap" untuk teks putih (itu akan jadi bronze/coklat, bukan gold sebenar — defeat tujuan redesign). #8 elak over-reach: token/warna/radius adalah perubahan yang cascade selamat melalui component sedia ada, tapi nav-shell architecture ialah kerja struktur baharu merentas setiap role — patut jadi keputusannya sendiri yang di-grill/verify berasingan, bukan side-effect senyap dari sesi token-lock ni.

**Consequence:**

- **`frontend/src/app/globals.css`**: `--color-brand-25..950` recolor gold; `--shadow-focus-ring` rgba diselaraskan; radius token/utility disesuaikan skala baharu; token baharu dark-mode Obsidian surface (`surface`, `surface-container-*`, `on-surface`, `on-surface-variant`, `outline`) ditambah untuk kegunaan `dark:` variant.
- **Component fix (~24 fail)**: setiap `bg-brand-500`/`600` + `text-white` solid-fill ditukar teks ke `text-brand-950` — lihat senarai penuh dalam task tracker sesi ni, bukan diulang di sini.
- **`BarChartOne.tsx`**: hardcoded `colors: ["#465fff"]` ditukar gold.
- **`design-system/MASTER.md §5`**: dikemaskini — radius 3-tier lama digantikan skala Stitch, rujuk ADR-047 sebagai sumber superseding (§ ADR append-only rule — MASTER.md sendiri bukan ADR, jadi terus dikemaskini, bukan di-supersede secara formal).
- **`LeaderDashboard.tsx`, `AppSidebar.tsx`, `AppHeader.tsx`, `StatCard.tsx`**: reskin token/radius baharu, dark mode dapat treatment Obsidian tonal-layer penuh.
- **Belum dibina sesi ni, direkod eksplisit supaya tak silap anggap settle**: Platform Admin console reskin; bottom-tab-bar mobile nav shell; stacked-card retrofit untuk 11 table sedia ada (selain yang disentuh secara organik lepas ni); reskin page lain selain Leader Dashboard + spot-check yang disebut #9.
- Kerja ni build order lanjutan ADR-044 (bukan slot Phase 1-9), dijalankan sesi berasingan lepas ni.

## ADR-048: Bottom-tab-bar mobile nav shell — gantikan hamburger drawer di bawah 640px, kedua-dua role

**Status:** Accepted — **dibina + verified (2026-08-12, bottom-tab-bar live end-to-end + `/profile` wired real)**. Status line dikemaskini 2026-08-16 (konvensyen status-line back-fill baharu, lihat `docs/progress.md`; keputusan dalam ADR ni tak berubah). Dikunci semasa sesi grilling (format soalan-bernombor dalam chat, 4 pusingan, 13 soalan) dengan founder, 2026-08-12, terus lepas ADR-047's Decision #8 (yang sengaja tangguh keputusan ni berasingan).

**Konteks:** ADR-047 Decision #8 dah kunci arah (ganti pattern hamburger yang tak consistent dalam Stitch export sendiri) tapi sengaja tangguh sebab ia perubahan *shell* (`AppSidebar.tsx`/`AppHeader.tsx`) merentas setiap route/role, bukan kerja "satu page" — patut jadi keputusannya sendiri yang di-grill berasingan. Founder flagged masalah sebenar mencetuskan sesi ni: hamburger di penjuru atas-kiri susah reach guna satu tangan atas phone (bukan cuma nak padan estetik Stitch, yang sendiri tak consistent — sesetengah screen guna bottom-tab, Knowledge Assistant guna hamburger je).

Nav sedia ada tak simetri antara role — Agent cuma 4 kumpulan top-level (Dashboard, Knowledge Assistant, Sales Role-play, Calculators-kondisi ADR-046), Leader ada 8 (+Knowledge Management 8 sub-item, Sales Role-play 3 sub-item, Team, Usage, Settings) — jauh lebih banyak dari had biasa bottom-tab (4-5 slot). Ini punca sebenar kenapa keputusan ni tak boleh jadi side-effect senyap dari mana-mana sesi lain.

**Fakta dikumpul sebelum grilling (bukan andaian):**
- Drawer mobile sekarang: overlay slide-in (`-translate-x-full ↔ translate-x-0`, 300ms ease-in-out), backdrop `bg-gray-900/50 lg:hidden`, trigger hamburger di `AppHeader.tsx`, breakpoint `lg` (1024px). **Tak auto-close lepas navigate** — cuma backdrop-click atau re-toggle yang tutup dia (gap sedia ada, bukan sesuatu redesign ni kena warisi).
- Header mobile sekarang: hamburger (kiri) → logo → toggle kedua (kanan, buka panel notification+theme+avatar, default hidden). **Tiada search UI di mobile langsung** (`hidden lg:block`).
- `design-system/MASTER.md` tiada seksyen nav-shell khusus — cuma ulang fakta ADR-041's grilling finding "mobile/iPad peranti utama untuk guna client sebenar" (app-wide, bukan role-specific claim).
- `leaderOnly` filtering: client-side `.filter()` bersih di `AppSidebar.tsx`, item tak layak tak masuk DOM langsung (bukan CSS-hidden) — pattern proven, reuse terus untuk pinned/overflow logic.
- Tiada pattern bottom-sheet/overflow-menu/"more tab" sedia ada dalam app (grep app-wide: zero hits) — komponen baharu diperlukan, bukan reuse.
- Tiada `env(safe-area-inset-bottom)` handling sedia ada dalam `globals.css` — perlu ditambah untuk bottom-tab duduk atas iOS home indicator dengan betul.
- `/profile` (dari ADR-047 follow-up #21) masih scaffold TailAdmin palsu — hardcode nama "Musharof Chowdhury", save button `console.log` je, tak pernah wired ke user sebenar. Jadi isu terus sebaik Profile dicadang jadi tab bottom-nav.

**Decision:**

1. **Skop: dua-dua role (Agent + Leader) dapat bottom-tab-bar, satu shell component sama, isi (`navItems`) beza ikut role** — bukan agent-only, bukan pattern berlainan bentuk antara role. Baki kumpulan yang tak muat masuk "More".
2. **Breakpoint: `sm` Tailwind (640px)** — lebih sempit dari drawer sedia ada punya `lg` (1024px). iPad (768px+ portrait/landscape) dan desktop kekal `AppSidebar.tsx`/sidebar penuh, tak sentuh langsung — cukup ruang untuk sidebar selesa di situ, masalah thumb-reach cuma wujud di phone sebenar.
3. **Ganti penuh, bukan tambah** — bottom-tab jadi satu-satunya sistem nav di bawah 640px; hamburger drawer sedia ada tak wujud serentak di viewport tu (elak dua cara buat benda sama, punca confusion bukan penyelesaian).
4. **Struktur tab, sama untuk dua-dua role:**
   - Agent: Dashboard | Knowledge Assistant | **More** | Sales Role-play | **Profile**
   - Leader: Dashboard | Knowledge Assistant | **More** | Team | **Profile**
   - More kekal di **slot tengah** — keputusan founder eksplisit, override konvensyen iOS/Android biasa (More/menu selalu di hujung).
   - Profile **sentiasa hujung kanan**, fixed, semua role.
5. **Module/custom page (Calculators — ADR-046, dan apa-apa client-specific akan datang) sentiasa dalam More, tak pernah dipin sebagai tab utama** — elak kena pilih placement setiap kali client baharu dapat custom module.
6. **Header atas (mobile) kekal tak berubah** — logo, notification bell, theme toggle, avatar dropdown terus di situ macam sekarang. Bottom-tab murni untuk page nav, tak duplicate fungsi header.
7. **"More" tekan → bottom-sheet baharu (component belum wujud, kena bina)** — bukan reuse drawer overlay sedia ada, bukan full-screen page berasingan. Pattern standard app mobile moden (slide-up dari bawah).
8. **Group (kumpulan dengan >1 sub-item — Sales Role-play, Knowledge Management) → landing page sendiri dengan pill/segmented switcher atas skrin, bukan mini-sheet berasingan.** Reuse **rupa/UX** `ToolsClient.tsx`'s AE Tools/AE Plan category pill pattern (ADR-046) — bukan reuse code, sebab route destinasi (`/roleplay-scenarios` vs `/roleplay/history`, dll) kekal berasingan, bukan digabung jadi satu page/component macam Calculators' 7 kalkulator. Satu mekanisme sama tak kira group tu dicapai dari tab pinned atau dari row dalam More sheet — elak bina dua cara pilih sub-destinasi.
9. **`/profile` diwire sebenar (buang scaffold TailAdmin palsu) — prasyarat sebelum tab Profile boleh ship**, bukan bottom-sheet placeholder ringkas sebagai jalan pintas. Field/kandungan exact page `/profile` **belum direka** — kerja berasingan, cuma keperluan "real, bukan fake" yang dikunci di sini, bukan spec penuh setiap field.
10. **Zero perubahan backend/logic.** Semua route/API/data-fetching sedia ada kekal 100% sama. Kerja ni murni frontend: shell nav baharu + satu component bottom-sheet baharu + satu component pill-nav baharu (reusable merentas group manapun).

**Rationale:** #1 elak asymmetric shell (dua pattern berlainan untuk dua role = dua kali kerja maintain selama-lamanya, dan Leader tetap kadang guna phone walau kurang dari Agent — tak masuk akal bina separuh sahaja). #2's breakpoint lebih sempit dari drawer lama sebab masalah sebenar (thumb-reach) cuma wujud di phone — iPad ada ruang cukup, tak payah paksa bottom-tab di situ (ADR-041's app-wide "mobile primary" finding tak bermakna semua breakpoint kena treatment sama). #5 elak keputusan berulang setiap kali client baharu dapat module custom (ADR-046's pattern dijangka lebih dari satu client, JW Agency bukan yang terakhir). #8's reuse-rupa-bukan-reuse-code eksplisit sebab Calculators' pill switcher hidup dalam SATU page/component (semua 7 kalkulator render conditional dalam satu `ToolsClient.tsx`), manakala Sales Role-play/Knowledge Management punya sub-item ialah ROUTE berasingan dengan data-fetching sendiri — reuse code terus akan paksa gabung page yang sepatutnya kekal berasingan, kerja jauh lebih besar dan berisiko dari yang diperlukan. #9 elak founder terperangkap situasi "bottom-tab nav siap tapi destinasi hujung kanan dia hantar user ke page yang kita tahu palsu" — lebih baik satu prasyarat kecil (wire data + save sebenar, bukan spec penuh setiap field) dari ship UX yang pecah dari hari pertama.

**Consequence:**
- **Belum dibina sesi ni — design-lock sahaja.** Implementation sesi depan.
- Fail/component yang terlibat bila dibina: `AppSidebar.tsx`/`AppHeader.tsx` (breakpoint logic + conditional render bottom-tab vs sidebar), komponen baharu untuk bottom-tab bar itu sendiri, `MoreSheet`-macam component, satu shared pill-nav component untuk group landing page, `SidebarContext.tsx` (mungkin perlu state baharu untuk sheet open/close, berasingan dari `isMobileOpen` sedia ada yang khusus drawer lama), `env(safe-area-inset-bottom)` ditambah ke `globals.css`.
- **`/profile` wiring jadi companion piece kerja ni** — kena siap (sekurang-kurangnya real, bukan penuh setiap field) sebelum/bersama nav shell, bukan selepas. Field/UX penuh `/profile` sendiri kerja berasingan, tak dikunci di ADR ni.
- `navItems` array (`AppSidebar.tsx`) kena refactor sikit untuk expose subset "pinned" vs "overflow" secara eksplisit per role — sekarang flat array + `leaderOnly`/`requiresModule` flags je, tiada konsep pinned/overflow lagi.
- Radius/warna/token — reuse Obsidian Gold (ADR-047) terus, tiada keputusan token/warna baharu di ADR ni.
- Drawer mobile's "tak auto-close lepas navigate" gap (dicatat dalam Konteks) selesai secara automatik bila bottom-tab ganti dia — tab navigate terus, tiada drawer untuk tutup.

---

## ADR-049: Faraid Calculator module — Release 1A dikunci (deterministic engine backend, aggregate-count heir input, tanpa estate module)

**Status:** Accepted — **dibina + verified (2026-08-13, Release 1A full stack shipped + live browser QA)**. Status line dikemaskini 2026-08-16 (konvensyen status-line back-fill baharu, lihat `docs/progress.md`; keputusan dalam ADR ni tak berubah). Dikunci semasa sesi grilling (AskUserQuestion, 3 pusingan, 10 soalan) dengan founder, 2026-08-13, terus lepas ADR-048.

**Konteks:** Founder bawa `docs/PRD-faraid.md` — dokumen research-verified 3300-baris (50 seksyen + 3 appendix) yang disediakan sebagai reference sebelum sesi ni, merangkumi kalkulator Faraid (pembahagian harta pusaka Islam) Malaysia: rational-arithmetic deterministic engine, rule profile `MY_SELANGOR_MAIS_SYAFII_V1`, heir taxonomy penuh, fard/hijab/asabah/special-case rules (`'Aul`, Umariyyatain, Musytarikah, datuk-bersama-saudara/Mu'adah, Akdariyyah di sebalik flag), estate-before-faraid module, case persistence dengan immutable snapshot, 25 golden test, prinsip keselamatan `REVIEW_REQUIRED` untuk kes tak pasti/dipertikai, dan "AI tak pernah kira share, explain sahaja".

Founder eksplisit sebut skop ni **lebih besar dan perlu lebih berhati-hati** berbanding module "Calculators" sedia ada (`/tools`, ADR-046). Perbandingan tu betul secara struktur: ADR-046's 7 kalkulator JW Agency ialah port verbatim client-side-JS semata (tiada backend/API, tiada persistence, formula umum gaji/komisen) untuk **satu client tertentu**. Faraid pula domain sensitif agama/liability tinggi, perlukan deterministic engine dengan audit trail + immutable calculation snapshot (PRD §30/§39.3 — user tak boleh edit terus fraction lepas dikira), dan berpotensi jadi feature produk umum (bukan tiruan tool client sahaja).

**Gap dijumpai semasa baca PRD**: §30's cadangan schema (`faraid_cases`, `faraid_case_heirs`, dll) **tak sebut `organization_id` langsung di mana-mana table**. Ini melanggar non-negotiable rule root `AGENTS.md` (setiap table org-scoped kena `organization_id` + trait `BelongsToOrganization`) — bukan pilihan, dibetulkan terus di ADR ni, bukan soalan untuk founder.

**Decision:**

1. **Access: reuse mekanisme `enabled_modules` sedia ada (ADR-046), key baharu `faraid_calculator`**, opt-in per-org via checkbox Organization detail page sedia ada — bukan generic semua org terus, bukan bina mekanisme global-toggle baharu. Rollout terkawal (founder pilih org mana dulu) memandangkan sensitiviti hukum/liability.
2. **Engine letak backend Laravel — pure PHP domain classes, zero Eloquent/framework coupling** dalam namespace berasingan (contoh `App\Faraid\Domain\...`), diekspos melalui API. **Bukan** client-side TypeScript macam Calculators — server jadi source of truth supaya audit trail/immutable snapshot tak boleh ditamper client, selaras pattern server-authoritative Nakhoda sedia ada (LLM completion je kat frontend, ADR-004).
3. **Liability posture: ship sebagai internal/beta, disclaimer kuat di result** (padan PRD §28.5's disclaimer text serta P-01 hingga P-07), **sign-off Syariah/practitioner sebenar ditangguh** — bukan blocker untuk V1 dibina, tapi produk tak boleh label sebagai "production verified" (PRD §47) sampai sign-off tu berlaku. Ini keputusan founder eksplisit, bukan andaian.
4. **Skop build ADR ni = Release 1A sahaja** (ikut staging PRD §49 sendiri): heir input, fard/asabah/hijab/special-case engine penuh, fraction+peratus result, explanation/trace, family tree, save/load case. **Estate/monetary module (deduction asset/debt/wasiat), Munasakhat UI, Takharuj settlement workflow — semua Phase 2/1B, TIDAK dalam ADR/build ni.**
5. **Nav: group berasingan ("Faraid Calculator"), multi-route** — sub-page "New Calculation" (stepper) + "Cases" (senarai), pattern sama Knowledge Management/Sales Role-play, guna `GroupPillNav` (ADR-048 #8) untuk switcher. Bukan satu-route single-page macam `/tools`. Di mobile (bawah `sm`), module ni kekal dalam **More sheet** sahaja (ADR-048 #5 punya rule — module/custom page tak pernah dipin sebagai tab utama), konsisten dengan Calculators.
6. **Monetary Release 1A: satu field opsyenal `net_estate_sen`** pada case — user boleh taip terus satu jumlah RM (tiada breakdown asset/debt/wasiat itemised), papar RM sekali dengan fraction kalau diisi, kosong = fraction/peratus sahaja. Padan journey PRD §6.1.
7. **Rule profile: `MY_SELANGOR_MAIS_SYAFII_V1` sahaja dibina** — tapi residue-handling diseparate jadi seam strategy-pattern (`ResiduePolicy`, PRD §19.3) supaya profile #2 (`MY_GENERIC_SYAFII_EDU_V1`) boleh ditambah kemudian tanpa rewrite engine. Profile kedua + UI profile-selector **TIDAK dibina** sesi ni — elak speculative generality.
8. **Akdariyyah dibina di sebalik disabled feature flag** (`AKDARIYYAH_ENABLED = false`), termasuk golden test internal (PRD §18/FT-012) — kos tambahan kecil sebab grandfather-sibling engine (untuk Mu'adah, item #4) dah perlu dibina untuk pattern yang sama. Tetap `REVIEW_REQUIRED` di production sampai `requires_scholar_signoff` diluluskan.
9. **Heir input: aggregate-count sahaja** (jenis+bilangan, contoh "2 Anak Lelaki") — **bukan** named-person mode. Assumption tetap (hidup, Muslim, valid relationship, tiada impediment) dipaparkan eksplisit macam PRD Quick Mode (§9). "Save/load case" tetap penuh — simpan snapshot input+result bawah `case_number`, tanpa rekod person bernama. Person-level fact model (agama/lineage/impediment per individu, PRD §8.5/§9) dan `REVIEW_REQUIRED` dari fakta dipertikai **ditangguh** ke slice akan datang.
10. **Knowledge Centre (16 artikel penjelasan) ditangguh sepenuhnya** — bukan skop Release 1A. Explanation per-heir dalam result ("Mengapa bahagian ini?", PRD §28.5, wajib dalam engine) cukup buat sekarang.
11. **`organization_id` + trait `BelongsToOrganization` ditambah pada setiap table Faraid** yang PRD §30 cadangkan — koreksi wajib, bukan pilihan, mengikut rule root `AGENTS.md`.

**Rationale:** #1's reuse `enabled_modules` (bukan bina mekanisme baharu) terus ikut niat asal ADR-046 #1 — array key-based memang direka untuk scale ke module lain, jadi Faraid ialah bukti konsep pertama design tu. #2 elak client boleh "edit" fraction terus sebelum submit (PRD §39.3's kebimbangan eksplisit) — kalkulator formula gaji/komisen (Calculators) okay client-side sebab tiada audit-trail requirement, Faraid berbeza sifat sepenuhnya (rekod boleh jadi asas keputusan sebenar keluarga). #4/#6/#7/#9/#10 semua tindak-balas sama: PRD sendiri (§49) cadangkan staged release, bukan sekali gus — ADR ni sengaja pegang disiplin tu supaya slice pertama boleh diuji habis (25 golden test PRD, dikurangkan kepada subset yang applicable untuk 1A — FT-001 hingga FT-022 kurang yang bergantung estate/Munasakhat) sebelum tambah kerumitan estate/named-person/multi-profile. #8's Akdariyyah-sekarang (walaupun disabled) ialah pengecualian sengaja pada disiplin "kecilkan skop" tu — sebab overlap teknikal dengan Mu'adah punya grandfather-sibling engine buat kos tambahannya nyaris sifar, bukan kerja berasingan. #11 bukan keputusan founder — itu rule keselamatan tenant sedia ada yang PRD (dokumen luaran, tak tahu konvensyen repo ni) tersasar, ADR ni yang sepatutnya tangkap gap tu sebelum sebarang migration ditulis.

**Consequence:**
- **Belum dibina sesi ni — design-lock sahaja**, sama pattern ADR-048. Implementation sesi akan datang.
- **Migration bila dibina**: `faraid_cases` (id, `organization_id`, case_number, owner_id, status enum [`draft`/`calculated`/`review_required`], deceased_gender, rule_profile_key tetap `MY_SELANGOR_MAIS_SYAFII_V1`, net_estate_sen nullable, timestamps), `faraid_case_heirs` (id, case_id, heir_type enum, count integer), `faraid_calculation_snapshots` (id, case_id, engine_version, rule_profile_version, input_hash, input_json, result_json, timestamps, created_by — immutable), `faraid_rule_sources` (governance register, PRD §38 seed data). **Tiada** `faraid_assets`/`faraid_obligations`/`faraid_settlements` sesi ni (Release 1B+).
- **Backend**: domain layer baharu (`Rational` exact-arithmetic type, heir enum/taxonomy, facts model, hijab/fard/asabah/special-case resolvers, `ResiduePolicy` strategy, invariant validators) — pure PHP, unit-testable tanpa DB, ikut struktur cadangan PRD §42 (disesuaikan konvensyen Laravel repo ni). `App\Support\FeatureModules` dapat key baharu `faraid_calculator` => label.
- **Frontend**: `enabled_modules` check sama pattern Calculators; group nav baharu "Faraid Calculator" (New Calculation + Cases) dalam `navItems.tsx`, muncul dalam More sheet di mobile (ADR-048 #5); `GroupPillNav` reuse.
- **Golden test gate**: subset FT-001–FT-022 (PRD §33) yang applicable kepada 1A (exclude FT-023/024 estate-arithmetic/cent-conservation, FT-025 Munasakhat) jadi kriteria "siap" — padan pattern PRD §34.5 "no rule profile production-ready until all active rule IDs have tests + golden tests pass".
- **Direkod eksplisit supaya sesi depan tak silap anggap settle**: estate/monetary module penuh (Release 1B), Munasakhat/Takharuj workflow, named-person + person-level fact model, `MY_GENERIC_SYAFII_EDU_V1` profile + selector UI, Knowledge Centre 16-artikel, Akdariyyah production-enable (perlukan scholar sign-off sebenar), reviewer/`VERIFIED_INTERNAL` workflow — **semua ni sengaja TIDAK dalam skop ADR ni**, bukan lupa.
- `docs/PRD-faraid.md` kekal sebagai reference penuh (bukan spec ADR itu sendiri) — ADR ni yang authoritative untuk skop Release 1A; seksyen PRD lain (estate, Munasakhat, dll) tetap berguna bila slice seterusnya digrill.

---

## ADR-050: Faraid Calculator Release 1B — estate workflow (asset/debt/wasiat itemized, money-conservation engine, draft-then-lock lifecycle)

**Status:** Accepted — **dibina + verified (2026-08-13, Release 1B full stack shipped + live browser QA)**. Status line dikemaskini 2026-08-16 (konvensyen status-line back-fill baharu, lihat `docs/progress.md`; keputusan dalam ADR ni tak berubah). Dikunci semasa sesi grilling (AskUserQuestion, 3 pusingan, 10 soalan) dengan founder, 2026-08-13, terus lepas ADR-049 Release 1A ship (domain engine + persistence/API + frontend UI + final QA, semua verified end-to-end).

**Konteks:** PRD-faraid.md §49 sendiri dah bagi masterplan 4-release (1A Core calculator, 1B Estate workflow, Release 2 Advanced settlement [Munasakhat/Takharuj], Release 3 Jurisdiction expansion). ADR-049 kunci 1A sahaja. Founder tanya sama ada masterplan penuh dah sedia — jawapan: PRD §49 dah bagi outline, tapi tiap release perlu digrill+lock berasingan (sama pattern setiap phase codebase ni dari ADR-021 sampai ADR-049) bukan reka speculative Release 2/3 sebelum 1B siap dan usage sebenar wujud. Founder pilih pendekatan tu (grill 1B sahaja dulu). ADR ni skop Release 1B sahaja — PRD §10 (Estate-before-faraid model), §25.2 (Monetary conversion), §28.2 (UI Step 2 — Harta Pusaka), §30.3-30.7 (persistence schema).

**Decision:**

1. **Itemized line-items, bukan aggregate subtotal.** `faraid_assets` (asset_id, case_id, type enum [`CASH`/`BANK`/`PROPERTY`/`VEHICLE`/`INVESTMENT`/`KWSP`/`TAKAFUL`/`OTHER`], description, estimated_value_sen, estate_status enum [`INCLUDED`/`EXCLUDED`/`PENDING_REVIEW`], ownership_fraction nullable, source_reference nullable) dan `faraid_obligations` (obligation_id, case_id, type enum [`FUNERAL`/`BANK`/`PERSONAL`/`ZAKAT`/`NAZAR`/`OTHER`], amount_sen, status enum [`CONFIRMED`/`DISPUTED`/`PENDING`], reference nullable) — dua table, bukan satu unified `line_items`, padan ADR-049 Consequence yang dah sengaja nama dua table ni sahaja (bukan tiga/lima). **Funeral expenses (PRD §10.4) dilipat masuk `faraid_obligations` sebagai `type=FUNERAL`**, bukan table berasingan — PRD bagi funeral skema ringkas berasingan dari debt, tapi secara struktur ia satu lagi "deduction dari estate dengan status" yang sama shape macam debt, dan ADR-049 Consequence tak pernah nama table funeral berasingan.
2. **Wasiat dan Harta Sepencarian — column terus atas `faraid_cases`, bukan table berasingan.** PRD §10.2/§10.6 frame kedua-dua sebagai konsep singular-per-kes (satu wasiat_amount, satu harta_sepencarian claim), beza dari asset/debt yang PRD sendiri modelkan sebagai senarai berbilang baris. Column baharu: `wasiat_amount_sen` nullable, `wasiat_validation_status` enum (`NONE`/`VALIDATED`/`PENDING`/`DISPUTED`, default `NONE`), `wasiat_beneficiary_is_heir` enum (`YES`/`NO`/`UNKNOWN`), `wasiat_heirs_consented` enum (`YES`/`NO`/`NOT_APPLICABLE`/`UNKNOWN`), `harta_sepencarian_claim_status` enum (`NONE`/`PENDING`/`CONFIRMED`/`REJECTED`, default `NONE`), `harta_sepencarian_confirmed_amount_sen` nullable, `harta_sepencarian_reference` nullable text.
3. **Money-conservation-guaranteed allocation dibina betul dalam domain engine** (`App\Faraid\Domain\MoneyAllocator` baharu, pure PHP), ganti 1A punya `FaraidController::deriveAmountSen()` floor-hanya. Ikut PRD §25.2 tepat: floor tiap heir punya `finalShare × netEstateSen`, kira residual sen yang tertinggal (sebab floor), agih residual tu secara deterministic (contoh: heir dengan share terbesar dapat residual dulu, atau urutan `heirs` array — detail exact tie-break diputuskan semasa implementation, bukan sesi grilling ni) supaya **total distributed sen SENTIASA exact sama net_estate_sen**, tiada pengecualian. `deriveAmountSen()` 1A punya kekal wujud untuk kes fraction-only tanpa estate module (net_estate_sen simple field, tiada conservation guarantee perlu sebab hanya display estimate) — `MoneyAllocator` khusus dipanggil bila estate module (1B) yang compute net_estate_sen dari line-item aggregation.
4. **Net estate computation (jumlah confirmed asset − confirmed obligation − confirmed harta_sepencarian − validated wasiat) ialah Laravel-side aggregation service** (`App\Services\FaraidNetEstateCalculator` atau sama pattern `UsageService`), **bukan** logic dalam pure-PHP domain engine — ini aritmetik SUM biasa (bukan "faraid law"), hasil akhir (`net_estate_sen`) masuk `FaraidEngine`/`MoneyAllocator` sebagai input sama macam 1A punya single field. Pembahagian tanggungjawab: domain engine kekal fokus heir eligibility + share + conservation-across-heirs sahaja; Laravel layer kendali "berapa net estate" dari line-item.
5. **Case lifecycle baharu: draft-then-lock**, reaktifkan `faraid_cases.status='draft'` yang ADR-049 dah reserve tapi tak guna. Case dicipta status `draft` — user boleh tambah/edit/padam `faraid_assets`/`faraid_obligations` bebas, edit wasiat/harta_sepencarian field, edit senarai waris — bila-bila, tiada snapshot dicipta lagi. Action eksplisit **"Kira & Kunci"** (`POST /api/faraid/cases/{case}/lock`) jalankan `FaraidNetEstateCalculator` → `FaraidEngine::calculate()` → `MoneyAllocator` → cipta snapshot pertama (immutable) → case status jadi `calculated`/`review_required` (heir-calculation outcome, sama makna macam 1A). Ini beza dari 1A punya single-shot submit (heir-only, tiada line-item, terus kira+kunci dalam satu request) — 1A punya `POST /api/faraid/calculate` KEKAL wujud tanpa perubahan untuk org yang hanya guna fraction-only tanpa estate module.
6. **Fakta kewangan unresolved (PENDING/DISPUTED) — fraction jalan, RM ditahan sahaja, bukan seluruh kes REVIEW_REQUIRED.** Column baharu `faraid_cases.net_estate_status` enum (`unresolved`/`final`, default `unresolved`) — **berasingan** dari `status` column sedia ada (yang kekal khusus heir-calculation outcome dari `CalculationStatus`, tak disentuh). Bila lock ditekan dengan mana-mana asset/obligation `PENDING`/`PENDING_REVIEW` atau wasiat `PENDING`/`DISPUTED`: `FaraidEngine::calculate()` tetap jalan penuh (heir fraction dikira macam biasa, `status` boleh jadi `calculated`), tapi `net_estate_sen`/`amount_sen` di-null-kan dalam snapshot's `result_json` dan `net_estate_status='unresolved'`. Bila semua fakta kewangan `CONFIRMED`/`VALIDATED`: `net_estate_status='final'`, RM amount penuh dipaparkan. Padan PRD §28.2 tepat ("system may still calculate fractions only while withholding final RM amounts") dan §10.5 ("DISPUTED atau PENDING debt prevents the system from labelling the monetary result final" — bukan "prevents calculation").
7. **Re-lock dibenarkan pada case yang sama** bila fakta kewangan resolve lepas lock pertama (contoh debt DISPUTED→CONFIRMED) — `POST /api/faraid/cases/{case}/lock` boleh dipanggil berkali-kali, tiap panggilan cipta snapshot BAHARU (v2, v3, ...) di bawah `case_id`/`case_number` yang SAMA, snapshot lama kekal tak disentuh (append-only history). Padan PRD §39.3 tepat ("any practitioner correction must be expressed as... a new calculation snapshot, not an arbitrary share override") — PRD sendiri anggap re-snapshot pada kes sama sebagai laluan correction yang betul, bukan pelanggaran immutability (immutability ialah *per-snapshot*, bukan *per-case*).
8. **Skop re-lock terhad kepada fakta kewangan sahaja — senarai waris KEKAL fixed lepas lock pertama.** Selepas snapshot pertama wujud (`case.snapshots()->exists()`), `faraid_case_heirs` jadi read-only (edit/tambah/padam heir 403) — hanya `faraid_assets`/`faraid_obligations`/wasiat/harta_sepencarian field kekal boleh edit untuk re-lock. Pembetulan komposisi waris (contoh: waris baharu ditemui, waris disqualify) mesti kes baharu — audit trail lagi jelas ("kita salah kira waris" ialah kelas masalah lain dari "debt lambat resolve"), padan disiplin ADR-049's "correction = new record, bukan override" yang dah established (contoh #11's rationale).
9. **Akses data kewangan — owner-scoped, sama macam kes sendiri (ADR-049), tiada role-split leader/agent.** Sesiapa punya `faraid_cases.owner_id` urus penuh (CRUD asset/debt/wasiat/harta_sepencarian, lock/re-lock) — tiada keperluan eksplisit founder/PRD untuk pisah kebenaran ni ikut role. Padan bar sedia ada `ConversationController`/`RoleplaySessionController`/`FaraidController` (1A).
10. **Flag rollout baharu `faraid_estate`, berasingan dari `faraid_calculator`.** Org kena ada KEDUA-DUA `faraid_calculator` (1A) DAN `faraid_estate` (1B) dalam `enabled_modules` untuk estate workflow muncul — org yang ada `faraid_calculator` sahaja tetap dapat 1A penuh (fraction-only, `net_estate_sen` field ringkas macam sekarang) tanpa 1B punya UI/endpoint kelihatan. Padan rasional asal `enabled_modules` (ADR-046 #1) — rollout terkawal, dan 1B kendali duit sebenar (liability lagi tinggi dari 1A punya fraction-only, ADR-049 #3's "internal/beta" posture kekal sama untuk 1B, malah lagi konservatif).
11. **UI: stepper 5-langkah penuh** (Maklumat Si Mati → Harta Pusaka → Senarai Waris → Semakan → Result, PRD §28.1-28.5), ganti 1A punya satu-scroll-form UNTUK MODULE 1B SAHAJA — 1A punya `/faraid/new` (single-shot, tiada line-item) KEKAL macam sekarang tanpa perubahan; stepper baharu ni laluan berasingan (contoh `/faraid/estate/new`) untuk org yang ada `faraid_estate` enabled, sejajar keputusan #10's dua-flag rollout.

**Rationale:** #1/#2's pembahagian table (assets+obligations itemized, wasiat+harta_sepencarian singular-column) ikut terus struktur PRD sendiri — assets/debts naturally berbilang baris dalam keluarga sebenar (byk akaun bank, byk hartanah), wasiat/harta_sepencarian PRD sendiri frame sebagai satu fakta per-kes. #3/#4's pemisahan "money-conservation ialah domain-engine punya kerja, net-estate-arithmetic ialah Laravel punya kerja" ikut disiplin sedia ada ADR-049 #2 (engine pure-PHP, server-authoritative) — SUM biasa bukan "faraid law", tak patut cemar domain layer yang sengaja zero-framework-dependency. #5's draft-then-lock ialah keputusan paling material dalam ADR ni — itemized CRUD (keputusan #1) buat single-shot-submit (1A punya pattern) jadi UX mustahil (tak munasabah paksa satu atomic submission untuk byk baris asset/debt); ini juga sebab `status='draft'` yang ADR-049 dah sengaja reserve ("belum dibina sesi ni") akhirnya diguna. #6's "fraction jalan, RM ditahan" ialah pembacaan PRD §28.2/§10.5 yang tepat — PRD eksplisit bezakan "tak boleh label result FINAL" (kewangan) dari "tak boleh kira" (heir eligibility), dua konsep berbeza yang kod kena reflect sebagai dua column (`status` vs `net_estate_status`) bukan satu. #7/#8's re-lock-tapi-terhad ialah baca teliti PRD §39.3 — "correction = new snapshot" secara eksplisit sanksi re-snapshot pada kes sama, tapi ADR ni tambah had (heir tetap fixed) sebab PRD tak pernah cadang heir composition patut "correction"-able cara sama macam fakta kewangan — dua kelas fakta ni beza sifat (waris = fakta keluarga tetap, fakta kewangan = proses resolve berperingkat). #10's flag berasingan ikut terus rasional asal `enabled_modules` (ADR-046) — bukan reka baharu, sekadar aplikasi konsisten prinsip yang dah wujud kepada modul kedua yang liability-nya lagi tinggi dari yang pertama.

**Consequence:**
- **Belum dibina sesi ni — design-lock sahaja**, sama pattern ADR-049/048. Implementation sesi akan datang, cadangan urutan build (padan pattern setiap slice PRD sendiri sequencing + ADR-049's sendiri "start dari domain layer" precedent): (0) domain layer `MoneyAllocator` + unit test (pure PHP, zero DB, sama pattern ADR-049 Gate 1-4), (1) migration+model (`faraid_assets`, `faraid_obligations`, column baharu atas `faraid_cases`, `net_estate_status`), (2) `FaraidNetEstateCalculator` service + Feature test, (3) `POST /api/faraid/cases/{case}/lock` + re-lock + heir-lock-after-first-snapshot guard + Feature test, (4) asset/obligation CRUD endpoint (scoped lewat case owner), (5) frontend stepper 5-langkah + `faraid_estate` flag gating, (6) final QA + golden test FT-023/024 (estate-arithmetic/cent-conservation, yang ADR-049 sengaja exclude dari 1A punya gate) jadi kriteria "siap" untuk ADR ni.
- **Migration bila dibina**: `faraid_assets` (id, `case_id`, type enum, description, estimated_value_sen, estate_status enum, ownership_fraction nullable, source_reference nullable, timestamps), `faraid_obligations` (id, `case_id`, type enum [termasuk `FUNERAL`], amount_sen, status enum, reference nullable, timestamps), `faraid_cases` dapat column baharu (`wasiat_amount_sen`, `wasiat_validation_status`, `wasiat_beneficiary_is_heir`, `wasiat_heirs_consented`, `harta_sepencarian_claim_status`, `harta_sepencarian_confirmed_amount_sen`, `harta_sepencarian_reference`, `net_estate_status`). **Tiada** `faraid_settlements` sesi ni (PRD §30.7 eksplisit "Phase 2" — Release 2/Munasakhat/Takharuj).
- **Backend**: `App\Faraid\Domain\MoneyAllocator` (pure PHP, domain layer), `App\Services\FaraidNetEstateCalculator` (Laravel service), `FaraidCaseAssetController`/`FaraidCaseObligationController` atau sub-resource route atas `FaraidController` sedia ada (keputusan exact struktur controller ditangguh ke sesi build), `FaraidController::lock()` baharu, heir-immutable-after-first-snapshot guard tambah kat `FaraidCaseHeir` CRUD (belum wujud lagi dalam 1A pun sebab 1A tiada heir-edit-selepas-submit endpoint — ni pertama kali heir CRUD selepas-create sebenarnya perlu, disebabkan draft phase). `App\Support\FeatureModules` dapat key baharu `faraid_estate`.
- **Frontend**: laluan baharu (contoh `/faraid/estate/new`) dengan stepper 5-langkah, `enabled_modules` check tambahan (`faraid_estate` DAN `faraid_calculator` kedua-dua perlu), reuse `FaraidResultView` sedia ada (1A) untuk Step 5 tapi extend untuk papar `net_estate_status='unresolved'` state (RM ditahan, fraction je tunjuk).
- **Golden test gate**: FT-023/FT-024 (PRD §33, estate-arithmetic/cent-conservation) — yang ADR-049 sengaja exclude dari 1A punya "siap" kriteria — jadi kriteria "siap" untuk ADR ni.
- **Direkod eksplisit supaya sesi depan tak silap anggap settle**: Munasakhat/Takharuj/`faraid_settlements`/reviewer-`VERIFIED_INTERNAL`-workflow (Release 2), `MY_GENERIC_SYAFII_EDU_V1`/state-profile lain (Release 3), Wasiat Wajibah auto-activation (PRD §10.7 eksplisit "never activate from generic estate input... jurisdiction-specific rule pack" — kekal luar skop, bukan lupa), named-person/person-level fact model (ADR-049 #9 punya had kekal terpakai — 1B tambah itemized MONEY, bukan itemized PEOPLE), Knowledge Centre, Akdariyyah production-enable — **semua ni sengaja TIDAK dalam skop ADR ni**.
- `docs/PRD-faraid.md` kekal reference; ADR ni authoritative untuk skop Release 1B sahaja.

---

## ADR-051: Faraid impediment engine — FT-021/FT-022 ditutup, sub-set kecil ADR-049 #9's "ditangguh" dibina awal

**Status:** Accepted — dibina + verified (710/710 backend test pass, termasuk 6 test baharu). Sesi susulan lepas audit PRD-vs-code (2026-08-15), bukan sesi grilling founder — skop dipersetujui terus dalam perbualan ("tambah impediment kat heir input, wire hijab/eligibility §13.1-13.2, then FT-021/FT-022").

**Konteks:** Audit PRD-faraid.md vs kod sedia ada (lepas ADR-049/050 di-commit) jumpa 21/25 golden test PRD §33 wujud (FT-001–020, FT-023). FT-021 (different-religion disqualification) dan FT-022 (disputed impediment → REVIEW_REQUIRED) — dua daripada PRD §33's "minimum acceptance test" — tak wujud. Punca: `HeirStatus::DISQUALIFIED` enum ada tapi tiada code path pernah set dia; PRD §13 impediment rules (MURDER/DIFFERENT_RELIGION/APOSTASY) tak wired. Ini beza dari Akdariyyah/Wasiat Wajibah (yang blocked oleh scholar sign-off) — impediment ialah kerja engineering semata, ADR-049 #9 sendiri sebut "person-level fact model... ditangguh ke slice akan datang" tapi tak nyatakan impediment secara spesifik sebagai gate FT-021/022, jadi ADR ni tutup gap tu.

**Decision:**

1. **Tak buka full person-level fact model (§9) — impediment declared di peringkat `HeirInput` entry, bukan named-person.** `HeirInput` (`App\Faraid\Domain\HeirInput`) dapat 2 param opsyenal baharu: `?ImpedimentType $impedimentType`, `?ImpedimentDetermination $impedimentDetermination` (kena set sekali, throw `InvalidArgumentException` kalau salah satu je diisi — pattern sama macam negative-count check sedia ada). Sama heir_type boleh muncul dalam >1 `HeirInput` entry dengan impediment status berbeza (contoh 2 Anak Lelaki bersih + 1 Anak Lelaki dengan impediment) — `CalculationInput::heirCounts` cuma sum entry yang `impedimentType === null`, entry impediment-declared disimpan berasingan dalam `CalculationInput::$heirs` (raw array baharu, tak wujud dulu).
2. **Dua enum baharu** ikut PRD §13.1/§9 nama tepat: `ImpedimentType` (MURDER/DIFFERENT_RELIGION/APOSTASY/SLAVERY_LEGACY) dan `ImpedimentDetermination` (CONFIRMED_BY_AUTHORITY/DISPUTED/UNKNOWN).
3. **`FaraidEngine::calculate()` — dua langkah baharu sebelum apa-apa hijab/fard/special-case detection** (padan PRD §23 step 5-6 punya urutan): (a) kalau mana-mana entry ada determination DISPUTED/UNKNOWN → terus `REVIEW_REQUIRED`, seluruh kes, bukan per-heir (FT-022, "no final share is issued based on a guess"); (b) entry dengan CONFIRMED_BY_AUTHORITY diproses jadi `HeirResult(status: DISQUALIFIED, finalShare: zero)` disimpan dalam senarai berasingan, dan **kerana `heirCounts` dah exclude entry ni by construction**, seluruh engine (facts, hijab, fard, asabah, special-case) reason macam heir tu tak wujud langsung — "remaining estate recalculates using the active profile" (FT-021) jatuh keluar natural, tiada special-case handling per resolver.
4. **Satu titik gabung sahaja** — method lama (`FactsBuilder::build` sampai `buildNormalResult`) diekstrak verbatim jadi `calculateNormalized()` private, `calculate()` panggil dia lepas impediment-resolution, then gabung disqualified-heir list ke `blockedHeirs` hasil akhir dalam SATU tempat (bukan ubah setiap return statement individu) — kurangkan risiko regresi pada 704 test sedia ada.
5. **Tiada perubahan migration/API/frontend sesi ni.** `faraid_case_heirs` table, `FaraidController` request validation, dan `FaraidHeirInputGrid.tsx` UI semua **tak disentuh** — impediment declaration cuma boleh dibuat via domain layer (`HeirInput` constructor) buat masa ni, bukan dari real user input. Ini keputusan skop sengaja, bukan oversight.

**Rationale:** #1's "entry-level, bukan person-level" ialah cara paling kecil untuk tutup FT-021/022 tanpa buka semula keputusan ADR-049 #9 (aggregate-count model) yang sengaja dikunci — masih hormat "count-based cardinality", cuma benarkan satu entry kongsi fakta impediment untuk keseluruhan count dia. #3's urutan (check dispute dulu, resolve confirmed lepas tu, both sebelum FactsBuilder) ikut PRD §23 punya pipeline order literal — bukan tafsiran, PRD sendiri nomborkan step tu. #4 ialah disiplin kejuruteraan semata (kurangkan diff/blast-radius atas method yang dah kompleks dengan byk early-return), tiada implikasi domain.

**Consequence:**
- **Golden test gate PRD §33 kini FT-001–023 lengkap** (23/25) — baki FT-024 (cent-conservation, ada logic `MoneyAllocator` largest-remainder tapi tiada test dinamakan eksplisit) dan FT-025 (Munasakhat linkage, Release 2, sengaja luar skop) je tinggal.
- **Impediment declaration BELUM boleh dibuat dari UI/API sebenar** — `faraid_case_heirs` table, `FaraidController::calculate()`/`store()` request validation, dan `FaraidHeirInputGrid.tsx` semua perlu kerja tambahan (migration 2 column nullable, request validation rule, UI untuk declare impediment per heir row) sebelum ni functional end-to-end untuk user sebenar. **Direkod eksplisit supaya sesi depan tak silap anggap ni "siap sepenuhnya"** — domain engine + golden test sahaja yang tutup, bukan seluruh vertical slice.
- **Person-level fact model penuh (religion_status/lineage_status/alive_at_death, PRD §9) kekal ditangguh** — ADR-049 #9 punya keputusan asal tak berubah, ADR ni cuma buka satu keping kecil (impediment sahaja) daripada set fakta yang lebih besar tu.
- `docs/PRD-faraid.md` §13 kekal reference; ADR ni authoritative untuk skop impediment-engine domain-layer sahaja.

---

## ADR-052: Faraid impediment — wire end-to-end (migration + API + UI), tutup gap ADR-051 punya Consequence

**Status:** Accepted — dibina + verified (714/714 backend test, `pint` clean, `tsc` clean, **live browser QA kedua-dua 1A `/faraid/new` dan 1B `/faraid/estate/new`** — FT-021 confirmed-disqualify dan FT-022 disputed→REVIEW_REQUIRED kedua-dua diuji sebenar dalam UI, bukan test sahaja). Sesi susulan terus lepas ADR-051 ("boleh kita cuba sambung wire full end to end").

**Konteks:** ADR-051 tutup domain engine + golden test (FT-021/022) tapi eksplisit rekod "impediment declaration BELUM boleh dibuat dari UI/API sebenar". ADR ni tutup baki tu — migration, request validation, persistence, dan UI declare-impediment.

**Decision:**

1. **Migration `faraid_case_heirs` dapat 2 column nullable**: `impediment_type`, `impediment_determination` (string, bukan DB enum — sama rasional `heir_type` sedia ada dalam ADR-049's migration comment, validated di app layer). Kedua-dua null = "tiada halangan diisytihar" (default, padan domain layer punya assumption).
2. **`FaraidController` — satu shared helper `impedimentValidationRules()`** (`heirs.*.impediment_type`/`heirs.*.impediment_determination`, `Rule::in` + `required_with` wildcard-ke-wildcard, Laravel 13 resolve ni per array index betul, verified) dipakai oleh `buildInput()` (1A calculate/validate) DAN `update()` (1B draft). Heir row yang ada impediment disimpan sebagai row `faraid_case_heirs` BERASINGAN daripada row bersih jenis sama (bukan gabung) — padan domain layer punya `CalculationInput::$heirs` yang dah simpan raw entries berasingan sejak ADR-051.
3. **`heirsMatchExisting()` (freeze-after-lock check, ADR-050 #8) kini group by (heir_type, impediment_type, impediment_determination)**, bukan heir_type sahaja — declare/buang impediment lepas lock kini rejected 422 sama macam ubah bilangan biasa. Diuji (`test_lock_with_confirmed_impediment_disqualifies_and_freezes_it`).
4. **`serializeInput()` snapshot dapat key baharu `heirs_with_impediment`**, BERASINGAN daripada `heirs` (yang kekal `Record<type,count>` sedia ada, tak diubah bentuk) — audit trail lengkap (PRD NFR-05) tanpa pecahkan snapshot reader lama.
5. **Frontend: komponen baharu `FaraidImpedimentDeclarations`, BUKAN dibaur dalam `FaraidHeirInputGrid`** — grid sedia ada punya state `Record<HeirType, number>` (satu nombor setiap jenis) tak boleh nyatakan "1 daripada 2 anak lelaki ada halangan"; senarai berasingan (add/remove row, padan pattern asset/obligation draft row 1B punya wizard) elak restructure grid sedia ada langsung — zero risiko regresi 1A/1B punya heir count flow. Row jadi entry `HeirInput` sendiri, digabung (bukan merge) dengan entry grid semasa submit.
6. **UI dropdown impediment_type cuma 3 (Beza Agama/Pembunuhan/Murtad), SLAVERY_LEGACY sengaja tak expose** — padan PRD §3.1/§8.4 ("not a practical modern consumer input"), tapi label display (`FARAID_IMPEDIMENT_TYPE_LABELS`) tetap cover 4 supaya paparan case-detail/result tak crash kalau value tu wujud dari sumber lain (contoh seed/migration data lama).
7. **`FaraidResultView` label DISQUALIFIED beza daripada BLOCKED**: "Halangan Pusaka" vs "Terdinding" — dua konsep PRD berbeza (§13 impediment vs hijab), badge warna sama (error) tapi teks beza supaya user tak keliru sebab hijab.
8. **Component `FaraidImpedimentDeclarations` dipasang di DUA tempat**: `FaraidCalculatorForm` (1A, lepas grid) dan `FaraidEstateWizard` Step 3 (1B, lepas grid) — satu component reuse, sama pattern `FaraidHeirInputGrid` sendiri (dikongsi antara 1A/1B sejak ADR-050 #11).

**Rationale:** #2/#5 sama-sama pegang disiplin "jangan ubah struktur sedia ada untuk feature kecil" — `heirCounts`/`Record<type,count>` kekal shape asal di kedua backend dan frontend, impediment declaration masuk sebagai lapisan tambahan berasingan (backend: array berasingan dalam `CalculationInput`; frontend: komponen berasingan). #3 perlu sebab freeze-after-lock (ADR-050 #8) explicit kata "senarai waris" kekal fixed lepas lock — impediment declaration ialah sebahagian fakta waris tu, bukan fakta kewangan yang boleh re-lock. #6 ikut PRD literal, bukan tafsiran baharu — SLAVERY_LEGACY dah sengaja diasingkan sejak PRD sendiri, ADR-051 pun dah buat keputusan sama di domain enum.

**Consequence:**
- **Golden test gate PRD §33 kekal FT-001–023 lengkap (23/25)** — ADR ni tak tambah test baharu kat PRD punya golden suite, ia tutup gap "boleh reach dari UI sebenar" untuk FT-021/022 yang dah pass di domain level sejak ADR-051.
- **Backend Feature test baharu**: `FaraidControllerTest` ×3 (confirmed-disqualify persist, disputed→review_required, validation-pairing-422), `FaraidEstateControllerTest` ×1 (lock+freeze). 714/714 total.
- **Frontend**: `FaraidImpedimentDeclarations.tsx` baharu; `api.ts` dapat `FaraidImpedimentType`/`FaraidImpedimentDetermination`/`FaraidHeirImpedimentInput`/label constants, `FaraidCaseHeirRow` dan `FaraidCalculateInput`/`FaraidDraftUpdateInput` punya `heirs` type diluaskan; `FaraidCalculatorForm`, `FaraidEstateWizard`, `FaraidResultView`, `FaraidCaseDetailClient` semua disentuh (kecil, additive).
- **Person-level fact model penuh (§9) kekal ditangguh** — sama macam ADR-051, ADR ni tak buka named-person mode, cuma sambung access-path untuk impediment yang dah wujud di domain layer.
- `docs/PRD-faraid.md` §13/§28 kekal reference; ADR ni authoritative untuk skop impediment end-to-end wiring.

---

## ADR-053: Faraid V1 diluluskan untuk kegunaan dalaman TANPA menunggu external Syariah sign-off — supersedes ADR-049 #3's "sign-off ditangguh" posture

**Status:** Accepted — keputusan founder eksplisit, 2026-08-15, terus lepas ADR-052. Dibina + verified (`tsc`/`eslint` clean).

**Konteks:** PRD-faraid.md §46/§47 dan ADR-049 #3 letak "qualified Syariah/practitioner sign-off" sebagai syarat sebelum sistem boleh label `production verified`. Founder eksplisit sebut: kalkulator ni untuk **kegunaan dalaman (internal) sahaja**, PRD sendiri dah research-verified sepenuhnya terhadap sumber rasmi Malaysia (MAIS/JAKIM/Mufti WP, §37/§38's source register), dan **sekarang tiada akses kepada qualified reviewer** untuk external sign-off. Founder pilih: terima kalkulator ni sebagai "approved untuk guna dalaman", gantikan external sign-off dengan keperluan **ejen sendiri double-verify** setiap keputusan sebelum guna dengan klien.

**Decision:**

1. **"Production verified" (PRD §47's makna asal — external qualified-reviewer sign-off) TIDAK dikejar untuk sesi/masa depan yang boleh dijangka.** Ini bukan "belum sempat", ini keputusan sedar founder — PRD §46/§47 tetap authoritative sebagai *definisi* apa itu full sign-off, tapi ADR ni eksplisit kata sistem boleh diguna dalaman tanpa capai definisi tu.
2. **Ganti dengan disclaimer kedua yang lebih tegas, khusus untuk ejen** — `AGENT_VERIFICATION_NOTICE` baharu dalam `FaraidResultView.tsx`, dipaparkan SELALU (sama macam PRD §28.5's disclaimer sedia ada, bukan gantikan dia — dua banner berasingan). Teks: "PENGGUNAAN DALAMAN SAHAJA: Ejen WAJIB semak dan sahkan pengiraan ini secara manual sebelum digunakan bersama klien... tanggungjawab pengesahan akhir terletak pada ejen."
3. **Akdariyyah KEKAL disabled (`AKDARIYYAH_ENABLED = false`)** — ADR ni tak buka flag tu. Sebab beza: Akdariyyah's masalah bukan "tiada sign-off untuk keseluruhan sistem", tapi PRD §3.2 sendiri kata "this research pass did not locate a dedicated current Malaysian religious-authority page that should be treated as a nationwide operational rule" — gap sumber, bukan gap proses sign-off. ADR ni tak selesaikan tu.
4. **Wasiat Wajibah kekal jurisdiction-plugin/disabled** — sama rasional #3, PRD §3.3 punya gap ialah state-by-state gazette status, bukan proses sign-off umum.

**Rationale:** Founder punya justifikasi (guna dalaman sahaja, ejen manusia tetap dalam loop untuk verify sebelum apa-apa sampai klien) ialah risk-mitigation yang munasabah untuk konteks internal tool — beza dengan produk consumer-facing yang PRD asalnya bayangkan (di mana end-user awam tiada kepakaran untuk self-verify). #3/#4 kekal berasingan sebab kedua-dua tu ialah gap SUMBER/DATA (content risk — sistem boleh kira salah kerana kekurangan fakta rasmi), bukan gap PROSES (sign-off risk — sistem kira betul tapi tiada pihak berkuasa mengesahkan). ADR ni cuma alih risk proses kepada ejen; risk sumber untuk 2 item khas tu masih perlu selesai dengan cara lain (cari sumber, bukan sekadar disclaimer) sebelum dibuka.

**Consequence:**
- **PRD §47's "Definition of done for domain sign-off" tak lagi menjadi blocker untuk guna sistem ni dalaman** — ia kekal sebagai target masa depan JIKA founder nanti nak buka kepada khalayak lebih luas/external, bukan keperluan sekarang.
- **UI**: `FaraidResultView.tsx` — 2 banner disclaimer berasingan (PRD's asal + `AGENT_VERIFICATION_NOTICE` baharu), sentiasa dipaparkan tanpa syarat status, sama style pattern (warning vs error tint untuk beza penekanan).
- **Tidak berubah**: Akdariyyah flag, Wasiat Wajibah jurisdiction-plugin, semua golden test/rule profile version — ADR ni murni keputusan *proses/liability*, bukan keputusan *domain/kiraan*.
- **Roadmap ke depan**: dengan ADR ni, "tutup Faraid Calculator V1" dari sudut governance dah selesai untuk konteks dalaman — baki kerja murni engineering pilihan (FT-024 named test) atau Release 2/3 bila founder minta (lihat `docs/progress.md`).

---

## ADR-054: Faraid V1 — audit penuh PRD §4.1 vs kod sebenar, kunci baki kerja supaya betul-betul ikut `docs/PRD-faraid.md` sebagai source of truth

**Status:** Accepted — **audit selesai + semua 6 item kini dibina atau ditutup keputusan (2026-08-15/16)**. Status line dikemaskini 2026-08-16 (konvensyen status-line back-fill baharu, lihat `docs/progress.md`; keputusan dalam ADR ni tak berubah). Nota asal masa audit: design-lock sahaja untuk item yang belum dibina, **beberapa item boleh terus tutup dalam ADR ni sendiri (kecil)**. Dikunci lepas audit menyeluruh (agent subtask, read-only) yang bandingkan setiap baris PRD §4.1 "In scope — Version 1" terhadap kod sebenar backend/frontend — bukan sekadar semak golden test (yang dah 24/25). Status setiap item: 4 kecil dibina (ADR-054), cucu Slice 1 dibina + Slice 2 deferred (ADR-055), family tree dibina (ADR-056).

**Konteks:** Founder minta pastikan pelaksanaan betul-betul ikut `docs/PRD-faraid.md` sebagai source of truth (dokumen tu yang tentukan apa client/founder sebenarnya nak, bukan sekadar golden test PRD §33 yang dah lengkap). Audit jumpa **6 item dalam PRD §4.1's skop V1 sendiri yang belum dibina DAN tak pernah direkod dalam ADR-049 hingga ADR-053 sebagai keputusan sengaja** — beza penting daripada item yang memang dah didokumentasikan sebagai luar-skop (named-person mode, Knowledge Centre, Munasakhat/Takharuj, dll — semua tu kekal betul, tak disentuh ADR ni).

**Item 1-2 sebenarnya SATU root cause**: `App\Faraid\Domain\HeirType` ada 23 case, tapi `FaraidEngine::SUPPORTED_TYPES` (Gate 3 punya scope) cuma 15 — 8 yang tinggal (2 generasi-2 descendant + 6 agnate jauh) jatuh `UNSUPPORTED_CASE` walaupun UI (`FARAID_HEIR_TYPES`) benarkan user pilih semua 23. Ni bukan crash (fail selamat ikut PRD §45.13's disiplin) tapi user boleh pilih benda yang server tak boleh kira.

**Decision:**

1. **Cucu (SONS_SON/SONS_DAUGHTER) — WAJIB dibina, PRD §12.7 eksplisit**: *"The V1 engine MUST support"* pattern-pattern ni (§8.2 letak dia dalam `WARIS_GANTI`, dan §4.1 eksplisit scope "heir grouping: Main/Alternate/Secondary" untuk V1). Skop build: hijab (SON blocks SONS_SON/SONS_DAUGHTER — nearer male descendant), fard (1/2 satu cucu perempuan tanpa anak perempuan blocking, 2/3 kolektif berbilang, 1/6 complement dengan satu anak perempuan), asabah (SONS_SON+SONS_DAUGHTER pairing 2:1, sama pattern SON+DAUGHTER). PRD §12.7 sendiri kata *"All deeper-generation combinations must have explicit golden tests before enabled"* — jadi golden test baharu (bukan dari FT-001–025 rasmi, PRD tak nombor kes ni) WAJIB sebelum enable, ikut source MAIS/Mufti WP sedia ada dalam register.
2. **6 jenis agnate jauh (FULL_BROTHERS_SON, PATERNAL_BROTHERS_SON, FATHERS_FULL_BROTHER, FATHERS_PATERNAL_BROTHER, FATHERS_FULL_BROTHERS_SON, FATHERS_PATERNAL_BROTHERS_SON) — TIDAK dibina engine support, sebaliknya **DIKELUARKAN daripada `FARAID_HEIR_TYPES` UI array**. PRD §8.3 sendiri kata: *"the UI should only expose verified practical categories for V1"* — bezanya daripada cucu (§12.7 eksplisit "MUST support"), PRD punya bahasa untuk kelas ni longgar ("as needed"). Bina engine untuk 6 jenis jarang ni (asabah priority rantai jauh, jarang berlaku dalam kes sebenar) tak berbaloi risiko/kerja berbanding sekadar tak expose dalam UI — padan PRD punya arahan literal sendiri, bukan keputusan baharu.
3. **Calculation trace (PRD §27) — bina populate `TraceEntry[]` dalam setiap cawangan `FaraidEngine::calculate()`.** Result schema (`CalculationResult.trace`) dah wujud tapi sentiasa kosong — cuma `rule_ids` per heir yang dipopulate. PRD §4.1 letak "source trace" sebagai skop V1 dan §27 bagi format tepat (`sequence`/`stage`/`rule_id`/`message_key`/`data`/`source_ids`). Skop: setiap `HeirResult` yang dah ada `ruleIds` jana satu `TraceEntry` sepadan; urutan ikut §23 pipeline stage (INPUT → FACT → HIJAB → FARD → ASABAH → RESIDUE → VALIDATION).
4. **`GET /api/faraid/profiles` + `/api/faraid/profiles/:id` (PRD §31.3) — bina endpoint mudah**, baca `RuleProfile` object (`SelangorMaisSyafiiV1::make()`) + `FaraidRuleSource` seeded rows, return key/version/sources. Satu route baharu, satu controller method kecil — tiada schema baharu (data dah wujud).
5. **Rule/Source Information page (PRD §7 IA) — bina satu page frontend baharu** consume endpoint #4, letak dalam Faraid nav group (padan struktur IA §7: Dashboard / New Calculation / Cases / **Rule-Source Information**).
6. **Rule version display — tambah kat `FaraidResultView.tsx` dan/atau case detail**, paparkan `profile` + `profile_version` yang dah pun ada dalam setiap API response (`result.profile`, `result.profile_version`) tapi tak pernah dipaparkan. Kerja kecil, boleh gabung sekali dengan #5.
7. **Family/heir tree visual (PRD §6.1/§7/§28.5) — bina satu view baharu** (boleh sebagai tab/toggle atas result page sedia ada, "List mode" vs "Family tree mode" ikut §28.3's dua-mod pattern), tunjuk hierarki hubungan + status warna/ikon (Eligible/Reduced/Asabah/Blocked/Disqualified/Review — PRD §28.5). Paling besar skop antara semua item, sebab perlukan reka bentuk visual baharu (bukan sekadar wire data sedia ada).

**Rationale:** #1 vs #2 ialah pembezaan PALING PENTING dalam ADR ni — PRD sendiri guna bahasa berbeza untuk dua kelas heir yang sama-sama tak dibina ("MUST support" vs "as needed... only verified practical categories"), jadi keputusan yang betul bukan "bina semua" atau "skip semua", tapi ikut PRD punya sendiri gradasi keperluan. #3-#6 semua PRD §4.1's eksplisit "In scope — Version 1" punya item yang code sedia ada dah letak infrastruktur (schema/route slot) tapi tak pernah lengkapkan — bukan kerja baharu dari kosong, penyempurnaan apa yang dah separuh siap. #7 diletak last sebab paling besar (reka bentuk UI baharu, bukan wire data), dan PRD §28.3 sendiri kata "List mode is the canonical input; family tree can be another view over the same underlying model" — tak block calculation correctness, murni presentation layer.

**Consequence:**
- **Urutan build dicadang** (padan effort kecil→besar, dan PRD-mandated dulu daripada nice-to-have): (a) #6 rule version display (paling kecil), (b) #2 keluarkan 6 jenis agnate jauh dari UI (satu edit array, PRD literal), (c) #4+#5 profile/source endpoint+page (kecil, self-contained), (d) #3 calculation trace (medium, sentuh setiap cawangan engine), (e) #1 cucu SONS_SON/SONS_DAUGHTER (medium-besar, perlu hijab/fard/asabah baharu + golden test baharu disahkan sumber), (f) #7 family tree visual (paling besar, reka bentuk baharu).
- **Golden test gate PRD §33 TIDAK berubah** (kekal 24/25, FT-025 Munasakhat Release 2) — item dalam ADR ni luar daripada 25 golden test rasmi, ia §4.1's scope items yang berasingan.
- **Tiada perubahan pada apa yang dah documented sengaja luar-skop** — named-person mode (§9), Knowledge Centre (§29), `VERIFIED_INTERNAL` (§4.1), kes lineage sensitif (§22), PDF export (§4.2), Munasakhat/Takharuj (Release 2), profile lain (Release 3). ADR ni murni tutup gap DALAM skop V1 yang PRD sendiri dah letak, bukan buka skop baharu.
- **Direkod eksplisit supaya sesi depan tak silap anggap "Faraid V1 dah 100% siap"** — status sebenar selepas ADR-053: golden-test/calculation-correctness core solid + governance settle, tapi §4.1's senarai skop V1 sendiri belum fully closed sampai 6 item ni (atau keputusan sengaja untuk exclude mana-mana daripadanya) diselesaikan.
- `docs/PRD-faraid.md` §4.1/§6.1/§7/§8.2-8.3/§12.7/§27/§31.3 kekal reference; ADR ni authoritative untuk skop "V1 completeness audit".

---

## ADR-055: Son's son / son's daughter (cucu) engine support, Slice 1 — isolated patterns sahaja, gabungan dengan anak perempuan/bapa/datuk/saudara ditangguh Slice 2

**Status:** Accepted — dibina + verified (730/730 backend test, live browser QA kedua-dua fard-alone dan scope-guard path). Dikunci semasa sesi grilling (skill `grilling`, 2 pusingan soalan) dengan founder, 2026-08-15, terus lepas ADR-054 #1's audit finding.

**Konteks:** ADR-054 jumpa `FaraidEngine::SUPPORTED_TYPES` tak termasuk SONS_SON/SONS_DAUGHTER — PRD §12.7 eksplisit kata *"the V1 engine MUST support"* pattern cucu ni, tapi (beza daripada setiap special-case section lain dalam PRD — 'Aul, grandfather-siblings, Umariyyatain, Musytarikah, Akdariyyah, semua ada worked numeric example) §12.7 cuma describe secara kualitatif, tiada nombor pecahan konkrit. Sebelum reka apa-apa, sesi ni hantar sub-agent research (guna skill `research` punya disiplin — WebSearch/WebFetch lawan sumber rasmi) untuk sahkan nombor tepat lawan MAIS E-FARAID (`efaraid.mais.gov.my`, sumber Tier A sedia ada berdaftar `SRC-MAIS-KFARAID`/`SRC-MAIS-WARIS-FARDU`) dan Mufti WP (`SRC-MUFTIWP-ASABAH`). Hasil penuh: `docs/research/faraid-sons-daughter-verification.md`.

**Hasil research (rujuk fail penuh untuk citation tepat)**: 8 skop diverify — 7/8 Tier A terus (MAIS/Mufti WP Irsyad Fatwa Siri 754), 1 skop kecil (kondisi "no daughter" dalam rule 2/3-collective) Tier B fallback (fiqh Syafi'i standard, direkod jelas). **Verdict: konsensus fiqh klasik, TIDAK contested** — beza total daripada Akdariyyah/Wasiat Wajibah (yang genuinely dipertikai/state-dependent). Tiada jurisdiction-sensitivity dijumpai.

**Decision (dari sesi grilling):**

1. **Sumber: Tier B fallback dibenarkan untuk gap kecil** (direkod jelas, bukan silently), tak perlu semua 8 skop Tier A confirmed sebelum kod ditulis — sebab fiqh klasik consensus, bukan kelas risiko sama macam Akdariyyah.
2. **Skop build = Slice 1 sahaja: kes cucu TERPENCIL** (tiada DAUGHTER/FATHER/PATERNAL_GRANDFATHER/mana-mana saudara wujud serentak). Kombinasi dengan anak perempuan ("1/6 complement", research scenario 3/4/8) **ditangguh Slice 2** — bukan sekadar "belum diuji", tapi **fail-safe eksplisit ke `UNSUPPORTED_CASE`** (`FaraidEngine::hasSonsChildScopeConflict()`), sebab kombinasi tu, kalau dibiar tanpa guard, akan **silently miscompute** (bukan sekadar unsupported) — 3 sebab teknikal dijumpai semasa build (bukan soalan grilling, fakta code): (a) `HijabResolver`'s sibling-blocked-by-son check cuma periksa `sonCount`, bukan `sonsSonCount` — cucu lelaki patut block saudara juga tapi kod sedia ada tak buat; (b) `FardResolver::resolveAscendantMale()` (untuk FATHER/GRANDFATHER punya fixed-vs-residue split) cuma periksa `sonCount` untuk "male descendant present", bukan `sonsSonCount`; (c) kalau tak di-guard, SONS_DAUGHTER yang sepatutnya dapat 1/6 (bila DAUGHTER wujud) akan hilang terus dari result (bukan fard, bukan asabah) — invariant violation senyap. Guard letak kombinasi ni SEMUA ke `UNSUPPORTED_CASE` sehingga Slice 2 dibina+diuji dengan betul.
3. **Golden test naming: `GT-SONSDAUGHTER-00X`**, bukan `FT-0XX` — elak keliru dengan PRD's 25 golden test rasmi (§33) yang dah jadi gate reference tetap dalam semua ADR/progress.md sebelum ni.
4. **Production: enabled terus lepas golden test pass, TIADA disabled-flag** — sama treatment macam Musytarikah/Umariyyatain (bukan Akdariyyah punya permanent-flag treatment), sebab verdict research jelas "uncontroversial consensus".

**Dibina (Slice 1)**:
- `HijabResolver`: SON block SONS_SON/SONS_DAUGHTER penuh (research scenario 7, rule `HIJAB-DESCENDANT-SONSCHILD-SON-001`).
- `FardResolver`: SONS_DAUGHTER fard 1/2 (seorang) / 2/3 (ramai) — HANYA bila `sonsSonCount===0 && sonCount===0 && daughterCount===0` (research scenario 1-2; kondisi `daughterCount===0` ialah slice 1's sendiri boundary, belt-and-suspenders dengan engine-level guard).
- `AsabahResolver`: helper `allocateAgnaticPair()` sedia ada (dari ADR-049 punya SON+DAUGHTER pairing) reuse terus untuk SONS_SON+SONS_DAUGHTER (2:1) dan SONS_SON seorang (100%) — tiada logic baharu perlu, cuma rule constant baharu (research scenario 5-6).
- `FaraidEngine`: `SUPPORTED_TYPES` tambah SONS_SON/SONS_DAUGHTER; `hasSonsChildScopeConflict()` guard baharu (item #2 di atas); satu block baharu dalam `buildNormalResult()` untuk absorb residue via cucu punya asabah pairing, gated ketat `sonsSonCount > 0` sahaja (bukan `sonsSonCount || sonsDaughterCount` — kalau salah, SONS_DAUGHTER fard-only punya kes akan wrongly mark `residueAbsorbed=true` tanpa sesiapa dapat baki tu, punca bug yang ditangkap+dibetulkan semasa build, bukan lepas review).
- `Facts`/`FactsBuilder` — **tiada perubahan perlu**, `sonsSonCount`/`sonsDaughterCount` dan `hasQualifyingDescendant()` dah wujud sejak Gate 1 (nampak macam infra "menunggu" logic ni dari awal).
- 9 golden/unit test baharu (`GT-SONSDAUGHTER-001` hingga `005` + 2 interaction test [spouse-reduction, Aul] + 3 scope-guard test), semua pass first-try (nombor hand-derive dari research padan tepat dengan output engine).

**Rationale:** #2's guard yang lebih luas (bukan sekadar exclude DAUGHTER macam grilling round asal bayangkan, tapi turut exclude FATHER/GRANDFATHER/semua saudara) ialah fakta teknikal yang muncul semasa implementation, bukan keputusan baharu perlu grill semula — prinsip "fail safe over silently wrong" yang dah established sepanjang engine ni (contoh: grandfather+sibling combo, sibling-tier conflict) diaplikasi konsisten kat cucu juga. Ni padan skop asal user punya persetujuan ("kombinasi dengan DAUGHTER ditangguh") — cuma widen sikit sebab dijumpai lagi banyak kombinasi share infrastruktur yang sama (ascendant-male-distinction, sibling-blocking) yang PRD §12.7 sendiri tak explicitly cover pun.

**Consequence:**
- **Golden test gate PRD §33 tak berubah** (kekal 24/25) — `GT-SONSDAUGHTER-*` bukan sebahagian 25 golden test rasmi PRD, ia additional verification untuk item ADR-054 #1.
- **Frontend**: SONS_SON/SONS_DAUGHTER `engineSupported` flip balik `true` dalam `FARAID_HEIR_TYPES` (`frontend/src/lib/api.ts`) — dah selamat expose sebab UNSUPPORTED_CASE fail-safe sedia ada untuk kombinasi luar skop, sama bar macam heir type lain yang dah lama expose (contoh grandfather+sibling combo pun tak pernah di-hide dari UI).
- **Slice 2 (gabungan dengan DAUGHTER/FATHER/GRANDFATHER/saudara) direkod eksplisit BELUM dibina** — perlukan (a) research tambahan untuk scenario 3/4/8's "1/6 complement" exact mechanic bila gabung dengan pattern lain, (b) `HijabResolver`/`FardResolver::resolveAscendantMale()` extend untuk treat SONS_SON macam SON untuk "male descendant" purposes, (c) golden test baharu. Bukan lupa — sengaja ditangguh, boleh grill bila founder minta.
- `docs/research/faraid-sons-daughter-verification.md` didaftar sebagai sumber governance untuk Slice 1 punya nombor — belum masuk `docs/PRD-faraid.md` §38's source register rasmi (dokumen tu external/founder-authored, bukan tempat ADR sesi ni edit), tapi rujukan sah untuk `docs/adr.md`/kod punya citation.
- `docs/PRD-faraid.md` §8.2/§12.7 kekal reference; ADR ni authoritative untuk skop "cucu Slice 1" sahaja.

---

## ADR-056: Family tree visual — dibina + verified (item terakhir ADR-054's 6-item audit)

**Status:** Accepted — **dibina + verified (2026-08-16)**. Design-lock dikunci 2026-08-15 (sesi grilling, skill `grilling`, 2 pusingan soalan + 1 pusingan research kecil; item #7 daripada ADR-054's audit asal). Implementation sesi 2026-08-16 ikut spec lock penuh: `FaraidFamilyTree.tsx` satu komponen dua mod (struktur + status), wired ke Step 4 Semakan wizard 1B + toggle "Senarai | Pokok Keluarga" dalam `FaraidResultView` (semua 3 call site), CSS hand-built tanpa dependency baharu, pemetaan 3-warna ikut `HeirStatus`/`ShareMethod` sebenar. Verification penuh (`tsc`/`lint`/`build` + live QA Postgres dev): `docs/progress.md` entry 2026-08-16 — fail itu kekal sumber kebenaran. Nota: status line ini dikemaskini atas permintaan founder (2026-08-16); Decision/Rationale/Consequence di bawah tidak berubah.

**Konteks:** PRD-faraid.md gabungkan dua konsep berbeza bawah nama "family tree": §28.3's mod input alternatif ("Interactive hierarchy") dan §6.1/§28.5's elemen result screen (tunjuk status setiap waris ikut kedudukan dia dalam famili). Founder klarifikasi keperluan client sebenar semasa grilling: **bukan cara input** — konsep dia lebih kepada **preview visual read-only** yang refleksikan pilihan agent kat List mode, bukan mekanisme edit sendiri.

**Decision:**

1. **Tree = preview read-only sahaja, BUKAN input method.** List mode kekal satu-satunya cara input waris (padan PRD §28.3 sendiri: "List mode is the canonical input"). Ni sengaja tolak literal reading PRD's "family tree mode" sebagai input alternatif — sebab model data sistem ni **aggregate-count sahaja** (ADR-049 #9, contoh "3 Anak Lelaki" satu row type+count, bukan 3 individu berID) — tree input yang literal perlukan node per-individu yang model ni tak sokong. Reka fake-individu untuk paksa muat tree-input akan tambah kerumitan tanpa faedah sebenar.
2. **Muncul di 2 titik**: (a) **Step 4 Semakan** (1B estate wizard sahaja — 1A tiada step berasingan macam ni) — versi struktur sahaja (tiada warna status, sebab belum dikira), untuk agent confirm senarai waris betul sebelum "Kira & Kunci"; (b) **Result page** — semua 3 tempat yang guna `FaraidResultView.tsx` (1A kalkulator, 1B wizard Step 5, case detail page) — versi penuh dengan warna status, sebagai **toggle** bersebelahan senarai flat sedia ada (bukan gantikan, dua-dua wujud). Satu component dikongsi, dua mod (dengan/tanpa status).
3. **Bina hand-built CSS/flexbox, TIADA library baharu.** Research (WebSearch, npm registry) jumpa `react-family-tree` (stale — last publish Julai 2022) dan `relatives-tree` (layout engine kecil 3.2KB, aktif Mac 2025, MIT) — kedua-dua direka untuk **genealogy individu** (node per-orang, edge parent/child/spouse), tak padan model aggregate-category kita. Adapt data kita ke bentuk yang library ni harap (fake person-node per count) lagi rumit daripada terus tulis CSS sendiri — apatah lagi bentuk tree faraid kita **tetap/diketahui** (baris datuk-nenek → ibubapa/pasangan → si mati → anak → cucu, + adik-beradik sebelah), tak perlukan algorithm layout dinamik pun. Susun ikut baris generasi, garis penyambung guna CSS border/pseudo-element.
4. **Warna status**: 🟢 Hijau = Layak (dapat share); 🔴 Merah = Terdinding ATAU Halangan Pusaka (tak dapat — dua sebab beza, warna sama, **icon beza** untuk bezakan hijab vs impediment); 🟠 Oren = Perlu Semakan. Ni **bukan** 6 warna literal macam PRD §28.5's senarai — sebab semak kod sebenar (`HeirStatus` enum, `ShareMethod` enum) jumpa PRD's "6 status" sebenarnya gabung 2 dimensi berbeza dalam data: **status sebenar** (4 value: ELIGIBLE/BLOCKED/DISQUALIFIED/REVIEW_REQUIRED) vs **method** (FARD/ASABAH_*/SPECIAL, field berasingan, bukan status). "Eligible but reduced" pun bukan status stored — ia derived (banding `originalShare` vs `finalShare`). Keputusan: warna = 4 status sebenar (dikumpul jadi 3 kumpulan visual: hijau/merah/oren ikut founder punya framing "dapat vs tak dapat"), icon kecil tambahan atas kotak untuk "dikurangkan" (originalShare≠finalShare) dan "asabah" (method field) — bukan warna berasingan.

**Rationale:** #1's "preview sahaja" ialah founder punya klarifikasi eksplisit, bukan tafsiran — betulkan draft soalan grilling asal yang cadangkan skip terus tanpa preview langsung. #3's keputusan against library ikut fakta sebenar (research, bukan andaian): kedua-dua library genealogy yang wujud tak padan bentuk data/keperluan kita, dan salah satu stale — risiko lebih tinggi dari faedah untuk struktur tree yang fixed/kecil skop macam ni. #4's pemetaan 3-warna (bukan 6) ikut fakta struktur data sebenar (`HeirStatus`/`ShareMethod` enum) yang saya check terus dalam kod sebelum jawab, bukan reka — lebih tepat dan senang maintain berbanding cuba paksa 6 warna berasingan yang PRD punya bahasa literal cadangkan tapi data tak sokong secara semulajadi.

**Consequence:**
- **TIADA kod ditulis sesi ni** — murni design-lock, sama pattern ADR-050 (estate workflow locked before build). Sesi akan datang perlu: (0) satu component baharu `FaraidFamilyTree` (atau nama serupa) terima `heirCounts` (mod struktur) ATAU `result.heirs`/`result.blocked_heirs` (mod status) sebagai prop; (1) wire ke `FaraidEstateWizard` Step 4; (2) wire toggle dalam `FaraidResultView.tsx` (sentuh semua 3 caller automatik sebab shared); (3) live browser QA kedua-dua mod.
- **Dengan ADR ni, kesemua 6 item ADR-054's audit asal (§4.1 V1 scope gap) kini ada status jelas**: 4 dibina (trace, profile/source endpoint+page, rule version display, remote-agnate UI cut — ADR-054), 1 dibina Slice 1 + Slice 2 locked-belum-build (cucu — ADR-055), 1 design-locked-belum-build (family tree — ADR ni). Tiada lagi item PRD §4.1 yang "senyap tak dijawab" — setiap satu ada rekod keputusan eksplisit.
- `docs/PRD-faraid.md` §6.1/§7/§28.3/§28.5 kekal reference; ADR ni authoritative untuk skop "family tree visual" punya reka bentuk. Implementation timeline: sesi akan datang, bila founder minta.

---

## ADR-057: Rule explanations ("Mengapa bahagian ini?") — rule register dibina + verified, menggantikan tafsiran "raw rule-ID trail" dalam ADR-049 #10

**Status:** Accepted — **dibina + verified (2026-08-16, RuleExplanations 56 entri + endpoint + popup UI, 737/737 backend test, live QA kes baharu + snapshot lama)**. Status line dikemaskini 2026-08-16 (konvensyen status-line back-fill baharu, lihat `docs/progress.md`; keputusan dalam ADR ni tak berubah). Dikunci semasa sesi grilling (skill `grilling`, 2 pusingan soalan) dengan founder, 2026-08-16, terus lepas ADR-056 dibina.

**Konteks:** PRD-faraid.md §4.1 "In scope — Version 1" senaraikan **"explanations"** sebagai item V1; P-03 (Explainability) tetapkan setiap output mesti boleh dikesan ke satu/lebih rule ID dan bagi contoh bentuk explanation ("Reason: Anak lelaki ialah waris yang lebih hampir dan mendindingkan saudara lelaki seibu sebapa."); §28.5 "Why this result?" tentukan setiap baris waris ada expandable "Mengapa bahagian ini?" yang tunjuk rule type, condition, blocker, special-case involvement, source name. Tapi pelaksanaan sedia ada (sejak ADR-049 #10's "raw rule-ID trail cukup") cuma paparkan **rule ID mentah** dalam expander — tiada teks penerangan apa-apa. `HeirResult.explanationKeys` wujud dalam schema (PRD §24's `explanation_key`) tapi tak pernah diisi. **Fakta audit semasa grilling**: set rule ID tertutup dan kecil — ~56 total (42 PHP constant dalam resolvers + 10 `SPECIAL-*` literal dalam `FaraidEngine` + 4 `IMPEDIMENT-{TYPE}-DISQUALIFIED-001` dinamik). `faraid_rule_sources` (14 SRC-*, platform-level, tiada `organization_id`) dah wujud sebagai register source/authoriti dipaparkan di `/faraid/rule-source` (ADR-054 #5). Founder juga angkat satu idea lebih besar — letak semua rules + info faraid dalam **Platform Console** sebagai content boleh-edit — dinilai sebagai skop jauh lebih besar (lapisan content-management + governance untuk rule), **direkod sebagai future consideration, BUKAN sebahagian ADR ni**.

**Decision:**

1. **Content per rule — nama + penerangan ringkas BM.** Setiap rule ID dapat `{nama, penerangan}` dalam bentuk ayat "kenapa" (contoh gaya P-03's "Reason:"). Bukan objek penuh when/then/priority/version — itu overload untuk agent harian (PRD §24's `name` + `explanation_key` + `source_ids` shape dikekalkan, cuma guna terus `name`/text, bukan key indirection).
2. **Storage — PHP constant map dalam domain layer** (`App\Faraid\Domain\Rules\RuleExplanations.php`), zero DB, co-located dengan rule definitions. Sebab: rule = content platform deterministik, sama class dengan rule constants; tiada migration/seeder; teks senang edit (code change) bila founder nak betulkan wording. **Future consideration (tak dibina)**: migrasi ke DB/platform-console content management bila/sekiranya governance rule jadi keperluan sebenar.
3. **Transport — endpoint register baharu `GET /api/faraid/rules`**, platform-level, balas keseluruhan register (≈56 entri, ~10-20KB). Frontend fetch sekali (module-level cache) + lookup by `rule_id`. **Bukan** inline dalam `result_json` — sebab case detail baca snapshot immutabel: kes lama yang disimpan sebelum feature ni takkan bawa field explanation, dan endpoint cover snapshot lama juga. **Bukan** hardcode dalam frontend — elak dua sumber kebenaran.
4. **Source citations — setiap rule ada `source_ids`** dipapar sebagai link ke `/faraid/rule-source` (register SRC-* sedia ada). Murah (PRD §24 dah letak `source_ids` dalam rule schema), mengukuhkan governance ADR-053 (ejen double-verify), sambung dengan page yang dah wujud.
5. **UI — popup, bukan inline expand.** Setiap waris kekal SATU butang "Mengapa bahagian ini?" → buka **popup** (reuse `Modal` sedia ada, pattern sama `FormulaInfo` dalam Calculators) yang senaraikan SEMUA rule waris tu (satu entri per rule — Q8 locked). Setiap entri tunjuk: **rule ID** (kekal, untuk audit ADR-053) + **nama** + **penerangan BM** + **source link**. Popup dipilih atas inline expand sebab expand dalam senarai panjangkan scroll yang menyusahkan (founder, Q7) — dan sepadan pattern modal sedia ada dalam codebase.
6. **Bahasa — BM sahaja.** Semua UI result faraid dah BM, agent Malaysia, PRD §8.5 punya Malay UI mapping. Tiada matriks terjemahan BM/EN.
7. **Liputan — semua ~56 rule** (FARD/HIJAB/ASABAH/SPECIAL/RESIDUE/IMPEDIMENT), termasuk rule untuk waris blocked/disqualified (expander sedia ada memang tunjuk `rule_ids` untuk semua status). Set tertutup kecil; liputan separuh akan nampak "patah".
8. **Page `/faraid/rule-source` tak berubah** — kekal untuk source register sahaja. Explanation hanya dalam result view. (Senarai rule penuh di page tu = nice-to-have, bukan skop.)
9. **Supersede/expand ADR-049 #10** — ADR-049 #10's "raw rule-ID trail cukup buat sekarang" digantikan dengan register penuh. ADR-049 #10's keputusan lain (Knowledge Centre 16-artikel kekal luar skop, Akdariyyah flag, dll) **tidak berubah**.
10. **Authoring — 56 entri ditulis dalam sesi build**, sumber dari PRD §12-18 (deskripsi + worked examples) + docblock kod, setiap entri ada `source_ids` → auditable. Bukan gate rehat untuk review founder (teks PHP map senang betulkan kemudian).

**Rationale:** #1/#2/#3's pemisahan (content code-side, endpoint transport, lookup-by-rule_id) adalah gabungan paling kecil yang penuhi PRD §4.1 "explanations" tanpa buka semula keputusan ADR-049 #10's deferral Knowledge Centre. #3's keputusan endpoint (bukan inline, bukan hardcode) dipaksa oleh fakta snapshot immutabel — sama class keputusan dengan ADR-056's "why a shared component" — kalau content inline dalam `result_json`, kes lama langsung tiada explanation, dan kalau hardcode frontend, dua sumber kebenaran untuk content yang sepatutnya server-authoritative. #5's popup ialah keputusan founder eksplisit (Q7: inline expand menyusahkan sebab scroll) — dan reuse `Modal`/pattern `FormulaInfo` elak komponen modal baharu. **Soalan prestasi founder ("memberatkan queue bila beratus agent serentak?") dijawab dan direkod**: feature ni hampir zero beban — register statik fetch sekali per client session (cacheable, `Cache-Control: public, immutable`), popup render dari memori client (zero network per buka), dan **tiada kaitan langsung dengan `queue:work`** (Faraid calculation synchronous per-request, register read-only; queue hanya urus job async sedia ada — document extraction, chunking, reliability sweep). Beban dominan sistem kekal `/api/retrieve` (pgvector + LLM) dan engine `calculate`, jauh melebihi satu GET statik 10-20KB.

**Consequence:**
- **TIADA kod ditulis sesi ni** — murni design-lock. Sesi build akan datang (urutkan ikut kebergantungan): (0) `App\Faraid\Domain\Rules\RuleExplanations.php` — author semua ~56 entri (nama + penerangan BM + `source_ids`) dari PRD §12-18 + docblock, + unit test (liputan penuh: setiap rule ID yang wujud ada entri, dan tak ada entri orphan); (1) `GET /api/faraid/rules` di `FaraidController` + Feature test (org-gate sama `module:faraid_calculator`? — keputusan: **platform-level, tiada gating per-org** sebab content sama untuk semua org, tapi route letak dalam group `api` biasa; kalau gated, org tanpa module tak boleh explain rule yang dia nampak dalam result — jadi TIDAK digate, sama reasoning `faraid_rule_sources`); (2) frontend — `api.ts` types + fetch/cache register, popup "Mengapa bahagian ini?" dalam `FaraidResultView` (ganti expander rule-ID sedia ada, satu entri per rule); (3) verify — `tsc`/`lint`/`build` + live browser QA (kes baharu + snapshot lama, kedua-dua perlu explain).
- **Golden test gate PRD §33 TIDAK berubah** (kekal 24/25, FT-025 Munasakhat Release 2) — feature ni presentation layer, bukan perubahan engine/kalkulasi.
- **Future consideration direkod (tak dibina)**: Platform Console rule content-management (rules + info faraid sebagai content DB boleh-edit, versioning/governance) — skop besar, bersebelahan konsep Knowledge Centre (PRD §29, ditangguh); grill berasingan bila founder mahu.
- **Relation dengan baki V1/Release**: bebas sepenuhnya dari cucu Slice 2 (ADR-055, perlu research) dan Release 2 Munasakhat/Takharuj (PRD §4.2) — additive sahaja; bila rule baharu ditambah kemudian (Slice 2/Munasakhat), register cuma perlu entri baharu, infrastruktur tak berubah.
- `docs/PRD-faraid.md` §4.1/P-03/§24/§28.5 kekal reference; ADR ni authoritative untuk skop "rule explanations". ADR-049 #10's tafsiran raw-ID trail disupersede untuk bahagian explanation sahaja.

---

## ADR-058: VERIFIED_INTERNAL — reviewer workflow, item terakhir PRD §4.1 "Case governance" V1

**Status:** Accepted — design-lock + dibina (2026-08-16, migration + controller verify/review-queue + page `/faraid/review` + badge, 752/752 backend test, live QA org 5). Dikunci semasa sesi grilling (skill `grilling`, 2 pusingan soalan) dengan founder, 2026-08-16. Status line dikemaskini ikut konvensyen status-line back-fill (lihat `docs/progress.md`); Decision/Rationale/Consequence di bawah tidak berubah.

**Konteks:** PRD §4.1's "Case governance" senaraikan 4 status: `DRAFT`, `CALCULATED`, `REVIEW_REQUIRED`, dan `VERIFIED_INTERNAL if the user's organisation later has a qualified reviewer`. Tiga pertama built (ADR-049/050) tapi `VERIFIED_INTERNAL` cuma wujud dalam docs — tiada kod, tiada enum, tiada route, tiada column. `faraid_cases.status` ialah enum `draft|calculated|review_required`; satu-satunya laman tulis status ialah ternary engine (`calculate()`/`lock()`) — belum pernah ada status write yang dimulakan manusia. Bar pemilikan hari ini (`owner_id === auth()->id()`) bermakna setiap bukan-owner dapat 403 — reviewer ≠ owner, jadi workflow ni ialah tempat pertama yang mesti pecahkan bar tu secara sedar (dalam sempadan tenant yang selamat: `OrganizationScope` global scope kekal, leader org A tak boleh sentuh kes org B). ADR-053 establish postur "internal-use, ejen double-verify, tiada external Syariah sign-off" — `VERIFIED_INTERNAL` ialah mekanisme "org kemudian ada reviewer berkelayakan" yang PRD sebut.

**Decision (dari sesi grilling):**

1. **Siapa verify — sebarang `role=leader` dalam org** (Q1). Tiada role `reviewer` baharu. Padan postur ADR-053; org kecil selalunya cuma ada satu leader. Lapisan kedua (independence — reviewer tak boleh jadi owner) ditangguh sehingga ada ramai leader; `reviewed_by` direkod jadi audit boleh sahkan nanti.
2. **Status layak diverify — `calculated` DAN `review_required`, asalkan `isLocked()` (snapshot wujud)** (Q2). Draft dan sudah-`verified_internal` tak boleh. `draft` tak pernah dikira; sudah-verified = sudah final. Verify = "saya dah semak", bukan cuma "saya resolve kes bermasalah".
3. **Permukaan review — endpoint dedicated `GET /faraid/review-queue`** (leader-only, org-scoped, kes layak sahaja: status `review_required`/`calculated` + isLocked, `review_required` dulu) + page baharu `/faraid/review` (Q3/Q6). Tidak mengubah semantik `index()` yang owner-scoped. Satu permukaan untuk semua yang boleh diverify — elak dua surface.
4. **Rekod — `reviewed_by` (FK users, nullable), `reviewed_at` (nullable), `review_note` (nullable text)** (Q4). Audit trail penuh, padan budaya audit repo + semangat "source_confirmation" PRD §9.
5. **Re-lock membersihkan verification** (Q5): bila kes yang `verified_internal` di-`lock()` semula (estate facts berubah), `lock()` reset `reviewed_by`/`reviewed_at`/`review_note` ke null dan status dikira semula dari engine. Verification ialah point-in-time stamp atas snapshot tertentu — snapshot lama yang diverify kekal immutabel dalam sejarah; kes yang "dikira semula" perlukan verify baharu. Tiada endpoint `unverify` eksplisit — re-lock ialah laluan pembetulan (ADR-050's own sanctioned correction path).
6. **Self-verify dibenarkan** (Q7) — leader boleh verify kes sendiri. Keputusan pragmatik: org leader-solo wujud; blok self-verify jadikan feature mati. Independence boleh dikunci kemudian (Q1's layer 2).
7. **UI** (Q9): status `verified_internal` → label **"Disahkan"**, warna tersendiri (bukan hijau `calculated` — verified ialah lapisan atasnya). Butang **"Sahkan"** (modal kecil: textarea `review_note` optional + butang) pada queue page DAN case detail, hanya untuk viewer `role=leader` + status layak + isLocked. Badge + nama reviewer + tarikh + note dipapar pada case detail kepada SEMUA role (agent perlu tahu kes dah disahkan). Nav: sub-item baharu `{ name: "Semakan", path: "/faraid/review", leaderOnly: true }` dalam kumpulan Faraid Calculator — infra `leaderOnly` sub-item dah wujud (navItems.tsx, pattern Training Types). Route backend juga gated `leader` middleware — agent kena 403 walau browse terus.

**Rationale:** #1/#6 (leader sahaja + self-verify dibenarkan) ialah satu keputusan tentang realiti org Nakhoda: satu leader, beberapa agent, ADR-053's double-verify disandarkan pada manusia yang berpengetahuan dalam org — bukan pada role baharu yang tak wujud. #3's permukaan dedicated (bukan extend `index()`) elak mengubah semantik owner-scoped yang `index()` dah ada dan kunci semua keputusan pemilikan pada satu tempat. #5's "re-lock sebagai satu-satunya laluan pembetulan" ikut disiplin ADR-050 sedia ada — status `verified_internal` yang sudah dilepaskan tak boleh dibatalkan tanpa kes itu benar-benar dikira semula, jadi pembatalan selalu disertakan kiraan baru (bukan cuma "saya salah tekan"). #7's "badge nampak oleh agent juga" penting — `VERIFIED_INTERNAL` ialah signal ketenangan untuk agent yang guna hasilnya, bukan cuma status dalaman leader. Pemecahan bar pemilikan (#3's org-scope untuk leader) selamat kerana `OrganizationScope` global scope masih enforce tenant isolation — leader A tak pernah nampak org B; apa yang berubah cuma "sesiapa dalam org boleh review kes sesiapa dalam org", bukan "cross-org".

**Consequence:**
- **Migration**: widen `faraid_cases.status` CHECK constraint ke `['draft', 'calculated', 'review_required', 'verified_internal']` (pattern pgsql DROP/ADD, sama seperti `users_role_check` ADR-044) + 3 column baharu (`reviewed_by` nullable FK `users` nullOnDelete, `reviewed_at` nullable timestamp, `review_note` nullable text).
- **`FaraidController`**: `reviewQueue()` (leader-only, org-scoped via global scope, filter status + isLocked, `review_required` dulu, paginate sama pattern `index()`); `verify()` (validate isLocked + status layak + leader, set `status=verified_internal` + `reviewed_by`/`reviewed_at`/`review_note`, return case); `lock()` diubah untuk reset verification fields; serialization case termasuk 3 field baharu + `reviewed_by` name (relation).
- **Routes**: `GET /faraid/review-queue` + `POST /faraid/cases/{faraidCase}/verify` dalam group `module:faraid_calculator` + middleware `leader`. Tiada kaitan dengan `module:faraid_estate` — kes 1A (`calculate()`) dan 1B (`lock()`) kedua-dua hidup bawah `faraid_calculator`.
- **Frontend**: `api.ts` — union status tambah `"verified_internal"`, field `reviewed_by`/`reviewed_at`/`review_note`/`reviewed_by_name`, `listFaraidReviewQueue()` + `verifyFaraidCase()`; `STATUS_LABEL`/`STATUS_COLOR` map (ekshaustif — tambah status baru = compile error kalau tertinggal, bagus) dalam `FaraidCasesManager` + `FaraidCaseDetailClient`; page baharu `/faraid/review` (senarai queue + modal verify); butang "Sahkan" pada case detail untuk leader; badge reviewer pada detail.
- **Golden test gate PRD §33 TIDAK berubah** (kekal 24/25, FT-025 Release 2) — ini case-governance workflow, bukan perubahan kalkulasi.
- **Baki PRD §4.1 V1 yang ungrilled selepas ADR ni**: cuma cucu Slice 2 (ADR-059, sesi sama) dan named-person mode. Release 2 (Munasakhat/Takharuj) kekal pre-authorized-perlu-grill.
- `docs/PRD-faraid.md` §4.1/§35 (error/review model) kekal reference; ADR ni authoritative untuk skop "VERIFIED_INTERNAL reviewer workflow".

---

## ADR-059: Cucu Slice 2 — son's daughter 1/6 complement dengan anak perempuan + compound asabah (PRD §12.7 research scenario 3/4/5)

**Status:** Accepted — design-lock + dibina (2026-08-16, `FardResolver` complement + guard narrow + scenario-4 blocked + 7 golden test baharu GT-SONSDAUGHTER-006..012, 752/752 backend test). Dikunci semasa sesi grilling (skill `grilling`, 1 pusingan soalan + delegasi design ke agent, founder sahkan ikut syor) dengan founder, 2026-08-16. Status line dikemaskini ikut konvensyen status-line back-fill; Decision/Rationale/Consequence di bawah tidak berubah.

**Konteks:** ADR-055 dibina Slice 1 sahaja — kes cucu terpencil (tanpa DAUGHTER/FATHER/PATERNAL_GRANDFATHER/saudara), semua kombinasi lain fail-safe `UNSUPPORTED_CASE` melalui `FaraidEngine::hasSonsChildScopeConflict()`. Slice 2 direkod sebagai: perlukan (a) research tambahan untuk scenario 3/4/8's "1/6 complement" exact mechanic, (b) extend `HijabResolver`/`FardResolver::resolveAscendantMale()` untuk treat SONS_SON sebagai "male descendant", (c) golden test baharu. Research penuh: `docs/research/faraid-sons-daughter-verification.md` (8 scenario, semua Tier A/consensus kecuali satu compound Tier B). Verdict research: ini bukan Akdariyyah-style contested — mekanik fardu-Qur'anik + asabah bi al-ghairi biasa, common kepada semua mazhab Sunni, boleh ship enabled terus (bukan flag-disabled).

**Hasil research (rujuk fail untuk citation penuh):**
- Scenario 3 (1 DAUGHTER + 1+ SONS_DAUGHTER, tiada SON/SONS_SON): DAUGHTER 1/2, SONS_DAUGHTER pool **1/6** (fixed complement, berkongsi sama rata tak kira bilangan) — Tier A.
- Scenario 4 (2+ DAUGHTER + 1+ SONS_DAUGHTER, tiada SON/SONS_SON): SONS_DAUGHTER **0** — MAIS klasifikasikan sebagai pendindingan-kurang yang dikurangkan ke floor (arithmetic exhaustion), **BUKAN** rule hijab hirman yang berasingan ("anak lelaki mendindingkan cucu" ialah satu-satunya hijab total dalam famili ni). Tiada branch `hijab_by_daughter`.
- Scenario 5 (SONS_SON + SONS_DAUGHTER, DAUGHTER hadir): baki lepas DAUGHTER's fixed share dibahagi asabah bi al-ghairi 2:1 — asabah mechanics sedia ada dalam `AsabahResolver::allocateAgnaticPair()` generic, tinggal release guard.
- Compound (2+ DAUGHTER + SONS_SON + SONS_DAUGHTER): DAUGHTER 2/3, baki 1/3 asabah 2:1 (SONS_SON 2/9, SONS_DAUGHTER 1/9) — **Tier B** (mekanik ikut terus dari scenario 5 + fixed-then-residue sequencing, bukan literal page MAIS), perlukan sign-off founder (postur ADR-053 double-verify).

**Decision (dari sesi grilling):**

1. **Skop unlock = interaksi DAUGHTER+cucu sahaja** (scenario 3/4/5) (Q1). FATHER/PATERNAL_GRANDFATHER/saudara+cucu **KEKAL `UNSUPPORTED_CASE`** — research tak cover kombinasi tu, tiada golden source. Guard `hasSonsChildScopeConflict()` dikepit (buang `daughterCount` sahaja), bukan dibuang — `resolveAscendantMale()`/sibling-block bug yang ADR-055 noted tak menjadi reachable. Disiplin sama macam seluruh engine: "anything outside verified scope fails safely."
2. **Compound Tier B masuk sebagai golden test** dengan sign-off founder (Q2) — mekanik tak contested (asabah bi al-ghairi + fixed-then-residue), cuma tak di-fetch berasingan di MAIS. Rujuk source scenario 5 + sequencing dalam test comment.
3. **Scenario 4 (cucu → 0) direkod sebagai BLOCKED dalam `blockedHeirs`** (Q3): `blockedBy=DAUGHTER`, rule text jelas "2/3 ceiling dah penuh dikonsumsi anak perempuan — exhaustion aritmetik (pendindingan-kurang ke floor), BUKAN hijab". Jaga invariant PRD §28.5 "never hide blocked heirs" + bagi hook untuk "Mengapa bahagian ini?" (ADR-057). Ini rekod output untuk paparan/penjelasan — bukan branch hijab dalam pengiraan; kiraan tetap melalui fard-pool generic (research §8's practical implication dipatuhi).
4. **Pengiraan: tiada branch hijab_by_daughter** — SONS_DAUGHTER eligibility ialah output logik fard-share-and-residue biasa yang didorong DAUGHTER count + SONS_SON presence. FardResolver emit share complement (scenario 3) atau tiada share langsung (scenario 4, di-record blocked oleh engine). Asabah side dah generic.
5. **Ship enabled terus** — sama bar macam Slice 1 (Musytarikah/Umariyyatain), sebab verdict research consensus klasik, bukan contested.

**Dibina:**
- `FardResolver`: const baharu `RULE_SONS_DAUGHTER_COMPLEMENT = 'FARD-SONS_DAUGHTER-COMPLEMENT-001'` (1/6 bila `daughterCount===1 && sonsDaughterCount>0 && sonsSonCount===0 && sonCount===0`) + const `RULE_SONS_DAUGHTER_EXHAUSTED = 'FARD-SONS_DAUGHTER-EXHAUSTED-001'` + helper `sonsDaughterPoolExhausted(Facts): bool` (scenario-4 condition). Gate slice-1 sedia ada (1/2/2/3 isolated) kekal.
- `FaraidEngine`: `hasSonsChildScopeConflict()` dibuang `daughterCount` (guard dikepit), warning text dikemas kini; selepas `FardResolver::resolve()` dan `HijabResolver::resolve()`, kalau `sonsDaughterPoolExhausted()` → push BLOCKED SONS_DAUGHTER ke `$blockedHeirs` (sebelum cawangan Aul/normal, jadi kedua-dua path dapat). `VERSION` naik 1.0.0 → 1.1.0 (docblock: "bump whenever a resolver's logic changes").
- `RuleExplanations.php`: +2 entri (COMPLEMENT + EXHAUSTED) — `RuleExplanationsTest` derive set dari reflection, jadi enforcement automatik.
- 7 golden test baharu `GT-SONSDAUGHTER-006`..`012` (scenario 3 ×2 [count variant], scenario 4, compound ×2 [DAUGHTER=1 dan 2+], Aul-with-complement [husband 1/4 + mother 1/6 + daughter 1/2 + cucu 1/6 = 13/12 → Aul; mekanik engine generik, bukan hukum baharu], scope-guard [FATHER+cucu dan saudara+cucu kekal UNSUPPORTED_CASE]).

**Rationale:** #1's kepit guard (bukan unlock semua) ialah keputusan paling penting — research cuma bagi nombor golden untuk DAUGHTER set; FATHER/GRANDFATHER/saudara+cucu memang classical-consensus juga, tapi disiplin golden-test-before-enable (PRD §12.7: "All deeper-generation combinations must have explicit golden tests before enabled") bermakna tanpa nombor sumber-verified, biar mereka fail-safe. #3's "rekod blocked untuk paparan, bukan branch pengiraan" selesaikan tegangan antara research §8 (jangan cipta hijab_by_daughter flag) dengan PRD §28.5 (jangan sembunyikan waris yang tersekat): mekanisme kiraan bersih (generic fard-pool, zero menghasilkan tiada share), cuma paparan merekod outcome zero sebagai BLOCKED dengan teks yang jelas ia exhaustion, bukan hijab. #2's Tier B sign-off ialah aplikasi postur ADR-053 — founder terima tanggungjawab double-verify untuk satu compound yang mekaniknya tak contested.

**Consequence:**
- **Golden test gate PRD §33 TIDAK berubah** (kekal 24/25, FT-025 Release 2) — `GT-SONSDAUGHTER-*` ialah suite tambahan (ADR-054 #1's verification), bukan 25 golden test rasmi.
- **Frontend TIDAK berubah** — SONS_SON/SONS_DAUGHTER dah `engineSupported: true` sejak ADR-055; kombos yang baru disokong dah expose. RuleExplanations register dapat 2 entri baharu (tiada UI change — popup auto-lookup).
- **Masih dilindungi guard (UNSUPPORTED_CASE)**: FATHER + cucu, PATERNAL_GRANDFATHER + cucu, mana-mana saudara + cucu. Boleh grill Slice 3 bila founder mahu (perlu research + golden source + `resolveAscendantMale()`/sibling-block extension).
- `docs/research/faraid-sons-daughter-verification.md` kekal sumber governance untuk nombor Slice 2; `docs/PRD-faraid.md` §8.2/§12.7 kekal reference; ADR ni authoritative untuk skop "cucu Slice 2". ADR-055 kekal authoritative untuk Slice 1.

---

## ADR-060: Named-person mode — heir input per-individu dengan person-level facts (religion/lineage/alive), item PRD §4.1 V1 terakhir, additive di atas quick mode

**Status:** Accepted — design-lock + dibina + verified (2026-08-16, `NamedHeirInput` + expansion layer + `mode` column + person columns + `FaraidNamedHeirEditor` + per-individu result, 781/781 backend test, `tsc`/`lint`/`build` clean, live QA org 5). Dikunci semasa sesi grilling penuh (skill `grilling`, 3 pusingan soalan, 15 keputusan) dengan founder, 2026-08-16. Status line dikemaskini ikut konvensyen status-line back-fill (lihat `docs/progress.md`); Decision/Rationale/Consequence di bawah tidak berubah.

**Konteks:** PRD §4.1 "Core calculator" senaraikan **"optional named-person mode"** sebagai satu-satunya item V1 yang belum pernah digrill — setiap ADR sebelum ni (ADR-049 #9, ADR-050, ADR-051, ADR-052, ADR-054) merekodkan named-person/person-level fact model sebagai sengaja diluar skop mereka, dan `docs/progress.md` (2026-08-16 follow-up #5) menandakan ia item V1 ungrilled terakhir selepas ADR-058/059. Hari ini input heir ialah aggregate-count (`HeirInput{type, count, ?impediment_type, ?impediment_determination}`) — impediment di peringkat entry (terpakai untuk keseluruhan count entry), `faraid_case_heirs` tiada column nama/person, `Facts` engine 100% count-based, FT-021/FT-022 (disqualify confirmed + dispute→REVIEW_REQUIRED) sudah built di entry level. PRD §9 (person-level factual status) spec per-individu: `person_id/name/sex/alive_at_death/religion_status/lineage_status/impediment_status/impediment_type/source_confirmation`; §30.2 spec `faraid_case_heirs` bawa column person; §32.1 spec 2 invariant named-person ("same named person cannot appear twice", "person marked dead before deceased cannot be counted"); §8.2 note 4 ("CASE_MODE may expand any aggregate count into named person records without changing the underlying heir taxonomy"). PRD §5 Persona B (estate administrator) memerlukan named heirs. Founder ingin kedua-dua mode kekal — quick (default) dan named (opt-in per-case), agent pilih sendiri.

**Decision (dari sesi grilling):**

1. **BUILD, additive — bukan penggantian** (Q1). Quick mode kekal default dan zero behaviour change. Named mode = mode tambahan yang agent pilih per-case. PRD label item ini "optional" tapi PRD Persona B memang spec named heirs; cut meninggalkan V1 dengan "optional" yang tak pernah dijawab.
2. **Kedua-dua 1A + 1B** (Q2). Kedua-dua surface kongsi grid input waris (`FaraidHeirInputGrid`), expansion atas grid kongsi bermakna kos nyaris sama; kes dengan beza agama/halangan selalunya kes family sebenar yang perlukan detail harta (1B), tapi 1A (kalkulator laju) juga boleh perlukan dia untuk kes ringkas berbangkit.
3. **Set fakta per-person V1 = subset minimum yang bermakna** (Q3): `name` (optional), `alive_at_death` (YES/NO/UNKNOWN), `religion_status` (MUSLIM/NON_MUSLIM/DISPUTED/UNKNOWN), `lineage_status` (CONFIRMED/DISPUTED/UNKNOWN), + impediment sedia ada (`impediment_type`/`impediment_determination`). **Dibuang**: `sex` (redundant — `heir_type` dah encode SON=male/DAUGHTER=female), `source_confirmation` (defer ke Phase 2/practitioner), `person_id` (tiada master person record dalam V1).
4. **Fakta DISPUTED/UNKNOWN → REVIEW_REQUIRED SELURUH KES** (Q4). Konsisten FT-022/ADR-051 ("no final share is issued based on a guess"). Per-heir partial risko: agent boleh abai satu fakta dipertikai dan terima nombor berdasarkan tekaan untuk waris lain.
5. **`faraid_cases.mode` column baharu** (`quick`|`named`, default `quick`) (Q5). Agent pilih masa cipta case; **beku lepas lock** (sama pattern deceased_gender/heirs freeze). Quick mode default = zero behaviour change.
6. **Schema: lebar `faraid_case_heirs`, bukan table berasingan** (Q6). Column nullable baharu: `person_name`, `alive_at_death_status`, `religion_status`, `lineage_status`. Row aggregate kekal `count=N` tanpa person fields; row named = `count=1` + person fields. Ikut PRD §30.2 literal ("For anonymous quick cases, aggregate counts may be stored instead of person names"), tiada join baharu, `heirsMatchExisting()` freeze check sedia ada terus terpakai.
7. **Input model domain: `NamedHeirInput` value object baharu BERASINGAN** — bukan bengkakkan `HeirInput` (Q7). Bawa `type`, `name`, `aliveAtDeath`, `religionStatus`, `lineageStatus`, `?impedimentType`, `?impedimentDetermination`. `CalculationInput` terima kedua-dua jenis. **Expansion layer** (dalam `CalculationInput`/`FactsBuilder`) normalisikan named person ke bentuk engine sedia ada: hidup+Muslim+confirmed → masuk `heirCounts`; NON_MUSLIM confirmed → DISQUALIFIED (jalan sama impediment); fakta DISPUTED/UNKNOWN → REVIEW_REQUIRED. **Resolvers (hijab/fard/asabah) ZERO sentuh** — kekuatan utama reka bentuk.
8. **NON_MUSLIM confirmed → reuse `IMPEDIMENT-DIFFERENT_RELIGION-DISQUALIFIED-001`** (Q8). Semantik sama (bukan Islam tak dapat harta si mati Islam, PRD §13.2). Rule register tak naik, trace/explanation terus berfungsi.
9. **`alive_at_death=NO` → INPUT_ERROR, bukan senyap buang** (Q9). §32.1 invariant memang validation. Senyap buang bahaya — agent tak perasan count berubah. Mesej jelas paksa betulkan.
10. **UI named mode = editor senarai orang** (Q10). Setiap row = satu orang (`name` optional, `heir_type`, `alive_at_death`, `religion_status`, `lineage_status`, + impediment optional). Di named mode, grid count **digantikan** editor ini. Toggle `Pantas | Bernama` di atas. Komponen dikongsi 1A & 1B.
11. **Result per-individu dalam named mode** (Q11). Setiap `NamedHeirInput` jana `HeirResult` sendiri dengan field `name` baharu. Result list, family tree, case detail papar nama. Quick mode kekal grouped (zero change). Kos kecil: `serializeHeir()` tambah `name` nullable; `FaraidFamilyTree` (ADR-056) dah bina satu node per result — dapat nama free.
12. **Duplikat = sama `heir_type` DAN sama non-null `name` → INPUT_ERROR** (Q12). Person tanpa nama jenis sama dianggap individu berbeza (setara count, tak dapat detect & tak perlu). Mesej jelas.
13. **`FaraidImpedimentDeclarations` kekal untuk quick mode sahaja** (Q13). Named mode bawa impediment dalam row orang; section berasingan tak wujud di named mode.
14. **Paparan: nama + status badge utama; fakta mentah di view input/semakan** (Q14). Result/case detail tak badge setiap fakta — fakta dah "diselesaikan" jadi status (NON_MUSLIM→DISQUALIFIED, DISPUTED→REVIEW_REQUIRED). Wizard step 4 / draft case detail tunjuk fakta mentah — di situ agent/reviewer perlu nampak isytihar.
15. **Engine VERSION TIDAK naik** (Q15). Expansion terjadi SEBELUM engine, resolvers zero sentuh, DISQUALIFIED/REVIEW_REQUIRED jalan sama FT-021/022 yang dah wujud. Math tak berubah — cuma input-layer normalisasi + validation baharu. Snapshot lama kekal sah & comparable.

**Rationale:** #1-2 (build additive, kedua-dua surface) ialah jawapan kepada realiti Persona B dan struktur kongsi grid — named mode bukan feature baru yang memerlukan permukaan baru, ia bentuk input kedua atas grid yang sama. #3's subset (buang sex/source_confirmation/person_id) ialah disiplin "minimum yang bermakna" yang sama digunakan ADR-051 (impediment entry-level sebagai kepingan kecil): setiap field V1 mesti mengubah entitlement atau mencetus review, bukan sekadar metadata yang tak ada consumer. #4's whole-case REVIEW_REQUIRED ikut logik FT-022 sedia ada dan elak "angka sebahagian-berdasarkan-tekaan". #6-7 (lebar table + `NamedHeirInput` berasingan + expansion layer) ialah keputusan architecture paling penting: dengan normalisasi di `CalculationInput`/`FactsBuilder`, seluruh engine (hijab/fard/asabah/special/residue) dan 24/25 golden test tak berubah, dan FT-021/022 yang dah built jadi mekanisme DISQUALIFIED/REVIEW_REQUIRED yang sama — named mode secara teknikal "cuma" pintu masuk kedua ke pipeline yang sama. #9's INPUT_ERROR (bukan senyap buang) dan #12's definisi duplikat jelas (name+heir_type, bukan person_id yang dibuang) menutup dua invariant §32.1 dengan semantik yang tak ambigu. #15's tak-naik-VERSION konsisten dengan docblock "bump whenever a resolver's logic changes" — tiada logic resolver berubah.

**Consequence:**
- **Migration**: 2 migration baharu — (a) `faraid_cases.mode` (enum `quick`|`named`, default `quick`); (b) `faraid_case_heirs` + 4 column nullable (`person_name` string, `alive_at_death_status` string, `religion_status` string, `lineage_status` string). Semua kes sedia ada = `quick`, tiada backfill data.
- **Domain**: `NamedHeirInput` baharu (sebaris `HeirInput`); `CalculationInput` terima `NamedHeirInput[]` + expansion layer (hidup+Muslim+confirmed → `heirCounts`; NON_MUSLIM confirmed → DISQUALIFIED pathway; DISPUTED/UNKNOWN → whole-case REVIEW_REQUIRED; `alive_at_death=NO` dan duplicate name+type → `INPUT_ERROR`); `HeirResult`/`CalculationResult` bawa `name` nullable; `serializeHeir()` tambah `name`. Resolvers ZERO sentuh, engine `VERSION` kekal 1.1.0.
- **API**: `buildInput()` validation terima dua bentuk — `heirs[]` (quick) atau `named_heirs[]` (named); `mode` field dalam `store()`/`update()`/`calculate()`; `serializeInput()` tambah `named_heirs` ke `input_json` snapshot. Case response termasuk `mode`.
- **Frontend**: `FaraidNamedHeirEditor` (komponen baharu, kongsi 1A `FaraidCalculatorForm` + 1B `FaraidEstateWizard` step 3) menggantikan grid di named mode; toggle `Pantas | Bernama`; `api.ts` — type `FaraidNamedHeirInput`, union `heirs` untuk payload, `FaraidHeirResult.name`; result list + `FaraidFamilyTree` papar nama; wizard step 4 + draft case detail tunjuk fakta mentah. `FaraidImpedimentDeclarations` kekal untuk quick mode sahaja.
- **Tests**: suite baharu — expansion (named→count/DISQUALIFIED/REVIEW_REQUIRED), duplicate name+type INPUT_ERROR, alive=NO INPUT_ERROR, per-individu result, API round-trip `named_heirs`, mode freeze selepas lock. Golden test gate PRD §33 TIDAK berubah (kekal 24/25, FT-025 Release 2). FT-021/022 sedia ada kekal lulus (entry-level path tak disentuh).
- **VERIFIED_INTERNAL (ADR-058) terpakai tanpa perubahan** — kes named masuk review queue macam biasa; reviewer lihat fakta mentah di draft/detail.
- **Ini menutup item PRD §4.1 V1 terakhir yang ungrilled.** Release 2 (Munasakhat/Takharuj) kekal pre-authorized-perlu-grill.
- `docs/PRD-faraid.md` §8.2/§9/§30/§32.1 kekal reference; ADR ni authoritative untuk skop "named-person mode". ADR-049 #9's "aggregate-count sahaja" reading disupersede untuk input heir — quick mode kekal aggregate, named mode ialah expansion yang PRD §8.2 note 4 sendiri benarkan.

---

## ADR-061: Release 2 — Munasakhat (chained estate) + Takharuj (post-entitlement settlement) workflow

**Status:** Accepted — dikunci semasa sesi grilling (skill `grilling`) dengan founder, 2026-08-16, selepas ADR-060. Release 2 ialah kerja Faraid terakhir yang tinggal (pre-authorized ADR-053, perlu grill — ini grill tu). Research subagent terhadap sumber rasmi Malaysia (MAIS e-Faraid, Jabatan Mufti Selangor, Mufti WP) dijalankan untuk butiran Takharuj — ringkasan penuh di `docs/research/takharuj-verification.md`, source-tier 1/2/3 dicatat di situ. **Dibina + verified** (2026-08-16, 6/6 slice, 820/820 backend test, golden test gate 25/25, live QA org 5) — ringkasan build penuh di `docs/progress.md`; Decision/Rationale/Consequence di bawah tidak berubah.

**Konteks:** PRD §49 senaraikan Release 2 = Munasakhat, Takharuj, reviewer workflow, report/export. Reviewer workflow dah built (ADR-058 VERIFIED_INTERNAL). FT-025 (golden test terakhir PRD §33) ialah "Munasakhat linkage" — Case A entitlement kekal immutable, entitlement X jadi asset Case B, no value duplicated/lost — gate kini 24/25. PRD §20 (Munasakhat) spec linked estate cases (`parent_case_id`/`origin_entitlement_id`/`death_sequence`), larang flatten multi-death jadi satu heir list, dan §20.3 kata "V1 may display educational content and detect... full chained monetary settlement is Phase 2" — Release 2 ITU Phase 2. PRD §21 (Takharuj) spec post-entitlement workflow: kira faraid asal → freeze snapshot → record consensual settlement → final settlement view; §21.2 wajib "explicit consent data for all parties"; §21.3 model `settlement_id`/`calculation_snapshot_id`/type/status (DRAFT|CONSENT_PENDING|AGREED|CANCELLED)/participants/withdrawals/compensation/consent_records; §21.4 tunjuk Original/Adjustment/Final berasingan; §30.7 `faraid_settlements` "Phase 2; separate from snapshot"; P-06 original entitlement immutable. Foundational prerequisite: named-person mode (ADR-060) wujud — `faraid_case_heirs` bawa `person_name`/per-person facts, `HeirResult.name`, per-individu money allocation. Tanpa named mode, "waris mana yang mati" tak boleh dikenalpasti.

**Decision (dari sesi grilling):**

1. **Skop = Munasakhat + Takharuj sahaja** (Q1). Report/export (PDF case report) direkod sebagai future slice berasingan — presentation-layer, bukan logik settlement, konsisten PRD §4.2 yang layan PDF export berasingan.
2. **Munasakhat = full chained monetary settlement, bukan detect-only** (Q2). FT-025 wajib lulus; §20.3's detect-only adalah untuk Release 1A yang dah tutup, bukan Release 2.
3. **Seni bina data = linked cases, ikut PRD §20.2** (Q3). Column baharu atas `faraid_cases`: `parent_case_id` (FK self), `origin_entitlement_id` (rujuk `faraid_case_heirs` parent — waris X), `origin_snapshot_id` (rujuk `faraid_calculation_snapshots` parent yang dipakai), `death_sequence` (int). Setiap kes dikira engine biasa; rantai diwujudkan eksplisit. Tiada flatten.
4. **Module key baharu `faraid_settlement`** (Q4), di-nested dalam KEDUA-DUA group `module:faraid_calculator` DAN `module:faraid_estate` (Q2 round 3) — org perlu SEMUA tiga flags. Sebab: Munasakhat child ialah estate case (assets/obligations/net_estate), Takharuj final distribution monetary — kedua-dua bina atas mesin estate ADR-050.
5. **Kes linked WAJIB named mode** (Q5). `origin_entitlement_id` perlu tunjuk waris SPESIFIK (row `faraid_case_heirs` person). Quick mode aggregate tak boleh kenal "anak lelaki yang mana". 422 jelas kalau parent quick. Named mode dah built (ADR-060) jadi tiada kerja input baharu — cuma had.
6. **Parent wajib `isLocked()` + `net_estate_status=final` sebelum child dibuat** (Q6). Entitlement X mesti dah dikira & beku & ada nilai RM sebelum boleh jadi asset Case B. Kalau unresolved/fraction-only, 422.
7. **Asset `INHERITED_ENTITLEMENT` auto-derived** (Q7) — jenis asset baharu dalam `faraid_assets.type`, auto-dicipta masa child case dibuat: `amount_sen` di-snapshot dari parent's latest snapshot masa tu, description "Pusaka dari [case_number]", ownership 1/1, status INCLUDED. Masuk `FaraidNetEstateCalculator` macam asset biasa → konservasi semulajadi.
8. **Snap pada masa link; parent bebas re-lock** (Q8). Child simpan amount point-in-time + `origin_snapshot_id`. Parent boleh re-lock lepas tu — snapshot lama kekal immutable, child rujuk snapshot yang betul-betul dipakai. Konsisten FT-025 "Case A entitlement remains immutable".
9. **Endpoint dedicated `POST /api/faraid/cases/{parent}/munasakhat`** (Q1 round 3), owner sahaja. Server auto-cipta child draft: mode=named, deceased = named heir X (deceased_gender diderive dari `HeirType::sex()`), parent_case_id + origin_entitlement_id + origin_snapshot_id + death_sequence, + satu asset INHERITED_ENTITLEMENT. Agent isi baki (harta X sendiri, waris X, hutang) dan lock macam biasa.
10. **Unlimited chain, death_sequence auto = parent+1** (Q3 round 3). A→B→C→… natural via parent_case_id, setiap kes dikira engine sama bebas. Tiada UI untuk sequence.
11. **Guard integriti: eligible + unik** (Q3 round 4). Cipta child ditolak kalau X bukan named heir ELIGIBLE dalam snapshot atau share X = 0 (disqualified/blocked). Satu `(parent_case_id, origin_entitlement_id)` unik (unique index) — satu entitlement hanya jadi asset satu child. Elak "value duplicated" FT-025.
12. **Blok hapus parent ber-anak** (Q1 round 5). `destroy()` reject 422 kalau ada child case — elak orphan chain, audit trail kekal utuh.
13. **Asset INHERITED_ENTITLEMENT protected** (Q5 round 4) — server reject edit/padam. Agent boleh tambah asset LAIN untuk harta X sendiri. Konservasi FT-025 tak boleh dikorup manual.

14. **Takharuj storage = table `faraid_settlements` ikut PRD §30.7/§21.3** (Q5 round 2): `organization_id` + `case_id` + `snapshot_id` (rujuk `faraid_calculation_snapshots` — snapshot mana settlement bertapak) + `settlement_number` (business key `STL-00001`-style, per-org) + `type` enum (`TAKHARUJ`, extendable) + `status` enum (DRAFT|CONSENT_PENDING|AGREED|CANCELLED) + `participants`/`withdrawals`/`compensation`/`consent_records` JSON + `created_by`. Org-scoped via `FaraidCase` + `organization_id` (trait `BelongsToOrganization`, koreksi wajib root AGENTS.md macam ADR-049 #11).
15. **Owner-scoped; consent = declaration** (Q6 round 2). Settlement dicipta oleh case owner (agent). Consent = declaration per participant (nama/role/consented/note/consented_at), agent sahkan semua pihak setuju — konsisten postur ADR-053 (agent double-verify). Tiada e-signature infra dalam V1.
16. **Status machine 4-state + 3 view** (Q7 round 2): DRAFT (agent isi) → CONSENT_PENDING (belum semua sahkan) → AGREED (final, beku) / CANCELLED (batal, hanya dari DRAFT/CONSENT_PENDING). View §21.4 berasingan: Original Faraid Entitlement / Settlement Adjustment / Final Agreed Distribution.
17. **Agihan share pengundur = agent pilih kaedah dari set tersahih** (Q1 round 4, diperbetulkan oleh research). BUKAN formula tunggal — MAIS + Mufti Selangor sahkan agihan ikut persetujuan. Set kaedah: (a) sama rata, (b) ikut nisbah faraid, (c) ikut kadar sumbangan, (d) penerima designate (1/separa/semua), (e) "seolah-olah tak wujud" (proportional renormalize — default, varian MAIS Form 2). Setiap kaedah ada math deterministic tersendiri + papar source MAIS/Mufti Selangor. Mufti Selangor e-Muasykil #7096 (2025) sendiri pakai sama rata dalam kes sebenar.
18. **Compensation dua-dua form** (Q2 round 4, diperbetulkan oleh research): (a) external — dari harta waris penerima, estate TIDAK mengecil, konservasi `sum(final) == net_estate_sen` diverify; (b) dari estate — estate mengecil sebanyak compensation, MAIS point 6 WAJIB SEMUA waris setuju, konservasi `sum(final) == net_estate_sen − compensation`. Dua jenis settlement, invariant berbeza.
19. **Partial + full withdrawal** (Q2 round 5). Withdrawal = Rational fraction (cth 1/2 dari share X). MAIS eksplisit "sebahagian atau kesemuanya". Math per kaedah guna Rational, konservasi per-check.
20. **Estate-funded → enforce semua waris setuju** (Q3 round 5). Transition ke AGREED wajib semua named eligible heirs dalam snapshot ada `consent_record` consented=true (MAIS point 6). Fail → 422, kekal CONSENT_PENDING.
21. **Multiple settlements per case; auto-latest snapshot** (Q4 round 5 + Q2 round 6). Setiap settlement rujuk satu `snapshot_id` — auto latest snapshot masa settlement dicipta. Re-lock kemudian → settlement baru kunci snapshot baru; yang lama kekal pada snapshot asal. Tiada had bilangan (rekod sejarah keluarga).
22. **Blok hapus case bersettlement** (Q1 round 6). `destroy()` reject 422 kalau ada settlement (kecuali CANCELLED? — tidak, rekod sejarah kekal; blok semua). AGREED immutable — tiada edit/cancel/delete.
23. **Engine VERSION kekal 1.1.0, tiada rule register baharu** (Q6 round 4). Zero math resolver berubah (Munasakhat = kes named biasa dengan asset khas; Takharuj = lapisan pasca-entitlement). Snapshot lama kekal sah. RuleExplanations tak dapat entri baharu — Munasakhat/Takharuj workflow, bukan rule kalkulasi.
24. **UI dalam case detail** (Q7 round 4): butang "Munasakhat" (named, locked case) → cipta child + pergi wizard child; section "Takharuj" pada locked case — wizard create settlement (DRAFT→CONSENT_PENDING→AGREED), papar 3 view + chain A→B→C. Gated oleh `faraid_settlement`/`faraid_estate` flags.
25. **Family tree (ADR-056) + review queue (ADR-058) LUAR skop** (Q3 round 6). Tree kekal per-case; settlement TAK masuk review queue (rekod persetujuan keluarga, bukan kes perlu review).
26. **Source register: tambah 2 entry Mufti Selangor** (Q akhir): `SRC-MUFTSEL-TAKHARUJ` (e-Muasykil #7096, equal-split worked case) + `SRC-MUFTSEL-TAUDIH19` (Taudih al-Hukmi #19, kompensasi dari estate ATAU luar). SRC-MAIS-TAKHARUJ sedia ada kekal. Setiap kaedah agihan dalam settlement bawa source_ids.

**Rationale:** #3's linked-cases (bukan flatten) ialah prinsip P-06/§1.15 — original entitlement tak boleh dikorup; dengan kes berasingan, setiap snapshot kekal immutable dan rantai direkod secara eksplisit (kenapa, dari mana, bila). #5's named-mode-wajib timbul dari realiti `origin_entitlement_id` perlukan identiti orang — aggregate count tak boleh "point" ke individu; nasib baik ADR-060 dah bina asasnya. #8's snap-point-in-time (bukan live-derive) adalah keputusan architecture paling material untuk Munasakhat: ia mengekalkan "Case A entitlement remains immutable" (FT-025) sambil tak menyekat correction path ADR-050 (parent re-lock) — konservasi diuji pada masa transfer, bukan secara berterusan. #17/#18 ialah hasil research langsung: cadangan asal (proportional renormalize sahaja + compensation external sahaja) TERBUKTI salah dari sumber rasmi — MAIS/Mufti Selangor sahkan pelbagai kaedah agihan dan dua-dua sumber kompensasi; grill betulkan ini sebelum sebarang kod, bukan lepas. #19's partial withdrawal ikut MAIS literal "sebahagian atau kesemuanya". #20's enforce-all-consent ialah syarat sah MAIS point 6 untuk form estate-funded — validation gate, bukan UI suggestion. #23's VERSION kekal konsisten docblock "bump whenever a resolver's logic changes" — tiada resolver logic berubah.

**Consequence:**
- **Migration**: (a) `faraid_cases` + `parent_case_id` (FK self nullOnDelete) + `origin_entitlement_id` (unsignedBigInteger nullable) + `origin_snapshot_id` (FK `faraid_calculation_snapshots` nullOnDelete) + `death_sequence` (int, default 1); (b) `faraid_assets.type` CHECK/drop-add + `INHERITED_ENTITLEMENT`; (c) table `faraid_settlements` (organization_id, case_id, snapshot_id, settlement_number unique per-org, type, status, participants/withdrawals/compensation/consent_records JSON, created_by, timestamps). Semua kes sedia ada = tiada parent link (null) — backward compatible.
- **Domain**: logic settlement math (kaedah agihan + kedua-dua form compensation + konservasi invariant) dalam `App\Faraid\Domain` sebagai pure-PHP — boleh unit-test tanpa DB. Munasakhat child = kes biasa (tiada domain engine baharu; cuma derive asset dari parent snapshot). `FaraidEngine::VERSION` kekal 1.1.0.
- **API**: `POST /api/faraid/cases/{parent}/munasakhat` (create child + guard eligible/unique/locked/final/named); settlement CRUD + transitions (`POST/GET /api/faraid/settlements` di bawah case, `PATCH .../status` untuk transition DRAFT→CONSENT_PENDING→AGREED/CANCELLED + validation gates); `destroy()` blok parent-ber-anak + case-bersettlement. Route group `module:faraid_settlement` nested dalam calc+estate, owner-scoped.
- **Frontend**: case detail — butang Munasakhat (named+locked) + section Takharuj (wizard 4-state, 3 view Original/Adjustment/Final, kaedah agihan picker + source links, consent editor). Chain A→B→C papar dalam case detail (bukan family tree). `api.ts` types baharu.
- **Tests**: FT-025 jadi Feature test sebenar (chain dua kes, linkage fields, konservasi child asset == entitlement X parent snapshot, parent immutable, child lock full distribution) → gate **25/25**. Suite baharu: guard (quick parent 422, unlocked parent 422, unresolved 422, non-eligible 422, duplicate origin 422), asset INHERITED_ENTITLEMENT protected, parent-destroy-blocked, settlement state machine, kaedah agihan math (setiap kaedah), compensation kedua-dua form + invariant, partial withdrawal, estate-funded all-consent gate, multiple settlements per snapshot/re-lock, delete-blocked.
- **Luar skop (direkod eksplisit)**: report/export PDF, family tree chain, review queue settlement, engine VERSION naik, rule register baharu, consent e-signature.
- `docs/PRD-faraid.md` §20/§21/§30.7/§49 + `docs/research/takharuj-verification.md` kekal reference; ADR ni authoritative untuk skop Release 2. ADR-050's "Tiada `faraid_settlements` sesi ni" disupersede — Release 2 ialah "Phase 2" yang §30.7 rujuk.

---

## ADR-062: Recording analysis transcription — full `whisper-large-v3` + language hint untuk long-path, supersede ADR-042 #1 (model) untuk long recording sahaja

**Status:** Accepted — dikunci 2026-08-17 selepas live investigation (bukan tekaan): reproduce hallucination terhadap audio sebenar (20-min rakaman meeting, `recording_analyses` id 3 "Kampung Padang Behor", org 1) dengan A/B/C/D test terhadap DeepInfra + ukuran kos model. **Dibina + verified** (2026-08-17, 827/827 backend test, +7 baru; live re-transcribe penuh audio sebenar melalui code path tetap: 0 loop hallucination vs 15 sebelum, 681→2 English words; row id 3 dikemas kini ke `ready_for_review` dengan transkrip betul untuk re-analysis). Decision/Rationale/Consequence di bawah tidak berubah.

### Konteks

Founder lapor transkrip penuh `recording_analyses` id 3 ("Kampung Padang Behor", org 1, 1231 saat, BM meeting client FWD) tidak tepat dengan audio asal. Siasatan penuh terhadap audio sebenar (`~/Downloads/Kampung Padang Behor.m4a`, 20:30, 48kHz mono, mean volume −26.5dB — jauh/laras rendah, room tone berterusan tanpa gap senyap tulen):

- **Transkrip simpanan rosak**: 678/3457 words English (perbualan patut 100% BM), loop hallucination verbatim — "I saw my hair" ×5, "Bye bye" ×3, "Terima kasih kerana menonton!" ×2, "my god baby", "see you later" ×3, dll.
- **A/B/C/D test (audio sebenar, DeepInfra live):**

| Varian | English words | Loop hallucination |
|---|---|---|
| A. turbo, tanpa hint (produksi) | 678 | 15 loop |
| B. turbo + `language=ms` | 6 | 5 loop |
| C. silenced + turbo + ms | 4 | 4 loop |
| D. **full `whisper-large-v3` + ms** | **2** | **0 loop** |

- Punca berlapis: (1) **whisper-large-v3-turbo (distilled, 4 decoding layers) hallucinate loop berulang pada segment low-SNR/far-field** — tiada VAD, transcribe senyap/bising sebagai loop; (2) **bug kod: long-path (`DeepInfraTranscriptionService`) tak hantar `language` hint langsung** walaupun short-path (`frontend/src/lib/ai/transcription.ts`) dah hantar ikut ADR-040 #14 — auto-detect membuat model drift ke bahasa salah bila SNR rendah; (3) kualiti audio (jauh/rendah) adalah trigger, bukan punca berdikari — reproduce dengan clip BM + noise: tanpa hint keluar Spanish ("Gracias. Gracias."), dengan hint `ms` keluar BM loop "Terima kasih kerana menonton!" (frasa yang sama dalam transkrip sebenar).
- **Kos (betulkan kefahaman awal)**: field `cost` dalam response API DeepInfra adalah menipu (ADR-042 #4 dah amaran) — dashboard/pricing rasmi: turbo **$0.0002/min**, full v3 **$0.00045/min** (2.25x, tapi absolute masih sub-sen per rakaman 20-min: ~$0.004 vs ~$0.009). Mesej awal sesi ini silap anggar ~$0.60/$1.35 guna field `cost` — dibetulkan di sini; ADR-040 #12's anggaran "$0.10-0.20/sesi (transcribe+analysis)" sebenarnya di-dominasi GPT-4o analysis, bukan transcribe.

### Decision

1. **Long-path transcription tukar ke full `whisper-large-v3`** (supersede ADR-042 #1 untuk long recording sahaja). Bukti: A vs D atas audio sebenar — 15 loop → 0, 678 → 2 English words, bahagian rosak jadi BM koheren. Turbo kekal untuk **short-clip path** (`/llm/transcribe`, frontend) — klip pendek = mic phone, close-range, SNR tinggi, risiko hallucination rendah, dan kos/latensi kekal minimum untuk interaction masa-nyata.
2. **Wiring `language` hint ke long-path** — `DeepInfraTranscriptionService` baca `organization->systemSetting->enabled_languages`; hantar `language` form field hanya bila org enable **tepat satu** bahasa (rule sama ADR-040 #14 / short-path). Bila null/multiple → auto-detect. Ini bukan keputusan baru — memenuhi reka bentuk ADR-040 #14 yang long-path terlepas.
3. **HTTP timeout naik 30s → 600s** untuk call DeepInfra. Default Laravel HTTP client 30s terlalu ketat untuk full v3 pada chunk 10-minit (boleh ambil >30s); ditemui semasa live test bila call pertama timeout. Job queue punya timeout 1800s kekal sebagai safety net lebih atas.
4. **Tiada silenceremove/preprocessing audio**. Diuji (varian C) — audio ini tiada gap senyap tulen (room tone berterusan, volumedetect tiada silence walaupun −50dB), jadi preprocessing tak memberi kesan (4 loop vs 5). Model + language hint menyelesaikan punca sebenar; preprocessing = kerumitan tambahan tanpa bukti manfaat.
5. **`recording_analyses` id 3 dikemas kini** ke `ready_for_review` dengan transkrip betul (19,095 aksara) supaya founder boleh re-run "Analyze a Recording" terhadap transkrip yang sah. Audio asal kini terhapus dari R2 (ADR-040 #9) — transkrip betul disimpan dalam row.

### Rationale

- #1's full-v3-bukan-turbo adalah keputusan paling material dan ia **diukur atas audio sebenar**, bukan dianggap dari dokumentasi. Turbo's hallucination adalah class failure whisper yang didokumentasi (silent/low-SNR → repeated loop), dan varian distilled (4-layer) terbukti lebih teruk dari penuh (32-layer). Delta kos ($0.00025/min) tidak signifikan berbanding manfaat transkrip yang boleh dipercayai — analysis (GPT-4o) guna transkrip sebagai input, jadi transkrip rosak = analysis rosak = value feature hilang.
- #2 restore reka bentuk ADR-040 #14 yang telah pun dikunci — bukan keputusan baru, cuma long-path tak ikut spec. Short-path dah buat dari awal; konsisten kini.
- #3 adalah bug latency-latent yang tak pernah terserlah sebelum ini kerana turbo cukup laju bawah 30s; full v3 dedahkan ia. 600s kekal jauh di bawah job timeout, jadi provider yang betul-betul hang masih gagal dengan bersih (failed hook) bukan stall senyap.
- #4 kekal prinsip "jangan tambah kerumitan tanpa bukti" (sama semangat ADR-042/049) — preprocessing diuji dan tak menang.

### Consequence

- **Backend** (`backend/app/Services/DeepInfraTranscriptionService.php`): `ENDPOINT` → `whisper-large-v3`; `resolveLanguage()` (baca enabled_languages, hint bila tepat satu); `transcribeChunk()` terima language + `Http::timeout(600)`. `TranscribeRecordingAnalysis` job tak berubah (call service sama).
- **Tests**: `tests/Feature/DeepInfraTranscriptionServiceTest.php` baharu (7 test) — endpoint full-v3 (bukan turbo), language hint dihantar bila single-language, tak dihantar bila multiple/null, resolveLanguage logic (single/multiple/null), BYOK key + hint. Dicapai via reflection ke method private supaya suite tak bergantung pada ffmpeg (chunk-split di-live-QA). **827/827 backend test lulus**, pint clean.
- **Live verify**: re-transcribe penuh audio sebenar melalui code path tetap (ffmpeg chunking sebenar + full v3 + org 1 `ms` hint) — 38.8s, 19,095 aksara, 0 loop, 2 English words; tail yang dulu jadi English gibberish kini BM koheren ("...itu personal accident... deposit untuk harga kereta").
- **ADR-040/042 kekal**: ADR-040 #1/#3/#5/#9/#10/#12/#14/#16/#17 tak disentuh; ADR-042 #1 disupersede **untuk long-path sahaja** (short-clip turbo kekal). `DEEPINFRA_API_KEY`/`byok_deepinfra_api_key_encrypted` tak berubah.
- **Amaran sesi akan datang**: jangan guna field `cost` dalam response API DeepInfra untuk anggaran kos (ulang amaran ADR-042 #4 — sesi ini sendiri tertangkap, betulkan). Dashboard/pricing model page = source kebenaran.
- **Future consideration (bukan skop)**: kalau short-clip voice-to-text pernah lapor kualiti teruk pada rakaman noisy, pertimbang full v3 untuk `frontend/src/lib/ai/transcription.ts` juga (kos/latensi naik sedikit, kini ada bukti manfaat); kalau data pilot tunjuk banyak rakaman dengan gap senyap panjang, pertimbang silenceremove sebagai tambahan.

---

## ADR-063: Faraid engine — datuk+saudara §15.3 (fard heir lain) + §15.4 (pool berbobot saudara perempuan) + saudara seibu-sebapa/sebapa priority + penutupan cucu-scope-conflict guard, disahkan live lawan MAIS Selangor e-Faraid

**Status:** Accepted — dibina + verified (2026-08-17, 232/232 Faraid test, 839/839 backend test, pint clean). Dikunci semasa sesi grilling (skill `grilling`, 3 pusingan soalan — Q1-Q6 pusingan pertama, Q7-Q8 pusingan kedua selepas founder soal balik kebolehsahihan Q4, Q9 pusingan ketiga selepas fork tambahan) dengan founder, 2026-08-17.

**Konteks:** Founder tanya kenapa `/faraid/cases/32` (wife×1, daughter×3, paternal grandfather×1, maternal grandmother×1, full brother×1) pulang `REVIEW_REQUIRED` dengan mesej "datuk bersama saudara dalam bentuk yang engine ni belum kira". Investigasi dedah 3 gap sedia ada dalam `FaraidEngine.php`: (1) `hasSonsChildScopeConflict()` — cucu (SONS_SON/SONS_DAUGHTER) gabung father/grandfather/mana-mana saudara, `UNSUPPORTED_CASE`; (2) `hasGrandfatherSiblingConflict()` — datuk+saudara+fard heir lain (PRD §15.3, shape case 32), `REVIEW_REQUIRED`; (3) sama guard, datuk+saudara melibatkan saudara perempuan (PRD §15.4), `REVIEW_REQUIRED`. Founder minta prioritize case 32 punya shape dulu, kemudian sambung 3 gap tersebut. Founder juga cadangkan extract response daripada kalkulator rasmi **MAIS Selangor e-Faraid** (`efaraid.mais.gov.my`) — authority yang sama tepat dengan rule profile projek ni (`SelangorMaisSyafiiV1`) — untuk dapatkan angka golden sebenar, bukan sekadar formula PRD teori sahaja.

**Research (2 fork, live lawan MAIS):**
- `docs/research/faraid-efaraid-comparison.md` — 9 senario (case 32 tepat, datuk+abang+ibu-sahaja, datuk+kakak-sahaja, datuk+abang+kakak, Mu'adah+ibu, cucu+datuk±fard-heir-lain±saudara). Confirm formula PRD §15.3 verbatim dari sidebar MAIS sendiri: **Datuk = MAX(1/6 tetap, 1/3 baki-lepas-fard, muqasamah-baki-lepas-fard)**, dikira SEBELUM langkah 'Aul sedia ada jalan atas set nominal yang terhasil. Confirm juga saudara perempuan masuk pool muqasamah pada separuh unit saudara lelaki (Asobah Bi al-Ghairi, 2:1) — PRD §15.4.
- Founder soal balik (round Q4): adakah 3 kombo "belum tested" (Mu'adah+fard-heir-lain, cucu+datuk+fard-heir-tanpa-saudara, full-stack cucu+datuk+saudara+fard-heir) sebenarnya *tak boleh* diverify di MAIS, atau sekadar belum dicuba? Fork susulan buktikan **semua 3 boleh** — MAIS calculator general-purpose form, bukan preset-shape sahaja. Update dalam fail sama, §6.
- `docs/research/faraid-sibling-tier-conflict.md` — gap keempat (di luar skop asal, founder minta tambah selepas confirm cara MAIS-test berkesan): 6 senario saudara seibu-sebapa vs sebapa (tanpa datuk), termasuk "1/6 complement" klasik (PRD §12.12) dan kes GUGUR bila 2+ saudara perempuan seibu-sebapa dah habiskan siling 2/3.

**Decision (dari sesi grilling, Q1-Q9):**

1. **Bina gap #2 (formula MAX) + gap #1a/#1b (cucu+datuk-sahaja, cucu+saudara hijab-block) dalam sesi/build sama** — dua-dua ada 2+ data point verified, padan PRD §15.3 verbatim.
2. **Unify §15.2 dan §15.3 jadi SATU function** — §15.2 (takda fard heir lain) ialah kes khas §15.3 punya formula bila residue-after-fard=1 (1/6 tak boleh menang MAX bila 1/3 turut jadi calon, jadi reduce tepat kepada formula lama `max(muqasamah, 1/3)` — verified FT-009/010 kekal lulus tanpa ubah).
3. **Sister-weighted pool (gap #3) bundle sekali** dalam function unified — prinsip 2:1 PRD §15.4 sendiri sebut umum, bukan shape-specific.
4. **Revised Q4**: Mu'adah+fard-heir-lain, cucu+datuk+fard-heir(tanpa saudara), full-stack cucu+datuk+saudara+fard-heir — semua **dibina**, bukan scope-cut. Fork buktikan boleh diverify live; mekanik masing-masing cuma composition dari piece yang dah verified (bukan special case baharu).
5. **Extend `sonCount`→`sonsSonCount`** merentasi `HijabResolver` (sibling-block + maternal-sibling-block) dan `FardResolver` (`isAgnaticSiblingBlocked`, `resolveAscendantMale`) — walaupun maternal-sibling+cucu tak MAIS-tested terus, prinsip classical uncontroversial (descendant mana-mana generasi block maternal sibling, pattern sedia ada untuk DAUGHTER).
6. **Bug tambahan ditemui semasa completeness-check** (bukan dalam skop 3 gap asal): `hasGrandfatherSiblingConflict()` fire `REVIEW_REQUIRED` untuk Datuk+SON-sebenar+saudara walaupun saudara sepatutnya senang dihijab-block oleh SON, tak perlu muqasamah pun. **Difix** — guard tambah `sonCount===0 && sonsSonCount===0`.
7. **Gap keempat (B) — saudara seibu-sebapa vs sebapa, tanpa datuk** — founder minta cuba MAIS-test dulu sebelum putus scope-cut. Fork buktikan semua 6 senario boleh diverify. **Dibina sekali**: rantaian asabah-priority sedia ada cukup untuk 5/6 kes (paternal-tier exclude automatik bila full-tier occupy peranan asabah); 1 kes baharu — full-sister/paternal-sister berkongsi siling 2/3 ("1/6 complement" / GUGUR), mekanik sama `sonsDaughterPoolExhausted()` (ADR-055/059), diaplikasi satu tier lagi.
8. **Satu gap kekal `REVIEW_REQUIRED`, sengaja tak dibina**: Mu'adah (kedua-dua tier abang) DAN saudara perempuan hadir SERENTAK — compose mekanik temporary-counting Mu'adah dengan sister-weighting serentak tiada nombor verified. Guard baharu `hasUnverifiedGrandfatherMuadahSisterCombination()`.
9. **Rekod ADR ni** selepas build, ikut convention ADR-049/054/055/059/061.

**Dibina:**
- `FardResolver.php`: `resolveAscendantMale()` — `sonCount>0` → `sonCount>0 || sonsSonCount>0` (male-descendant branch); `isAgnaticSiblingBlocked()` tambah `|| sonsSonCount>0`; const baharu `RULE_PATERNAL_SISTER_COMPLEMENT`/`RULE_PATERNAL_SISTER_EXHAUSTED` + helper `fullSisterCeilingSharingApplies()`/`paternalSisterPoolExhausted()` (mirror `sonsDaughterPoolExhausted()`, dengan exclusion tambahan bila full brother present atau full sister ma-al-ghairi-eligible — dua kes yang FardResolver kena senyap, sebab FaraidEngine yang record BLOCKED).
- `HijabResolver.php`: const baharu `RULE_SIBLING_BLOCKED_BY_SONS_SON`; sibling-block loop tambah `elseif sonsSonCount>0` (BUKAN untuk sonsDaughterCount — female descendant tak block sibling, asymmetry sama macam DAUGHTER sedia ada); maternal-sibling-block loop tambah `sonsSonCount`/`sonsDaughterCount` branch (bug sebenar sebelum ni — kes cucu-sahaja+maternal-sibling akan senyap hilang daripada result, bukan sekadar UNSUPPORTED, sebab `FardResolver::isMaternalSiblingBlocked()` dah betul guna `hasQualifyingDescendant()` tapi HijabResolver punya attribution tak sync).
- `FaraidEngine.php`: `VERSION` 1.1.0 → 1.2.0. `hasSonsChildScopeConflict()` **dibuang sepenuhnya** (call site + method) — semua kombinasi yang ia guard sebelum ni kini compose betul lewat resolver yang di-extend. `hasSiblingTierConflict()` **dibuang sepenuhnya**. `isGrandfatherBrotherOnlyMuqasamahCase()` **dibuang** (subsumed oleh `hasGrandfatherSiblingConflict()` yang generalized). `hasGrandfatherSiblingConflict()` tambah exclusion SON/SONS_SON. `hasUnverifiedGrandfatherMuadahSisterCombination()` baharu (guard residual #8). `buildGrandfatherMuqasamahResult()` **ditulis semula sepenuhnya** — kira fard heir lain dulu (`FardResolver::resolve()`, tapal keluar PATERNAL_GRANDFATHER/FULL_SISTER/PATERNAL_SISTER), residue-after-fard, `poolWeight = 2 + fullBrother×2 + fullSister×1 + paternalBrother×2 + paternalSister×1`, `Datuk = MAX(1/6, 1/3×residue, (2/poolWeight)×residue)` (guna `Rational::max()`), baki dibahagi kepada tier saudara yang survive (reuse `AsabahResolver::allocateAgnaticPair()` bila ada abang; sister-alone dapat baki penuh terus), set nominal (fard heir lain + datuk + saudara) dihantar terus ke `buildAulResult()` sedia ada bila jumlah >1 (case 32's 27/24 → /81) — tiada 'Aul logic baharu ditulis, cuma compose order yang betul. `buildNormalResult()` tambah rekod BLOKir paternal-tier bila full-tier occupy peranan asabah (bi al-nafsi/bi al-ghairi/ma-al-ghairi) — const baharu `RULE_PATERNAL_SIBLING_TIER_BLOCKED`, dikongsi dengan Mu'adah punya paternal-brother-block (fix insidental: kod asal salah reuse `RULE_SIBLING_BLOCKED_BY_FATHER` untuk block yang sebenarnya "diblok oleh abang", bukan bapa). `calculateNormalized()` tambah rekod BLOKir `paternalSisterPoolExhausted()` (mirror `sonsDaughterPoolExhausted()`'s rekod sedia ada).
- `RuleExplanations.php`: 4 entri baharu (2 PHP const + `RULE_SIBLING_BLOCKED_BY_SONS_SON` + `SPECIAL-SIBLING-PATERNAL-TIER-BLOCKED-001`), 2 entri sedia ada dikemas kini teks (grandfather muqasamah/residue — generalized daripada "§15.2 sahaja" kepada rentang penuh). `RuleExplanationsTest` — canonical list + count 58→62.
- **22 test baharu/dikemas-kini** `FaraidEngineTest.php` — case 32's shape tepat (denominator 81, 'Aul), datuk+abang+ibu-sahaja (muqasamah menang), datuk+abang+kakak (2/5:2/5:1/5), Mu'adah+ibu (5/18 tie), Mu'adah+kakak (kekal `REVIEW_REQUIRED`, gap #8), datuk+kakak-sahaja, 6 senario saudara-tier (termasuk 1/6-complement, GUGUR, dense 4-way hand-traced), cucu+datuk (4a), cucu+abang (hand-traced, tak MAIS-test terus tapi derived), bapa+cucu (hand-traced). Semua lulus `Invariants::check()`.

**Rationale:** #2's unify (§15.2 = kes khas §15.3) elak duplicate logic — satu formula MAX(...) untuk semua, bukan dua code path berselisih. #4/#7's "cuba dulu sebelum scope-cut" ialah keputusan paling bernilai sesi ni — andaian awal "3+6 kombo ni unverifiable" silap; MAIS calculator memang general-purpose, jadi disiplin "verify, don't guess" bermaksud CUBA verify dulu, bukan terus reject. #6's bug (SON+datuk+saudara false-trigger) ditemui semasa audit "adakah semua kombinasi dapat keputusan" yang founder minta — bukan dalam skop asal, tapi natural extension kerja yang sama. #8's satu guard residual (Mu'adah+sister serentak) kekal disiplin sama seperti setiap ADR faraid lain — bila compose dua mekanik yang masing-masing verified berasingan tapi gabungan tak pernah diuji, jangan tekan MAX/anggap ia compose betul tanpa bukti.

**Consequence:**
- **Kombinasi yang kini `CALCULATED` (bukan `REVIEW_REQUIRED`/`UNSUPPORTED_CASE` lagi)**: datuk+saudara (mana-mana tier/jantina) dengan atau tanpa fard heir lain, dengan atau tanpa Mu'adah (asalkan tiada saudara perempuan serentak dengan Mu'adah); cucu (SONS_SON/SONS_DAUGHTER) gabung father/grandfather/mana-mana saudara; saudara seibu-sebapa vs sebapa tanpa datuk (semua kombinasi tier/jantina, termasuk dense 4-way).
- **Kekal `REVIEW_REQUIRED`**: Mu'adah (kedua-dua tier abang) DAN saudara perempuan hadir serentak — satu-satunya gap grandfather+sibling yang tinggal, tiada nombor verified.
- **Kekal `UNSUPPORTED_CASE`**: 6 jenis waris kedua remote-agnate (pak cik/anak saudara) — sengaja disorok dari UI (PRD §8.3 sendiri arah), bukan gap enjin.
- **Case 32 dalam dev DB kekal `review_required`** (row lama, snapshot sebelum build ni) — founder perlu re-trigger "Kira semula"/recalculate dalam UI untuk row tu refresh ke `calculated` dengan angka baharu; sama pattern ADR-062's precedent untuk row lama yang stale.
- `docs/research/faraid-efaraid-comparison.md` dan `docs/research/faraid-sibling-tier-conflict.md` kekal sumber governance untuk semua nombor golden sesi ni (Tier A, MAIS Selangor e-Faraid, authority sama dengan rule profile).
- Frontend **tak disentuh** — semua heir type (grandfather, saudara, cucu) dah expose dalam UI sejak sesi lepas; kombinasi baharu yang kini `CALCULATED` terus dapat manfaat tanpa perubahan UI.

---

## ADR-064: Git workflow — GitHub remote + trunk-based branching + CI gate, dikunci sebelum deploy runbook ditulis

**Status:** Accepted — **dibina + verified sebahagian besar (2026-08-18)**: repo GitHub (`farresyh/nakhoda`) live, `.github/workflows/ci.yml` (2 job) hijau, trunk-based workflow (#2) jalan sebenar (4 PR merged sesi sama, setiap satu branch pendek → CI → merge). **#4's satu bahagian TAK dapat dibina seperti dirancang**: branch protection (GitHub-side enforcement) 403 — "Upgrade to GitHub Pro or make this repository public" — private repo free-tier tak support classic branch protection atau Rulesets baharu. Founder pilih kekal free-tier, terima enforcement disiplin-sahaja (bukan platform-gate) buat masa ni; lihat `docs/deploy-runbook.md` §2 langkah 4 untuk nota penuh. Status line dikemaskini 2026-08-18 (konvensyen status-line back-fill, lihat `docs/progress.md`; keputusan/Decision text ADR ni tak berubah — deviation ni fakta pelaksanaan, bukan reversal keputusan).

**Konteks:** Founder mula planning deployment sebenar (ADR-029's Forge+Vercel target) dan tanya soalan asas: sebelum wire auto-deploy, perlukah ada workflow branch dev→production dengan testing gate, supaya setiap commit tak terus "melulu" push ke production? Soalan timbul serentak dengan realisasi Forge (git-push deploy) dan Vercel (git-integration deploy) dua-dua **perlukan git remote** untuk berfungsi langsung — repo ni tiada satu pun sebelum sesi ni, jadi soalan branching tak boleh dijawab tanpa settle remote dulu.

**Decision:**

1. **Git host — GitHub.** Native integration paling matang untuk kedua-dua Forge (deploy-on-push) dan Vercel (auto preview deployment per PR/branch, connect terus tanpa config tambahan).
2. **Branching model — trunk-based, `main` = production.** Bukan git-flow (`main`+`develop`+feature branches) — repo ni solo founder + satu AI agent (Claude Code) sebagai "developer", bukan team ramai; lapisan `develop` tambahan cuma tambah step tanpa reviewer kedua yang genuinely perlukan staging window berasingan. Kerja jalan dalam branch pendek (`feat/...`/`fix/...`) per task/sesi, PR terus ke `main`, tiada branch perantaraan.
3. **CI gate — GitHub Actions, automated, bukan disiplin manual.** Setiap PR ke `main` auto-run backend (`composer test` — wraps `php artisan test`) dan frontend (`tsc --noEmit`, `npm run lint`, `npm run build`). Merge **di-block** kalau mana-mana check fail (branch protection rule). Pilihan automate (bukan kekal manual "agent run test sebelum commit" macam sebelum ni) sebab CI tak bergantung sesi agent particular ingat nak jalankan — satu-satunya jaminan konsisten sekarang `main` = live production dengan client bayar sebenar.
4. **Deploy trigger — auto-deploy on merge, bukan manual promote.** Merge PR (lepas CI lulus) ke `main` terus trigger Forge deploy (backend) dan Vercel production deploy (frontend) — tiada langkah "klik butang deploy" berasingan. Padan trunk-based simple yang dipilih (#2); rollback method = `git revert` commit yang rosak + push semula (Forge stateless per ADR-029 #3, redeploy dari git bukan restore snapshot).
5. **Perubahan operasi eksplisit dari amalan sedia ada**: agent (dan founder) **berhenti commit terus ke `main`** selepas remote GitHub wujud — setiap kerja lepas ni kena branch dulu, buka PR, tunggu CI lulus, baru merge. Ni perubahan sedar dari corak setiap sesi sebelum ni (semua commit terus `main`, tiada PR pernah dibuka) — diterima secara eksplisit oleh founder semasa sesi ni sebab risiko berubah drastik (dulu tiada production live, sekarang bakal ada client bayar sebenar bergantung `main`).
6. **Vercel PR-preview jadi "staging" percuma untuk frontend, tiada kerja tambahan.** Sebab setiap PR branch auto dapat preview URL Vercel sendiri (native feature, tak perlukan `develop` branch berasingan) — frontend dapat lapisan staging tanpa reka bentuk tambahan. Backend (Forge) **tiada** ekuivalen automatik ni — satu Forge site sahaja (`main`), tiada preview-per-PR untuk Laravel; residual risk diterima sedar (skala kecil, 10 org, CI gate #3 tetap jaring paling penting).

**Rationale:** #2's trunk-based dipilih atas realiti tim (satu agent, satu founder, tiada reviewer manusia kedua yang perlukan window review panjang) — git-flow's `develop` layer reka bentuk untuk masalah (parallel team streams perlukan integration branch berasingan) yang repo ni tak ada. #3's automate (bukan manual) sebab pattern manual sedia ada (`progress.md` setiap sesi rekod "tsc clean"/"test pass" sebagai laporan diri, bukan enforced gate) dah cukup untuk fasa pre-production tapi tak cukup selepas client sebenar bergantung sistem — perlukan enforcement yang tak bergantung ingatan sesi. #4's auto-deploy (bukan manual promote) konsisten dengan #2 — trunk-based yang genuinely simple bermaksud merge = ship, bukan merge lepas tu masih perlukan manual step kedua (yang sebenarnya reintroduce complexity git-flow cuba elak). #5 direkod eksplisit sebab ia **bukan** sekadar tooling baharu — ia ubah macam mana setiap sesi akan datang mula kerja (branch dulu, bukan terus edit di `main`), penting supaya sesi baharu tak "default" balik ke corak lama sebab tak baca ADR ni.

**Consequence:** Repo GitHub baharu diperlukan (belum dicipta sesi ni — founder kena buat/link repo dulu, kerja seterusnya). `.github/workflows/ci.yml` baharu (belum ditulis sesi ni) — dua job (backend/frontend) macam #3. Branch protection rule pada `main` di GitHub settings (require status checks pass, require PR — bukan config kod, disetup di dashboard bila repo wujud). Forge site + Vercel project's git integration disetup untuk track `main` sahaja (bukan `develop`) bila provisioning ADR-029 jalan. **Tiada** perubahan pada kod aplikasi — ni murni proses/tooling. Kerja seterusnya (belum jalan sesi ni): cipta repo GitHub, push `main` sedia ada, tulis `ci.yml`, setup branch protection — sebelum atau sekali dengan `docs/deploy-runbook.md` (ADR-029/031's checklist) yang founder minta selepas ni.

---

## ADR-065: Account credential delivery (Plunk email) + trial-vs-bayar-terus pada org creation — password auto-generate longstanding gap ditutup

**Status:** Accepted — **dibina + verified penuh (2026-08-18 follow-up #12/#13/#14/#15/#16, semua 4 slice, lihat `docs/progress.md`)**: `appnakhoda.com` live di Vercel/Forge dengan SSL, Plunk domain verified, `CredentialDeliveryService` + `AccountCredentialsMail` + `must_change_password` flag wired ke kedua-dua creation path + 2 endpoint reset baharu, `PlatformOrganizationController::store()` terima `billing_mode` trial/paid dengan tier+quota+payment via `SubscriptionService` (reuse standalone record-payment), `POST /api/change-password` + `/api/platform/organizations/{org}/users`, frontend Trial/Bayar-Terus toggle + reset buttons + `/change-password` page, 856/856 backend test. PR #11 merged (`d055b08`) → bundled redeploy live; satu production bug post-deploy (stale `config:cache` pecah login) difix (runbook section 0 follow-up #13). **Slice (4) verify production — DONE (follow-up #16)**: credential email sampai real inbox (bukan spam), force-change flow live, test org suspended (takda delete-org endpoint; "padam" = suspend). **ADR-065 fully closed.** Baki runbook section 10 checks + backup cron adalah luar skop ADR ini. Dikunci semasa sesi grilling (skill `grilling`, 2 pusingan soalan, Q1-Q12) dengan founder, sejurus lepas platform admin bootstrap + login pertama disahkan berjaya (`docs/progress.md` follow-up #10). Founder pilih jadikan build ni **first production build lepas go-live** — sekali gus latihan bina/deploy selamat terhadap sistem live tanpa staging environment berasingan (lihat #7 di bawah).

**Konteks:** Semasa founder cuba faham flow "create organization" di Platform Console (`/platform`) lepas login pertama berjaya, dua gap ditemui:

1. **Credential delivery** — `PlatformOrganizationController::store()` (`backend/app/Http/Controllers/PlatformOrganizationController.php:76-85`) generate `Str::password(12)` untuk leader baharu, papar **sekali sahaja** dalam modal confirmation ("...it will not be shown again"), **tak pernah email**. Sebab: **tiada sistem email langsung dalam backend** — `app/Mail/`/`app/Notifications/` dua-dua folder tak wujud, `config/mail.php`'s `MAIL_MAILER` default `log` (tulis ke log file sahaja), production `.env` (Forge/Vercel) tiada satu pun var SMTP/provider. **Tiada forgot-password/reset flow langsung** — route `/forgot-password` tak wujud, `AuthController` cuma ada `login()`/`logout()`/`me()`/`update()` (name-only); Laravel punya password-broker scaffolding (`config/auth.php:95-100`) wujud tapi dead code, tak pernah dipanggil. `AgentController::store()` (leader create agent, `backend/app/Http/Controllers/AgentController.php:52-92`) guna **exact pattern sama** — malah docblock controller tu sendiri (baris 10-18) label eksplisit: *"USER-1's 'invite' is a stub for Phase 1... Real email delivery is NOTI-6 / Future Phase — no email service exists yet."* Kalau temp password hilang sebelum sempat di-relay/log in, **tiada self-service recovery langsung**.
2. **Trial-only creation** — form/endpoint yang sama cuma terima `trial_duration_days` (`in:7,14`), hardcode `subscription_status='trial'` + `tier='2'`. Tiada jalan terus set org ke paid/active tier masa create — kena dua langkah (create org dulu, pergi org detail page, "Record Payment" berasingan guna `SubscriptionPaymentController::store()`, `backend/app/Http/Controllers/SubscriptionPaymentController.php:55-90`, yang memang dah update `tier`+`subscription_status='active'`+quota terus).

Founder confirm ni bukan bug — `AgentController`'s docblock sendiri dah label stub — tapi tak pernah digrill/lock jadi keputusan formal pasal delivery/reset UX untuk production dengan client sebenar bergantung padanya.

**Decision (dari sesi grilling):**

1. **Skop kedua-dua — leader creation (`PlatformOrganizationController`) DAN agent creation (`AgentController`) sekali**, satu shared service (Q1). Pattern password-generation 90% sama, elak duplicate kerja dua kali.
2. **Delivery via email sebenar, provider Plunk** (Q2) — bukan kekal manual-relay. Founder sendiri cadang Plunk (`useplunk.com`).
3. **Plunk wajib domain verification (DNS SPF/DKIM), tiada sandbox/bypass** (confirmed live dari `docs.useplunk.com/guides/verifying-domains`: *"Verifying your domain is a requirement to send emails through Plunk"*). `vercel.app`/`on-forge.com` bukan domain kita punya DNS zone — tak boleh diverify. **Founder beli `appnakhoda.com`** sesi ni khas untuk unblock ni (Q6) — insidennya sekali unblock item lama yang deferred (ADR-029/`docs/deploy-runbook.md` §3.6, R2 CORS production origin).
4. **Sender address `accounts@appnakhoda.com`** (Q8) — bukan `noreply@`, sebab email ni bawa kandungan sensitive (password) dan "noreply" cetus kesan spam/jangan-balas yang tak sesuai untuk kandungan account-critical.
5. **Reset password — admin-mediated sahaja untuk build ni, bukan self-service forgot-password penuh** (Q3). Platform admin boleh reset **sesiapa** (leader/agent, cross-org, reuse bypass `OrganizationScope` sedia ada ADR-044 #2); leader boleh reset agent **dalam org dia sahaja** (Q12). Reset guna mekanisme sama macam create — generate baharu + email + force-change-first-login (#6).
6. **Force set-password-baharu on first login** (Q5) — terpakai untuk temp password (creation) DAN reset password, dua-dua. **Tiada expiry timer** pada temp/reset password (Q11) — force-change-on-first-use dah cukup mitigate risiko utama untuk skop build ni; expiry boleh ditambah kemudian kalau perlu.
7. **Modal admin kekal tunjuk raw password (fallback) SERENTAK dengan hantar email** — bukan email-only (Q9). Fail-safe (kalau email gagal/masuk spam, admin ada backup untuk relay manual) lebih penting dari sorok-password-dari-admin pada skala/kepercayaan sekarang (admin ialah founder/leader sendiri, bukan third-party yang perlu disekat).
8. **Build/safety workflow** (Q4, didelegasi kepada agent punya judgment): **tiada staging environment wujud** — Vercel Preview deployment kongsi production backend + Postgres yang sama (`Production + Preview` scope pada semua env var frontend, confirmed `docs/deploy-runbook.md` §4.2). Test backend logic (password-gen, mail dispatch) guna Laravel Feature test + `Mail::fake()` (tiada email sebenar dihantar semasa test) di local Docker Postgres dulu; frontend guna local dev server point ke local backend; hanya lepas semua local test hijau baru push → PR → CI → merge; verify akhir kat production guna **satu test org khas untuk QA** (bukan org client sebenar), padam lepas confirm jalan.
9. **Urutan kerja: habiskan scope grill penuh dulu, BARU buat domain-attach (§3.6) + Plunk DNS verification sekali dalam satu sesi DNS-touching** (Q7) — elak dua kali bolak-balik DNS dashboard (satu untuk domain-attach Vercel/Forge, satu lagi untuk Plunk record).
10. **Org creation form dapat pilihan "Trial" vs "Bayar Terus"** — Trial kekal flow 7/14-hari sedia ada tanpa ubah; "Bayar Terus" dedah tier picker (1/2/3/custom) + resit upload, digabung dalam SATU create-action (reuse logic `SubscriptionPaymentController` sedia ada — tier+quota-setting, bukan logic baharu — bukan dua langkah berasingan macam sekarang).
11. **Resit kekal optional untuk "Bayar Terus"** (Q10), sama macam flow standalone sedia ada (`receipt_path` nullable) — admin boleh proceed set tier tanpa resit di tangan, upload lepas guna page sedia ada. Elak block operasi sebab menunggu fail.
12. **Tier `custom` = quota columns `NULL`, BUKAN sentinel number** (contoh 99999) — confirmed dari migration `2026_08_10_150300_make_organization_quota_columns_nullable.php`: `agent_limit`/`monthly_message_quota`/`monthly_roleplay_quota` nullable, `NULL` = "Unlimited" (`UsageService`'s quota-check dah handle `null` = skip block, ADR-044 #6). Build kena assign `null` terus untuk tier `custom`, bukan angka besar — elak risiko angka jadi limit sebenar secara tak sengaja.

**Rationale:** #1's shared-service ikut disiplin sedia ada (elak duplicate logic dua controller). #3's domain-purchase-sekarang (bukan defer feature sampai domain "perlu" untuk branding sahaja, macam §3.6 punya keputusan asal) didorong oleh fakta teknikal keras — Plunk (dan hakikatnya semua transactional email provider serius, SPF/DKIM adalah amalan standard industri) tak boleh hantar reliable tanpa domain sendiri, jadi ni bukan lagi pilihan "nice to have branding", ia prerequisite blocking untuk feature credential-delivery yang founder mahu. #7's tunjuk-password-DAN-email (bukan email-only) ialah keputusan fail-safe yang sedar terhadap skala semasa (bilangan org kecil, admin = founder/leader sendiri) — akan patut disemak semula bila bilangan org membesar dan admin bukan lagi orang yang sama dengan yang create account. #8's tiada-staging-tapi-Mail::fake()-plus-disposable-test-org ialah jawapan realiti infra sedia ada (satu Postgres production sahaja, Preview kongsi DB sama) — bukan reka bentuk ideal, tapi cara paling selamat dalam constraint yang ada tanpa provision staging DB baharu (di luar skop ADR ni). #10-11's gabung "Bayar Terus" dalam satu create-action (bukan reka logic tier/payment baharu) ikut disiplin "reuse, jangan reka semula" — `SubscriptionPaymentController::store()` punya logic tier+quota dah betul dan diuji, cuma perlu dipanggil serentak dengan org creation, bukan endpoint/logic kedua. #12 ialah pembetulan fakta (bukan keputusan produk) — clarifying question founder terhadap implementation existing schema, direkod di sini supaya sesi build tak silap assign angka sentinel.

**Consequence:**
- **Belum dibina sesi ni — design-lock sahaja**, sama pattern ADR-050/054/055/059/061 sebelum build. Sesi build akan datang perlu (urutan cadangan): (0) domain-attach `appnakhoda.com` → Vercel + Forge (update `SANCTUM_STATEFUL_DOMAINS`/`FRONTEND_URL`/`APP_URL`/`BACKEND_URL`, R2 CORS production origin) + Plunk domain verification (DNS record) sekali sesi (Q7/#9); (1) backend — shared credential-delivery service (generate+email+`must_change_password`-shaped flag), migration untuk force-first-login-change, wiring ke `PlatformOrganizationController`/`AgentController` create DAN reset endpoint baharu (platform-admin-any + leader-own-org-agent), Feature test dengan `Mail::fake()` dulu sebelum apa-apa sentuh production; (2) backend — extend org-creation endpoint terima payment fields (tier/receipt optional) untuk pilihan "Bayar Terus", reuse `SubscriptionPaymentController` punya tier/quota-setting logic; (3) frontend — Trial/Bayar-Terus toggle pada create-org form, reset-password button pada org/agent detail row, force-change-password page (first login); (4) verify — test org khas di production, semak email sebenar sampai (bukan spam), padam test org lepas confirm.
- **Self-service forgot-password (reset-link via email) kekal LUAR skop** (#5) — admin-mediated sahaja buat sekarang, boleh jadi build kedua bila lebih confident dengan production workflow/scale.
- **Password expiry timer LUAR skop** (#6) — force-change-on-first-login dianggap cukup untuk sekarang.
- **`docs/deploy-runbook.md` §3.6 (custom domain, deliberately deferred) kini disupersede sebahagian** — domain dah dibeli, attach jadi kerja aktif (bukan lagi "deferred"), tapi belum diattach sesi ni (kerja seterusnya #9 di atas).
- `docs/prd.md` NOTI-6 ("Email/messaging notifications... Important, not Mandatory... Future phase") kekal reference untuk notification channel am; ADR ni authoritative khusus untuk skop "credential delivery" dan "trial-vs-paid org creation" — bukan notification system penuh.

---

## ADR-066: List-manager UI standard app-wide — breakpoint iPad, stale-while-refetch, touch-target/a11y icon-action

**Status:** Accepted — **dibina + verified (2026-08-19, PR #19/#20/#21, 3 PR merged, `docs/progress.md` follow-up #21-#23)**: split-point `lg:1024px` (ADR-067), `useStaleWhileRefetch` hook, dan `IconActionButton` (aria-label + 44px tap target) di-roll out merentas semua 17 fail dikenalpasti — 10 leader-portal, 7 agent-facing/platform-console (2 platform-console fail reviewed manual, tiada local platform-admin seed account untuk live-verify). `window.confirm`→Modal (P3, critique finding berasingan, bukan sebahagian Decision ADR ni) dah dibina berasingan — lihat `docs/progress.md`. **Sticky table column (§9 `design-system/MASTER.md`, P1) — dibina + verified (2026-08-19, PR #24, follow-up #27)**: `STICKY_FIRST_COL_CLASS`/`STICKY_LAST_COL_CLASS` di `DataTableContainer.tsx`, applied merentas semua 17 fail. **§9's 3 touch-hardening item kini 3/3 siap** — tiada baki dari ADR ni.

**Konteks:** Founder reported UI/UX terasa "card terlalu besar/tak praktikal" dan "motion tak bagus, buat rasa website lambat" pada panel (Agent Portal + Leader/Admin Portal, satu Next.js app, ADR-010). Skill `impeccable` dijalankan (3 sub-agent parallel: design-review critique, detector+browser-evidence critique, technical audit) atas satu representative page dulu, `leader/knowledge-items` (`KnowledgeItemsListManager.tsx`) — skor 21/40 heuristic (Acceptable), 15/20 technical audit (Good). Punca akar dua keluhan founder **bukan** apa yang dijangka:

1. **"Card besar"** — card sebenar padat (574×121px, ~2-3 baris content, `p-4` + satu divider). Punca sebenar: card view cuma render `md:hidden` (<768px Tailwind default), manakala device utama founder/agent ialah phone/iPad in-field ([[project_mobile_ipad_primary_device]]) — iPad portrait/landscape (768-1024px+) jatuh pada **table** sempit yang tak dibina untuk touch, bukan card yang sebenarnya berfungsi baik.
2. **"Rasa lambat"** — page ni sendiri tiada motion berat (tiada Framer Motion, tiada blur/filter unbounded, cuma `animate-pulse` skeleton standard). Punca konkrit: `refresh()`/search-debounce set `isLoading(true)` pada **setiap keystroke**, unmount seluruh result list ke skeleton walau cuma narrow satu huruf — confirmed live (taip "F"→"W", seluruh list blank-refresh).
3. Audit tambahan jumpa: icon-only action (Edit/Delete, `PencilIcon`/`TrashIcon`/`EyeIcon`) bergantung `title=` hover-only, tiada `aria-label`/`aria-hidden` — tak boleh dicapai touch langsung (WCAG 4.1.2), dan tap target ~18-21px, bawah floor WCAG 2.5.8 (24px minimum).

Grep pattern-confirmation (bukan full critique) merentas seluruh `frontend/src/components/` confirm ini **bukan isolated bug satu page** — repeat pada 17 manager component merentas Leader Portal, Agent Portal, dan Platform Console sekali (satu shared codebase, TailAdmin base ADR-011):

- **Breakpoint `md:hidden` card/table split** (10 leader + 7 bukan-leader): `RoleplayTrainingTypesManager`, `SourceDocumentsManager`, `UsageManager`, `TeamManager` (agents), `ProductsManager`, `AuditLogManager`, `AnswerFeedbackListManager`, `KnowledgeCategoriesManager`, `KnowledgeItemsListManager`, `UnansweredQuestionsListManager` (leader); `ConversationHistoryManager` (chat), `PlatformOrganizationsManager`, `RoleplayScenariosManager`, `PlatformOrganizationDetailClient`, `FaraidCasesManager`, `RoleplayHistoryManager`, `RecordingAnalysisHistoryManager` (bukan-leader).
- **Full-remount refetch (`isLoading(true)` on every refresh/search call)** (11 leader + 10 bukan-leader): 10 fail atas + `SettingsManager`, `LeaderDashboard` (leader); `RoleplayScenariosManager`, `PlatformSharingGroupsManager`, `PlatformOrganizationsManager`, `PlatformOrganizationDetailClient`, `AgentHomeDashboard`, `FaraidReviewQueueManager`, `FaraidCasesManager`, `RecordingAnalysisHistoryManager`, `RoleplayHistoryManager`, `RoleplaySessionChat` (bukan-leader).
- **Icon-only action tanpa `aria-label`** (4/5 leader manager yang guna icon action; roleplay-training-types dah betul): `TeamManager`, `ProductsManager`, `KnowledgeCategoriesManager`, `KnowledgeItemsListManager`; plus `ConversationHistoryManager`, `RoleplayScenariosManager` (bukan-leader). Auth form (`SignInForm`/`ChangePasswordForm`/`PlatformLoginForm`) punya icon (show/hide password toggle) **dikecualikan** — pattern lain, bukan list-action icon.

Founder confirm (grilling ringkas): keputusan ini scope **app-wide, satu ADR** — bukan pisah leader-ADR/agent-ADR — sebab punca dia component-pattern-level (copy-paste merentas manager), bukan logic khusus satu portal; pisah 2 ADR untuk keputusan sama berisiko duplicate + kena supersede 2× bila standard berubah nanti.

**Decision:**

1. **Card-view breakpoint diperluas cover iPad** — bukan kekal default Tailwind `md:768px`. Card/compact-list view mesti render pada iPad portrait+landscape (768-1024px+), bukan cuma <768px; table penuh (dengan sticky column) kekal untuk desktop sahaja (≥1280px atau breakpoint baharu yang ditetapkan semasa implementation).
2. **Refetch pattern jadi "stale-while-revalidate"** — row/card sedia ada kekal visible (dim ~60% opacity) semasa refetch akibat search/filter; skeleton penuh cuma untuk **first load** sebenar, bukan setiap keystroke/filter-change.
3. **Icon-only action button wajib `aria-label` (pada element interaktif) + `aria-hidden="true"` (pada SVG icon)**, dan tap target minimum **44×44px** (WCAG 2.5.8, lebih ketat dari floor 24px) — padding hit-area, bukan ubah saiz visual icon.
4. **3 standard ni jadi rule design-system app-wide**, applicable kepada semua manager component sedia ada (17 fail dikenalpasti di atas) DAN mana-mana list/card component baharu akan datang — bukan cuma fix `knowledge-items`.
5. **Rollout guna shared primitive, bukan fix satu-satu 17× copy-paste** — extract hook (contoh `useStaleWhileRefetch`) dan/atau component (`IconActionButton`) sekali, apply merentas semua fail, supaya standard ni enforced secara struktur (satu tempat ubah = semua page ikut), bukan disiplin manual yang boleh drift lagi.

**Rationale:** Root-cause analysis (bukan symptom-patch) — punca sebenar dua keluhan founder ialah breakpoint choice dan refetch pattern, bukan "card design" atau "motion design" itu sendiri (card & motion existing sebenarnya reasonable bila diperiksa berasingan). Fix kat symptom-level (contoh: kecilkan padding card manual satu page) akan miss punca dan tak selesaikan keluhan sebenar pada 16 page lain yang share pattern sama. App-wide scope (bukan pisah portal) ikut fakta struktur — satu shared component tree, satu design-system dokumen (`design-system/MASTER.md` §6/§9/§11 wujud tapi sticky-column spec dia sendiri belum dibina di `knowledge-items`, bukti spec-drift juga isu berasingan yang perlu ditangani semasa rollout). Shared-primitive rollout (#5) ikut disiplin sedia ada projek ni (contoh `DataTableContainer` extraction) — elak 17× manual fix yang boleh drift semula dalam masa terdekat.

**Consequence:**
- **Belum dibina — design-lock sahaja**, sama pattern ADR sebelum build. Kerja akan datang (cadangan urutan): (0) extract `useStaleWhileRefetch` hook + `IconActionButton` primitive (component baharu, design-system §-rujukan ditambah); (1) tentukan breakpoint token sebenar untuk "tablet/iPad" (custom Tailwind breakpoint atau logic device-aware) dan wire ke card/table split; (2) rollout kedua-dua primitive + breakpoint baharu merentas 17 fail dikenalpasti di atas (leader dulu ikut keutamaan founder, kemudian agent-facing + platform); (3) audit susulan (`impeccable critique`/`audit`) atas 1-2 page selepas rollout untuk verify skor naik, sebelum dianggap selesai.
- **Sticky-column spec (`design-system/MASTER.md` §9)** yang sedia terdokumen tapi belum dibina pada `knowledge-items` **bukan** keputusan baharu ADR ni — ia non-compliance kat spec sedia ada, ditangani sebagai bug-fix biasa semasa rollout #2 di atas, bukan decision berasingan.
- `AppSidebar.tsx` punya `transition-all duration-300 ease-in-out` (app-shell, bukan list-manager) dikenalpasti sebagai kontributor berasingan kepada "rasa lambat" semasa audit — **luar skop ADR ni** (bukan list-manager pattern), calon `impeccable optimize`/`animate` follow-up berasingan.
- Snapshot critique penuh: `frontend/.impeccable/critique/2026-08-18T17-35-25Z__admin-others-pages-leader-knowledge-items-page-tsx.md`.

---

## ADR-067: Card/table split-point dikunci `lg:1024px` (bukan `md:768px`) — implementation-detail correction ADR-066 #1, evidence device-viewport sebenar

**Status:** Accepted — **dibina + verified (2026-08-19, PR #19/#20/#21)**: `lg:hidden`/`lg:block` split-point applied merentas semua 17 fail ADR-066, `Button.tsx`'s `icon-sm`/`icon-md` size variant reused untuk icon-action touch-target. Verified live iPad Air portrait (820px) — card view render betul kat 16/17 fail (platform-console 2 fail reviewed manual sahaja).

**Konteks:** Sebelum mula build ADR-066, `design-system/MASTER.md` dibaca (patut dibaca dulu sebelum draft ADR-066, terlepas — dicatat sebagai proses-gap, bukan kod-gap). Jumpa dua fakta locked sedia ada yang ADR-066 #1's wording ("custom breakpoint token untuk iPad") berisiko langgar:

1. **§2 breakpoint scale** (`2xsm:375 → xsm:425 → sm:640 → md:768 → lg:1024 → xl:1280 → 2xl:1536 → 3xl:2000`) explicitly locked, **"jangan tambah scale bersaing"**.
2. **§9/§11** (ADR-041 amend + ADR-047 adopt) dah putuskan table kekal horizontal-scroll touch-hardened ATAU stacked-card "bila-bila table disentuh" (ADR-047) — tapi **tak pernah nyatakan tier mana** (`md` atau `lg`) jadi split-point card-vs-table. Setiap fail pilih `md:hidden` secara ad hoc (default konvensyen "mobile-first" generik, bukan keputusan device-aware).

Founder tanya: patut challenge MASTER.md punya locked breakpoint scale, atau terima bulat-bulat? Verify guna real device CSS-viewport width (bukan andaian) — carian web, cross-check `dev-toolbox.tech`/`yesviz.com`/Apple dev docs:

| iPad model | Portrait (pt) | Landscape (pt) |
|---|---|---|
| iPad mini (6th gen) | 744 | 1133 |
| iPad / iPad Air | 820 | 1180 |
| iPad Pro 11" | 834 | 1194 |
| iPad Pro 12.9"/13" (M4) | 1024/1032 | 1366/1376 |

**Verdict scale §2: TAK salah, tak perlu challenge.** 768 duduk tepat antara mini-portrait (744) dan regular-portrait (820); 1024 duduk tepat kat sempadan Pro-12.9 portrait. Scale sedia ada dah align dengan real device boundary — tiada tier hilang, tiada sebab tambah scale baharu.

**Bug sebenar ialah tier CHOICE, bukan tier EXISTENCE**: split kat `md:768` (current, semua 10/12 fail leader) — cuma iPad mini portrait (744<768) dapat card; **iPad/Air/Pro-11 portrait (820-834, majoriti device sebenar founder guna) jatuh table** — match tepat apa Assessment B (critique ADR-066) jumpa live pada 820px. Split kat `lg:1024` — semua iPad portrait (744-1032) dapat card **kecuali** Pro 12.9"/13" (tepat sempadan 1024, kekal table — boleh terima, tablet paling besar/ruang paling banyak). Landscape semua iPad (1133-1376) kekal table di kedua-dua pilihan — munasabah, ruang cukup luas untuk table biasa.

**Decision:**
1. **Split-point card/table dikunci `lg:hidden`/`lg:block` (1024px), bukan `md:hidden`/`md:block` (768px)** — guna tier sedia ada dalam scale locked §2, bukan cipta baharu. Ini betulkan ADR-066 Decision #1's wording ("custom breakpoint token") — intent (card cover iPad) tak berubah, implementation detail sahaja dikunci lebih tepat.
2. **Icon-only action button (ADR-066 Decision #3) reuse `Button.tsx`'s `icon` size variant (MASTER.md §6, `h-9 w-9`/`h-11 w-11`)** — bukan invent padding wrapper `p-2`/`min-h-11` ad hoc macam wording asal ADR-066. `Button` dah declare touch-target 44px kat size `md` + convention `aria-label` wajib untuk icon-only (§12).
3. **MASTER.md §9/§11 backfill** — tambah baris eksplisit "card/table split-point = `lg:1024px`, dikunci ADR-067" supaya gap "bila-bila table disentuh" (ADR-047) tak lagi ad hoc per-fail.

**Rationale:** Evidence-based (device-viewport sebenar), bukan preference — `lg:1024` bukan pilihan sebarangan, ia titik di mana majoriti iPad portrait (yang founder confirm device utama, [[project_mobile_ipad_primary_device]]) genuinely dapat manfaat card, sementara landscape (ruang cukup) dan Pro 12.9"/13" (paling besar) kekal table tanpa kerugian UX sebenar. Reuse `Button` `icon` size (bukan wrapper baharu) ikut disiplin "reuse, jangan reka semula" projek ni (sama pattern ADR-065 #10-11). Ini correction implementation-detail sahaja — ADR-066 append-only, tak diedit; ADR-067 narrow #1 dan #3 sahaja, #2/#4/#5 ADR-066 kekal tak berubah.

**Consequence:**
- ADR-066's rollout plan (Consequence #(0)-(3)) kekal sama, cuma langkah (1) "tentukan breakpoint token" sekarang settled: guna `lg:1024` terus, tiada keputusan tambahan diperlukan semasa build.
- `MASTER.md` §9/§11 dikemas kini (bukan ADR, living doc, boleh edit terus) untuk rekod split-point ni sebagai locked rule, rujuk ADR-067.
- Tiada kod ditulis lagi — design-lock sahaja, sama macam ADR-066.

---

## ADR-068: Self-service forgot-password (reset-link via email) — buka semula ADR-065 #5's deferral

**Status:** Accepted — **dibina + verified PENUH di production (2026-08-19)**: backend (`Password::sendResetLink`/`Password::reset`, route `/forgot-password` throttle:6,1 + `/reset-password`, `ResetPasswordMail`, `User::sendPasswordResetNotification()` override) + frontend (`/forgot-password`, `/reset-password`, link pada `SignInForm`/`PlatformLoginForm`) — 6 Feature test baharu (`ForgotPasswordTest`, `Mail::fake()`), 871/871 backend test, `tsc`/`eslint`/`npm run build` bersih. PR #25 merged (`0fae6aa`). **Satu bug production real ditemui sejurus lepas merge**: `frontend/src/proxy.ts`'s `PUBLIC_ROUTES` allowlist tak pernah update untuk dua route baharu ni — setiap visitor logged-out kena redirect balik ke `/signin` sebelum page pun render (feature ni langsung tak jalan untuk use-case sebenar dia). Punca: sesi verify-live PR #25 tersilap kekal authenticated sepanjang test (JS cookie-clear tak sentuh httponly cookie), jadi bug tak ketara masa tu. Root-cause + fix (`PUBLIC_ROUTES` tambah dua route), PR #27, founder squash-merge terus (`2793a48`). **Founder re-verify live production selepas fix — full flow jalan**: request → email sampai → reset → login password baharu terus dashboard. `docs/progress.md` follow-up #28 ada rekod penuh (jangan re-derive di sini).

**Konteks:** ADR-065 (2026-08-18) bina credential delivery (Plunk email) + admin-mediated password reset (platform admin reset sesiapa, leader reset agent dalam org dia sahaja) — tapi #5 secara eksplisit **tak** bina self-service forgot-password penuh, direkod sebagai "boleh jadi build kedua bila lebih confident dengan production workflow/scale". Founder kini mula onboard user sebenar ke sistem live (`appnakhoda.com`) dan minta gap ni ditutup. Audit kod semasa sesi ni (bukan sekadar baca docs) confirm: tiada route `/forgot-password` wujud, `AuthController` cuma ada `login`/`logout`/`me`/`update`/`changePassword` (name-only, tiada broker call), tapi `config/auth.php`'s Laravel password-broker scaffolding (`password_reset_tokens` table, dari default migration `0001_01_01_000000_create_users_table.php`, `expire=60`/`throttle=60`) wujud sebagai **dead code** — tak pernah dipanggil di mana-mana.

**Decision (dari sesi grilling, Q1-Q12):**

1. **Guna Laravel's built-in password-broker facade** (`Password::sendResetLink()`/`Password::reset()`) — bukan custom token flow macam `CredentialDeliveryService`. Broker dah wujud (dead code, `password_reset_tokens` table dah migrated), teruji, dan bentuk risiko dia (link bertoken, bukan password terus) padan tepat dengan token-hash+expiry+throttle yang broker dah sediakan percuma.
2. **Semua role self-service** (leader/agent/platform_admin) — sama macam `changePassword()` sedia ada, tiada gate role. Beza dari ADR-065 #5's dua-tier admin-mediated (yang perlu kawal cross-org sebab reset **oleh orang lain**) — self-service ni user reset password dia sendiri, isu tenant-isolation tak terpakai.
3. **Coexist dengan admin-mediated reset (ADR-065), bukan ganti** — admin-mediated kekal fallback untuk user yang tak boleh akses email sendiri.
4. **Respons `POST /forgot-password` generic, tak leak status email** — sama mesej ("kalau email wujud, link reset dihantar") tak kira email tu wujud dalam sistem atau tidak. Endpoint ni public/tiada auth; respons berbeza = email-enumeration vector.
5. **Mailable baharu `ResetPasswordMail`**, berasingan dari `AccountCredentialsMail` (yang bawa plaintext password — bentuk kandungan berbeza, bukan sekadar wording). Reuse sender address `accounts@appnakhoda.com` (established ADR-065 #4) + Blade Markdown pattern sama struktur `mail.account-credentials`.
6. **`throttle:6,1` (per-IP, 6 request/minit) pada route `/forgot-password`** — proteksi baharu, bukan pattern sedia ada (audit confirm **tiada satu route pun**, termasuk `/login`, guna throttle middleware sekarang dalam codebase ni). Broker's built-in `throttle=60s` (per-email) jalan serentak sebagai lapisan kedua.
7. **Token expiry kekal default Laravel 60 minit** — tak ubah. Beza dengan ADR-065 #6's "tiada expiry" untuk temp password (force-change-on-first-login dianggap cukup mitigate risiko) — reset-link token duduk dalam inbox email (bentuk risiko lain, boleh dibaca orang lain kalau inbox breach), jadi expiry pendek kekal wajar.
8. **`must_change_password` → `false` selepas reset berjaya** — password yang user set dalam page reset **itulah** password sebenar dia (bukan temp password untuk relay macam ADR-065's flow), tiada langkah force-change tambahan diperlukan.
9. **Dua "Forgot password?" link** (`SignInForm.tsx` untuk leader/agent, `PlatformLoginForm.tsx` untuk platform admin) **tapi satu shared `/forgot-password` + `/reset-password` page pair** di belakang — backend logic role-agnostic (broker tak kisah role), redirect selepas reset berjaya ikut role balik dari API response (sama pattern `SignInForm`'s existing `role === "platform_admin"` check).
10. **Tiada session-invalidation tambahan pada reset** — `changePassword()` sedia ada pun tak buat ni (tiada session-management logic wujud langsung dalam codebase ni sekarang). Skop luar ADR ni; boleh jadi ADR berasingan kalau perlu kelak.
11. **Tiada audit-log untuk event reset ni** — satu-satunya audit-log mechanism (`AuditLogService`/`KnowledgeAuditLog`) skop khusus knowledge-item lifecycle, bukan general auth-event log; tiada login/logout/changePassword pun pernah di-log sebelum ni. Buat general-purpose auth audit log baharu ialah scope besar berasingan.
12. **Rollout sequence sama ADR-065 #8** — tiada staging environment (fakta tak berubah): Feature test lokal dengan `Mail::fake()` dulu, PR → CI → merge, verify akhir kat production guna disposable test org (padam lepas confirm).

**Rationale:** #1's reuse broker (bukan custom) ikut disiplin "reuse, jangan reka semula" projek ni yang sama consistent dengan ADR-065 #10-11/ADR-067 #2 — broker dah wujud sebagai dead code, tulis semula token-hash+expiry+throttle logic yang Laravel dah sediakan percuma ialah kerja berlebihan. #4's enumeration-safety dan #6's throttle baharu timbul dari fakta baru (audit sesi ni jumpa endpoint public pertama dalam app tanpa sebarang rate-limit pattern sedia ada) — bukan preference, ia proteksi wajib untuk permukaan serangan baharu yang feature ni buka (email-send trigger, public, tiada auth). #3/#8/#9 pastikan self-service ni **tambahan**, bukan gantikan/ubah ADR-065's admin-mediated flow — dua mekanisme bentuk risiko berbeza (link vs temp-password-terus) kekal berasingan dengan sengaja. #10/#11 kekal skop sempit sengaja (bukan silently-decided-out, direkod eksplisit sebagai luar skop) — elak scope creep pada feature yang founder minta sebagai gap tunggal, bukan peluang untuk redesign auth-security menyeluruh.

**Consequence:**
- Backend: `ForgotPasswordController` (atau tambah kaedah dalam `AuthController`) dengan `forgotPassword()`/`resetPassword()`, route `/forgot-password` (POST, `throttle:6,1`) + `/reset-password` (POST) dalam `routes/api.php`, `ResetPasswordMail` (`app/Mail/`) + view Markdown baharu, Feature test dengan `Mail::fake()` (happy path, invalid/expired token, non-existent email tak leak status).
- Frontend: page `/forgot-password` (request form) + `/reset-password` (token dari query string, set password baharu), "Forgot password?" link ditambah pada `SignInForm.tsx` dan `PlatformLoginForm.tsx`, redirect selepas reset ikut role.
- `docs/deploy-runbook.md` §10 punya post-deploy checklist patut tambah item baharu: verify forgot-password flow guna disposable test org (sama pattern ADR-065 #8's verify step), sekali `docs/progress.md` catat build ni selesai.
- ADR-065's Consequence #5 ("Self-service forgot-password kekal LUAR skop") kini disupersede khusus bahagian tu oleh ADR ni — ADR-065 sendiri tak diedit (append-only), catatan ni sekadar rekod di sini.

---

## ADR-069: Platform Admin — "Usage Analytics" (cross-org usage reporting, date-range) dan "Balance Provider" (LLM cost/token-tracking + provider-balance monitoring)

**Status:** Accepted — **dibina + verified PENUH (2026-08-19)**: Slice 1 (Usage Analytics, PR #29), Slice 2 Group A (cost tracking, PR #30) dan Slice 2 Group B (Balance Provider) kesemuanya dibina, 896/896 backend test, live-verified guna real DeepSeek call (chat completion DAN balance-check API) — lihat `docs/progress.md` untuk butiran penuh setiap slice. Dikunci semasa sesi grilling (`/grilling` skill, chat-based, 11 soalan, 3 pusingan) dengan founder, 2026-08-19.

**Konteks:** Founder onboard beberapa org client sebenar hari ni (2026-08-19) untuk bulan pertama testing, dengan `tier=custom` (label "Unlimited", ADR-044 #11) di-set terus semasa create via `billing_mode=paid`/`tier_at_payment=custom` (RM50 nominal) — bukan flow trial standard (yang default Tier 2 fixed, ADR-044 #12/#21). Tujuan: **belum** confident dengan nombor tier 1/2/3 (RM199/349/699 dan quota per-tier masih "unvalidated against real usage data" — `docs/progress.md`'s Open Items), jadi founder nak monitor penggunaan sebenar sebulan sebelum kunci harga. Dua keperluan berasingan tapi dalam kategori sama (monitoring org untuk keputusan bisnes):

1. **Usage per-org (platform-level visibility)** — `UsageService` (ADR-029/032) dah kira derived-COUNT chat/roleplay + per-agent breakdown, tapi **cuma boleh diakses leader-facing, satu org pada satu masa, bulan-kalendar semasa sahaja** (untuk enforcement, bukan reporting). Platform admin tiada cara tengok merentasi SEMUA org sekali pandang, dan tak boleh pilih date-range custom (trial org mula tengah bulan, bukan 1hb).
2. **Kos LLM sebenar** — **tiada satu row pun dalam database simpan token count/durasi audio** untuk sebarang LLM call (chat/roleplay/coaching/transcription/embedding) — `UsageService` kira BILANGAN turn/session, bukan KOS. Founder juga nak satu page tengok baki semua akaun LLM (DeepSeek, 2× OpenAI, DeepInfra) tanpa pergi browser satu-satu.

Sub-agent research (dispatch semasa sesi grilling) confirm fakta penting yang bentuk keputusan #7 di bawah: dari 4 provider yang sistem ni guna, **cuma DeepSeek** ada API rasmi untuk check baki akaun (`GET /user/balance`, `api-docs.deepseek.com`). OpenAI (`/v1/organization/costs`/`usage/*`, perlu Admin key) cuma pulangkan **sejarah spend**, bukan baki tinggal — endpoint lama (`/v1/dashboard/billing/credit_grants`) dah deprecated untuk key biasa, dan komuniti OpenAI sendiri confirm 2026 ni masih gap terbuka. DeepInfra dan Groq langsung tiada endpoint billing dalam API reference masing-masing — dashboard-only. Audit kod semasa sesi ni juga confirm: transcription provider **live sekarang ialah DeepInfra** (whisper-large-v3, ADR-042/062, Groq env var warisan lama tak dipakai), dan DeepInfra's response field `cost` **dah didokumenkan sebagai menipu** (ADR-042 #4/ADR-062 — dashboard `deepinfra.com/dash/usage` ialah source kebenaran, bukan field `cost` API).

**Decision:**

1. **Mekanisme "unlimited" untuk trial — TIADA kod baharu diperlukan.** `tier=custom` (ADR-044 #11) dah set `agent_limit`/`monthly_message_quota`/`monthly_roleplay_quota` **kesemuanya NULL** (disahkan terus dari `SubscriptionTierDefaults::QUOTAS['custom']`) — org yang founder dah buat hari ni **memang** betul-betul unlimited (agent pun, bukan cuma chat/roleplay). `UsageService`/`AgentController` punya null-check sedia ada (ADR-044's Consequence) dah handle ni betul. Tiada gap ditemui, tiada kerja diperlukan untuk bahagian ni.
2. **Slice 1 (bina dulu) — "Usage Analytics"**: page top-level baharu `/platform/usage-analytics` (bukan tab dalam Organization detail — founder explicit: "jangan tambah lagi information dalam tab organization detail sedia ada, dah terlalu padat"). Terima date-range picker eksplisit (custom start/end, BUKAN reuse `UsageService::currentPeriodStart()`'s bulan-kalendar-reset logic yang direka untuk enforcement, bukan reporting rentas bulan). Papar SEMUA organisasi dalam satu jadual — chat count + roleplay count untuk range dipilih, dengan drill-down per-agent breakdown (extend `UsageService::userBreakdown()`'s pattern, parameterized ikut range, bukan selalu "bulan ni").
3. **Slice 2 (lepas Slice 1) — cost/token tracking, skop 4 daripada 5 LLM call-site.** Track: chat completion (DeepSeek), roleplay turn (GPT-4o, `OPENAI_ROLEPLAY_API_KEY`), coaching report (DeepSeek), transcription (DeepInfra). **Embedding (OpenAI, `OPENAI_API_KEY`) sengaja TAK ditrack dalam log ni** — kos kecil+konsisten per-chunk, kurang material untuk keputusan tier berbanding 4 lain yang variable ikut penggunaan agent.
4. **Table baharu `llm_usage_logs`** (satu row setiap LLM call — `organization_id`, `agent_id` nullable, `provider`, `model`, `purpose` enum, timestamps) — pattern **log berasingan** (macam `knowledge_audit_logs`), BUKAN kolum tambah pada `messages`/`roleplay_messages` — sebab laporan "kos per org" perlu span macam-macam jenis call dalam satu query seragam, dan ni genuinely state baharu (bukan derivable dari row sedia ada macam count message ADR-029 #5). Kolum metric **dua jenis unit** (bukan satu, sebab transcription bukan token-based): `prompt_tokens`/`completion_tokens` nullable (untuk purpose token-based) DAN `audio_seconds` nullable (untuk purpose=`transcription`) — `purpose` tentukan yang mana diisi.
5. **Cost dikira masa report dijana (rate table config), BUKAN precomputed simpan setiap row.** Konsisten dengan prinsip "derived, satu punca kebenaran" yang codebase ni pegang berulang (ADR-021/023/029 #5) — rate table boleh update anytime harga provider naik/turun tanpa backfill data lama. **Amaran eksplisit untuk build sesi akan datang**: JANGAN guna field `cost` dalam response API DeepInfra (confirmed menipu, ADR-042 #4/ADR-062) — rate table kita sendiri (`$0.0002`/min turbo atau `$0.00045`/min full-v3, ikut model yang dipanggil) ialah source kebenaran untuk transcription; untuk DeepSeek/OpenAI, guna harga rasmi published per-token masing-masing.
6. **Cost/token breakdown per-org (dari `llm_usage_logs`) papar dalam "Usage Analytics" (Slice 1's page), BUKAN dalam "Balance Provider".** Audience/jadual sama (senarai org, drill-down per-agent) — tambah kolum "estimated cost" kat situ lagi natural dari pisah ke page lain. "Balance Provider" fokus semata-mata kat baki akaun kita sendiri (bukan atribusi per-org).
7. **Page top-level baharu `/platform/balance-provider` — 4 card, dua mod berbeza ikut fakta provider (#research atas):**
   - **DeepSeek** (akaun chat+coaching): **live** — button "Refresh" panggil `GET https://api.deepseek.com/user/balance` terus, papar baki sebenar real-time, tiada input manual.
   - **OpenAI-Embedding** (`OPENAI_API_KEY`), **OpenAI-Roleplay** (`OPENAI_ROLEPLAY_API_KEY`, akaun berasingan sengaja per ADR-027), **DeepInfra** (transcription): **manual entry** — founder buka dashboard provider sendiri, taip baki (amount + optional note) dalam form kecil. **Simpan BALANCE (baki semasa), BUKAN amount top-up** — tujuan page ni ialah "berapa baki tinggal", cost/spend dah settle di jalur lain (`llm_usage_logs` + rate table, #4-#5). Topup-ledger/reconciliation dua-hala **sengaja tak dibina** — YAGNI, boleh tambah kalau keperluan sebenar timbul.
   - Setiap update manual jadi **row baharu dalam table sejarah** (bukan overwrite satu row) — konsisten dengan cara codebase ni selalu buat (`subscription_payments`, `knowledge_audit_logs` — history table, bukan single-status field). Page papar nilai terkini + "as of [tarikh]" staleness indicator; tiada jadual/cadence update dipaksa.
   - Embedding **turut** masuk balance page (walau keluar skop cost-tracking log, #3) — founder punya niat asal "letak semua balance LLM yang kita guna" cover semua 4 akaun, bukan cuma yang di-cost-track.
8. **Organization detail page sedia ada — TIADA perubahan langsung.** Kedua-dua page baharu (#2, #7) berdiri sendiri di top-level nav Platform Console, bukan tab/section tambahan pada page org detail yang founder confirm "dah terlalu padat".

**Rationale:** #1 timbul dari fact-check kod semasa sesi grilling (`SubscriptionTierDefaults::QUOTAS`) — elak bina mekanisme "unlimited" baharu yang sebenarnya dah wujud, ikut disiplin "reuse, jangan reka semula" projek ni (sama semangat ADR-065 #10-11/ADR-067 #2/ADR-068 #1). #2/#3's turutan (usage-stats dulu, cost-tracking lepas) dipilih atas asymmetry saiz kerja eksplisit yang founder setuju — Slice 1 extend `UsageService` sedia ada (kerja kecil), Slice 2 instrument 4 call-site LLM + table baharu + provider-API integration (kerja besar), dan Slice 1 sahaja dah beri visibility segera untuk trial yang **dah** bermula. #4's dua-unit-metric (token vs audio-duration) BUKAN pilihan reka bentuk sebarangan — ia fakta teknikal (transcription DeepInfra dibilkan per-minit, bukan per-token), skip ni akan hasilkan schema yang tak boleh represent kos transcription betul. #5's amaran field `cost` DeepInfra terus rujuk insiden sesi ADR-042/062 (assistant sendiri pernah tersilap 100× guna field tu) — direkod eksplisit supaya tak berulang bila Slice 2 dibina. #6's placement (cost pada Usage Analytics, bukan Balance Provider) dan #7's manual-entry-simpan-balance-bukan-topup, dan #8's "tiada sentuh org detail" — kesemuanya keputusan founder eksplisit semasa grilling (bukan andaian assistant), direkod di sini supaya sesi build akan datang ikut, bukan re-derive/tanya semula.

**Consequence:**
- **Slice 1 (bina dahulu)**: Backend — `UsageService` dapat kaedah baharu terima date-range eksplisit (contoh `orgUsageInRange()`/`agentUsageInRange()`, kaedah quota-enforcement sedia ada TAK disentuh); endpoint baharu di bawah `/api/platform/*` (`EnsurePlatformAdmin` middleware sedia ada, ADR-044 #2), contoh `GET /api/platform/usage-analytics?from=&to=`. Frontend — page baharu `app/(platform)/platform/usage-analytics/*`, jadual semua org + date-range picker + drill-down per-agent, nav item baharu pada `PlatformSidebar.tsx`.
- **Slice 2 (lepas Slice 1)**: Migration baharu `llm_usage_logs` (kolum di atas, FK `organization_id` cascadeOnDelete, `agent_id` nullOnDelete) + migration baharu untuk manual-balance history (contoh `llm_provider_balances` — `provider`, `amount`, `note` nullable, `recorded_by` FK `users`, timestamps, pattern sama `subscription_payments`). Backend — instrumentation di 4 call-site (`completion.ts`'s DeepSeek chat, roleplay-turn GPT-4o, coaching-report DeepSeek — kesemuanya Next.js per ADR-004, tulis row `llm_usage_logs` lepas setiap call macam pattern write-ahead `messages` sedia ada; `DeepInfraTranscriptionService`, Laravel, tulis row lepas setiap chunk transcribe); rate-table config baharu (contoh `config/llm-rates.php` atau setara TS); `DeepSeekBalanceService`-setara untuk live-refresh; `PlatformLlmBalanceController` (index/store manual entry) di bawah `/api/platform/*`. Frontend — page baharu `/platform/balance-provider` (4 card + update-balance modal untuk 3 provider manual), kolum "estimated cost" ditambah pada Usage Analytics's jadual (Slice 1's page, retrofit).
- Kerja ni **belum ada slot dalam Phase 1-9** — sejajar pattern ADR-029/030/044 (dicadangkan sebagai slice tersendiri, sequence: Slice 1 dulu, Slice 2 kemudian). Tiada perubahan pada `OrganizationScope`/tenant-isolation — kedua-dua page ni platform-level aggregation sahaja (pattern sama ADR-044 #2's `withoutGlobalScope` terkurung), tiada laluan baharu untuk leader/agent sentuh data org lain.

---

## ADR-070: Support Ticket — agent/leader hantar isu (bug/feature request) terus kepada platform owner, dikumpul satu tempat di Platform Console

**Status:** Accepted — **dibina + live-verified PENUH (2026-08-20)**, backend (914/914 backend test lulus) dan frontend (`tsc`/`eslint`/`npm run build` bersih) kedua-dua siap. Verified live end-to-end terhadap dev stack sebenar: agent cipta ticket + attachment R2 sebenar, leader (oversight org-wide) view+reply tanpa hak edit/delete, founder (Platform Console cross-org) view+reply+tukar status, notification betul (agent dapat bila founder reply, leader TAK — konsisten #10), auto-reopen bila reply lepas `solved` (#3) disahkan live, delete disable lepas status tinggalkan `open` disahkan live. **Koreksi #7 selepas build awal (sesi sama)**: priority ditukar dari submitter-set (default `medium`) kepada founder-only sepenuhnya (nullable, tiada default, `PUT /platform/support-tickets/{id}/priority` + filter senarai) — founder jelaskan niat sebenar priority ialah alat triage peribadi dia, bukan input submitter. PR #34, CI green (Backend/Frontend/Vercel), merged ke `main` (`6bd9ff8`) oleh founder. Lihat `docs/progress.md` untuk butiran build penuh.

**Konteks:** Backlog PRD-scoped dah settle sepenuhnya (audit 2026-08-19, follow-up #30 — tiada item code lagi tertunggak, hanya wait-only items). Founder nak mula fokus feature seterusnya, dan perkara pertama yang diminta ialah satu tempat berpusat untuk client (agent/leader) laporkan bug atau minta feature baharu terus kepada founder — supaya tiada laporan "terlepas" (contohnya, tersebar dalam WhatsApp/email peribadi tanpa jejak). Founder bagi reference design eksplisit: TailAdmin demo punya `support-tickets` (senarai, stats card Total/Pending/Solved, tab All/Solved/Pending) dan `support-ticket-reply` (thread conversation dua-hala + sidebar metadata + status dropdown + reply dengan attachment). Sebelum sesi grilling, 4 keputusan awal dah dikunci terus dengan founder (AskUserQuestion, bukan grilling): submitter = agent+leader (semua org user, bukan leader sahaja); attachment dibenarkan (v1); ada field priority; thread reply 2-hala penuh.

**Decision:**

1. **Visibility bertingkat, bukan satu tahap sahaja.** Agent nampak ticket dia hantar sendiri sahaja. Leader nampak **semua ticket dalam org dia** (oversight, konsisten dengan akses leader kat Unanswered Questions/Audit Log) dan **boleh reply** ticket agent dia untuk tambah konteks terus kepada founder — tapi **tak boleh edit metadata atau delete** ticket yang bukan dia punya (lihat #6). Platform admin (founder) nampak dan boleh reply **semua ticket semua org** di `/platform/support-tickets`.
2. **Status (`open`/`in_progress`/`on_hold`/`solved`) 100% founder-controlled.** Submitter (agent/leader) tak boleh tukar status field secara terus — hanya founder (`platform_admin`) yang boleh, konsisten dengan pattern Unanswered Questions (leader/founder je yang tukar status lifecycle, bukan pihak yang buat laporan). Default `open` bila ticket dicipta.
3. **Auto-reopen ke `open` bila submitter (atau leader-oversight) reply pada ticket status `solved`.** Terus jaga tujuan asal feature ni — kalau ada reply lepas `solved`, mesti ada sesuatu belum settle betul, jangan biar tersembunyi dalam tab "Solved".
4. **Thread 2-hala, mesej immutable.** `support_ticket_messages` — satu row setiap mesej (author sebenar via `author_id` FK `users`, BUKAN pattern `role` enum macam `Message`/`RoleplayMessage` yang AI-chat-shaped). Mesej **tak boleh edit/delete** lepas dihantar — clarify guna reply baharu, ikut prinsip audit-trail app ni (Knowledge Audit Log, Conversation history).
5. **Metadata ticket (`subject`/`category`) boleh edit bila-bila status, tapi hanya oleh creator asal (`created_by`).** Leader-oversight (#1) tak lanjut kepada hak edit metadata ticket orang lain. (Priority TIDAK termasuk di sini — lihat #7, dikoreksi selepas build awal.)
6. **Delete dibenarkan (founder eksplisit nak fleksibel, "untuk kebaikan platform, tak payah terlalu strict") — tapi terhad kepada status `open` sahaja, dan hanya oleh creator asal.** Sekali founder dah mula bertindak (`in_progress`/`on_hold`/`solved` atau dah ada reply founder), delete di-disable — elak hilang sejarah resolution founder dah letak, jaga tujuan asal "founder takkan terlepas". Delete = hard delete, cascade `support_ticket_messages` + `support_ticket_attachments` + padam object R2 berkaitan (pattern sama `RecordingAnalysisController::destroy()`).
7. **Category** — enum kecil tetap: `bug` / `feature_request` / `other`, submitter set semasa create, boleh edit (#5). **Priority — DIKOREKSI selepas build awal (2026-08-20, sesi sama): founder-only sepenuhnya, bukan field submitter langsung.** Founder jelaskan niat sebenar: priority ialah alat triage/filter peribadi founder untuk queue dia (`/platform/support-tickets`), bukan sesuatu submitter patut nilai. Submitter tak nampak, tak set, tak edit field ni — form create dan edit org-side tiada field priority langsung. Enum kecil tetap: `low` / `medium` / `high`, **nullable, tiada default** (ticket mula tanpa priority, "Unset", sampai founder assign). Founder set/tukar via `PUT /platform/support-tickets/{id}/priority`, dan senarai platform-side boleh filter ikut priority. Category kekal guna pattern DB-enum + model constant (macam `UnansweredQuestion`), bukan `string` terbuka macam `Notification.type`.
8. **Attachment — R2 presign pattern (macam `RecordingAnalysis`/`SubscriptionPayment`), tapi jadi enforcement pertama yang sebenar-benar dikuatkuasakan server-side untuk pattern ni.** Fact-check kod semasa grilling confirm `RecordingAnalysisController`/`SubscriptionPaymentController` punya presign langsung tiada had saiz/jenis fail server-side (cuma validate string extension) — sesuai untuk audio yang genuinely besar, **tak** sesuai untuk attachment ticket (screenshot/video pendek/PDF, sepatutnya kecil). Had: `png`/`jpg`/`webp`/`mp4`/`pdf`, max 20MB/fail (selaras nombor `SourceDocumentController` punya `max:20480`, bukan nombor baharu), max 5 fail setiap mesej. Satu attachment belongs kepada satu `support_ticket_messages` row (bukan kepada ticket terus) — attachment melekat pada mesej yang bawa dia.
9. **Tiada had ticket serentak per org, tiada auto-archive/lifecycle policy untuk v1.** Support ticket bukan cost driver (lain dengan quota chat/roleplay/LLM), tiada sebab bisnes untuk hadkan. Volume sistem masih rendah (baru live) — archive/auto-close boleh tambah kemudian kalau volume dah besar; YAGNI buat masa ni.
10. **Notification in-app sahaja (waris keputusan sedia ada, bukan keputusan baharu)** — sistem ni dah locked in-app-only (Phase 5, ADR-016/ADR-024 #7, 60s client-side polling, tiada channel email/SMS). `NotificationService` dapat kaedah baharu `notifyPlatformAdmins()` (loop `User::whereNull('organization_id')`, sama struktur `notifyLeaders()`'s loop). Ticket baharu dicipta ATAU reply dari pihak org (agent/leader) → `notifyPlatformAdmins()`. Reply dari founder → `notify()` terus kepada `support_tickets.created_by` (submitter asal, bukan semua leader org — dia yang tanya, dia yang patut tahu jawapan datang).
11. **Stats card (Total/Open/Solved) + tab (All/Open/Solved) pada KEDUA-DUA sisi** — senarai org-side (submitter punya ticket sendiri/org) dan senarai platform-side (semua org). Kos backend murah (satu `COUNT` tambahan per status-group, guna `OPEN_STATUSES`/`SOLVED_STATUSES` model constants macam `UnansweredQuestion::PENDING_STATUSES`/`RESOLVED_STATUSES`).

**Rationale:** #1's visibility bertingkat ikut prinsip akses sedia ada app ni — leader selalu ada pandangan lebih luas dari agent (Knowledge, Unanswered Questions, Audit Log semua begitu), pelik kalau ticket jadi satu-satunya kawasan leader buta kat aktiviti agent dia. #2/#3's status-lifecycle-founder-sahaja + auto-reopen kekal setia kepada tujuan asal ("takkan terlepas") — kalau submitter boleh tutup ticket sendiri, risiko besar founder terlepas isu yang sebenarnya belum selesai di sisi kod/infra. #4's mesej-immutable dan #5/#6's edit-metadata-vs-delete-terhad ialah nuance eksplisit founder semasa grilling — founder nak fleksibiliti (Q5) tapi bila digali (Q10) sebenarnya nak fleksibiliti berhad (metadata bebas edit, delete terhad kepada sebelum founder bertindak), bukan fleksibiliti tanpa had yang boleh musnahkan sejarah resolution. #8's keputusan untuk enforce had (bukan ikut precedent longgar `RecordingAnalysis`) ialah fakta teknikal + risiko: attachment ticket ialah generic user upload (bukan audio terkawal dari flow rakaman sendiri), had nyata perlu untuk elak abuse storan R2. #10 sengaja rekod sebagai "waris keputusan sedia ada, bukan keputusan baharu" supaya sesi build tak tersalah anggap email notification perlu dibina — ADR-016/024 dah kunci in-app-only app-wide.

**Consequence:**
- **Migration baharu (3 table):** `support_tickets` (`organization_id` FK via `BelongsToOrganization`, `created_by` FK `users`, `subject` string, `category` enum, `priority` enum **nullable, tiada default** (#7, dikoreksi — migration susulan `2026_08_20_100000` ubah dari `default('medium')` asal, pgsql perlu drop+re-add CHECK constraint terus sebab `Blueprint::enum()->change()` hasilkan SQL tak sah bila digabung dengan drop-default/drop-not-null, pattern sama `roleplay_sessions.difficulty`'s migration 170001), `status` enum default `open`, index `['organization_id', 'status']` macam `unanswered_questions`); `support_ticket_messages` (`support_ticket_id` FK cascadeOnDelete, `organization_id` denormalized — sebab sama `knowledge_versions.organization_id`, `author_id` FK `users`, `body` text); `support_ticket_attachments` (`support_ticket_message_id` FK cascadeOnDelete, `object_key`, `filename`, `mime_type`, `size` unsignedBigInteger).
- **Model:** `SupportTicket` (trait `BelongsToOrganization`, constants `OPEN_STATUSES = ['open','in_progress','on_hold']` / `SOLVED_STATUSES = ['solved']`, relasi `messages()` hasMany, `creator()` belongsTo); `SupportTicketMessage` (relasi `ticket()` belongsTo, `author()` belongsTo, `attachments()` hasMany); `SupportTicketAttachment` (belongsTo `message()`).
- **Backend routes:** Group `auth:sanctum`+`account.active` biasa (agent+leader, bukan group `leader`) — `GET/POST /support-tickets` (list ikut role: agent=`created_by=self`, leader=`organization_id=self`; create, **tiada param `priority`**), `GET/PUT/DELETE /support-tickets/{id}` (PUT=edit `subject`/`category` sahaja creator-only, DELETE=creator-only+status=open-only, kedua-dua 403 kalau bukan pemilik), `POST /support-tickets/{id}/messages` (reply, leader boleh reply ticket org dia), `POST /support-tickets/attachments/presign` (R2 presign, `object_key` pattern `support-tickets/{org}/{ticket}/{uuid}.{ext}`, validate extension + `mimes` allowlist + `max:20480`), `GET /support-tickets/{id}/attachments/{attachment}/download` (signed URL, pattern sama `SubscriptionPaymentController::downloadReceipt()`). Group `platform_admin`+`prefix('platform')` sedia ada — `GET /support-tickets` (semua org, filter status/category/org/**priority**), `GET /support-tickets/{id}`, `POST /support-tickets/{id}/messages`, `PUT /support-tickets/{id}/status` (founder-sahaja), `PUT /support-tickets/{id}/priority` (founder-sahaja, #7), `GET /support-tickets/{id}/attachments/{attachment}/download`.
- **`NotificationService`:** kaedah baharu `notifyPlatformAdmins(string $type, string $title, ?string $body, ?string $link)`. **Gap ditemui semasa build, bukan semasa grilling**: `notifications.organization_id` masih `NOT NULL` (`foreignId()->constrained()`) sejak migration asal — `notify()` akan cuba insert `organization_id = null` untuk recipient `platform_admin` dan gagal di peringkat DB. Migration baharu diperlukan: `$table->foreignId('organization_id')->nullable()->change()` pada `notifications` (FK constraint sedia ada kekal, cuma nullability berubah) — laluan pertama sistem ni betul-betul notify seorang platform_admin, laluan sedia ada semua andaikan recipient sentiasa ada org.
- **Frontend:** page org-side baharu `/support` (list, shared Agent+Leader Portal — nav item baharu dalam shell sedia ada) + `/support/[id]` (detail+thread+reply, edit/delete metadata untuk creator). Page platform-side baharu `/platform/support-tickets` (list cross-org, nav item ke-6 pada `PlatformSidebar.tsx`) + `/platform/support-tickets/[id]` (thread+reply+status dropdown). Guna primitif ADR-066/067 sedia ada (`useStaleWhileRefetch`, `DataTableContainer` + `STICKY_FIRST_COL_CLASS`/`STICKY_LAST_COL_CLASS`, breakpoint `lg:1024px`) — tiada primitif baharu perlu direka. (`IconActionButton` **tak** dipakai di sini — tiada icon-only action pada list manager ni, semua action guna `Button` label penuh.)
- Kerja ni **belum ada slot dalam Phase 1-9** (feature baharu selepas backlog PRD asal settle, sama kelas dengan ADR-069). Tiada perubahan pada `OrganizationScope`/tenant-isolation sedia ada — `support_tickets`/`support_ticket_messages` guna `BelongsToOrganization` macam biasa, `support_ticket_attachments` tiada `organization_id` terus (scoped melalui parent message), akses platform-side guna `EnsurePlatformAdmin` sedia ada (ADR-044 #2), tiada laluan baharu untuk satu org nampak/sentuh ticket org lain.

---

## ADR-071: Scenario Builder — extend "Teach the Assistant" (BUILD-1..9) untuk turut bina `roleplay_scenarios` via chat

**Status:** Accepted — **dibina + live-verified PENUH (2026-08-20)**, sesi sama dengan grilling. Dikunci via `/grilling` (2 pusingan penuh + 1 pusingan koreksi pertengahan sesi) sebelum apa-apa kod ditulis, ikut pattern repo ni untuk setiap feature area baharu (ADR-066/068/070). Backend: 2 migration baharu (pgsql CHECK-constraint drop/re-add untuk `conversations.mode`, kolum baharu `roleplay_scenarios`) dijalankan terhadap Postgres sebenar, `RoleplayScenarioController`/`ConversationController` dikemas kini, 5 test baharu (`ScenarioBuilderTest`) — **919/919 backend test lulus**. Frontend: `scenarioBuilder.ts` (mirror `knowledgeBuilder.ts`), 2 route `/llm/scenario-builder-*`, `BuilderChat.tsx` (shared shell, refactor dari `KnowledgeBuilderChat.tsx` asal), `BuilderModeSelectModal.tsx`, `TeachTheAssistantClient.tsx` — `tsc`/`eslint`/`npm run build` bersih. **Refinement ditemui semasa live-verify (bukan semasa grilling)**: redirect asal ke `/roleplay-scenarios` je (list penuh) buat leader kena cari sendiri draf baharu — founder tanya kenapa tak macam Knowledge Builder yang landing terus di item punya edit page. Dibetulkan tanpa route baharu: redirect bawa `?scenario={id}`, `RoleplayScenariosManager.tsx` baca param tu lepas list load dan auto-buka Edit modal untuk row tu sahaja (guna mekanisme modal sedia ada, bukan page baharu) — lihat Consequence. Live-verified end-to-end (dev stack sebenar, real DeepSeek call, real Postgres) DUA kali (sebelum dan lepas refinement ni): popup pilih mode, chat clarifying-question sebenar, Generate Draft → scenario `inactive` auto-cipta dengan `creation_method=ai_scenario_builder`, redirect terus landing di Edit modal terisi pra (kali kedua training type match betul dari senarai org), Activate toggle tukar status ke `active` + butang Start muncul semula, zero console error. Branch `feat/adr-071-scenario-builder`, belum dibuka PR (founder belum minta).

**Konteks:** Founder tanya sama ada "Teach the Assistant" (AI Knowledge Builder, `docs/prd.md` §8.9, BUILD-1..9) turut cover pembinaan role-play scenario — jawapan asal: tidak, ia knowledge-only, scenario ialah feature berasingan sepenuhnya (`roleplay_scenarios`, ROLE-4/12, ADR-017/ADR-026 #7). Founder kemudian cadang extend surface yang sama: leader chat terangkan situasi/customer personality/tahap kesukaran, model tanya soalan klarifikasi, generate draft yang masuk terus ke scenario CRUD sedia ada — dengan satu popup pilihan mode ("Add Knowledge" / "Build Scenario") bila buka page.

Fakta kritikal ditemui semasa grilling (kod di-`Read` terus, bukan andaian): `RoleplayScenarioController::store()` **tiada draft/publish gate langsung** — `status` terus `'active'` on create, untuk kedua-dua leader (shared) dan agent (private) — beza jelas dari Knowledge Library. Sesi ni pada mulanya salah kaitkan risiko ni dengan "On-the-Spot" punya random-scenario-pick — **koreksi**: On-the-Spot (ADR-039 #1) langsung tak sentuh scenario (`roleplay_scenario_id: null`), dan "Start" sentiasa hantar `scenario.id` eksplisit dari row yang dipilih (kod random-pick di `RoleplaySessionController::store()` line ~82 ialah dead code peninggalan "Quick Drill" lama, tiada caller frontend guna dia). Risiko sebenar: sebarang scenario yang dicipta (termasuk AI-generated yang leader belum semak) **terus boleh di-Start oleh mana-mana agent dalam org serta-merta**, sebab `status='active'` ialah default satu-satunya create path sedia ada — bukan pasal random-pool, tapi pasal ketiadaan gate langsung.

**Decision:**

1. **Satu surface, bukan dua.** `/leader/knowledge-builder` kekal satu page. Bila mula conversation baharu (tiada `?conversation=` di URL), popup keluar pilih mode: "Add Knowledge" atau "Build Scenario" — starter message assistant berbeza ikut pilihan. `conversations.mode` dapat value ketiga `scenario_builder` (migration tambah value pada column `enum` sedia ada, `2026_08_08_160002_add_mode_to_conversations_table.php` — Postgres `enum()->change()` punya isu SQL sedia ada didokumenkan (ADR-070's migration note, pattern sama `roleplay_sessions.difficulty`), jangkakan workaround drop-constraint/alter/re-add yang sama). `ConversationController::store()`'s guard sedia ada (`mode==='knowledge_builder' && role!=='leader'` → block) kena extend cover `scenario_builder` sekali — leader-only (#7) dikuatkuasakan server-side, bukan UI-level sahaja.
2. **Popup cuma untuk conversation baharu, mode locked lepas pilih.** Resume via `?conversation={id}` skip popup terus (mode dah fixed pada row `conversations.mode` — invariant sedia ada, tak berubah lepas cipta).
3. **Chat turn — mirror `handleKnowledgeBuilderTurn()` tepat, tiada gate.** `handleScenarioBuilderTurn()` (fungsi baharu, `frontend/src/lib/ai/scenarioBuilder.ts`) — `generateText()` plain, tiada sufficiency-gate/gatekeeper, sama alasan asal: "leader authoring content, leader yang putuskan bila cukup, bukan model". Guna `checkChatQuota()`/pool sama (ADR-032), tiada pool ketiga.
4. **Auto-create scenario record lepas "Generate Draft" — TAPI `status` default `'inactive'` khas untuk laluan AI ni.** `generateScenarioBuilderDraft()` — `generateObject` terhadap transkrip → POST terus ke `POST /api/roleplay-scenarios` sedia ada, dengan `creation_method='ai_scenario_builder'` (lihat #5). `RoleplayScenarioController::store()` kena kemas kini: kalau `creation_method === 'ai_scenario_builder'`, `status` set `'inactive'` (bukan `'active'` macam create path sedia ada); untuk setiap laluan lain (manual leader/agent, `creation_method` kosong/`'manual'`), kekal `'active'` macam sekarang — **backward-compatible penuh**, tiada scenario/test sedia ada terjejas.
5. **Schema — 2 kolum baharu pada `roleplay_scenarios`, mirror `knowledge_versions` punya pattern tepat**, bukan reka pattern baharu: `creation_method` (`enum`, nilai `['manual', 'ai_scenario_builder']`, default `'manual'` bila tak dihantar — sama struktur migration `2026_08_05_060003_create_knowledge_versions_table.php`), `source_conversation_id` (nullable `foreignId` ke `conversations`, migration berasingan — sama pattern `2026_08_08_160003_add_source_conversation_id_to_knowledge_versions_table.php`). Ni tutup gap traceability/audit yang sebelum ni (draf awal sesi) dicadang skip — founder eksplisit risau "susah nak track mana datang masalah" kalau tiada jejak asal.
6. **Landing — redirect ke `/roleplay-scenarios` (page sedia ada), TIADA UI baharu langsung.** Bukan embedded-form/dedicated-page/modal-prefill (semua opsyen ni dipertimbang dan ditolak) — record dah wujud (langkah #4), jadi leader terus nampak row baharu berstatus **Inactive** dalam list sedia ada, guna Edit modal sedia ada (`RoleplayScenariosManager.tsx`) untuk semak/ubah, dan butang **Activate** sedia ada (`toggleStatus()`) jadi mekanisme "confirm publish" — **reuse 100% surface sedia ada**, tiada page/modal/component baharu untuk step review ni. Ini sengaja mirror shape `KnowledgeBuilderChat.tsx`'s `router.push()` selepas Generate Draft — auto-create → redirect ke page sebenar — bukan diverge kepada shape baharu.
7. **Leader-only, penuh.** Scope sama macam Teach the Assistant sedia ada. Agent-facing AI scenario-builder (agent dah ada CRUD manual sendiri, ADR-026 #7) **sengaja di luar skop ADR ni** — boleh jadi ADR berasingan kalau keperluan sebenar timbul kemudian, elak scope creep sekali jalan.
8. **`training_type_id`/`product_id` — reuse `resolveByName()` tepat** (fungsi sedia ada `knowledgeBuilder.ts`, match nama dari senarai org sendiri, `null` kalau tiada match, tak reka nama baharu). Quirk sedia ada dikekalkan sengaja, tak dibetulkan sini: modal "Edit Scenario" disable butang Save selagi `training_type_id` kosong (walaupun backend/ADR-039 #7 kata field ni optional) — tapi butang **Activate** (#6) **tak** laluan validation modal ni langsung, jadi leader boleh Activate draf AI terus tanpa training type kalau tak match, dan cuma terhad bila dia pilih *edit* field lain lepas tu.
9. **Tiada regenerate-per-field (setara BUILD-6).** Draf scenario cuma 4 field (`title`/`situation_brief`/`customer_personality`/`difficulty`) — jauh lebih kecil dari knowledge item. Leader edit terus dalam modal sedia ada atau minta assistant ubah dalam chat sebelum generate — route LLM ketiga untuk manfaat marginal ni overbuild.
10. **Bukan "Scenario Authoring" penuh — eksplisit dicatat supaya tak dibaca sebagai langgar exclusion `docs/prd.md` line 93.** PRD kunci "full role-play Scenario Authoring (custom behaviour/difficulty rule engine)" di luar skop MVP, hanya basic CRUD (ADR-017) dibenarkan. ADR ni **hanya** tambah cara AI-assisted isi field CRUD basic yang sama (chat, bukan borang manual) — tiada rule engine baharu, tiada logik custom-behaviour/difficulty ditambah pada sesi role-play itu sendiri.

**Rationale:** Keputusan #4/#5/#6 ialah hasil satu pusingan koreksi eksplisit semasa grilling — cadangan awal (prefill-only, tiada auto-create, embedded-form baharu pada page builder) nampak "selamat" tapi sebenarnya optimize untuk kurang kerja, bukan untuk maintainability jangka panjang (founder tanya soalan ni terus). Bila diperiksa semula, auto-create+`inactive`-default menang pada DUA paksi serentak, bukan trade-off: (a) **konsisten** dengan shape Knowledge Builder sedia ada (auto-create → redirect ke page sebenar → reuse surface review sedia ada) — satu mental model untuk seluruh "Teach the Assistant", bukan dua cara berbeza untuk dua mode; (b) **kurang UI baharu**, bukan lebih — sebab `RoleplayScenariosManager.tsx` dah ada Edit modal + Activate/Deactivate toggle pada setiap row, jadi tiada page/modal/component baharu perlu direka untuk step "review sebelum live" tu, beza dari embedded-form/dedicated-page yang keduanya cipta UI yang tak wujud untuk sebab lain. #6's "Activate" toggle sedia ada menjadi mekanisme confirm — bukan concept governance baharu, model `RoleplayScenario` punya comment sedia ada ("no draft/publish concept, same as Product/KnowledgeCategory") kekal betul, kita cuma tukar **default value** status bila `creation_method=ai_scenario_builder`, bukan tambah state/concept baharu.

#5's penambahan `creation_method`/`source_conversation_id` (dipertimbang untuk *skip* pada draf awal sesi) dibalikkan atas sebab sama — founder eksplisit nyatakan risau kebolehjejakan isu masa depan; parity penuh dengan `knowledge_versions`'s pattern audit sedia ada (yang dah terbukti berfungsi) kos jauh lebih rendah dari risiko "tiada jejak asal" kemudian.

#8's koreksi risiko (bukan random-pool, tapi ketiadaan gate langsung) penting direkodkan dengan jujur — ia tukar *sebab* keputusan #4 kekal sah (leader tetap perlu semak dulu sebelum agent lain boleh Start), walaupun premis asal (On-the-Spot random-pick) salah. #7's leader-only dan #9's skip-regenerate kedua-duanya scope-discipline mudah — tiada keperluan sebenar timbul lagi untuk sama ada satu, elak over-engineer untuk hipotesis masa depan (bercanggah dengan semangat #4/#5/#6's push-back terhadap shortcut, tapi konsisten: push-back tu pasal *maintainability paksi yang genuinely berisiko* — audit trail, konsistensi shape — bukan pasal "buat semua boleh dibuat sekali").

**Consequence:**
- **Migration (backend):** (1) `2026_08_08_160002_add_mode_to_conversations_table.php`'s enum diperluas untuk value `scenario_builder` — migration baharu, expect workaround drop-constraint/alter/re-add pattern (ADR-070's catatan, sama isu `Blueprint::enum()->change()` pada pgsql). (2) Migration baharu pada `roleplay_scenarios`: `creation_method` (`enum`, `['manual','ai_scenario_builder']`, default `'manual'`), `source_conversation_id` (nullable `foreignId` → `conversations`, `nullOnDelete`).
- **Backend:** `RoleplayScenario` model — `Fillable` attribute tambah `creation_method`/`source_conversation_id`. `RoleplayScenarioController::store()` — terima `creation_method` (`nullable`, `Rule::in(['manual','ai_scenario_builder'])`), `source_conversation_id` (`nullable`, `Rule::exists('conversations','id')`), logik `status` bersyarat (`'inactive'` untuk `ai_scenario_builder`, else `'active'` macam sekarang). `ConversationController::store()` — extend `Rule::in()` dan guard leader-only sedia ada untuk cover `scenario_builder`.
- **Frontend:** `frontend/src/lib/ai/scenarioBuilder.ts` (baharu, mirror struktur `knowledgeBuilder.ts` — `handleScenarioBuilderTurn()`, `generateScenarioBuilderDraft()`, tiada fungsi regenerate setara #9). 2 route baharu: `/llm/scenario-builder-turn`, `/llm/scenario-builder-draft` (tiada `-regenerate`, #9). Popup mode-select baharu pada `/leader/knowledge-builder` page (component baharu, mungkin `BuilderModeSelectModal.tsx` atau setara) — muncul bila `!conversationId` sahaja (#2). `KnowledgeBuilderChat.tsx` kena terima `mode` prop atau di-split kepada shared chat-shell + dua system-prompt/starter-message berbeza — butang "Generate Draft" panggil `generateScenarioBuilderDraft()` bila mode scenario, redirect `router.push('/roleplay-scenarios')` (bukan ke edit page item, #6) lepas berjaya.
- **Draf schema (`generateObject`)** untuk scenario: `title`, `situation_brief`, `customer_personality`, `difficulty` (`enum` easy/medium/hard), `training_type_name`/`product_name` (nullable, resolve via `resolveByName()` #8 — perlu fetch `listRoleplayTrainingTypes()`/`listProducts()` org sendiri dulu, pattern sama `generateKnowledgeBuilderDraft()`'s fetch categories/products).
- Kerja ni **belum ada slot dalam Phase 1-9** — feature baharu selepas backlog PRD asal settle, sama kelas dengan ADR-069/070. Tiada perubahan pada `OrganizationScope`/tenant-isolation sedia ada. Tiada breaking change pada `roleplay_scenarios`/`conversations` punya create path sedia ada — semua kolum/value baharu nullable/berdefault, backward-compatible penuh.
- **Refinement ditemui semasa live-verify, direkod di sini bukan sebagai keputusan baharu** (Status line ada konteks penuh): redirect (#6) bawa `?scenario={id}`, bukan URL kosong. `RoleplayScenariosManager.tsx` — `useSearchParams()` (page `/roleplay-scenarios` kena bungkus `<Suspense>`, sama pattern `/leader/knowledge-builder`), `useEffect` (guard `useRef` sekali sahaja) cari scenario dari senarai yang dah load ikut id, panggil `openEditModal()` sedia ada terus. Tiada route/modal-prefill-via-cross-page-fetch baharu — masih 100% guna Edit modal + Activate toggle sedia ada (#6), cuma auto-buka untuk row yang betul instead of leader kena scroll cari.

---

## ADR-072: Public surface minimization — pre-auth bundle tak boleh bawa endpoint modul lain

**Status:** Accepted — **dibina + verified (2026-08-20, sesi sama dengan grilling).** Frontend: `lib/api.ts` dipecah, `npm run build` (tsc+eslint+build) bersih, bundle root chunk `/signin` diverifikasi bebas endpoint faraid/leader/roleplay/llm-builder. Backend: `bootstrap/app.php` 500→401 fix, 919/919 test lulus. Branch `feat/adr-072-public-surface-minimization`, belum dibuka PR.

**Konteks:** Ditemui semasa audit exposure permukaan API `account.appnakhoda.com`/`console.appnakhoda.com` (2026-08-20) — kaedah pasif sepenuhnya (HTTP GET/POST guna curl/browser, baca HTML + `/_next/static` JS bundle chunk yang browser mana-mana pun download bila buka page login, DNS/whois). **Auth confirmed selamat**: semua `/api/*` tanpa credential ditolak (500/401, tiada bypass), `POST /api/login` credential salah pulang 422 standard Laravel, tiada data pengguna atau tenant lain didedah. `GET https://api.appnakhoda.com/api/me` (unauth) live-verified terus dalam browser — status 500, body `{"message": "Server Error"}` sahaja, **tiada stack trace/file path/query bocor** — confirm prod `APP_DEBUG=false` (`.env` tempatan punya `APP_DEBUG=true` cuma untuk dev, tak reflect prod).

Yang bocor bukan auth atau data — **struktur produk penuh**: nama semua modul (`faraid`, `leader` (RAG source-documents, roleplay-training-types, agents/downline), `roleplay-scenarios`/`roleplay-sessions`/`recording-analyses`, `platform/organizations`/`sharing-groups`/`llm-provider-balances`, `support-tickets`) boleh dibaca terus dari JS chunk yang dimuat pada page login PUBLIK, sebelum sesiapa login. Punca (kod dibaca terus, bukan andaian): `frontend/src/context/AuthContext.tsx` import `getMe`/`login`/`logout` dari `frontend/src/lib/api.ts` — satu fail monolith 2635 baris, 293 export, simpan endpoint SEMUA modul sekali. `AuthContext` dipakai `frontend/src/app/layout.tsx` (root layout), yang wrap **semua** route termasuk `/signin`, `/forgot-password`, `/reset-password` — dan `console.appnakhoda.com` (`/platform/*`) satu deployment/root layout yang sama dengan `account.appnakhoda.com` (confirmed via `next.config.ts` — satu rewrite proxy `/api/:path*`, tiada domain-split routing berasingan). Next.js punya automatic chunk-splitting letak fail besar yang dipakai merentasi banyak route dalam **shared chunk** yang dimuat awal, jadi seluruh senarai endpoint terikut sekali walaupun page login tu sendiri cuma guna 3 fungsi auth.

**Decision:**

1. **Prinsip locked untuk app ni:** chunk/bundle yang dimuat pada mana-mana route **pre-auth** (`/signin`, `/forgot-password`, `/reset-password`, dan root layout/shared component yang wrap kedua-duanya) **hanya boleh** bawa reference kepada endpoint auth (`/api/login`, `/api/logout`, `/api/me`, `/api/change-password`, `/api/forgot-password`, `/api/reset-password`, `/sanctum/csrf-cookie`). Endpoint modul lain (`faraid`, `leader`, `roleplay`, `platform`, `support-tickets`, dll — semasa ini ATAU akan datang) **tak boleh** reachable dari kod yang di-import root layout atau AuthContext.
2. **Struktur fail — 4 fail baharu, bukan 6+1 macam draf awal.** Fact-check semasa implement (bukan draf grilling asal) confirm cuma AuthContext + 6 komponen form auth (`SignInForm`, `PlatformLoginForm`, `ForgotPasswordForm`, `ResetPasswordForm`, `ChangePasswordForm`, `UserMetaCard`) yang import fungsi auth-specific dari `lib/api.ts` — jadi split sebenar jauh lebih surgical dari anggaran awal: `lib/api/client.ts` (shared `apiFetch`/`ApiError`/`parseErrorResponse`/`ensureCsrfCookie`), `lib/api/auth.ts` (`AuthUser`/`login`/`logout`/`changePassword`/`forgotPassword`/`resetPassword`/`getMe`/`updateMe`, import dari `client.ts` sahaja), `lib/api/rest.ts` (baki 285 export — leader/roleplay/faraid/platform/support, satu fail, import `apiFetch`/`ApiError`/`parseErrorResponse` dari `client.ts`), `lib/api/index.ts` (barrel `export *` ketiga-tiga, kekalkan `@/lib/api` import path untuk 62 fail lain yang tak disentuh langsung). `AuthContext.tsx` dan 6 komponen form tu import terus dari `lib/api/auth`/`lib/api/client` (bukan barrel) — ini kritikal: module graph dari root layout tak pernah reach `rest.ts` langsung (bukan bergantung kepada tree-shaking berjaya buang unused export, yang punca asal bug ni sejak mula).
3. **Enforcement — written rule, bukan tooling.** Rule ni masuk `AGENTS.md` punya "Non-negotiable rules" (rujuk ADR ni untuk detail penuh) supaya setiap sesi AI/developer akan datang nampak terus dari entry point, bukan cuma terkubur dalam `adr.md`. CI bundle-size/content check **sengaja tak dibina sekarang** — dicatat sebagai known gap di Consequence, boleh direvisit bila keperluan sebenar timbul (pattern sama ADR-048/066's open item).
4. **Di luar skop ADR ni (sengaja):**
   - **Status code `/api/*` pulang 500 bukan 401 bila unauth** — punca lain (bukan bundle-splitting), tiada data bocor (verified #Konteks), severity rendah (wrong status code + log noise). Root cause sebenar (confirm reproduce tempatan, `storage/logs`/response body): Laravel default `Authenticate::redirectTo()` cuba `route('login')` bila request tak hantar header `Accept: application/json` (browser/curl polos — tepat macam apa recon guna, tapi bukan `apiFetch()` app ni sendiri yang sentiasa set header tu) — app ni API-only (ADR-001), tiada route bernama `login`, jadi `RouteNotFoundException` terlepas tak ditangkap, jadi 500. Dibetulkan sebagai bugfix biasa (bukan keputusan arkitektur), rekod di `progress.md`, bukan ADR.
   - **Hardening response error (stack trace leak)** — tiada tindakan perlu, prod `APP_DEBUG=false` dah confirmed live (#Konteks). Dicatat sebagai fakta, bukan keputusan.

**Rationale:** Ini bukan respons kepada breach — auth tetap utuh, tiada data pengguna/tenant terdedah, endpoint tetap perlukan credential untuk dipanggil. Kelayakan ADR datang dari **recurrence risk**, bukan severity semasa: tanpa prinsip locked, modul baharu (contoh ADR-071 Scenario Builder yang baru sahaja siap) boleh senang ulang kesilapan sama — tambah fungsi baharu ke fail/context yang di-import root layout tanpa developer/AI perasan ia jadi shared pre-auth chunk. Skop sengaja luas (prinsip am "public surface minimization", bukan sekadar "pecah `lib/api.ts`") supaya ADR ni kekal rujukan relevan untuk sebarang modul akan datang, bukan cuma fix sekali untuk satu fail. 500-vs-401 dan error-hardening sengaja dikeluarkan dari skop — dua-dua punca teknikal berbeza, tiada keputusan arkitektur baharu diperlukan untuk salah satu (satu genuine bug, satu dah confirmed selamat), gabung dia dalam ADR sama akan cairkan fokus prinsip yang sebenar nak dikunci.

**Consequence:**
- **Frontend refactor (7 fail sentuh, bukan 69):** `lib/api.ts` (2635 baris) dipadam, digantikan `lib/api/client.ts` (helper), `lib/api/auth.ts` (fungsi auth), `lib/api/rest.ts` (baki 285 export, satu fail — tiada pecahan lanjut ikut modul faraid/leader/roleplay/platform/support berasingan, sebab itu di luar apa yang prinsip #1 perlukan), `lib/api/index.ts` (barrel, kekalkan `@/lib/api` import path untuk 62 fail lain — **tiada satu pun fail selain 7 di bawah disentuh**). Import dikemas kini di `AuthContext.tsx` + 6 komponen (`SignInForm.tsx`, `PlatformLoginForm.tsx`, `ForgotPasswordForm.tsx`, `ResetPasswordForm.tsx`, `ChangePasswordForm.tsx`, `UserMetaCard.tsx`) — import terus `@/lib/api/auth`/`@/lib/api/client`, bukan barrel.
- **Bundle diverifikasi live, bukan diandai:** `npm run build` (tsc + eslint + build ketiga-tiganya bersih), grep terus `.next/static/chunks/` punya root/shared chunk (rujuk `app-build-manifest.json`'s `rootMainFiles` untuk `/signin`) — **zero** string `api/faraid`, `api/leader`, `/llm/knowledge-builder`, `/llm/roleplay`, `/llm/scenario-builder`. (Next.js sendiri letak jadual PAGE-route path, contoh `/roleplay-scenarios`, `/platform/support-tickets`, dalam root chunk untuk client-side router — ini page URL, bukan API endpoint, tak dapat dielak dan luar skop prinsip #1.)
- **Backend fix (500→401, item #4):** `bootstrap/app.php` — `$middleware->redirectGuestsTo(fn () => null)`, elak `Authenticate::redirectTo()`'s default `route('login')` call. Reproduce tempatan confirm punca (`RouteNotFoundException: Route [login] not defined.`), fix verified: unauth `GET /api/me` pulang `{"message":"Unauthenticated."}` 401 (dua-dua dengan/tanpa header `Accept: application/json`). **919/919 backend test lulus** selepas fix, tiada regresi.
- **`AuthContext.tsx`** hanya import `lib/api/auth.ts` selepas ni — sebarang PR akan datang yang cuba import fungsi modul lain terus ke `AuthContext` atau root layout patut kena flag semasa code review (rule #3 rujuk balik ADR ni).
- **`AGENTS.md`** punya "Non-negotiable rules" dapat satu item baharu, pointer ringkas ke ADR-072 untuk detail penuh (ikut format sedia ada — tenant isolation, draft-knowledge, no-direct-commit).
- **PR sama** turut bawa fix status-code `/api/*` 500→401 (item #4 di atas) — dua fix kecil bertema sama ("apa yang public patut nampak sebelum login"), satu PR terkawal skop, **tiada bug/refactor lain digabung** sekadar nak "besarkan" PR (eksplisit ditolak semasa grilling — konsisten dengan prinsip AGENTS.md "don't add features/refactor beyond what task requires").
- **CI bundle-check automated** kekal known gap — tiada tooling baharu dibina sesi ni, boleh jadi item Phase/audit akan datang kalau regresi sebenar berlaku lepas ni.
- Tiada perubahan schema/DB. Tiada perubahan tenant-isolation/`OrganizationScope` sedia ada — ADR ni murni frontend bundling/code-organization + satu middleware config line backend.
- **Merged:** PR #38 (`3ad559d`), squash-merged ke `main` oleh founder terus dari GitHub (bukan sesi ni).

---

## ADR-073: Network perimeter hardening — `api.appnakhoda.com` diletak belakang Cloudflare + DigitalOcean firewall

**Status:** Accepted — **dibina + verified (2026-08-20, 4/4 langkah)**. Lihat `docs/progress.md` untuk butiran penuh sesi implementation (punca kebenaran).

**Konteks:** Susulan terus dari ADR-072 (audit exposure yang sama, sesi sama). ADR-072 baiki apa yang **frontend** dedah (bundle JS). ADR ni tangani lapisan berbeza: `api.appnakhoda.com` (backend Laravel, DigitalOcean via Forge) **boleh dicapai TERUS** oleh sesiapa (curl, bukan browser sahaja) — ini bypass laluan yang ADR-003 reka bentuk (browser → proxy Next.js → Laravel server-side, browser tak patut sentuh backend URL terus). Auth tetap solid di sini (verified ADR-072's Konteks — tiada bypass, tiada data bocor); ini bukan pasal auth rosak.

Fakta dikumpul (dibaca dari kod, bukan andaian) sebelum grilling:
- `config/cors.php`'s `allowed_origins` dah lock kepada `FRONTEND_URL` sahaja (bukan wildcard) — tapi CORS cuma **browser-enforced**, tiada kesan terhadap curl/script/server-to-server call (exactly kaedah recon guna).
- `SANCTUM_STATEFUL_DOMAINS` sama — tentukan origin mana dapat cookie-based stateful auth, bukan network access control.
- **`POST /api/login` sebelum ni LANGSUNG TIADA rate-limit** (`routes/api.php`) — cuma `/forgot-password` ada `throttle:6,1`. Digabung dengan direct-reachability backend, ini permukaan brute-force sebenar (belum dieksploitasi, tapi konkrit — punca ADR ni jadi ADR, bukan sekadar hardening spekulatif).
- Tiada ADR sedia ada cover topik ni — ADR-029 kunci deployment target (Vercel+DigitalOcean+Forge) atas sebab kapasiti/ops, bukan network exposure. ADR-031's security audit (seksyen E) cuma cover SQL injection/XSS/CSRF/validation/mass-assignment — network-level/firewall/rate-limit exposure backend tak pernah disentuh.
- `api.appnakhoda.com` wujud sebagai domain public **insidental** kepada cara hosting Forge/DigitalOcean berfungsi (perlukan domain+cert HTTPS sebenar), bukan keputusan access-control yang disengajakan — tiada apa yang legitimate sepatutnya panggil dia terus selain proxy server-side Next.js.

**Decision:**

1. **Cloudflare (Free plan) proxy mode (orange-cloud) depan `api.appnakhoda.com`** — DNS record proxied melalui Cloudflare, bukan point terus ke IP droplet DigitalOcean. Dapat: sembunyi IP asal, DDoS protection (unmetered, percuma), Universal SSL, **1 custom WAF/rate-limit rule** (quota Free plan, dikonfirm 2026) — allocate rule tu untuk rate-limit/challenge kat edge (defense-in-depth atas throttle `/login` yang dah dibaiki kat Laravel sendiri, #4 bawah).
2. **DigitalOcean firewall pada droplet — restrict inbound port 443/80 kepada Cloudflare punya IP range rasmi sahaja** (`https://www.cloudflare.com/ips/` — **stabil/published rasmi**, beza dari isu Vercel di bawah), plus IP admin/SSH founder untuk port 22. Ini tutup gap "bypass Cloudflare terus ke origin IP" yang Cloudflare-sahaja tinggalkan terbuka.
3. **Alternatif ditolak (rekod sebab, elak re-litigate sesi depan):**
   - **IP-allowlist terus kepada Vercel** — ditolak. Vercel **tak guarantee static outbound IP** pada plan standard/Pro (perlu add-on Enterprise "Secure Compute" berbayar) — allowlist atas IP yang boleh berubah bila-bila = fragile, boleh silently break laluan proxy legitimate.
   - **Shared-secret header** (proxy Next.js letak, Laravel validate) — ditolak selepas founder eksplisit minta fokus maintainability jangka panjang (bukan effort sekarang). Dua sebab: (i) **Teknikal** — `next.config.ts`'s `rewrites()` cuma boleh **MATCH** header masuk (`has`/`missing`, confirmed dari dokumentasi Next.js rasmi), tak boleh **INJECT** header keluar ke destination; nak implement kena pindah proxying `/api/*`+`/sanctum/*` dari `rewrites()` declarative ke `proxy.ts` middleware (`NextResponse.rewrite()`) — sentuhan lagi besar kepada core request path (setiap panggilan API, termasuk streaming chat/roleplay-turn) dari andaian awal "tambah satu header". (ii) **Maintainability** — secret kena sync dua tempat (env Vercel + `.env` Laravel), dan **setiap caller baharu masa depan** (cron job, webhook, integration) kena "ingat" attach header tu — sama kelas kegagalan (convention dikuatkuasakan oleh ingatan developer, bukan platform) yang ADR-072 baru sahaja dibaiki dalam sesi sama. Network-perimeter (#1/#2) automatik cover semua caller masa depan tanpa sesiapa perlu "ingat" apa-apa dalam kod.
4. **Di luar skop ADR ni (sengaja, ditangani berasingan):** `/login` dapat `throttle:6,1` (mirror pattern `/forgot-password` sedia ada) — dibaiki **sesi sama dengan grilling ADR ni**, tapi sebagai bugfix Laravel biasa (rekod di `progress.md`), **bukan** sebahagian Decision ADR ni — murah, punca berdiri sendiri (tak bergantung kepada Cloudflare/firewall), dan berfungsi defense-in-depth walau perimeter fix belum/tak jadi.

**Rationale:** Founder eksplisit arah supaya keputusan dinilai atas "senangkan atau susahkan kita di masa depan (kita terlupa)", bukan kerja sekarang — ini secara langsung memihak network-perimeter (#1/#2) atas app-level access-control (shared-secret, #3): peraturan perimeter automatik terpakai kepada SEMUA caller masa depan tanpa sesiapa perlu ingat implement apa-apa dalam kod aplikasi, manakala shared-secret perlukan disiplin berterusan (sync + ingat) — *exact* kelas kegagalan yang ADR-072 (sesi sama) baru dibaiki sekali (import fungsi modul lain ke `AuthContext`/root layout secara senyap). Kos dikonfirm sifar (Cloudflare Free plan punya proxy/DDoS/SSL tak berkaitan quota WAF-rule, dan keperluan kita tepat 1 rule, sepadan had Free tier) — jadi tiada trade-off belanjawan yang tolak balik ke arah alternatif app-level yang lagi murah.

**Consequence:**
- **Belum dibina sesi ini** — implementation ditangguh sesi depan atas permintaan eksplisit founder (bukan lupa/skip tanpa sengaja — dicatat di sini supaya jelas).
- **Kerja sesi depan (senarai cadangan, boleh susun semula bila sampai masa):**
  1. Cloudflare account (kalau belum ada) + tambah `appnakhoda.com`/`api.appnakhoda.com` sebagai zone, DNS record proxied (orange-cloud ON).
  2. DO firewall rule — inbound 443/80 had kepada Cloudflare IP range rasmi + IP admin sendiri untuk 22.
  3. Cloudflare punya satu custom WAF/rate-limit rule (quota Free) — allocate untuk edge-level rate-limit (implementation detail, tak perlu digrill lanjut).
  4. **Verify end-to-end lepas cutover** — proxy Next.js (`account.appnakhoda.com`/`console.appnakhoda.com`) masih boleh cakap dengan Laravel lepas DNS/firewall berubah; SSL cert path pun kena verify (origin sekarang belakang proxy Cloudflare, bukan direct Forge-managed cert sahaja).
- **Kod yang JALAN sesi ini (berasingan dari Decision di atas):** `backend/routes/api.php` — `/login` dapat `->middleware('throttle:6,1')`. **919/919 backend test lulus** selepas fix, tiada regresi (satu-satunya test yang sentuh `/login`, `PasswordChangeTest`, tak buat >6 panggilan berturutan).
- **Risiko residual diterima sedar sehingga implementation sesi depan:** `api.appnakhoda.com` kekal directly reachable macam sekarang. Auth tetap solid (ADR-072's Konteks), jadi risiko residual = permukaan serangan lebih luas (brute-force endpoint lain/bot traffic/DDoS), **bukan** data breach — diterima memandangkan skala sistem kecil (10 org) dan founder eksplisit nak sesi implementation fokus penuh, bukan rushed sekali dengan ADR-072.
- Tiada perubahan schema/DB. Tiada perubahan tenant-isolation/`OrganizationScope`. Tiada perubahan pada `lib/api/*` (ADR-072) — dua ADR berlainan lapisan, tak overlap.

---

## ADR-074: Builder Sessions — senarai + resume untuk conversation "Teach the Assistant" yang tergantung (belum ada draf)

**Status:** Accepted — **dibina + verified (2026-08-21, sesi sama, 1/1 slice).** Lihat `docs/progress.md` ("Builder rename cleanup + ADR-074") untuk butiran build dan live-verification.

**Konteks:** Ditemui semasa triage PR #40 (4 bugfix mobile/UX, squash-merged ke `main`) — punca Bug 3 (Knowledge Builder "Generate Draft" gagal pada chat leader yang paste 51K aksara) ialah `maxOutputTokens` tak eksplisit pada `generateObject()`, dah dibaiki. Tapi semasa investigate insiden sebenar ni (query terus prod DB, org JW Core, `conv_id=8`), jumpa gap struktur lebih dalam: conversation `mode=knowledge_builder`/`scenario_builder` **tiada jalan UI untuk leader jumpa/resume balik**, melainkan "Generate Draft" dah berjaya sekali — satu-satunya link resume (`?conversation={id}`) cuma dicipta dari page Edit Knowledge Library/Scenario **selepas** draf berjaya. Kalau Generate Draft gagal (macam insiden ni), atau leader sekadar tinggalkan chat separuh jalan, conversation tu "orphan" — data selamat (16 mesej `conv_id=8` masih utuh, verified terus), tapi tak boleh dicapai dari UI langsung. Refresh page → hilang dari pandangan leader, terpaksa taip semula dari awal.

Alternatif murah (URL-sync — `router.replace()` tolak `?conversation=` masuk address bar secara senyap lepas turn pertama) dipertimbang dan **ditolak** semasa perbincangan awal: cuma recover sesi *terakhir* di tab/browser yang sama, tiada visibility/discoverability, tak scale bila leader ada beberapa sesi selari, dan struktur app ni sendiri dah ada pattern list-manager untuk setiap entiti leader-authored lain (Products, Categories, Scenario, Support Tickets) — Builder chat sahaja outlier tiada. Keputusan: patch tak cukup, perlukan struktur betul.

**Fakta ditemui semasa grilling (kod di-`Read` terus, bukan andaian):**
- `ConversationController::index()` **dah wujud** — backing `/chat/history`, dah ada scope-to-own-agent (`agent_id = request->user()->id`), pagination(20), search-by-title. Tapi hardcode `->where('mode', 'knowledge_assistant')`, dengan komen eksplisit sedia ada: "a knowledge_builder-mode conversation is a leader-authoring thread, not a chat-history item, and stays invisible here."
- `ConversationController::destroy()` (delete) dan `::update()` (rename title) **dah wujud generik**, tak mode-restricted.
- Frontend `frontend/src/lib/api/rest.ts` **dah ada** `listConversations()`, `getConversation()`, `deleteConversation()`, `renameConversation()` — semua panggil endpoint sedia ada di atas.
- Title auto-generation (`generateConversationTitle`, `frontend/src/lib/chat/completion.ts`) **cuma wired untuk mode `knowledge_assistant`** — conversation Builder sentiasa `title=null`.
- `ensureConversation()` (`knowledgeBuilder.ts`/`scenarioBuilder.ts`) cipta row `conversations` **secara lazy** — hanya bila mesej pertama dihantar, bukan bila page/popup dibuka. Jadi setiap row `conversations` yang wujud **sentiasa** ada sekurang-kurangnya 1 mesej — tiada kes "shell kosong" perlu ditangani.
- "Ada draf berjaya atau belum" boleh disemak tanpa schema baharu: `knowledge_versions.source_conversation_id` (belongsTo `Conversation`, ADR-035 #5) dan `roleplay_scenarios.source_conversation_id` (ADR-071 #5) kedua-duanya dah wujud — cuma perlukan relationship songsang (`hasMany`) pada model `Conversation`.

**Decision:**

1. **Kedua-dua mode disenaraikan sekali** — `knowledge_builder` dan `scenario_builder`. Punca masalah (orphan lepas gagal/tinggal) sama untuk dua-dua, pisah jadi inconsistency tanpa sebab (kedua-duanya share `BuilderChat.tsx` sejak ADR-071).
2. **Filter: cuma conversation yang belum ada draf berjaya** — bukan semua. Kriteria (query, bukan heuristic): `mode` dalam (`knowledge_builder`,`scenario_builder`) DAN `agent_id` = leader semasa DAN `NOT EXISTS` row padanan `KnowledgeVersion`/`RoleplayScenario` dengan `source_conversation_id` = id conversation tu (relation berbeza ikut mode row masing-masing, bukan satu `whereDoesntHave` seragam — lihat Consequence untuk bentuk query). Yang dah ada draf berjaya dah ada rekod sendiri di Knowledge Library/`roleplay-scenarios` — papar dia sekali di sini jadi jalan penemuan berganda, bukan tambah nilai.
3. **Leader boleh delete** — reuse `DELETE /api/conversations/{id}` sedia ada (`destroy()`, generik, tiada perubahan backend perlu). Tiada endpoint baharu.
4. **Retention: simpan selama-lamanya, tiada auto-cleanup.** Padan pattern app ni (contoh: `LlmProviderBalance` history "never overwritten"), dan #3 (delete manual) dah bagi leader kawalan sendiri kalau nak bersihkan.
5. **Backend: extend `ConversationController::index()` sedia ada, bukan endpoint baharu.** Terima `mode` sebagai array/multi-value (bukan string tunggal macam sekarang), default kekal `['knowledge_assistant']` — **zero perubahan tingkah laku untuk `/chat/history`** (caller sedia ada tak hantar param baharu, terus dapat behavior lama). Bila `mode` termasuk `knowledge_builder`/`scenario_builder`, terapkan filter #2 (bersyarat ikut mode setiap row, bukan satu relation seragam).
6. **UI: gantikan skrin awal `TeachTheAssistantClient` bila conversation baharu (bukan resume, bukan halaman/tab berasingan).** Flow: tiada `?conversation=` di URL (entry fresh) → fetch senarai "tergantung" (#2) dulu. Senarai **kosong** → terus ke popup mode-select macam sekarang (**zero friction tambahan** untuk kes biasa — leader tanpa sesi tergantung, majoriti kes). Senarai **ada isi** → papar senarai + butang "Start New" (klik situ baharu bukak popup mode-select, flow sedia ada tak berubah lepas titik ni). Resume via `?conversation={id}` (link sedia ada dari Knowledge Library/Scenario edit page) kekal skip terus macam sekarang, tak sentuh senarai ni langsung.
7. **Label setiap row: tiada LLM call baharu.** Title-gen (`generateConversationTitle`) **tak** di-wire untuk mode Builder — label diambil dari ~60 aksara pertama mesej pertama leader (`agent` role, dikira di response-time, tak disimpan/tiada migration/tiada write path baharu). App ni consistently cost-conscious (quota/rate-limit pattern seluruh codebase) — LLM call tambahan untuk sekadar label kosmetik tak berbaloi.
8. **Soft-warning proaktif (amaran bila chat dah panjang, sebelum leader hit limit output token) — eksplisit DI LUAR skop ADR ni.** Idea ni timbul semasa perbincangan Bug 3 punya mitigation ("pecah conversation kalau content besar"), tapi belum diminta founder secara eksplisit sebagai keputusan sendiri. ADR ni fokus "senarai + resume" (masalah konkrit, verified). Senarai ni **automatik** jadi destinasi natural kalau amaran tu dibina kelak (leader nampak semua sesi dia, boleh pilih sambung mana) — tapi itu kerja masa depan berasingan, bukan sebahagian build ADR ni.
9. **UI treatment: kad ringkas, BUKAN pattern list-manager app-wide (`DataTableContainer`, ADR-066/067).** Senarai ni scope kecil (leader punya sesi sendiri, bukan admin CRUD table org lain), tiada keperluan sort/filter/sticky-column berbilang. Guna jadual penuh di sini overkill — lebih kod untuk kegunaan yang tak match sebab asal pattern tu direka (jadual data besar admin-facing). Kad: label (#7) + mode + masa relatif + butang Resume (klik → `?conversation={id}`, mekanisme sedia ada) + butang Delete (#3).

**Rationale:** Reka bentuk ni menang berbanding alternatif URL-sync (Konteks) atas paksi yang sama founder tetapkan eksplisit sepanjang sesi grilling — maintainability/scalability, bukan effort sekarang: satu struktur berkekalan (row dalam DB, boleh dicapai dari UI mana-mana masa) automatik betul untuk *semua* leader/org/device, manakala URL-state cuma betul untuk satu tab/browser yang kebetulan masih terbuka. Kos pembinaan sebenarnya **rendah** — bukan sebab kita korek short-cut, tapi sebab infra yang perlu **dah** wujud dari kerja Phase 4/ADR-035/ADR-071 (`index()`/`destroy()`/`update()` backend, `listConversations()`/`deleteConversation()`/`getConversation()` frontend, mekanisme resume `?conversation=` — semua reused, bukan dicipta baharu). "Solid, bukan patch" (soalan founder terus semasa grilling) datang dari fakta ni: kita **extend** jalan yang betul (endpoint yang memang designed untuk "senarai conversation milik leader ni"), bukan bina jalan baharu di sisi yang selari dengannya.

#7's keputusan "tiada LLM call baharu" dan #9's "kad ringkas bukan list-manager" kedua-duanya proteksi terhadap over-engineering ke arah bertentangan — mudah tergoda nak buat senarai ni "cantik"/"lengkap" (title AI-generated, jadual penuh dengan filter), tapi tiada satu pun keperluan sebenar justify kos tambahan tu untuk scope "leader cari balik sesi dia sendiri, senarai biasanya pendek".

**Consequence:**
- **Belum dibina** — semua di bawah ini panduan untuk sesi implementation akan datang, bukan senarai kerja yang dah siap.
- **Backend:**
  1. Model `Conversation` — tambah 2 relationship songsang: `hasMany(KnowledgeVersion::class, 'source_conversation_id')`, `hasMany(RoleplayScenario::class, 'source_conversation_id')`.
  2. `ConversationController::index()` — `mode` jadi param array (`Rule::in([...])` pada setiap elemen), default `['knowledge_assistant']` bila tak dihantar. Filter #2's "belum ada draf" tak boleh satu `whereDoesntHave()` seragam sebab relation berbeza ikut mode row — bentuk query lebih kurang:
     ```php
     $query->where(function ($q) use ($modes) {
         if (in_array('knowledge_builder', $modes)) {
             $q->orWhere(fn ($q2) => $q2->where('mode', 'knowledge_builder')->whereDoesntHave('knowledgeVersions'));
         }
         if (in_array('scenario_builder', $modes)) {
             $q->orWhere(fn ($q2) => $q2->where('mode', 'scenario_builder')->whereDoesntHave('roleplayScenarios'));
         }
         if (in_array('knowledge_assistant', $modes)) {
             $q->orWhere('mode', 'knowledge_assistant');
         }
     });
     ```
     (illustratif, bukan final — implementer sesi depan sesuaikan ikut struktur `index()` sedia ada, termasuk `search`/pagination yang dah wujud kekal tak berubah.)
  3. Tiada migration/table/column baharu.
- **Frontend:**
  1. `listConversations()` (`rest.ts`) — tambah param `mode?: string[]` pada query string.
  2. Komponen kad baharu (nama cadangan: `PendingBuilderSessions.tsx` atau setara) — render senarai kad (#9), butang Resume (`router.push` dengan `?conversation={id}`, mekanisme sedia ada `TeachTheAssistantClient`/`BuilderChat` dah handle), butang Delete (panggil `deleteConversation()` sedia ada).
  3. `TeachTheAssistantClient.tsx` — cabang baharu sebelum render `BuilderModeSelectModal` (lihat #6): fetch senarai dulu (loading state), kosong → popup macam sekarang (tak berubah), ada isi → papar komponen kad baharu + butang "Start New" yang bukak popup.
- **Tiada perubahan tenant-isolation/`OrganizationScope`** — scope sedia ada (`agent_id = request->user()->id`) dah cukup ketat, tak perlu diperluas.
- **Tiada perubahan pada Bug 3's fix (PR #40)** — ADR ni lapisan berasingan (discoverability), bukan pembetulan lanjut pada `maxOutputTokens`/`NoObjectGeneratedError` yang dah dibina.

---

## ADR-075: Knowledge Builder usage logging + cost breakdown "Details" per-purpose di Usage Analytics

**Status:** Accepted — **dibina + verified (2026-08-23)**. 22/22 test baharu/dikemas kini lulus (`LlmUsageLogTest`, `PlatformUsageAnalyticsTest`), 930/930 backend test penuh lulus, `tsc --noEmit`/`eslint` frontend bersih. Live-verified end-to-end di dev stack sebenar: leader guna Knowledge Builder betul (chat turn → Generate Draft → Regenerate field satu field), 4 row `llm_usage_logs` (`purpose=knowledge_builder`) tercipta dengan token count sebenar; platform admin punya Usage Analytics → butang "Details" baharu papar pecahan kos betul (contoh org sedia ada dengan aktiviti pelbagai: Role-play 1,860 token $0.0048 + Chat 450 token $0.0002 = Total $0.0050, padan tepat dengan jadual utama). Lihat `docs/progress.md` untuk butiran build.

**Konteks:** Audit ke atas ADR-069's cost-tracking (Slice 2) dedah dua gap, ditemui semasa perbualan dengan founder:

1. **Knowledge Builder (BUILD-1..9, ADR-035 #5) tak pernah masuk skop ADR-069 #3's "4 daripada 5 LLM call-site"** — ia dibina lepas ADR-069, dan 3 LLM call site dia (`handleKnowledgeBuilderTurn`'s clarifying chat, `generateKnowledgeBuilderDraft`'s draf, `regenerateKnowledgeField`'s regenerate-satu-field) sememangnya tak pernah tulis row `llm_usage_logs` — token DeepSeek sebenar yang leader guna langsung tak nampak kat platform admin, walaupun ia reuse `checkChatQuota()`'s pool yang sama (ADR-035 #5).
2. **"Usage Analytics" punya `total_tokens`/`estimated_cost_usd` (ADR-069 #6) sentiasa jumlah buta merentasi SEMUA purpose** — admin tak boleh tahu chat/roleplay/coaching/transcription yang mana sebenarnya bawa kos. Founder eksplisit nak lihat pecahan tu, tapi **jadual utama (chat count/roleplay count, extend `UsageService`, ADR-069 #2) mesti kekal tak disentuh** — dua analitik berasingan, bukan gantikan satu dengan yang lain.

**Decision:**

1. **`knowledge_builder` ditambah sebagai purpose ke-6** pada `llm_usage_logs.purpose` enum (migration CHECK-constraint-swap, pattern sama `2026_08_07_150002_add_quota_exceeded_to_messages_response_status.php`). Senarai penuh purpose kini: `chat`, `roleplay_turn`, `coaching`, `transcription_short`, `transcription_long`, `knowledge_builder`.
2. **Ketiga-tiga LLM call site Knowledge Builder** (`frontend/src/lib/ai/knowledgeBuilder.ts`) diinstrumen `recordLlmUsage()`, ikut pattern fail-open try/catch yang sedia ada di `roleplay/coaching.ts` — tiada `after()` (fungsi-fungsi ni sudah synchronous, bukan streaming), `provider=deepseek`/`model=deepseek-chat` (kadar sama config `llm-rates.php` yang chat/coaching pakai — **tiada entry rate baharu diperlukan**, sebab kadar dikira ikut nama model, bukan purpose).
3. **"Details" — pandangan analitik KEDUA, berasingan, bukan gantikan jadual sedia ada.** `PlatformUsageAnalyticsController::show()` tambah key `cost_breakdown` (array `{purpose, count, prompt_tokens, completion_tokens, audio_seconds, estimated_cost_usd}`, satu row setiap purpose yang wujud dalam range), **additive** sebelah `pools` yang sedia ada — jadual utama (chat/roleplay count) dan per-agent expand row (chevron) langsung tak disentuh. UI: butang "Details" baharu (ikon dollar) di setiap row `PlatformUsageAnalyticsManager.tsx`, `stopPropagation()` supaya tak toggle row expand sedia ada, buka `Modal` papar pecahan disusun ikut kos tertinggi dulu.
4. **Purpose yang tiada log dalam range langsung tak papar** (bukan row `$0.00`) — `groupBy('purpose')` semula jadi kosong untuk purpose tanpa data. Ni **betul**, bukan bug: org yang cuma guna Knowledge Builder akan papar satu row je; org campuran papar semua purpose yang genuinely ada aktiviti.

**Rationale:** #1/#2's punca sama macam ADR-069's asal (ADR-069 Rationale) — codebase ni pegang "cost dikira dari model, bukan purpose", jadi tambah purpose baharu tak perlukan kerja rate-table tambahan, cuma instrumentation di call-site. #3's "analitik kedua, bukan gantikan" ialah keputusan founder eksplisit semasa perbincangan — jadual chat/roleplay count (ADR-069 #2) sudah betul dan digunakan, gantung risiko pecah/ubah tingkah laku sedia ada tak berbaloi bila boleh tambah additive.

**Consequence:**
- Migration baharu, `LlmUsageLogController::store()`'s `Rule::in()` dan frontend `LlmUsagePurpose` type kena selari (kedua-dua dikemas kini sekali).
- `docs/adr.md` ADR-069 #3's skop "4 daripada 5 call-site" kini historis — ADR ni catat pengembangan literal (Knowledge Builder = call-site ke-6, embedding kekal sengaja tak ditrack per ADR-069 #3's rationale asal, tak berubah).
- Tiada perubahan tenant-isolation — `cost_breakdown` guna query `organization_id` yang sama seperti `pools`/`index()` sedia ada.

---

## ADR-076: PrimeReact (free/MIT) diterima sebagai lapisan primitif UI kedua, app-wide, foundation-first — mengatasi (supersede) ADR-019's larangan sistem template kedua

**Status:** Accepted — dikunci semasa sesi grilling (chat-based, `AskUserQuestion`-style) 2026-08-23, sebelum sebarang kod ditulis. Foundation-pass (Decision #4, kelima-lima primitif — Button/Toast/form-primitif/Modal+Drawer/DataTable+Paginator) dibina + browser-verified 2026-08-23 (sama hari), rujuk `docs/progress.md` untuk butiran per-primitif. Adopt Manager individu (langkah seterusnya per Decision #4) belum bermula.

**Konteks:** ADR-011 kunci TailAdmin free sebagai asas UI; ADR-019 kunci TailAdmin sebagai **satu-satunya** asas sepanjang MVP dan tangguh sebarang sistem template/component kedua sampai "MVP disahkan oleh pilot sebenar" — belum ada pilot semasa ADR-019 ditulis. ADR-041 (2026-08-09) re-confirm status quo tu masih berdiri.

Founder bawa `https://primereact.dev/components` (78 component, semua free/MIT — bahagian berbayar PrimeReact ialah template siap "PrimeBlocks", bukan component itu sendiri) dan minta component library app di-restructure jadi lebih moden/interaktif (motion/animation), tapi kekal laju. Audit dulu (lihat sesi ni) map setiap component sedia ada (`frontend/src/components`) kepada padanan PrimeReact — dapati keuntungan terbesar di `DataTable` (setiap `*Manager.tsx` hand-roll sort/expand/sticky-column sendiri, exactly apa yang ADR-066's "list-manager standard" cuba jaga konsisten secara konvensyen, bukan kod kongsi) dan gap sebenar di Toast (app ni langsung tiada sistem notification, error/success semua inline per-page).

**Decision:**

1. **Syarat "pilot sebenar" ADR-019 tunggu kini dipenuhi — supersede eksplisit.** JW dah jadi client production sebenar sejak ADR-044 (2026-08-10), dan client (10 leader, agensi insurans yang sama ADR-029/030) dah review sistem — 80% bersetuju dengan workflow/fungsi (bantahan yang tinggal ialah harga, bukan produk — lihat nota pricing-feedback progress.md). Founder eksplisit minta "lebih modern, lebih style, ada animation/motion" semasa sesi ni. Ni keputusan founder, direkodkan sebagai ADR baharu (append-only rule — ADR-019 sendiri TAK diedit, kekal sebagai rekod sejarah kenapa keputusan asal dibuat).

2. **PrimeReact ditambah SEBELAH TailAdmin, bukan gantikan serta-merta.** `npm install primereact` (unstyled mode — lihat #3). Dua sistem component wujud serentak sepanjang migration — page yang belum migrate kekal 100% TailAdmin-based, tak block deploy mana-mana phase. Pattern sama macam ADR-041's dual-icon-system consequence (lucide-react + SVG asal hidup serentak, bukan satu terus gantikan lain).

3. **Styling: "unstyled" mode PrimeReact + Tailwind passthru (`pt` prop) — TIADA theme siap (Aura/Lara/dsb) dipakai.** Obsidian Gold (ADR-047), radius 3-tier (ADR-041), spacing/typography `design-system/MASTER.md` kekal SATU-SATUNYA source of truth visual. PrimeReact bagi behaviour/accessibility/interaction (keyboard nav, focus-trap, ARIA, built-in sort/filter/pagination state) — bukan bahasa visual baharu. Ini elak buang kerja branding ADR-047 yang baru siap.

4. **Sequencing — foundation-first, app-wide:** Button → Toast (capability baharu, bukan swap) → primitif form (InputText/Select/MultiSelect/Checkbox/Radio/ToggleSwitch/DatePicker) → Modal (Dialog + Drawer untuk mobile side-panel) → DataTable+Paginator (paling besar/highest-risk, deliberately last dalam foundation pass supaya pattern `pt`/tema dah settle dulu daripada primitif kecil). Lepas primitif settle, migrate Manager individu jadi kerja "adopt primitif sedia ada", bukan reka struktur baharu setiap kali. Setiap primitif tetap kena manual browser regression (golden path, dark mode, breakpoint mobile) + `tsc`/lint/build clean sebelum dianggap selesai — TIADA pengecualian dari disiplin AGENTS.md sedia ada, cuma **PR granularity** yang beza dari draf asal, lihat Revision di bawah.

    **Revision (sama hari, sebelum ADR ni merge ke `main` — bukan supersede, sekadar betulkan draf sebelum ia "accepted" penuh):** draf asal ayat ni tulis "satu primitif satu PR". Founder flag bahawa setiap push ke PR branch trigger Vercel preview deployment (kos sebenar, bukan hipotesis) — satu PR per primitif (5 PR) bermakna sekurang-kurangnya 5 preview deploy berasingan untuk kerja yang pada dasarnya satu inisiatif. Keputusan dibetulkan: **satu branch, satu PR untuk SELURUH foundation-pass** — setiap primitif tetap commit berasingan (git history tetap boleh bisect per primitif) dan tetap diverifikasi penuh (tsc/lint/build/browser) di setiap langkah, tapi `git push`/PR dibuat SEKALI sahaja bila kelima-lima primitif siap, bukan lepas setiap satu. Trade-off yang diterima secara sedar: CI (`.github/workflows/ci.yml`) hanya jalan sekali di hujung, bukan progresif per primitif — risiko regresi antara primitif hanya nampak masa itu, bukan awal. Diterima sebab setiap primitif tetap `tsc`/lint/build/browser-verified secara lokal sebelum commit seterusnya (checkpoint kualiti sama, cuma checkpoint *deploy* yang digabung), dan app kekal coexist-pattern (halaman belum migrate tak tersentuh) — blast radius satu PR besar di sini bukan "semua app berubah serentak", cuma "5 primitif shared component" yang setiap satu dah diverify sendiri.
5. **Bundle-size/perf — mobile/iPad ialah device utama (ADR-041 #3), jadi disiplin import ketat wajib:** import per-component (`primereact/button`, `primereact/datatable`, dsb), BUKAN barrel import seluruh library. `npm run build` output (`.next` bundle size) disemak untuk delta ketara setiap PR primitif, bukan cuma di akhir.
6. **Animation/motion: guna transition BUILT-IN component PrimeReact sahaja** (Dialog fade/scale, dropdown slide, dsb) — TIADA animation library tambahan (contoh Framer Motion) ditambah buat masa ni, elak risiko perf/bundle pada mobile. `prefers-reduced-motion` (carry-over sedia ada, `MASTER.md` §12) WAJIB dihormati pada setiap instance PrimeReact juga, tiada pengecualian.
7. **Icon:** PrimeReact component yang perlukan icon dalaman (contoh sort-arrow DataTable, close-X Dialog) boleh guna `primeicons` (package rasmi PrimeReact) MINIMAL kalau perlu — app icon sedia ada (lucide-react + hand-rolled SVG, ADR-041) TAK dimigrate/disentuh. Tiga sistem icon serentak buat sementara dibenarkan, sambungan prinsip ADR-041 punya consequence yang sama.

**Rationale:** Foundation-first (bukan page-by-page pilot) dipilih sebab kebanyakan "Strong fit" (Button/Input/Modal/Toast/DataTable) ialah primitif yang dipakai merentasi hampir semua ~30 halaman — migrate primitif sekali bermakna setiap page yang guna dia auto dapat upgrade tanpa re-touch struktur page satu-satu (padan dengan cara founder describe "betulkan component dulu, then step by step"). Unstyled+Tailwind (bukan theme siap) dipilih sebab brand Obsidian Gold (ADR-047) baru siap app-wide dan `MASTER.md` (ADR-041) dah jadi source-of-truth yang function — theme siap PrimeReact akan clash/duplicate kerja tu, bukan lengkapkan. Coexistence (bukan hard-cut) ikut pattern terbukti (dual-icon-system) — tak paksa satu PR besar-besaran yang tinggi risiko untuk app yang dah live serve traffic client sebenar (rule AGENTS.md's `main` auto-deploy). "Tiada animation library tambahan" khusus jawab keperluan founder "still laju tak delay" — animasi built-in PrimeReact dah cukup untuk rasa "modern/interactive" tanpa tambah dependency/bundle-weight baharu.

**Consequence:**
- `frontend/package.json` dapat dependency baharu `primereact` (+ `primeicons` kalau diperlukan komponen tertentu).
- `design-system/MASTER.md` §6 (Components) perlu seksyen baharu "PrimeReact primitives" — didokumentasikan SATU primitif pada satu masa bila dia landed (bukan ditulis penuh awal untuk primitif yang belum wujud), ikut disiplin sedia ada MASTER.md (setiap keputusan trace balik ke kerja konkrit, bukan aspirational).
- `docs/progress.md` jejak senarai foundation-pass (Button/Toast/form-primitif/Modal/DataTable) sebagai checklist berterusan, bukan satu entry sekali sahaja — sesi akan datang sambung dari mana ADR ni tinggal. Sejak Revision di Decision #4: commit per primitif ditambah pada branch/PR yang sama tanpa push individu — `progress.md` catat setiap primitif bila ia commit lokal, bukan tunggu push.
- ADR-019's teks (Decision/Rationale/Consequence) TAK diubah — ia kekal rekod sejarah kenapa keputusan asal dibuat semasa itu (append-only). ADR ni ialah rekod bahawa keadaan (pilot sebenar + permintaan founder) yang ADR-019 tunggu, kini berlaku.
- Halaman yang belum migrate (majoriti app buat sementara) kekal 100% TailAdmin — tiada regression dijangka pada halaman yang tak disentuh.

---

## ADR-077: Client Tracker — tracker "Client Manager" tslagroup dibina sebagai feature generic default-semua-org (supersede deferral ADR-046 #2), per-owner scoping

**Status:** Accepted — **dibina + verified (2026-08-23, full stack shipped: `client_records` migration/model/controller + `ClientRecordTest` suite 10 test, 940/940 backend tests, `tsc`/lint/build clean, Playwright live QA leader+agent session, PR #50)**. Status line dikemaskini 2026-08-23 (konvensyen status-line back-fill, lihat `docs/progress.md`; keputusan dalam ADR ni tak berubah). Dikunci semasa sesi grilling (AskUserQuestion, 2 pusingan) dengan founder, 2026-08-23, sebelum sebarang kod ditulis. **Nota pasca-build (sama PR, sebelum merge)**: satu bug ditemui semasa browser QA dan dibaiki dalam primitif — `ui/modal`'s `pt.mask` `flex items-center justify-center` + `overflow-y-auto` memotong bahagian atas dialog yang lebih tinggi dari viewport (flexbox-centering overflow trap); fix = mask buang centering + dialog `m-auto` (rujuk `progress.md` #50 + `MASTER.md` Modal section, bukan ulang di sini).

**Konteks:** ADR-046 #2 (2026-08-11) sengaja menangguh 7 tracker/dashboard/CRM tool dari `https://tslagroup.my/index.html` (termasuk "Client Manager") sebab ia perlukan schema/backend/tenant-scoping sendiri — berbeza daripada 7 calculator JW yang dibina client-side sahaja. Keputusan asal ADR-046 ialah tracker tu perlukan "ADR berasingan bila keperluan sebenar nak dibina". Keperluan itu kini wujud: founder mahu tracker "Client Manager" dibina, TAPI bukan sebagai module JW-gated (`jw_calculators`) — sebagai **feature generic Nakhoda default untuk semua org**. Ini pengubahsuaian eksplisit keputusan ADR-046 #2 (yang membayangkan kerja ini nanti akan jadi modul client-specific macam calculator): founder sahkan guna proses ADR untuk ubah keputusan tu, jadi ADR ni ialah rekod supersede bagi deferral itu sahaja — ADR-046's teks (kalkulator JW + mechanism `enabled_modules`) tak diubah, kekal rekod sejarah.

**Decision:**

1. **Bina tracker "Client Manager" sebagai feature generic default-semua-org, BUKAN module-gated.** `client_records` table baharu, reachable oleh SEMUA org tanpa key `enabled_modules` (bezanya dengan Calculators `/tools` yang `requiresModule: "jw_calculators"`, ADR-046 #6). Tiada entry baharu dalam `App\Support\FeatureModules` — ini produk teras, bukan module client-specific. ADR ini supersede deferral ADR-046 #2 bagi "Client Manager" sahaja (6 tracker lain — Daily Activity Tracker, Agent PR Report, Two1two Dashboard, Start-Up Tracker, APA Tracker, Startup Payout, + Recruitment Pitch — Kekal tertangguh, tiada keperluan dinyatakan).

2. **Per-owner scoping, bukan org-wide shared.** Setiap record ada `created_by` (FK `users`) sebagai pemilik. Agent: senarai/CUD **client sendiri sahaja** (`created_by = auth()->id()`). Leader: senarai = **semua client dalam org** (own + semua agent), tapi client milik agent lain adalah **view-only** — leader tak boleh edit/delete, hanya baca (pattern visibility-split sama macam SupportTicket ADR-070 #1, dan view-only UI macam Products shared ADR-030 #5). Leader punya client sendiri — full CRUD. Enforcement server-side (403 bila bukan owner cuba PUT/DELETE), bukan sekadar sembunyi butang UI.

3. **`created_by` memakai nullable-friendly pattern `RoleplayScenario::creator()`** — relation bernama `creator()` (bukan `createdBy()`) sebab Eloquent serializer snake_case nama relation yang akan collide dengan raw column `created_by` dalam API response. Ownership check baca integer `created_by` terus, relation hanya untuk papar nama pemilik (column Owner leader view).

4. **Schema `client_records`** (semua nullable kecuali `client_name` + `date`):
   - `organization_id` (FK, `cascadeOnDelete`), `created_by` (FK `users`), `client_name` string, `date` date.
   - `ic_number` / `certificate_number` / `phone_number` / `area` / `school_name` — string.
   - `payment_status` enum `done`/`pending` (nullable, default null).
   - `monthly_sen` int (RM dalam sen — convention Faraid, bukan float; papar sebagai RM dalam UI).
   - `payment_collected` int 1/2/3 (bilangan bulan).
   - `payment_method` enum `biro_angkasa`/`card`/`bank`.
   - `due_date` / `issue_date` / `birthday` — date.
   - `policy_status` enum `inforce`/`lapsed`/`pending`.
   - `wasiat` / `retired` — boolean.
   - **Tiada column "No"** — id auto-increment ialah nombor siri yang dipapar dalam jadual (tiada serial berasingan; nombor siri mungkin ada gap selepas delete — diterima, id ialah nombor rekod sebenar).

5. **Endpoint: bare path `/api/client-records`** (agent+leader, bukan `/leader/*`) — agent kena akses, jadi ia bukan route leader-exclusive; visibility-split dikuatkuasa dalam controller (pattern sama `SupportTicketController`/`RecordingAnalysisController`). `index` menyokong filter server-side: `search` (client_name/ic_number/certificate_number/phone_number), `policy_status`, `payment_status`. Pagination kekal client-side oleh DataTable primitive (org scale ratusan-row, sama pattern manager lain — bukan server pagination).

6. **Delete: hard delete + ConfirmDialog**, bukan soft-delete/deactivate. Client record ialah data operasi (tiada sejarah ber-audit macam knowledge, ADR-021); padan pattern `ConversationHistoryManager`/`SupportTickets`. `policy_status`/`payment_status` BUKAN status lifecycle (tiada konsep active/inactive macam Products) — ia field data.

7. **UI: top-level nav item "Client Tracker"** (kedua-dua role, tiada `leaderOnly`, tiada `requiresModule`), mobile = More (tak dipin, ADR-048 #5 semangat — page bukan primary-action). Jadual subset **9 column**: No, Date, Client Name, IC Number, Phone, Monthly (RM), Payment Status badge, Policy Status badge, Actions — ditambah column **Owner** (10th) untuk leader sahaja (agent tak nampak). Badge: Inforce=success/hijau, Lapsed=error/merah, Pending=warning/kuning; Payment Done=success, Pending=warning. Search bar + dua dropdown filter (Policy Status, Payment Status). Modal Add/Edit guna form primitives (InputField/Select/DatePicker/Radio), required `client_name`+`date` sahaja. Leader buka record agent → modal view-only (pattern `isViewOnly` ProductsManager). Mobile card view `<lg` (ADR-067 pattern standard).

8. **ADR-072 (public surface minimization) patuh:** API client baharu masuk dalam `frontend/src/lib/api/rest.ts` (leader module), TIDAK dalam `auth.ts`/pre-auth reachable — tiada endpoint client-tracker bocor dalam bundle halaman login.

9. **Tiada AuditLogService / NotificationService untuk CRUD client record** — data operasi, bukan content ber-governance (Knowledge) mahupun event yang perlu notify sesiapa. Konsisten dengan CRUD Products/Categories/Agents yang tak audit.

**Rationale:** #1 ialah perubahan keputusan asal ADR-046: tracker yang asalnya diandaikan bakal jadi kerja client-specific (macam calculator JW) sebenarnya umum (apa-apa agensi insurans/takaful tracking client), jadi diletak sebagai produk teras — `enabled_modules` mechanism kekal untuk kerja yang betul-betul client-specific, bukan dipakai untuk generic feature. #2's per-owner scoping (berbanding org-wide) jawab keperluan eksplisit founder (agent nampak client sendiri; leader nampak semua tapi tak sentuh client agent) — dan ia yang paling selamat: agent tak boleh lihat client agent lain (privasi), leader dapat oversight penuh tanpa kuasa mutasi ke atas kerja agent. #4's `monthly_sen` int ikut convention Faraid (elak floating-point currency bug), `date` dipanggil `date` (field pertama, default tarikh hari ni dalam UI). #5 bare path dipilih sebab agent ialah pengguna utama (mereka yang tracking client), dan pattern visibility-split dalam controller sudah proven (SupportTicket).

**Consequence:**
- Migration baharu `client_records` (semua column dari #4, index `(organization_id, created_by)`).
- Model baharu `App\Models\ClientRecord` (BelongsToOrganization + HasFactory + `creator()` relation).
- `ClientRecordController` (index/store/update/destroy) + route bare `/api/client-records` dalam group `auth:sanctum` sedia ada.
- `ClientRecordFactory` + suite test `ClientRecordTest` (CRUD own, agent tak nampak agent lain, leader nampak semua, leader view-only 403 pada edit/delete record agent, org-isolation A↛B, filter search/policy_status/payment_status).
- Frontend: types + 4 fungsi API dalam `rest.ts`; route `(admin)/(others-pages)/client-tracker` + `ClientTrackerManager.tsx`; nav item "Client Tracker" dalam `navItems.tsx`.
- ADR-046's teks TAK diubah (append-only) — ADR ini ialah supersede rasmi bagi deferral #2 (Client Manager sahaja). 6 tracker lain + Recruitment Pitch kekal tertangguh.

---

## ADR-078: ADR-073's firewall SSH-rule terlepas pandang keperluan Forge sendiri — Laravel push-to-deploy senyap rosak ~4 hari, 20 PR backend tak sampai production

**Status:** Accepted — **dibina + verified penuh (2026-08-23, sesi sama)**. 5 IP rasmi Forge ditambah ke rule SSH sedia ada (bersama `100.64.0.0/10`, bukan ganti), Forge dashboard Connected balik dalam ~10 saat, satu deploy manual (`2299f17`) berjaya bawa 9 commit backend yang tertinggal + browser-verified Client Tracker/Support Ticket/Balance Provider/Scenario Builder semua berfungsi di production sebenar. Lihat `docs/progress.md` follow-up #51 untuk log penuh sesi diagnosis + fix.

**Konteks:** Founder perasan Forge dashboard tunjuk server "Disconnected" sejurus lepas squash-merge PR #50 (ADR-077 Client Tracker). Audit langsung (Forge deployment log, GitHub webhook deliveries, DigitalOcean firewall/droplet) dedah:

1. **Bukan isu PR #50 / squash-merge.** Deploy dah gagal sejak sebelum tu — `9062cf2` (ADR-074, PR #41, **2 hari lepas**) pun berstatus "Cancelled automatically because it was queued for too long" (2 jam queue timeout). Deploy **terakhir yang berjaya** ialah `4e807c1` (PR #30, ADR-069 Slice 2 Group A) — **4 hari lepas**.
2. **Punca: `nakhoda-prod-adr073` firewall punya rule SSH (port 22) cuma benarkan source `100.64.0.0/10`** — Tailscale punya CGNAT allocation block tetap (ADR-073's Step 0.5, keputusan founder sendiri untuk akses SSH manual yang stabil merentasi rangkaian). Forge punya push-to-deploy **connect SSH dari IP rasmi Forge sendiri** (senarai awam di `forge.laravel.com/ips-v4.txt`: `159.203.150.232`, `159.203.150.216`, `45.55.124.124`, `165.227.248.218`, `142.93.78.212`) — bukan lalu Tailscale mesh. ADR-073's Step 2/Step 4 verify SSH Tailscale + HTTPS Cloudflare berfungsi, tapi **tak verify Forge punya push-to-deploy sendiri** lepas firewall attach — gap dalam langkah verifikasi asal, bukan dalam reka bentuk Tailscale itu sendiri (itu tetap betul untuk kegunaan yang dimaksudkan).
3. **Impak lebih luas dari sekadar "deploy tertangguh"**: git diff `4e807c1..2299f17` (`main` HEAD semasa) dedah **9 daripada 20 commit backend-touching** tak pernah sampai server — termasuk route baharu (`/client-records`, `/support-tickets`, `/llm-provider-balances`), 10 migration baharu, dan fix bug `redirectGuestsTo` (ADR-072's auth 500→401). **Frontend (Vercel) langsung tak terjejas isu ni** — deploy Next.js berasingan sepenuhnya dari Forge/Laravel, jadi kesemua 20 PR (termasuk yang backend-touching) **dah live di frontend**. Ini bermakna: Client Tracker/Support Ticket/Balance Provider/Scenario Builder UI dah live untuk user sebenar, tapi API belakang dia masih versi 4 hari lalu — kemungkinan besar 404/500 di production sekarang untuk ciri-ciri tu, bukan risiko hipотеtikal.

**Decision (diagnosis + langkah pemulihan, dikunci bersama founder sebelum sebarang perubahan firewall):**

1. **Tambah 5 IP rasmi Forge ke rule SSH sedia ada, jangan ganti `100.64.0.0/10`.** Dua-dua guna kes (push-to-deploy Forge + akses manual Tailscale founder) kekal sah serentak — bukan salah satu.
2. **Audit migration sebelum deploy penuh dijalankan** (9 fail, semua disemak baris-demi-baris sesi diagnosis ni): kesemuanya CREATE TABLE baharu atau ADD COLUMN/nullable-relax/enum-expand — **tiada DROP/rename yang boleh conflict dengan data sedia ada** (jadual-jadual baharu pun tiada row langsung sebab ciri tu tak pernah live). Risiko migration dinilai **rendah**.
3. **Semak env var `DEEPSEEK_API_KEY` wujud di Forge production `.env`** sebelum deploy — `DeepSeekBalanceService` (ADR-069 #7, Balance Provider) perlukannya, dan sebab deploy tak pernah sampai peringkat ni, tiada jaminan langkah setup env dulu pernah dijalankan.
4. **Deploy manual (bukan tunggu push seterusnya), diperhati langsung** lepas firewall dibetulkan — bukan "fix-and-forget", sebab ini satu deploy yang "catch up" 9 commit sekali gus, bukan satu commit tunggal macam biasa.

**Rationale:** ADR-073's paksi keputusan asal ("senangkan/susahkan kita di masa depan, bukan kerja sekarang") kekal betul untuk *access-control* punya reka bentuk (Tailscale > IP allowlist statik) — insiden ni bukan sebab paksi tu salah, tapi sebab **satu pihak yang sah (Forge punya automation sendiri) tak dimasukkan dalam skop "siapa yang perlu access"** semasa Step 2/4 dibina+verify. Founder eksplisit minta verify skop kerosakan (git diff, migration safety, env var) dulu sebelum sentuh firewall production **live** — padan prinsip yang sama app ni pegang berulang kali (jangan buat perubahan infra/security tanpa verify penuh dulu, ADR-029/031/073 semua ada corak sama).

**Consequence:**
- **Belum ada perubahan kod/infra sesi ni** — ADR ni murni rekod diagnosis + pelan, bukan kerja siap.
- Kerja susulan (belum jalan): founder tambah 5 IP Forge ke firewall rule (DO dashboard, tindakan founder sendiri — bukan automated), verify Forge "Connected" balik, confirm `DEEPSEEK_API_KEY` di env, deploy manual + verify Client Tracker/Support Ticket/Balance Provider/Scenario Builder benar-benar berfungsi end-to-end di production (bukan andaian dari kod semata).
- **Pelajaran untuk mana-mana ADR infra masa depan yang sentuh firewall/network access**: senaraikan SEMUA pihak yang perlu access (termasuk automation platform sendiri — Forge, CI, monitoring) sebelum kunci rule, bukan hanya "siapa manusia yang connect". Verifikasi lepas perubahan mesti test *push-to-deploy sebenar*, bukan sekadar SSH manual + HTTPS check.

---

## ADR-079: ADR-038 re-ranker non-determinism — `temperature: 0` + `re_ranker_logs` table (follow-up #52)

**Status:** Accepted — **dibina + verified (2026-08-24, 946/946 backend tests termasuk 6 `ReRankerLogTest` baharu, migration up/down clean di Postgres, `tsc`/lint frontend clean, DAN empirical test terhadap DeepSeek sebenar — chunk mendekati kandungan hibah production yang flip-flop dalam #52, 6/6 konsisten `sufficient=true` merentasi soalan exact-repeat + paraphrase, 3/3 kekal `insufficient` untuk kes genuine-gap sanity check)**. **Merged + deployed (2026-08-24)** — PR #51 squash-merged ke `main` (`8951d63`), Forge deployment confirmed "Deployment complete" (lihat `docs/progress.md` follow-up #53 untuk butiran). Dikunci lepas `docs/progress.md` follow-up #52's investigation data-sebenar (bukan speculative) — lihat situ untuk log penuh siasatan `tinker` terhadap `?conversation=54`.

**Konteks:** Founder laporkan corak berulang — agent tanya soalan yang Knowledge Library sebenarnya cover, dapat "insufficient", dan fix yang selalu berjaya cuma leader tambah `question_variations` line dengan phrasing tepat. Siasatan data-sebenar (follow-up #52) buktikan ini **bukan** masalah phrasing atau retrieval miss — soalan byte-identical ditanya 3x dalam satu conversation, chunk yang betul retrieved setiap kali (pgvector similarity 0.56–0.59 konsisten), tapi re-ranker (`frontend/src/lib/chat/reRanker.ts`, ADR-038) bagi verdict berlainan: insufficient, insufficient, **answered**. Punca: `generateObject` call tu **tiada `temperature` diset langsung** — jalan atas default provider, non-deterministic pada input yang sama. Tambah `question_variations` "fix" masalah cuma sebab ia route query lalu Gatekeeper layer 3 (`pg_trgm` exact-match, deterministic) — skip terus re-ranker yang flaky tu, bukan bukti sistem perlukan exact phrasing.

**Decision:**

1. **`temperature: 0` pada `reRankChunks`'s `generateObject` call** (`reRanker.ts:66-71`) — target terus punca non-determinism yang confirmed. Isolated: grep confirm tiada call site lain guna `completionModel()`'s temperature, jadi zero blast radius kat chat/coaching/roleplay.
2. **Table baharu `re_ranker_logs`** (migration `2026_08_24_090000_create_re_ranker_logs_table.php`, model `ReRankerLog`) — satu row per `reRankChunks()` call, **sufficient DAN insufficient kedua-dua direkod** (bukan cuma insufficient macam `unanswered_questions`, bukan cuma chunk terpilih macam `message_sources` — dua table sedia ada tu each capture satu outcome sahaja, neither cukup untuk investigation macam #52 yang kena live `tinker` sebab takde data terus boleh query). Fields: `organization_id`, `message_id` (FK, `cascadeOnDelete`), `question_text`, `model`, `sufficient` bool, `relevant_chunk_indices` json, `reasoning` text, `chunk_similarity_scores` json (similarity semua chunk retrieved, bukan cuma yang relevan — supaya boleh cross-check verdict versus raw retrieval score tanpa query kedua).
3. **Endpoint `POST /api/messages/{message}/re-ranker-log`** (`ReRankerLogController`), route-scoped bawah `/messages/{message}` sama shape macam `storeSources`/`storeFeedback` (bukan flat `/re-ranker-logs` dengan `message_id` dalam payload) — ownership check `$message->conversation->agent_id !== $request->user()->id` sama pattern. Tiada `internal` middleware — sama justifikasi macam `llm-usage-logs` (ADR-069 #4): worst-case forged call cuma skew log data untuk org sendiri, bukan secret leak, `auth:sanctum` proportionate.
4. **`completion.ts` panggil endpoint ni dalam `after()` fire-and-forget** sejurus lepas `reRankResult` diperoleh, SEBELUM cabang `sufficient`/`insufficient` — supaya kedua-dua outcome log, bukan cuma insufficient punya cabang. Failure logging tak block/delay jawapan agent, sama pattern macam `after()` lain dalam function ni.
5. **Visibility DB-sahaja, tiada admin console UI** (keputusan founder eksplisit) — tujuan utama ialah investigation/confirm #1 punya fix berkesan, bukan operational tool leader guna harian. Boleh tambah UI kemudian (`AuditLogController`/`AuditLogManager` punya struktur boleh reuse) kalau data lepas ni tunjuk keperluan sebenar — tak dibina prematurely.

**Deliberately NOT bundled in, sama sebab macam follow-up #52 punya keputusan asal (tak berubah)**: self-consistency retry, `TOP_N` raise / split `question_variations` embedding, loosen re-ranker strictness — kesemua tunggu data dari `re_ranker_logs` dulu sebelum decide, elak fix masalah yang belum confirm wujud.

**Rationale:** #1 target punca confirmed (non-determinism), bukan gejala (phrasing) — ikut prinsip AGENTS.md "root-cause dulu, bukan patch symptom". #2's table berasingan (bukan reuse `unanswered_questions`/`message_sources`) ikut prinsip yang sama dua table tu sendiri pakai — setiap table satu shape data yang jelas, bukan overload satu table dengan pelbagai maksud. #3's route-scoped di bawah `/messages/{message}` (bukan flat endpoint) ikut konvensyen `storeSources`/`storeFeedback` yang dah wujud — satu cara je untuk "log sesuatu pada satu message", tak reka pattern baharu. #5's DB-only (tolak admin UI) ikut prinsip "jangan design untuk hypothetical future requirement" — table dah cukup untuk keperluan investigation semasa, UI boleh tunggu bukti keperluan sebenar.

**Consequence:** `reRankChunks()` sekarang deterministic pada input yang sama (residual variance di temperature 0 masih mungkin ikut provider, itu sebab self-consistency retry di-defer bukan dibuang). `re_ranker_logs` table baharu, tiada perubahan pada `unanswered_questions`/`message_sources` punya schema atau flow sedia ada. `completion.ts`'s `handleChatMessage` dapat satu `after()` block tambahan — tiada perubahan pada response shape yang agent terima. Backend dapat 1 controller + 1 model + 1 route + 6 test (`ReRankerLogTest`) baharu; 946/946 suite passed. **Next**: deploy, tengok data logged verdict beberapa hari, baru decide 3 item deferred (`docs/progress.md` follow-up #52's senarai).

---

## ADR-080: Agent-assisted disambiguation — re-ranker insufficient tawar pilihan chunk hampir sebelum escalate ke leader

**Status:** Accepted — **dibina + verified (2026-08-24, backend 955/955 termasuk 14 test baharu, migration up/down clean di Postgres sebenar, `tsc`/lint/build frontend clean, DAN real-browser QA penuh via Chrome — 2 knowledge item sebenar dicipta khas untuk paksa kes ambiguous, disambiguation button + pemilihan + jawapan + "None of these" + leader review screen kesemua disahkan berfungsi dengan DeepSeek/OpenAI sebenar)**. **Dua** bug sebenar ditemui + dibaiki semasa QA sesi ni: (1) `frontend/src/app/llm/chat/route.ts` tak forward `selectedChunk`/`disambiguationMessageId` ke `handleChatMessage()` (route tu bina body manual, bukan pass-through); (2) follow-up language-awareness fix (founder perasan disambiguation UI English-only walaupun org set Bahasa Melayu) — nak masukkan arahan bahasa dalam `reRanker.ts`'s system prompt buat DeepSeek's compatibility-mode structured output (tiada native JSON schema) collapse `chunk_labels` punya nested-object array jadi flat string array, gagal validation Zod; fix betul: permudah schema tu sendiri (`z.array(z.string())`, positional) bukan paksa model ikut shape asal. Lihat `docs/progress.md` follow-up #54 untuk butiran penuh kedua-dua bug. Dikunci semasa sesi grilling 2026-08-24 (`grilling` skill, chat-based, `AskUserQuestion`-style berstruktur), dipicu founder punya pemerhatian sendiri (bukan client-reported) selepas baca flow ADR-038: bila re-ranker kata insufficient, agent terus dapat dead-end fixed reply + escalate ke leader — walaupun salah satu daripada 5 chunk yang di-retrieve tadi *mungkin* betul-betul relevan, cuma re-ranker terlalu strict/silap judge. Founder bandingkan dengan ChatGPT punya corak "related option" lepas jawapan generic.

**Konteks:** Skop ni sengaja terhad kepada kes **re-ranker insufficient DENGAN sekurang-kurangnya 1 chunk retrieved** — bukan pengganti sufficiency-gate ADR-038, bukan filter umum untuk soalan genuine terbuka (sama boundary ADR-012's Section 13 dah tetapkan). Kalau `/api/retrieve` balik 0 chunk terus (knowledge base memang kosong untuk topik tu), tiada apa untuk didisambiguasi — flow escalate terus kekal tidak berubah.

**Decision:**

1. **`reRankChunks()`'s `generateObject` schema (`reRanker.ts`) diperluas dengan `chunk_labels`** — array `{index, label}` untuk setiap chunk yang dibaca, dijana **dalam call sama** dengan `sufficient`/`relevant_chunk_indices`/`reasoning` (bukan call LLM berasingan — LLM tu dah pun baca 5 chunk + soalan dalam call sedia ada). System prompt tambah arahan eksplisit: `label` kena **strict paraphrase isi chunk sahaja, relevan konteks soalan agent, tiada fakta baharu ditambah** — sama disiplin "jangan invent" yang dah mengawal jawapan sebenar.
2. **Bila `!sufficient` DAN `retrieval.chunks.length > 0`**: `completion.ts` tak lagi terus `respondInstantly` dengan `INSUFFICIENT_KNOWLEDGE_REPLY`. Sebaliknya, mesej assistant diisi dengan `response_status='disambiguation'` + field baharu `disambiguation_options` (json) — senarai `{id, knowledge_version_id, chunk_source_field, chunk_index, label}` untuk setiap chunk (guna `chunk_labels` dari #1, digabung dengan chunk punya identity dari `retrieval.chunks`). **`unanswered_questions` record tetap dicipta serta-merta**, sama titik masa macam sekarang (background `after()`, `missing_context = reasoning`) — leader **tak pernah** kehilangan visibility knowledge-gap walau apa pun agent buat seterusnya (klik pilihan, klik "tiada satu pun tepat", atau tinggalkan chat tanpa buat apa-apa).
3. **Agent klik satu label → hantar semula chat turn** dengan field baharu `selectedChunk: {id, knowledge_version_id, chunk_source_field, chunk_index}` dalam `ChatRequestBody`. **Backend TIDAK PERNAH percaya `content` chunk yang dihantar client** (client cuma pernah terima `label`, bukan raw `content`, dalam response #2) — bila `selectedChunk` hadir, `completion.ts` fetch semula kandungan chunk tu terus dari DB melalui `id` (endpoint baharu `GET /api/knowledge-chunks/{id}`, org-scoped), skip gatekeeper/`/api/retrieve`/re-ranker sepenuhnya, terus `buildSystemPrompt([chunk_itu])` + `streamText`. Ini turn **kedua** yang lengkap (agent-role message dicipta dengan content = label yang dipilih, assistant-role message baharu dengan jawapan sebenar) — 2 real-cost row untuk 1 soalan asal (lihat #5).
4. **Selepas jawapan turn kedua siap, `unanswered_questions` row asal (dicari via `message_id` = mesej disambiguation asal) di-PATCH** dengan `agent_selected_chunk_label` (text) + `agent_selected_at` (timestamp) — **field tambahan sahaja, TIDAK ubah `status` enum sedia ada** (UQ-4's `Pending Review`/`In Review`/dsb kekal tak disentuh). Leader review screen papar nota tambahan "agent recover sendiri, pilih: [label]" bila field ni tak null — leader masih boleh review/publish macam biasa, cuma dapat konteks extra.
5. **Button "Tiada satu pun tepat" — client-side sahaja, tiada backend call.** `unanswered_questions` dah pun wujud (dari #2), tiada apa perlu dicipta/diubah; klik cuma tukar paparan buttons kepada text `INSUFFICIENT_KNOWLEDGE_REPLY` sedia ada, zero cost tambahan.
6. **Klik pilihan = 2 unit quota (chat pool)** — diterima eksplisit oleh founder semasa grilling, bukan dianggap "sambungan percuma" dari turn pertama. Ikut prinsip ADR-029 #5/#6 sedia ada (kira per real-LLM-cost row, `insufficient`/`disambiguation` pun dah kira 1 unit sejak turn pertama sebab re-ranker call tu sendiri real cost).
7. **Risiko agent pilih chunk salah (desperate/silap faham label) diterima**, mitigate melalui wording sahaja: label bukan "pilih jawapan betul" tapi "mana paling hampir maksud awak", dan jawapan yang dijana lepas pemilihan tetap secara halus rujuk konteks chunk yang dipilih (bukan sorok), supaya agent boleh perasan kalau tersasar.

**Rationale:** #1's reuse call sama (bukan call LLM baharu) ikut disiplin cost-efficiency yang ADR-038 dah tetapkan, walaupun founder eksplisit kata jangan risau cost untuk keputusan grilling ni — reuse tetap pilihan paling ringkas dari segi kod (satu schema, satu system prompt, satu call site), bukan semata sebab kos. #3's "jangan percaya client punya `content`" adalah keputusan keselamatan tegas — `buildSystemPrompt()` letak kandungan chunk terus sebagai fakta berautoriti dalam system prompt; kalau client boleh hantar `content` sendiri, itu jalan terus untuk prompt-injection/knowledge-poisoning (agent — atau sesiapa yang intercept request — boleh suntik "fakta" palsu yang LLM anggap approved knowledge). Fetch-by-id server-side satu-satunya cara selamat. #4's tambah field (bukan ubah enum `status`) ikut pattern established berulang dalam codebase ni (ADR-013/014/015 — additive nullable field, bukan retrofit enum sedia ada) — selamat, non-breaking, tak ganggu UQ workflow leader yang dah wujud. #6/#7 kedua-duanya keputusan founder eksplisit semasa grilling (bukan pra-anggap oleh reka bentuk) — direkod supaya sesi akan datang tak re-derive/re-grill perkara yang dah settle.

**Consequence:** Migration baharu — `messages.response_status` enum tambah `disambiguation` (Postgres `ALTER TYPE`, sqlite driver-guard, ikut pattern ADR-039 #Migration 1); `messages` dapat column nullable `disambiguation_options` (json); `unanswered_questions` dapat 2 column nullable: `agent_selected_chunk_label` (text), `agent_selected_at` (timestamp). `RetrievalController::retrieve()`'s response gain `id` (PK `knowledge_chunks.id`) pada setiap chunk — field tambahan sahaja, tiada breaking change kat roleplay grounding yang guna endpoint sama. `MessageController::update()` validation gain `disambiguation_options` (nullable array). Endpoint baharu `GET /api/knowledge-chunks/{id}` (org-scoped, ownership check). `reRankerSchema`/`ReRankerResult` (`reRanker.ts`) gain `chunk_labels`. `ChatRequestBody` (`completion.ts`) gain optional `selectedChunk`. `KnowledgeAssistantChat.tsx` gain render branch `response_status==='disambiguation'` (buttons + "tiada satu pun tepat"). **Tiada** perubahan pada gatekeeper layer 1-3, **tiada** perubahan pada 0-chunk escalation path, **tiada** perubahan pada roleplay grounding (`/api/retrieve` punya response tetap backward-compatible — `id` field baharu yang roleplay tak baca pun).

**Build order** (ikut precedent ADR-018 vertical-slice, 4 slice):

0. **Backend schema** — migration (`response_status` enum, `messages.disambiguation_options`, `unanswered_questions` 2 column baharu), `RetrievalController` tambah `id` pada response, `GET /api/knowledge-chunks/{id}` endpoint baharu (org-scoped), `MessageController::update()` validation extend. Tests: schema, endpoint ownership/org-isolation.
1. **Re-ranker + `completion.ts` wiring** — `reRankerSchema` + system prompt (`chunk_labels`), cabang `disambiguation` (chunks>0) vs `insufficient` (chunks=0) dalam `handleChatMessage`, `selectedChunk` branch (fetch-by-id, skip retrieve/re-rank, `buildSystemPrompt`+`streamText`, PATCH `unanswered_questions`). Tests: disambiguation response shape, selectedChunk turn cipta 2 message row + patch unanswered_questions, org-isolation pada fetch-by-id (agent org lain tak boleh fetch chunk org ni).
2. **Frontend** — `KnowledgeAssistantChat.tsx` disambiguation UI (buttons dari `disambiguation_options`, "tiada satu pun tepat" client-side dismiss), `handleSend` variant yang hantar `selectedChunk`.
3. **Verify** — full backend suite, real browser QA: soalan yang sengaja insufficient (contoh produk yang tiada dalam KB) → confirm buttons muncul dengan label yang masuk akal; klik satu → confirm jawapan penuh + `message_sources` betul cuma untuk chunk tu + quota berkurang 2 unit; klik "tiada satu pun tepat" → confirm fallback text + `unanswered_questions` masih ada untuk leader review. `tsc --noEmit`/`npm run lint` clean. Kemaskini `docs/progress.md`.

---

## ADR-081: Dynamic follow-up prompts — ganti CHAT-11's static suggestion dengan soalan susulan dijana LLM, grounded kepada jawapan sebenar

**Status:** Accepted — design-locked, belum dibina.

**Nota:** ADR-081 sebenarnya sudah pernah digrill semasa sesi ADR-080 (2026-08-24), tetapi teks ADR asal **tidak pernah di-commit** ke fail ini — hilang bila sesi seterusnya bermula selepas `/clear` (`docs/progress.md`'s follow-up #54 ada rujuk "its ADR text is saved" — rupanya tersilap, cuma wujud dalam context sesi yang dah tamat). Entry ni ditulis semula dari kosong (grilling penuh semula, chat-based, `AskUserQuestion`-style, 2026-08-24) sebelum apa-apa kod dibina — tiada keputusan lama diguna pakai secara buta, semua confirm semula dengan founder.

**Konteks:** `KnowledgeAssistantChat.tsx`'s CHAT-11 (`docs/prd.md`) papar 3 suggestion **static, hardcoded English** ("Can you give an example?" dll — `FOLLOW_UP_SUGGESTIONS` constant) di bawah mesej assistant terakhir bila `responseStatus === 'answered'`. Masalah: (1) generic, tak related terus dengan jawapan yang baru diberi; (2) tak ikut `enabled_languages` org (ADR-037 Slice 1) — satu-satunya string agent-facing dalam chat yang masih hardcoded English selepas ADR-080's language-awareness fix. Gate `showFollowUps` (`lastMessage.role==='assistant' && status==='done' && responseStatus==='answered' && !isSending`) sudah dibina + merged semasa ADR-080 — ADR ni cuma ganti **sumber** suggestion tu, bukan gate/lokasi render.

Skop ni **khas Knowledge Assistant chat sahaja** — role-play (`roleplay/completion.ts`) ada flow soalan-jawapan scripted sendiri, bukan open Q&A, tidak disentuh.

**Decision:**

1. **Sumber suggestion: satu `generateObject` call LLM baharu (DeepSeek), client-initiated, selepas stream jawapan habis** — bukan bahagian daripada `streamText()` yang sama (`toTextStreamResponse()` cuma plain text, tiada saluran untuk data struktur tanpa migrate ke data-stream), dan bukan `after()` background pattern macam title generation (CONV-3) — yang tu tak sampai ke skrin yang sedang dibuka, cuma nampak lain kali list di-fetch. Endpoint baharu: `POST /llm/chat/follow-ups` (Next.js route, pattern sama `frontend/src/app/llm/chat/route.ts`), terima `{ question, answer }` — teks Q+A yang **client dah ada dalam memory** (tak perlu re-fetch DB, tak perlu `conversationId`). Modul baharu `frontend/src/lib/chat/followUps.ts`, ikut pattern `reRanker.ts` tepat: `generateObject` + zod schema `{ suggestions: z.array(z.string()) }` (flat array, bukan nested — sebab DeepSeek compatibility-mode punya limitation yang ADR-080 dah temui), `languageInstruction(orgLanguage)` diselitkan sama macam `buildSystemPrompt`/`reRankerSystemPrompt` (`getOrgLanguage()` helper di-export dari `completion.ts`, diguna semula — bukan re-derive).
2. **Grounding disiplin ketat dalam system prompt**: suggestion **kena related dengan jawapan (`answer`) yang baru diberi, dalam topic sama, dari sudut pandang agent** (soalan agent akan tanya assistant seterusnya untuk gali lebih dalam topic tu) — **bukan** soalan generic terputus topic, **bukan** soalan dari sudut customer. Sama disiplin "jangan invent, strictly grounded" yang `reRankerSystemPrompt`'s `chunk_labels` instruction dah pakai (ADR-080 #1), diaplikasi di sini untuk topic-relevance bukan content-paraphrase.
3. **Per-turn sahaja (last Q+A), bukan whole conversation history** — match ChatGPT punya corak (setiap jawapan dapat susulan sendiri, bukan rumusan seluruh chat). Payload kecil (2 string), tiada perlu hantar `conversationId`/history.
4. **Klik suggestion = terus hantar sebagai mesej baru** (`handleSend(suggestion)`, function **sama** yang CHAT-11 punya static button dah guna — tiada perubahan di titik ni) — turn biasa penuh (gatekeeper → retrieve → re-rank → jawapan), **bukan** bypass macam ADR-080 #3's `selectedChunk` (tiada isu keselamatan sini, suggestion cuma teks soalan, bukan kandungan chunk).
5. **Tiada quota check (`checkChatQuota`) sebelum call ni ditembak** — sebab ia cuma pernah tembak selepas turn utama (yang dah lepas quota check sendiri) berjaya dengan `responseStatus==='answered'`; kemungkinan quota bertukar `blocked` dalam beberapa saat celahan tu diterima sebagai risiko kecil boleh abai (satu call `generateObject` murah, output pendek). **Cost tetap direkod** — `recordLlmUsage(request, { provider: 'deepseek', model: 'deepseek-chat', purpose: 'chat', ... })`, keputusan founder eksplisit fold bawah purpose `chat` sedia ada (bukan value enum baharu) sebab "masih dalam situasi yang sama iaitu chat" — tiada migration `llm_usage_logs` diperlukan.
6. **Tiada persistence** — suggestion **tidak** disimpan pada mana-mana row (tiada column baharu `messages`, tiada table baharu). Murni ephemeral, client-side state je (keyed by message id), sebab tiada consumer lain (tidak macam ADR-080's `disambiguation_options` yang leader review perlukan) — **tiada migration DB langsung** untuk ADR ni.
7. **Kegagalan (network/LLM error/timeout/empty) = senyap, tiada retry, tiada fallback ke static array** — `FOLLOW_UP_SUGGESTIONS` constant dan render-nya **dibuang terus** (dead code, bukan kekal sebagai fallback) — fallback ke static English lama defeat tujuan ADR ni (masalah bahasa + generic yang tengah cuba dibetulkan). Kalau gagal, tiada pill langsung muncul untuk turn tu.
8. **UI: pop-in senyap, tiada loading skeleton** — pill hanya muncul bila suggestion betul-betul sampai (biasanya 1-2 saat lepas stream habis). Reuse render slot + style sedia ada (`pl-1`, `rounded-full`, dsb — line 302-315 `KnowledgeAssistantChat.tsx`), cuma sumber array tukar dari constant kepada state hasil fetch.
9. **3 suggestion** — kekal bilangan sama macam static array asal, proven UX.
10. **Trigger condition sama seperti `showFollowUps` sedia ada** (tiada gate baharu) — bermakna ia tembak bila-bila `lastMessage` capai `responseStatus==='answered'`, sama ada baru habis stream ATAU selepas `loadConversation()` buka semula chat lama (bukan cuma live-stream-moment) — konsisten dengan gelagat CHAT-11 lama, tiada kejutan baharu kepada agent. Fetch dicetus sekali per message id (guard client-side terhadap race — agent taip mesej baru sebelum suggestion sampai — abaikan response lapuk kalau `lastMessage` dah berubah).

**Rationale:** #1's client-initiated call (bukan data-stream migration) dipilih explicitly untuk elak ubah struktur streaming `completion.ts`/`client.ts` yang dah stabil — isolated, low blast-radius, senang undo kalau tak berkesan. #5's skip-quota-check adalah simplification founder sendiri cadang semasa grilling ("boleh ke kalau kita tak check quota tapi still kira cost") — logik sebab akibat: turn utama yang responseStatus jadi `answered` DAH LEPAS quota check sendiri, jadi re-check di sini kebanyakan masa redundant; cost tetap visible melalui usage log biasa, cuma keputusan operasi (block/skip) tidak digandakan. #6's tiada-persistence ikut prinsip cost/complexity paling rendah untuk feature yang natural-nya sekali-pakai (agent baca, klik atau abai, tak perlu review lepas tu) — beza jelas dengan ADR-080's disambiguation options yang WAJIB persist sebab leader review bergantung padanya. #7's buang static array (bukan fallback) keputusan founder eksplisit — bahasa Inggeris statik lagi satu masalah asal yang ADR ni cuba selesaikan, kekalkan sebagai fallback bermakna org BM tetap boleh nampak suggestion Inggeris bila LLM down, defeat tujuan.

**Consequence:** Fail baharu `frontend/src/lib/chat/followUps.ts` (generateObject + zod schema + system prompt, ikut pattern `reRanker.ts`). Fail baharu `frontend/src/app/llm/chat/follow-ups/route.ts` (Next.js route, auth via cookie sama macam `/llm/chat`). `completion.ts` export `getOrgLanguage()` (buang keyword `async function` private, jadi `export async function`) untuk diguna semula oleh modul baharu — tiada logik lain dalam `completion.ts` berubah. `KnowledgeAssistantChat.tsx`: `FOLLOW_UP_SUGGESTIONS` constant + render block (line 302-315) dibuang; ganti dengan state (`suggestions` per message id) + `useEffect` yang fetch bila `showFollowUps` jadi true bagi message id yang belum di-fetch, render pop-in bila sampai. `client.ts` (`frontend/src/lib/chat`) dapat helper baharu `fetchFollowUpSuggestions(question, answer)`. **Tiada migration DB** (tiada column/table baharu). **Tiada** perubahan `llm_usage_logs.purpose` enum. **Tiada** perubahan gatekeeper/retrieve/re-ranker/disambiguation flow ADR-080 — dua feature berkongsi gate (`response_status==='answered'` vs `'disambiguation'`) tetapi mutually exclusive per mesej, tiada overlap.

**Build order** (2 slice + verify, lebih kecil dari ADR-080 sebab tiada migration):

0. **Backend** — `followUps.ts` (generateObject/zod/system prompt), export `getOrgLanguage()` dari `completion.ts`, route baharu `POST /llm/chat/follow-ups` (skip quota check, record usage purpose=`chat`, org-language reuse). Tests: unit untuk `generateFollowUps()` (mocked model, grounding-prompt assertion), route test (usage logged, tiada quota-block check, validation `question`/`answer` required).
1. **Frontend** — buang `FOLLOW_UP_SUGGESTIONS` + render lama, `fetchFollowUpSuggestions()` di `client.ts`, state+effect baharu dalam `KnowledgeAssistantChat.tsx` (fetch-once-per-message-id, guard race, pop-in render, klik → `handleSend(suggestion)` tanpa perubahan).
2. **Verify** — real browser QA: tanya soalan sebenar → jawapan sebenar → confirm 3 suggestion BM (atau ikut org language) muncul dalam 1-2 saat, related dengan jawapan; klik satu → confirm hantar turn baharu penuh + jawapan grounded; simulate/force kegagalan → confirm senyap (tiada pill, tiada error UI); confirm suggestion juga muncul lepas `loadConversation()` buka chat lama yang mesej terakhir `answered`. `tsc --noEmit`/`npm run lint`/`next build` clean. Kemaskini `docs/progress.md`.

---

## ADR-082: Knowledge Assistant — conversation memory (multi-turn context) + query condensation untuk retrieval

**Status:** Accepted — dikunci semasa sesi grilling 2026-08-25/26 (chat-based, bukan `AskUserQuestion` berstruktur — founder minta faham trade-off costing/reliability/scalability dulu sebelum putuskan, conversation itu sendiri jadi grilling session), sebelum skema/kod ditulis.

**Konteks:** Knowledge Assistant chat (`/chat`, agent-facing) sekarang 100% stateless per-turn — `completion.ts`'s `streamText({system, prompt: body.message})` (tiada `messages` array), dan retrieval `/api/retrieve` guna `body.message` verbatim (`completion.ts:408-413`). Follow-up soalan ("berapa kos dia") tak difahami — model tak nampak apa "dia" rujuk, dan retrieval search pun gagal cari chunk betul sebab query cuma satu perkataan ganti nama tanpa konteks. Founder eksplisit nak chat ni "rasa" macam ChatGPT/Gemini (positioning kompetitif — client bayar platform ni patut rasa lebih baik dari ChatGPT free, bukan setanding).

Codebase ni **dah** ada preceden multi-turn: "AI Knowledge Builder" (`conversations.mode='knowledge_builder'`, leader-only, ADR-035 #4) fetch **semua** mesej dari DB server-side setiap turn (`ConversationController::show()`, tiada `limit()`), bina `messages: history` penuh, `generateText({system, messages})` (`frontend/src/lib/ai/knowledgeBuilder.ts:106-116`). Tiada truncation/cap/summarization langsung — selamat setakat ni sebab leader-only + low-volume. Direct-copy pattern ni untuk Knowledge Assistant (agent-facing, quota sehingga 500 turn/agent/bulan Tier 3, jauh lebih volume) berisiko unbounded cost growth.

**Decision:**

1. **History source — server-side DB fetch, BUKAN client-sent.** Pattern sama Knowledge Builder (`ConversationController::show()`), tapi DENGAN filter+window (#2/#3) — bukan unbounded. Payload client (`sendChatMessage`, `frontend/src/lib/chat/client.ts`) tiada perubahan (`{conversationId, message}` sahaja) — client tak boleh tamper history yang dihantar ke model.

2. **Window — 3 pasangan (soalan, jawapan) `answered` terakhir**, disimpan sebagai `system_settings.chat_memory_turn_window` (nullable int, `null` = default 3 platform) — ikut pattern "null = platform default" sedia ada (ADR-035 #3), tinker-only buat masa ni (sama status dengan `unanswered_similarity_threshold`/`compliance_reminder_text` — tiada Settings UI khas lagi).

3. **Filter — cuma pasangan yang `messages.response_status='answered'` masuk history.** 8 nilai lain (`blocked`/`canned`/`gatekeeper_match`/`insufficient`/`quota_exceeded`/`disambiguation`/`in_progress`/`sync_failed`) dikecualikan — zero-cost canned reply tak patut dianggap "perbualan sebenar" oleh model, boleh mengelirukan tone/context. Disambiguation flow (ADR-080) secara semula jadi resolve jadi satu pasangan `answered` biasa (`option.label` jadi teks soalan) bila agent pilih opsyen — filter ni cover automatik, tiada special-case diperlukan.

4. **Retrieval query — LLM condensation step**, tukar (history + soalan semasa) jadi satu standalone search query sebelum `/api/retrieve` dipanggil. **Skip on turn pertama** conversation (tiada history wujud lagi, current message dah standalone by definition — jimat latency untuk kes paling kerap: soalan one-shot). SATU fetch history (dari #1/#3) dikongsi untuk DUA tujuan — input condensation DAN memory generation — elak double DB round-trip.
   - Dipilih berbanding heuristic (concat raw text last 1-2 turn + soalan) atas fokus quality founder eksplisit nyatakan: heuristic **selalu** campur text lama ke search query walau soalan baharu genuinely standalone (majoriti kes) — boleh **rosakkan** retrieval untuk kes yang sepatutnya senang. Condensation (LLM tulis semula) selesaikan follow-up pronoun/ellipsis DAN kekalkan soalan standalone sebagai-adalah (tak drag context tak relevan) — dua masalah selesai serentak, bukan trade-off satu untuk lain.

5. **Kegagalan condensation call (network/timeout/malformed output) — fail-open, fallback ke raw `body.message` sebagai retrieval query.** Turn PROCEED (bukan hard-fail), cuma retrieval quality untuk turn tu degrade balik ke baseline pre-ADR, bukan error kat agent. Ni **beza** dengan `/api/retrieve` sendiri yang hard-fail (`completion.ts:414`, `throw new ChatError` — tiada fallback, precedent sedia ada) — asymmetry sengaja: retrieval mandatory scaffolding (tiada retrieval = tiada grounding = memang tak boleh jawab), condensation cuma accuracy-enhancement (turn tetap valid tanpanya, cuma kurang tepat untuk follow-up). Ini **precedent PERTAMA** dalam codebase untuk LLM-call-dengan-fallback pada hot path (audit confirm: `reRankChunks`/`followUps`/roleplay turns semua uncaught setakat ni) — justified oleh asymmetry ni, bukan diperkenalkan sebarangan.

6. **Cost tracking — tiada kerja baharu.** ADR-069's `llm_usage_logs` (token/cost breakdown per-purpose) **dah fully built** (`docs/progress.md:2224`) — growing prompt-token cost per-turn (sebab history+condensation) auto-capture melalui mekanisme sedia ada tanpa instrumentation tambahan. **Nota penting untuk founder**: quota (`monthly_message_quota`) dikira **per-turn (COUNT)**, BUKAN per-token (`ADR-029 #7`, eksplisit "kira per-thread akan langsung tak reflect cost sebenar") — tambah memory TAK tambah quota consumption (10 turn dengan memory tetap 10 unit), tapi real $ cost per-turn **membesar** ikut kedalaman conversation (bukan flat lagi) sebab history dihantar semula setiap kali. Tier cap (adjust boleh bila-bila, ADR-029 #12) kawal **bilangan turn**, bukan **$ sebenar setiap turn** — kalau nak lihat kesan margin sebenar, rujuk `llm_usage_logs`/Usage Analytics (ADR-069), bukan andai flat dari nombor quota.

7. **ADR-081 follow-up-suggestion (`generateFollowUps`) — tiada perubahan.** Kekal last-Q&A-pair je (`followUps.ts:46-67`), tak upgrade guna window baharu — elak scope creep, feature tu jalan lancar sekarang.

8. **Rollout — default-on semua org serentak**, tiada flag/gating per-org. Bukan breaking/risky change (backward-compatible sepenuhnya, conversation model dah "ChatGPT pattern" universal sejak ADR-023 #2), dan goal founder eksplisit nak semua client rasa upgrade ni — gating cuma delay value tanpa benefit jelas. Cost-creep risk (#6) di-manage via monitoring (ADR-069 sedia ada), bukan via gating rollout.

9. **Scope — Knowledge Assistant (`mode=knowledge_assistant`) SAHAJA.** Knowledge Builder (`mode=knowledge_builder`) TIDAK disentuh — kekal unbounded-history pattern sedia ada (ADR-035 #4), risiko kelas berbeza (leader-only, low-volume). Roleplay (`roleplay/completion.ts`) turut tidak disentuh — flow turn-by-turn sendiri (ADR-026), di luar skop.

10. **BYOK — condensation call route through `completionModel()`/credential-fetch yang SAMA** dengan generation call, dalam request Next.js yang sama (ikut pattern ADR-035 #2's "setiap titik panggilan fetch credentials sekali di awal request").

11. **Backward-compatible tanpa backfill.** Conversation sedia ada terus dapat memory pada turn seterusnya (query-time behaviour dari `conversation_id`, bukan stored-computed field) — tiada migration data/backfill diperlukan.

12. **DB index — composite baharu `messages(conversation_id, response_status, created_at)`.** Index sedia ada cuma single-column `conversation_id` (`2026_08_05_120003_create_messages_table.php:44`) — tiada index untuk `response_status`/`created_at` yang query history #1/#3 kini filter+sort. Ikut precedent sibling table `support_ticket_messages` yang dah guna composite `index(['support_ticket_id', 'created_at'])` (`2026_08_20_090100`) untuk pattern query serupa.

**Rationale:** #4/#5 timbul dari audit reliability eksplisit founder minta sebelum lock ADR ni — assumption awal ("condensation gagal = fail-open, ikut fail-open philosophy gatekeeper") diperbetulkan lepas fact-check confirm precedent bersebelahan (`/api/retrieve`) sebenarnya hard-fail, bukan fail-open; keputusan akhir (#5) justified oleh asymmetry mandatory-vs-enhancement, bukan sekadar ikut "philosophy" umum tanpa bukti konkrit. #6 timbul dari fakta konkrit (ADR-069 dah built, `docs/progress.md:2224`) bukan andaian — cost-creep risk yang dikenal pasti awal sesi grilling ni kekal *visible* (boleh dipantau), bukan *unmonitored*, tanpa perlu kerja tambahan. #12 timbul dari audit index eksplisit sebelum lock (matched ADR-031's disiplin "list index konkrit untuk query pattern baharu setiap ADR perkenalkan") — bukan diandaikan cukup sebab single-column index dah wujud.

**Consequence:** `system_settings` dapat satu column baharu (`chat_memory_turn_window`, nullable int). Migration baharu — composite index `messages(conversation_id, response_status, created_at)` (#12), tiada column baharu pada `messages`. `completion.ts` dapat: (a) history-fetch+filter step (query `messages` by `conversation_id`+`response_status='answered'`, limit window dari #2, di-reuse untuk #4), (b) condensation call (skip turn-1, fail-open #5) sebelum `/api/retrieve`, (c) `streamText()` tukar dari `prompt: body.message` ke `messages: [...history, currentTurn]` (pattern `ModelMessage[]` sama Knowledge Builder). Tiada endpoint baharu — `/llm/chat` route sama. Tiada perubahan `UsageService`/quota-counting logic (kekal per-turn COUNT, #6). Tiada perubahan Knowledge Builder (#9), roleplay (#9), ADR-081 follow-up (#7), gatekeeper/re-ranker/disambiguation flow ADR-080.

**Build order** (3 slice + verify):

0. **Schema** — migration `system_settings.chat_memory_turn_window` (#2) + composite index `messages(conversation_id, response_status, created_at)` (#12).
1. **Backend/completion pipeline** — history-fetch+filter helper (query `messages`, reuse #1/#3), condensation function (`generateObject`/`generateText`, `completionModel()`, skip turn-1, try/catch fail-open #5) dipanggil sebelum `/api/retrieve`, `streamText()` tukar `prompt`→`messages` array (memory generation).
2. **Verify** — real browser QA ikut Pass criteria: (a) follow-up pronoun-reference ("berapa kos dia") retrieve+jawab betul lepas soalan asal; (b) soalan standalone/topic-shift baharu tak tercemar context lama (retrieval tetap tepat, tiada regresi); (c) New Chat reset memory betul (zero cross-conversation leakage — conversation baharu = window kosong); (d) `llm_usage_logs` tunjuk cost naik ikut turn-depth (verify manual, tiada kerja baharu #6); (e) BYOK org end-to-end tak pecah (#10); (f) force condensation gagal (contoh matikan network sekejap/mock) → confirm turn tetap proceed dengan retrieval fallback raw query, tiada error kat agent (#5). `tsc --noEmit`/`npm run lint`/`next build` clean. Kemaskini `docs/progress.md`.

---

## ADR-083: Client Tracker CSV import — header pairing ikut nama (bukan posisi) + preview + 3 mode duplicate, disertakan sekali fix per-individual display New Calculation
**Status:** Accepted — **dibina + verified (2026-08-26, full stack: `ClientRecordController::import()` + route + 6 test baharu dalam `ClientRecordTest` (17/17 dalam suite ni, 966/966 backend), frontend `src/lib/clientImport/` (csv.ts / fields.ts / classify.ts) + `ClientImportModal.tsx`, `tsc`/lint/`next build` clean, browser QA live Chrome (agent.ali, real local Postgres) ketiga-tiga mode + header BM/EN + unknown column, data QA dibersihkan)**. Dikunci semasa sesi perancangan (plan mode, soalan AskUserQuestion) dengan founder, 2026-08-26. Satu branch yang sama turut membawa fix kecil Faraid per-individual display di New Calculation/Estate Wizard (lihat `docs/progress.md` — bug tercicir dari commit `072d1f8`, bukan ADR berasingan).

**Konteks:** Founder mahu agent boleh import dataset client (daripada sheet/CRM) terus ke Client Tracker dan bukannya isi manual satu-satu. Dua soalan reka bentuk teras: (1) turutan header dalam sheet mereka **tak tetap** — pairing kena ikut nama header, bukan posisi kolum; (2) ada header yang **tak ada padanan** langsung — kena ada cara default + manual. Tambahan: founder minta preview sebelum save yang tunjuk berapa **new**, mana **duplicate**, dan pilihan untuk duplicate (duplicate / skip / rewrite). Skop sengaja dibatasi: format **CSV sahaja** (bukan .xlsx), UI **English sahaja** (sync bahasa ikut `system_settings.enabled_languages` di luar skop buat masa ini — keputusan eksplisit founder 2026-08-26), tiada cegah-duplikat automatik selain mode yang dipilih pengguna.

**Decision:**

1. **CSV sahaja, parse di frontend, zero dependency baharu.** `src/lib/clientImport/csv.ts` — parser RFC-4180-ish hand-rolled (~60 baris) yang handle quoted fields, escaped quotes, newline dalam quotes, UTF-8 BOM, fallback `windows-1252` (Excel Windows export), auto-detect delimiter (koma/semicolon/tab). `.xlsx` sengaja di luar skop — perlukan library (SheetJS di npm outdated) dan majoriti penggunaan dilayan oleh export CSV (Excel/Google Sheets satu klik). Kalau perlu `.xlsx` kemudian, ia lapisan pemaparan tambahan, bukan ubah reka bentuk.

2. **Header pairing ikut NAMA, bukan posisi.** `src/lib/clientImport/fields.ts` — registry 17 field importable, setiap field ada senarai alias BM/EN (`client_name` → "Client Name"/"Nama"/"Nama Pelanggan"..., `ic_number` → "IC"/"No. KP"/"MyKad"..., `monthly_sen` → "Monthly"/"Premium Bulanan"...). Auto-match: normalize header (lowercase, buang semua bukan-alphanumeric) → padan alias. Kolum yang match → auto-map; yang tak match → default **"Ignore"**. Pengguna boleh override mana-mana kolum ke mana-mana field via dropdown dalam modal (atau set kembali ke Ignore). Dua kolum sheet yang match field sama → kolum kedua jadi Ignore (pengguna set manual).

3. **Normalisasi nilai per field (bahagian paling kritikal, berlaku client-side).** Setiap `toValue()` pulang `{ok, value}` atau `{ok:false, reason}`: money `"RM 1,200.50"`/`"1,200"` → sen integer; tarikh `15/03/2025`/`15-03-2025`/`2025-03-15`/**Excel serial number** → `Y-m-d`; enum BM/EN ("Aktif"→`inforce`, "Dibayar"→`done`, "Biro Angkasa"→`biro_angkasa`) case-insensitive; boolean yes/no/ya/tidak/1/0; `payment_collected` 1/2/3 ("3 months"). Nilai yang tak boleh parse → **row error dengan reason jelas** (bukan senyap-null). Rule asas: jangan sekali-kali senyap buang/mangle data pengguna yang mereka harap masuk.

4. **Klasifikasi row + preview, 4 kategori.** `src/lib/clientImport/classify.ts` — setiap baris data: `new` / `duplicate` / `exists_elsewhere` / `error`. **Duplicate** = padan `ic_number` dengan rekod sedia ada yang **caller boleh update** (`created_by === caller`) ATAU ulang IC yang dah muncul awal dalam file yang sama. **Exists-elsewhere** = padan rekod milik orang lain (leader view sahaja) — info sahaja, diimport sebagai baharu. **Error** = mana-mana cell tak valid / field wajib (client_name, date) tak dipetakan / tiada nilai — sentiasa diskip + disenarai dengan sebab. Preview papar ringkasan + senarai duplikat (row, nama sheet → nama sedia ada) + senarai error sebelum import.

5. **3 mode duplicate, dipilih pengguna sebelum submit:** `create_all` (import semua, duplikat jadi row baharu) / `skip_duplicates` (rekod sedia ada tak disentuh, row duplikat diskip) / `overwrite` (kemaskini rekod sedia ada yang caller miliki dengan nilai sheet). Dalam-file duplicate: skip → row kemudian dibuang; overwrite → **last-wins** (row kemudian ganti yang awal, satu create/update sahaja per IC). `exists_elsewhere` sentiasa create dalam semua mode.

6. **Overwrite skop = rekod milik caller sahaja — ADR-077 #2 kekal terpelihara.** Leader TIDAK boleh overwrite rekod agent (sama bar dengan `update()`/`destroy()` yang 403). Server re-derive duplicate lawan `created_by = caller` sahaja; IC yang padan rekod orang lain → insert baharu, bukan update. Ini sengaja, bukan batasan.

7. **Server re-validate + re-derive segala-galanya (defense-in-depth), jangan percaya client.** `POST /api/client-records/import` (`ClientRecordController::import()`, bare route group agent+leader) — body `{mode, records[]}` (max 500), guna `Validator` per-row dengan `rules()` yang sama dengan `store()`/`update()` (refactor `validated()` jadi `rules()` + `validated()`), transaction penuh. Row invalid diskip + dilapor dalam response, TIDAK block row lain (keputusan founder: "Skipped + laporan jelas", bukan "blok semua"). Response: `{created, updated, duplicates_skipped, skipped: [{row, reason}]}`. Pendekatan ini bermakna frontend hanya hantar input row yang benar-benar akan create/update (dari `applyMode()`), supaya dalam-file last-wins (`overwrite`) dan skip (`skip_duplicates`) tak berganda di server.

8. **UI import = modal 2 fasa (petakan → preview), English hardcoded.** `ClientImportModal.tsx`: fasa 1 dropzone .csv → jadual pemetaan (Sheet Column | Example | dropdown field) dengan auto-match; fasa 2 preview + ringkasan + radio 3 mode + butang Import. Selepas import → skrin ringkasan keputusan (`created`/`updated`/`duplicates_skipped`/`skipped` rows). Butang "Import" di toolbar Client Tracker sebelah "Add Client". Tiada i18n — konsisten dengan Client Tracker sedia ada yang memang English; language sync tinggal masa depan.

9. **Bundling: satu branch juga bawa fix Faraid per-individual display.** Commit `072d1f8` (ADR-063) tambah `splitHeirsForDisplay()` tetapi cuma wire ke `FaraidCaseDetailClient` — `FaraidCalculatorForm` dan `FaraidEstateWizard` tertinggal, jadi New Calculation papar grouped (3 anak lelaki = 1 baris 3/4) manakala History papar per-individual (3×1/4). Fix: pass `caseHeirs` + `mode` dari response calculate/lock di kedua-dua call site. Bukan keputusan ADR — fix bug tercicir, direkod di `docs/progress.md`.

**Rationale:** #1 (CSV client-side) — mapping preview memerlukan interaksi live (pilih field, nampak preview segera); parse client-side elak round-trip upload-then-preview dan elak temp-file server + dependency PHP spreadsheet. Server tetap validasi semula (#7) jadi parse client-side bukan titik kepercayaan. #2 (pairing ikut nama) jawab soalan founder terus — turutan kolum tak relevan; registry alias BM/EN sebab agent Malaysia guna kedua-dua bahasa dalam sheet. #3 (normalisasi eksplisit + error jelas) — data import adalah data klien sebenar; senyap-null akan jadi data hilang tanpa sedar. #6 (ownership) — import ialah laluan tulis baru ke data client; ia TIDAK boleh jadi bypass kepada peraturan ownership ADR-077 #2 yang enforcement server-side. #7 (server re-derive) — antara preview dan submit agent boleh create rekod baru, jadi duplicate set berubah; kira-kira semula di server adalah satu-satunya jaminan sebenar.

**Consequence:** Route baharu `POST /api/client-records/import` (bare group, tiada middleware baharu). Tiada migration/schema baharu — import tulis ke `client_records` sedia ada. `ClientRecordController` refactor kecil: `validated()` → `rules()` + `validated()` (tingkah laku `store()`/`update()` tak berubah, disahkan 966/966 test). Frontend: 3 fail lib baharu (`src/lib/clientImport/`) + 1 komponen modal baharu + API client `importClientRecords()` dalam `rest.ts`; `ClientTrackerManager` dapat butang Import. Cap 500 row/call (dataset realistic jauh di bawah; chunking tak perlu). Duplikat: tiada unique constraint — import file sama dua kali dengan `create_all` cipta duplikat (semua mode duplikat adalah pilihan pengguna sedar, #5). Bug Faraid: 2 call site `FaraidResultView` ditetapkan, New Calculation kini konsisten dengan History.

**Build order:**

0. **Fix Faraid** — `FaraidCalculatorForm` + `FaraidEstateWizard` pass `caseHeirs`/`mode` (2 edit kecil).
1. **Backend** — refactor `rules()` + `import()` + route + 6 test.
2. **Frontend lib** — `csv.ts` → `fields.ts` → `classify.ts`, verify via throwaway `tsx` script (45 assertion, dipadam).
3. **Frontend UI** — `ClientImportModal.tsx` + wire butang.
4. **Verify** — `composer test` 966/966, `tsc`/lint/`next build` clean, browser QA live (3 mode, BM/EN header, unknown column, error row, duplicate preview), cleanup data QA. Kemaskini `docs/progress.md`.

---

## ADR-084: Transcription provider swap — DeepInfra whisper → OpenAI `gpt-transcribe` (kedua-dua path), supersede ADR-042 #1 / ADR-062

**Status:** Accepted — dibina + API contract verified live + MERGED/deployed (2026-08-27, PR #59 `8d9342a`, `OPENAI_TRANSCRIBE_API_KEY` di Vercel + Forge; 975/975 backend test, `tsc`/lint/`next build` clean; lihat `docs/progress.md` follow-up #58). **Wire contract disahkan dengan panggilan `curl` sebenar ke OpenAI** (klip rojak BM+English 18s, suara `say` Amira ms_MY): (a) model `gpt-transcribe` sah; (b) `languages[]` multipart berulang **diterima** (`-F "languages[]=ms" -F "languages[]=en"`) — respons echo `"languages":[{"code":"ms"}]`; (c) respons `json` bawa `usage.seconds` (`{"type":"duration","seconds":19}`) — path logging jalan; (d) **webm/opus** (format `MediaRecorder` browser) diterima; (e) auto-detect (tanpa hint) jalan; (f) rojak code-switch bersih (kekal "explain"/"Basically"/"coverage"/"cash value"/"withdraw" English, selebihnya BM). Backend `OpenAiTranscriptionService::transcribeLongRecording()` disahkan end-to-end via tinker (org 1, ffmpeg chunk+transcode → panggilan → `LlmUsageLog` `provider=openai model=gpt-transcribe purpose=transcription_long audio_seconds=19`). Short-path `transcription.ts` disahkan by construction (request identik dengan curl yang lulus) + `tsc`/lint/build — tiada live mic-button test (perlu audio sebenar dalam browser). **BELUM dibuat: A/B accuracy lawan whisper pada rakaman agent SEBENAR** (bukan TTS) untuk loghat/slow — QA founder lepas deploy. Keputusan di bawah tidak berubah.

### Konteks

Founder lapor transkripsi DeepInfra whisper (`whisper-large-v3` long-path per ADR-062, `whisper-large-v3-turbo` short-path per ADR-042) tidak tepat untuk **loghat Bahasa Melayu**, rojak (code-switch BM+English), dan pertuturan slow/teragak-agak. Ini bukan isu tuning — whisper (mana-mana varian) lemah pada tiga ini secara asasnya, dan `progress.md` follow-up (2026-08-19, line 108) sudah merekod satu simptom berkaitan: voice-to-text kadang **menterjemah** BM ke English dan bukan mentranskripsi (whisper `task` default, hint bahasa cuma dihantar bila tepat satu bahasa enable per ADR-040 #14).

Kajian model STT semasa (2026-08, WebSearch + docs OpenAI): OpenAI `gpt-transcribe` (model STT disyorkan OpenAI sejak 2026-07-28) — word error rate lebih baik dari whisper, dan **menerima senarai bahasa** (`languages`, jamak — bukan `language` tunggal whisper) untuk "expected input languages", primitif yang betul untuk rakaman rojak. Endpoint `/v1/audio/transcriptions` standard OpenAI (multipart), bukan REST custom DeepInfra. Founder pilih: **tukar terus kedua-dua path, utamakan quality atas kos, simpan DeepInfra sebagai fallback**. Ditanya sama ada perlu gril — tidak: keputusan boleh dipatah balik (DeepInfra kekal), bukan seni bina baharu (corak sama ADR-042 swap Groq→DeepInfra), tiada trade-off terbuka setelah founder tetapkan keutamaan.

Alternatif dipertimbang & ditolak (direkod supaya tak diulang tanya):
- **`gpt-4o-transcribe-diarize`** — accuracy sama + pisah speaker automatik (agent vs prospect, berguna untuk analisis sales call), TETAPI tiada `prompt`/keyword steering dan ada tarikh retirement 2027-04-16. Founder pilih `gpt-transcribe` biasa dua-dua path; diarization jadi follow-up berasingan kalau nak.
- **Mesolitica Malaysian Whisper** (`malaysian-distil-whisper-large-v3`) — purpose-built BM+loghat+Manglish, paling tepat linguistik, TETAPI DeepInfra tak host — perlu HuggingFace Inference Endpoint / Replicate / GPU sendiri. Effort infra tinggi, ditangguh.
- **ElevenLabs Scribe v2** — accuracy terbaik 99 bahasa + diarization 32 speaker, TETAPI provider ketiga baharu (founder dah tetapkan prinsip "kurangkan bilangan provider" sejak ADR-027). Kekal sebagai calon kalau `gpt-transcribe` tak cukup baik dalam QA.

### Decision

1. **Kedua-dua path tukar ke OpenAI `gpt-transcribe`.** Long-path: `OpenAiTranscriptionService` baharu (menggantikan `DeepInfraTranscriptionService` sebagai kelas yang `TranscribeRecordingAnalysis::handle()` inject). Short-path: `frontend/src/lib/ai/transcription.ts` ditulis semula — endpoint OpenAI, tiada SDK (fetch biasa, sama alasan "satu endpoint tak perlu package"). Supersede ADR-042 #1 (short-path model) + ADR-062 (long-path model) — kedua-duanya untuk **pilihan provider/model sahaja**, reka bentuk feature ADR-040 kekal.

2. **DeepInfra kekal sebagai fallback dorman bertulis — TIDAK dibuang.** `DeepInfraTranscriptionService.php` kekal utuh + diuji (`DeepInfraTranscriptionServiceTest` kekal hijau) — revert long-path = tukar satu type-hint dalam `handle()`. Short-path revert = `git revert` fail `transcription.ts`. `DEEPINFRA_API_KEY`, `byok_deepinfra_api_key_encrypted`, `services.deepinfra`, `credentials.deepinfra_api_key`, entri `llm-rates` whisper — semua kekal. Founder eksplisit: "mungkin kita akan perlu guna nanti."

3. **Hint bahasa: hantar SEMUA bahasa yang org enable, bukan hanya bila tepat satu.** `gpt-transcribe` ambil senarai (`languages[]` multipart berulang) — hantar setiap kod dalam `enabled_languages` (1 atau 2 hari ini), hantar kosong bila tiada dikonfigur → auto-detect. **Supersede ADR-040 #14 / ADR-062 #2** ("hint hanya bila tepat satu enable") untuk kedua-dua path transcription — sebab rule lama itu wujud kerana whisper `language` tunggal; kekangan tu hilang. Ini juga menutup isu "menterjemah bukan transkripsi" (line 108): `gpt-transcribe` tiada mod translate langsung (endpoint translation hanya `whisper-1`).

4. **Kunci OpenAI berasingan untuk transcription — `OPENAI_TRANSCRIBE_API_KEY`** (backend `.env` + frontend `.env.local`). Platform mode guna kunci ini; berasingan dari `OPENAI_API_KEY` (embeddings) dan `OPENAI_ROLEPLAY_API_KEY` semata untuk isolasi cost-tracking dashboard OpenAI — alasan sama ADR-027's split, akaun boleh sama. **BYOK mode**: org guna satu-satunya `byok_openai_api_key_encrypted` (embeddings + roleplay + kini transcription) — ADR-035 #1's "satu kunci OpenAI per org". `resolveKey()` long-path + `credentials.openai_api_key` short-path sudah pulang kolum ini; tiada perubahan plumbing BYOK, tiada migration.

5. **Long-path chunk kini di-transcode ke MP3 mono 96 kbps semasa segment** (dulu `-c copy`). OpenAI ada limit keras **25 MB/request** pada `/v1/audio/transcriptions` (DeepInfra tiada) — chunk 10-minit mono 96 kbps ≈ 7 MB tanpa kira codec/bitrate/channel fail sumber. Whisper-family downmix ke 16 kHz mono dalaman, jadi tiada kos accuracy. `Process::timeout` 900→1200 untuk ruang encode. Short-path: `MAX_SHORT_CLIP_BYTES` kekal 20 MB (di bawah 25 MB, klip 3-minit jauh lebih kecil), tiada transcode client-side (webm dari `MediaRecorder` diterima OpenAI).

6. **Kos naik, sengaja diterima.** `llm-rates.duration_models`: `gpt-transcribe` $0.0045/min — ~10x `whisper-large-v3` ($0.00045), ~22x turbo ($0.0002). Absolute masih kecil: rakaman 90-minit ~$0.41 (dulu ~$0.04); nota suara pendek negligible. Founder: "harga pun kita tolak tepi dulu, saya nak lebihkan quality." Entri whisper kekal dalam `llm-rates` sebagai kadar fallback dorman.

7. **Usage logging**: `provider='openai'`, `model='gpt-transcribe'`, `purpose` kekal (`transcription_long`/`transcription_short`). Tempoh audio dibaca dari `usage.seconds` respons OpenAI (respons duration-billed); kalau respons token-billed (tiada `seconds`), row diskip — bukan diteka. Fail-open kekal (logging tak pernah patahkan transkripsi yang dah jadi). Tiada perubahan CHECK constraint (`provider` string bebas; `transcription_*` sudah dalam enum `purpose`).

### Rationale

- #1: `gpt-transcribe` bukan trade-off berbanding whisper untuk kes kita — WER lebih baik DAN primitif senarai-bahasa yang betul untuk rojak. Endpoint standard OpenAI bermakna kod lebih ringkas dari REST custom DeepInfra, bukan lebih kompleks.
- #2: swap provider dalam repo ini dah gagal sekali arah sebelum ni (Groq PAYG diblok selepas ADR-040 #2) — simpan laluan balik yang teruji, bukan padam. Kos simpanan = sifar (kelas dorman + kolom sedia ada).
- #3: rule "hint bila tepat satu" adalah artifact whisper, bukan prinsip. `gpt-transcribe` direka untuk multi-bahasa; hantar semua yang org enable ialah pemetaan paling terus kepada "expected input languages", dan ia matlamat utama swap ni.
- #4: ikut split cost-tracking ADR-027 dengan tepat — transcription jadi baris ketiga OpenAI di sebelah embeddings + roleplay, patut boleh diasingkan pada dashboard.
- #5: 25 MB ialah kekangan konkrit OpenAI yang DeepInfra tiada — transcode-semasa-segment ialah tebusan paling mudah dan tak menyentuh accuracy (whisper 16 kHz mono dalaman).
- #6: konsisten arahan founder sesi ni (quality > kos) dan `project_client_pricing_feedback` (founder sensitif harga, jadi delta direkod terang walaupun absolute kecil).

### Consequence

- **Backend**: `app/Services/OpenAiTranscriptionService.php` baharu; `TranscribeRecordingAnalysis` inject kelas baharu + docblock; `config/services.php` `openai.transcribe_key`; `config/llm-rates.php` entri `gpt-transcribe`; `LlmUsageLogController` docblock; `.env`/`.env.example` `OPENAI_TRANSCRIBE_API_KEY`. `DeepInfraTranscriptionService.php` docblock tanda DORMANT (kod tak berubah).
- **Frontend**: `src/lib/ai/transcription.ts` ditulis semula (OpenAI, `languages[]`, `credentials.openai_api_key ?? process.env.OPENAI_TRANSCRIBE_API_KEY`); `.env.local`/`.env.local.example` `OPENAI_TRANSCRIBE_API_KEY`. Tiada perubahan `getLlmCredentials`/`LlmCredentialsController` (`openai_api_key` sudah dipulangkan).
- **Tests**: `tests/Feature/OpenAiTranscriptionServiceTest.php` baharu (8 test — endpoint/model, `languages[]` per bahasa enable, `resolveLanguages`, usage dari `usage.seconds`, skip bila token-billed / tiada org, BYOK key). `DeepInfraTranscriptionServiceTest` kekal (fallback dorman terus hijau). 975/975 backend.
- **Deploy**: `OPENAI_TRANSCRIBE_API_KEY` kena ditambah pada **kedua-dua** Forge (backend, long-path) DAN Vercel (frontend, short-path) sebelum feature berfungsi di production — pelajaran `progress.md` 2026-08-19 follow-up #26 (Vercel terlepas `DEEPINFRA_API_KEY` masa swap lepas): selepas swap provider, semak setiap deployment target. `docs/deploy-runbook.md` §4.2 kena dikemas kini.
- **API contract verified live (2026-08-27)** — lihat Status di atas: `curl` sebenar mengesahkan model, `languages[]` berulang, `usage.seconds`, input webm/opus, auto-detect, rojak code-switch; backend service disahkan end-to-end via tinker. **Masih belum: A/B accuracy lawan whisper pada rakaman agent SEBENAR** (bukan TTS) untuk loghat/slow — kalau `gpt-transcribe` tak cukup baik di situ, calon seterusnya Mesolitica (long-path) atau Scribe v2. `whisper-large-v3`/turbo masih boleh dibanding sebab DeepInfra kekal dorman.
- **ADR-040 kekal**: #1/#3/#5/#9/#10/#12/#16/#17 tak disentuh. ADR-042 #2-#7 (nota provider-comparison, amaran field `cost`) kekal sebagai rekod. ADR-062 #3 (timeout 600s) dikekalkan dalam `OpenAiTranscriptionService`; #4 (tiada preprocessing) kekal.

---

## ADR-085: Analyze a Recording — Multi-Stage Dialogue Structuring & Consultative Coaching Pipeline (supersedes ADR-040 #8 single-prompt analysis)

**Status:** Accepted — dibina + verified (2026-09-01, 975/975 backend test, `tsc`/lint/`next build` 58/58 clean; lihat `docs/progress.md` follow-up #63).

### Konteks

Ciri "Analyze a Recording" (ADR-040) bertujuan membantu ejen dan leader mengulang kaji rakaman perbualan jualan sebenar dengan pelanggan (45–60 minit). Namun, rakaman dunia sebenar mengandungi borak santai/kisah lama pelanggan (~60–70% perbualan), perbualan bercampur aduk, dan dialek tempatan. Pendekatan asal ADR-040 #8 (satu panggilan `generateObject` tunggal ke atas seluruh teks transkrip mentah) menghadapi dua isu kritikal:
1. **Tiada Pemisahan Dialog (*No Speaker Diarization*):** Transkrip OpenAI `gpt-transcribe` adalah blok teks bersambung tanpa label siapa yang bercakap. LLM kerap keliru membezakan ayat Ejen dan Klien.
2. **Konteks Cair / Terbeban (*Attention Dilution*):** Teks sepanjang 1 jam menyebabkan model terbeban dan hanya mengulas *keyword* rawak atau memberi nasihat umum yang kurang tepat.

Founder meminta penambahbaikan kualiti analisis (sasaran ketepatan >75%–85%) dengan reka bentuk UI yang moden, eksekutif, dan responsif pada peranti mudah alih (telefon/iPad).

### Decision

1. **Multi-Stage Processing Pipeline (GPT-4o)** menggantikan panggilan tunggal:
   - **Stage 1 (Pre-Pass): Dialogue Structuring & Context Profiling** — Menukar teks mentah kepada format dialog berlabel `[Ejen]` dan `[Klien]`, serta mengekstrak objek `client_profile` (Latar Belakang, Keperluan Utama, Bajet/Komitmen, Hasil Sesi) daripada borak santai pelanggan.
   - **Stage 2 (Coaching Deep-Pass): Consultative Sales Evaluation** — Menilai perbualan berstruktur mengikut 4 tiang teras jualan (`DEFAULT_SALES_METHODOLOGY`: Discovery, Presentation, Objection Handling, Closing), menghasilkan skor fasa (`pillar_scores`), rumusan eksekutif, dan 3–6 detik bimbingan jualan (`analysis_moments`).
2. **Format Kad Momen Berstruktur (Before ➔ After Context):**
   - Setiap momen merangkumi: `pillar`, `client_context` (pencetus klien), `quote` (ayat sebenar ejen), `score` (0-100), `issue` (kritikan metodologi), `suggestion` (strategi), `better_response_example` (skrip perbualan percakapan harian BM yang natural), dan `why` (rasional psikologi).
3. **Penyimpanan Transkrip Berstruktur:** Transkrip yang telah diperkemas dengan label `[Ejen]` dan `[Klien]` disimpan semula ke pangkalan data supaya ejen dapat membaca semula dialog yang kemas.
4. **Fallback Pintar Profil Klien:** Jika butiran umur/keluarga/bajet tidak dinyatakan dalam audio, sistem secara eksplisit menetapkan label *"Tidak dinyatakan dalam rakaman"* atau *"Anggaran"* untuk mengelakkan *hallucination*.
5. **Reka Bentuk UI Eksekutif & 100% Mobile Responsive:**
   - Kad Profil Prospek di bahagian atas.
   - Kad Skor Keseluruhan & 4 Bar Prestasi Fasa Jualan.
   - Kad Momen Interaktif lengkap dengan butang "Salin Skrip".
   - Transkrip berformat skrip dialog dengan penggayaan visual berbeza untuk Ejen vs Klien.

### Rationale

- Pemisahan 2 peringkat menyelesaikan punca utama kekeliruan LLM: dengan melabel siapa bercakap terlebih dahulu, analisis bimbingan hanya menilai tindakan Ejen.
- Menyaring borak santai menjadi *Client Profile* memberikan nilai tambah besar kepada leader/ejen untuk memahami prospek dalam 10 saat tanpa perlu mendengar audio 1 jam.
- Skrip cadangan perkataan-demi-perkataan (*verbatim script*) memberi panduan konkrit yang boleh terus diamalkan ejen.

### Consequence

- **Backend**: `RecordingAnalysisController::storeAnalysis()` dikemas kini untuk menerima `transcript` berstruktur serta metadata `pillar` dan `client_context`. Tiada migration DB diperlukan (`analysis_moments` JSON & `transcript` TEXT sedia ada).
- **Frontend**: `recordingAnalysis.ts` direka bentuk semula dengan multi-stage pipeline. `api/rest.ts` menampung jenis data baharu. `RecordingAnalysisDetailClient.tsx` dinaik taraf kepada UI eksekutif responsif.
- **Tests**: 975/975 backend test lulus, `tsc --noEmit`, ESLint, dan `npm run build` (58/58 route) bersih.

---

## ADR-086: Integration of ElevenLabs Scribe v2 for Recording Analysis & Live Balance Provider (supersedes ADR-084 for long-recording transcription)

**Status:** Accepted — dibina + verified (2026-09-01, 981/981 backend tests passing, `tsc`/ESLint/`npm run build` 58/58 clean; lihat `docs/progress.md` follow-up #64).

### Konteks

Dalam ADR-084, OpenAI `gpt-transcribe` dipilih bagi menggantikan DeepInfra whisper. Walau bagaimanapun, `gpt-transcribe` memulangkan satu blok teks panjang tanpa membezakan penutur (*no speaker diarization*), menyebabkan peringkat analisis Stage 1 (ADR-085) perlu bergantung pada pemisahan ayat LLM. Selain itu, founder ingin memantau baki penggunaan penyedia transkripsi secara langsung di Platform Admin Console (*Live Balance Check*), sama seperti integrasi DeepSeek (ADR-069 #7).

Founder memilih untuk menggunakan **ElevenLabs Scribe v2** (`diarize=true`) untuk saluran rakaman panjang (*Analyze a Recording*) dan menyambungkan semakan baki langsung akaun ElevenLabs.

### Decision

1. **Long-Path Transcription Tukar ke ElevenLabs Scribe v2:**
   - Menggunakan model `scribe_v2` melalui endpoint `POST https://api.elevenlabs.io/v1/speech-to-text`.
   - Parameter `diarize=true` dan `tag_audio_events=true` diaktifkan secara natif.
   - Respons `words` berlabel `speaker_id` disusun terus menjadi format dialog `[Ejen]` vs `[Klien]` di peringkat servis backend (`ElevenLabsTranscriptionService`), menghasilkan transkripsi berstruktur yang tepat sebelum disalurkan ke Stage 2 AI Coaching Evaluator.
2. **OpenAiTranscriptionService & DeepInfraTranscriptionService Kekal Sebagai Fallback Dorman:**
   - Kedua-dua servis lama kekal utuh dalam kod dan dilindungi oleh suite ujian unit masing-masing.
3. **Semakan Baki Langsung (*Live Balance Provider*):**
   - Menambah `ElevenLabsBalanceService` yang memanggil `GET https://api.elevenlabs.io/v1/user/subscription` dengan header `xi-api-key`.
   - Mengira baki kredit/karakter yang tinggal (`character_limit - character_count`) dan menyediakannya di endpoint `POST /api/platform/llm-balances/refresh-elevenlabs`.
   - Menambah kad **ElevenLabs** di halaman **Platform Admin ➔ Balance Provider** dengan butang **"Refresh Live"**.
4. **Isolasi Kunci Persekitaran:**
   - Kunci `ELEVENLABS_API_KEY` hanya diletakkan di fail `.env` backend (Forge) tanpa memerlukan konfigurasi di frontend Vercel kerana transkripsi rakaman panjang diproses sepenuhnya di Laravel Queue Worker.
5. **Kadar Kos & Logging:**
   - `config/llm-rates.php`: `scribe_v2` ditetapkan pada $0.00367/minit ($0.22/jam audio).
   - Penggunaan direkodkan ke `llm_usage_logs` dengan `provider='elevenlabs'`, `model='scribe_v2'`, `purpose='transcription_long'`.

### Rationale

- Scribe v2 memberikan ketepatan transkripsi tinggi merangkumi 90+ bahasa dengan pengesanan suara berasingan secara automatik (*native diarization*), menghapuskan tekaan penutur pada peringkat LLM.
- Kos operasi sangat kompetitif ($0.22/jam audio), di mana pelan langganan asas (Starter ~$5/bulan) mampu menampung lebih 20 jam rakaman audio sebulan.
- Ciri semakan baki langsung memudahkan pihak pentadbir platform menyemak baki kredit akaun tanpa perlu log masuk ke dashboard pihak ketiga secara manual.

### Consequence

- **Backend**: `app/Services/ElevenLabsTranscriptionService.php` & `app/Services/ElevenLabsBalanceService.php` baharu; `TranscribeRecordingAnalysis` inject servis baharu; `config/services.php` `elevenlabs.key`; `config/llm-rates.php` `scribe_v2`; `PlatformLlmBalanceController` mengendalikan penyedia `elevenlabs` dan refresh; `routes/api.php` route `refresh-elevenlabs`.
- **Frontend**: `lib/api/rest.ts` menambah `elevenlabs` ke `LlmBalanceProvider` dan `refreshElevenlabsBalance()`; `PlatformBalanceProviderManager.tsx` memaparkan kad ElevenLabs live dengan pemformatan kredit.
- **Tests**: `tests/Feature/ElevenLabsTranscriptionServiceTest.php` & `tests/Feature/ElevenLabsBalanceServiceTest.php` baharu; `PlatformLlmBalanceTest.php` dikemas kini. 981/981 ujian backend lulus.

---

## ADR-087: Web Search Fallback & Self-Learning Knowledge Ingestion Pipeline via OpenAI

**Status:** Accepted — locked via grilling session 2026-09-01.

### Konteks

Sebelum ADR ini, Knowledge Assistant chat (`/chat`, agent-facing) adalah sistem tertutup (*closed-system RAG*): apabila maklumat tiada dalam Knowledge Library agensi (`re-ranker insufficient` dan tiada chunk mirip), sistem hanya memulangkan jawapan penolakan (*"Maklumat belum ada dalam library"*) dan mencipta rekod `unanswered_questions` untuk Leader. Kelemahannya:
1. Ejen menghadapi "jalan buntu" (*dead-end*) untuk soalan fakta umum industri (contoh: pelepasan cukai LHDN terkini, dasar BNM/OPR, undang-undang pusaka am, berita ekonomi pasaran).
2. Leader perlu memasukkan semua maklumat ensiklopedia dunia secara manual ke dalam library agensi.

ADR-087 memperkenalkan **Web Search Fallback (Layer 2)** yang dipicu secara *opt-in* oleh ejen, dikuasakan oleh OpenAI Web Search, dan dihubungkan terus ke kitaran pembelajaran kendiri (*Self-Learning Knowledge Flywheel*) melalui modul `unanswered_questions`.

### Decision

1. **Trigger & UX Flow (Agent Opt-In):**
   - Apabila `/api/retrieve` + LLM re-ranker mengesahkan `insufficient` (dan disambiguation ADR-080 ditolak atau tiada pilihan), assistant memaparkan mesej penolakan standard berserta satu butang tindakan: **`[🌐 Cari di Web Luar]`**.
   - Carian web **hanya** dipanggil apabila ejen menekan butang tersebut secara eksplisit. Tiada auto-search tanpa izin ejen — menjimatkan kos API dan mendidik ejen sedar perbezaan sumber.
   - Jawapan carian web distrim dengan **Banner Amaran Berwarna Jingga/Kuning** (⚠️ *"Maklumat dijana dari carian web luar dan BUKAN polisi rasmi agensi. Sila sahkan dengan Leader sebelum berkongsi dengan pelanggan."*) berserta senarai pautan sumber rujukan (*citations*).

2. **Provider: OpenAI Responses Web Search (Akaun & Key Sedia Ada):**
   - Menggunakan OpenAI Responses API dengan `model: 'gpt-4o-mini'` (atau `gpt-4o`) dan `tools: [{ type: 'web_search_preview' }]` menggunakan `OPENAI_API_KEY` / `OPENAI_ROLEPLAY_API_KEY` sedia ada.
   - Tiada keperluan membuka akaun atau perkhidmatan pembekal pihak ketiga baharu (Tavily dsb).

3. **Query Sanitization & PDPA Compliance (Zero Data Leakage):**
   - Sebelum query dihantar ke OpenAI Web Search, satu langkah penapisan (*Query Sanitization*) dijalankan (menggunakan fungsi LLM query condensation ADR-082) untuk **membuang sebarang maklumat peribadi (PII)** seperti nama pelanggan, nombor IC, nombor telefon, atau butiran sulit prospek.
   - Hanya soalan fakta yang digeneralisasikan dihantar ke enjin carian.

4. **Self-Learning Knowledge Flywheel (Penyepaduan ke Unanswered Questions):**
   - Apabila carian web selesai dan jawapan diberikan kepada ejen, rekod `unanswered_questions` yang berkaitan dikemaskini dengan:
     - `web_search_query`: Teks query yang telah disanitasi.
     - `web_search_sources`: Senarai URL dan tajuk sumber rujukan (JSON).
     - `web_draft_answer`: Ringkasan jawapan web yang dijana.
   - **Tindakan Leader di Portal (`/leader/unanswered-questions/{id}`):**
     - Leader melihat soalan ejen bersama kad draf jawapan carian web yang siap sedia.
     - Form penyelesaian (Resolve) secara automatik dipra-isi (*pre-filled*) dengan tajuk dan kandungan draf web tersebut.
     - Leader hanya perlu menyemak, mengedit jika perlu, dan menekan butang **"Publish as Knowledge"** (1-klik).
     - Sebaik sahaja diterbitkan, kandungannya di-chunk dan di-embed ke dalam `pgvector` agensi. Soalan yang sama pada masa hadapan akan terus dijawab dari **Layer 1 (Library)** dengan kos carian sifar!

5. **Kiraan Kuota & Kos (2 Unit Quota Per Web Search):**
   - Mengikut prinsip ADR-080 #6: Turn asal (Library RAG) menggunakan 1 unit kuota mesej, dan tindakan ejen menekan butang `[Cari di Web Luar]` menggunakan **1 unit tambahan (Jumlah: 2 unit kuota)**.
   - Kos token direkodkan dalam `llm_usage_logs` di bawah `purpose='chat'`.

6. **Kawalan Agensi (Organization Settings Toggle):**
   - Field baharu `system_settings.enable_web_search_fallback` (boolean, default: `true`).
   - Leader yang mahukan persekitaran tertutup 100% (contoh: agensi dengan pematuhan sangat ketat) boleh mematikan fungsi ini di menu Settings.

### Rationale

- **Opt-in button** mengelakkan pembaziran kos API untuk soalan santai/tidak berkaitan, serta mendidik ejen supaya sentiasa peka bahawa jawapan tersebut bukan dari dokumen dalaman agensi.
- **OpenAI Web Search** menghapuskan beban menguruskan pelbagai akaun pembekal luar dan menyatukan bil di bawah OpenAI sedia ada.
- **Flywheel ke Unanswered Questions** mengubah beban kerja Leader daripada "menulis dokumen dari kosong" kepada "menyemak draf yang AI telah carikan", mempercepatkan pertumbuhan Knowledge Library agensi secara organik.

### Consequence

- **Database Migrations**:
  - `system_settings` menambah column `enable_web_search_fallback` (boolean, default true).
  - `messages.response_status` enum menambah nilai `web_search_answered`.
  - `messages` menambah column `web_search_sources` (json nullable).
  - `unanswered_questions` menambah column `web_search_query` (text nullable), `web_draft_answer` (text nullable), dan `web_search_sources` (json nullable).
- **Backend API**:
  - `SystemSettingController::show()` memulangkan `enable_web_search_fallback`.
  - `SettingsController::update()` membenarkan leader mengemaskini `enable_web_search_fallback`.
  - `MessageController::store()` & `update()` mengesahkan `web_search_answered` dan `web_search_sources`.
  - `MessageController::storeWebDraft()` / endpoint berkaitan mengemas kini `unanswered_questions` dengan draf web search.
  - `UnansweredQuestionController::show()` memulangkan maklumat draf web search.
- **Frontend (Next.js)**:
  - Modul `frontend/src/lib/chat/webSearch.ts` untuk menguruskan query sanitization & panggilan OpenAI Responses Web Search API.
  - `completion.ts` menyokong flag/payload `isWebSearch` atau endpoint khas `/llm/chat/web-search`.
  - `KnowledgeAssistantChat.tsx`: Butang `[🌐 Cari di Web Luar]` pada mesej `insufficient`, paparan jawapan web bersama disclaimer amaran dan pautan rujukan.
  - `UnansweredQuestionDetailClient.tsx` & `ResolveQuestionForm.tsx`: Paparan kad "Draf Jawapan Web" berserta butang pantas "Pra-isi ke Knowledge".

### Build Order

- **Slice 0 (Backend Schema & Settings):** 3 migrations (`system_settings.enable_web_search_fallback`, `messages.response_status` + `messages.web_search_sources`, `unanswered_questions` 3 column draf web) + Eloquent model fillable/casts + controller endpoints & unit tests.
- **Slice 1 (OpenAI Web Search Service & Sanitizer in Next.js):** Modul `frontend/src/lib/chat/webSearch.ts` (query sanitizer + OpenAI Responses API call dengan streaming/citation extraction + usage logging) + Route handler `/llm/chat/web-search`.
- **Slice 2 (Frontend Agent Chat UI):** Butang opt-in pada mesej insufficient, banner amaran, kad citations, dan handling status `web_search_answered`.
- **Slice 3 (Leader Review & Self-Learning UI):** Paparan draf web di `UnansweredQuestionDetailClient` + auto-prefill di `ResolveQuestionForm`.
- **Slice 4 (QA & Verification):** Test suite (981+ backend tests passing), `tsc --noEmit`, ESLint, `next build` clean, dan ujian pelayar sebenar.

---

## ADR-088: Smart AI-Assisted CSV Importer untuk Client Tracker — Normalisasi Semantik Zero-PII dan Dasar Soft-Validation bagi Medan Pilihan

**Status:** Accepted — dibina + verified (2026-09-04, full stack shipped, 987/987 backend tests, tsc/lint/build clean, feat/adr-088-smart-client-import).

### Konteks

Dalam ADR-083 (Client Tracker CSV import), agent dan leader boleh mengimport fail CSV. Namun dalam penggunaan sebenar, dua isu utama timbul:
1. **Lajur Pilihan (*Dropdown/Select*) Kosong/Tidak Terisi**: Header dalam spreadsheet ejen kerap menggunakan istilah yang tidak tepat padan dengan kamus alias tempatan (cth: `Kaedah`, `Cara Bayar`, `Status Sijil`, `Pelan`), menyebabkan lajur tersebut secara senyap menjadi `— Ignore —` dan tidak diimport. Selain itu, nilai cell enum seperti *"Direct Debit"*, *"Potongan Gaji"*, *"Autodebit"*, *"FPX"*, atau *"Biro"* tidak dapat dipadankan oleh regex sempit.
2. **Data Klien Ditolak Sepenuhnya (*Hard Row Rejection*)**: Jika satu medan pilihan gagal diparse (cth: format tarikh luar kebiasaan atau ejaan status `In-force`), baris itu diklasifikasikan sebagai `error` dan dibuang terus (*skipped*) oleh sistem, mengakibatkan rekod penting klien tercicir.

### Keputusan

1. **Dasar Soft-Validation bagi Medan Pilihan:**
   - Hanya `client_name` dan `date` adalah medan wajib untuk kewujudan rekod.
   - Kegagalan parsing pada sebarang medan pilihan (cth: `payment_method`, `due_date`, `school_name`, dsb.) **TIDAK lagi membuang keseluruhan baris klien**.
   - Nilai yang gagal diparse pada medan pilihan dinormalkan kepada `null` (data klien asas seperti Nama, IC, Telefon tetap disimpan), dengan amaran mesra dipaparkan di jadual pratonton. Baris hanya dikira sebagai `error` jika medan wajib (`client_name` atau `date`) ketiadaan data.

2. **Perluasan Kamus Sinonim Tempatan (Deterministik):**
   - Tambah istilah industri takaful & insurans Malaysia yang lazim ke dalam `src/lib/clientImport/fields.ts`:
     - `payment_method`: `direct debit`, `autodebit`, `potongan gaji`, `biro gaji`, `fpx`, `bank islam`, dsb.
     - `policy_status`: `berkuatkuasa`, `lulus`, `tamat`, `batal`, `ntu`, `in-force`, dsb.
     - `payment_status`: `sudah bayar`, `lunas`, `settle`, `unpaid`, `tunggak`, dsb.
     - `wasiat` / `retired`: simbol `/`, `✓`, `ada`, `tiada`, `x`.

3. **Saluran AI Semantic Normalizer (Fasa 1.5):**
   - Menggunakan DeepSeek (`completionModel()`) melalui route Next.js baharu `POST /llm/client-import-suggest`.
   - **Prinsip Zero-PII (Privasi PDPA & Jimat Kos):** AI **TIDAK** menerima data peribadi pelanggan (Nama, IC, No Telefon TIDAK dihantar). Sebaliknya, sistem hanya mengekstrak:
     - Senarai nama header lajur yang berstatus `— Ignore —` berserta 2-3 sampel nilai generik.
     - Senarai nilai-nilai unik bagi lajur enum/kategori (cth: `["BA", "Auto Debit", "CC", "Cash"]`).
   - LLM memulangkan struktur JSON:
     - `header_mappings`: Cadangan padanan lajur unmapped kepada field sistem yang sah.
     - `value_mappings`: Kamus terjemahan nilai unik kepada nilai enum sistem yang sah (cth: `"BA"` ➔ `"biro_angkasa"`).
   - Penggunaan token direkodkan melalui `recordLlmUsage` di bawah `purpose='client_import'` (atau folded into generic/chat jika purpose terhad).

4. **Integrasi UX/UI Pintar di `ClientImportModal.tsx`:**
   - **Smart Auto-Scan**: Sebaik sahaja fail CSV dimuat naik, sistem menjalankan regex match tempatan. Jika terdapat lajur unmapped atau nilai tidak standard, modal secara automatik (atau dengan indikator jelas) menjalankan AI normalizer di latar belakang.
   - **Visual Feedback**: Memaparkan lencana status bantuan AI (contoh: *"✨ AI memadankan 2 lajur & 12 nilai secara automatik"*) dengan pilihan untuk pengguna mengubah pemetaan secara manual.

### Rationale

- **Soft validation** memastikan data perniagaan klien tidak hilang semata-mata kerana format sampingan yang tidak lengkap.
- **Zero-PII architecture** mematuhi undang-undang privasi (PDPA) dan mengurangkan kos token kepada paras minimum (<200 tokens per import) dengan latensi yang sangat pantas (<1-2 saat).
- **Pendekatan hibrid (Deterministik + AI)** mengekalkan kelajuan pemprosesan regex tempatan untuk 90% kes biasa, dan hanya menggunakan AI untuk kes-kes istilah variasi tinggi.

### Consequence

- Fail lib baharu: `frontend/src/lib/ai/clientImportNormalizer.ts`.
- Route baharu: `frontend/src/app/llm/client-import-suggest/route.ts`.
- Penambahbaikan `frontend/src/lib/clientImport/fields.ts` (kamus sinonim diperluaskan) dan `frontend/src/lib/clientImport/classify.ts` (soft-validation logic).
- Pengemaskinian `frontend/src/components/client-tracker/ClientImportModal.tsx` untuk integrasi fasa normalisasi AI dan paparan pratonton yang lebih fleksibel.
- Tiada sebarang perubahan skema pangkalan data atau migration Laravel diperlukan — struktur jadual `client_records` dan endpoint `POST /api/client-records/import` sedia ada kekal serasi sepenuhnya.

### Build Order

1. **Slice 1 (Deterministik & Soft Validation):** Perluaskan kamus sinonim di `fields.ts` dan ubah `classify.ts` supaya kegagalan medan pilihan tidak membatalkan baris (soft validation).
2. **Slice 2 (AI Semantic Normalizer Backend Service):** Bina `clientImportNormalizer.ts` dan route handler Next.js `/llm/client-import-suggest` dengan Zod schema + DeepSeek.
3. **Slice 3 (UI Integration):** Sambungkan Fasa 1.5 ke dalam `ClientImportModal.tsx` bersama visual indicator AI.
4. **Slice 4 (Verification & Testing):** Uji pelbagai sampel CSV (header pelik, format rojak, enum variasi), sahkan tiada ralat TypeScript (`tsc`), linting bersih, dan suite ujian backend kekal 987/987 hijau.

---

## ADR-089: Humanized Sales Role-play Ecosystem — AI Scenario Enhancement, Pembumian Sosioekonomi Guru Malaysia, Dialog Dinamik Anti-Broken-Record, dan Laporan Bimbingan Berkalibrasi

**Status:** Accepted — persetujuan reka bentuk dicapai 2026-09-04 selepas analisis ujian pengeluaran sebenar (*real production transcript review*).

### Konteks

Ujian sebenar terhadap ciri Sales Role-play (Full Scenario) mendedahkan beberapa batasan ketara dalam pengalaman pengguna:
1. **AI Pelanggan Menjadi "Broken Record" (Lingkaran Statik):** Dalam ujian sebenar bertema *Bantahan: Premium Terlalu Mahal (Hard)*, AI pelanggan mengulangi frasa yang sama secara robotik (*"Saya faham... tapi kena bincang dengan suami dulu... bajet keutamaan kami"*) pada setiap pusingan, walaupun ejen telah mengemukakan pelbagai hujah (musibah anak, kematian kedua ibu bapa, desakan IC). AI gagal memandu perbualan atau bertindak balas secara natural terhadap taktik ejen.
2. **Sekatan Maklumat Luar Terlalu Ketat:** Arahan prompt asal (*"Never invent specific facts..."*) disalah erti oleh model sehingga ia takut untuk membawa butiran peribadi realistik (gaji, pekerjaan, anak sekolah, pinjaman). Akibatnya, AI tidak berani mereka latar belakang peribadi yang hidup.
3. **Kekangan Ejen Mengarang *Situation Brief*:** Pada modal *Add Scenario*, ejen/leader lazimnya hanya menaip 1-2 baris draf ringkas. Kerana *input* brief terlalu pendek dan beku, *output* watak AI menjadi sempit dan kaku.
4. **Pasaran Teras Takaful di Malaysia (Penjawat Awam / Guru):** Guru sekolah merupakan segmen prospek terbesar yang mempunyai ekosistem kewangan tersendiri:
   - Had potongan 60% slip gaji (Pekeliling JPA/Biro ANGKASA).
   - Pinjaman peribadi Koperasi (Koperasi Guru, Bank Rakyat) & pembiayaan perumahan LPPSA.
   - Kemudahan perubatan Surat Jaminan kerajaan (GL, Perintah Am Bab F, Wad Kelas 1) yang mencetuskan bantahan *"Buat apa bazir kad perubatan swasta?"*.
   - Skim Pencen & Pencen Terbitan JPA untuk waris jika meninggal dunia.
   - Keharmonian rumah tangga & tradisi keputusan kewangan bersama suami.
5. **Laporan Bimbingan (*Coaching Report*) Terlalu Umum:** Laporan pasca-sesi cenderung menghasilkan poin klise buku teks tanpa memetik ayat sebenar ejen, contoh ayat pembetulan berbunyi formal/kaku seperti surat rasmi, dan kurang mencerminkan teguran seorang *Agency Leader* yang berpengalaman.

### Keputusan

1. **Ciri "✨ Kembangkan dengan AI" pada Modal Add/Edit Scenario:**
   - Tambah butang pembantu AI bersebelahan label `Situation Brief` dalam `RoleplayScenariosManager.tsx`.
   - Menggunakan DeepSeek (`completionModel()`) melalui laluan API baharu `POST /llm/roleplay-scenario-suggest`.
   - Mengambil input tajuk, jenis latihan, produk, personaliti, dan draf ringkas, lalu mengembangkan senario yang kaya dengan profil demografi, pekerjaan, situasi keluarga, punca keraguan, dan kriteria yang diperlukan untuk meyakinkan mereka.

2. **Dua Sempadan Maklumat yang Jelas (*Dual-Boundary Grounding*):**
   - **Konteks Realiti Hidup Pelanggan (Bebas 100%):** Model diberikan kebebasan penuh untuk mensimulasikan realiti kehidupan masyarakat Malaysia — potongan gaji Angkasa/koperasi, belanja persekolahan anak, tanggapan terhadap GL kerajaan/pencen, dan keraguan lazim terhadap syarikat insurans.
   - **Fakta Rasmi Produk (Terkawal RAG):** Model kekal dilarang mereka-reka syarat kontrak produk rasmi syarikat yang ejen jual. Sebagai pelanggan, AI bersikap seperti pengguna biasa yang bertanya dan meragui kesesuaian produk, bukan mendakwa terma polisi secara palsu.

3. **Dialog Dinamik Anti-Broken-Record & Reaksi Terhadap Gaya Ejen:**
   - Model dilarang keras mengulangi bantahan atau ayat yang sama setiap pusingan.
   - Model memajukan perbualan: Jika ejen menyoal secara berhemah (*consultative*), pelanggan membuka sedikit maklumat bajet/keluarga. Jika ejen menggunakan taktik menakut-nakutkan kematian atau mendesak meminta IC secara tergesa-gesa, pelanggan bertindak balas secara defensif atau menegur tekanan tersebut secara natural.
   - Pada tahap kesukaran `Hard`, pelanggan kekal skeptikal dengan mengemukakan sudut kebimbangan yang *berbeza* (cth: GL kerajaan, simpanan kecemasan, pandangan suami), bukan mengulang skrip yang sama.

4. **Laporan Bimbingan Berkalibrasi (Persona Leader Coach):**
   - AI menilai sebagai **Takaful Agency Leader Coach** yang tajam, mendidik, dan empati.
   - **Wajibkan Petikan Dialog Sebenar:** Poin kekuatan dan kelemahan mesti memetik kata-kata atau pusingan sebenar ejen dalam transkrip.
   - **Skrip Percakapan Melayu Sebenar (`better_response_example`):** Contoh ayat pembetulan mesti ditulis dalam bahasa percakapan harian yang lancar dan natural, sedia untuk diujarkan kepada prospek.
   - **Skor Berjustifikasi:** Skor mencerminkan pematuhan terhadap metodologi jualan konsultatif (`DEFAULT_SALES_METHODOLOGY`).

### Rationale

- Ejen memerlukan latihan yang mencerminkan bantahan sebenar di lapangan (seperti guru sekolah yang risau potongan gaji Angkasa dan bergantung pada GL kerajaan).
- Menghapuskan perangkap *broken record* menjadikan sesi roleplay interaktif, mencabar, dan bernilai tinggi untuk membina keyakinan ejen.
- Menjimatkan masa ejen dan leader dalam mencipta senario melalui bantuan satu klik AI.
- Laporan bimbingan yang memetik dialog sebenar memberikan maklum balas yang jauh lebih berkesan berbanding nasihat generik.

### Consequence

- Fail servis baharu: `frontend/src/lib/ai/scenarioSuggest.ts`.
- Laluan API baharu: `frontend/src/app/llm/roleplay-scenario-suggest/route.ts`.
- Kemas kini komponen `frontend/src/components/roleplay-scenarios/RoleplayScenariosManager.tsx` (butang AI Enhance).
- Penalaan menyeluruh system prompt dalam `frontend/src/lib/roleplay/completion.ts` (watak pelanggan, biografi guru/penjawat awam, anti-broken-record, sempadan maklumat luar).
- Penalaan prompt laporan bimbingan dalam `frontend/src/lib/roleplay/coaching.ts` (petikan transkrip, skrip percakapan natural).
- Tiada sebarang perubahan skema pangkalan data atau migration Laravel diperlukan — struktur jadual `roleplay_scenarios`, `roleplay_sessions`, dan `roleplay_messages` sedia ada dikekalkan 100%.

### Build Order

1. **Slice 1 (AI Scenario Suggestion Service & API):** Cipta `scenarioSuggest.ts` dan route `POST /llm/roleplay-scenario-suggest` menggunakan DeepSeek.
2. **Slice 2 (UI Integration di Modal Add Scenario):** Tambah butang `✨ Kembangkan dengan AI` pada textarea `Situation Brief` di `RoleplayScenariosManager.tsx`.
3. **Slice 3 (Humanized Turn Prompt Tuning):** Tala `completion.ts` dengan biografi sosioekonomi guru/penjawat awam, hak guna maklumat luar, dan peraturan dialog dinamik anti-broken-record.
4. **Slice 4 (Coaching Report Prompt Tuning):** Tala `coaching.ts` dengan Leader Coach persona, kewajipan petikan dialog sebenar, dan contoh skrip percakapan Melayu natural.
5. **Slice 5 (Verification & QA):** Sahkan ketiadaan ralat TypeScript, linting bersih, suite ujian backend 987/987 hijau, dan semak kefungsian penuh di persekitaran tempatan.

---

## ADR-090: Smart Document Ingestion Pipeline — OpenAI Vision OCR Fallback, AI Multi-Topic Splitting, Quotation PII Sanitization, & Financial Table Structuring (supersedes ADR-022 #2 and expands ADR-022 #3)

**Status:** Accepted — dibina + verified (2026-09-11, 5/5 slices, lihat `docs/progress.md`). Dikunci melalui sesi grilling 2026-09-10 (rekod keputusan penuh di bawah).

### Konteks

Dalam ADR-022 (Phase 3), saluran Document Ingestion direka bentuk dengan dua kekangan awal:
1. **Penolakan Keras PDF Imej / Scanned (ADR-022 #2):** Sistem hanya menggunakan parser teks percuma `smalot/pdfparser`. Sekiranya PDF berasaskan imej, imbasan telefon, atau *flattened screenshot*, sistem menolaknya secara mutlak (`Couldn't find any extractable text...`) tanpa sebarang OCR.
2. **Satu Dokumen = Tepat Satu Draf (ADR-022 #3):** Sistem mengandaikan setiap fail muat naik hanya menghasilkan satu `knowledge_items` row. Dalam operasi agensi sebenar (khususnya industri takaful/insurans), dokumen produk seperti *Benefit Illustration & Product Disclosure Sheet* lazimnya tebal (15–30 muka surat) dan merangkumi pelbagai topik bebas (PDS, Terma Pengecualian Polisi, Jadual Caruman, dan berbilang *Fund Fact Sheets*). Memaksa dokumen tebal menjadi satu Knowledge Item mencetuskan risiko ralat HTTP 502 / `NoObjectGeneratedError` di Next.js, melebihi siling aksara RAG (2,000 huruf), dan merosakkan ketepatan carian semantik ejen.
3. **Pencemaran Data Sebutharga Individu (PII):** Dokumen sebutharga rasmi membawa nama prospek tertentu, umur penama, nombor sebutharga, dan caruman khusus (contoh: *Mohd Fauzi, Umur 55, RM5,540/tahun*). Jika diekstrak tanpa tapisan, data ini mencemari Knowledge Library dan menyebabkan AI tersilap anggap caruman individu tersebut adalah harga tetap produk bagi semua pelanggan.
4. **Jadual Kewangan Berselerak:** Ekstraksi teks aliran mentah menukarkan matriks jadual kewangan (caj wakalah, tabarru', nilai tunai mengikut tahun) menjadi jujukan nombor tanpa hubungan lajur-baris.

### Keputusan

1. **Tier 1.5: OpenAI Vision OCR Fallback Pintar (Supersedes ADR-022 #2):**
   - **Mekanisme Hibrid:** Parser PHP tempatan (`smalot/pdfparser`) kekal berjalan dahulu pada kos sifar. Sekiranya parser mengesan teks kosong (`$text === null` kerana PDF berasaskan imej/imbasan), sistem tidak terus gagal, sebaliknya mengaktifkan *fallback* OCR automatik.
   - **Enjin OCR:** Menggunakan OpenAI Vision (`gpt-4o-mini`) bersama modul `imagick` PHP untuk menukar muka surat PDF menjadi teks berstruktur penuh.
   - **Had Siling Keselamatan (Guardrail):** Maksimum **30 muka surat terawal** bagi setiap fail PDF bergambar bagi mengelakkan lonjakan kos luar jangka jika pengguna memuat naik dokumen bersaiz buku (Q7).

2. **AI Multi-Topic Splitting (Memperluaskan ADR-022 #3):**
   - AI di Next.js (`suggestAndEnrichDraft`) menilai struktur dokumen. Sekiranya dokumen mengandungi beberapa topik yang jelas berasingan (contoh: PDS Manfaat Utama vs Syarat Polisi & Pengecualian vs Pilihan Dana Pelaburan), AI mencadangkan **2 hingga 4 draf Knowledge Items berfokus** yang kesemuanya dipautkan di bawah `product_id` yang sama (Q2, Q6).
   - **Integriti & Keselamatan Fallback:** Draf #1 memperkayakan (*enrich*) rekod draf asal yang dicipta oleh Tier 1. Draf tambahan (#2 hingga #N) dicipta sebagai rekod baharu dengan `source_document_id` yang sama. Sekiranya AI tergendala, Draf #1 teks mentah tetap terpelihara tanpa sebarang keciciran data (Q8).
   - **Aliran Semakan Leader (UX Flow):** Pada jadual Dokumen (`/leader/documents`), butang tindakan memaparkan **`Review N drafts ➔`** yang membawa Leader terus ke paparan senarai Knowledge Library yang ditapis mengikut dokumen tersebut (`/leader/knowledge-library?source_document_id=X`) untuk disemak dan diterbitkan satu demi satu (Q5).

3. **Penapisan Semantik Data Sebutharga Individu & PII (Quotation Sanitizer):**
   - Prompt AI enrichment diwajibkan menapis dan membuang sebarang nama individu pelanggan, nombor kad pengenalan, dan nombor sebutharga (*Zero-PII*).
   - Angka caruman khusus individu ditukarkan kepada format: *"Contoh sebutharga ilustrasi"* berserta pencarian caruman minimum am pelan (cth: RM1,200/tahun atau RM100/bulan) bagi mengelakkan salah faham ejen (Q3).

4. **Penstrukturan Semula Jadual Kewangan ke Markdown Table:**
   - AI diwajibkan menukarkan semua jadual matriks kewangan (jadual caruman, peratusan caj wakalah, unjuran nilai tunai) ke dalam format **Markdown Table** (`| Tahun | Umur | Caruman | Caj |`) agar hubungan lajur dan baris kekal utuh untuk pemahaman semantik dan carian `pgvector` (Q4).

5. **Ketahanan Token & Had Output:**
   - Parameter `maxOutputTokens: 16000` ditetapkan secara eksplisit pada panggilan model `generateObject` di Next.js bagi menampung output JSON berbilang draf tanpa risiko terpotong (*truncation failure*).

### Rationale

- **Pendekatan hibrid OCR** memastikan 90% fail berteks biasa kekal percuma dan pantas, manakala 10% fail imbasan diproses dengan lancar oleh OpenAI Vision tanpa memerlukan perisian OCR luaran yang berat (Tesseract dsb).
- **Multi-topic splitting** memastikan perpustakaan agensi kekal modular mengikut saiz chunk RAG yang ideal (<2,000 aksara per item), menghapuskan kekeliruan antara manfaat asas dan dana pelaburan.
- **Sanitasi PII** mematuhi undang-undang privasi PDPA dan menghapuskan risiko halusinasi harga caruman.
- **Pautan terus ke Knowledge Library yang ditapis** mengitar semula komponen senarai sedia ada tanpa perlu membina antaramuka modal semakan yang rumit dan berat.

### Consequence

- **Backend (Laravel)**:
  - Servis baharu `OpenAiVisionOcrService` (menggunakan `imagick` dan OpenAI Chat Completions Vision API).
  - Kemas kini `ExtractSourceDocumentText` untuk memanggil OCR fallback apabila ekstraksi teks tempatan menghasilkan rentetan kosong.
  - Relasi `SourceDocument::knowledgeItems()` diubah kepada `hasMany(KnowledgeItem::class)`.
  - Pengekalan `SourceDocument::knowledgeItem()` (tunggal/pertama) untuk keserasian ke belakang (*backward compatibility*).
  - `KnowledgeItemController::index()` menyokong penapis `source_document_id`.
- **Frontend (Next.js)**:
  - Kemas kini `frontend/src/lib/ai/ingestionSuggestion.ts`: Skema Zod diperluaskan kepada `items: z.array(itemSchema)`, arahan penyingkiran PII sebutharga, penstrukturan jadual markdown, dan penetapan `maxOutputTokens: 16000`.
  - Kemas kini `frontend/src/components/leader/source-documents/SourceDocumentsManager.tsx`: Butang tindakan memaparkan `Review draft` (jika 1 item) atau `Review N drafts ➔` (jika > 1 item) dengan pautan terus ke Knowledge Library yang ditapis.
- **Pangkalan Data**:
  - Tiada perubahan skema / migration diperlukan kerana jadual `knowledge_items` sudah pun mempunyai kolum `source_document_id` (nullable foreign key tanpa sekatan unik).

### Build Order

1. **Slice 1 (AI Ingestion Schema & Multi-Item Generation):** Kemas kini `ingestionSuggestion.ts` dengan skema berbilang item, arahan sanitasi sebutharga, markdown table, dan `maxOutputTokens: 16000`.
2. **Slice 2 (Backend Multi-Item Handling & Filter):** Tambah relasi `hasMany` pada `SourceDocument.php`, sokongan penapis `source_document_id` pada `KnowledgeItemController::index()`, dan endpoint penciptaan item tambahan.
3. **Slice 3 (Laravel OpenAI Vision OCR Fallback Service):** Cipta `OpenAiVisionOcrService` menggunakan `imagick` + OpenAI Vision, dan sambungkan sebagai fallback dalam `ExtractSourceDocumentText.php`.
4. **Slice 4 (Frontend UI Review Links):** Kemas kini `SourceDocumentsManager.tsx` untuk memaparkan pautan `Review N drafts ➔` ke `/leader/knowledge-library?source_document_id=X`.
5. **Slice 5 (Verification & QA):** Ujian unit backend, ujian integrasi, semakan `tsc --noEmit`, dan ujian sebenar ke atas fail PDF 24 muka surat dan PDF imej 3 muka surat.

---

## ADR-091: Recording lifecycle ownership, idempotent confirmation and conservative recovery

**Status:** Accepted for local implementation (2026-10-23, owner approved Recording Reliability scope and maintainable/reliable/scalable design); build/verification/release stages live in `progress.md`. No production activation, paid requests or legacy replay is authorized.

### Context

The October 23 focused audit reproduced overlapping transcription, duplicate confirmation of one upload and two accepted analysis claims from stale model snapshots. Analysis preparation/save failures also have unhandled recovery windows. ADR-040/085/086's providers, required transcript review, org/agent privacy, roleplay quota and audio-deletion policy remain unchanged. This ADR supersedes only their implementation assumptions about delivery/ownership/recovery, not the product or model choices.

### Decisions

1. **One recording-specific lifecycle service owns state transitions.** Controllers/jobs delegate to it. Database conditional updates claim a state and fence completion/failure by recording ID, organization, agent, expected phase, attempt token and deadline. No database lock spans provider/media work. Transcript editing is conditional on `ready_for_review`; deletion is refused while queued/transcribing/analyzing. This is not a generic workflow framework and adds no runtime dependency.
2. **Durable upload identity.** Retain a hidden SHA-256 hash of the exact validated object key, unique within org/agent, even after `object_key` is cleared. Under a short organization-row transaction lock, return a prior confirmation before quota enforcement, without changing its metadata or dispatching again. Only the winning creation dispatches, after commit. A dispatch failure or lost dispatch becomes observable failure/expiry, never an automatic paid replay. A nullable additive migration backfills the oldest available row per duplicate object-key group; all historical rows/statuses remain. Keys already cleared cannot be reconstructed. Idempotency lasts for the recording's lifetime; explicit deletion does not create a permanent tombstone.
3. **Persistent attempts, not cache locks as authority.** Add hidden `processing_token`, `processing_expires_at`, and public monotonic `analysis_version`. Transcription gets a token at confirmation; only `uploaded → transcribing` can acquire it. A duplicate delivery cannot renew/resume it. Laravel `failed()` is diagnostic-only: a reconstructed/duplicate job must not fail an active owner or delete its audio. Catchable errors are fenced inside the acquired execution; hard termination is recovered by expiry. Queued legacy tokenless work is not silently upgraded/replayed; release must drain/isolate it first.
4. **Analysis has an explicit single-use contract.** Browser generates one UUID per deliberate Analyze action, supplies it with the observed `analysis_version`, and the Next route carries both unchanged to claim and final callbacks. A claim atomically increments the version; repeat/stale claims are conflicts, not permission to generate. The claim response must acknowledge the token/version before any paid work. Completion/failure is fenced; retain terminal token/version so a successful save can be safely retried/read back without regeneration. Token is correlation, never authorization. Old tokenless starts fail before mutation; no permissive tokenless callback fallback is added.
5. **Conservative bounded work, no automatic paid replay.** One transcription queue attempt and zero AI SDK generation retries. Enforce actual audio duration ≤90 minutes, ≤9 ten-minute chunks and a whole-operation budget, including preprocessing. Provider/download I/O and subprocess calls are bounded; aborting a client does not prove the remote provider stopped or was not charged. Analysis wraps preparation, both stages and save in one attempt-aware failure boundary. On ambiguous save, read/check completion or retry only the same fenced save, never rerun generation. An expired/uncertain analysis returns to review with an explicit outcome-unknown warning; a new generation requires another deliberate user action/version.
6. **Separate long-job execution without changing the shared queue's recovery time.** Add a `recordings` Redis connection/queue using the existing Redis infrastructure. Fixed policy: transcription work budget 1740s, worker/job hard timeout 1800s, processing expiry 1860s, reservation 1920s, Supervisor shutdown grace ≥1860s; queued upload expiry 3600s. Existing short-job queues keep their settings. Local development may use the same logical queue over database/sync via the documented test/development override; production needs a dedicated worker before new submissions activate. Analysis work is bounded to 240s, function maxDuration 300s, backend attempt expiry 360s, leaving room for fenced persistence/failure reporting. Release must verify the actual Vercel function limit supports this budget, not assume it.
7. **Reconciliation and cleanup are bounded/idempotent, never generation.** A scheduled recording-only reconciler considers tokenized attempts with expired deadlines, not legacy tokenless stuck records. Expired transcription/queued work becomes failed; expired analysis returns to review with uncertainty visible. Transcript success is persisted before deleting audio. Clear `object_key` only after confirmed deletion; retain failed-cleanup references and retry cleanup safely without reprocessing audio. Clean partial local download/transcode files on exceptions. Logs carry allowlisted IDs/error classes, not transcript, object key, provider body or secret values.
8. **Additive, gated rollout/rollback.** Migration preserves data and is reversible before new processing; never drop ownership columns under active workers. Backend migration/code and dedicated worker preparation precede compatible frontend activation. During mixed versions an old frontend analysis start is rejected safely before generation/state mutation; schedule the bounded compatibility window, do not claim zero-downtime compatibility. Drain/isolate old workers before asserting fencing guarantees. Review expired legacy records separately. Rollback requires stopping new recording submissions, draining/stopping the recording worker under approved operational scope, and retaining additive schema until all new attempts settle. No blanket `queue:retry` or production mutation is authorized by this ADR.

### Rationale and trade-offs

- Database uniqueness/conditional ownership continues to work when more web/worker processes are added; transient cache locks alone do not persist outcome identity after crashes.
- A recording-specific service keeps lifecycle rules testable and central without an event-sourcing framework, provider switch, permanent ledger or global queue tuning.
- A dedicated long-job reservation budget avoids delaying every failed short job by half an hour. It adds a deliberate worker/runbook release prerequisite, not a silent production change.
- At-least-once queue delivery cannot promise exactly-once remote billing. Safe automatic behavior is non-overlap and visible uncertainty, not blind retries.
- Legacy duplicates/data are preserved; migration must not delete customer history to make a unique constraint pass. No newly accepted retention expansion is implied by cleanup retries.

### Acceptance and build slices

1. RED/GREEN: duplicate confirmation returns one ID/job even at exhausted quota; migration preserves duplicate history; atomic transcription claim and stale/duplicate failure hooks cannot affect an owner; privacy/quota controls remain.
2. RED/GREEN: one analysis claim wins; stale callbacks/edits/deletes cannot clobber active/completed work; preparation/save errors, ambiguous save and expiry recover without regeneration; replaying a completed fenced save is safe.
3. Verify provider/media total deadlines, duration/chunk limits, partial-file cleanup, confirmed-delete behavior, expiry exclusions and mixed-version rejection using synthetic data/fake providers. Add real isolated PostgreSQL/Redis/multiprocess checks where available; distinguish these from deterministic SQLite tests and native Windows PCNTL limitations.
4. Run full affected local gates and independent review, then update progress/handoff/runbook with actual results and remaining release gates. Push/PR, CI, merge, each deployed app/worker and authenticated production verification remain separate owner-authorized stages.

### Implementation clarifications (2026-10-24; within the accepted scope)

- New frontend verifies the authenticated recording GET includes the current analysis version before posting a claim, so an old backend is rejected before its legacy start endpoint can mutate state. Preflight and claim share one 10-second budget; persistence/readback/retry/failure each have independent bounded budgets below the route ceiling.
- Recording preparation fails closed if its credential lookup fails, billing mode is malformed, or BYOK lacks the required OpenAI key. It must not silently shift an uncertain attempt to platform billing. Other feature callers retain their established credential policy.
- If both save responses are lost but a fenced failure callback acknowledges the same-version completed result, return that existing result rather than display a false failure or regenerate. Backend terminal protection remains authoritative.
- Cleanup reconciliation uses a bounded wall-clock loop as well as row limits; failed deletion preserves its reference. Native Windows partial downloads close resources before unlinking. Independent review additionally exposed starvation behind repeated oldest cleanup failures: persist hidden `audio_cleanup_after` with a five-minute failure backoff and select only due/unattempted candidates, so successive bounded sweeps can reach newer references. A 105-record synthetic regression verifies progress beyond 100 persistent failures; no paid work is replayed.
- Verification harnesses clear actual credential names/suffixes only. Semantic variables such as `DB_FOREIGN_KEYS` and `AUTH_PASSWORD_RESET_TOKEN_TABLE` must not be blanked merely because their names contain KEY/TOKEN. An initial full-suite harness error was corrected rather than modifying unrelated application behavior.
- PostgreSQL follow-up verification exposed NULL-last ordering under mixed overdue/unattempted cleanup saturation. Use constant portable CASE NULL-first priority before the existing oldest-retry deadline/ID order; the actual mixed-deadline slow-failure PostgreSQL regression proves progress within the unchanged sweep. This corrects the accepted cleanup-progress implementation, not the retry/billing/retention policy or operational budgets.

---

## ADR-092: Grounded chat verdicts and truthful streaming completion

**Status:** Accepted and **released** (2026-10-25) — PR #75 merged at `439ffb5`, Forge release `81132863`, Vercel `dpl_A3eMLP1tuVxB41nUCBMw6rjTAzs7`. `docs/progress.md` owns the verification record. Still unproven: authenticated smoke and production-duration stream behaviour. → The restore drill was proved on 2026-10-26 under ADR-099 (46/46 tables, 319/319 indexes, sequences ahead of their data; evidence in `docs/progress.md`).

### Context

The chat triage reproduced schema-valid invalid chunk indices, sufficient verdicts with no approved sources, and provider-error/incomplete streams saved as answered. This supersedes only ADR-004/023's plain-text EOF/background-success assumptions for Knowledge Assistant grounded streaming, not provider/model/quota/privacy choices. ADR-038 validation is a restoration of its grounding intent. Historical HTTP429 subtype/provider incident attribution remains unproved.

### Decisions

1. Reject the entire invalid re-ranker verdict before answer generation: unique integer indices within the supplied chunks, nonempty selection iff sufficient, one label per chunk. Invalid structured output is a processing failure, not insufficient knowledge and not permission for a paid retry. Genuine insufficient/disambiguation behavior remains.
2. A versioned newline-delimited JSON stream carries text deltas and exactly one terminal complete/error outcome. EOF alone is never success. Browser requests protocol 1; the route refuses unsupported/absent versions before writes/provider work, and the browser rejects legacy plain-text streams. Text remains real-time; no full-answer buffering or new dependency. Old open pages fail safely and need refresh, rather than receiving event bytes as answer text.
3. A single server boundary consumes the SDK full stream, requires an explicit normal stop and nonblank text, then completes durable persistence. Provider errors, partial EOF, token-length/content-filter termination, cancellation and failed persistence never become a successful browser answer. Partial text may remain in live UI with an explicit warning, but is not stored as a valid answer, placed in conversation memory, given feedback controls or used for follow-ups. No automatic regeneration.
4. Reuse the existing write-ahead message, owner/org isolation, source table and `sync_failed` recovery marker; no schema migration or new queue. Distinguish generation_failed versus persistence_failed in live terminal codes and allowlisted logs; the durable marker means non-answer/unsynchronized, not a retained provider diagnosis. On reload show a generic non-answer warning. A version-1 update atomically inserts validated source links and marks answered under a short row lock, permits an exact same-payload replay without duplication, rejects conflicts, and never lets a failure callback overwrite an already-answered row. Failure stores no partial provider text. Sources must belong to the caller's org or its authorized sharing-group siblings.
5. Backend assistant creation acknowledges completion capability 1; new frontend verifies it before any answer-generation call. New frontend never silently falls back to the old non-atomic save. Backend-first activation is required; an old backend fails before provider work. Terminal success is emitted only after acknowledged durable answer/source completion, not merely after model stop. Ambiguous persistence is retried only as the same save, never generation.
6. Existing auxiliary title/usage/re-ranker logs remain isolated from answer success. Add only allowlisted stage/error-class/upstream status/code metadata; never serialize unknown exception objects, prompts, generated text, raw bodies or keys. Preserve the existing provider retry policy; add no new paid retry loop. Keep finite backend save requests and a bounded stream deadline below the route ceiling, propagate cancellation, and preserve the sweep as crash recovery. A disconnected browser is not proof the provider was not billed.

### Acceptance and trade-offs

- RED/GREEN real schema/provider fakes: invalid/empty/duplicate indices cannot start generation, valid sufficient and genuine insufficient still work.
- Real installed-SDK synthetic streams: normal completion saves sources+answer and emits complete; error before/after text, partial EOF, blank, non-stop finish, reader cancellation and persistence failure emit no success and cannot enter memory/follow-ups.
- Atomic completion tests cover exact retry, changed-payload conflict, late failure, owner/tenant/sharing-group checks and source rollback. No database lock spans provider I/O. Existing unrelated message APIs remain compatible.
- Protocol/client parsing covers split UTF-8/frames, malformed events, missing/duplicate terminal and old-version rejection; UI preserves partial warning and clears success-only actions. No automatic retry button invokes paid work.
- Backend first, then frontend; rollback frontend still requires the protocol-compatible client/server pair. This is a deliberate bounded compatibility change, not a zero-downtime mixed-client claim. No live rollout is performed by accepting this ADR.
- Run focused/full affected gates, independent review and update progress/handoff before calling the local work complete. No dependencies, provider changes, legacy replay or unrelated backup/OCR work.

### Implementation clarifications (2026-10-25; within the accepted scope)

- One cancellation/deadline budget is created at route entry and covers body parsing, write-ahead, credentials, history, condensation, web-search sanitization/OpenAI call, retrieval, re-ranking, generation and deferred title. Every prepaid/prepaid-adjacent stage receives it and re-checks it before starting; no stage creates a longer replacement. The failure-marker request keeps its own independent bounded timeout so cancellation can still record a non-answer.
- Cancellation and deadline are processing failures, not "insufficient knowledge": the ADR-087 web-search fallback still applies to genuine provider errors, but an aborted budget propagates instead of being relabeled as a library-insufficient answer.
- Version-1 completion preserves answer bytes exactly, including leading/trailing whitespace, in storage, acknowledgement and replay. Trimming is skipped only for `PUT api/messages/{numeric-id}` carrying integer `completion_version: 1`; legacy updates and every other route keep normal trimming. Blank-equivalent content (ASCII or Unicode/invisible-only) is still rejected before mutation.
- Replay comparison canonicalizes source scores through the same PHP-precision string representation PDO uses for binding, so an identical retry stays idempotent for high-precision scores while a genuinely different score remains a conflict. No epsilon tolerance, schema change or float32 assumption.
- Billing policy is an explicit argument, never inferred from whether a caller happens to pass a cancellation signal: chat states platform-fallback, recording states fail-closed, and every other caller keeps its established fallback. A cancellation signal alone must never change who pays.
- The versioned completion write is identified by one shared predicate used by both the middleware trim skip and the controller branch; "the client claims version 1" still fails closed through validation, while only an exactly valid claim may skip trimming. Persisting a completed answer retries only transient failures — a 4xx acknowledgement is a contract conflict, not an outage — and a disconnect after an acknowledged complete sends no failure marker.

---

## ADR-093: One authoritative writer for message state

**Status:** Accepted and **released** (2026-10-25) — PR #76 merged at `2e4b52a`, Forge release `81133507`. → Phase 2 was released on 2026-10-26 in PR #91 (`d5844bd`, Forge release `81213383`): the unversioned `answered` write is rejected with 409 `completion_version_required` and leaves the row open, and both changed files were proved by sha256 against the merge-SHA blobs. Three of the five recorded follow-ups are now closed — the sweep consults the transition table through `MessageWriter::failStuck` (ADR-098), sharing-group source visibility mirrors retrieval (ADR-094), and an answered row with zero sources can no longer be created. The null-status assistant row and the `history()` window-ordering items remain open.

### Context

ADR-092 made the versioned completion write truthful, but three adjacent legacy paths still contradict the same invariants: the unversioned update has no state machine (an `answered` row can be downgraded to `sync_failed`, or stored answered with null content), `POST /api/messages/{id}/sources` and the `exists:knowledge_versions,id` rule accept a foreign-tenant version id with no visibility check (and one error key leaks id existence), and `POST /api/messages` accepts an assistant row born `answered` with zero sources, which then enters conversation memory. The current frontend still uses the legacy update for every instant terminal status (`canned`, `blocked`, `gatekeeper_match`, `insufficient`, `disambiguation`, `web_search_answered`, `quota_exceeded`), so these are live paths, not dead code.

### Decisions

1. `App\Services\MessageWriter` is the only writer of `messages`/`message_sources` after creation; `MessageController`, the stuck-message sweep and the ADR-092 completion service become adapters. Every mutation runs inside a transaction, re-reads the row with `lockForUpdate()` under `OrganizationScope`, asserts ownership, then asserts the transition.
2. `App\Services\MessageTransitions` holds a pure, database-free transition table for assistant rows: `in_progress → answered` only through versioned completion with non-blank content and at least one visible source; `in_progress → sync_failed` with null content; `in_progress → <instant status>` with non-blank content; terminal rows accept no further terminal write. Pure policy plus one lock removes the interleaving where a legacy update races a versioned completion.
3. `store()` may create an assistant row only as `in_progress` (content null, no sources) and an agent row with no status. An answered row cannot be born without sources.
4. Source visibility is validated inside the writer, inside the transaction, against the message owner's organisation plus its authorized sharing-group siblings. The org-blind `exists:knowledge_versions,id` rule is removed from both branches; invalid shape, nonexistent id and foreign id all return the same `sources` validation key so the response is not an id-existence oracle.
5. `POST /api/messages/{id}/sources` becomes a replace-set write for instant-status rows and is rejected on terminal rows, making a retried legacy call idempotent without duplicates.
6. Approved behaviour changes: `answered → sync_failed` is rejected; `answered` with blank or null content is rejected; source writes are rejected on terminal rows. **Deferred (phase 2, requires frontend adoption first):** rejecting a legacy non-versioned `answered` write with 409 `completion_version_required`. Backend-first deployment means old clients still write legacy `answered` during the compatibility window, so that rejection is gated on the new frontend being live.
7. No migration, new column, index, queue or backfill. "Was this row written by protocol 1?" needs no new field while answered rows remain the versioned outcome. Existing corrupt rows are not repaired here; `history()` additionally excludes answered rows without content so they cannot re-enter memory, and retrospective repair is a separate owner-approved audit.
8. Existing API shapes stay unchanged for legitimate callers; the only response-visible changes are the three approved rejections and the unified source validation key.

### Acceptance and trade-offs

- RED/GREEN: transition table allows and denies each edge; versioned completion behaviour is unchanged through the new writer (exact replay, changed-payload conflict, blank rejection, sharing-group accept, foreign-tenant reject, late failure cannot downgrade).
- RED/GREEN: assistant `answered` on create is rejected without a row; `in_progress` creation still acknowledges capability 1; agent rows cannot set a status.
- RED/GREEN: legacy `in_progress → canned` still succeeds; `answered → sync_failed` and `answered` with blank content are rejected; a concurrent legacy write and versioned completion cannot both win.
- RED/GREEN: foreign and nonexistent knowledge version ids produce one identical validation response on both the versioned and legacy source paths; sharing-group siblings remain accepted; duplicate legacy source calls leave one set; terminal rows reject source writes.
- RED/GREEN: `history()` excludes answered rows without content; the sweep only moves non-terminal rows to `sync_failed`.
- The added row lock on the legacy branch is the one behaviourally visible refactor: a legacy write that previously won a race may now conflict. This is intended, and the sweep remains the crash backstop.
- Run affected and full configured backend suites plus independent review before calling it done; SQLite still does not prove PostgreSQL lock contention.

### Implementation clarifications (2026-10-25; after independent review)

- A repeated legacy write of the *same instant* status with an identical payload is an acknowledgement, not a write: it returns the stored row untouched (same content, options, citations and `updated_at`) so a transport retry never surfaces a spurious 409 and can never rewrite a delivered reply — some instant statuses feed conversation memory. A differing payload stays a 409 conflict. `answered`/`sync_failed` remain terminal, and an instant row cannot escalate to `answered`.
- The versioned acknowledgement must not change shape between the first write, an exact replay and a late failure-preserve response. Ownership checks therefore read the conversation owner through a query instead of loading the relation onto the returned model.
- Only `answered` requires non-blank content. This clarification **supersedes the "non-blank content" phrase in decision 2 for instant statuses**: the live gateway writes `gatekeeper_match` with an empty string (`completion.ts`), so enforcing that phrase would break a real path. The code follows the live contract; the normative bullet stays as recorded because ADRs are append-only.
- Known limitation accepted: `history()` filters null and ASCII-blank content in SQL before the window, so only *invisible-only* content (e.g. zero-width or non-breaking spaces that `TRIM` does not remove) can consume a window slot and reduce recall. Such rows still cannot enter memory. Restoring recall is a separate read-side change.

## ADR-094: Source visibility mirrors retrieval visibility (first-publication mark)

**Status:** Accepted and **released** (2026-10-25) — PR #78 merged at `b118f64`, Forge release `81135495`, migration 96 applied and the backfill verified (44 published + 2 archived stamped, 0/7 drafts). `docs/progress.md` owns the verification record and the accepted backfill trade-off.

### Context

ADR-093 decision 4 moved source existence and tenancy into `MessageWriter::assertVisibleSources`, inside the completing transaction, with one indistinguishable validation message. That predicate widens to the organisation plus its authorized sharing-group siblings and then accepts **any** `knowledge_versions` row owned by those organisations, deliberately ignoring published/current status because a version retrieved moments earlier can be archived before the completion lands (covered by `test_sharing_group_sibling_sources_are_valid_even_after_archival`).

Retrieval does not work that way: `RetrievalController` only exposes a sibling's content when the parent `knowledge_items.status` is `published` (and the gatekeeper path additionally requires `current_version_id`). The two rules therefore disagree. Two consequences follow:

- an agent can cite a sibling's version whose item was never published, i.e. content it could never have retrieved;
- because a never-published id is accepted while an unknown id is rejected, the check is a within-group existence oracle even though the message text is identical.

`status` alone cannot close this. Unpublish and restore both set an item back to `draft`, so "draft now" cannot be distinguished from "draft and never actually shared". A status-only rule either keeps the hole open or rejects legitimate answers that raced an unpublish.

### Decisions

1. `knowledge_items.published_at` (nullable timestamp) records the **first** publication and is never cleared. `KnowledgeItemController::publish` stamps it when it is still null; no other transition touches it.
2. The migration backfills `published_at` from observable state only: items currently `published` or `archived` get `COALESCE(updated_at, created_at)`. Items in `draft` stay null — guessing would reopen the hole.
3. Source visibility uses one predicate with two branches:
   - owned by the caller's organisation → any version, any item status (the in-flight case above stays legal);
   - owned by a sharing-group sibling → `knowledge_items.published_at` is not null **and** `knowledge_items.deleted_at` is null.
4. The failure remains a single indistinguishable validation error with the same field key for foreign, missing, never-published and soft-deleted sources.
5. The predicate stays in `MessageWriter::assertVisibleSources`; the legacy `POST /api/messages/{id}/sources` route and the versioned completion both reach it through the writer, so there is no second implementation to drift.
6. Retrieval itself is unchanged: no threshold, `current_version_id` or sharing-group change. The absence of a `deleted_at` filter in `RetrievalController`'s join is a separate follow-up, not part of this decision.

### Acceptance and trade-offs

- RED then GREEN: a sibling version whose item was never published is rejected (today: accepted with 200), leaves the message `in_progress` and writes no source rows.
- GREEN retained: a sibling version that was published and later archived is still accepted (the fixture now states that history explicitly); an own-organisation draft or archived version is still accepted; sibling content whose item is soft-deleted is rejected.
- Cost: one additive nullable column plus a bounded backfill on a small table. No downtime and no application-code migration step, but it is a schema change, so it belongs to a release window with a fresh pre-migration checkpoint.
- Trade-off accepted: a sibling item published **before** this migration and set back to `draft` before it runs is indistinguishable from never-published and stays uncitable until it is published again.

## ADR-095: Chat turn outcome metrics — counts from the message table, durations from a bounded per-turn sample

**Status:** Accepted and **released** (2026-10-25) — PR #80 merged at `e4c4682`, Forge release `81143953` (rollback `81139807`), four required checks green, no migration. The first production baseline from `chat:report-turns --days=30 --bucket=week` is recorded in `docs/progress.md`, which owns the verification record. → 2026-10-26: **S4** (retention) released in PR #95 (`8333dc6`, Forge release `81236857`) — `config/retention.php` plus `logs:prune`, dry-run verified in production that day (0 rows older than 180 days); **S1** (one checked-in vocabulary artifact asserted by both apps) released in PR #96 as `contracts/chat-status-vocabulary.json`; **S3** (`chat_turn_metrics`) is declined in `docs/progress.md` with its trigger written down rather than built.

### Context

The chat write path is now consistent (ADR-092 truthful streaming, ADR-093 one authoritative writer, ADR-094 visibility mirroring). Observability did not follow. Today the only chat telemetry is `frontend/src/lib/chat/diagnostics.ts`, which writes `console.error("[chat:error]", {stage, error_class, upstream_status, upstream_code})` to Vercel runtime logs — on failure only. Those logs are ephemeral and unaggregated, so a degradation is only discoverable by reading them by hand, and successes are invisible entirely: no turn count, no latency, no phase attribution.

Three existing sources look like substitutes and are not. `messages.response_status` is the authoritative outcome per assistant turn but carries no stage and no timings, and `updated_at - created_at` has only second granularity. `re_ranker_logs` carries `message_id` and a per-turn stage marker but also stores `question_text`. `llm_usage_logs` has no `message_id`, so it cannot be joined to a turn, and instant replies produce no row at all. Sentry captures exceptions, not business outcomes.

A first draft of this design — one client-emitted row carrying outcome, stage and timings, with a daily p50/p95 report and a 90-day prune — was stress-tested by four independent read-only reviews (SRE, privacy, application security, architecture) and rejected. The convergent defects were structural, not cosmetic: the denominator was emitted by the component that fails, so an answered-rate would rise during an incident; `outcome` duplicated a vocabulary that already has one writer; the timings were measured outside the stream generator and would have reported either setup latency or the completion PUT as "generation"; a five-value stage enum could not represent eleven real failure branches; and a daily p95 over roughly seven turns a day platform-wide is noise presented as a trend. This ADR records the corrected design and, deliberately, what it refuses to measure.

### Decisions

1. **Outcome counts come from `messages`, never from the metrics table.** Denominator = assistant rows created in the window; numerator = rows whose `response_status` is a terminal status from `MessageTransitions::ALL_STATUSES`. Rows still `in_progress` beyond the sweep window are reported as a separate leftover count, never silently excluded.
2. **One SLO-bearing rate, retrieval cohort only:** `answered / (answered + insufficient + disambiguation + sync_failed)`. Pre-retrieval statuses (`canned`, `blocked`, `gatekeeper_match`, `quota_exceeded`) are reported as their own lines and never enter a denominator, so a traffic-mix change cannot move the rate.
3. **The report is counts first.** Per bucket: n, per-status counts, median, max, `count(over_threshold)` and "share of terminal turns under X seconds" with failures counted as misses. Percentiles are printed only when n >= 30. Day buckets are available; the week bucket is the comparison unit at current volume.
4. **Durations are measured where they happen, not claimed by the caller.** A timing bag is passed into `createChatStreamResponse` and stamped inside `events()`: first token at the first text delta, finish at the provider `finish` part, persisted after `persist()` resolves. `generation_ms` ends at `finish` — it must not absorb the completion PUT, or a database slowdown would be attributed to the provider.
5. **The per-turn sample carries only what `messages` structurally cannot:** `stage`, `failure_code`, `upstream_status`, `upstream_code`, the phase timings, a status snapshot and a nullable `message_id`. No question or answer text, no hash of content, no JSON metadata column, no exception message or stack, no source titles or ids, no agent attribution.
6. **Trust boundary:** the write route requires the existing `internal` middleware (`X-Internal-Api-Secret`) in addition to the session, and every value is produced in the Next route handler from its own turn state — never read from a browser body. All non-creating outcomes (foreign `message_id`, unknown id, duplicate emit) return one uniform `204` with no body, so sequential ids cannot become an existence or volume oracle.
7. **Idempotency:** partial unique index on `message_id` (NULL allowed for pre-message failures, which occur before any `messages` row exists); first write wins, documented; the emit path never retries. A dropped sample is acceptable and is measured as coverage rather than assumed away.
8. **Vocabulary ownership:** `messages.response_status` stays owned by `MessageTransitions`; stage/failure/upstream codes stay owned by the frontend diagnostics vocabulary; one checked-in artifact is asserted by a test in each app. Columns are `varchar`, not database enums — `response_status` has already needed four widening migrations. Unknown values are stored raw and the report fails loudly instead of dropping the row.
9. **Retention is a config value**, applied by a chunked prune command scheduled with `withoutOverlapping`, and verified by the report: it prints the oldest row's age and exits non-zero when the table is stale. A prune that silently stops must be detectable without reading logs.
10. **This table is advisory telemetry:** never billing, never an SLA input, never an audit record, never exported, and never joined to content in an export. It is pseudonymous personal data (message to conversation to agent) even without text.
11. **The "no text" claim is table-scoped.** `re_ranker_logs.question_text`/`reasoning`, `unanswered_questions` and `messages` continue to hold customer text without expiry; that retention gap is its own decision and is not discharged here.
12. **Build order is part of the decision:** (S0) message-derived report, (S1) vocabulary artifact + divergence tests, (S2) timing-boundary refactor in `completion.ts`/`streaming.ts`, (S3) table + endpoint + exactly three emit funnels through one module, (S4) retention + integrity check. Each slice is independently verifiable; none lands as a patch over the previous one.

### Rejected alternatives

- **Derive everything from `messages` alone.** Cannot attribute a stage or measure generation, which is the purpose. Retained as the denominator and the outcome source.
- **Extend `llm_usage_logs`.** Its grain is a call, not a turn: instant turns produce no row, and it has no `message_id` to join.
- **Write the metrics row inside `MessageWriter`.** Retrieval, re-ranker and generation are frontend-side facts, and the persistence outcome is unknown at the instant of the write it would describe.
- **Vercel logs or Sentry as the report source.** Retention, sampling, no aggregation; both remain forensic channels, not an SLI.
- **Client-asserted outcome/stage with a mismatch flag.** A client that lies consistently satisfies the flag; outcome already has exactly one writer.
- **Daily p50/p95.** At roughly seven assistant turns a day platform-wide, a daily percentile is the second-worst of seven samples.

### Acceptance and trade-offs

- **S0 acceptance:** the report prints per-bucket counts, the retrieval-cohort rate and a duration summary from `messages` for a chosen window, with no schema change and no new writes; unknown statuses surface; the same command stays bounded at ten times the rows by reading in chunks rather than loading the table.
- **Honest limits, to be repeated in the runbook:** it measures turns whose browser completed an emit; provider-side causes stay unattributable; a dead function appears only as a coverage gap; the tail is a lower bound; and a metric row is never evidence that the answer was good.
- **Cost at S3:** one additional authenticated write per assistant turn (about a third more writes over the existing three), bounded to one row per message by the unique index.

## ADR-096: Chunk granularity — 600-character units, one owner, atomic swap (supersedes ADR-023 #3/#4 numbers)

**Status:** Accepted and **released** (2026-10-25) — PR #81 merged at `015ccc7`; the additive chunk-identity migration ran as batch 14; `knowledge:rechunk --apply` rebuilt 223 → 510 chunks across all 44 serving versions (verified: no `approved_content` chunk above 600 characters, no duplicate identity, unique index present). **Measured outcome:** the two-arm re-ranker replay — 167 paired questions, both arms judged by one model in one run — returned 0.6467 sufficient at 2,000 characters and 0.6467 at 600: **0.0 points**, with 12 flips each way. Decision 2's ladder therefore stops at 600. The 800 rung was **not** run, deliberately: it sits between two arms that measured identically, and the pre-registered "flat → try 800" rule assumed a weak recorded-versus-today comparison rather than two bracketing arms. This is a recorded deviation, not an oversight. Chunk size is now closed as a lever, and decision 1's 600 stands on efficiency grounds only (answer-model context ~10,000 → ~3,000 characters per turn), not on quality. ADR-023 #3/#4's numbers remain superseded by decision 8. `docs/progress.md` owns the verification record.

### Context

The servable corpus is **223 chunks / 44 versions** shared by fifteen organisations in one sharing group (measured 2026-10-25). **74% of `approved_content` chunks are 1,500–2,000 characters** (100 of 136, average 1,971) against `CHUNK_TARGET_CHARS = 2000`, and splitting only happens above that cap, so in practice **one knowledge item is one chunk** carrying roughly four facts. **39 of 44 versions exceed the cap and the largest is 11,521 characters.**

Retrieval similarity caps at ~0.54 for both outcomes, and the disambiguation (59 turns) and answered (61 turns) cohorts are statistically indistinguishable (max 0.5428 vs 0.5494; spread 0.06 both) — ranking order does not separate them. **34% of turns end in disambiguation and 79% of those are followed by the agent re-asking within fifteen minutes.** The re-ranker is asked whether a whole multi-fact blob answers the question, under a deliberately conservative prompt.

Two independent reviews of the first draft changed the design rather than confirming it. They established that (a) a rebuild flag per run would create a second owner of the rule and a silently mixed index, (b) a fourteen-day before/after at 4.4 turns/day cannot resolve an effect smaller than ~25 percentage points, so the ladder would be a coin flip, (c) the operator-only design left a concurrent-publish hole that would recreate chunks for a version that is no longer current, and (d) the published documentation (ADR-023 #3/#4, the service docblock) states a 2,000-character policy whose UI soft-cap was never implemented.

### Decisions

1. **One owner of the rule.** `KnowledgeChunkingService` holds the policy as **public constants**: `CHUNK_TARGET_CHARS = 600`, `CHUNK_OVERLAP_CHARS = 80`. There is no config knob, no environment value, no per-organisation override and no per-run flag; a rebuild always uses the code's policy, so the index and the code cannot disagree.
2. **The ladder is executed as constant changes**, one PR per rung (600 → 800 → 2,000), each followed by a rebuild. Rollback is a revert plus a rebuild — a deploy, not a flag. The command therefore takes no `--target` or `--overlap`.
3. **One write path.** `chunkAndEmbed()` computes every chunk and every embedding **before** touching the database, then replaces the version's rows inside a single transaction that (a) locks the parent `knowledge_items` row, (b) re-checks `RetrievableKnowledge::servesVersion()`, and (c) deletes and re-inserts. Readers see all-old or all-new, never a half-built version, and a publish that wins the lock first cannot have its chunks resurrected afterwards. The queued job inherits this for free.
4. **An additive unique index on `(knowledge_version_id, chunk_source_field, chunk_index)`.** Two writers can now touch the same version (publish job, operator rebuild); the index is the only structural guarantee against duplicate rows, which retrieval would otherwise treat as two equally scoring sources.
5. **A stated guard against an unrepresentable chunk plan.** `splitIntoChunks()` rejects `overlap >= target` and a non-positive step, so a bad constant edit fails loudly instead of looping until memory is exhausted. A final chunk shorter than the overlap is merged into its predecessor, so an eleven-thousand-character document cannot end in an eighty-character fragment that ranks on its own.
6. **`knowledge:rechunk` is a selector and reporter, not a second chunker.** It selects serving versions, calls `chunkAndEmbed()`, and prints expected/actual/delta per version. It constructs no rows and splits no text. It defaults to **dry-run** and requires `--apply` to write; `--version` exists for spot checks and is documented as non-evidential; `--organization` is refused because retrieval spans the sharing group, so a per-organisation rebuild would mix policies inside one top-5.
7. **Measurement is pre-registered and paired, not a calendar comparison.** Primary metric: `answered / (answered + disambiguation)` — `sync_failed` is reported as a separate health line, because it ranged from 0% to 64% by week and would otherwise read as a chunking regression. Evidence is a **replay**: the ~120 real questions already stored in `re_ranker_logs.question_text` are embedded once and scored against both index states, paired per question, so each question is its own control. The fourteen-day live window is reported as a secondary, explicitly underpowered. No rung is accepted on less than a 20-point primary movement backed by at least two secondaries moving the same way.
8. **What this supersedes.** ADR-023 #3's "~1,200–2,000 character / ~200 overlap" band and #4's "~2,000-character soft-cap keeps single-chunk the norm" are superseded for the knowledge chunker. The second clause was never true in production (39/44 over the cap) and its UI hint was never implemented; the service docblock is corrected in the same change. ADR-023 #5's lifecycle invariant and ADR-094's `published_at` semantics are untouched.
9. **Deliberate non-goals.** The re-ranker prompt, top-N, the embedding model, sentence-boundary splitting and any provenance column on chunks stay unchanged, so a movement in the primary metric is attributable to granularity alone. `message_sources.chunk_index` keeps its historical meaning — *index at the time of citation* — and is not remapped, because remapping would need exactly the provenance column this decision refuses.
10. **Content is not an algorithm problem.** One version of 11,521 characters becomes 23 chunks at 600. That document should be several knowledge items; the splitting algorithm is not a substitute for that leader-side work, which belongs to the open gap queue.

### Alternatives rejected

- **`--target`/`--overlap` on the rebuild** (the first draft): makes disagreement expressible, leaves a mixed index undetectable, and reverts silently on the next publish.
- **A `ChunkingPolicy` object or a config value:** earns its keep only if a runtime override exists, which decision 1 refuses; two ints in a wrapper with one reader is ceremony.
- **400/60:** 719 chunks and up to 34 per version; fragments answers that need surrounding context for a marginal recall gain. **800/80** stays the fallback rung, not the primary.
- **Keep 2,000 and change only the re-ranker prompt:** leaves the ranking dilution in place and bundles two unattributable changes.
- **A background job fan-out for the rebuild:** 44 versions and ~505 embeddings run in minutes in one process; fan-out adds partial-state questions with no throughput need. Revisit above ~10,000 chunks.

### Risks and trade-offs

- Rebuilding while live is safe for readers (atomic swap), and a version rebuilt after it stopped being current is skipped by the in-transaction check. Run it outside peak traffic anyway.
- Chunk ids change on a swap, so a disambiguation option clicked during the window re-fetches by an id that may no longer exist; the frontend already degrades that to "insufficient knowledge" rather than crashing.
- An answer may cite several chunks of the same item, and adjacent windows share 80 characters, so a top-5 can collapse into one item. That collapse is **measured** (distinct versions in the top-5) and pre-committed: if it collapses, the experiment is confounded and the next lever is retrieval-side diversity, not another chunk size.
- The demo corpus is 21 items of 76–258 characters, so it produces identical chunk counts at either policy: it cannot validate this change and must not be used as a gate.
- Cost is a few tens of thousands of embedding tokens per rebuild — well under one cent — because the corpus is small; that is a property of today's data, not of the policy.

### Acceptance

- `count(knowledge_chunks)` after the rebuild lands within ±5% of the simulation (≈480–530 at 600/80), and no `approved_content` chunk exceeds the target.
- No duplicate `(version, field, index)` rows exist; the unique index is present.
- The replay shows the primary metric moving ≥20 points with two secondaries agreeing, or the rung is rejected and 800 is tried.
- Focused tests assert chunk length bounds derived from the constants (not literals), the tail-merge behaviour, the in-transaction servability skip, and the command's dry-run/apply split.
## ADR-097: Builder answers are born terminal; chat answers are not

**Status:** Accepted and **released** (2026-10-26) — PR #83 merged at `49248e6`, Forge release `81183252` (finished 04:45:44Z at that commit; three deployed files byte-identical to the merge-SHA blobs). Full backend suite **1,159 / 4,675**, Pint clean. Verified in production by one real Knowledge Builder turn (conversation 253: two `answered` assistant rows with content) and `chat:report-turns --days=1` counting 2 chat turns rather than 4. Fixes a live regression introduced by ADR-093's release rather than changing the chat contract.

### Context

ADR-093 decision 3 made `POST /api/conversations/{id}/messages` create an assistant row only as `in_progress` with null content, and its versioned completion requires at least one visible source for `answered`. That is correct for the Knowledge Assistant, whose answers are retrieved from cited chunks.

The two AI builder modes (`knowledge_builder`, `scenario_builder`) use the same endpoint and the same table, but they are a different producer: their turns never retrieve anything, so no source can ever exist for them. `frontend/src/lib/ai/knowledgeBuilder.ts:134-138` posts the assistant reply as `{role: "assistant", content: text, response_status: "answered"}`, which `MessageTransitions::creationViolation()` now rejects, so the endpoint answered 422 and the builder UI reported "Could not save the message.".

Production evidence (read-only): the last builder assistant row before this session is id 610 at 2026-08-26 03:39; eight builder agent rows exist on 2026-10-26 between 03:50 and 03:56 with zero assistant rows beside them; `llm_usage_logs` purpose=`knowledge_builder` recorded 35 calls / 26,265 prompt tokens / 9,526 completion tokens in the previous seven days. Every failed turn had already been billed for generation before the save was rejected.

A second, adjacent defect was found on the same read path: `ChatTurnMetricsReport` counted every `role=assistant` row with no join to `conversations` and no `mode` filter, so builder turns entered the chat SLO denominator and the "answered from knowledge" numerator.

### Decisions

1. The creation policy takes the conversation's mode: `MessageTransitions::creationViolation($role, $status, $content, $mode)`. In the two builder modes an assistant row may additionally be born `answered` with non-blank content. Blank, empty and invisible-only content is still rejected, on the same boundary ADR-092 set for an answer.
2. The exemption is exactly one status wide. In a builder mode every other terminal status (`canned`, `blocked`, `gatekeeper_match`, `insufficient`, `disambiguation`, `web_search_answered`, `sync_failed`) is still refused at creation, and an agent row still cannot carry a status. `normaliseCreationStatus()` keeps `answered` only for that one shape.
3. Chat keeps ADR-093's rule unchanged: an assistant row born `answered` with content is still rejected, and a chat answer still arrives through the versioned completion with at least one visible source. The mode is read from the conversation row, not from a client-supplied field, so a client cannot opt itself into the exemption.
4. `chat:report-turns` counts only `conversations.mode = 'knowledge_assistant'`. Builder turns share the columns but not the contract: no retrieval, no sources, no knowledge-base answer, so they must not move the rate. This is explicitly part of the same change, because fixing (1) without it would inflate `answered_rate` with authoring chatter.
5. Deliberately rejected — a new `builder_answered` status: it needs an enum migration on a live table, a transition-table branch, report handling and frontend changes for the same outcome. Also rejected: completing builder turns through the versioned contract with a synthetic source row, which would create a citation that never existed.

### Acceptance and trade-offs

- RED first, then GREEN: a builder-mode `answered` row is created and returned in both modes; blank content is rejected; the other terminal statuses stay refused; an agent row with a status stays refused; a chat conversation still refuses `answered` on create; the report ignores builder-mode rows.
- Found while running the gates: `test_it_ignores_agent_rows_and_turns_outside_the_window` created its rows relative to `now()` but asked for a hardcoded `--to 2026-10-25`, so it went red on 2026-10-26 by construction. It now builds its out-of-window row relative to now. This was already red on `main` and is fixed here, not hidden.
- Behavioural change for users: the Knowledge Builder chat replies again and keeps its transcript. Nothing changes for agents using the Knowledge Assistant.
- Not proved: no production verification until a release is approved; the 195 builder assistant rows from August are untouched (written before ADR-093, outside any 30-day window). SQLite cannot prove the Postgres enum accepts the shape — but the shape (`answered` with content) already exists in production, so what the tests pin is the policy, not a new row form.
- Cost note: the failed turns were already charged. The fix stops paying for replies that are then discarded; it does not add a provider call.
## ADR-098: A turn's fate is recorded by one owner, and no request may lose or fake it

**Status:** Accepted and **released** (2026-10-26) — PR #85 merged at `bb516a7`, Forge release `81187103` (finished 06:29:55Z at that commit; the three changed backend files byte-identical to the merge-SHA blobs, post-deploy probes unchanged). No migration, no status value, no protocol change. Supersedes nothing; it completes ADR-092's reliability intent and constrains ADR-093's writer.

### Context

ADR-092 bounded the chat request with one budget (240 s) and made streaming truthful; ADR-093 made one writer authoritative. A read-only review of the released code then found four ways a turn's **recorded** fate could still be lost or faked:

1. The answered save shared the request budget (`completion.ts:337` composed `AbortSignal.any([signal, AbortSignal.timeout(10_000)])`), so an answer whose text finished near the budget deadline could never be written; the sweep would then record a completed answer as failed.
2. `streaming.ts` started a **second**, fresh 240 s timer at stream start, stretching the writable lifetime to ~480 s — past the 5-minute sweep eligibility — so the sweep could flip a row that was still writing, and the late answered write would then be rejected as a conflict (`sync_failed → answered` has no edge).
3. `cancel()` marked a failure whenever `completed` was false, including while the answered write was in flight: a disconnect raced a failure marker into a successful answer.
4. The failure marker was single-shot, ran **before** the error frame reached the agent, and its acknowledgement was never read (`res.ok` only), so a 200 no-op was indistinguishable from a recorded failure — and a row whose marker failed was left to the sweep.

Two independent reviewers also established that the earlier fear ("preparation is unbounded, users hang for five minutes") was **wrong**: the budget and the failure marker shipped with ADR-092 and are covered by tests (`chat-preparation.test.cjs`, `chat-pipeline.test.cjs`). The 22 production `sync_failed` rows of 2026-10-15/19/20 all predate that release. The remaining defect was not the bound; it was that the *record* could be lost.

### Decisions

1. **The sweep remains the only durable owner of convergence.** No lease table, no heartbeat status, no second sweeper. It is made operable instead: explicit cross-tenant scope (ambient auth would silently narrow it to one organisation), batched reads (`chunkById(500)`), per-row isolation (a row deleted between SELECT and lock is skipped and logged, not fatal), `withoutOverlapping(2)->onOneServer()`, and one clock — `created_at`, the timestamp nothing legitimately moves, which is also the basis the outcome report counts `leftover` on. `MessageWriter::failStuck` uses the same clock and `find()` rather than `findOrFail`.
2. **Persistence has its own deadline and is never bound to the request budget** (`writeBudget.ts`: one constant, one factory; both the answered save and the failure marker use it). A finished answer is writable after the budget expires; the write is still bounded (10 s).
3. **One deadline, not two.** The stream takes the request budget's *remaining* time (`budget.remainingMs()`), so streaming can never renew the window. The invariant that makes the sweep safe is pinned: the sweep window (300 s) must exceed the budget (240 s) plus the bounded failure marker (~30 s).
4. **A disconnect during persistence is not a failed turn.** The cancellation path writes a failure marker only when the answer's fate is not already being written; otherwise the sweep closes the row if the save never lands.
5. **The failure marker is bounded, verified and non-blocking:** up to 3 attempts with 500 ms base delay, 4xx is never retried, the acknowledgement is read (`sync_failed` = recorded, `answered` = already saved so stop, anything else = unconfirmed), and the error frame reaches the agent before the marker is awaited. Both failure paths (preparation and stream) go through one module (`turnFailure.ts`) so they cannot drift.
6. **Every chat error log line carries `message_id`.** The log vocabulary had no join key, which is why the last forensic round had to reconstruct failures from aggregates. This is the durable join, not a copy of the logs.
7. **Deliberately deferred:** a `failure_stage` column on `messages`. It is instrumentation, not ownership, and the reviews showed the cheaper and more durable first step is the log join key; the column becomes worthwhile when per-turn attribution must outlive log retention (or when ADR-095 S3 lands). Trigger recorded here so it is not re-litigated from scratch.

### Acceptance

- RED first: seven new frontend assertions failed before the change (persistence-not-bound-to-budget, cancel-during-persistence, frame-before-marker, marker retry/preserve/4xx, log join key) and two backend ones (created_at basis, deleted candidate) failed against the old code.
- Two pre-existing guards were shown to bite rather than assumed: removing the failure-marker write failed 13 tests; restoring it returned the suite to green.
- Frontend: 81/81 chat tests, `tsc --noEmit` clean, eslint clean, `next build` succeeds.
- Backend: full configured suite plus Pint on the touched files.
- Not proved: no production verification until a release is approved; the historical 22 rows keep `null` attribution (unknowable, and ADR-093 decision 7 set the precedent against guessing).

### Deliberately rejected

- A second writer of terminal state (client-side abort deadline): it can convert a successful answer into a lost one, and it duplicates the server's bound.
- `sync_failed → answered` recovery edge: it reopens the downgrade hole ADR-093 closed.
- A DB enum or CHECK constraint for a stage value, and any backfill of historical rows.
- An index for the sweep at 1,140 rows: the partial index (`updated_at`) becomes worthwhile only when an `EXPLAIN` at volume shows it; the stated premise of the earlier draft was wrong (the existing index leads with `conversation_id`).

## ADR-099: An off-provider backup is only a backup when its artifact is verified, and the restore path is a procedure with evidence

**Status:** Accepted and **released** (2026-10-26) — PR #87 merged at `c2f83c44`; Forge release `81192131` finished 08:04:39Z at that commit and all nine changed files are byte-identical to the merge-SHA blobs. First production run: `backups/scheduled/nakhoda-20261026-080710.dump`, 6,584,546 bytes, manifest 46 tables / `vector 0.8.6` / 319 indexes, exit 0 in 4.9 s. The same run showed the legacy-orphan report never firing (the predicate tested the name, not the namespace); PR #88 fixed it and merged at `b1b3123d` (Forge release `81198388`). The manifest-based drill then passed on this artifact (2026-10-26): restored into a `template0` database with `--exit-on-error`, exit 0, no ignored errors, 46/46 tables with zero count mismatches, 319/319 indexes, identical constraint counts and extension versions, `vector(1536)` with 0 null or wrong-dimension embeddings, 41 sequences all ahead of their data, and the downloaded bytes matching the manifest sha256. The Acceptance bullets that say "no
production run" and "no restore of any production artifact" describe the pre-release
state; both were satisfied on 2026-10-26 as recorded above, while the third bullet
(no tamper resistance) still stands. Supersedes nothing; it corrects the write path introduced with ADR-029's weekly R2 copy and makes the restore half of ADR-037 executable. → 2026-10-26 (later the same day): the 10 objects still sitting in the bare `backups/` prefix were moved by `backup:relocate-legacy` (PR #90, `10d47ca`, Forge release `81210197`) — 7 weekly artifacts to `backups/scheduled/`, 3 operator checkpoints to `backups/manual/`, each source deleted only after the destination's byte count matched. The readback showed `legacy_bare=0`. → 2026-11-03: ADR-099 same-source/repeatable-read correction released as PR #109 (`00025433`, Forge `81900099`); all three changed runtime files match merge blobs and five post-merge CI jobs passed. This proves code activation, not a new production backup/restore round trip. Owner deferred the new production-source backup and isolated scratch restore drill to the next session; the active app database must never be overwritten. Current evidence and limits: `docs/progress.md`. → 2026-11-03 (drill executed): the owner-approved production-source drill ran the released `backup:database --manual` path from release `81900099`. New artifact `backups/manual/nakhoda-20261103-073539.dump` (6,648,926 bytes, sha256 `7f5134e9`) restored into scratch database `nakhoda_drill_20261103153220_782f198fbaa54ba2` (oid 27830) and matched its own manifest (46 tables, 319 indexes, `vector 0.8.6`); the scratch database was then dropped and its absence read back, with `defaultdb` identity unchanged. Limits that still stand: same-cluster only (roles/tablespaces/`pg_hba`), TLS `prefer` rather than `verify-full`, provider recovery history not erased, and no concurrent-load restore. Tamper resistance (bullet 3) and a fresh-cluster restore remain open.

### Context

`backup:database` produces the only copy of production Postgres that does not live inside DigitalOcean. DO's own daily backups are on the same account and the same provider, so the weekly R2 object is the disaster-recovery path, and its correctness has never been asserted:

1. `BackupDatabaseToR2.php:51` discards `Storage::disk('r2')->put(...)`'s return value, and the `r2` disk is configured `'throw' => false, 'report' => false` (`config/filesystems.php:78-79`), so a failed upload returns `false`, raises nothing and logs nothing.
2. `:52` then deletes the only local copy, `:54` prints `Uploaded backups/<name> to R2.`, and `:58` returns `SUCCESS` — the scheduler and any operator read that as a completed backup.
3. `:61-73` prunes by sorting key strings and deleting `count - 8`, over a list it never verifies and without honouring `delete()`'s result, while printing `Pruned old backup`.
4. `routes/console.php:31` registers the schedule with no `onFailure`, no `withoutOverlapping`, no `onOneServer`.
5. `tests/Feature/BackupDatabaseToR2Test.php` uses `Storage::fake('r2')`, which always succeeds, so the failure branch is not merely untested — it is unrepresentable through the facade.
6. No restore of any of these objects has ever been run. `docs/backup-runbook.md`'s restoration table is a 2026-08-07 local test of a 386 KB, 3-organisation database, not this artifact or this cluster.

Measured while writing this ADR (read-only probes and two throwaway scratch databases, all dropped; no production row was written):

- **`pg_restore --list` is not a completeness proof.** A custom-format dump truncated to 60 % of its size still lists with exit **0**, because the header and TOC precede the data blocks; `pg_restore --data-only -f /dev/null` on the same file exits **1** (`could not read from input file: end of file`), and exits 0 on the intact control file.
- **A scheduled command never writes `failed_jobs`.** `failed_jobs` is queue-owned (`Illuminate/Queue/Failed`), the scheduler dispatches `ScheduledTaskFailed` in-process (`ScheduleRunCommand.php:218`), and no file under `Illuminate/Console/Scheduling/` references `failed_jobs`. The earlier reading "`failed_jobs` holds 0 backup rows, so the command never failed" is therefore **no evidence at all**, and is withdrawn.
- **Metadata readback is a label, not a body.** `Metadata` is forwardable by the S3 adapter (`AwsS3V3Adapter.php:59`), but the service stores a client-supplied string verbatim, so comparing it to itself proves the round trip of a header. ETag is the server-computed MD5 only for single-part uploads: the SDK switches to multipart above `mup_threshold` = 16 MiB (`ObjectUploader.php:15`), after which ETag is a composite `md5-of-parts-N`. Today's artifacts are 2.98–4.18 MB, so an ETag equality check would pass review now and become an operational cliff at roughly a 130 MB database.
- **The cluster's shape constrains the drill.** `doadmin` is `CREATEDB`, not superuser; DO rejects connections to `template1`, so `createdb`/`dropdb` need `--maintenance-db` and SSL; `vector` is marked `trusted=false`, yet `doadmin` created it successfully in a database built from `template0` (measured), so a `template0`-based drill does exercise the extension step rather than inheriting it.
- **Retention is already mixed.** `backups/` holds 10 objects: 6 weekly runs plus 4 manual pre-release/pre-migration snapshots, against `RETAIN_COUNT = 8`. The window counts both kinds, so a rollback checkpoint and a scheduled recovery copy compete for the same eight slots.

### Decisions

1. **The success signal comes from the artifact, not the dump step.** The upload goes through a disk instance built with `throw => true` (`Storage::build(array_replace(config('filesystems.disks.r2'), ['throw' => true]))`, the pattern already used by `RecordingAnalysisLifecycle::audioDisk`) and passes `add_content_md5 => true` so the service validates the body in transit; afterwards `size($key)` must equal `filesize($localPath)`. A mismatch or a storage exception fails the run, and the local dump is deleted **only after** that check passes.
2. **The dump must be proven readable before it leaves the host.** Three checks, all local: the TOC parses (`--list` exit 0), every data block is read and decompressed (`pg_restore --data-only -f /dev/null` exit 0), and the TOC's `TABLE DATA` entry count equals the number of public tables counted in the dump's own snapshot. A dump that fails any of them is never uploaded and is deleted, because it is partial by definition.
3. **This is fault detection, not tamper resistance.** Content equality is proven where the bytes are read anyway — the restore drill — and the ADR says so plainly. An actor holding the R2 key can rewrite an object and its metadata; preventing that needs a scoped token with no delete right and Object Lock, which is its own decision (recorded below), not a claim this change makes.
4. **One owner per rule.** `BackupStore` is the only writer (upload, readback size, manifest write); `BackupRetention::plan()` is a pure function over parsed artifacts and is the only place that decides what may be deleted; `BackupPath` owns the key grammar and the namespace. The command composes these three and decides nothing itself, so "never report success without proof" and "never prune the object just written" are structural instead of checked.
5. **Retention is a policy over identified scheduled artifacts.** A prunable key matches `backups/scheduled/nakhoda-Ymd-His.dump`, is ordered by the timestamp parsed from that grammar (not by raw string sort), must have a positive size, is never the key just written, and a `delete()` that returns false fails the run instead of printing success. Manual checkpoints move to `backups/manual/`, which the weekly run neither counts nor prunes. The 10 legacy root objects are a documented one-time operator move, not something the weekly job does unattended.
6. **The failure surface is `->onFailure()` plus one stable log marker per stage.** `failed_jobs` is deliberately **not** part of the design: a scheduled command never reaches it. Each failure logs `backup.failed` with the stage and the artifact key, and `backup.stale` / `backup.legacy_orphans` cover the two states a run cannot otherwise express.
7. **A backup job that stops running must be visible.** A daily `backup:assert-fresh` fails when the newest scheduled artifact is older than one interval plus slack (8 days). Verifying artifacts cannot detect a job that never runs, and this repository has a recorded case of the scheduler not firing for weeks. This is the useful half of the "verify" idea; a separate read-only integrity command is deliberately not built (see rejected).
8. **A manifest is captured in the dump's own snapshot.** The run exports a snapshot, dumps with `--snapshot`, and records per-table counts, the public-table count, extension versions, index/constraint counts and the dump's sha256 as `<key>.json`. The drill compares the restored database to that manifest, never to live production: `messages`, `llm_usage_logs`, `notifications`, `re_ranker_logs` and `knowledge_audit_logs` grow continuously, so an exact comparison against the live source is guaranteed to fail on a correct restore and would train the operator to ignore the drill.
9. **Local staging is private and bounded.** Dumps are staged in `storage_path('app/backups/staging')` at 0700 with `umask(077)`, the newest failing dump is kept for inspection but older ones are pruned, and a partial file from a failed or timed-out `pg_dump` is deleted rather than left behind. A retained dump is a full copy of production data, including password hashes and every conversation.
10. **Nothing overwrites silently.** The key is minted by `BackupPath` and an existing key is refused, so a same-second manual run cannot replace an artifact that already passed verification.

### Acceptance

- RED first, on today's code: upload/readback size mismatch fails the run and keeps the local dump; a storage exception fails the run and does not prune; a TOC-valid but data-truncated dump is never uploaded; a `TABLE DATA` count below the public-table count is never uploaded; the prune refuses the key just written; the prune ignores non-grammar keys and manifests; a failed delete fails the run; a second run in the same second is refused; freshness older than 8 days fails `backup:assert-fresh`; a manifest is written with the dump's sha256 and the snapshot's counts.
- Measured, not assumed: the 60 % truncation experiment, the `template0` extension creation, the `doadmin` privilege facts, and the scheduler's absence from `failed_jobs`.
- Not proved by this ADR: no production run of the new command until a release is approved; no restore of any production artifact until the drill executes; no tamper resistance.

### Deliberately rejected

- **sha256 in object metadata as the identity proof.** It round-trips our own label; and it would push a provider-specific option through the abstraction for no verification value.
- **ETag as a standing equality check.** Correct today at 4 MB, wrong at 16 MB, and silently so.
- **A retry loop inside the command.** The schedule is weekly; a retried failure hides the class instead of reporting it.
- **`failed_jobs` as the failure record.** Structurally impossible for a scheduled command.
- **Raising `RETAIN_COUNT`, or keeping every artifact.** One does not fix identity, the other grows without bound.
- **A separate `backup:verify` command.** A read-only presence check cannot distinguish restorable from corrupt, the weekly run already inspects every scheduled object, and a third consumer is how a small contract becomes a parallel storage API.
- **`--clean --if-exists` in any restore recipe.** Restoring into an empty database has nothing to clean, and the flag is what makes a wrong `-d` look survivable while destroying it.
- **Verifying the restore inside the weekly command.** It needs `CREATEDB`, a scratch database and its own evidence format; bundling it would make a fail-closed write-path fix unreviewable.

### Residual risk recorded here, decided elsewhere

- The application connects as `doadmin`: cluster admin, `CREATEDB`, owner of every object. Any SQL-level defect or migration runs with those rights, and the backup credential is the same key that writes customer audio. A scoped R2 token (no delete on `backups/scheduled/`) plus a least-privilege application role are two separate changes with their own windows; this ADR does not pretend to close them.
- `pg_dump -F c` of one database carries no roles, tablespaces or `pg_hba`, and `pg_verifybackup` does not apply to it. A fresh-cluster recovery therefore includes a provision-and-repoint step that only a real drill on a fresh cluster can exercise.


## ADR-100: A release that moves the schema needs a verified checkpoint before it runs, or it does not run

**Status:** Accepted (2026-11-03) by the owner, who chose fail-closed deliberately over "warn and continue": the accepted cost is that a storage or database outage blocks releases, which is preferable to a migration with no restore point. Implementation, push/PR, merge and Forge activation are separate approvals; `docs/progress.md` owns the verification record. Extends ADR-099; supersedes nothing.

### Context

`docs/adr.md` ADR-099 made one artifact verifiable and made its restore path a procedure with evidence. Both were proved on 2026-11-03 with a production-source dump restored into an isolated scratch database. Neither put an artifact in front of a migration.

The Forge deploy script for this site is fifteen lines (re-read through the site-scoped API on 2026-11-03): create release, `composer install`, `npm ci || npm install`, `npm run build`, `artisan optimize`, `storage:link`, `artisan migrate --force`, activate, restart queues. There is no `artisan down`, no dump and no gate. A migration therefore runs against production with the newest restorable copy being whatever the weekly schedule last wrote — up to seven days old — and a failed migration leaves committed changes behind while the previous release keeps serving. Reverting code does not revert data.

The obvious shortcut is to have the deploy call the command that already exists. That command is not a dump primitive: it composes namespace choice, key minting, archive proof, byte-equality on the stored object, manifest writing, retention pruning and legacy reporting. A deploy inheriting all six acquires four behaviours it must never have:

1. `--manual` writes to `backups/manual/`, which retention never prunes. Every merge to `main` deploys the backend, so that namespace would grow by one full copy of production (6.6 MB today) per release, forever.
2. Its prune deletes scheduled artifacts as a side effect of a release. A retention defect and a release failure would be one event.
3. The local filename is `basename($key)`, so the namespace is dropped. Two entry points starting in the same second — the weekly run and a deploy — pick the same staging path and write the same file.
4. `withoutOverlapping(120)` and `onOneServer()` in `routes/console.php` serialise the scheduler against itself only. A direct artisan invocation from a deploy is invisible to both, so nothing coordinates it with the weekly dump.

The root cause is ownership, not the missing line: the artifact sequence lives in the command body, so a second caller can only be added by duplicating the sequence or by inheriting the first caller's policy. ADR-099 decision 4 had already split the rules into one owner each — `BackupPath` (namespace and key grammar), `BackupStore` (the only writer, with byte-equality enforcement), `BackupRetention::plan()` (a pure function over identified artifacts) and the `BackupCatalog` contract (snapshot, describe, close) — which left the sequence itself, and two `Process` proof steps, as the only thing to move.

### Decisions

1. **One producer of a verified artifact.** `BackupArtifactCreator::create(namespace, deadlineSeconds)` runs snapshot → dump → describe → prove → store → manifest and returns a `BackupReceipt` (key, manifest key, bytes, sha256, snapshot). It owns no retention and no namespace choice. `backup:database` keeps exactly the decisions that are its own — which namespace, whether to prune, legacy reporting — and its console output and production behaviour are unchanged. A failure carries its stage in `BackupFailed`, so every caller logs one vocabulary instead of reconstructing where it broke.

2. **The gate is fail-closed and lives immediately before the migration.** `backup:pre-migration` exits non-zero unless a verified checkpoint exists, and the deploy script runs it before `artisan migrate --force`. A non-zero exit stops the release before the schema moves: the previous release keeps serving and the data still matches it. This is the reason the owner chose it over a warning that only a human reads.

3. **No pending migration means no artifact.** Candidate filenames come from the migrator's registered paths plus `database/migrations` — the same set `migrate` composes — and are compared with the repository's recorded names. Migration PHP is never included: the gate must not execute the code it exists to protect, and a migration that throws on include would otherwise fail the release it was meant to guard. A missing repository, an unreadable table or no visible files all answer "pending", because skipping a checkpoint is the only answer that can be wrong silently.

4. **One process-lifetime mutex for every entry point.** `BackupLock` takes a non-blocking `flock` on a shared-storage path before anything is read; failure exits non-zero and writes nothing. This covers the weekly run, an operator checkpoint and the deployment gate on this single-host deployment. It is deliberately not a distributed lock: a second backup host needs its own coordination decision, and the lock path must be proved writable and shared on the host before activation.

5. **Each attempt stages in its own directory.** The local dump path is derived from an attempt directory, not from the key's basename, so two entry points minting the same second cannot share a file. A kept dump (one that passed verification but failed to upload) stays inside its attempt directory as evidence, and the existing bounded staging rule still ages kept dumps out.

6. **One deadline for the whole checkpoint.** `backup.gate_deadline_seconds` (180 by default) is propagated to every stage as the smaller of that stage's own ceiling and the time left, and a stage that starts with no budget left fails the run. Forge records a ten-minute deployment limit, so a gate that could spend 600 seconds on a dump would overrun the deployment window; the budget makes that a reported failure instead of a timeout nobody attributes.

7. **Checkpoint retention is its own command, outside the release path.** `backup:prune-checkpoints` (daily, 07:30) keeps the newest eight artifacts in `backups/pre-migration/` and deletes older pairs with their manifests. The gate never prunes: a retention defect must not be able to fail a release, and a release must not be able to delete a recovery copy it did not create. The scheduled and manual namespaces are untouched by it.

8. **The release record names its restore point.** The receipt is printed to the console, which the Forge deployment record keeps, and logged as `backup.checkpoint_created` with key, bytes and sha256. After a release, the checkpoint that protects it is a named artifact rather than an inference from a timestamp.

### Acceptance

- RED first, on the pre-change tree: no pending migration writes no artifact and runs no process; a pending migration writes exactly one verified artifact into `backups/pre-migration/` with its manifest; an archive that fails the data-section read fails the run, creates nothing and logs `backup.failed` at stage `verify`; a second concurrent run refuses the lock, writes nothing and logs stage `lock`; the gate prunes neither namespace; the dump timeout is bounded by the configured deadline; two entry points on the same second dump to different local files; pruning keeps the newest eight checkpoints with their manifests and touches neither the scheduled nor the manual namespace.
- Detection's fail-closed direction is asserted directly: absent repository ⇒ pending; empty repository with shipped files ⇒ pending; every file recorded ⇒ nothing pending; a migration file that throws when included is never included.
- Every decision above is proved by mutation, not by a green suite: returning success on failure, skipping the lock, ignoring pending detection, ignoring the deadline, sharing the staging path and pruning one artifact too many each turn their named test red, and the reverted tree is green again.
- A checkpoint is a recovery point at snapshot time, not a zero-loss guarantee: writes accepted after the snapshot are lost by a whole-database restore, and restoring live data remains a separate incident operation with its own approval.
- Not proved by this ADR: no production run of the gate, no deploy-script change, no activation. The deploy script is a Forge-side write and needs its own approval and readback.

### Deliberately rejected

- **The deploy calling `backup:database --manual`.** Cheaper by roughly two thirds, and it inherits the four behaviours in Context: unbounded manual artifacts, pruning as a release side effect, a shared staging basename, and no coordination with the scheduler. That is patchwork with a known expiry date, paid on the first release that fails.
- **Warn and continue.** A warning in a deployment log is not a decision point; the migration proceeds either way.
- **Automatic restore on a failed migration.** Restoring live data must contain writes and reconcile post-snapshot activity; an automatic one turns a failed release into data loss.
- **A database advisory lock for the mutex.** A session lock is released when the connection ends, and Laravel reconnects transparently outside transactions, so it would need additional failure machinery to mean what a file lock means for free on one host.
- **Detecting pending work by parsing `migrate:status`, or by a `--pretend` run.** Both load migration PHP and both make the gate's answer depend on a formatted table.
- **Retention inside the release path, or a "skip backup" flag.** One couples two failures; the other reintroduces the defect the gate exists to prevent.
- **A generic backup workflow engine, a second store, or a second uploader.** ADR-099's split already gives each rule one owner; this ADR adds a caller, not a parallel pipeline.

### Residual risk and not proved here

- Same-cluster restore limits are unchanged from ADR-099: roles, tablespaces and `pg_hba` are outside `pg_dump -F c`, so a fresh-cluster recovery is still its own exercise, TLS is still `prefer`, and provider-side recovery history is not erased.
- R2 tamper resistance is unchanged: an actor holding the key can rewrite an object and its metadata. A scoped token without delete, and Object Lock, remain separate decisions.
- An abandoned attempt's local leftovers are bounded by the existing staging rule, not by an explicit 24-hour sweep; a killed process can leave one attempt directory until the next kept-dump prune.
- Nothing here reopens the recorded "no staging environment" decision (ADR-065 #8), and no maintenance mode, PITR, or zero-downtime claim is made.

## ADR-101: Analyze a Recording is transcribed in one request, and the speaker roles come from the provider

**Status:** Accepted and **released** (2026-11-04) — PR #113, squash merge `7687cab`, Forge deployment `82081218` finished at that commit, five of five post-merge checks green, backend suite 1257/1257 (4888 assertions) before merge. Exercised once in production by a real upload (recording 63): the first turn is `[Klien]` and the owner reports the first five minutes match what was said. Still unproved: word error rate, a 90-minute single request, a three-voice meeting. Accepted by the owner after a measured audit of one real 20.5-minute
Malay recording (Kelantanese accent). Implementation, push/PR, merge and Forge activation stay
separate approvals; `docs/progress.md` owns the verification record. Extends ADR-086; supersedes
nothing.

### Context

`ElevenLabsTranscriptionService` split every recording at 600 seconds and sent each segment as
its own request, then labelled `speaker_0` as `[Ejen]` and every other speaker id as `[Klien]`.
Measured on one production-shaped recording (evidence:
`C:/Users/User/.config/nakhoda/audits/2026-11-04-recording-accuracy/`):

1. **Who-said-what inverted for half the meeting.** Each segment's diarization restarts, so
   `speaker_0` in segment 0 and `speaker_0` in segment 1 are not the same person. Word-level
   alignment against a single-request transcript shows segment 1 flipped relative to segments 0
   and 2. The client spoke first in this recording — confirmed by the owner — so minutes 0-10 and
   the final 30 seconds stored the client's words as the agent's. Stage 2 grades the agent from
   those labels, so pillar 1 (discovery) and the closing were scored from the client's speech.
2. **The language hint was never sent.** Each 10-minute segment came back `ind` (Indonesian,
   probability 0.45-0.56) for Malay with a Kelantanese accent; the whole file came back `msa`,
   and with an explicit `language_code=ms` the probability was 1.00. ADR-084 had already recorded
   the same failure mode for the dormant DeepInfra path.
3. **The split lost content.** 3787 words versus 3863 for one request, and the 30-second final
   segment produced a 163-word fragment its neighbours do not support.
4. **Stage 1 does not repair it.** The same prompt and `gpt-4o` inherited the inversion in the
   production transcript and mislabelled a clear agent explanation in the whole-file version. An
   LLM re-guessing roles from content is not an anchor.
5. **The provider can label the roles itself.** With `detect_speaker_roles=true` the response
   returns `speaker_id` values `agent` and `customer`, and on this recording the assignment was
   correct from the first word.

### Decision

1. **One request per recording.** The prepared (mono 96 kbps MP3) file is sent whole, up to the
   existing 90-minute cap. The 600-second split, its chunk-cleanup path and
   `RecordingProcessingPolicy::MAX_CHUNKS` are removed rather than kept as a fallback branch.
2. **The speaker role comes from the provider.** The request carries `detect_speaker_roles=true`;
   the mapping is `agent -> [Ejen]`, `customer -> [Klien]`, and any other speaker id is folded
   into `[Klien]` while `recording.extra_speakers` logs the distinct count. The label is never
   derived from the order of the speaker ids.
3. **A response without a role fails closed.** If neither `agent` nor `customer` appears in the
   words, the job throws instead of storing a guessed transcript. A recording can fail visibly;
   it must not be coached from a transcript nobody verified.
4. **The call carries the language and the domain vocabulary.** `language_code` is the
   organization's first enabled language, falling back to `config('recording.language_default')`
   (`ms`). `config('recording.php')` holds the keyterm list; each term is sent as its own
   `keyterms` field.
5. **`num_speakers` is not sent.** It made no measurable difference to the diarization on the
   audited file, and pinning it to 2 would merge a rare third voice into one of two roles.

### Alternatives rejected

- **A confirmation screen ("which voice is you?"), stored on the row.** Rejected because the
  provider already returned the correct roles from the first word on the audited recording, and
  the screen adds a step to every upload forever to solve a problem that is now solved upstream.
  It remains the fallback if role detection proves unreliable in production.
- **Keep splitting, add overlap, reconcile identities afterwards.** Rejected: reconciliation
  still guesses, it keeps two code paths that behave differently, and it leaves the language
  detection running on slices.
- **Force `num_speakers=2`.** Rejected: no measured benefit, and it hides a third voice.
- **Fall back to `speaker_0 -> [Ejen]` when roles are missing.** Rejected: that is exactly the
  rule this ADR removes, and it would silently reintroduce the inversion.

### Consequences

- Cost: keyterms add 20% to the transcription call (~USD0.26/hour of audio at the recorded rate);
  the role flag's billing effect is not yet confirmed from an invoice.
- One long request per recording instead of N short ones. Proven at 20.5 minutes (one request,
  ~1-2 minutes wall clock); a 90-minute request is untested and is the first thing to watch on
  the next long upload.
- The dormant `OpenAiTranscriptionService` and `DeepInfraTranscriptionService` keep their own
  chunking. They are not wired to this path (ADR-086 #2); re-activating either would need the
  same treatment.
- `recording_analyses` gains no column and no migration: the transcript stays text, and the role
  vocabulary does not change.
- A provider regression that stops returning roles now fails recordings visibly instead of
  quietly inverting them.

### Acceptance criteria

- Backend suite green, including: one request for a 20-minute file, a client-first transcript
  labelled `[Klien]`, a response without roles failing closed, and the language/keyterm payload.
- Re-running the audited recording through the patched service reproduces the role-correct
  transcript (client-first labelled `[Klien]`), and Stage 1 quotes the agent's tax explanation as
  `[Ejen]`.
- After release: one real upload by an agent produces a transcript whose first speaker matches
  who actually spoke first.

### Non-goals

- Storing word timestamps (needs a storage decision: ~4 MB per 90-minute row).
- A per-organization keyterm management UI.
- Dialect-aware model evaluation (Kelantanese-accented Malay remains an acoustic problem; the
  gadgets/recorders question is separate and unpurchased).
- A distinct label for a third speaker.
- Any change to the Stage 1 or Stage 2 prompts.

### Not proved here

- Word error rate: there is no human reference transcript, so every accuracy statement is a
  comparison between arms.
- A 90-minute single request, and a meeting with three or more voices.
- That role detection is stable across accents and recording conditions beyond this one file.

---

## ADR-102: JW Calculators — Life First v2 parametric rate engine (`src/lib/tools/lifeFirst/`) & `test:tools` CI gate

**Status:** Accepted (2026-12-01, supersedes ADR-046 #4 verbatim static lookup for Life First).

### Context

`ADR-046 #4` initially ported `tslagroup.my`'s `price-checker.html` verbatim into `lifeFirstData.ts`, which had four concrete limitations confirmed against the live `/tools` deployment and official agency sheet:
- Covered Female only, fixed birth-year keys (`1967–1994`) with no Male table, no direct age (`17–60`) entry, and one `"Coming Soon"` gap (`1973`, `80+80`).
- Combined `BASE PLAN + HAJJ RIDER` into a single opaque price string, omitting `CI Rider`, `CI Waiver`, and `ADD Rider (+RM50k)`, and omitting the `+RM50k` ADD coverage from `Hibah` display.
- Mixed rate strings with UI rendering and carried zero automated regression tests.

### Decision

1. **Separate pure calculation domain from React UI (`frontend/src/lib/tools/lifeFirst/`):**
   - `rates.ts` stores normalized per-age parameters for both `female` and `male` across ages `17–60` (`baseAnnualPer1k`, `hajjAnnualPer1k`, `ciRiderMonthly`, `waiverRate`, `presetBaseK: [b1, b2, b3]`) and a shared 6-band `getAddRiderMonthly(age)` lookup (`17`, `18–25`, `26–35`, `36–45`, `46–55`, `56–60`).
   - Two verified source CSV errata are corrected in `rates.ts`: Female age `47` option 3 `HIBAH` (`25000` -> `250000`, `Base_k = 100k`) and Male age `22` option 1 `HIBAH` (`210000` -> `190000`, `Base_k = 90k`).
2. **Deterministic parametric formula (`engine.ts`):**
   - `Base Plan = round2((baseAnnualPer1k × baseK) / 12)`
   - `Hajj Rider = round2((hajjAnnualPer1k × hajjK) / 12)` (Bonus Cash Benefit = `3% × Hajj Sum Covered`)
   - `CI Waiver = round2(waiverRate × (Base Plan + Hajj Rider + ADD Rider))` — dynamically excludes `CI Rider` itself and recomputes accurately when riders or custom sums are toggled.
   - `Hibah Total = Base Sum Covered + Hajj Sum Covered + ADD Sum Covered`.
3. **UI & shared shell (`ToolCard.tsx`, `LifeFirstCalculator.tsx`):** Support Female & Male, primary input by Age (`17–60`) with optional Birth Year conversion, 3 official preset tiers plus Custom Sum Covered (`50k–500k` Base, `50k–250k` Hajj), independent toggles for all 4 riders, line-by-line monthly breakdown via `ResultCard`/`ResultRow`, updated WhatsApp summary, and delete legacy `lifeFirstData.ts`.
4. **Automated regression gate in CI:** Add `frontend/tests/tools-life-first.test.cjs` verifying all 264 rows of the official rate sheet (`<= RM0.015` component rounding tolerance), rider toggles, age/birth-year validation, and custom sum clamping; wire `npm run test:tools` into `Frontend (Next.js)` in `.github/workflows/ci.yml`.

### Consequences

- Establishes `frontend/src/lib/tools/` + `ToolCard.tsx` + `npm run test:tools` as the shared foundation for modularizing the remaining 8 `/tools` calculators in the follow-up PR.
- Zero backend changes required (`jw_calculators` remains pure client-side per `ADR-046 #3`).

---

## ADR-103: Correct manual subscription payments with an append-only audit trail

**Status:** Released in [#124](https://github.com/farresyh/nakhoda/pull/124). Corrections retain the audit trail.

### Context

The Console only recorded new payments. A wrong tier or date range forced operators to add another row, sometimes for the exact same period. This obscured which record reflected the payment and made live limits easy to misread. ADR-044's separation of access from billing and ADR-065's existing tier application remain in force.

### Decision

- A platform administrator corrects tier or dates on the original payment. Each correction or void requires an explicit reason and the last read revision. The old values, new values, operator and time are recorded separately in an append-only audit event. Do not overwrite the amount or receipt, hard-delete a payment, issue a refund or repair legacy rows automatically.
- Record, correct and void use one transactional billing module and lock the organization first. Reject stale changes and prevent creating another active payment for the exact same period. Existing duplicate rows are not changed by this release. A date correction may not create an exact duplicate.
- Preserve entitlement ownership under the existing workflow: the latest recorded active payment (by insertion identity, not editable dates) is authoritative only when the stored tier and default limits still match it. Historical corrections do not change current limits. Reject ambiguous overrides rather than overwriting them. Voiding the latest active payment is allowed only when its next active replacement matches period, tier and amount; never infer a fallback. Access state and manual suspension remain separate.
- Display coverage as a read-only projection of non-void payment periods in Malaysia time. Only overlapping/adjacent periods extend current coverage. Separately identify upcoming periods, gaps, ended trials and no-payment records. Due soon means today through day seven inclusive. Reporting does not affect entitlements, storage retention or the existing trial job.

### Rollout and recovery

Use additive fields/table/index and no historical reconciliation or backfill. Apply ADR-100's verified pre-migration checkpoint and separately approve production release. Use a disposable PostgreSQL environment and the required CI for both contracts and migration behavior before an approved merge. Validate older API responses during rolling frontend deploy. If a rollback is needed after corrections exist, roll back the application under review and keep the additive schema/audit events; the migration refuses to drop an audit ledger containing events. Do not run old manual billing operations until their treatment of corrected/voided records has been reviewed.

## ADR-104: Attach a missing receipt without another payment or mutable evidence

**Status:** Merged in [#125](https://github.com/farresyh/nakhoda/pull/125).

ADR-065 §11 allows an operator to receive a receipt after recording a manual payment. ADR-103 forbids overwriting an existing receipt during correction. Restore the missing attach-once operation on the original, non-void payment, not a second payment, a replacement, or a tier/date change.

- Use the existing private R2 disk and signed browser PUT/download pattern. New uploads use payment- and operator-scoped dated staging keys. Validate actual file size and format (PDF, JPEG, PNG; 5 MiB); seal accepted bytes to a fresh, private, server-only key, so reusing a still-valid PUT URL cannot alter an attached receipt. Existing receipt workflows and links stay unchanged.
- Do storage I/O outside the billing lock. Lock organization then payment; verify the revision and absent receipt again, and commit the reference, next revision and one distinct `receipt_attached` event together. Record only receipt presence before/after, attributed to the operator; no object keys, URLs, filenames or contents in the ledger. A lost response requires refreshing history, not another automatic submit.
- Clean a known losing attempt's unlinked copy. A database connection loss at commit can leave an unreferenced private copy: log `payment_receipt.commit_unconfirmed` with only the payment ID for manual reconciliation, never delete a potentially committed receipt. Successful staging is removed immediately. The hourly, bounded `receipts:prune-uploads` only visits expired UTC date partitions under `receipt-uploads/`; it cannot walk or delete finalized assets.
- Extend only the existing audit action constraint. Existing entries remain intact; schema downgrade refuses to discard receipt history. A new UI hides Add unless its backend advertises capability, and an old client does not receive receipt events it would mislabel as voids. For rollback after a real attachment, preserve the schema and compatible reader; do not deploy an old UI plus an old API that mislabels these events.
- No gateway integration, duplicate reconciliation, receipt removal, access/status, tier, quota or amount change. ADR-100's fail-closed pre-migration checkpoint and an explicit release decision remain required.

## ADR-105: Page the platform organization directory without dropping exact payment coverage

**Status:** Merged in [#126](https://github.com/farresyh/nakhoda/pull/126).

**Decision:** Keep ADR-044's platform-admin-only, read-only organization list. Requests with
`directory=1` opt into bounded server pages (10, 25, 50), literal case-insensitive
`search` by name or code, allowlisted `sort`/`direction` with ID tie-break, and
`coverage` from the existing display vocabulary. The new `directory` response
metadata carries `total` after that filter, and `search_total`/`coverage_counts` **before**
it across the complete search cohort. No access or payment records are changed.

Use one shared read projection for legacy and paginated lists. The database groups
adjacent/overlapping non-voided payment intervals and retrieves the most recent
past end through the existing index. Date and trial decisions use the same
Malaysia clock for all rows and exact counts. Compute the page and facets in one
SQL statement; counting only current-page rows hides organizations that need
attention. No new index, materialized state, migration or scheduler.

**Deployment compatibility:** Requests without the opt-in flag still receive the
complete previous `organizations` payload. When a newer frontend receives that
legacy payload from an older Forge API, it applies the same controls to the legacy
rows in the browser. The fallback is used only when `directory` metadata is absent,
not for a failed request. The permanent path never transfers all organizations to
the browser. This enables either deployment or code rollback order with no data
migration.

**Trade-off:** Exact facets must still evaluate the searched cohort; response size
is bounded but database work is not independent of the number of matches. Search
is explicitly submitted so that work does not run at every keystroke. Benchmark
synthetic workloads and inspect real read latency before adding indices or a
persisted coverage projection.

## ADR-107: Bound Client Tracker reads without making import depend on a page

**Status:** Merged in [#127](https://github.com/farresyh/nakhoda/pull/127).

**Decision:** Supersede only ADR-077 §5's client-side pagination decision. Keep the
same Client Tracker visibility, detail fields, and owner-only actions. Opt-in
directory reads apply case-insensitive literal search, filters and a stable
allowlisted sort before selecting a page (10, 25 or 50). Desktop and phone use
the same query and paging state. Without the opt-in flag, the endpoint keeps
its previous response shape for an older deployed frontend. When the older
backend ignores the opt-in, the new frontend bounds the rendered page locally.

Import never uses the current page for duplicate preview. It requests only
the ICs mapped from the file in batches of at most 500, through an authenticated
read-only POST so identifiers do not appear in the route or query string. The
API returns only matching visible rows' identity fields. Prefer an owned match
first, with highest ID as a deterministic tie-break among matches of the same
ownership. The submit handler rechecks owned matches and validates again as in
ADR-083. No existing duplicates are reconciled or deleted. Preview failures
stay visible and prevent submission until a retry; an absent preview route is
a temporary rolling-release fallback to the explicit legacy full-list read,
never a fallback for ordinary errors.

New manual client records default to today's date in Malaysia each time Add
Client opens; stored dates, edit behavior and imported dates stay untouched.
No migration or production-data operation is required.

---

## ADR-106 — Recover one roleplay turn without duplicating either message

**Status:** Merged in [#128](https://github.com/farresyh/nakhoda/pull/128).
**Context:** A transient failure saving the generated reply left the agent text
committed. An ordinary retry ran generation again and appended a second copy
of the agent text. This was observed against local Laravel/PostgreSQL with a
simulated provider. ADR-026's separate writes per turn caused that ambiguity.

**Decision:** For a normal roleplay turn, the browser assigns a UUID and reuses
it for that same logical send. Laravel scopes it to the agent's session, admits
one leased attempt before any generation, durably stages a successful reply,
and atomically publishes the message pair. A stored result is recoverable by
the same UUID without generation, including after the HTTP response is lost.
A local refresh can recover the pending send from the session API rather than
putting message text into browser storage. Session end/restart fence late writes.
The existing session-based monthly allowance, On-the-Spot committed-turn limit
and phase/provider choice do not change. The per-agent burst limit admits
generation attempts, not storage retries or replays.

**Trade-off:** Synchronous generation and its time budget remain. The database
lock is never held during an external call. An upstream result lost before
durable staging may require a new attempt after lease expiry; exactly-once
external charging is not claimed. A staged result is never silently regenerated
with the same identity. No background paid retry, queue or provider change.
The opening line and standalone coaching report are separate flows.

**Rollout:** The added table and server-only operations require no backfill.
Old browser bundles may continue on the legacy route; the same new backend
protects newer turns and preserves the response shape. Deploy backend first
where possible. An updated route facing an older API fails before provider work;
new bundles use a distinct versioned path, never an unsafe older handler.
Retain the ledger for rollback; do not migrate it down after use. The PostgreSQL
DDL limits time spent waiting for locks on referenced tables. After traffic
starts on the new protocol, prefer a forward code fix that leaves its API
available so pending sends remain recoverable. Old bundles on the new backend
cannot displace a recoverable v1 turn; refresh onto the new bundle to retry it.
A full rollback of both applications keeps the completed transcript rows and
the inactive ledger, and must not be interpreted as re-enabling automatic
recovery in the old app. On roll-forward, a pending reply is resumed only if
the session is active and its saved history boundary still matches.

## ADR-108: Preview paid subscription expiry without changing access

**Status:** Merged in [#129](https://github.com/farresyh/nakhoda/pull/129). Read-only preview; enforcement is a separate decision (ADR-109).

**Decision:** Keep ADR-044 #8/#9 unchanged. Only the existing unpaid-trial job
can automatically suspend. Offer a platform-admin-only preview from recorded
payment coverage so the operator can reconcile a complete billing cycle
before considering a different policy. It does not send a notification,
write history, change a plan or account, schedule a job, or supply a mutation
endpoint. Renewals and payments not recorded in Nakhoda are not visible.

Use the same inclusive Malaysian date and non-void contiguous-coverage rules
as ADR-105. A selected 0–30-day grace period is a simulation input only;
seven days is the initial view, not a product default for suspension. If a
record covers through the 12th, the first candidate day is the 13th at zero
grace or the 20th at seven days.

Classify inactive access as already suspended without assuming its cause.
Require an active account, consistent paid billing state and valid recorded
past coverage with no recorded future renewal to enter grace or become a
candidate. Current or adjacent renewed coverage is covered. A recorded gap,
future-only period, contradictory non-void tiers on the same dates, invalid
dates or inconsistent billing/history warrants review. Unpaid trials and
organizations without a paid subscription are not applicable; paid states
without supporting records warrant review. An overdue trial with only voided
history is also ambiguous. Voids cannot provide coverage or create
conflicting-tier evidence.

**Consequence:** One read-only statement derives totals and a filtered
25-row page from one date and database snapshot. Return only organization
identity, classification/reason and coverage dates; no payment amounts,
receipts or user/contact data. No migration, policy change or production
execution is implied by building this preview. Reconciliation and any later
access policy remain separate operator decisions.

## ADR-109: Enforce recorded paid expiry with opt-in access ownership

**Status:** Released in [#129](https://github.com/farresyh/nakhoda/pull/129). Disabled by default in code; deployment and per-environment activation are separate. See [current state](progress.md) for the last verified production setting.

**Decision:** Supersede ADR-044 #8 only when the paid expiry flag is
enabled. Keep the existing unpaid-trial task unchanged. Malaysia calendar
coverage is inclusive: an account covered through the 12th first becomes
eligible on the 13th at zero grace. A confirmed future renewal after a gap
does not cover the gap; auto-restore only when that recorded period starts.
Unreliable billing state, missing or invalid history, contradictory tiers
for the same non-void dates, and future-only coverage do not justify
suspension. Off-system receipts or promised renewals are not visible.

Preview and enforcement share the ledger assessment. The preview remains
read-only; it defaults to zero and still accepts explicit legacy grace
simulation inputs. The automatic workflow never uses a positive grace.

A separate append-only access event records each system transition. Only
the latest paid-expiry suspension event can authorize automatic reactivation
and only when valid coverage includes the current Malaysia date. Existing
unattributed suspensions are never lifted automatically. Manual suspend
takes ownership away from automation. A deliberate manual restore keeps the
same lapsed paid-through date exempt; a genuinely later lapse is reassessed.
Payment recording, correction, and void can restore confirmed coverage under
the same organization row lock; only the sweep can suspend automatically.
Neither workflow edits payment amounts, receipts, dates, quotas, or billing state.

**Consequence:** The `platform:reconcile-paid-subscriptions` command is
dry-run unless explicitly invoked with `--apply`. A real application also
requires `PAID_SUBSCRIPTION_EXPIRY_ENABLED=true`; neither the scheduler
entry nor automatic restoration is active by default. When enabled, a
per-minute tick includes Malaysia midnight and catches up missed ticks,
newly effective renewals, and batches beyond the limit of 100. Each row
is rechecked in a transaction under the billing lock; PostgreSQL skips
rows being edited so another tick can reconcile them. Exact execution time
depends on the scheduler and work backlog, not just the calendar.

The migration is additive; no original records are backfilled or changed.
Disabling pauses both automatic outcomes, not existing account status.
Manual controls remain available. Do not remove the provenance table after
it has recorded an event: schema rollback is intentionally refused then.

---

## ADR-110 — Serve only current, approved answer evidence

**Status:** Merged in [#130](https://github.com/farresyh/nakhoda/pull/130).

A single item's approval, edits, withdrawal, and index finalization serialize
on the item row. Previously approved version content remains immutable even
after withdrawal or restore; a later edited draft requires explicit approval.
Embeddings are prepared outside the lock and the job compares the current
approved inputs before an atomic swap and retired-chunk cleanup. Previously
queued jobs use the same service; their old superseded-version payload is
not an instruction to delete a version. A preparation failure or an
interrupted replacement transaction does not replace the existing index.
Include the queue-worker recycle in the normal release. No global rebuild
or data backfill is part of a release.

The existing organization/sharing-group, product, and category scope applies
to FAQ and vector retrieval. Exact or near FAQ matching only short-circuits
with a nonblank approved example. Phrasing variants are search hints, not
evidence on which to generate an answer; indexed history is not backfilled
or rewritten just to change that rule. Normal chunk reads, including a pick
from an earlier disambiguation list, share current-published eligibility.

The replacement remains invisible until explicitly published. If that
version is not indexed yet, do not answer from its superseded chunks; use
the existing clarification or insufficient-evidence outcome. A failed
publication job is recoverable with the existing queue retry or one-version
rebuild; do not fall back to the retired source. Historical answers and
the citation rules for already-started turns are unchanged.
This tightens ADR-021, ADR-023, ADR-030, ADR-080, and ADR-096 without
introducing new selectors, permissions, provider settings, or a migration.
## ADR-111: Account setup belongs to the recipient

**Status:** Merged in [#131](https://github.com/farresyh/nakhoda/pull/131). Supersedes reusable temporary-password delivery and operator fallback in ADR-065; extends the broker-backed recovery flow in ADR-068. Scope is provisioning, recovery and first login, not MFA or new roles.

**Decision:** Leaders still invite their own agents, and console administrators still
create organizations and send access resets. Use the existing Laravel database
password broker and one reset page for both invitations and resets instead of a
second token table or a password shared with the issuer. Links expire after the
configured broker window (currently 60 minutes), are stored hashed, and authorize
only the named recipient to set a password once. The broker throttles repeat sends.
Serialize issue, redemption, identity update and password changes per user; clearing
tokens on address change avoids carrying a link into another inbox. A rejected
password choice does not consume a valid link. Do not email or expose reusable
passwords. Trusted operator bootstrap via the console command remains separate.

Commit account and billing actions before trying delivery. The authorized issuer
sees delivery state, not a credential. A send failure is recoverable by sending
another link after the throttle; it must not undo the account or prompt a duplicate.
Public forgot-password replies use the same generic text. Do not fall back to logging
message bodies or include transport details or tokens in application error messages.
Mail acceptance is not proof of delivery into a recipient's inbox.

**Session contract:** For legacy users still marked for a password change, permit
only the minimum session profile, password setup/recovery and sign-out; product
routes stay behind the Laravel readiness gate. Use that same readiness state for
Next handlers that previously relied on the onboarding-safe session profile.
Existing active-account, organization and role checks still apply. A successful
replacement invalidates outstanding tokens and older sessions for that user only;
an authenticated password change rotates and retains the requesting session. The
additive session version defaults to zero, preserving ordinary pre-release sessions.
Merely asking for an email does not invalidate the recipient's current password.

**Operational consequences:** Keep the existing recovery URL shape so previously
issued, still-valid links work. Recovery pages are available even while signed in;
clear the query after reading it, prevent caching and set a no-referrer policy.
Infrastructure should not log credential query strings. Refreshing the form after
its URL has been cleared may require reopening the email. See the deploy runbook
for migration order, mixed-version behavior and rollback limits.

## ADR-112: Clarify unspecified plan before using plan-specific facts

**Status:** Merged in [#132](https://github.com/farresyh/nakhoda/pull/132). Knowledge Assistant only.

The synthetic provider benchmark found that retrieval could return the right clause for a
named plan yet still invite an incorrect assumption on unnamed plans. The ranker owns
one structured decision: answer, clarify product, or insufficient evidence. Only a valid
answer decision can endorse retrieved indices; a safe non-answer can never endorse a
chunk. Non-answer labels are optional, and a complete nonblank set is needed before
showing choices. Missing-plan clarification reuses the existing insufficient response and
leader review flow. It asks for the question again with the plan name, so it does not assume
an insufficient response was saved as usable conversation memory.

This is a frontend-only change: no migration, provider swap, embedding model change,
new product picker or extra model pass. On 30 fictional questions with the configured
embedding and completion models, the clause was first for 18/18 answerable questions
and 17/18 passed strict grading both before and after. Unsupported plan assumptions fell
from 5/12 to 0/12, with zero failed turns on the final candidate. Seven additional held-out
questions verified general guidance, single/multi-plan requests and safe clarification with
pre-supplied evidence. Sending a form is not proof it was received, and this subtle
distinction still needs attention in model-generated answers. No customer data, live
knowledge edits, or production inference were used for the benchmark.

## ADR-113 — Explicit renewal receipt deadline, separate from generated answers (2026-12-13)

**Status:** Released in [#133](https://github.com/farresyh/nakhoda/pull/133). Follow-up [#134](https://github.com/farresyh/nakhoda/pull/134) shows the cutoff when expiry is entered.

**Decision.** Model only one rule family in this slice: provider receipt at least N calendar days before expiry. The versioned integer is the authoritative input; the server renders its approved text. Leaders use the existing draft/publish/withdraw lifecycle. A dedicated rule is chosen deliberately in the assistant's separate deadline checker. The server checks current, approved, visible knowledge and the selected version number before evaluating the two dates the agent confirms. Neither the request nor an AI model provides the rule. The response describes timing only, with the knowledge source and revision; it does not independently verify receipt or grant renewal.

**Boundaries.** No parsing old documents, indexing structured-only rules into ordinary chat, automatic label or source rewrite, customer records, provider calls, or amendment to existing FAQ behavior. Reject conversion and merge of a dedicated rule, or relabelling it after approval. Withdrawn and stale sources cannot yield a result. The additive column defaults null and requires no content migration. Do not remove the column on rollback once structured rules exist: older code could treat their canonical prose as ordinary knowledge if a leader publishes or rebuilds them while rolled back. Withdraw structured items using the current release before considering such a rollback; retain the column and approved history.

**Validation.** Synthetic SQLite suite (1,334 tests / 5,918 assertions), focused PostgreSQL suite (4 tests / 121 assertions), 119 chat tests, type/lint gates, and a signed-in loopback browser run with actual Next.js and Laravel. Browser exercised leader draft and publish, agent missing receipt, exact cutoff, late receipt, 360px modal and blocked check after withdrawal. No customer data or inference requests.

## ADR-114: Align browser routing with the verified Laravel session (2026-12-14)

**Status:** Merged in [#135](https://github.com/farresyh/nakhoda/pull/135).

**Decision.** Laravel alone determines identity, account status, readiness and idle expiry. A single stateful response middleware sets or removes the existing encrypted HttpOnly routing hint based on the final web session; its lifetime and cookie scope match Laravel's session policy. Do not extend the configured idle time, introduce a remember-me credential, or keep a session alive with a timer.

Keep the coarse protected-route check from ADR-020/043, but supersede the cookie-only redirect away from the two public sign-in forms and the automatic logout when a profile read fails. A returning browser can ask Laravel to restore a missing hint; the presence of Sanctum's CSRF cookie is only a cue for that check, not an identity. A fresh public visitor does not fetch a profile. Both portal shells and the password-change route wait for a verified identity. A rejected session returns to the correct sign-in; an unavailable or unrecognizable response shows retry, renders no private UI and never calls logout. Explicit sign-out still invalidates the session; password recovery and role separation remain unchanged.

**Rollout.** No schema, environment, session-name or storage change; do not clear sessions. Deploy the backend before the frontend when release order is controllable. The old frontend recognizes the same hint. A new frontend paired briefly with the old backend cannot restore a missing hint until the new middleware is live. This does not resurrect expired sessions, promise persistence in a new/private profile, or change the policy for people who clear site data. Test using synthetic accounts only.

## ADR-115 — Verify the payer before interactive AI calls (2026-12-14)

**Status:** Merged in [#136](https://github.com/farresyh/nakhoda/pull/136). Supersedes only ADR-092’s transient credential-lookup fallback, not quota policy or cancellation deadlines.

**Decision.** Keep Laravel as the authority for the signed-in account, active organization, onboarding and configured funding mode. The existing internal credential response is the only positive authorization to choose a key for a Next.js provider call. Knowledge/Scenario Builder, ingestion and category administration use the same controller behind the existing Laravel leader middleware; ordinary member tools retain the original endpoint. Each operation declares the provider(s) it will need. Only an explicit platform response may select the existing platform key; BYOK requires the nonblank key for each requested provider. An unknown mode, unsuccessful lookup or malformed credential response stops paid preparation. Explicit refusals remain 401/403; an unavailable service does not tell the user to log in. No payer changes on errors, even briefly.

**Scope.** Preserve existing role, feature and quota decisions, provider/model choices, deadlines, replay and fenced recording recovery. No extra authorization round trip, new persisted fields, user session change or background queue cancellation. The existing member response is unchanged. Deploy the additive leader route first when possible: if the new frontend reaches an older backend, leader AI reports a temporary outage until the backend rolls out. It never retries using the member route. No production data or paid-provider call is needed to test the decision.

## ADR-116 — Recording-to-roleplay: reviewed fictional objection presets (2026-12-14)

**Status:** Released in [#139](https://github.com/farresyh/nakhoda/pull/139). A limited fictional practice flow, not the full coaching redesign.

**Decision.** Let a member launch one existing full customer Roleplay from a completed recording's objection card after reviewing a fictional preset and difficulty. Laravel owns the versioned presets. The request contains only the preset key and difficulty. Neither the recording ID nor any transcript, quote, AI-written finding, identity or product is copied, inferred or sent. Do not add a new model call to classify or draft the exercise. The first simulated-customer line is the previewed fictional line and is saved atomically with the session. Later turns follow the existing AI, grounding and coaching path.

**Why.** This turns feedback into practice without silently reusing private client data or creating shared scenario templates. It deliberately trades exact recreation for a clear, editable safe exercise. Structured options avoid the false assurance of regex-redacting free text. No leader dashboard, new access rule or automatic action.

**Compatibility.** A nullable versioned preset key distinguishes these sessions from a removed scenario; no backfill, no new Roleplay mode. Existing quota, owner/tenant scope, history, active restart and normal scenario flows stay in place. Presets are versioned so replay/restart does not silently change the exercise. Deploy the additive migration/backend before the frontend. An older frontend can still open the existing session route. A new frontend on an old backend cannot launch the new exercise; it reports a retryable load error rather than copying data or changing mode.

## ADR-117 — Commit instant FAQ answers with their source (2026-12-14)

**Status:** Released in [#137](https://github.com/farresyh/nakhoda/pull/137). Later [#138](https://github.com/farresyh/nakhoda/pull/138) retired the bridge after the paired rollout.

**Decision.** Extend the existing version-1 message completion to store a `gatekeeper_match` answer and its single visible FAQ-example source in the same row-locked transaction. Keep the status distinct from generated answers: normal instant behavior and quota classification do not change. An identical retry is a no-op; a different payload conflicts. A late failure may not clear a completed FAQ. Do not expose success until the server acknowledges the exact content. No model call is added to this write.

**Why.** The previous unversioned write completed the answer before a separate request attached the source. A brief outage in that second request therefore left a completed, unattributed answer in history while the agent saw a failure. Reordering requests leaves two writers and another partial state. Retire the split gatekeeper save instead of keeping a permanent bypass. Other instant statuses, published-knowledge selection, sharing rules, and generated-answer streaming stay on their existing paths.

**Compatibility and rollout.** No migration, backfill, repair of pre-existing history, or configuration change. During an old/new backend and frontend mismatch, exact FAQ saves fail closed rather than falling back to the split protocol; other chat flows do not use the new status. Coordinate deployments to minimize the mismatch window and verify a staged exact FAQ on the matching pair before approving rollout. Revert both applications together if required.

## ADR-118 — Drain the legacy FAQ writer in two releases (2026-12-14)

**Status:** Released in [#138](https://github.com/farresyh/nakhoda/pull/138). Phase 1 introduced the bridge; phase 2 retired it.

- **Phase 1:** Laravel advertises `chat_atomic_faq: true` with the write-ahead assistant row. The new Next.js uses one versioned write on an advertised backend, never downgrading on error. Only on an older backend without the capability, it attaches the source before finishing the FAQ. In parallel, the new backend permits the old Next.js order during the overlap; an already recorded FAQ source set is immutable (an identical legacy attach is a no-op).
- **Phase 2:** after both production applications match the phase-1 release and old in-flight requests have drained for at least the chat route's max runtime (300 seconds), remove frontend capability negotiation and both legacy FAQ write paths. Old Next.js phase 1 still reads the harmless capability advertisement when Laravel reaches phase 2 first; retaining that response key lets the final cutover and rollback remain compatible. Other instant replies and the streamed-answer protocol are unchanged. The reversible bridge is code only, not a flag or migration.
- This supersedes only the direct-rollout paragraph of ADR-117. Reverting phase 2 to its immediate parent restores the bridge if required; do not roll back only to a pre-phase-1 application. No historical rewrites, provider changes, or customer-data tests.

## ADR-119 — Approved Content is the evidence; customer wording is a script (2026-12-15)

**Status:** Released in [#140](https://github.com/farresyh/nakhoda/pull/140). Backend release [#141](https://github.com/farresyh/nakhoda/pull/141) and frontend release #140 implement the contract.

- **Problem.** A list of question variations and one example answer allowed unrelated questions (options, payment start, fees) to receive the same literal script. The same script could rank as a fact in semantic retrieval.
- **Decision.** Only published current Approved Content is evidence for generated answers, including selected-option rereads and Roleplay grounding. Existing stored script and wording chunks are not destroyed, so old versions and answer provenance remain intact. A direct script is reserved for a single in-scope exact authored phrase (case and surrounding whitespace ignored), with a nonblank example and neither product ID nor the official-fact flag. An ambiguous or ineligible match falls through to canonical search or clarification. Mark general factual entries as official facts; retain exact shortcut variants only when the example answers each one.
- **Boundaries.** The common backend filters evidence before ranking; browser/server consumers also reject legacy script chunks. Roleplay asks to skip the instant-chat script path, whose response would otherwise give it no evidence. The leader preview is a field review, not a live model test. No global role or sharing policy changes. Existing published/draft behavior and history stay intact.
- **Trade-off and checks.** Some former instant/near replies now cost a retrieval and an answer generation. Compare exact/ordinary product questions, unrelated intents, ambiguous matches, explicit official facts, historical options and at least one clean short script across both databases; use a bounded published-content production smoke only after a separately approved release. Use backend-first because an old backend can still return the prior instant FAQ behavior; preserve stored provenance during rollback.

## ADR-120 — Single-item saved draft test before publication (2026-12-17)

**Status:** Released in [#142](https://github.com/farresyh/nakhoda/pull/142).

- **Scope:** An owning leader can inspect unsaved fields as before, or test one explicitly saved, unpublished, ordinary draft. The question test is not an agent conversation, vector-search simulation, or global FAQ/instant-script lookup. Decline structured renewal rules and overlong content rather than silently truncating it.
- **Boundary:** Laravel supplies only versioned Approved Content excerpts, using the existing chunk policy. The owner receives a revision fingerprint tied to the editor's loaded record; before selection and again before returning a generated answer the server verifies that snapshot against the latest saved draft under the lifecycle lock. Do not hold the lock during inference. Shared readers get the published version only. No change to published retrieval eligibility.
- **Answer:** Reuse the Knowledge Assistant's gatekeeper, semantic sufficiency decision, language and factual answer instructions. Clarify or abstain without citations when unsupported. Citations are the selected server excerpts and saved version, not model-invented references. No web search, embeddings, conversation, unanswered-question records, publish, or customer-facing data writes. Only existing token usage reporting and rate-limit counters apply.
- **Cost and failure:** Reuse verified leader funding and the existing chat pool's blocked/bypass decision. Bound input and provider work per attempt (one selection and at most one completion, 1,000 question characters and 12,000 content characters, no provider retries). Rate-limit starts per leader and organization, separately from cheap final verification. Discard results when evidence changes or generation is incomplete. A draft test is not a guarantee of live whole-library ranking or of factual accuracy; the leader still reviews the excerpts and explicitly publishes.


## ADR-121 — Apply manual subscription tiers by service period, not by entry order (2026-12-17)

**Status:** Released in [#144](https://github.com/farresyh/nakhoda/pull/144). Extends ADR-103 without replacing the access policy in ADR-109. Enrollment is separate from deployment; see [current state](progress.md).

A January renewal may be paid in December. The receipt is real in December, but its tier is not. Deriving the tier from the last receipt would both downgrade early and misapply a late entry for an old service month.

- A service period is a pair of Malaysia calendar dates, both inclusive. Within a serialized billing transaction, an enrolled receipt covering today applies its tier; a completed period is ledger-only for **today's tier**; a future renewal schedules its tier. Historical payments still count in the independent coverage calculation. Existing paid subscribers may renew in advance. New paid organizations and trial-to-paid accounts must start with a period covering today; a future-only first subscription is not implemented. Rejecting it rolls back onboarding.
- The payment row, recording time, original receipt, amount and operator audit remain authoritative. One new empty table stores an explicit processing state. Its indexed due date is only a worker hint, re-written on date corrections and cleared on void. There is no migration/backfill of legacy entitlements. Once a managed receipt exists, the organization keeps using this policy.
- One transaction rechecks the ledger, service date, billing state, tier and custom quotas under the existing organization lock. Same-tier changes preserve custom limits; different-tier changes never silently replace manual limits. Fair-use settings and usage counters are not reset. Conflicting service tiers require correction, never a last-writer-wins rule. An older mistaken legacy duplicate may be voided if the later definitive record preserves the full period and live tier; the only applied lapse evidence is protected, even with a future receipt. Voiding does not refund or erase a receipt.
- The worker advances at the first successful scheduler tick on or after the start, only if still inside the service window. It skips locked organizations, catches up within a period, does not replay a period already over, and isolates conflicts for explicit review. This is a stored entitlement, not an exact-midnight request-time guarantee. Paid expiry is a separate switch; manual suspensions remain manual.
- See the [deployment runbook](deploy-runbook.md#manual-subscription-service-periods-adr-121) for the two release gates, mixed-writer/rollback constraint, visibility and recovery.

## ADR-122 — Explicit per-account ACP decisions (2026-12-18)

**Status:** Released in [#149](https://github.com/farresyh/nakhoda/pull/149). Code release and individual enrollment are separate; see [current state](progress.md).

Ordinary ACP enrollment still uses both organization modules. As an additive alternative, a platform administrator may explicitly grant or revoke ACP for one existing leader in an identified organization and its current sharing group. Joining a group, changing leader, or enabling ACP elsewhere never enrolls a member. Record each actual state change in an initially empty, indexed decision ledger, including its actor and original user/organization/group. An organization leaving its group closes outstanding decisions; a stale console form must not enroll against another group or override a newer decision. Do not put customer identifiers in source or migrate existing customers.

The verified Laravel session, active organization/account, completed credential setup and live role decide effective use. A recorded grant may be dormant during normal account restrictions; it does not reactivate an account. It never enables JW Calculators or rewrites the organization module array. Without JW, the named leader gets a single ACP option on desktop/mobile; an explicit ACP bookmark becomes unavailable after a fresh profile check if revoked, rather than silently opening an unrelated calculator. Unrelated legacy deep links governed by ADR-046 are unchanged. No new calculator data reaches the server. No payer, knowledge-sharing or renewal rules are changed.
