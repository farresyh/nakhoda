<?php

namespace App\Http\Controllers;

use App\Models\RoleplayScenario;
use App\Models\RoleplaySession;
use App\Services\RoleplayTurnService;
use App\Services\UsageService;
use App\Support\RoleplayPracticePresets;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * ROLE-1..7 (docs/prd.md §8.5), docs/adr.md ADR-026. A session belongs to
 * exactly the agent who started it — same ownership bar ConversationController
 * sets, stricter than plain org-scoping. store() snapshots the scenario's
 * fields onto the session (ADR-026 #9) rather than reading through
 * roleplay_scenario_id live, so a later scenario edit/deactivation never
 * rewrites what a past (or in-progress) session actually used.
 *
 * ADR-039: `mode` is now full_scenario (the original flow, scenario required)
 * or on_the_spot (the On-the-Spot Coach — no scenario, AI plays a coach, not
 * a customer). Quick Drill is gone. on_the_spot sessions have null snapshot
 * columns and are rate-limited/turn-capped per agent.
 *
 * The opening line and older bundles still use the compatibility message
 * endpoint. Normal generated turns use the separate paired write (ADR-106).
 */
class RoleplaySessionController extends Controller
{
    public function __construct(private readonly RoleplayTurnService $turns) {}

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
            'mode' => ['nullable', Rule::in(['full_scenario', 'on_the_spot'])],
            // ADR-039 #1 — On-the-Spot needs no scenario (AI is a coach, not
            // a customer): scenario_id is required for full_scenario and
            // prohibited for on_the_spot (passing one is a caller bug, not
            // something to silently ignore).
            'roleplay_scenario_id' => ['required_unless:mode,on_the_spot', 'prohibited_if:mode,on_the_spot', 'nullable', 'integer'],
            'difficulty' => ['nullable', Rule::in(['easy', 'medium', 'hard'])],
        ]);

        $usage->enforceRoleplayQuota($user);

        $mode = $data['mode'] ?? 'full_scenario';

        if ($mode === 'on_the_spot') {
            // No scenario — snapshot columns stay null. The agent describes
            // the real situation in-conversation; there is nothing to copy.
            $session = RoleplaySession::create([
                'agent_id' => $user->id,
                'roleplay_scenario_id' => null,
                'mode' => 'on_the_spot',
                'status' => 'active',
            ]);

            return response()->json(['roleplay_session' => $session], 201);
        }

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
            'training_type_name' => $scenario->trainingType?->name,
            'product_id' => $scenario->product_id,
            'customer_personality' => $scenario->customer_personality,
            // ROLE-11 — repeat the same scenario or start a higher-difficulty
            // version; an explicit override wins, otherwise the scenario's own.
            'difficulty' => $data['difficulty'] ?? $scenario->difficulty,
            'situation_brief' => $scenario->situation_brief,
            'status' => 'active',
        ]);

        return response()->json(['roleplay_session' => $session], 201);
    }

    public function practicePresets()
    {
        return response()->json(['presets' => RoleplayPracticePresets::previews()])
            ->header('Cache-Control', 'private, no-store');
    }

    public function startPractice(Request $request, UsageService $usage)
    {
        // The entire request is a two-field contract, never an analysis payload.
        $data = Validator::validate(['practice' => $request->all()], [
            'practice' => ['required', 'array:preset,difficulty'],
            'practice.preset' => ['required', 'string', Rule::in(RoleplayPracticePresets::keys())],
            'practice.difficulty' => ['required', Rule::in(['easy', 'medium', 'hard'])],
        ])['practice'];

        $user = $request->user();
        $usage->enforceRoleplayQuota($user);
        $preset = RoleplayPracticePresets::get($data['preset']);

        $session = DB::transaction(fn () => $this->createPracticeWithOpening([
            'agent_id' => $user->id,
            'mode' => 'full_scenario',
            'practice_preset' => $data['preset'],
            'scenario_title' => $preset['title'],
            'training_type_name' => 'Pengendalian Bantahan',
            'customer_personality' => $preset['personality'],
            'difficulty' => $data['difficulty'],
            'situation_brief' => $preset['brief'],
            'status' => 'active',
        ], $preset['opening']));

        return response()->json(['roleplay_session' => $session->refresh()], 201);
    }

    private function createPracticeWithOpening(array $attributes, string $opening): RoleplaySession
    {
        // Caller owns the transaction (start or locked restart).
        $session = RoleplaySession::create($attributes);
        $session->messages()->create([
            'role' => 'simulated_customer',
            'content' => $opening,
        ]);

        return $session;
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
        $newSession = $this->turns->withLockedSession($roleplaySession, $request->user(), function (RoleplaySession $locked) use ($request, $usage) {
            abort_if($locked->status !== 'active', 422, 'Only an active session can be restarted.');

            // ADR-032 slice 2 — restart() creates a brand-new roleplay_sessions
            // row exactly like store() does; without this check it would be an
            // unmetered way around the roleplay pool.
            $usage->enforceRoleplayQuota($request->user());

            $locked->update(['status' => 'abandoned']);
            $this->turns->discardPending($locked);

            $attributes = [
                'agent_id' => $locked->agent_id,
                'practice_preset' => $locked->practice_preset,
                'roleplay_scenario_id' => $locked->roleplay_scenario_id,
                'mode' => $locked->mode,
                'scenario_title' => $locked->scenario_title,
                'training_type_name' => $locked->training_type_name,
                'product_id' => $locked->product_id,
                'customer_personality' => $locked->customer_personality,
                'difficulty' => $locked->difficulty,
                'situation_brief' => $locked->situation_brief,
                'status' => 'active',
            ];

            return $locked->practice_preset === null
                ? RoleplaySession::create($attributes)
                : $this->createPracticeWithOpening($attributes, RoleplayPracticePresets::get($locked->practice_preset)['opening']);
        });

        return response()->json(['roleplay_session' => $newSession], 201);
    }

    public function show(Request $request, RoleplaySession $roleplaySession)
    {
        return response()->json([
            'roleplay_session' => $this->turns->sessionView($roleplaySession, $request->user()),
        ])->header('Cache-Control', 'no-store');
    }

    public function storeMessage(Request $request, RoleplaySession $roleplaySession)
    {
        $data = $request->validate([
            'role' => ['required', Rule::in(['agent', 'simulated_customer', 'coach'])],
            'content' => ['required', 'string'],
        ]);
        $agent = $request->user();
        $message = $this->turns->withLockedSession($roleplaySession, $agent, fn (RoleplaySession $locked) => $this->turns->storeLegacyMessage($locked, $agent, $data));

        return response()->json(['roleplay_message' => $message], 201);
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
        $ended = $this->turns->withLockedSession($roleplaySession, $request->user(), function (RoleplaySession $locked) {
            abort_if($locked->status !== 'active', 422, 'This session is not active.');
            $locked->update(['status' => 'ended', 'ended_at' => now()]);
            $this->turns->discardPending($locked);

            return $locked->load('messages');
        });

        return response()->json(['roleplay_session' => $ended]);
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
}
