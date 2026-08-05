import ResolvedQuestionView from "@/components/chat/ResolvedQuestionView";

export default async function ResolvedQuestionPage({
  params,
}: {
  params: Promise<{ id: string }>;
}) {
  const { id } = await params;

  return (
    <div>
      <ResolvedQuestionView questionId={Number(id)} />
    </div>
  );
}
