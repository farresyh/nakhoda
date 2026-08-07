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

## ADR-029: Deployment target (Vercel + DigitalOcean) dan Usage Metering/Tier Enforcement — dikunci sebelum onboard client komersial pertama

**Status:** Accepted — dikunci semasa sesi "grilling" khas 2026-08-07 (bukan pre-Phase-8 seperti phase lain, tapi pre-*komersial-launch* — dipicu oleh founder sedang approach client agency sebenar, 10 leader, 5-20 agent seorang). PRD §16 ("Hosting — Deliberately deferred") dan §18 ("Pricing tiers/usage caps — needed before any real commercial launch") kedua-duanya di-resolve oleh ADR ni.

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

**Status:** Accepted — dikunci semasa sesi "grilling" sambungan terus dari ADR-029, 2026-08-07. Dipicu oleh keperluan **blocking** untuk close deal client agency sebenar (10 leader dalam satu group besar, nak knowledge library sama tapi bayar berasingan) — bukan speculative feature.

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

**Status:** Accepted — dikunci semasa sesi audit lanjutan dari ADR-029/030, 2026-08-07. Berbeza dari ADR lain (bukan reka bentuk feature baharu) — ni **audit** infra/kod sedia ada terhadap senarai konsep production-readiness founder bawa (caching, indexing, queue, load balancing, retry, observability, query optimization, read-write split, connection pooling, reverse proxy, process-manager tuning, protokol moden, autoloader, eager loading, asset compression, opcache, driver cache/session) **plus** security (mass assignment, validation, CSRF, XSS, SQL injection) — setiap item disemak terhadap skala sebenar sistem (1 droplet 4GB/2vCPU, DO Managed Postgres 1GB, 10 organisasi, ~200 agent, moderate traffic — bukan enterprise high-concurrency) dan kod sedia ada (bukan generic best-practice checklist tanpa konteks).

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

**Consequence:** Forge deploy script dapat command tambahan (`route:cache`, `config:cache`, `composer install --optimize-autoloader --no-dev`). `.env` production: `SESSION_DRIVER`/`CACHE_DRIVER`/`QUEUE_CONNECTION` tukar ke `redis`. `AppServiceProvider::boot()` dapat `Model::preventLazyLoading(!app()->isProduction())`. Migration baharu (index sahaja, tiada schema baharu) untuk `messages`/`roleplay_sessions`/`knowledge_items`/`products`/`knowledge_categories` — **kena gandingkan dengan migration ADR-029/030 sendiri**, bukan migration berasingan. `composer.json` dapat `sentry/sentry-laravel`; `frontend/package.json` dapat `@sentry/nextjs`. Setiap model (`KnowledgeItem`, `User`, `Organization`, dll — semua yang guna `::create()`) dapat `protected $fillable = [...]` eksplisit. **Tiada** perubahan pada CSRF/XSS/SQL-query pattern sedia ada — audit sahaja confirm dah betul. Kerja ni **belum ada slot Phase 1-9** — dicadangkan sebagai one-time server-setup/hardening task dijalankan **sekali gus dengan** provisioning droplet (ADR-029) dan implementation ADR-030 (index tambahan tu), bukan phase feature slice berasingan.

---

## ADR-032: Usage-metering implementation specifics — pre-code grilling untuk ADR-029 #5-14

**Status:** Accepted — dikunci semasa sesi grilling 2026-08-07, sambungan terus dari ADR-029 (yang kunci reka bentuk usage-metering di peringkat tinggi tapi sengaja tinggalkan beberapa butiran implementation terbuka). Sesi ni ikut pattern pre-code grilling yang sama setiap phase 2+ dalam repo ni (ADR-021/022/023/024/026/028) — kunci butiran sebelum schema/kod ditulis, bukan re-derive semasa build. Trigger: client agency sebenar (ADR-029/030's target) dah ~80% setuju workflow, cuma concern harga — usage-metering makin mendesak dibina supaya boleh onboard sebenar.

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

---
