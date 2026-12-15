<?php

namespace App\Support;

/**
 * Stable, fictional Roleplay input. Change an exercise by adding a versioned
 * key; keep old versions resolvable for restart and history replay.
 */
final class RoleplayPracticePresets
{
    private const PRESETS = [
        'premium_budget_v1' => [
            'title' => 'Premium terasa mahal',
            'brief' => 'Latihan rekaan: pelanggan risau premium membebankan bajet bulanan. Terokai bajet dan keutamaan tanpa membuat janji tentang harga atau perlindungan.',
            'personality' => 'Pelanggan berhati-hati tentang komitmen bulanan, tetapi sudi berbincang jika ejen bertanya tanpa mendesak.',
            'opening' => 'Saya berminat, tapi premium ni terasa mahal. Saya risau tak mampu bayar setiap bulan.',
        ],
        'needs_time_v1' => [
            'title' => 'Pelanggan nak fikir dulu',
            'brief' => 'Latihan rekaan: pelanggan belum mahu membuat keputusan. Kenal pasti apa yang membuatnya ragu dan bincang langkah seterusnya tanpa menekan.',
            'personality' => 'Pelanggan perlukan masa dan tidak suka didesak, tetapi sudi berkongsi keraguan jika didengari.',
            'opening' => 'Boleh saya fikir dulu? Saya belum pasti pelan macam ni sesuai untuk saya.',
        ],
    ];

    public static function keys(): array
    {
        return array_keys(self::PRESETS);
    }

    public static function get(string $key): array
    {
        return self::PRESETS[$key];
    }

    public static function previews(): array
    {
        $items = [];

        foreach (self::PRESETS as $key => $preset) {
            $items[] = [
                'key' => $key,
                'title' => $preset['title'],
                'brief' => $preset['brief'],
                'opening' => $preset['opening'],
            ];
        }

        return $items;
    }
}
