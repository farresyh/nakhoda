import type { Metadata } from "next";
import Link from "next/link";
import PlatformPaidExpiryPreview from "@/components/platform/PlatformPaidExpiryPreview";

export const metadata: Metadata = { title: "Paid subscription expiry preview | Platform Console" };

export default function PaidExpiryPreviewPage() {
  return (
    <div className="min-w-0">
      <header className="mb-6 space-y-2">
        <Link
          href="/platform/organizations"
          className="inline-flex min-h-11 items-center text-theme-sm font-medium text-brand-800 hover:underline focus-visible:outline-2 focus-visible:outline-brand-800 dark:text-brand-400 dark:focus-visible:outline-brand-400"
        >
          Back to Organizations
        </Link>
        <h1 className="text-xl font-semibold text-gray-800 dark:text-obsidian-on-surface">Paid subscription expiry preview</h1>
        <p className="text-theme-sm text-gray-500 dark:text-obsidian-on-surface-variant">
          See which organizations may need a payment check before you make any decision about access.
        </p>
      </header>
      <PlatformPaidExpiryPreview />
    </div>
  );
}
