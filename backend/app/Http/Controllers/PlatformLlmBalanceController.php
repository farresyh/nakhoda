<?php

namespace App\Http\Controllers;

use App\Models\LlmProviderBalance;
use App\Services\DeepSeekBalanceService;
use App\Services\ElevenLabsBalanceService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * docs/adr.md ADR-069 #7, ADR-086 — Platform Admin "Balance Provider" page.
 * Tracks platform-level accounts: deepseek, openai_embedding, openai_roleplay,
 * deepinfra, elevenlabs. DeepSeek and ElevenLabs support live balance API refresh.
 */
class PlatformLlmBalanceController extends Controller
{
    public const PROVIDERS = ['deepseek', 'openai_embedding', 'openai_roleplay', 'deepinfra', 'elevenlabs'];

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
     * Manual entry for providers with no balance API (and, if ever
     * needed, a manual fallback) — saves BALANCE, never top-up.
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
     * DeepSeek live balance refresh.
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

    /**
     * ElevenLabs live balance refresh (ADR-086).
     */
    public function refreshElevenlabs(Request $request, ElevenLabsBalanceService $elevenlabs)
    {
        $amount = $elevenlabs->fetchBalance();

        $balance = LlmProviderBalance::create([
            'provider' => 'elevenlabs',
            'amount' => $amount,
            'note' => 'Live refresh',
            'recorded_by' => $request->user()->id,
        ]);

        return response()->json(['llm_provider_balance' => $balance], 201);
    }
}
