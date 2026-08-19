<?php

namespace App\Http\Controllers;

use App\Models\LlmProviderBalance;
use App\Services\DeepSeekBalanceService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * docs/adr.md ADR-069 #7 — Platform Admin "Balance Provider" page. 4 fixed
 * provider accounts: deepseek (chat+coaching), openai_embedding
 * (OPENAI_API_KEY), openai_roleplay (OPENAI_ROLEPLAY_API_KEY, a separate
 * account per ADR-027), deepinfra (transcription). BYOK org keys are out of
 * scope — this tracks the platform's own accounts only.
 */
class PlatformLlmBalanceController extends Controller
{
    public const PROVIDERS = ['deepseek', 'openai_embedding', 'openai_roleplay', 'deepinfra'];

    /**
     * One entry per provider — latest reading plus a short history
     * (founder-facing trend, ADR-069 #7's rationale for a history table
     * over a single overwritten row). A provider never checked yet returns
     * latest=null, empty history — the frontend renders that as "not yet
     * recorded", not an error.
     */
    public function index()
    {
        $balances = collect(self::PROVIDERS)->mapWithKeys(function (string $provider) {
            $history = LlmProviderBalance::where('provider', $provider)
                ->with('recordedByUser:id,name')
                ->latest()
                ->limit(10)
                ->get();

            return [$provider => [
                'provider' => $provider,
                'latest' => $history->first(),
                'history' => $history,
            ]];
        });

        return response()->json(['balances' => $balances]);
    }

    /**
     * Manual entry for the 3 providers with no balance API (and, if ever
     * needed, a manual fallback for deepseek too) — the founder reads the
     * provider's own dashboard and types the balance here. Saves BALANCE,
     * never a top-up amount (ADR-069 #7) — cost/spend is tracked
     * separately via llm_usage_logs.
     */
    public function store(Request $request)
    {
        $data = $request->validate([
            'provider' => ['required', Rule::in(self::PROVIDERS)],
            'amount' => ['required', 'numeric', 'min:0'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        $data['recorded_by'] = $request->user()->id;

        $balance = LlmProviderBalance::create($data);

        return response()->json(['llm_provider_balance' => $balance], 201);
    }

    /**
     * The one provider with a real balance API — calls it live and records
     * the result as a normal history row (same table, same shape as a
     * manual entry) so the page's "as of [date]" logic is identical for
     * all 4 cards regardless of how the row was created.
     */
    public function refreshDeepseek(Request $request, DeepSeekBalanceService $deepseek)
    {
        $amount = $deepseek->fetchBalance();

        $balance = LlmProviderBalance::create([
            'provider' => 'deepseek',
            'amount' => $amount,
            'note' => 'Live refresh',
            'recorded_by' => $request->user()->id,
        ]);

        return response()->json(['llm_provider_balance' => $balance], 201);
    }
}
