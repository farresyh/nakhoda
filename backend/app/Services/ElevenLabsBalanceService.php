<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * docs/adr.md ADR-086 — Live balance & quota checker for ElevenLabs.
 * Calls GET https://api.elevenlabs.io/v1/user/subscription with xi-api-key header.
 * Returns character/credit balance and quota status.
 */
class ElevenLabsBalanceService
{
    private const ENDPOINT = 'https://api.elevenlabs.io/v1/user/subscription';

    public function fetchBalance(): float
    {
        $key = config('services.elevenlabs.key');
        if (blank($key)) {
            throw new RuntimeException('ElevenLabs API key is not configured.');
        }

        $response = Http::withHeaders([
            'xi-api-key' => $key,
        ])->get(self::ENDPOINT)->throw();

        $data = $response->json();

        $characterCount = (int) ($data['character_count'] ?? 0);
        $characterLimit = (int) ($data['character_limit'] ?? 0);

        // Remaining credits in character units
        $remainingCredits = max(0, $characterLimit - $characterCount);

        return (float) $remainingCredits;
    }
}
