# Nakhoda — Architecture Decision Records

Rekod keputusan seni bina dan rasional di sebaliknya. Ditulis sebelum baris kod pertama (pre-scaffold), hasil sesi perbincangan/grilling penuh dengan founder — bukan retrofit selepas kod wujud. Baca ni dulu sebelum ubah apa-apa yang bersentuhan dengan keputusan di bawah; kalau nak reverse satu keputusan, tambah ADR baru yang supersede, jangan edit ADR lama.

---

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

**Status:** Accepted — dikunci semasa sesi "grilling" plan Phase 7, sebelum skema/kod ditulis. Kod belum ditulis — sambung di sesi baharu ikut susunan slice #22.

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
