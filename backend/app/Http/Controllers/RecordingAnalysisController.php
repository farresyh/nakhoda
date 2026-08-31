<?php

namespace App\Http\Controllers;

use App\Jobs\TranscribeRecordingAnalysis;
use App\Models\RecordingAnalysis;
use App\Models\User;
use App\Services\UsageService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * docs/adr.md ADR-040 #10/#17 — "Analyze a Recording" (On-the-Spot Coach
 * only). Every method is scoped to "belongs to the requesting agent", a
 * STRICTER bar than plain org-scoping (same pattern as ConversationController
 * — CONV-2) — and unlike Conversation, there is deliberately no leader-facing
 * equivalent anywhere in this codebase for this table, no exception. A
 * leader hitting any of these routes gets the same 403 an agent from another
 * organization would, via the same ownership check, not a different code path.
 */
class RecordingAnalysisController extends Controller
{
    public function index(Request $request)
    {
        $recordings = RecordingAnalysis::query()
            ->where('agent_id', $request->user()->id)
            ->orderByDesc('created_at')
            ->paginate(20);

        return response()->json(['recording_analyses' => $recordings]);
    }

    public function show(Request $request, RecordingAnalysis $recordingAnalysis)
    {
        abort_if($recordingAnalysis->agent_id !== $request->user()->id, 403, 'Not your recording.');

        return response()->json(['recording_analysis' => $recordingAnalysis]);
    }

    /**
     * docs/adr.md ADR-040 #5 — the browser PUTs the file straight to R2 with
     * this URL, never through this server. object_key is generated here
     * (not client-supplied) so an agent can never write outside their own
     * org/agent prefix.
     */
    public function presignUpload(Request $request)
    {
        $data = $request->validate([
            'extension' => ['required', 'string', 'max:10', 'regex:/^[a-zA-Z0-9]+$/'],
        ]);

        $objectKey = sprintf(
            'recording-analyses/%d/%d/%s.%s',
            $request->user()->organization_id,
            $request->user()->id,
            Str::uuid(),
            $data['extension']
        );

        // 90 minutes of audio at realistic voice-memo bitrates rarely
        // exceeds a few hundred MB — 15 minutes is generous headroom for a
        // slow mobile upload without leaving the URL valid indefinitely.
        $presigned = Storage::disk('r2')->temporaryUploadUrl($objectKey, now()->addMinutes(15));

        return response()->json([
            'upload_url' => $presigned['url'],
            'headers' => $presigned['headers'],
            'object_key' => $objectKey,
        ]);
    }

    /**
     * Confirms a presigned upload actually landed, creates the row, and
     * kicks off transcription. There is no server-side verification that the
     * object really exists at this point — TranscribeRecordingAnalysis's own
     * download step is where a missing/failed upload surfaces (as a failed
     * job), not here.
     */
    public function store(Request $request, UsageService $usage)
    {
        $data = $request->validate([
            'object_key' => ['required', 'string', 'starts_with:recording-analyses/'],
            'label' => ['nullable', 'string', 'max:255'],
            'duration_seconds' => ['nullable', 'integer', 'min:1'],
        ]);

        // The object_key's own org/agent prefix (set by presignUpload above)
        // is the real boundary — this just refuses to accept a key visibly
        // scoped to someone else's prefix, defense in depth.
        $expectedPrefix = sprintf('recording-analyses/%d/%d/', $request->user()->organization_id, $request->user()->id);
        abort_unless(str_starts_with($data['object_key'], $expectedPrefix), 403, 'Invalid upload reference.');

        $this->enforceRoleplayQuota($request->user(), $usage);

        $recording = RecordingAnalysis::create([
            'agent_id' => $request->user()->id,
            'label' => $data['label'] ?? null,
            'object_key' => $data['object_key'],
            'duration_seconds' => $data['duration_seconds'] ?? null,
            'status' => 'uploaded',
        ]);

        TranscribeRecordingAnalysis::dispatch($recording);

        return response()->json(['recording_analysis' => $recording], 201);
    }

    /**
     * docs/adr.md ADR-040 #7 — agent reviews/corrects the transcript before
     * analysis runs; only meaningful while ready_for_review.
     */
    public function update(Request $request, RecordingAnalysis $recordingAnalysis)
    {
        abort_if($recordingAnalysis->agent_id !== $request->user()->id, 403, 'Not your recording.');
        abort_if($recordingAnalysis->status !== 'ready_for_review', 422, 'This transcript is not open for editing right now.');

        $data = $request->validate([
            'transcript' => ['required', 'string'],
            'label' => ['sometimes', 'nullable', 'string', 'max:255'],
        ]);

        $recordingAnalysis->update($data);

        return response()->json(['recording_analysis' => $recordingAnalysis->fresh()]);
    }

    /**
     * docs/adr.md ADR-040 #8 — the actual GPT-4o call happens in Next.js
     * (/llm/recording-analysis, ADR-004's completion-calls-in-frontend
     * split), not here. This just flips the state so the UI can show
     * "Analyzing…" immediately and so a second click can't fire a duplicate
     * call while the first is still in flight.
     */
    public function startAnalysis(Request $request, RecordingAnalysis $recordingAnalysis)
    {
        abort_if($recordingAnalysis->agent_id !== $request->user()->id, 403, 'Not your recording.');
        abort_if($recordingAnalysis->status !== 'ready_for_review', 422, 'This recording is not ready for analysis.');

        $recordingAnalysis->update(['status' => 'analyzing']);

        return response()->json(['recording_analysis' => $recordingAnalysis->fresh()]);
    }

    /**
     * Called by Next.js after the GPT-4o call resolves — success stores the
     * structured report and completes the pipeline; failure (analysis_error
     * present) reverts to ready_for_review so the agent can simply retry
     * rather than getting stuck at a terminal 'failed' state over what's
     * often a transient LLM-call error, not a broken recording.
     */
    public function storeAnalysis(Request $request, RecordingAnalysis $recordingAnalysis)
    {
        abort_if($recordingAnalysis->agent_id !== $request->user()->id, 403, 'Not your recording.');
        abort_if($recordingAnalysis->status !== 'analyzing', 422, 'This recording is not currently being analyzed.');

        $data = $request->validate([
            'analysis_summary' => ['required_without:analysis_error', 'nullable', 'string'],
            'analysis_moments' => ['required_without:analysis_error', 'nullable', 'array'],
            'analysis_moments.*.quote' => ['required_with:analysis_moments', 'string'],
            'analysis_moments.*.issue' => ['required_with:analysis_moments', 'string'],
            'analysis_moments.*.score' => ['required_with:analysis_moments', 'integer', 'min:0', 'max:100'],
            'analysis_moments.*.suggestion' => ['required_with:analysis_moments', 'string'],
            'analysis_moments.*.better_response_example' => ['required_with:analysis_moments', 'string'],
            'analysis_moments.*.why' => ['required_with:analysis_moments', 'string'],
            'analysis_moments.*.pillar' => ['sometimes', 'nullable', 'string'],
            'analysis_moments.*.client_context' => ['sometimes', 'nullable', 'string'],
            'transcript' => ['sometimes', 'nullable', 'string'],
            'analysis_error' => ['required_without:analysis_summary', 'nullable', 'string'],
        ]);

        if (! empty($data['analysis_error'])) {
            $recordingAnalysis->update(['status' => 'ready_for_review', 'error_message' => $data['analysis_error']]);
        } else {
            $updateData = [
                'status' => 'completed',
                'analysis_summary' => $data['analysis_summary'],
                'analysis_moments' => $data['analysis_moments'],
                'error_message' => null,
            ];
            if (isset($data['transcript']) && ! empty($data['transcript'])) {
                $updateData['transcript'] = $data['transcript'];
            }
            $recordingAnalysis->update($updateData);
        }

        return response()->json(['recording_analysis' => $recordingAnalysis->fresh()]);
    }

    public function destroy(Request $request, RecordingAnalysis $recordingAnalysis)
    {
        abort_if($recordingAnalysis->agent_id !== $request->user()->id, 403, 'Not your recording.');

        if ($recordingAnalysis->object_key) {
            Storage::disk('r2')->delete($recordingAnalysis->object_key);
        }
        $recordingAnalysis->delete();

        return response()->json(status: 204);
    }

    /**
     * docs/adr.md ADR-040 #12 — consumes 1 unit from the existing roleplay
     * pool (no third quota dimension), gated at upload-confirm — the
     * "Analyze a Recording" equivalent of a roleplay session-start. Exact
     * same enforcement shape as RoleplaySessionController::enforceRoleplayQuota()
     * (BYOK bypass, 80%-warning/100%-block via evaluateAndNotify()).
     */
    private function enforceRoleplayQuota(User $user, UsageService $usage): void
    {
        $organization = $user->organization;

        if ($usage->isBypassed($organization)) {
            return;
        }

        $status = $usage->evaluateAndNotify($organization, 'roleplay', $user);

        abort_if(
            $status['status'] === 'blocked',
            422,
            "Your team's monthly usage limit has been reached for this month. Please contact your leader."
        );
    }
}
