import { Suspense } from "react";
import { Metadata } from "next";
import KnowledgeAssistantChat from "@/components/chat/KnowledgeAssistantChat";

export const metadata: Metadata = {
  title: "Knowledge Assistant | Nakhoda",
  description: "Ask questions grounded in your organization's published knowledge (CHAT-1..14).",
};

export default function ChatPage() {
  return (
    <div>
      {/* useSearchParams (reading ?conversation=) needs a Suspense boundary. */}
      <Suspense fallback={null}>
        <KnowledgeAssistantChat />
      </Suspense>
    </div>
  );
}
