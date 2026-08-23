# Nakhoda Admin Panel — Design System (MASTER)

Source of truth for UI consistency across the whole app (Agent Portal + Leader/Admin Portal, one Next.js app per ADR-002). Built on TailAdmin free (ADR-011/ADR-019) — this document **names and locks the existing visual language**, it does not introduce a new one. No new colors, fonts, or icon style. Scope ruling: this is the "consistency, not redesign" pass ADR-025 already established a precedent for — see `docs/adr.md` ADR-041 for why this instance goes app-wide instead of the original 6-page scope.

**Update (ADR-076, 2026-08-23):** TailAdmin is no longer the *sole* component base — PrimeReact (unstyled mode) was added as a second primitive layer, superseding ADR-019's single-system rule. This doesn't change anything above: PrimeReact primitives carry zero visual language of their own (no theme pack), styled entirely via this document's existing tokens through each primitive's own `pt` classes, so "no new colors/fonts/icon style" still holds exactly. §6 below documents each landed PrimeReact primitive alongside the TailAdmin-era components it doesn't replace.

Audit basis: full read-only pass over `frontend/src/` (2026-08-09) — every rule below traces to a concrete inconsistency found in that audit, not a generic best-practice import.

---

## 1. Layout shell

| Element | Value | Source |
|---|---|---|
| Page wrapper | `p-4 mx-auto max-w-(--breakpoint-2xl) md:p-6` | `src/app/(admin)/layout.tsx:35` — already centralized, every page goes through it. **No change needed here.** |
| Sidebar width (expanded) | `290px` | `src/layout/AppSidebar.tsx` |
| Sidebar width (collapsed) | `90px` | same |
| Content offset | `lg:ml-[290px]` / `lg:ml-[90px]` | `layout.tsx` — **currently a duplicate magic number of the sidebar's own width, in a different file.** Fix: define `--sidebar-width-expanded`/`--sidebar-width-collapsed` once in `globals.css` `@theme`, consume from both files. |
| Header height | emergent (`py-3`/`py-4` + `h-10/h-11` icon buttons) | `src/layout/AppHeader.tsx` | Leave emergent — a hard height token isn't worth the churn; just stop introducing new one-off paddings here. |

Every page renders inside the shell — never add a second outer max-width/padding wrapper inside a page body. If a page needs to be narrower than the shell (e.g. a single settings form), constrain the *content*, not the shell (e.g. `max-w-2xl` on the form itself, shell padding stays as-is).

---

## 2. Breakpoints

Canonical set (already defined, `globals.css` `@theme`, keep as-is — do not add a competing scale):

`(base) → 2xsm:375px → xsm:425px → sm:640px → md:768px → lg:1024px → xl:1280px → 2xl:1536px → 3xl:2000px`

Mapping to the verification matrix:

| Test viewport | Governing tier |
|---|---|
| 320, 375 | base / `2xsm` |
| 390, 430 | `xsm` |
| 768 | `md` |
| 1024 | `lg` |
| 1280 | `xl` |
| 1440 | `xl` (no dedicated tier between 1280–1536, `xl` rules must not look starved at 1440) |
| 1920 | `2xl`/`3xl` boundary — content must not look lost inside the `max-w-(--breakpoint-2xl)` (1536px) shell cap; this is by design (line-length control), not a bug |

Mobile-first always: unprefixed classes are the 320px+ baseline. Never write a desktop-first override that has to be undone at `2xsm`.

---

## 3. Spacing

No new spacing tokens — Tailwind's default 4px-step scale is already systematic enough. What's missing is a **named convention per role**, so pages stop free-hand-picking values. Lock these:

| Role | Value |
|---|---|
| Page-level padding | handled by the shell (`p-4 md:p-6`) — never repeat inside a page |
| Section gap (stacked cards/blocks within a page) | `space-y-6` (24px) |
| Grid gutter (stat grids, form grids) | `gap-4 md:gap-6` |
| Card padding (header) | `px-6 py-5` |
| Card padding (body) | `p-4 sm:p-6` |
| Form field vertical gap | `space-y-5` (20px) within a `FormSection`/fieldset |
| Form grid column gap | `gap-x-6 gap-y-5` |
| Table row cell padding | whatever `ui/table/*` already sets — don't override per-page |

---

## 4. Typography

`globals.css` already defines a display scale (`title-2xl` down to `title-sm`, 30–72px) and `theme-xl/sm/xs` (20/14/12px) but **nothing named for the 24px page-title / 18px card-title / 16px body range that's actually used everywhere** — every component currently free-hands `text-2xl`, `text-lg`, `text-base` with no semantic name, which is how `ComponentCard`'s `text-base font-medium` header and every self-carding manager's `text-lg font-semibold` header drifted apart for the same job. Lock the roles (using existing raw Tailwind sizes, no new tokens needed):

| Role | Class | Used for |
|---|---|---|
| Page title | `text-2xl font-semibold text-gray-800 dark:text-white/90` | One per page, inside `PageHeader` (§8) |
| Card / section title | `text-lg font-semibold text-gray-800 dark:text-white/90` | `ComponentCard` header, every self-carding manager's own header — **must match**, this is the #1 drift found in the audit |
| Body | `text-sm text-gray-700 dark:text-gray-300` | Default paragraph/table text |
| Label | `text-sm font-medium text-gray-700 dark:text-gray-400` | Form field labels |
| Helper / metadata | `text-xs text-gray-500 dark:text-gray-400` | Timestamps, counts, helper text under inputs |
| Table header | `text-xs font-medium uppercase text-gray-500` | Already `ui/table`'s convention — keep |

---

## 5. Radius — three tiers, not five

**Superseded 2026-08-11 by ADR-047** (Obsidian Gold dark-luxury redesign) — the tier *structure* below (control < surface < overlay, bigger surface = bigger radius) stays, but every value moved down a step to match the redesign's tighter "architectural, disciplined" scale. Original audit context (Alert `rounded-xl`, Card `rounded-2xl`, Modal `rounded-3xl`, table-wrapper `rounded-xl` all filling the same role with no naming logic) is unchanged — only the concrete pixel values below are new:

| Tier | Radius | Applies to |
|---|---|---|
| `radius-control` | `rounded-md` (6px) | Button, Input, Select, TextArea, Badge-square variants, dropdown panels |
| `radius-surface` | `rounded-lg` (8px) | Card, StatCard, DataTableContainer, Alert |
| `radius-overlay` | `rounded-xl` (12px) | Modal — stays the largest since it's the most prominent surface |

Badge keeps `rounded-full` (pill), that's a distinct shape family, not part of this scale.

Rollout status: Card/StatCard/DataTableContainer/Button/Input/Modal (the shared components) are done — every page consuming them inherits the new radius automatically. Alert not yet touched (not on this redesign's proof-of-concept page); update when next touched.

---

## 6. Components

### Button (`ui/button/Button.tsx`)
Current: `sm` = `px-4 py-3` (~44px emergent height), `md` = `px-5 py-3.5` (~48px emergent height) — neither is a declared height, and neither cleanly lines up with Input's explicit `h-11` (44px) when a button sits next to an input in the same row.
**Fix**: declare heights explicitly.
- `sm` → `h-9 px-3.5 text-sm` (36px) — inline/table-row actions
- `md` → `h-11 px-5 text-sm` (44px) — matches Input/Select exactly, the default for forms/toolbars
- add `icon` size → `h-9 w-9` / `h-11 w-11` for icon-only buttons (touch-target minimum 44px met at `md`; `sm` icon buttons need `aria-label` + effectively ≥36px, acceptable for dense desktop toolbars but never the *only* way to trigger a mobile-critical action)

**ADR-076 PrimeReact primitive (landed):** `ui/button/Button.tsx` now wraps `primereact/button`'s `Button` (v10.9.8, `v10-stable` — not `latest`, see ADR-076's own version note) instead of a bare `<button>`. Public prop API (`children`/`size`/`variant`/`startIcon`/`endIcon`/`onClick`/`disabled`/`className`/`type`/`aria-label`) is unchanged, so no call site (46 across the app) needed touching. `unstyled: true, ripple: false` is set once, globally, via `PrimeReactProvider` in root `layout.tsx` — every Tailwind class above is still passed in verbatim through PrimeReact's `pt.root` slot, not a theme. Every future primitive in the foundation pass (Toast → form primitives → Modal → DataTable) reuses this same global provider, doesn't need its own `unstyled`/`ripple` prop.

### Badge
No change — `px-2.5 py-0.5 rounded-full`, sizes via font-size only. Already consistent. **Do** re-verify the success-variant contrast live in-browser (progress.md flagged this as fixed-then-regressed before — don't trust source alone).

### Input / Select / TextArea
No change — already `h-11 px-4 py-2.5 text-sm rounded-lg` consistently. This is the one control family that was already right; button now matches it.

### Card (`common/ComponentCard.tsx`)
- Radius `2xl` → `xl` (§5)
- Header: `px-6 py-5`, title `text-lg font-semibold` (§4, was `text-base font-medium`)
- Body: `p-4 sm:p-6` (keep)

### Modal (`ui/modal/index.tsx`)
- Radius `3xl` → `2xl` (§5)
- Add a `size` prop, replacing every call-site's own `max-w-[Npx]`:
  - `sm` → `max-w-[400px]` (confirm/delete dialogs)
  - `md` → `max-w-[560px]` (forms — covers the current 480/507/520/584 cluster)
  - `lg` → `max-w-[720px]` (preview/content-heavy — covers the current 600/640/700 cluster)
- Every existing call site migrates to one of these three; no new arbitrary widths added going forward.

**ADR-076 PrimeReact primitive (landed):** `ui/modal/index.tsx` now wraps `primereact/dialog`'s `Dialog` instead of a hand-rolled `fixed inset-0` + backdrop div pair. Public prop API (`isOpen`/`onClose`/`className`/`children`/`showCloseButton`/`isFullscreen`/`size`) unchanged, zero call-site changes across all 19 real consumers. `showHeader={false}` suppresses Dialog's own header/close-button entirely (PrimeReact only builds a close icon inside its header), so this file still renders its own close button — same no-header, floating-X look as before. `closeOnEscape`/`blockScroll` replace two manual `useEffect`s (Escape listener, body scroll lock); FocusTrap (PrimeReact's own) is a real accessibility gain the original never had. **Gotcha found live:** `closable` isn't just "show the header close icon" — Dialog's internal `isCloseOnEscape` gate is `props.closable && props.closeOnEscape`, so setting `closable={false}` (which seemed harmless since `showHeader={false}` already hides the icon) silently broke Escape-to-close too. Left `closable` at its default (`true`) once found. **Scroll gotcha (found live, ADR-077):** the mask must NOT use `flex items-center justify-center` + `overflow-y-auto` together — flexbox centering clips a dialog taller than the viewport (its top overflows above the scroll container's reachable range, unreachable by scrolling up). The mask is `flex overflow-y-auto` and the dialog card carries `m-auto` (canonical "safe centering": centers when it fits, top-aligns at the scroll start when taller). Don't "fix" a future clipping report by re-adding `items-center` to the mask — the fix lives on the child's `m-auto`.

### Drawer — **new capability**, `src/components/ui/drawer/Drawer.tsx` (ADR-076, PrimeReact primitive, landed)
The mobile-side-panel half of ADR-076 Decision #4's "Modal (Dialog + Drawer)" pairing — wraps `primereact/sidebar`. Genuinely new: nothing in the app used a general-purpose drawer/sheet before this (`src/layout/MoreSheet.tsx` is a bespoke, one-off bottom sheet built specifically for mobile nav, ADR-048 — not this reusable primitive, and untouched by this change). `<Drawer isOpen onClose title? position="right"|"left"|"bottom" className?>` — `position="bottom"` is the mobile-sheet shape (`rounded-t-2xl`, capped at `max-h-[85vh]`), `"right"`/`"left"` are a capped-width (`max-w-sm`) full-height side panel. Header row (title + close button), `dismissable`/`closeOnEscape`/`blockScroll` all on, same pattern as Modal. No real call site yet — verified via temp harness (all 3 positions, both themes, Escape/backdrop/close-button, then reverted), same as Toast/MultiSelect/Radio/Switch/DatePicker before it.

### DataTable + Paginator — **new capability**, `src/components/ui/data-table/DataTable.tsx` (ADR-076, PrimeReact primitive, landed — last of the foundation pass, deliberately)
Wraps `primereact/datatable` + `primereact/column`, exported as `DataTable`/`Column`. **ADOPTED APP-WIDE (2026-08-23, progress.md #46/#48/#49): all 21 hand-rolled `Manager.tsx` tables now use this component.** It does NOT replace `common/DataTableContainer.tsx` (that stays as the wrapper — the intended composition is DataTable inside it), and it leaves `ui/table/index.tsx` (`Table`/`TableHeader`/`TableRow`/`TableCell`) + `TableSkeletonRows.tsx` orphaned with zero real consumers — deletion is a proposed follow-up, founder decision pending. Styled to match the app's pre-adoption table visual language (base header/body cells live in the DataTable's own `pt.column.*`, not on Column — see progress.md #47 for why Column-level `pt` is dropped in v10.9.8 + React 19).
- **Intended composition: inside `DataTableContainer`, not standalone.** `DataTable`'s own `pt` deliberately leaves the wrapper/root background undefined rather than duplicating `DataTableContainer`'s `dark:bg-obsidian-surface-container` — found via a real visual check (a two-tone seam between the sticky first/last columns and the rest of the table) that was traced to the *verification harness* using a plain `dark:bg-gray-900` box instead of the real `DataTableContainer` wrapper, not a bug in the primitive itself. Confirmed clean once composed the intended way: `<DataTableContainer><DataTable>...</DataTable></DataTableContainer>`.
- **Header/body cell defaults match `ui/table/index.tsx`'s existing convention exactly** (`KnowledgeItemsListManager.tsx`'s `TableCell` classes: `px-5 py-3 text-start text-theme-xs font-medium text-gray-500` for headers, `px-5 py-4 text-theme-sm text-gray-700` for body). A column needing the sticky-first/last treatment adds `STICKY_FIRST_COL_CLASS`/`STICKY_LAST_COL_CLASS` (`DataTableContainer.tsx`) via `headerClassName`/`bodyClassName` — PrimeReact merges these alongside the wrapper's own defaults rather than replacing them.
- **Paginator** (`PrevPageLink PageLinks NextPageLink` template) mirrors the orphaned `tables/Pagination.tsx` demo's own visual language (text "Previous"/"Next" buttons, `bg-brand-500 text-brand-950` active-page pill) rather than PrimeReact's default icon-chevron look, so a table adopting this primitive doesn't introduce a second pagination style next to any page still using that pattern.
- **Stateful body cells — read body-visible state from row data, not external closure state.** Found live during the first real adoption (`ConversationHistoryManager`'s inline rename, progress.md #48): PrimeReact only re-invokes `Column` `body` templates when the `value` prop's array reference changes (the DataTable's row rendering keys off `value`/rows, not parent state), and any external state read inside a `body` closure is stale from mount. A `body` cell that flips on a state toggle (edit-mode inputs, expand chevrons, conditionally shown actions) will silently never update. **Pattern: derive the `value` array every render, merging ALL body-visible state into the row data** — `rows = data.map(d => ({ ...d, _editing: editingId === d.id, _editValue: editValue }))`, pass `value={rows}`, and have the `body` template read only from its row argument. The fresh array reference is what triggers the re-render, and reading from row data keeps the closure fresh. (Both halves matter: `_editing` alone made the toggle work but a `value={editValue}` read from external state still rendered stale.) Real uses across the app: `TeamManager` expansion chevron (`_isExpanded`), `KnowledgeCategoriesManager` reorder `_index`/`_isFirst`/`_isLast`, `UsageManager` Role-play sort field + fair-use amber (`roleplayUsed`/`chatFairUse`/`roleplayFairUse`), `ConversationHistoryManager` inline rename. Two corollaries learned in the field: (1) **a reorderable table must not have `sortable` columns** — client sort silently desyncs the displayed row from the array position the reorder buttons act on (`KnowledgeCategoriesManager` is deliberately sort-free); (2) transient in-flight `disabled`/label states (`pendingStatusId`, `startingId`, etc.) are sub-second and get corrected by the data-update re-render, so they're not worth the derived-row cost. If a future adopter needs richer stateful cells, PrimeReact's native `editMode="cell"` is the in-library alternative — not evaluated yet, nothing uses it.
- Deliberately **not** themed this pass: filtering UI, row grouping/reordering/resizing, row selection. None of the 21 real managers use any of these today — styling speculative PrimeReact DataTable features nobody's asked for would be exactly the "aspirational, not concrete work" MASTER.md's own discipline (§ intro) warns against. Add `pt` for these if/when a manager actually needs them.
- Verified via temp harness: 12-row dataset, sortable columns (click-to-sort, ascending icon confirmed), 5-rows/page pagination (page navigation, active-page styling), sticky first/last columns, both themes, zero console errors — then fully reverted.

### StatCard — **new shared component**, `src/components/common/StatCard.tsx`
Currently reimplemented near-identically 3x (`AnswerFeedbackListManager.tsx`, `UnansweredQuestionsListManager.tsx`, `LeaderDashboard.tsx`). Extract once: `rounded-xl border p-5 md:p-6`, `w-12 h-12` icon tile, value at `text-title-sm`, label at helper-text role (§4), optional `loading` prop (from the Dashboard variant, the most complete of the three).

### DataTableContainer — **new shared component**, `src/components/common/DataTableContainer.tsx`
`<div className="max-w-full overflow-x-auto">` + the `rounded-xl border` wrapper is copy-pasted into 11+ manager files. Extract once so a future fix (sticky header, min-width safeguard, empty-state slot) is a single-file change.

### PageHeader — **correction, not a new component**
The original audit claimed no shared page-title component exists — that was wrong. `src/components/common/PageBreadCrumb.tsx` (`PageBreadcrumb`) already fills this role and was already used consistently on all 24 `page.tsx` files (title + breadcrumb trail, same `text-xl font-semibold` size everywhere — no drift found there). The real bug was narrower: 7 pages *also* wrapped a `ComponentCard` around their manager purely to get a description line under the title, which duplicated the title a second time (§7). Fix: `PageBreadcrumb` gained an optional `description` prop instead of building a parallel `PageHeader` component — avoids a second component doing the same job as an already-consistent one.

### Toast — **new capability**, `src/components/ui/toast/Toast.tsx` (ADR-076, PrimeReact primitive, landed)
The app had zero notification primitive before this — every page showed success/error state inline, per-page. `ToastProvider` (mounted once, root `layout.tsx`, innermost of the context providers) wraps `primereact/toast`; `useToast()` gives any client component `{ success, error, warning, info }`, each taking a string or `{ summary, detail?, life? }`. Severity colors/icons reuse `ui/alert/Alert.tsx`'s existing tokens exactly (`success`/`error`/`warning-500`, `blue-light-500` for info — Alert's own "info" color, no new token) — same semantic language, not a new palette.
- **Card is a solid surface, not Alert's tinted wash.** Alert sits inline in normal page flow, so its `dark:bg-*-500/15` translucent wash reads fine against whatever's already there. Toast floats over arbitrary page content (`position:fixed`) — the same 15%-alpha wash let underlying content bleed through and hurt legibility, confirmed live in a light+dark browser check. Fixed: solid `bg-white dark:bg-obsidian-surface-container` (`ComponentCard`'s own elevated-surface tokens) + a 4px colored left-accent border (`border-l-{severity}-500`) carries the severity cue instead of a full color wash.
- **`zIndex.toast` raised to `1000000`, set on `PrimeReactProvider` in `layout.tsx`, not on the Toast component itself.** PrimeReact's `autoZIndex` assigns z-index via direct inline-style DOM manipulation (not a CSS class), so a Tailwind class on the toast's own `pt.root` can never win against it — found live (toast rendering fully hidden behind the app's `z-99999` sticky header) before tracing it to PrimeReact's own z-index mechanism, not a stacking-context/class-specificity issue. **Update:** every other zIndex key (overlay/menu/modal/tooltip) got the same treatment when the form primitives (below) landed — Dropdown/MultiSelect/Calendar panels use `overlay`, same class of bug, fixed proactively instead of rediscovering it per primitive. See `layout.tsx`'s own comment for the current full set.
- `appendTo={document.body}` (guarded for SSR) — portals the toast stack to `document.body` rather than PrimeReact's `'self'` default, standard practice for a true viewport-level overlay. Every later overlay-panel primitive (Dropdown, MultiSelect, Calendar) does the same.
- Auto-dismiss defaults to 4000ms (`life`, overridable per call). Close button gets an `aria-label="Close"` from PrimeReact itself, no extra work needed.

### Form primitives — `InputText`/`Select`/`MultiSelect`/`Checkbox`/`Radio`/`ToggleSwitch`/`DatePicker` (ADR-076, PrimeReact primitives, landed)
All 7 named in ADR-076 Decision #4 landed together. Real-usage coverage varied going in (grepped before migrating each): `InputField`/`Checkbox`/`Select` have many real call sites app-wide; `RadioSm` has one (`PlatformOrganizationsManager.tsx`); `Radio`/`Switch`/`MultiSelect`/`DatePicker` had **zero** real call sites (only reachable via the orphaned TailAdmin `form-elements/` demo files, which no route mounts) — still migrated per the ADR's explicit list, but with more design latitude since nothing depends on their exact prior look.
- **`InputField`/`Checkbox`/`Radio`/`RadioSm`/`Select` (`primereact/inputtext`, `checkbox`, `radiobutton`, `dropdown`)**: public prop API unchanged in every case, zero call-site changes (one later additive: `Select` gained an optional `disabled` prop — ADR-077's view-only client-record modal needed a disabled dropdown; backward-compatible, no existing caller touched). Checkbox/Radio's PrimeReact architecture splits a visually-hidden native input (`pt.input`, kept for real keyboard/focus/ARIA — a11y these files never had before) from a separately-styled `box`/`icon` — checked/selected-state classes are computed directly from this file's own props (same as before migration), not from PrimeReact's internal state hooks.
- **`Checkbox`**: preserves one pre-existing quirk from the original hand-rolled version — a `disabled` checkbox (regardless of `checked`) also showed a second, grey checkmark icon, layered outside PrimeReact's own icon slot (which only renders when `checked`). Confirmed unreachable in real usage (the one real disabled-Checkbox caller, `FaraidHeirInputGrid.tsx`, actually has no `disabled` prop on its `Checkbox` at all — an earlier grep match was a false positive from an unrelated sibling button). Left as-is rather than "fixed" — out of scope for a primitive migration, flagged here for whoever next touches it.
- **`Switch` (`primereact/inputswitch`)**: uncontrolled API preserved exactly (`defaultChecked`, not `checked` — this file still owns the state, InputSwitch is just fed it). Previously two plain `<div>`s with a manual `onClick` on the label — **no real `<input>`, no keyboard/ARIA support at all**. InputSwitch's real native checkbox fixes that for free. The knob is drawn via a Tailwind `before:` pseudo-element on InputSwitch's `slider` span (PrimeReact's own default theme draws it the same way, via CSS this app doesn't load in unstyled mode).
- **`MultiSelect` (`primereact/multiselect`)**: `display="chip"` reproduces the removable-chip look the original hand-rolled version built manually (no keyboard/ARIA, no outside-click/Escape-to-close before). Passes an explicit `id` via React's `useId()` — found a real hydration-mismatch console warning during verification (PrimeReact's internal auto-id counter desynced between server and client render under repeated Next.js client-side navigation in the same tab). The `useId()` fix stabilizes MultiSelect's own root id; PrimeReact's *internal* overlay-panel id (used for `aria-controls`) is still separately auto-generated and not user-configurable — confirmed the mismatch only reproduces after many (10+) client-side navigations of the same globally-mounted instance in one tab session, not on a normal single page visit, and doesn't affect any other primitive (Dropdown's overlay didn't reproduce it under the same repeated-navigation test). Flagged here, not fully solved — revisit if it ever surfaces on a real page once this primitive gets a real consumer.
- **`DatePicker` (`primereact/calendar`)**: full swap, not a wrap — was `flatpickr` (a separate third-party library, imperatively attached via `useEffect` to a plain `<input>` by DOM id). `flatpickr`/`flatpickr.css` are dropped from the app entirely (only this file and the one demo call site used them). Public prop names kept (`id`/`mode`/`label`/`placeholder`/`onChange`/`defaultDate`) but `onChange`'s signature changed shape (flatpickr's `Hook` → a plain `Date | Date[] | (Date|null)[] | null` value) since the only real call site is the orphaned demo file, updated in the same change.

---

## 7. The double-card root cause — resolution

7 pages wrap a `ComponentCard` shell around a manager component that *also* renders its own card internally (`leader/products`, `leader/agents`, `leader/knowledge-items`, `leader/knowledge-categories`, `leader/roleplay-training-types`, `leader/source-documents`, `leader/usage`) — card-inside-card, double border/padding, and (in some) the title rendered twice. 5 other pages don't do this (`unanswered-questions`, `answer-feedback`, `audit-log`, `settings`, `knowledge-builder`) and already self-card correctly.

**Resolution: drop the outer `ComponentCard` wrap on all 7** — the manager keeps its own single card, matching the majority/more-recent pattern. `page.tsx` becomes just `<PageBreadcrumb pageTitle="..." description="..." /> <XManager />`, no `ComponentCard` in the page file at all for these list/CRUD pages. `ComponentCard` remains available for pages that genuinely need a bare content box with no manager-owned chrome (e.g. a single settings section) — it's not being deleted, just stopped being double-applied.

---

## 8. Grid patterns

| Pattern | Classes | Use for |
|---|---|---|
| Single column | `max-w-2xl` (content-width constraint, not shell) | Settings forms, single-focus pages |
| Two-column form grid | `grid grid-cols-1 md:grid-cols-2 gap-x-6 gap-y-5` | Create/edit forms with paired fields |
| Primary + secondary (2/3 + 1/3) | `grid grid-cols-1 lg:grid-cols-3 gap-6` with `lg:col-span-2` on primary | Detail/review pages (e.g. Unanswered Question detail, Recording Analysis detail) |
| Stat row (up to 4) | `grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 md:gap-6` | Dashboard/list-page stat cards |
| Three-column card grid | `grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4 md:gap-6` | Scenario/product-style card browsing |

Never shrink a desktop N-column grid to the same N columns at mobile with just smaller gutters — always step down through the responsive prefixes above (stack at base, 2-col at `sm`/`md`, full N at `lg`).

---

## 9. Tables (responsive strategy)

**Amended after grilling (2026-08-09, see ADR-041 §3)** — the original "leader-facing = desktop-heavy" assumption was wrong: the founder confirmed mobile/iPad is the *primary* device for real client usage across the app, not an edge case (consistent with ADR-040 #15's existing note for On-the-Spot Coach specifically, now confirmed system-wide). Full stacked-card rebuild (11 tables, each needing its own field-priority decision) is real net-new feature work, not a consistency fix — out of scope for this pass, tracked as a named follow-up (§11).

What **is** in scope: keep horizontal-scroll inside `DataTableContainer` (§6) as the mechanism, but **touch-harden** it —
- Sticky first column (row identity) and sticky action column (last column) so a scrolled-right row still shows what row it is / what you can do to it. **Done (2026-08-19)** — `STICKY_FIRST_COL_CLASS`/`STICKY_LAST_COL_CLASS` exported from `DataTableContainer.tsx`, applied to the first/last `TableCell` (header + body) across all 17 files using it. Solid background on the sticky cell means it doesn't pick up a row's hover tint — accepted tradeoff, not a bug. `border-r`/`border-l` gives a subtle seam.
- Row height/tap targets sized for touch (≥44px effective row action tap area), not just desktop mouse precision. **Done** — `IconActionButton`, ADR-067.
- Visible scroll affordance (e.g. a subtle right-edge fade/shadow while more columns exist off-screen) so the scrollability itself isn't a mobile discoverability trap. **Done** — `DataTableContainer.tsx`'s right-edge fade.

Still bounded-container scroll, never page-level scroll — the "no accidental horizontal page scroll" requirement holds either way.

**Card/table split-point locked at `lg:1024px`** (`docs/adr.md` ADR-067, 2026-08-19) — use `lg:hidden` (card) / `lg:block` (table), **not** `md:hidden`/`md:block`. Verified against real device CSS-viewport widths: iPad mini portrait 744px, iPad/Air portrait 820px, iPad Pro 11" portrait 834px all fall under 1024 and correctly get the card view; only iPad Pro 12.9"/13" portrait (1024/1032px) and all iPad landscape widths (1133-1376px) stay on the table, where the extra width earns it. `md:768` under-serves the common case (iPad/Air/Pro-11 portrait all landed on the table despite being tablet-width, not desktop). This is the one rule §11's "named follow-up, decided per-file when touched" (ADR-047) left unpinned — now pinned for every file, existing and new.

---

## 10. Icons

Two systems coexist by design (ADR-025): `src/icons/` (hand-rolled SVG, TailAdmin-original) stays primary; `lucide-react` fills gaps TailAdmin's set doesn't cover (currently: `ThumbsUp`/`ThumbsDown`, `Drama`, `Tags`). **Do not migrate existing correct icons to Lucide** — this consistency pass adds no new icon-system churn. New icons needed during this refactor: prefer `src/icons/` if a visually-matching one exists, else Lucide.

---

## 11. Intentionally retained exceptions

- **Tables stay horizontal-scroll (touch-hardened) below the `lg:1024px` split-point only where a card view hasn't been built yet** (§9) — the stacked-card alternative named as a follow-up here was adopted going-forward by ADR-047 ("apply whenever a table is next touched, not a one-session retrofit of all 11") and is now live on 10 of 12 leader manager components. The remaining gap is not "card vs table" as a concept — it's rolling the same pattern (plus the `lg:1024` split-point, ADR-067) to the files that haven't been touched since ADR-047, tracked as ADR-066/067's rollout, not a fresh scoping session.
- **Dropdown panel widths** (`NotificationDropdown` 350/361px, `UserDropdown` 260px) — left as-is. Low risk, cosmetic-only, not part of the page-layout consistency problem the founder flagged.
- **`content_type`/domain-specific business fields** — untouched, this is a UI pass only (AGENTS.md §9).
- **Sign-in page marketing copy + demo dashboard chart pages** (`(chart)/bar-chart`, `(chart)/line-chart`) — same boundary ADR-025 already drew; not real product pages, left alone unless they cause a broken build.

---

## 12b. Verification plan (locked after grilling, ADR-041)

Mobile/iPad is the primary real-world device — verification weights mobile/tablet accordingly, not desktop-first:

- **6 representative pages** (dashboard, form-heavy, table-heavy, detail/view, settings, modal-interaction) — full click-through at every breakpoint in §2's matrix (320/375/390/430/768/1024/1280/1440/1920).
- **Remaining ~24 pages** — visual pass at 375px + 768px only (the two viewports most likely to break from shell/sidebar/grid changes), desktop spot-check, not full interaction testing.
- Badge success-variant contrast re-verified live in-browser regardless of source-level fix (progress.md precedent: fixed-in-source-then-regressed once already).

## 12. Accessibility carry-overs (already-locked, don't regress)

- Badge success-variant contrast must stay ≥4.5:1 (re-verify live, see §6).
- Existing `aria-label`s on icon-only buttons (AppHeader mobile toggle, chat textareas) — preserve through any markup changes.
- Every new/changed interactive element: visible focus ring, ≥44px touch target at `md` button size, keyboard-reachable.
