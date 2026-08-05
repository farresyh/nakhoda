import { Suspense } from "react";
import KnowledgeAssistantChat from "@/components/chat/KnowledgeAssistantChat";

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
