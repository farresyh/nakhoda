<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * docs/adr.md ADR-069 #7 — the one provider (of the 4 the Balance Provider
 * page tracks) with a real balance-check API, confirmed live this session
 * against `GET https://api.deepseek.com/user/balance`:
 * {"is_available":true,"balance_infos":[{"currency":"USD","total_balance":"4.63",...}]}
 * OpenAI/DeepInfra have no equivalent endpoint (confirmed via research —
 * OpenAI's usage/cost APIs return spend history, not remaining balance;
 * DeepInfra's API reference lists no billing endpoint at all), so those 3
 * stay manual-entry (PlatformLlmBalanceController::store()).
 */
class DeepSeekBalanceService
{
    private const ENDPOINT = 'https://api.deepseek.com/user/balance';

    public function fetchBalance(): float
    {
        $key = config('services.deepseek.key');
        if (blank($key)) {
            throw new RuntimeException('DeepSeek API key is not configured.');
        }

        $response = Http::withToken($key)->get(self::ENDPOINT)->throw();
        $data = $response->json();

        if (! ($data['is_available'] ?? false)) {
            throw new RuntimeException('DeepSeek reports this account as unavailable.');
        }

        $usdEntry = collect($data['balance_infos'] ?? [])->firstWhere('currency', 'USD');
        if (! $usdEntry) {
            throw new RuntimeException('DeepSeek balance response had no USD entry.');
        }

        return (float) $usdEntry['total_balance'];
    }
}
