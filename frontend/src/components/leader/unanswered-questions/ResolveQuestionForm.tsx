"use client";

import React, { useEffect, useState } from "react";
import Button from "@/components/ui/button/Button";
import Checkbox from "@/components/form/input/Checkbox";
import Input from "@/components/form/input/InputField";
import TextArea from "@/components/form/input/TextArea";
import Select from "@/components/form/Select";
import {
  ApiError,
  KnowledgeCategory,
  Product,
  UnansweredQuestionDetail,
  listKnowledgeCategories,
  listProducts,
  resolveUnansweredQuestion,
} from "@/lib/api";

type Mode = "direct" | "publish";

export default function ResolveQuestionForm({
  question,
  onResolved,
}: {
  question: UnansweredQuestionDetail;
  onResolved: () => void;
}) {
  const [mode, setMode] = useState<Mode>("publish");
  const [products, setProducts] = useState<Product[]>([]);
  const [categories, setCategories] = useState<KnowledgeCategory[]>([]);

  const [answerText, setAnswerText] = useState(question.web_draft_answer ?? "");

  const [title, setTitle] = useState(question.web_draft_answer ? question.question_text : "");
  const [categoryId, setCategoryId] = useState<string>(question.category_id ? String(question.category_id) : "");
  const [productId, setProductId] = useState<string>(question.product_id ? String(question.product_id) : "");
  const [approvedContent, setApprovedContent] = useState(question.web_draft_answer ?? "");
  // Pre-filled with the original phrasing so this exact question keeps
  // matching gatekeeper layer 3 (docs/adr.md ADR-012 point 3) going forward.
  const [questionVariations, setQuestionVariations] = useState(question.question_text);
  const [customerResponseExample, setCustomerResponseExample] = useState("");
  const [confirmPiiRemoved, setConfirmPiiRemoved] = useState(false);

  const [isSubmitting, setIsSubmitting] = useState(false);
  const [error, setError] = useState<string | null>(null);

  useEffect(() => {
    listProducts().then(setProducts).catch(() => setProducts([]));
    listKnowledgeCategories().then(setCategories).catch(() => setCategories([]));
  }, []);

  async function handleSubmit(e: React.FormEvent) {
    e.preventDefault();
    setError(null);
    setIsSubmitting(true);
    try {
      if (mode === "direct") {
        await resolveUnansweredQuestion(question.id, { mode: "direct", resolution_answer_text: answerText });
      } else {
        await resolveUnansweredQuestion(question.id, {
          mode: "publish",
          title,
          category_id: categoryId ? Number(categoryId) : null,
          product_id: productId ? Number(productId) : null,
          approved_content: approvedContent,
          question_variations: questionVariations || null,
          customer_response_example: customerResponseExample || null,
          confirm_pii_removed: confirmPiiRemoved,
        });
      }
      onResolved();
    } catch (err) {
      setError(err instanceof ApiError ? err.message : "Unable to resolve this question.");
    } finally {
      setIsSubmitting(false);
    }
  }

  return (
    <form onSubmit={handleSubmit} className="space-y-4 border-t border-gray-100 p-5 dark:border-white/[0.05]">
      <div className="flex rounded-lg border border-gray-200 p-0.5 dark:border-gray-800">
        {(["publish", "direct"] as Mode[]).map((value) => (
          <button
            key={value}
            type="button"
            onClick={() => setMode(value)}
            className={`flex-1 rounded-md px-3 py-1.5 text-theme-sm font-medium transition ${
              mode === value
                ? "bg-brand-500 text-brand-950"
                : "text-gray-500 hover:text-gray-800 dark:text-gray-400 dark:hover:text-white"
            }`}
          >
            {value === "publish" ? "Publish as Knowledge" : "Resolve Without Publishing"}
          </button>
        ))}
      </div>

      {error && (
        <div className="rounded-lg border border-error-500 bg-error-50 px-4 py-3 text-sm text-error-600 dark:border-error-500/30 dark:bg-error-500/15 dark:text-error-400">
          {error}
        </div>
      )}

      {question.web_draft_answer && (
        <div className="rounded-lg border border-amber-300/60 bg-amber-50/70 px-3.5 py-2 text-theme-xs text-amber-800 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-300">
          ✨ Form ini telah dipra-isi secara automatik daripada draf carian web. Anda boleh menyunting sebelum menerbitkannya ke Pustaka Pengetahuan.
        </div>
      )}

      {mode === "direct" ? (
        <div className="space-y-3">
          <p className="text-theme-xs text-gray-500 dark:text-gray-400">
            For anything too customer-specific, confidential, or one-off to reuse as shared knowledge. Only the
            agent will see this answer.
          </p>
          <TextArea
            placeholder="Type the answer for the agent..."
            rows={4}
            value={answerText}
            onChange={setAnswerText}
          />
          <Button size="sm" disabled={isSubmitting || !answerText.trim()}>
            {isSubmitting ? "Resolving…" : "Resolve"}
          </Button>
        </div>
      ) : (
        <div className="space-y-3">
          <Input placeholder="Knowledge item title" value={title} onChange={(e) => setTitle(e.target.value)} />
          <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
            <Select
              options={products.map((p) => ({ value: String(p.id), label: p.name }))}
              placeholder="No specific product (General)"
              defaultValue={productId}
              onChange={setProductId}
            />
            <Select
              options={categories.map((c) => ({ value: String(c.id), label: c.name }))}
              placeholder="No category"
              defaultValue={categoryId}
              onChange={setCategoryId}
            />
          </div>
          <TextArea
            placeholder="The approved answer, grounding text for the assistant..."
            rows={4}
            value={approvedContent}
            onChange={setApprovedContent}
          />
          <TextArea
            placeholder="Question variations agents might ask, one per line"
            rows={2}
            value={questionVariations}
            onChange={setQuestionVariations}
          />
          <TextArea
            placeholder="Example response an agent could give a customer (optional)"
            rows={2}
            value={customerResponseExample}
            onChange={setCustomerResponseExample}
          />
          <Checkbox
            id="confirm-pii-removed"
            checked={confirmPiiRemoved}
            onChange={setConfirmPiiRemoved}
            label="I've removed any customer-specific personal identifiers from this content."
          />
          <Button
            size="sm"
            disabled={isSubmitting || !title.trim() || !approvedContent.trim() || !confirmPiiRemoved}
          >
            {isSubmitting ? "Publishing…" : "Publish as Knowledge"}
          </Button>
        </div>
      )}
    </form>
  );
}
