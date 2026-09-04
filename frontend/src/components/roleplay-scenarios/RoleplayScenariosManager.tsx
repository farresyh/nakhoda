"use client";

import React, { useEffect, useRef, useState } from "react";
import Link from "next/link";
import DataTableContainer, { STICKY_FIRST_COL_CLASS, STICKY_LAST_COL_CLASS } from "@/components/common/DataTableContainer";
import { Column, DataTable } from "@/components/ui/data-table/DataTable";
import Badge from "@/components/ui/badge/Badge";
import Button from "@/components/ui/button/Button";
import { Modal } from "@/components/ui/modal";
import { useModal } from "@/hooks/useModal";
import Label from "@/components/form/Label";
import Input from "@/components/form/input/InputField";
import TextArea from "@/components/form/input/TextArea";
import Select from "@/components/form/Select";
import IconActionButton from "@/components/common/IconActionButton";
import { PencilIcon, PlusIcon } from "@/icons";
import { Mic, Play, Sparkles, Zap } from "lucide-react";
import { useRouter, useSearchParams } from "next/navigation";
import { useAuth } from "@/context/AuthContext";
import {
  ApiError,
  Product,
  RoleplayScenario,
  RoleplayScenarioInput,
  RoleplayTrainingType,
  createOnTheSpotSession,
  createRoleplayScenario,
  createRoleplaySession,
  listProducts,
  listRoleplayScenarios,
  listRoleplayTrainingTypes,
  setRoleplayScenarioStatus,
  suggestRoleplayScenario,
  updateRoleplayScenario,
} from "@/lib/api";

const DIFFICULTY_OPTIONS = [
  { value: "easy", label: "Easy" },
  { value: "medium", label: "Medium" },
  { value: "hard", label: "Hard" },
];

const emptyForm: RoleplayScenarioInput = {
  training_type_id: null,
  product_id: null,
  title: "",
  customer_personality: "",
  difficulty: "medium",
  situation_brief: "",
};

/**
 * ROLE-4/12 (docs/prd.md §8.5), docs/adr.md ADR-017, ADR-026 #7. Ownership
 * (created_by) — not role — decides what a scenario badge/edit affordance
 * shows: shared (created_by=null) is leader-owned, everything else belongs
 * to the agent who created it. canEdit() mirrors the backend's
 * RoleplayScenarioController::authorizeEdit() exactly so the UI never offers
 * an action the API would 403 on.
 */
export default function RoleplayScenariosManager() {
  const { user } = useAuth();
  const isLeader = user?.role === "leader";
  const router = useRouter();
  const searchParams = useSearchParams();

  const [scenarios, setScenarios] = useState<RoleplayScenario[]>([]);
  const [startingId, setStartingId] = useState<number | null>(null);
  const [isStartingOnTheSpot, setIsStartingOnTheSpot] = useState(false);
  const [trainingTypes, setTrainingTypes] = useState<RoleplayTrainingType[]>([]);
  const [products, setProducts] = useState<Product[]>([]);
  const [isLoading, setIsLoading] = useState(true);
  const [listError, setListError] = useState<string | null>(null);

  const { isOpen, openModal, closeModal } = useModal();
  const [editing, setEditing] = useState<RoleplayScenario | null>(null);
  const [form, setForm] = useState<RoleplayScenarioInput>(emptyForm);
  const [formError, setFormError] = useState<string | null>(null);
  const [isSaving, setIsSaving] = useState(false);
  const [isEnhancing, setIsEnhancing] = useState(false);
  const [pendingStatusId, setPendingStatusId] = useState<number | null>(null);

  async function refresh() {
    setIsLoading(true);
    setListError(null);
    try {
      const [scenarioList, trainingTypeList, productList] = await Promise.all([
        listRoleplayScenarios(),
        listRoleplayTrainingTypes(),
        listProducts(),
      ]);
      setScenarios(scenarioList);
      setTrainingTypes(trainingTypeList);
      setProducts(productList);
    } catch (err) {
      setListError(err instanceof ApiError ? err.message : "Unable to load scenarios.");
    } finally {
      setIsLoading(false);
    }
  }

  useEffect(() => {
    refresh();
  }, []);

  function canEdit(scenario: RoleplayScenario): boolean {
    if (!user) return false;
    return scenario.created_by === null ? isLeader : scenario.created_by === user.id;
  }

  function ownerLabel(scenario: RoleplayScenario): string {
    if (scenario.created_by === null) return "Shared";
    if (user && scenario.created_by === user.id) return "You";
    return scenario.creator?.name ?? "Another agent";
  }

  function openCreateModal() {
    setEditing(null);
    setForm({ ...emptyForm, training_type_id: trainingTypes[0]?.id ?? null });
    setFormError(null);
    openModal();
  }

  function openEditModal(scenario: RoleplayScenario) {
    setEditing(scenario);
    setForm({
      training_type_id: scenario.training_type_id,
      product_id: scenario.product_id,
      title: scenario.title,
      customer_personality: scenario.customer_personality,
      difficulty: scenario.difficulty,
      situation_brief: scenario.situation_brief,
    });
    setFormError(null);
    openModal();
  }

  // docs/adr.md ADR-071 #4/#6 — Scenario Builder redirects here with
  // ?scenario={id} right after auto-creating an (inactive) AI draft, so the
  // leader lands straight on Edit for that one row instead of having to
  // find it in the list themselves — same "review before it's live"
  // affordance Knowledge Builder gets from its own dedicated edit page,
  // just via this list's existing modal instead of a new route. Ref guards
  // against re-opening on every re-render/refresh.
  const autoOpenedRef = useRef(false);
  useEffect(() => {
    if (autoOpenedRef.current || isLoading) return;
    const targetId = searchParams.get("scenario");
    if (!targetId) return;
    const target = scenarios.find((s) => s.id === Number(targetId));
    if (!target) return;
    autoOpenedRef.current = true;
    openEditModal(target);
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [searchParams, scenarios, isLoading]);

  async function handleSubmit() {
    setFormError(null);
    setIsSaving(true);
    try {
      const payload = { ...form, training_type_id: form.training_type_id || null };
      if (editing) {
        await updateRoleplayScenario(editing.id, payload);
      } else {
        await createRoleplayScenario(payload);
      }
      closeModal();
      await refresh();
    } catch (err) {
      setFormError(err instanceof ApiError ? err.message : "Unable to save scenario.");
    } finally {
      setIsSaving(false);
    }
  }

  async function handleEnhanceWithAi() {
    if (!form.title.trim() || isEnhancing) return;
    setIsEnhancing(true);
    setFormError(null);
    try {
      const selectedTrainingType = trainingTypes.find((t) => t.id === form.training_type_id);
      const selectedProduct = products.find((p) => p.id === form.product_id);
      const suggestion = await suggestRoleplayScenario({
        title: form.title,
        training_type_name: selectedTrainingType?.name ?? null,
        product_name: selectedProduct?.name ?? null,
        customer_personality: form.customer_personality || null,
        rough_brief: form.situation_brief || null,
      });
      setForm((prev) => ({
        ...prev,
        situation_brief: suggestion.situation_brief,
        customer_personality: prev.customer_personality.trim()
          ? prev.customer_personality
          : suggestion.customer_personality,
      }));
    } catch (err) {
      setFormError(err instanceof ApiError ? err.message : "Tidak dapat menjana cadangan AI.");
    } finally {
      setIsEnhancing(false);
    }
  }

  async function toggleStatus(scenario: RoleplayScenario) {
    setPendingStatusId(scenario.id);
    try {
      const nextStatus = scenario.status === "active" ? "inactive" : "active";
      const updated = await setRoleplayScenarioStatus(scenario.id, nextStatus);
      setScenarios((prev) => prev.map((s) => (s.id === updated.id ? updated : s)));
    } catch {
      // Surfaced via the list still showing the old status; a retry is one click away.
    } finally {
      setPendingStatusId(null);
    }
  }

  async function handleStart(scenario: RoleplayScenario) {
    setStartingId(scenario.id);
    setListError(null);
    try {
      const session = await createRoleplaySession(scenario.id);
      router.push(`/roleplay/${session.id}`);
    } catch (err) {
      setListError(err instanceof ApiError ? err.message : "Unable to start a session for this scenario.");
      setStartingId(null);
    }
  }

  // ADR-039 #1 — On-the-Spot is a one-click coach session: no scenario, no
  // form, no difficulty. The backend creates an on_the_spot session directly.
  async function handleStartOnTheSpot() {
    setIsStartingOnTheSpot(true);
    setListError(null);
    try {
      const session = await createOnTheSpotSession();
      router.push(`/roleplay/${session.id}`);
    } catch (err) {
      setListError(err instanceof ApiError ? err.message : "Unable to start an On-the-Spot session.");
      setIsStartingOnTheSpot(false);
    }
  }

  const trainingTypeOptions = trainingTypes
    .filter((t) => t.status === "active")
    .map((t) => ({ value: String(t.id), label: t.name }));
  // Include the editing scenario's own training type even if it has since
  // been deactivated, so the edit form shows the current value.
  if (editing?.training_type_id && !trainingTypeOptions.some((o) => o.value === String(editing.training_type_id))) {
    const current = trainingTypes.find((t) => t.id === editing.training_type_id);
    if (current) trainingTypeOptions.push({ value: String(current.id), label: current.name });
  }
  const productOptions = products
    .filter((p) => p.status === "active")
    .map((p) => ({ value: String(p.id), label: p.name }));

  return (
    <div className="space-y-4">
      <div className="flex flex-wrap items-center justify-end gap-3">
        <Link
          href="/roleplay/history"
          className="inline-flex items-center gap-1.5 rounded-lg px-4 py-2.5 text-sm font-medium whitespace-nowrap text-gray-700 ring-1 ring-inset ring-gray-300 hover:bg-gray-50 dark:text-obsidian-on-surface-variant dark:ring-obsidian-outline-variant dark:hover:bg-obsidian-surface-container-high"
        >
          History
        </Link>
        <Button
          size="sm"
          variant="outline"
          startIcon={<Zap className="h-4 w-4" />}
          onClick={handleStartOnTheSpot}
          disabled={isStartingOnTheSpot}
        >
          {isStartingOnTheSpot ? "Starting…" : "On-the-Spot"}
        </Button>
        {/* docs/adr.md ADR-040 #4 — second entry point beside On-the-Spot,
            deliberately not on any other surface (Full Scenario/Knowledge
            Assistant/Knowledge Builder). */}
        <Link
          href="/roleplay/recording-analysis"
          className="inline-flex items-center gap-1.5 rounded-lg px-4 py-2.5 text-sm font-medium whitespace-nowrap text-gray-700 ring-1 ring-inset ring-gray-300 hover:bg-gray-50 dark:text-obsidian-on-surface-variant dark:ring-obsidian-outline-variant dark:hover:bg-obsidian-surface-container-high"
        >
          <Mic className="h-4 w-4" />
          Analyze a Recording
        </Link>
        <Button size="sm" startIcon={<PlusIcon />} onClick={openCreateModal}>
          Add Scenario
        </Button>
      </div>

      {listError && (
        <div className="rounded-lg border border-error-500 bg-error-50 px-4 py-3 text-sm text-error-600 dark:border-error-500/30 dark:bg-error-500/15 dark:text-error-400">
          {listError}
        </div>
      )}

      {/* ADR-067: lg:1024px split-point, not md:768px. */}
      <div className="hidden lg:block">
        <DataTableContainer>
          {isLoading ? (
            <div className="divide-y divide-gray-100 dark:divide-obsidian-outline-variant">
              {Array.from({ length: 4 }).map((_, i) => (
                <div key={i} className="flex gap-5 px-5 py-4">
                  {Array.from({ length: 6 }).map((__, j) => (
                    <div
                      key={j}
                      className="h-4 animate-pulse flex-1 rounded bg-gray-200 dark:bg-white/[0.06]"
                      style={{ flexBasis: j === 0 ? "40%" : "10%" }}
                    />
                  ))}
                </div>
              ))}
            </div>
          ) : (
            <DataTable
              value={scenarios}
              paginator
              rows={10}
              rowsPerPageOptions={[10, 25, 50]}
              emptyMessage={
                <div className="px-5 py-6 text-center text-gray-500 text-theme-sm dark:text-obsidian-on-surface-variant">
                  No scenarios yet — add one to start a role-play against it.
                </div>
              }
            >
              <Column
                field="title"
                header="Title"
                sortable
                headerClassName={STICKY_FIRST_COL_CLASS}
                bodyClassName={STICKY_FIRST_COL_CLASS}
                body={(scenario: RoleplayScenario) => (
                  <div>
                    <span className="block font-medium text-gray-800 text-theme-sm dark:text-obsidian-on-surface">
                      {scenario.title}
                    </span>
                    <span className="block max-w-md truncate text-gray-500 text-theme-xs dark:text-obsidian-on-surface-variant">
                      {scenario.customer_personality}
                    </span>
                  </div>
                )}
              />
              <Column
                field="training_type.name"
                header="Training Type"
                sortable
                body={(scenario: RoleplayScenario) => (
                  <span className="whitespace-nowrap text-gray-500 text-theme-sm dark:text-obsidian-on-surface-variant">
                    {scenario.training_type?.name ?? "—"}
                  </span>
                )}
              />
              <Column
                field="difficulty"
                header="Difficulty"
                sortable
                body={(scenario: RoleplayScenario) => (
                  <span className="whitespace-nowrap text-gray-500 text-theme-sm capitalize dark:text-obsidian-on-surface-variant">
                    {scenario.difficulty}
                  </span>
                )}
              />
              <Column
                field="owner"
                header="Owner"
                body={(scenario: RoleplayScenario) => (
                  <Badge size="sm" color={scenario.created_by === null ? "primary" : "light"}>
                    {ownerLabel(scenario)}
                  </Badge>
                )}
              />
              <Column
                field="status"
                header="Status"
                sortable
                body={(scenario: RoleplayScenario) => (
                  <Badge size="sm" color={scenario.status === "active" ? "success" : "light"}>
                    {scenario.status === "active" ? "Active" : "Inactive"}
                  </Badge>
                )}
              />
              <Column
                header="Actions"
                headerClassName={STICKY_LAST_COL_CLASS}
                bodyClassName={STICKY_LAST_COL_CLASS}
                body={(scenario: RoleplayScenario) => (
                  <div className="flex items-center gap-3">
                    {scenario.status === "active" && (
                      <Button
                        size="sm"
                        variant="outline"
                        startIcon={<Play className="h-3.5 w-3.5" />}
                        onClick={() => handleStart(scenario)}
                        disabled={startingId === scenario.id}
                      >
                        {startingId === scenario.id ? "Starting…" : "Start"}
                      </Button>
                    )}
                    {canEdit(scenario) ? (
                      <div className="flex items-center gap-3">
                        <IconActionButton
                          onClick={() => openEditModal(scenario)}
                          icon={<PencilIcon className="size-4" />}
                          label={`Edit ${scenario.title}`}
                        />
                        <button
                          onClick={() => toggleStatus(scenario)}
                          disabled={pendingStatusId === scenario.id}
                          className="text-theme-xs font-medium text-brand-800 dark:text-brand-500 hover:underline disabled:opacity-50"
                        >
                          {scenario.status === "active" ? "Deactivate" : "Activate"}
                        </button>
                      </div>
                    ) : (
                      <span className="text-gray-400 text-theme-xs dark:text-obsidian-on-surface-variant">
                        Read-only
                      </span>
                    )}
                  </div>
                )}
              />
            </DataTable>
          )}
        </DataTableContainer>
      </div>

      {/* Card view below lg:1024px (ADR-067), default pattern, see MASTER.md §11. */}
      <div className="space-y-3 lg:hidden">
        {isLoading &&
          Array.from({ length: 3 }).map((_, i) => (
            <div key={i} className="h-28 animate-pulse rounded-lg border border-gray-200 bg-white dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container" />
          ))}
        {!isLoading && scenarios.length === 0 && (
          <p className="rounded-lg border border-gray-200 bg-white px-4 py-6 text-center text-theme-sm text-gray-500 dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container dark:text-obsidian-on-surface-variant">
            No scenarios yet — add one to start a role-play against it.
          </p>
        )}
        {scenarios.map((scenario) => (
          <div
            key={scenario.id}
            className="rounded-lg border border-gray-200 bg-white p-4 dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container"
          >
            <div className="flex items-start justify-between gap-3">
              <div className="min-w-0">
                <p className="truncate font-medium text-gray-800 text-theme-sm dark:text-obsidian-on-surface">{scenario.title}</p>
                <p className="truncate text-theme-xs text-gray-500 dark:text-obsidian-on-surface-variant">{scenario.customer_personality}</p>
              </div>
              <Badge size="sm" color={scenario.status === "active" ? "success" : "light"}>
                {scenario.status === "active" ? "Active" : "Inactive"}
              </Badge>
            </div>
            <div className="mt-2 flex flex-wrap items-center gap-2">
              <Badge size="sm" color={scenario.created_by === null ? "primary" : "light"}>
                {ownerLabel(scenario)}
              </Badge>
              <span className="text-theme-xs text-gray-500 dark:text-obsidian-on-surface-variant">
                {scenario.training_type?.name ?? "—"} · <span className="capitalize">{scenario.difficulty}</span>
              </span>
            </div>
            <div className="mt-3 flex items-center justify-between gap-4 border-t border-gray-100 pt-3 dark:border-obsidian-outline-variant">
              {scenario.status === "active" ? (
                <Button
                  size="sm"
                  variant="outline"
                  startIcon={<Play className="h-3.5 w-3.5" />}
                  onClick={() => handleStart(scenario)}
                  disabled={startingId === scenario.id}
                >
                  {startingId === scenario.id ? "Starting…" : "Start"}
                </Button>
              ) : (
                <span />
              )}
              {canEdit(scenario) ? (
                <div className="flex items-center gap-4">
                  <IconActionButton
                    onClick={() => openEditModal(scenario)}
                    icon={<PencilIcon className="size-4" />}
                    label={`Edit ${scenario.title}`}
                    showLabel
                  />
                  <button
                    onClick={() => toggleStatus(scenario)}
                    disabled={pendingStatusId === scenario.id}
                    className="text-theme-xs font-medium text-brand-800 dark:text-brand-500 hover:underline disabled:opacity-50"
                  >
                    {scenario.status === "active" ? "Deactivate" : "Activate"}
                  </button>
                </div>
              ) : (
                <span className="text-gray-400 text-theme-xs dark:text-obsidian-on-surface-variant">Read-only</span>
              )}
            </div>
          </div>
        ))}
      </div>

      <Modal isOpen={isOpen} onClose={closeModal} size="lg" className="p-6">
        <h4 className="mb-5 text-lg font-medium text-gray-800 dark:text-white/90">
          {editing ? "Edit Scenario" : "Add Scenario"}
        </h4>
        <div className="space-y-5">
          {!editing && !isLeader && (
            <div className="rounded-lg border border-gray-200 bg-gray-50 px-4 py-3 text-sm text-gray-600 dark:border-white/[0.05] dark:bg-white/[0.03] dark:text-gray-400">
              This scenario will be private to you — other agents won&apos;t see it.
            </div>
          )}
          {formError && (
            <div className="rounded-lg border border-error-500 bg-error-50 px-4 py-3 text-sm text-error-600 dark:border-error-500/30 dark:bg-error-500/15 dark:text-error-400">
              {formError}
            </div>
          )}
          <div>
            <Label htmlFor="scenario-title">
              Title <span className="text-error-500">*</span>
            </Label>
            <Input
              id="scenario-title"
              value={form.title}
              onChange={(e) => setForm({ ...form, title: e.target.value })}
            />
          </div>
          <div className="grid grid-cols-2 gap-4">
            <div>
              <Label htmlFor="scenario-training-type">Training Type</Label>
              <Select
                key={`training-type-${editing?.id ?? "new"}`}
                options={[{ value: "", label: "None (uncategorized)" }, ...trainingTypeOptions]}
                placeholder="Select training type (optional)"
                defaultValue={form.training_type_id ? String(form.training_type_id) : ""}
                onChange={(value) => setForm({ ...form, training_type_id: value ? Number(value) : null })}
              />
            </div>
            <div>
              <Label htmlFor="scenario-product">Product (blank = general)</Label>
              <Select
                key={`product-${editing?.id ?? "new"}`}
                options={productOptions}
                placeholder="General (no specific product)"
                defaultValue={form.product_id ? String(form.product_id) : ""}
                onChange={(value) => setForm({ ...form, product_id: value ? Number(value) : null })}
              />
            </div>
          </div>
          <div className="grid grid-cols-3 gap-4">
            <div>
              <Label htmlFor="scenario-personality">
                Customer Personality <span className="text-error-500">*</span>
              </Label>
              <Input
                id="scenario-personality"
                placeholder="e.g. skeptical"
                value={form.customer_personality}
                onChange={(e) => setForm({ ...form, customer_personality: e.target.value })}
              />
            </div>
            <div>
              <Label htmlFor="scenario-difficulty">Difficulty</Label>
              <Select
                key={`difficulty-${editing?.id ?? "new"}`}
                options={DIFFICULTY_OPTIONS}
                defaultValue={form.difficulty}
                onChange={(value) => setForm({ ...form, difficulty: value as RoleplayScenarioInput["difficulty"] })}
              />
            </div>
          </div>
          <div>
            <div className="mb-1.5 flex items-center justify-between">
              <Label htmlFor="scenario-brief">
                Situation Brief <span className="text-error-500">*</span>
              </Label>
              <button
                type="button"
                onClick={handleEnhanceWithAi}
                disabled={isEnhancing || !form.title.trim()}
                className="inline-flex items-center gap-1.5 text-theme-xs font-medium text-brand-800 hover:underline disabled:opacity-50 dark:text-brand-500"
                title={!form.title.trim() ? "Isi tajuk dahulu untuk menggunakan bantuan AI" : "Kembangkan senario menggunakan AI"}
              >
                <Sparkles className={`h-3.5 w-3.5 ${isEnhancing ? "animate-spin" : ""}`} />
                {isEnhancing ? "Menjana..." : "✨ Kembangkan dengan AI"}
              </button>
            </div>
            <TextArea
              rows={5}
              placeholder="Concrete backstory the AI customer will act from, e.g. 'Customer already has a competitor policy, wants to compare price, skeptical of insurance agents.'"
              value={form.situation_brief}
              onChange={(value) => setForm({ ...form, situation_brief: value })}
            />
          </div>
          <div className="flex items-center justify-end gap-3">
            <Button size="sm" variant="outline" onClick={closeModal}>
              Cancel
            </Button>
            <Button
              size="sm"
              onClick={handleSubmit}
              disabled={
                isSaving ||
                !form.title.trim() ||
                !form.customer_personality.trim() ||
                !form.situation_brief.trim() ||
                !form.training_type_id
              }
            >
              {isSaving ? "Saving..." : "Save"}
            </Button>
          </div>
        </div>
      </Modal>
    </div>
  );
}
