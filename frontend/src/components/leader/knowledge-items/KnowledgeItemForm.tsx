"use client";

import React, { useEffect, useState } from "react";
import { useRouter } from "next/navigation";
import Label from "@/components/form/Label";
import Input from "@/components/form/input/InputField";
import TextArea from "@/components/form/input/TextArea";
import Select from "@/components/form/Select";
import Button from "@/components/ui/button/Button";
import PreviewModal from "./PreviewModal";
import { useModal } from "@/hooks/useModal";
import { Sparkles } from "lucide-react";
import {
  ApiError,
  KnowledgeCategory,
  KnowledgeItem,
  KnowledgeItemInput,
  KnowledgeVersion,
  Product,
  createKnowledgeItem,
  getAgentFacingSettings,
  listKnowledgeCategories,
  listProducts,
  regenerateKnowledgeField,
  suggestCategory,
  updateKnowledgeItem,
} from "@/lib/api";

// BUILD-6 (docs/prd.md §8.9, docs/adr.md ADR-035 #5) — regenerate one field
// at a time from wherever it's used on this form, keyed the same way
// knowledgeBuilder.ts's REGENERATABLE_FIELDS is on the backend.
type RegeneratableField = "title" | "approved_content" | "question_variations" | "customer_response_example";

const LANGUAGE_OPTIONS = [
  { value: "ms", label: "Bahasa Melayu" },
  { value: "en", label: "English" },
];

type FormState = {
  title: string;
  category_id: string;
  product_id: string;
  approved_content: string;
  deadlineMode: boolean;
  receiptDays: string;
  language: string;
  tags: string;
  question_variations: string;
  customer_response_example: string;
  is_official_fact: boolean;
  effective_date: string;
};

function toFormState(item?: KnowledgeItem, version?: KnowledgeVersion | null): FormState {
  return {
    title: item?.title ?? "",
    category_id: item?.category_id ? String(item.category_id) : "none",
    product_id: item?.product_id ? String(item.product_id) : "none",
    approved_content: version?.approved_content ?? "",
    deadlineMode: version?.renewal_receipt_days != null,
    receiptDays: version?.renewal_receipt_days == null ? "" : String(version.renewal_receipt_days),
    language: version?.language ?? "ms",
    tags: version?.tags?.join(", ") ?? "",
    question_variations: version?.question_variations ?? "",
    customer_response_example: version?.customer_response_example ?? "",
    is_official_fact: version?.is_official_fact ?? false,
    effective_date: version?.effective_date ?? "",
  };
}

function toInput(form: FormState): KnowledgeItemInput {
  return {
    title: form.title,
    category_id: form.category_id === "none" ? null : Number(form.category_id),
    product_id: form.product_id === "none" ? null : Number(form.product_id),
    ...(form.deadlineMode ? { renewal_receipt_days: Number(form.receiptDays) } : { approved_content: form.approved_content }),
    language: form.language,
    tags: form.tags
      .split(",")
      .map((t) => t.trim())
      .filter(Boolean),
    question_variations: form.question_variations || null,
    customer_response_example: form.customer_response_example || null,
    is_official_fact: form.is_official_fact,
    effective_date: form.effective_date || null,
  };
}

export default function KnowledgeItemForm({
  item,
  version,
  previewRevision,
}: {
  item?: KnowledgeItem;
  version?: KnowledgeVersion | null;
  previewRevision?: string | null;
}) {
  const router = useRouter();
  const isEditing = !!item;

  const [categories, setCategories] = useState<KnowledgeCategory[]>([]);
  const [products, setProducts] = useState<Product[]>([]);
  const [form, setForm] = useState<FormState>(() => toFormState(item, version));
  const validDeadline = /^\d+$/.test(form.receiptDays) && Number(form.receiptDays) <= 366;
  const [error, setError] = useState<string | null>(null);
  const [isSaving, setIsSaving] = useState(false);
  const [regeneratingField, setRegeneratingField] = useState<RegeneratableField | null>(null);
  const [isSuggestingCategory, setIsSuggestingCategory] = useState(false);
  const { isOpen: isPreviewOpen, openModal: openPreview, closeModal: closePreview } = useModal();

  async function handleRegenerate(field: RegeneratableField) {
    setError(null);
    setRegeneratingField(field);
    try {
      const value = await regenerateKnowledgeField(field, {
        title: form.title,
        approved_content: form.approved_content,
        question_variations: form.question_variations,
        customer_response_example: form.customer_response_example,
      });
      setForm((prev) => ({ ...prev, [field]: value }));
    } catch (err) {
      setError(err instanceof ApiError ? err.message : "Could not regenerate that field right now.");
    } finally {
      setRegeneratingField(null);
    }
  }

  async function handleSuggestCategory() {
    setError(null);
    setIsSuggestingCategory(true);
    try {
      const result = await suggestCategory(form.title, form.approved_content);
      if (result.category_id) {
        setForm((prev) => ({ ...prev, category_id: String(result.category_id) }));
      } else {
        setError("Could not find a matching category — try picking one manually.");
      }
    } catch {
      setError("Could not suggest a category right now.");
    } finally {
      setIsSuggestingCategory(false);
    }
  }

  function RegenerateButton({ field }: { field: RegeneratableField }) {
    return (
      <button
        type="button"
        onClick={() => handleRegenerate(field)}
        disabled={regeneratingField !== null}
        className="inline-flex items-center gap-1 text-theme-xs font-medium text-brand-800 dark:text-brand-500 hover:underline disabled:opacity-50"
      >
        <Sparkles className="h-3 w-3" />
        {regeneratingField === field ? "Regenerating…" : "Regenerate with AI"}
      </button>
    );
  }

  useEffect(() => {
    listKnowledgeCategories().then(setCategories).catch(() => {});
    listProducts().then(setProducts).catch(() => {});
    getAgentFacingSettings()
      .then((settings) => {
        const lang = settings.enabled_languages?.[0] ?? "ms";
        if (!version) setForm((prev) => ({ ...prev, language: lang }));
      })
      .catch(() => {});
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, []);

  const categoryOptions = [
    { value: "none", label: "Uncategorized" },
    ...categories
      .filter((c) => c.status === "active" || c.id === item?.category_id)
      .map((c) => ({ value: String(c.id), label: c.status === "active" ? c.name : `${c.name} (Inactive)` })),
  ];

  const productOptions = [
    { value: "none", label: "General (no product)" },
    ...products
      .filter((p) => p.status === "active" || p.id === item?.product_id)
      .map((p) => ({ value: String(p.id), label: p.status === "active" ? p.name : `${p.name} (Inactive)` })),
  ];

  async function handleSubmit() {
    setError(null);
    setIsSaving(true);
    try {
      const input = toInput(form);
      if (isEditing && item) {
        await updateKnowledgeItem(item.id, input);
      } else {
        await createKnowledgeItem(input);
      }
      router.push("/leader/knowledge-items");
    } catch (err) {
      setError(err instanceof ApiError ? err.message : "Unable to save knowledge item.");
    } finally {
      setIsSaving(false);
    }
  }

  return (
    <div className="space-y-6">
      {error && (
        <div className="rounded-lg border border-error-500 bg-error-50 px-4 py-3 text-sm text-error-600 dark:border-error-500/30 dark:bg-error-500/15 dark:text-error-400">
          {error}
        </div>
      )}

      <div>
        <div className="mb-1.5 flex items-center justify-between">
          <Label htmlFor="title" className="mb-0">
            Title <span className="text-error-500">*</span>
          </Label>
          {!form.deadlineMode && <RegenerateButton field="title" />}
        </div>
        <Input id="title" disabled={form.deadlineMode && item?.current_version_id != null} value={form.title} onChange={(e) => setForm({ ...form, title: e.target.value })} />
      </div>

      <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
        <div>
          <div className="mb-1.5 flex items-center justify-between">
            <Label className="mb-0">Category</Label>
            <button
              type="button"
              onClick={handleSuggestCategory}
              disabled={isSuggestingCategory || !form.title.trim() || (form.deadlineMode ? !validDeadline : !form.approved_content.trim())}
              className="inline-flex items-center gap-1 text-theme-xs font-medium text-brand-800 dark:text-brand-500 hover:underline disabled:opacity-50"
            >
              <Sparkles className="h-3 w-3" />
              {isSuggestingCategory ? "Suggesting…" : "Suggest category"}
            </button>
          </div>
          <Select
            key={`category-${item?.id ?? "new"}-${categories.length}`}
            options={categoryOptions}
            defaultValue={form.category_id}
            onChange={(value) => setForm({ ...form, category_id: value })}
          />
        </div>
        <div>
          <Label>Product</Label>
          <Select
            key={`product-${item?.id ?? "new"}-${products.length}`}
            options={productOptions}
            defaultValue={form.product_id}
            onChange={(value) => setForm({ ...form, product_id: value })}
          />
        </div>
      </div>

      <div className="grid grid-cols-1 gap-4 sm:grid-cols-3">
        <div>
          <Label>Content Type</Label>
          <div className="mt-2 flex items-center gap-2">
            <input
              type="checkbox"
              id="is_official_fact"
              checked={form.is_official_fact}
              onChange={(e) => setForm({ ...form, is_official_fact: e.target.checked })}
              className="h-4 w-4 rounded border-gray-300 text-brand-800 dark:text-brand-500 focus:ring-brand-500/20"
            />
            <label htmlFor="is_official_fact" className="text-sm text-gray-700 dark:text-gray-300">
              Official product fact (prioritised over sales guidance)
            </label>
          </div>
        </div>
        <div>
          <Label>Language</Label>
          <Select
            key={`language-${item?.id ?? "new"}`}
            options={LANGUAGE_OPTIONS}
            defaultValue={form.language}
            onChange={(value) => setForm({ ...form, language: value })}
          />
        </div>
        {!form.deadlineMode && <div>
          <Label htmlFor="effective-date">Effective Date</Label>
          <Input
            id="effective-date"
            type="date"
            value={form.effective_date}
            onChange={(e) => setForm({ ...form, effective_date: e.target.value })}
          />
        </div>}
      </div>

      {!isEditing && (
        <label className="flex items-center gap-3 text-sm font-medium">
          <input type="checkbox" checked={form.deadlineMode} onChange={(e) => setForm({ ...form, deadlineMode: e.target.checked })} />
          Renewal receipt deadline rule
        </label>
      )}

      {form.deadlineMode ? (
        <div>
          <Label htmlFor="receipt-days">Minimum calendar days before policy expiry</Label>
          <Input id="receipt-days" type="number" min="0" max="366" value={form.receiptDays}
            onChange={(e) => setForm({ ...form, receiptDays: e.target.value })} />
          <p className="mt-2 text-sm text-gray-600 dark:text-obsidian-on-surface-variant">
            The provider must receive the application by this deadline. Saving creates a draft. Publish it to make it available in the assistant’s deadline checker. Ordinary chat does not use this rule.
          </p>
        </div>
      ) : <>
      <div>
        <div className="mb-1.5 flex items-center justify-between">
          <Label htmlFor="approved-content" className="mb-0">
            Approved Content <span className="text-error-500">*</span>
          </Label>
          <RegenerateButton field="approved_content" />
        </div>
        <TextArea
          value={form.approved_content}
          onChange={(value) => setForm({ ...form, approved_content: value })}
          rows={14}
          placeholder="Write the grounding content the assistant should base its answer on — full sentences, as if explaining the policy or process directly to an agent."
          hint="This is what the assistant grounds its answer in — write it the way you'd want an agent to receive it."
        />
      </div>

      <div>
        <div className="mb-1.5 flex items-center justify-between">
          <Label htmlFor="question-variations" className="mb-0">Question Variations</Label>
          <RegenerateButton field="question_variations" />
        </div>
        <TextArea
          value={form.question_variations}
          onChange={(value) => setForm({ ...form, question_variations: value })}
          rows={3}
          placeholder={"How do I file a claim?\nWhat's the process for submitting a claim?"}
          hint="One question per line. For general scripts, keep only wording variants that the same example fully answers. Product and official-fact answers use Approved Content."
        />
      </div>

      <div>
        <div className="mb-1.5 flex items-center justify-between">
          <Label htmlFor="customer-response" className="mb-0">Customer-Facing Response Example</Label>
          <RegenerateButton field="customer_response_example" />
        </div>
        <TextArea
          value={form.customer_response_example}
          onChange={(value) => setForm({ ...form, customer_response_example: value })}
          rows={3}
          placeholder='Optional wording an agent could use with a customer.'
          hint="Keep facts, numbers and conditions in Approved Content. Only a unique exact question for a general script can return this example directly."
        />
      </div>

      </>}

      <div>
        <Label htmlFor="tags">Tags</Label>
        <Input
          id="tags"
          value={form.tags}
          onChange={(e) => setForm({ ...form, tags: e.target.value })}
          placeholder="comma, separated, tags"
        />
      </div>

      <div className="flex items-center justify-between gap-3">
        <div>{!form.deadlineMode && (
          <Button size="sm" variant="outline" onClick={openPreview} disabled={!form.approved_content.trim()}>Preview</Button>
        )}</div>
        <div className="flex items-center gap-3">
          <Button size="sm" variant="outline" onClick={() => router.push("/leader/knowledge-items")}>
            Cancel
          </Button>
          <Button
            size="sm"
            onClick={handleSubmit}
            disabled={isSaving || !form.title.trim() || (form.deadlineMode ? !validDeadline : !form.approved_content.trim())}
          >
            {isSaving ? "Saving..." : "Save"}
          </Button>
        </div>
      </div>

      <PreviewModal
        isOpen={isPreviewOpen}
        draftTarget={item && version && previewRevision && JSON.stringify(form) === JSON.stringify(toFormState(item, version))
          ? { itemId: item.id, versionId: version.id, version: version.version_number, revision: previewRevision } : null}
        onClose={closePreview}
        title={form.title}
        approvedContent={form.approved_content}
        questionVariations={form.question_variations}
        customerResponseExample={form.customer_response_example}
      />
    </div>
  );
}
