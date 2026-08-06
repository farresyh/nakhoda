import { Metadata } from "next";
import ConversationHistoryManager from "@/components/chat/ConversationHistoryManager";

export const metadata: Metadata = {
  title: "Conversation History | Nakhoda",
  description: "Review past Knowledge Assistant conversations (CONV-2/3/7).",
};

export default function ChatHistoryPage() {
  return (
    <div>
      <ConversationHistoryManager />
    </div>
  );
}
