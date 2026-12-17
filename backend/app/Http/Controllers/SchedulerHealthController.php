<?php

namespace App\Http\Controllers;

use App\Support\SchedulerHeartbeat;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class SchedulerHealthController
{
    public function __invoke(Request $request, SchedulerHeartbeat $monitor): JsonResponse
    {
        $headers = ['Cache-Control' => 'private, no-store, max-age=0', 'Vary' => 'Authorization'];

        if (! $monitor->authorized($request->header('Authorization'))) {
            return response()->json(['message' => 'Not found.'], 404, $headers);
        }

        $lanes = $monitor->lanes();
        $healthy = ! in_array('stale', $lanes, true);

        return response()->json(['healthy' => $healthy, 'lanes' => $lanes], $healthy ? 200 : 503, $headers);
    }
}
