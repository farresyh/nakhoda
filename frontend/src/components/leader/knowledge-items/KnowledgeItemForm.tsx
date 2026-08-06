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
import {
  ApiError,
  KnowledgeCategory,
  KnowledgeContentType,
  KnowledgeItem,
  KnowledgeItemInput,
  KnowledgeVersion,
  Product,
  createKnowledgeItem,
  listKnowledgeCategories,
  listProducts,
  updateKnowledgeItem,
} from "@/lib/api";

const CONTENT_TYPE_OPTIONS: { value: KnowledgeContentType; label: string }[] = [
  { value: "general", label: "General" },
  { value: "product_fact", label: "Product Fact" },
  { value: "sales_guidance", label: "Sales Guidance" },
];

type FormState = {
  title: string;
  category_id: string;
  product_id: string;
  approved_content: string;
  language: string;
  tags: string;
  question_variations: string;
  customer_response_example: string;
  content_type: KnowledgeContentType;
  effective_date: string;
};

function toFormState(item?: KnowledgeItem, version?: KnowledgeVersion | null): FormState {
  return {
    title: item?.title ?? "",
    category_id: item?.category_id ? String(item.category_id) : "none",
    product_id: item?.product_id ? String(item.product_id) : "none",
    approved_content: version?.approved_content ?? "",
    language: version?.language ?? "mixed",
    tags: version?.tags?.join(", ") ?? "",
    question_variations: version?.question_variations ?? "",
    customer_response_example: version?.customer_response_example ?? "",
    content_type: version?.content_type ?? "general",
    effective_date: version?.effective_date ?? "",
  };
}

function toInput(form: FormState): KnowledgeItemInput {
  return {
    title: form.title,
    category_id: form.category_id === "none" ? null : Number(form.category_id),
    product_id: form.product_id === "none" ? null : Number(form.product_id),
    approved_content: form.approved_content,
    language: form.language || "mixed",
    tags: form.tags
      .split(",")
      .map((t) => t.trim())
      .filter(Boolean),
    question_variations: form.question_variations || null,
    customer_response_example: form.customer_response_example || null,
    content_type: form.content_type,
    effective_date: form.effective_date || null,
  };
}

export default function KnowledgeItemForm({
  item,
  version,
}: {
  item?: KnowledgeItem;
  version?: KnowledgeVersion | null;
}) {
  const router = useRouter();
  const isEditing = !!item;

  const [categories, setCategories] = useState<KnowledgeCategory[]>([]);
  const [products, setProducts] = useState<Product[]>([]);
  const [form, setForm] = useState<FormState>(() => toFormState(item, version));
  const [error, setError] = useState<string | null>(null);
  const [isSaving, setIsSaving] = useState(false);
  const { isOpen: isPreviewOpen, openModal: openPreview, closeModal: closePreview } = useModal();

  useEffect(() => {
    listKnowledgeCategories().then(setCategories).catch(() => {});
    listProducts().then(setProducts).catch(() => {});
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
        <Label htmlFor="title">
          Title <span className="text-error-500">*</span>
        </Label>
        <Input id="title" value={form.title} onChange={(e) => setForm({ ...form, title: e.target.value })} />
      </div>

      <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
        <div>
          <Label>Category</Label>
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
          <Select
            key={`content-type-${item?.id ?? "new"}`}
            options={CONTENT_TYPE_OPTIONS}
            defaultValue={form.content_type}
            onChange={(value) => setForm({ ...form, content_type: value as KnowledgeContentType })}
          />
        </div>
        <div>
          <Label htmlFor="language">Language</Label>
          <Input
            id="language"
            value={form.language}
            onChange={(e) => setForm({ ...form, language: e.target.value })}
            placeholder="mixed / en / bm"
          />
        </div>
        <div>
          <Label htmlFor="effective-date">Effective Date</Label>
          <Input
            id="effective-date"
            type="date"
            value={form.effective_date}
            onChange={(e) => setForm({ ...form, effective_date: e.target.value })}
          />
        </div>
      </div>

      <div>
        <Label htmlFor="approved-content">
          Approved Content <span className="text-error-500">*</span>
        </Label>
        <TextArea
          value={form.approved_content}
          onChange={(value) => setForm({ ...form, approved_content: value })}
          rows={14}
          placeholder="Write the grounding content the assistant should base its answer on — full sentences, as if explaining the policy or process directly to an agent."
          hint="This is what the assistant grounds its answer in — write it the way you'd want an agent to receive it."
        />
      </div>

      <div>
        <Label htmlFor="question-variations">Question Variations</Label>
        <TextArea
          value={form.question_variations}
          onChange={(value) => setForm({ ...form, question_variations: value })}
          rows={3}
          placeholder={"How do I file a claim?\nWhat's the process for submitting a claim?"}
          hint="Different ways an agent might phrase this question, one per line. Also used as the exact-match fast-path cache."
        />
      </div>

      <div>
        <Label htmlFor="customer-response">Customer-Facing Response Example</Label>
        <TextArea
          value={form.customer_response_example}
          onChange={(value) => setForm({ ...form, customer_response_example: value })}
          rows={3}
          placeholder='Write the exact reply an agent could read to a customer, e.g. "To file a claim, log into the portal and..."'
        />
      </div>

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
        <Button size="sm" variant="outline" onClick={openPreview} disabled={!form.approved_content.trim()}>
          Preview
        </Button>
        <div className="flex items-center gap-3">
          <Button size="sm" variant="outline" onClick={() => router.push("/leader/knowledge-items")}>
            Cancel
          </Button>
          <Button
            size="sm"
            onClick={handleSubmit}
            disabled={isSaving || !form.title.trim() || !form.approved_content.trim()}
          >
            {isSaving ? "Saving..." : "Save"}
          </Button>
        </div>
      </div>

      <PreviewModal
        isOpen={isPreviewOpen}
        onClose={closePreview}
        title={form.title}
        approvedContent={form.approved_content}
        questionVariations={form.question_variations}
        customerResponseExample={form.customer_response_example}
      />
    </div>
  );
}
