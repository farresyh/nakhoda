<?php
/**
 * ADR-096 paired replay — READ-ONLY, no writes, no schema use beyond SELECT.
 *
 * For every distinct question the re-ranker ever saw, this compares:
 *   before = the best similarity actually recorded in re_ranker_logs at the time
 *   after  = the best similarity of the same question against the live 600/80 index
 * The question is embedded once with the platform key (~2k tokens total).
 *
 * It also measures the confounder the reviews demanded: how many distinct
 * knowledge versions survive in the new top-5 (a top-5 of five chunks from one
 * item would mean fragmentation, not better retrieval).
 */

$fail = function (string $m) {
    echo 'ERROR: '.$m.PHP_EOL;
    exit(1);
};

// ---- self-test: the cosine maths must be right before any paid call ----
$cos = function (array $a, array $b): float {
    $dot = 0.0;
    $na = 0.0;
    $nb = 0.0;
    $n = min(count($a), count($b));
    for ($i = 0; $i < $n; $i++) {
        $dot += $a[$i] * $b[$i];
        $na += $a[$i] * $a[$i];
        $nb += $b[$i] * $b[$i];
    }
    if ($na <= 0.0 || $nb <= 0.0) {
        return 0.0;
    }

    return $dot / (sqrt($na) * sqrt($nb));
};

$selftest = [
    $cos([1.0, 0.0], [1.0, 0.0]) === 1.0,
    abs($cos([1.0, 0.0], [0.0, 1.0])) < 1e-12,
    abs($cos([1.0, 1.0, 0.0], [1.0, 0.0, 0.0]) - 0.7071067) < 1e-6,
];
if (in_array(false, $selftest, true)) {
    $fail('cosine self-test failed — refusing to spend provider calls');
}
echo 'SELFTEST OK'.PHP_EOL;

$parseVector = function ($raw): ?array {
    if (is_array($raw)) {
        return array_map('floatval', $raw);
    }
    if (! is_string($raw) || $raw === '') {
        return null;
    }
    $raw = trim($raw);
    $raw = trim($raw, '[]');
    if ($raw === '') {
        return null;
    }

    return array_map('floatval', explode(',', $raw));
};

// ---- 1. live index ----
$chunks = DB::table('knowledge_chunks')
    ->select('id', 'knowledge_version_id', 'chunk_source_field', 'embedding')
    ->get();

if ($chunks->count() === 0) {
    $fail('no chunks in the live index');
}

$vectors = [];
foreach ($chunks as $c) {
    $v = $parseVector($c->embedding);
    if ($v === null || count($v) < 8) {
        continue;
    }
    $vectors[] = ['id' => $c->id, 'version' => $c->knowledge_version_id, 'v' => $v];
}
if (count($vectors) === 0) {
    $fail('no readable embeddings on the live chunks');
}
echo 'live_chunks='.count($vectors).PHP_EOL;

// ---- 2. logged questions, deduped ----
$rows = DB::table('re_ranker_logs')
    ->select('question_text', 'chunk_similarity_scores', 'sufficient', 'created_at')
    ->whereNotNull('question_text')
    ->where('created_at', '>=', now()->subDays(60))
    ->orderBy('id')
    ->get();

$scoreOf = function (array $scores): ?float {
    $best = null;
    foreach ($scores as $s) {
        if (is_array($s)) {
            $s = $s['score'] ?? $s['similarity'] ?? $s['similarity_score'] ?? null;
        }
        if ($s === null || ! is_numeric($s)) {
            continue;
        }
        $s = (float) $s;
        if ($best === null || $s > $best) {
            $best = $s;
        }
    }

    return $best;
};

$questions = [];
foreach ($rows as $r) {
    $q = trim((string) $r->question_text);
    if ($q === '') {
        continue;
    }
    $scores = json_decode((string) $r->chunk_similarity_scores, true);
    $old = is_array($scores) ? $scoreOf($scores) : null;
    if ($old === null) {
        continue;
    }
    $key = md5(mb_strtolower($q));
    if (! isset($questions[$key])) {
        $questions[$key] = ['q' => $q, 'old' => $old, 'sufficient' => (bool) $r->sufficient, 'n' => 1];
    } else {
        $questions[$key]['n']++;
    }
}
$questions = array_values($questions);
echo 'questions_unique='.count($questions).PHP_EOL;

if (count($questions) === 0) {
    $fail('no logged question carried similarity scores');
}

// ---- 3. embed each question once, score against the live index ----
$embeddings = app(App\Services\OpenAiEmbeddingService::class);

$out = [];
$done = 0;
$errors = 0;
foreach ($questions as $item) {
    try {
        $qv = $embeddings->embed($item['q'], null);
    } catch (\Throwable $e) {
        $errors++;

        continue;
    }
    $qv = $parseVector($qv);
    if ($qv === null) {
        $errors++;

        continue;
    }

    $scored = [];
    foreach ($vectors as $c) {
        $scored[] = ['version' => $c['version'], 'sim' => $cos($qv, $c['v'])];
    }
    usort($scored, fn ($a, $b) => $b['sim'] <=> $a['sim']);
    $top5 = array_slice($scored, 0, 5);
    $versions = array_unique(array_column($top5, 'version'));

    $out[] = [
        'question' => mb_substr($item['q'], 0, 90),
        'old_max' => round($item['old'], 4),
        'new_max' => round($top5[0]['sim'], 4),
        'delta' => round($top5[0]['sim'] - $item['old'], 4),
        'old_sufficient' => $item['sufficient'],
        'distinct_versions_top5' => count($versions),
        'top5_span' => implode(',', array_map(fn ($r) => $r['version'], $top5)),
    ];

    $done++;
    if ($done % 20 === 0) {
        echo 'progress='.$done.'/'.count($questions).' errors='.$errors.PHP_EOL;
    }
}

if (count($out) === 0) {
    $fail('every embedding call failed');
}

$deltas = array_column($out, 'delta');
sort($deltas);
$median = $deltas[(int) floor(count($deltas) / 2)];
$improved = count(array_filter($deltas, fn ($d) => $d > 0.001));
$declined = count(array_filter($deltas, fn ($d) => $d < -0.001));
$collapsed = count(array_filter($out, fn ($r) => $r['distinct_versions_top5'] === 1));

echo PHP_EOL.'=== ADR-096 REPLAY JSON ==='.PHP_EOL;
echo json_encode([
    'n_questions' => count($out),
    'embedding_errors' => $errors,
    'old_max_mean' => round(array_sum(array_column($out, 'old_max')) / count($out), 4),
    'new_max_mean' => round(array_sum(array_column($out, 'new_max')) / count($out), 4),
    'delta_mean' => round(array_sum($deltas) / count($deltas), 4),
    'delta_median' => round($median, 4),
    'improved' => $improved,
    'declined' => $declined,
    'unchanged' => count($out) - $improved - $declined,
    'top5_single_version' => $collapsed,
    'distinct_versions_top5_mean' => round(array_sum(array_column($out, 'distinct_versions_top5')) / count($out), 2),
    'sample' => array_slice($out, 0, 12),
], JSON_PRETTY_PRINT).PHP_EOL;
echo '(read-only: no rows written)'.PHP_EOL;
