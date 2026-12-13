<?php

namespace App\Http\Controllers;

use App\Models\RoleplaySession;
use App\Services\RoleplayTurnService;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/** Internal Next/Laravel protocol; callers still need the agent's own session. */
final class RoleplayTurnController extends Controller
{
    public function __construct(private readonly RoleplayTurnService $turns) {}

    public function claim(Request $request, RoleplaySession $roleplaySession, string $turnId)
    {
        $data = $request->validate(['message' => ['required', 'string', 'max:16000']]);

        return response()->json($this->turns->claim(
            $roleplaySession, $request->user(), Str::lower($turnId), $data['message'],
        ))->header('Cache-Control', 'no-store');
    }

    public function complete(Request $request, RoleplaySession $roleplaySession, string $turnId)
    {
        $data = $request->validate([
            'lease_token' => ['required_with:reply', 'nullable', 'uuid'],
            'reply' => ['required_with:lease_token', 'nullable', 'string', 'max:32000'],
        ]);

        return response()->json($this->turns->complete(
            $roleplaySession, $request->user(), Str::lower($turnId), $data['lease_token'] ?? null, $data['reply'] ?? null,
        ))->header('Cache-Control', 'no-store');
    }

    public function release(Request $request, RoleplaySession $roleplaySession, string $turnId)
    {
        $data = $request->validate(['lease_token' => ['required', 'uuid']]);
        $this->turns->release($roleplaySession, $request->user(), Str::lower($turnId), $data['lease_token']);

        return response()->noContent();
    }
}
