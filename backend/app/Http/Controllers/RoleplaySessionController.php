<?php

namespace App\Http\Controllers;

use App\Models\RoleplayScenario;
use App\Models\RoleplaySession;
use App\Models\User;
use App\Services\UsageService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * ROLE-1..7 (docs/prd.md §8.5), docs/adr.md ADR-026. A session belongs to
 * exactly the agent who started it — same ownership bar ConversationController
 * sets, stricter than plain org-scoping. store() snapshots the scenario's
 * fields onto the session (ADR-026 #9) rather than reading through
 * roleplay_scenario_id live, so a later scenario edit/deactivation never
 * rewrites what a past (or in-progress) session actually used.
 *
 * Turn-by-turn message persistence (storeMessage) is deliberately a plain
 * generic create — the actual grounding + LLM completion call lives in
 * Next.js (/llm/roleplay-turn, ADR-026 #3), which calls this endpoint twice
 * per turn (once for the agent's message, once for the simulated customer's
 * reply), mirroring MessageController::store()'s shape from Phase 4.
 */
class RoleplaySessionController extends Controller
{
    public function index(Request $request)
    {
        $sessions = RoleplaySession::query()
            ->where('agent_id', $request->user()->id)
            ->orderByDesc('created_at')
            ->paginate(20);

        return response()->json(['roleplay_sessions' => $sessions]);
    }

    public function store(Request $request, UsageService $usage)
    {
        $user = $request->user();

        $data = $request->validate([
            'mode' => ['nullable', Rule::in(['full_scenario', 'quick_drill'])],
            // ADR-033 #1 — Quick Drill defaults to a random active scenario,
            // so roleplay_scenario_id is only required for full_scenario;
            // a leader/agent can still hand-pick one for quick_drill too.
            'roleplay_scenario_id' => ['required_unless:mode,quick_drill', 'nullable', 'integer'],
            'difficulty' => ['nullable', Rule::in(['easy', 'medium', 'hard'])],
        ]);

        $this->enforceRoleplayQuota($user, $usage);

        $mode = $data['mode'] ?? 'full_scenario';

        $visibleScenarios = RoleplayScenario::visibleTo($user)->where('status', 'active');

        $scenario = isset($data['roleplay_scenario_id'])
            ? (clone $visibleScenarios)->find($data['roleplay_scenario_id'])
            : (clone $visibleScenarios)->inRandomOrder()->first();

        abort_if(! $scenario, 404, 'Scenario not found.');

        $session = RoleplaySession::create([
            'agent_id' => $user->id,
            'roleplay_scenario_id' => $scenario->id,
            'mode' => $mode,
            'scenario_title' => $scenario->title,
            'training_type_name' => $scenario->trainingType->name,
            'product_id' => $scenario->product_id,
            'customer_personality' => $scenario->customer_personality,
            // ROLE-11 — repeat the same scenario or start a higher-difficulty
            // version; an explicit override wins, otherwise the scenario's own.
            'difficulty' => $data['difficulty'] ?? $scenario->difficulty,
            'language' => $scenario->language,
            'situation_brief' => $scenario->situation_brief,
            // ADR-034 #3 — resolved once here and snapshotted (never a live
            // join on later reads), same discipline as every other column
            // above: scenario's own override wins, else the training type's
            // default, else null (no methodology instruction at all).
            'evaluation_method' => $scenario->evaluation_method ?? $scenario->trainingType->evaluation_method,
            'status' => 'active',
        ]);

        return response()->json(['roleplay_session' => $session], 201);
    }

    /**
     * ROLE-7 "restart" (docs/adr.md ADR-026 #2) — abandons the current
     * session (no coaching report; it never settled) and immediately
     * creates a fresh one with the SAME snapshotted config, copied from the
     * session's own columns (not re-read from roleplay_scenario_id — the
     * scenario may have been edited or deactivated since, but a restart must
     * still reproduce exactly what this session was actually running).
     * Repeat (ROLE-11, from the history page after a session has `ended`) is
     * a different entry point calling the same store() endpoint fresh with
     * the original roleplay_scenario_id — this method is only for restarting
     * an in-progress session.
     */
    public function restart(Request $request, RoleplaySession $roleplaySession, UsageService $usage)
    {
        abort_if($roleplaySession->agent_id !== $request->user()->id, 403, 'Not your session.');
        abort_if($roleplaySession->status !== 'active', 422, 'Only an active session can be restarted.');

        // ADR-032 slice 2 — restart() creates a brand-new roleplay_sessions
        // row exactly like store() does; without this check it would be an
        // unmetered way around the roleplay pool.
        $this->enforceRoleplayQuota($request->user(), $usage);

        $roleplaySession->update(['status' => 'abandoned']);

        $newSession = RoleplaySession::create([
            'agent_id' => $roleplaySession->agent_id,
            'roleplay_scenario_id' => $roleplaySession->roleplay_scenario_id,
            'mode' => $roleplaySession->mode,
            'scenario_title' => $roleplaySession->scenario_title,
            'training_type_name' => $roleplaySession->training_type_name,
            'product_id' => $roleplaySession->product_id,
            'customer_personality' => $roleplaySession->customer_personality,
            'difficulty' => $roleplaySession->difficulty,
            'language' => $roleplaySession->language,
            'situation_brief' => $roleplaySession->situation_brief,
            'evaluation_method' => $roleplaySession->evaluation_method,
            'status' => 'active',
        ]);

        return response()->json(['roleplay_session' => $newSession], 201);
    }

    public function show(Request $request, RoleplaySession $roleplaySession)
    {
        abort_if($roleplaySession->agent_id !== $request->user()->id, 403, 'Not your session.');

        return response()->json([
            'roleplay_session' => $roleplaySession->load('messages'),
        ]);
    }

    public function storeMessage(Request $request, RoleplaySession $roleplaySession)
    {
        abort_if($roleplaySession->agent_id !== $request->user()->id, 403, 'Not your session.');

        $data = $request->validate([
            'role' => ['required', Rule::in(['agent', 'simulated_customer'])],
            'content' => ['required', 'string'],
            'round_feedback' => ['nullable', 'string'],
        ]);

        // ADR-033 #3 — 5-round cap, derived COUNT(), backend-enforced. One
        // round = one agent turn, so the 6th agent message is where the cap
        // bites; the customer's 5th reply is still allowed through.
        if ($roleplaySession->mode === 'quick_drill' && $data['role'] === 'agent') {
            $agentTurnsSoFar = $roleplaySession->messages()->where('role', 'agent')->count();
            abort_if($agentTurnsSoFar >= 5, 422, 'Quick Drill is limited to 5 rounds.');
        }

        $message = $roleplaySession->messages()->create($data);

        // ADR-033 #5 — round 5's customer reply completing (not an explicit
        // End click) is what auto-ends a Quick Drill session. The abort_if
        // above guarantees a 6th agent turn never reaches here, so a plain
        // agent-turn count is a safe way to detect "that was round 5".
        $sessionEnded = false;
        if ($roleplaySession->mode === 'quick_drill' && $data['role'] === 'simulated_customer' && $roleplaySession->status === 'active') {
            $agentTurnsSoFar = $roleplaySession->messages()->where('role', 'agent')->count();
            if ($agentTurnsSoFar >= 5) {
                $roleplaySession->update(['status' => 'ended', 'ended_at' => now()]);
                $sessionEnded = true;
            }
        }

        return response()->json(['roleplay_message' => $message, 'session_ended' => $sessionEnded], 201);
    }

    /**
     * ROLE-7 "end". Only an active session can be ended — an already
     * ended/abandoned one is a no-op 422, not a silent success, so the
     * frontend never mistakenly re-triggers coaching-report generation on
     * a session that already has one. ended_at is set here; coaching_*
     * columns are filled in afterward by storeCoachingReport() — this
     * method does not call the LLM itself (ADR-026 #5, that's Next.js's
     * job via /llm/roleplay-coaching).
     */
    public function end(Request $request, RoleplaySession $roleplaySession)
    {
        abort_if($roleplaySession->agent_id !== $request->user()->id, 403, 'Not your session.');
        abort_if($roleplaySession->status !== 'active', 422, 'This session is not active.');

        $roleplaySession->update(['status' => 'ended', 'ended_at' => now()]);

        return response()->json([
            'roleplay_session' => $roleplaySession->fresh()->load('messages'),
        ]);
    }

    /**
     * ROLE-8/9 (docs/adr.md ADR-026 #4/#5) — called once by Next.js's
     * /llm/roleplay-coaching right after end(), never by the agent directly.
     * Only valid on an already-ended session; coaching_score is an
     * indicative training aid (ROLE-9), never described as an official
     * assessment anywhere this value is surfaced.
     */
    public function storeCoachingReport(Request $request, RoleplaySession $roleplaySession)
    {
        abort_if($roleplaySession->agent_id !== $request->user()->id, 403, 'Not your session.');
        abort_if($roleplaySession->status !== 'ended', 422, 'This session has not been ended yet.');

        $data = $request->validate([
            'coaching_strengths' => ['required', 'array'],
            'coaching_improvement_areas' => ['required', 'array'],
            'coaching_missed_concerns' => ['required', 'array'],
            'coaching_better_response_example' => ['required', 'string'],
            'coaching_recommended_next_step' => ['required', 'string'],
            'coaching_score' => ['required', 'integer', 'min:0', 'max:100'],
        ]);

        $roleplaySession->update($data);

        return response()->json(['roleplay_session' => $roleplaySession->fresh()]);
    }

    /**
     * docs/adr.md ADR-029 #7/#10, ADR-032 #8 — gated at session-create time
     * only (not per-turn inside a session). BYOK orgs bypass entirely.
     * Non-numeric per ADR-029 #9 — same reply text and shape as
     * completion.ts's QUOTA_EXCEEDED_REPLY, kept in sync by convention
     * (there is no shared string across the Laravel/Next.js boundary).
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
