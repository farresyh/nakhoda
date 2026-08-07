"use client";

import React, { useEffect, useState } from "react";
import Link from "next/link";
import {
  Table,
  TableBody,
  TableCell,
  TableHeader,
  TableRow,
} from "@/components/ui/table";
import TableSkeletonRows from "@/components/ui/table/TableSkeletonRows";
import Badge from "@/components/ui/badge/Badge";
import Button from "@/components/ui/button/Button";
import { Modal } from "@/components/ui/modal";
import { useModal } from "@/hooks/useModal";
import Label from "@/components/form/Label";
import Input from "@/components/form/input/InputField";
import TextArea from "@/components/form/input/TextArea";
import Select from "@/components/form/Select";
import { PencilIcon, PlusIcon } from "@/icons";
import { Play, Zap } from "lucide-react";
import { useRouter } from "next/navigation";
import { useAuth } from "@/context/AuthContext";
import {
  ApiError,
  Product,
  RoleplayScenario,
  RoleplayScenarioInput,
  RoleplayTrainingType,
  createRoleplayScenario,
  createRoleplaySession,
  listProducts,
  listRoleplayScenarios,
  listRoleplayTrainingTypes,
  setRoleplayScenarioStatus,
  updateRoleplayScenario,
} from "@/lib/api";

const DIFFICULTY_OPTIONS = [
  { value: "easy", label: "Easy" },
  { value: "medium", label: "Medium" },
  { value: "hard", label: "Hard" },
];

const emptyForm: RoleplayScenarioInput = {
  training_type_id: 0,
  product_id: null,
  title: "",
  customer_personality: "",
  difficulty: "medium",
  // Client feedback, 2026-08-08: this org's roleplay is conducted almost
  // entirely in Bahasa Melayu — "ms" (not "mixed"/"en") is the reliable
  // value for coaching.ts's `Write this report in ${session.language}`
  // instruction; "mixed" was found to make the LLM lean English.
  language: "ms",
  situation_brief: "",
  evaluation_method: "",
};

// ADR-034 #6 — same authoring aid as the Training Type form, scoped to
// "override" framing since a scenario's field only matters when it differs
// from its training type's own default.
const EVALUATION_METHOD_HELP =
  "Optional — overrides the training type's default methodology for this scenario only. Leave blank to inherit the training type's methodology (or generic coaching if it has none either). See the Training Type form for tips on writing one with an LLM.";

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

  const [scenarios, setScenarios] = useState<RoleplayScenario[]>([]);
  const [startingId, setStartingId] = useState<number | null>(null);
  const [isStartingQuickDrill, setIsStartingQuickDrill] = useState(false);
  const [trainingTypes, setTrainingTypes] = useState<RoleplayTrainingType[]>([]);
  const [products, setProducts] = useState<Product[]>([]);
  const [isLoading, setIsLoading] = useState(true);
  const [listError, setListError] = useState<string | null>(null);

  const { isOpen, openModal, closeModal } = useModal();
  const [editing, setEditing] = useState<RoleplayScenario | null>(null);
  const [form, setForm] = useState<RoleplayScenarioInput>(emptyForm);
  const [formError, setFormError] = useState<string | null>(null);
  const [isSaving, setIsSaving] = useState(false);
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
    setForm({ ...emptyForm, training_type_id: trainingTypes[0]?.id ?? 0 });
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
      language: scenario.language,
      situation_brief: scenario.situation_brief,
      evaluation_method: scenario.evaluation_method ?? "",
    });
    setFormError(null);
    openModal();
  }

  async function handleSubmit() {
    setFormError(null);
    setIsSaving(true);
    try {
      const payload = { ...form, evaluation_method: form.evaluation_method?.trim() || null };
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

  // ADR-033 #1 — Quick Drill defaults to a random active scenario, so this
  // entry point never asks which scenario first; roleplay_scenario_id is
  // left undefined and the backend picks.
  async function handleStartQuickDrill() {
    setIsStartingQuickDrill(true);
    setListError(null);
    try {
      const session = await createRoleplaySession(undefined, undefined, "quick_drill");
      router.push(`/roleplay/${session.id}`);
    } catch (err) {
      setListError(err instanceof ApiError ? err.message : "Unable to start a Quick Drill session — is there at least one active scenario?");
      setIsStartingQuickDrill(false);
    }
  }

  const trainingTypeOptions = trainingTypes
    .filter((t) => t.status === "active")
    .map((t) => ({ value: String(t.id), label: t.name }));
  const productOptions = products
    .filter((p) => p.status === "active")
    .map((p) => ({ value: String(p.id), label: p.name }));

  return (
    <div className="space-y-4">
      <div className="flex items-center justify-end gap-3">
        <Link
          href="/roleplay/history"
          className="inline-flex items-center gap-1.5 rounded-lg px-4 py-2.5 text-sm font-medium whitespace-nowrap text-gray-700 ring-1 ring-inset ring-gray-300 hover:bg-gray-50 dark:text-gray-400 dark:ring-gray-700 dark:hover:bg-white/[0.03]"
        >
          History
        </Link>
        <Button
          size="sm"
          variant="outline"
          startIcon={<Zap className="h-4 w-4" />}
          onClick={handleStartQuickDrill}
          disabled={isStartingQuickDrill}
        >
          {isStartingQuickDrill ? "Starting…" : "Quick Drill"}
        </Button>
        <Button size="sm" startIcon={<PlusIcon />} onClick={openCreateModal}>
          Add Scenario
        </Button>
      </div>

      {listError && (
        <div className="rounded-lg border border-error-500 bg-error-50 px-4 py-3 text-sm text-error-600 dark:border-error-500/30 dark:bg-error-500/15 dark:text-error-400">
          {listError}
        </div>
      )}

      <div className="overflow-hidden rounded-xl border border-gray-200 bg-white dark:border-white/[0.05] dark:bg-white/[0.03]">
        <div className="max-w-full overflow-x-auto">
          <Table>
            <TableHeader className="border-b border-gray-100 dark:border-white/[0.05]">
              <TableRow>
                <TableCell isHeader className="px-5 py-3 font-medium text-gray-500 text-start text-theme-xs dark:text-gray-400">
                  Title
                </TableCell>
                <TableCell isHeader className="whitespace-nowrap px-5 py-3 font-medium text-gray-500 text-start text-theme-xs dark:text-gray-400">
                  Training Type
                </TableCell>
                <TableCell isHeader className="whitespace-nowrap px-5 py-3 font-medium text-gray-500 text-start text-theme-xs dark:text-gray-400">
                  Difficulty
                </TableCell>
                <TableCell isHeader className="whitespace-nowrap px-5 py-3 font-medium text-gray-500 text-start text-theme-xs dark:text-gray-400">
                  Owner
                </TableCell>
                <TableCell isHeader className="whitespace-nowrap px-5 py-3 font-medium text-gray-500 text-start text-theme-xs dark:text-gray-400">
                  Status
                </TableCell>
                <TableCell isHeader className="whitespace-nowrap px-5 py-3 font-medium text-gray-500 text-start text-theme-xs dark:text-gray-400">
                  Actions
                </TableCell>
              </TableRow>
            </TableHeader>
            <TableBody className="divide-y divide-gray-100 dark:divide-white/[0.05]">
              {isLoading && <TableSkeletonRows columns={6} />}
              {!isLoading && scenarios.length === 0 && (
                <TableRow>
                  <TableCell className="px-5 py-6 text-center text-gray-500 text-theme-sm dark:text-gray-400">
                    No scenarios yet — add one to start a role-play against it.
                  </TableCell>
                </TableRow>
              )}
              {scenarios.map((scenario) => (
                <TableRow key={scenario.id}>
                  <TableCell className="px-5 py-4 text-start">
                    <span className="block font-medium text-gray-800 text-theme-sm dark:text-white/90">
                      {scenario.title}
                    </span>
                    <span className="block max-w-md truncate text-gray-500 text-theme-xs dark:text-gray-400">
                      {scenario.customer_personality}
                    </span>
                  </TableCell>
                  <TableCell className="whitespace-nowrap px-5 py-4 text-gray-500 text-start text-theme-sm dark:text-gray-400">
                    {scenario.training_type?.name ?? "—"}
                  </TableCell>
                  <TableCell className="whitespace-nowrap px-5 py-4 text-start capitalize text-gray-500 text-theme-sm dark:text-gray-400">
                    {scenario.difficulty}
                  </TableCell>
                  <TableCell className="whitespace-nowrap px-5 py-4 text-start">
                    <Badge size="sm" color={scenario.created_by === null ? "primary" : "light"}>
                      {ownerLabel(scenario)}
                    </Badge>
                  </TableCell>
                  <TableCell className="whitespace-nowrap px-5 py-4 text-start">
                    <Badge size="sm" color={scenario.status === "active" ? "success" : "light"}>
                      {scenario.status === "active" ? "Active" : "Inactive"}
                    </Badge>
                  </TableCell>
                  <TableCell className="whitespace-nowrap px-5 py-4 text-start">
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
                        <button
                          onClick={() => openEditModal(scenario)}
                          className="text-gray-500 hover:text-brand-500 dark:text-gray-400"
                          title="Edit"
                          aria-label={`Edit ${scenario.title}`}
                        >
                          <PencilIcon />
                        </button>
                        <button
                          onClick={() => toggleStatus(scenario)}
                          disabled={pendingStatusId === scenario.id}
                          className="text-theme-xs font-medium text-brand-500 hover:underline disabled:opacity-50"
                        >
                          {scenario.status === "active" ? "Deactivate" : "Activate"}
                        </button>
                      </div>
                    ) : (
                      <span className="text-gray-400 text-theme-xs dark:text-gray-500">
                        Read-only
                      </span>
                    )}
                    </div>
                  </TableCell>
                </TableRow>
              ))}
            </TableBody>
          </Table>
        </div>
      </div>

      <Modal isOpen={isOpen} onClose={closeModal} className="max-w-[600px] p-6">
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
              <Label htmlFor="scenario-training-type">
                Training Type <span className="text-error-500">*</span>
              </Label>
              <Select
                key={`training-type-${editing?.id ?? "new"}`}
                options={trainingTypeOptions}
                placeholder="Select training type"
                defaultValue={form.training_type_id ? String(form.training_type_id) : ""}
                onChange={(value) => setForm({ ...form, training_type_id: Number(value) })}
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
            <div>
              <Label htmlFor="scenario-language">Language</Label>
              <Input
                id="scenario-language"
                placeholder="e.g. en, ms, mixed"
                value={form.language}
                onChange={(e) => setForm({ ...form, language: e.target.value })}
              />
            </div>
          </div>
          <div>
            <Label htmlFor="scenario-brief">
              Situation Brief <span className="text-error-500">*</span>
            </Label>
            <TextArea
              rows={5}
              placeholder="Concrete backstory the AI customer will act from, e.g. 'Customer already has a competitor policy, wants to compare price, skeptical of insurance agents.'"
              value={form.situation_brief}
              onChange={(value) => setForm({ ...form, situation_brief: value })}
            />
          </div>
          <div>
            <Label htmlFor="scenario-evaluation-method">Evaluation Method Override</Label>
            <TextArea
              rows={4}
              placeholder="Leave blank to inherit the training type's methodology"
              value={form.evaluation_method ?? ""}
              onChange={(value) => setForm({ ...form, evaluation_method: value })}
            />
            <p className="mt-1.5 text-theme-xs text-gray-500 dark:text-gray-400">{EVALUATION_METHOD_HELP}</p>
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
