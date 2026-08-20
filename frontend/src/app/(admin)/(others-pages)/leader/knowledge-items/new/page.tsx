import ComponentCard from "@/components/common/ComponentCard";
import PageBreadcrumb from "@/components/common/PageBreadCrumb";
import KnowledgeItemForm from "@/components/leader/knowledge-items/KnowledgeItemForm";
import { Sparkles } from "lucide-react";
import Link from "next/link";
import { Metadata } from "next";
import React from "react";

export const metadata: Metadata = {
  title: "Add Knowledge Item | Nakhoda",
  description: "Create a new knowledge item",
};

export default function NewKnowledgeItemPage() {
  return (
    <div>
      <PageBreadcrumb pageTitle="Add Knowledge Item" />
      <div className="space-y-6">
        {/* Points at the same conversational path BUILD-1..9/ADR-071 already
            builds this from — a leader stuck filling this form manually
            doesn't need a different feature, just a pointer to the one
            that exists. */}
        <div className="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-gray-200 bg-gray-50 px-4 py-3 dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container">
          <div className="flex items-center gap-2 text-sm text-gray-600 dark:text-obsidian-on-surface-variant">
            <Sparkles className="h-4 w-4 shrink-0 text-brand-800 dark:text-brand-500" />
            Don&apos;t know how to fill this in? Chat it through with Knowledge Builder instead.
          </div>
          <Link
            href="/leader/knowledge-builder"
            className="inline-flex shrink-0 items-center gap-1.5 rounded-lg px-4 py-2.5 text-sm font-medium whitespace-nowrap text-gray-700 ring-1 ring-inset ring-gray-300 hover:bg-gray-50 dark:text-obsidian-on-surface-variant dark:ring-obsidian-outline-variant dark:hover:bg-obsidian-surface-container-high"
          >
            <Sparkles className="h-4 w-4" />
            Use Knowledge Builder
          </Link>
        </div>
        <ComponentCard title="Add Knowledge Item">
          <KnowledgeItemForm />
        </ComponentCard>
      </div>
    </div>
  );
}
