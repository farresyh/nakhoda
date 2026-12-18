<?php

namespace App\Http\Controllers;

use App\Models\Organization;
use App\Services\LeaderAcpAccess;
use Illuminate\Http\Request;

class PlatformLeaderAcpController extends Controller
{
    public function __invoke(Request $request, Organization $organization, int $userId, LeaderAcpAccess $access)
    {
        $request->validate([
            'sharing_group_id' => ['required', 'integer', 'min:1'],
            'expected_revision' => ['required', 'integer', 'min:0'],
            'assigned' => ['required', 'boolean'],
        ]);

        return response()->json(['acp_assignment' => $access->decide(
            $organization->id, $userId, $request->integer('sharing_group_id'),
            $request->integer('expected_revision'), $request->boolean('assigned'), $request->user()->id
        )]);
    }
}
