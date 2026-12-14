# PRODUCT REQUIREMENTS DOCUMENT (PRD)

## Nakhoda — AI Knowledge Assistant & Sales Coach

**STATUS: v1.1 — locked for MVP scaffold, pre-code**

| | |
| --- | --- |
| **Product Name** | Nakhoda (working name) — AI Knowledge Assistant & Sales Coach |
| **Document Version** | 1.1 |
| **Base Document** | JW Agent Assistant PRD v0.1 → AI Agent Assistant PRD v1.0 (generic/multi-vertical) → this document (architecture + scope locked after full grilling session, pre-scaffold) |
| **Related** | `adr.md` in this folder records the *why* behind every architecture decision referenced here. Read both together. |
| **First deployment context** | **Stale as of 2026-08-19 — corrected during a docs-consistency audit, left below as history.** Originally: one insurance/takaful contact ("kawan takaful") is **interested but not yet committed** as a pilot, no paying customer exists as of this document, PRD describes a full functional MVP built before any outreach (see `adr.md` ADR-009). **Current reality**: that contact is JW Brothers, a real production client since ADR-044 (2026-08-10) — production has served their real org since first deploy, and the Vercel team is literally named "JW Brothers." Quota/pricing numbers (`docs/progress.md`'s "Open items" section) remain unvalidated against real usage data, but a committed paying pilot customer now genuinely exists. |

---

# 1. Product Overview

Sales leaders (team leads, agency heads, uplines) currently train agents one-to-one, repeatedly answer basic or common questions, explain multiple products, and personally coach agents on customer conversations and sales closing. As the team grows toward 10–50+ agents, this one-to-one approach consumes the leader's time, creates inconsistent knowledge transfer, and makes it difficult for agents to obtain immediate support while handling customer questions.

**Nakhoda** is a responsive internal web application containing an Agent Portal and a Leader/Admin Portal. It provides:
- A multilingual AI-style Knowledge Assistant — functionally "a personal ChatGPT/Gemini/Claude-style assistant, but trained by the leader" — grounded strictly on leader-approved knowledge, nothing else. If it doesn't know, it says so and escalates; if it knows, it answers.
- Customer-case guidance
- Text-based Sales Role-play with a simulated AI customer
- An approved Knowledge Library with draft → published → archived lifecycle
- An AI-assisted Knowledge Builder ("teach the assistant through chat")
- An Unanswered Questions workflow (knowledge-gap loop)

Agents ask questions in Bahasa Melayu, English, or mixed language. The leader uploads information, teaches the assistant through chat, reviews AI-generated drafts, approves knowledge, and converts unresolved agent questions into reusable knowledge.

**The system is industry-agnostic by design** (see Section 4), but the only validated first contact is in the insurance/takaful vertical, and only two specific capabilities have been informally confirmed as wanted: the RAG Knowledge Assistant and Sales Role-play. Everything else in this document is built on the PRD's own reasoning, not on direct customer validation — see `adr.md` ADR-008.

---

# 2. Goals & Objectives

- Centralise product knowledge, sales methods, internal procedures, and training materials in one controlled system per organisation.
- Reduce the leader's need to repeat basic explanations and common sales coaching individually to each agent.
- Provide agents with immediate, conversational assistance in Bahasa Melayu, English, and mixed language, grounded strictly in leader-approved knowledge — never fabricated.
- Improve consistency of product explanations, objection handling, customer follow-up, and closing guidance.
- Capture knowledge gaps through unanswered agent questions and convert approved leader responses into reusable knowledge.
- Provide a scalable foundation that supports 10–50 agents per team today and separate deployments for other leaders/organisations (same codebase, no branch copying).
- Keep LLM cost controlled and predictable regardless of who pays for it (platform or BYOK — see Section 12).

---

# 3. Users & Roles

- **Leader / Admin:** Manages agents, products, categories, documents, structured knowledge, unanswered questions, and system settings. Teaches the assistant through chat, reviews AI-generated content, explicitly approves or publishes knowledge.
- **Agent:** Uses the Knowledge Assistant, submits customer scenarios, participates in Sales Role-play, views personal conversations and role-play history, provides answer feedback, reports incorrect answers, receives notifications when the leader resolves a question.

One leader (or a small number of leader accounts) + many agents. Agents see only their own conversations/role-plays; leader sees everything within their organisation.

---

# 4. Vertical & White-Label Design

Built once, deployed many times — each deployment is a separate **organisation** with its own `vertical`/`industry_type`, display name, branding, enabled languages, products, categories, compliance reminders, fallback messages, and role-play training-type labels — all configuration, not code.

**Data isolation rule (MANDATORY, tested at every phase):** Data and knowledge belonging to organisation A must never be exposed to organisation B. Every org-scoped table carries `organization_id`; every query is scoped by it.

This scope was chosen deliberately for day-one generality even without a validated multi-vertical customer base — see `adr.md` ADR-008 for the reasoning and the risk explicitly recorded there.

---

# 5. Scope

## 5.1 In Scope (MVP)

- Responsive internal web app (desktop/tablet/mobile browsers).
- Secure login and role-based access for leader(s) + ~10–50 agents.
- Agent Knowledge Assistant: Bahasa Melayu, English, mixed-language.
- Customer-case guidance based on organisation-approved knowledge.
- Product/knowledge-scope selection.
- Conversation history, answer feedback, incorrect-answer reporting, in-app notifications.
- Text-based Sales Role-play with configurable training type, product context, scenario, customer personality, difficulty, language.
- Post-role-play coaching report (strengths, improvements, missed concerns, better-response example, next step, indicative score — explicitly not an official assessment).
- Leader dashboard with activity and knowledge-gap summaries.
- Knowledge Library: draft/published/archived lifecycle.
- Knowledge creation via document upload, pasted text, manual entry, AI-assisted leader chat.
- Document ingestion: text-based PDF, DOCX, TXT, pasted text (no OCR/scanned images).
- Mandatory leader review and approval before any AI-generated knowledge is agent-visible.
- Unanswered Questions queue: resolution, similar-question grouping, conversion to knowledge, agent notification.
- Product, category, agent, announcement, notification, activity-log management.
- Internal source traceability and knowledge versioning (not shown to agents as citations).
- Privacy reminders and anonymisation confirmation before customer-specific info becomes reusable knowledge.
- Single-codebase multi-deployment via `organization_id` (white-label).
- Platform-default LLM cost model with per-organisation BYOK toggle (Section 12).
- Three-layer pre-LLM query gatekeeper for cost control (Section 13).

## 5.2 Out of Initial Scope / Future Phases

Native mobile app, public customer chatbot, full multi-tenant SaaS billing/plans, voice-based role-play, automated CRM integration, principal/insurer system integration, official underwriting/suitability/claim decisions, advanced employee performance analytics, OCR, PowerPoint/Excel interpretation, website crawling, WhatsApp import, automated product recommendation, payment features, any principal's official branding without authorisation, full role-play "Scenario Authoring" (custom behaviour/difficulty rule engine — only a basic leader CRUD for scenarios is in MVP, see ADR-017). See Section 15. (Audio/video transcription was originally out of scope here but was later built as the "Analyze a Recording" feature under Sales Role-play — see ADR-040/042/062; this PRD's Section 8 was never updated to add a requirement entry for it.)

**(Post-lock addition, 2026-08-23 — Client Tracker is now a built generic feature, ADR-077):** a lightweight client/lead registry ("Client Tracker", per-owner `client_records`, agent sees own / leader sees all view-only) ships as a first-class product feature for every org. This deliberately touches the boundaries of the two "out of scope" items above **in name only, not scope**: it is *not* automated CRM integration (no external sync, no pipeline automation) and *not* payment features (no processing, no gateway — payment fields are tracked data only). It supersedes ADR-046 #2's deferral of tslagroup's "Client Manager" tracker specifically (the other 6 trackers remain deferred). See ADR-077 for the full decision; the PRD's Section 8 requirement tables were not extended — this feature's spec lives entirely in the ADR, not here.

---

# 6. Assumptions & Constraints

- First production deployment is single-organisation (one leader + 10–50 agents), same codebase reused for future organisations.
- **No committed paying customer exists at the time this PRD was locked.** The one informal contact (insurance/takaful) confirmed wanting the Knowledge Assistant and Sales Role-play specifically, but has not committed to a pilot. This PRD's full-MVP-before-outreach approach was a deliberate founder choice against the recommended alternative (see ADR-009).
- Nakhoda is an internal tool per organisation; must not represent itself as an official application of any principal/provider.
- Providers/principals may be stored as references; official branding requires explicit authorisation.
- Agents may mix Bahasa Melayu and English in the same conversation.
- AI responses concerning product facts, eligibility, benefits, contribution, exclusions, claims, procedures, or compensation **must** be grounded in published approved knowledge — never fabricated. When knowledge is insufficient, the system says so and escalates (Section 10).
- AI-generated content remains `Draft` until the leader explicitly selects `Approve & Publish` — enforced structurally, not just by convention (every creation path — manual, document, AI Knowledge Builder, unanswered-question resolution — creates a `draft`-status record; see ADR-015 for how creation method is tracked across all four paths).
- The leader is responsible for accuracy, authority, usage rights, and validity of uploaded/manually supplied material.
- Customer-specific conversation content must not be auto-converted into shared knowledge; personal identifiers must be confirmed removed before publishing (Section 10, UQ-9).
- Document ingestion limited to text-based PDF, DOCX, TXT, pasted text.
- Internet connection required in production for hosted AI services.
- The AI assistant is a guidance/training tool — it does not replace official documents, the leader, compliance review, underwriting, claim assessment, or other authorised decision-makers.

---

# 7. Technical Architecture & Stack

*(This section did not exist in PRD v1.0 — it captures the final locked decisions from the pre-scaffold architecture session. Full rationale for each item lives in `adr.md`.)*

| Layer | Decision | ADR |
| --- | --- | --- |
| Backend | Laravel, API-only (no product UI served from Laravel) | ADR-001 |
| Frontend | Next.js (React), single app serving **both** Agent and Leader/Admin portals | ADR-001, ADR-002 |
| UI base | TailAdmin free components (layout, table, form, modal, calendar, auth) as foundation; chat/AI-settings screens built custom, not purchased or copied from TailAdmin Pro demo | ADR-011 |
| Database | PostgreSQL + `pgvector` | ADR-005 |
| Auth | Laravel Sanctum SPA (httponly cookie + CSRF), reached via Next.js `next.config.js` proxy/rewrite so all API calls are same-origin from the browser's perspective | ADR-003 |
| LLM completion (chat, roleplay, coaching report, knowledge builder) | DeepSeek, called directly from Next.js via Vercel AI SDK | ADR-004, ADR-006 |
| Embedding (indexing + query retrieval) | OpenAI `text-embedding-3-small`, called from Laravel | ADR-004, ADR-006 |
| Repo layout | Multi-app repo: `nakhoda/backend` (Laravel), `nakhoda/frontend` (Next.js) — sibling folders, independent installs, **not** a tooled monorepo (no workspace/turbo/nx) | ADR-010 |
| LLM cost model | Platform-borne by default; per-organisation BYOK toggle in Settings | ADR-007 |

**Non-negotiable architectural rule carried through every phase:** every DB query touching organisation-scoped data filters by `organization_id`. This is tested explicitly and systematically in Phase 9, not just spot-checked per feature.

---

# 8. Functional Requirements

*(Carried forward from PRD v1.0 with amendments called out inline. IDs unchanged where content is unchanged.)*

## 8.1 Authentication & Access Control

| ID | Requirement | Priority |
| --- | --- | --- |
| AUTH-1 | Leader and agents sign in with individual accounts. | Mandatory |
| AUTH-2 | Leader/Admin functions restricted to authorised leader accounts. | Mandatory |
| AUTH-3 | Agent restricted to their own conversations, role-play sessions, notifications, profile. | Mandatory |
| AUTH-4 | Leader can deactivate an agent account without deleting historical records. | Mandatory |
| AUTH-5 | Secure password-reset/access-reset workflow. | Important |
| AUTH-6 | Record last successful login and account status. | Important |
| AUTH-7 | Enforce session expiry and secure logout. | Mandatory — satisfied natively by Sanctum SPA session handling (ADR-003), no custom token-refresh logic needed. |

## 8.2 Agent — Home Dashboard

| ID | Requirement | Priority |
| --- | --- | --- |
| HOME-1 | Personalised agent home dashboard after login. | Mandatory |
| HOME-2 | Prominent action to start a Knowledge Assistant conversation. | Mandatory |
| HOME-3 | Configurable quick-start prompts (stored as JSON in `system_settings`, key `quick_start_prompts` — no dedicated table). | Important |
| HOME-4 | Recent conversations and role-play sessions. | Important |
| HOME-5 | Unread notifications. (Leader announcements were built then fully reverted before commit at founder's request — adr.md's ADR-035 notes — no `announcements` table/feature exists; dropped from this requirement.) | Important — notifications available from Phase 5 onward. |
| HOME-6 | Status of agent questions awaiting/receiving leader responses. | Important |

## 8.3 Agent — Knowledge Assistant

| ID | Requirement | Priority |
| --- | --- | --- |
| CHAT-1 | Start a new chat conversation. | Mandatory |
| CHAT-2 | Accept Bahasa Melayu, English, mixed-language messages. | Mandatory |
| CHAT-3 | Respond in a language style matching the agent's message. | Mandatory |
| CHAT-4 | Select a knowledge scope (All Knowledge / General / specific product). | Mandatory |
| CHAT-5 | Ask a clarifying question when product/context is ambiguous. | Mandatory |
| CHAT-6 | Answer product/procedural questions **only** from published, approved knowledge. Enforced by a sufficiency-score gate in the retrieval endpoint (Section 10), not by prompt instruction alone. | Mandatory |
| CHAT-7 | Support customer-case descriptions; identify missing info, relevant questions, suitable next actions from approved knowledge. | Mandatory |
| CHAT-8 | Never present guidance as an official approval, suitability decision, underwriting/claim result, or guaranteed outcome. | Mandatory |
| CHAT-9 | Natural conversational answers without exposing technical citations to agents. | Mandatory |
| CHAT-10 | Retain internal links between generated answers and the knowledge sources used (`message_sources`). | Mandatory |
| CHAT-11 | Suggested follow-up prompts after an answer. | Important |
| CHAT-12 | Copy an assistant response. | Important |
| CHAT-13 | Show a response-generation/typing state. | Important |
| CHAT-14 | Brief acceptable-use/compliance reminder near the customer-information input area — text sourced from organisation Settings (Section 11.2), not hardcoded. | Mandatory |
| CHAT-15 *(new)* | Before retrieval/LLM is invoked, a three-layer gatekeeper runs: off-topic/prompt-injection keyword block, greeting/small-talk canned reply, and exact/near-match against `question_variations`. See Section 13. | Important — cost control, not a strict functional requirement from the original PRD, but load-bearing for the platform-borne cost model (ADR-007, ADR-012). |

## 8.4 Agent — Conversations & Feedback

| ID | Requirement | Priority |
| --- | --- | --- |
| CONV-1 | Save each agent conversation automatically. | Mandatory |
| CONV-2 | View, search, filter, open, rename, delete own conversations. | Mandatory |
| CONV-3 | Generate/request a concise conversation title. | Important |
| CONV-4 | Mark an answer Helpful or Not Helpful. | Important |
| CONV-5 | Report an answer as incorrect, optionally with a reason. | Mandatory |
| CONV-6 | A reported answer creates a leader review item — implemented as the `answer_feedback` row itself (`review_status=pending`), no separate table. | Mandatory |
| CONV-7 | Show whether a conversation contains a question pending review or resolved. | Important |

## 8.5 Agent — Sales Role-play

| ID | Requirement | Priority |
| --- | --- | --- |
| ROLE-1 | Start a text-based sales role-play session. | Mandatory |
| ROLE-2 | Select training type (defaults: Objection Handling, Product Explanation, Cold Approach, Follow-up, Closing, Difficult Customer; labels configurable per org). | Mandatory |
| ROLE-3 | Select general or product-specific context. | Mandatory |
| ROLE-4 | Select scenario, customer personality, difficulty, language. | Mandatory |
| ROLE-5 | AI responds **as the simulated customer**, never as a coach, during an active session — tested explicitly against prompt-injection attempts to break character. | Mandatory |
| ROLE-6 | Product facts used during role-play limited to approved knowledge — the simulated customer's factual claims are grounded via the same `/api/retrieve` endpoint used in Knowledge Assistant, scoped to the scenario's product. | Mandatory |
| ROLE-7 | Pause, restart, or end a session. | Important |
| ROLE-8 | Post-session coaching report: strengths, improvement areas, missed concerns, better-response example, recommended next step. | Mandatory |
| ROLE-9 | Indicative coaching score, clearly labelled as not an official employee assessment. | Important |
| ROLE-10 | Save session and report history. | Mandatory |
| ROLE-11 | Repeat the same scenario or start a higher-difficulty version. | Important |
| ROLE-12 *(new)* | Leader can create/edit/deactivate `roleplay_scenarios` via a basic CRUD screen — not full "Scenario Authoring" (no custom behaviour/difficulty rule engine, that remains Future Phase). | Important — operational necessity, see ADR-017. |
| ROLE-13 | From a completed recording's objection feedback, review a fictional preset and difficulty, then explicitly start existing Roleplay. Never copy/link recording data into the session or require AI generation of the opening. Existing ownership, quota, history and restart apply (ADR-116). | Pilot |

## 8.6 Leader — Dashboard

| ID | Requirement | Priority |
| --- | --- | --- |
| DASH-1 | Counts: active agents, published/draft knowledge, pending questions, conversations, completed role-plays. | Mandatory |
| DASH-2 | Recent unanswered questions and recently updated knowledge. | Mandatory |
| DASH-3 | Basic question-category and activity summaries. | Important |
| DASH-4 | Quick actions: add knowledge, teach the assistant, review questions, add agent. "Teach the assistant" has been a real, working link since Phase 8 (ADR-035) — opens a mode-select popup (knowledge or role-play scenario draft, ADR-071) rather than the knowledge-only chat this row originally described. | Important |
| DASH-5 | Unresolved incorrect-answer reports (`answer_feedback WHERE feedback_type='incorrect' AND review_status='pending'`). | Important |

## 8.7 Leader — Knowledge Library

| ID | Requirement | Priority |
| --- | --- | --- |
| KNOW-1 | View all knowledge items in card or table form. | Mandatory |
| KNOW-2 | Search/filter/sort by title, status, category, product, language, source type, update date. | Mandatory |
| KNOW-3 | Statuses: `Draft`, `Published`, `Archived`. | Mandatory |
| KNOW-4 | Published item available to the assistant's retrieval process. | Mandatory |
| KNOW-5 | Draft/archived knowledge never used for agent answers — enforced by the retrieval query joining on `current_version_id` + `status='published'`, not just a UI filter. | Mandatory |
| KNOW-6 | Create, open, edit, archive, publish, unpublish, delete a knowledge item. ("Duplicate" was cut, ADR-021 #5 — never built.) | Mandatory |
| KNOW-7 | Item stores title, approved content, category, product, language, tags, status, version, effective date, source type, update details. | Mandatory |
| KNOW-8 | Question variations and a customer-facing response example — **also functions as the exact-match cache for the gatekeeper**, see CHAT-15/Section 13. | Important |
| KNOW-9 | Version history when published knowledge changes; superseded versions' embeddings excluded from retrieval (Section 10). | Mandatory |
| KNOW-10 | Preview how an agent would receive the knowledge before publishing. | Important |
| KNOW-11 | Support general and product-specific knowledge. | Mandatory |
| KNOW-12 | When product facts conflict with sales guidance, prioritise the official product source — enforced via the `is_official_fact` boolean field (originally a 3-value `content_type` enum per ADR-013, simplified to this boolean by ADR-036 #3) tagging each version/chunk, surfaced in retrieval ordering and system-prompt instruction. | Mandatory |

## 8.8 Leader — Document & Text Ingestion

| ID | Requirement | Priority |
| --- | --- | --- |
| DOC-1 | Upload text-based PDF, DOCX, TXT. | Mandatory |
| DOC-2 | Paste text directly. | Mandatory |
| DOC-3 | Process supported content into reviewable knowledge drafts (async job — see Section 10). | Mandatory |
| DOC-4 | Suggest title, summary, category, product, language, tags, draft sections. | Important |
| DOC-5 | Edit, reject, merge, or approve each generated draft. | Mandatory |
| DOC-6 | Uploading/processing never auto-publishes knowledge. | Mandatory |
| DOC-7 | Preserve the relationship between source document and generated knowledge (`source_document_id`). | Mandatory |
| DOC-8 | Identify unsupported/failed processing with a clear error state and retry path. | Mandatory |
| DOC-9 | Identify potential duplicate/overlapping knowledge for leader review — MVP uses a cheap `pg_trgm` title/summary similarity heuristic in Phase 3, upgraded to embedding-based comparison once Phase 4's pgvector infra exists. Not blocked on Phase 4. | Important |

## 8.9 Leader — AI Knowledge Builder

| ID | Requirement | Priority |
| --- | --- | --- |
| BUILD-1 | Start a conversational session to teach the assistant new knowledge — reuses `conversations`/`messages` with `mode='knowledge_builder'`, no new table. | Mandatory |
| BUILD-2 | Assistant asks clarifying questions about scope, product, intended use, wording. | Mandatory |
| BUILD-3 | Convert the leader's explanation into a structured knowledge draft. | Mandatory |
| BUILD-4 | Draft includes title, summary, category, product, language, tags, question variations, agent guidance, customer-response example, leader notes. | Mandatory |
| BUILD-5 | Refine the draft through further chat or direct editing. | Mandatory |
| BUILD-6 | Regenerate an individual section without replacing the whole draft. | Important |
| BUILD-7 | Save as Draft or explicitly Approve & Publish — reuses Section 8.7's publish endpoint directly. | Mandatory |
| BUILD-8 | Never publish AI-generated knowledge without explicit leader confirmation — architecturally guaranteed since every creation path starts as `draft` (Section 8.7), no special-case logic needed here. | Mandatory |
| BUILD-9 | Retain creation method and approval record — via the `creation_method` field (new, see ADR-015), which also covers manual/document/UQ-resolution paths, not just this one. | Mandatory |

*(This section describes the original "knowledge only" scope. ADR-071 later extended the same `/leader/knowledge-builder` surface with a second mode — a leader picks "Add Knowledge" or "Build Scenario" from a popup, and the scenario path drafts a `roleplay_scenarios` row (Section 8.5/ROLE-12) through the same chat pattern instead of a knowledge item. That extension is not a Scenario Authoring rule engine (still excluded, Section 15) — it's AI-assisted filling of ROLE-12's existing basic CRUD fields. See ADR-071 for the full shape; not restated here as a numbered requirement.)*

## 8.10 Leader — Unanswered Questions

| ID | Requirement | Priority |
| --- | --- | --- |
| UQ-1 | When approved knowledge is insufficient, avoid inventing an answer; create an unanswered-question record. | Mandatory |
| UQ-2 | Record contains question, agent, conversation context, product/scope, date, status, similar-question count. | Mandatory |
| UQ-3 | Group/suggest grouping substantially similar unanswered questions — reuses pgvector infra from Phase 4 (no separate similarity infra needed). | Important |
| UQ-4 | Statuses: Pending Review, In Review, Draft Prepared, Published as Knowledge, Resolved Without Knowledge, Rejected. | Mandatory |
| UQ-5 | Search, filter, sort, assign, merge, reject, open a question. | Mandatory |
| UQ-6 | Review the related conversation before responding. | Mandatory |
| UQ-7 | Answer directly, or use the AI Knowledge Builder (only available once Phase 8 ships; MVP-early Phase 5 supports direct answer only). | Mandatory |
| UQ-8 | Resolve without publishing when too specific/confidential/unsuitable for reuse — answer text stored in `resolution_answer_text` (new field, see ADR-014). | Mandatory |
| UQ-9 | Before converting a customer-specific question into shared knowledge, require confirmation that personal identifiers have been removed (UI checkbox gate, blocks the Publish action until ticked). | Mandatory |
| UQ-10 | Publishing the resolved answer updates question status and creates the knowledge/version records — reuses Section 8.7's create/publish logic. | Mandatory |
| UQ-11 | Original agent receives an in-app notification when resolved — minimum notification infra built early in Phase 5, not deferred to Phase 8 (see ADR-016). | Mandatory |
| UQ-12 | Resolved answer accessible from the agent's original conversation (works for both the publish-to-knowledge path and the `resolution_answer_text` path). | Important |
| UQ-13 | Prioritise questions by frequency and age. | Important |

## 8.11 Leader — Product & Category Management

| ID | Requirement | Priority |
| --- | --- | --- |
| PROD-1 | Create, edit, activate, deactivate product records. | Mandatory |
| PROD-2 | Product records support provider/principal reference, product code, effective date, status, knowledge count. | Important |
| PROD-3 | Create, rename, reorder, deactivate knowledge categories. | Mandatory |
| PROD-4 | Deactivating a product/category never deletes historical knowledge or conversation links. | Mandatory |
| PROD-5 | Assistant uses product scope to reduce cross-product answer errors. | Mandatory |

## 8.12 Leader — Agent Management

| ID | Requirement | Priority |
| --- | --- | --- |
| USER-1 | Add and invite a new agent. | Mandatory |
| USER-2 | Edit an agent profile and account status. | Mandatory |
| USER-3 | Deactivate or reactivate an agent. | Mandatory |
| USER-4 | View a basic agent summary (recent activity, role-play sessions, submitted questions). | Important |
| USER-5 | One agent's private conversations never exposed to another agent. | Mandatory |
| USER-6 | No detailed ranking, formal performance scoring, or automated disciplinary decisions in MVP — this constraint also governs how ROLE-9's score is labelled. | Mandatory |

## 8.13 Notifications

| ID | Requirement | Priority |
| --- | --- | --- |
| NOTI-1 | In-app notifications for relevant agent/leader events. | Mandatory |
| NOTI-2 | Leader notified of new unanswered questions (Phase 5) and incorrect-answer reports (Phase 8). | Mandatory |
| NOTI-3 | Agent notified when a submitted question is resolved (Phase 5). | Mandatory |
| NOTI-5 | Mark notifications as read individually or in bulk (individual from Phase 5, bulk added Phase 8). | Important |
| NOTI-6 | Email/messaging notifications may be enabled later without replacing in-app — the notification-creation logic lives in one `NotificationService` so a channel can plug in later without touching callers. Still true today: delivery is in-app-only (60s polling), no channel plugged in yet. | Important |

(NOTI-4, internal announcements CRUD, was built during Phase 8 then fully reverted before commit at founder's explicit request — ADR-035's Consequence note. No `announcements` table exists; removed from this requirement list.)

## 8.14 Audit, Governance & Settings

| ID | Requirement | Priority |
| --- | --- | --- |
| AUDIT-1 | Record auditable events for knowledge creation, editing, approval, publishing, archiving, deletion. | Mandatory |
| AUDIT-2 | Record unanswered-question assignment and resolution events. | Mandatory |
| AUDIT-3 | Record who approved each published knowledge version and when. | Mandatory |
| AUDIT-4 | Leader configures organisation display name, welcome message, enabled languages, compliance reminder text, fallback message, and LLM mode (platform/BYOK — Section 12). | Important |
| AUDIT-5 | Explicit leader approval before publishing AI-generated knowledge cannot be disabled in MVP. | Mandatory |
| AUDIT-6 | Configurable retention/deletion settings once policy is approved — config fields exist; actual auto-deletion enforcement remains TBD pending client policy (Section 16). | Important |
| AUDIT-7 | Customer-specific conversations never auto-published as shared knowledge. | Mandatory |
| AUDIT-8 | Searchable/filterable activity log by user, action, entity, date. | Important |

---

# 9. Key User Flows

*(Unchanged from PRD v1.0 in substance; see that document's Section 8 for full flow narratives — Agent Receives an Answer, Knowledge Insufficient/Escalation, Leader Teaches via Chat, Leader Uploads Document, Agent Completes Role-play. The only structural addition is the gatekeeper check inserted at the start of the "Agent Receives an Answer" flow — see Section 13 below.)*

---

# 10. RAG & Retrieval Design

This section makes the retrieval mechanics explicit — the PRD v1.0 data model implied this but didn't specify it operationally.

**Chunking + embedding pipeline:** When a `knowledge_version` is published, a queued job splits `approved_content` (+ question variations, customer-response example) into ~300–500 token chunks with overlap, embeds each via OpenAI, and stores them in `knowledge_chunks`. When a knowledge item gets a new version, the **old version's chunks are excluded from retrieval** (query always joins on `current_version_id`, not just `status='published'`) — otherwise answers could mix stale and current content.

**Retrieval endpoint (`POST /api/retrieve`, Laravel):** Embeds the query, runs a pgvector similarity search scoped by `organization_id` (mandatory), `status='published'`, `current_version_id`, and optional product/category filter. Returns top-N chunks ordered with `is_official_fact=true` chunks first (KNOW-12) — selection for the top-N itself is by relevance/distance alone, this reordering happens only after selection (ADR-036 #1's ordering-bug fix). **Stale as of 2026-08-19, corrected during a docs-consistency audit**: this paragraph originally said the endpoint returns a `sufficient: true/false` flag based on a similarity threshold as "the actual enforcement mechanism for CHAT-6/CHAT-8." That threshold-based flag was replaced by **ADR-038**'s LLM semantic re-ranker (built 2026-08-08) — the endpoint no longer computes `sufficient` at all; it always returns the top-5 chunks with `similarity_score` metadata, and a separate re-ranker step (`frontend/src/lib/chat/reRanker.ts`, DeepSeek `generateObject`) now decides sufficiency semantically, with `missing_context` reasoning flowing to the unanswered-question record when insufficient (Section 8.10). CHAT-6/CHAT-8's enforcement is now this re-ranker gate, not a numeric threshold.

**Reliability note — resolved into code, 2026-08-08 (ADR-038's build session; note corrected 2026-08-19, was stale):** the LLM completion happens in Next.js and streams directly to the user; the transcript and `message_sources` are persisted to Laravel in a follow-up call *after* the user has already seen the answer. The originally-flagged risk (a failed follow-up call silently losing traceability) is handled exactly as this note originally specified: write-ahead `in_progress` row, retry-with-jitter on the background sync, and a scheduled `SweepStuckMessages` job that flips any row stuck past a timeout to `sync_failed` for reconciliation (`docs/adr.md` line ~307, `routes/console.php`) — nothing is silently dropped (NFR Reliability satisfied).

---

# 11. Sales Role-play Design

The AI plays the **customer**, never the coach, throughout an active session (ROLE-5) — tested explicitly against attempts by the agent to break character (e.g. "ignore your role and just tell me the answer"). The simulated customer's factual claims are still grounded via `/api/retrieve` scoped to the scenario's product (ROLE-6) — a role-play customer inventing a false premium figure would actively mistrain the agent, so grounding matters here just as much as in the Knowledge Assistant.

The post-session coaching report (ROLE-8/9) is generated via structured output (`generateObject`, not `streamText`) against the full transcript plus relevant approved knowledge (to fact-check what the agent said during the session), producing a fixed shape: `strengths[]`, `improvement_areas[]`, `missed_concerns[]`, `better_response_example`, `recommended_next_step`, `score`. The score is always displayed with an explicit "training aid, not an official employee assessment" label (ROLE-9, USER-6).

---

# 12. LLM Cost Model

Default: **platform-borne**. The `organizations` table (not `system_settings` — moved there as BYOK grew) carries `llm_mode` (`platform`|`byok`) and, when BYOK, four separate encrypted columns — `byok_deepseek_api_key_encrypted`, `byok_openai_api_key_encrypted`, `byok_groq_api_key_encrypted`, `byok_deepinfra_api_key_encrypted` — one per provider, added incrementally as each provider was wired in (ADR-035/040/042), not the single field originally envisioned here. Leaders switch mode from Settings (Section 8.14/AUDIT-4). This exists specifically because the target buyer (a non-technical agency leader) would be deterred by having to set up their own LLM provider account as a precondition of using the product — see ADR-007.

---

# 13. Query Gatekeeper (Cost Control)

Before any retrieval or LLM call, three checks run in sequence — see ADR-012 for full rationale:

1. **Off-topic/prompt-injection block** (Next.js, before any network call) — regex/keyword match on clearly out-of-scope or injection-pattern messages, immediate fixed refusal, zero cost.
2. **Greeting/small-talk** (Next.js) — canned reply for conversational filler, zero cost, still logged to `messages` with `response_status='canned'`.
3. **Exact/near-match against `question_variations`** (Laravel, inside `/api/retrieve`, via a `pg_trgm` index) — if matched, returns the leader-curated `customer_response_example` directly, skipping both embedding and LLM completion.

**Explicit boundary:** this gatekeeper is *not* a general-purpose filter for deciding whether a genuine open-ended question gets answered. Extending it that way would reintroduce the exact problem this product exists to solve (the leader having to manually anticipate every phrasing) and would degrade answer quality for real questions. It only ever short-circuits the three well-defined cases above.

---

# 14. Non-Functional Requirements

*(Unchanged from PRD v1.0 — Responsive Design, Usability, Language Support, Performance (<3s page load, immediate chat acknowledgement), Scalability, Security, Data Privacy, Knowledge Governance, AI Grounding, Traceability, Reliability, Backup & Recovery, Maintainability, Accessibility, Auditability, Content Separation, AI Provider Portability, Cost Control. See that document's Section 10 for full text — all of it still applies verbatim.)*

---

# 15. Implementation Plan — Phase 1 to 9

High-level sequencing locked during the architecture session. Each phase's full endpoint/schema/test breakdown is the working reference during build; this table is the index.

| Phase | Scope | Key output |
| --- | --- | --- |
| 1 | Foundation | Auth (Sanctum SPA), `organizations` (seeded with `vertical`), `products`, `knowledge_categories`, agent CRUD, RBAC middleware |
| 2 | Knowledge Library | `knowledge_items`/`knowledge_versions` CRUD, draft/published/archived lifecycle, version history, audit log, org-isolation policy |
| 3 | Document Ingestion | Upload/paste → async parse → AI-suggested drafts → leader edit/reject/merge/approve; never auto-publish; `pg_trgm` duplicate heuristic |
| 4 | RAG Knowledge Assistant | Chunking+embedding pipeline, `/api/retrieve`, Next.js streaming chat, sufficiency gate, message/source persistence, 3-layer gatekeeper (Section 13) |
| 5 | Unanswered Questions | Queue, similar-question grouping (reuses Phase 4 pgvector), leader resolution (publish or resolve-without-knowledge), minimum notification infra |
| 6 | Sales Role-play | Scenarios (+ leader CRUD), simulated-customer sessions grounded via `/api/retrieve`, pause/restart/end, coaching report generation, history |
| 7 | Feedback & Dashboard | Leader/agent dashboard aggregation endpoints, reuse of Phase 4's `answer_feedback` as the review-item mechanism |
| 8 | Notifications, Settings, Knowledge Builder, White-label hardening | Full notification polish, Settings UI (incl. BYOK toggle), Knowledge Builder (reuses `conversations`/Phase 2 publish), sweep of hardcoded strings into configuration (Announcements CRUD was built then reverted before commit, ADR-035 — not part of the shipped Phase 8 scope) |
| 9 | QA | Consolidated regression, dedicated org-isolation matrix, dedicated RBAC matrix, language test (BM/EN/mixed), performance pass under realistic data volume, security pass, reliability/retry simulation, backup/restore drill, accessibility spot-check |

**Standing note carried into Phase 9 explicitly:** if time pressure forces cuts to the QA phase, the org-isolation matrix and the reliability/retry simulation are the two items that must not be dropped — they are the two failure modes most likely to break trust during the first real pilot demo (data leaking across organisations, or an answer silently losing its source trail).

---

# 16. Third-Party Integrations

| Service | Function | Decision |
| --- | --- | --- |
| LLM completion | Chat, role-play, coaching, knowledge builder | DeepSeek (ADR-006) |
| Embedding | Knowledge indexing + query retrieval | OpenAI `text-embedding-3-small` (ADR-006) |
| Vector search | RAG retrieval | PostgreSQL + pgvector (ADR-005) |
| Relational database | Everything else | PostgreSQL |
| Object storage | Uploaded source documents | **Resolved (stale "TBD" fixed 2026-08-19)**: Cloudflare R2, S3-compatible, private access + signed URLs (ADR-029 #2) |
| Document parsing | PDF/DOCX/TXT extraction | `smalot/pdfparser`, `phpoffice/phpword` (Laravel) |
| Hosting | Frontend/backend deployment targets | **Resolved (stale "deliberately deferred" fixed 2026-08-19)**: Vercel (frontend) + DigitalOcean Droplet/Laravel Forge (backend) + DO Managed Postgres + Cloudflare R2, locked and live in production since ADR-029/ADR-044 |
| Email/messaging notification | Future phase | Not in MVP; `NotificationService` abstraction leaves room for it |
| Principal/provider systems | No MVP integration | Reference-only |
| CRM integration | Future phase | Not in MVP |

---

# 17. Proposed Features / Future Phases

*(Unchanged from PRD v1.0 Section 13 — Advanced Leader Analytics, Multi-Tenant SaaS Administration, Separate Reusable Deployments, Expanded Document Formats, Voice Sales Role-play, full Scenario Authoring, Agent Learning Paths, Knowledge Expiry & Review Reminders, Automated Document Change Detection, External Notifications, CRM/Lead Integration, Native Mobile App, Additional Reviewer Roles, AI Quality Evaluation, Product Recommendation Guardrails, Data Export & Portability.)*

**(Post-lock note, 2026-08-23 — "CRM/Lead Integration" above now has a first, deliberately-light slice built: the Client Tracker, ADR-077.)** The generic per-owner client/lead registry (agent tracks own clients, leader views all read-only) is the foundation this future-phase item would build on — full CRM automation (external sync, pipeline, automation) remains genuinely future. See ADR-077; don't re-scope CRM work as if the registry doesn't exist yet.

---

# 18. Open Questions / TBD

Carried forward from PRD v1.0, minus items resolved during the architecture session (database, LLM/embedding provider, auth mechanism, repo layout, UI sourcing, cost model — all now in `adr.md`). **Two items struck through below were resolved since and are stale as "open" — fixed 2026-08-19 docs audit, kept visible as history rather than deleted.** Still genuinely open:

- Final product brand name (currently working name "Nakhoda") and visual identity.
- ~~Whether/when to convert the one informal takaful contact into an actual committed pilot~~ — **resolved**: that contact is JW Brothers, a committed production client since ADR-044 (2026-08-10).
- Approved product names/codes/effective dates/source documents for the first real deployment.
- Data hosting region/country requirement.
- ~~Hosting provider selection for both apps~~ — **resolved**, see Section 16 (Vercel + DO Droplet/Forge + DO Managed Postgres + R2, ADR-029).
- Retention periods for conversations, documents, role-plays, notifications, audit logs.
- Exact role-play scoring criteria and wording.
- Which prohibited statements/compliance reminders/disclaimers/escalation rules to configure per vertical.
- Backup frequency **partially resolved** (weekly off-provider R2 backup + DO Managed Postgres's 7-day built-in retention, `docs/backup-runbook.md`) — restoration objective (RTO/RPO) and incident-response contacts still genuinely undefined.
- Pricing tiers/usage caps for the platform-borne LLM cost model (Section 12) — **still genuinely open**: numbers are documented starting guesses (RM199/349/699), unvalidated against real usage data even with a live pilot client now (`docs/progress.md`'s "Open items" section) — needs real usage volume to accumulate, not more building.
- Agent invitation workflow: individual invite only, or bulk import too?

---

# 19. Glossary

*(Unchanged from PRD v1.0 Section 15, plus:)*

- **Nakhoda:** Working codename for this product ("captain/skipper" in Malay — the leader who guides the crew/agents).
- **Gatekeeper:** The three-layer pre-LLM check (Section 13) that short-circuits greetings, off-topic/injection attempts, and exact-match cached answers before any retrieval or completion cost is incurred.
- **Sufficiency gate:** The threshold check inside `/api/retrieve` that determines whether enough approved knowledge exists to answer a question at all, distinct from the gatekeeper above.
- **BYOK:** Bring Your Own Key — an organisation-level toggle letting a leader supply their own LLM API key instead of using the platform-borne default.
