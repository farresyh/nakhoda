<?php

namespace Tests\Feature;

use App\Services\ElevenLabsBalanceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * docs/adr.md ADR-086 — Live balance check for ElevenLabs.
 */
class ElevenLabsBalanceServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_fetch_balance_calls_subscription_endpoint_and_calculates_remaining_credits(): void
    {
        config(['services.elevenlabs.key' => 'el-test-key']);

        Http::fake([
            'api.elevenlabs.io/v1/user/subscription' => Http::response([
                'tier' => 'starter',
                'character_count' => 5000,
                'character_limit' => 30000,
                'status' => 'active',
            ]),
        ]);

        $service = new ElevenLabsBalanceService;
        $balance = $service->fetchBalance();

        $this->assertSame(25000.0, $balance);

        Http::assertSent(function (Request $request) {
            return $request->url() === 'https://api.elevenlabs.io/v1/user/subscription'
                && $request->hasHeader('xi-api-key', 'el-test-key');
        });
    }

    public function test_fetch_balance_throws_when_key_is_missing(): void
    {
        config(['services.elevenlabs.key' => null]);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('ElevenLabs API key is not configured.');

        $service = new ElevenLabsBalanceService;
        $service->fetchBalance();
    }
}
