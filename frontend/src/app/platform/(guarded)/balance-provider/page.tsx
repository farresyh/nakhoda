import PlatformBalanceProviderManager from "@/components/platform/PlatformBalanceProviderManager";
import { Metadata } from "next";

export const metadata: Metadata = {
  title: "Balance Provider | Platform Console",
};

export default function PlatformBalanceProviderPage() {
  return (
    <div>
      <div className="mb-6">
        <h2 className="text-xl font-semibold text-gray-800 dark:text-white/90">Balance Provider</h2>
        <p className="mt-1 text-theme-sm text-gray-500 dark:text-gray-400">
          Remaining balance on the platform&apos;s own LLM accounts — DeepSeek refreshes live; OpenAI and DeepInfra
          have no balance API, so update those from their own dashboard.
        </p>
      </div>
      <PlatformBalanceProviderManager />
    </div>
  );
}
