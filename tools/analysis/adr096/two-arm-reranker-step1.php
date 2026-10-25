<?php
/**
 * ADR-096 re-ranker replay — arm B (READ-ONLY).
 *
 * Rebuilds the OLD 2,000/200 chunk set in memory from the same approved_content
 * (the real rows were replaced by the rebuild), embeds it once, and for every
 * question computes the top-5 that the old index would have produced. Merges
 * both arms into one file so a single model judges them side by side.
 *
 * Why: the upstream model now answers as deepseek-flash even when asked for
 * deepseek-chat, so comparing today's verdict against a verdict recorded weeks
 * ago mixes two variables. Two arms, one model, one run.
 */

$fail = function (string $m) {
    echo 'ERROR: '.$m.PHP_EOL;
    exit(1);
};

const OLD_TARGET = 2000;
const OLD_OVERLAP = 200;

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

    return ($na <= 0.0 || $nb <= 0.0) ? 0.0 : $dot / (sqrt($na) * sqrt($nb));
};

if (abs($cos([1.0, 1.0, 0.0], [1.0, 0.0, 0.0]) - 0.7071067) > 1e-6) {
    $fail('cosine self-test failed');
}
echo 'SELFTEST OK'.PHP_EOL;

$parseVector = function ($raw): ?array {
    if (is_array($raw)) {
        return array_map('floatval', $raw);
    }
    if (! is_string($raw) || trim($raw) === '') {
        return null;
    }

    return array_map('floatval', explode(',', trim(trim($raw), '[]')));
};

$inputPath = '/tmp/adr096-rerank-input.json';
if (! is_file($inputPath)) {
    $fail('missing '.$inputPath.' — run step 1 first');
}
$questions = json_decode(file_get_contents($inputPath), true);
if (! is_array($questions) || count($questions) === 0) {
    $fail('step 1 file is empty');
}
echo 'questions='.count($questions).PHP_EOL;

// ---- rebuild the old chunk texts exactly as the old splitter did ----
$oldTexts = [];
foreach (DB::table('knowledge_versions')
    ->join('knowledge_items', 'knowledge_items.id', '=', 'knowledge_versions.knowledge_item_id')
    ->where('knowledge_items.status', 'published')
    ->whereNull('knowledge_items.deleted_at')
    ->whereColumn('knowledge_items.current_version_id', 'knowledge_versions.id')
    ->select('knowledge_versions.approved_content', 'knowledge_versions.question_variations', 'knowledge_versions.customer_response_example')
    ->get() as $v) {
    $text = (string) $v->approved_content;
    $len = mb_strlen($text);

    if ($len <= OLD_TARGET) {
        $oldTexts[] = $text;
    } else {
        for ($start = 0; $start < $len; $start += OLD_TARGET - OLD_OVERLAP) {
            $oldTexts[] = mb_substr($text, $start, OLD_TARGET);
        }
    }

    if (filled($v->question_variations)) {
        $oldTexts[] = $v->question_variations;
    }
    if (filled($v->customer_response_example)) {
        $oldTexts[] = $v->customer_response_example;
    }
}
echo 'old_chunk_texts='.count($oldTexts).PHP_EOL;

if (count($oldTexts) === 0) {
    $fail('no old chunk texts reconstructed');
}

// ---- embed the old arm ----
$embeddings = app(App\Services\OpenAiEmbeddingService::class);
$oldVectors = [];
$embedErrors = 0;
$n = 0;
foreach ($oldTexts as $text) {
    try {
        $vec = $parseVector($embeddings->embed($text, null));
    } catch (\Throwable $e) {
        $embedErrors++;

        continue;
    }
    if ($vec !== null) {
        $oldVectors[] = ['v' => $vec, 'content' => $text];
    }
    $n++;
    if ($n % 50 === 0) {
        echo 'embedded_old='.$n.'/'.count($oldTexts).PHP_EOL;
    }
}
echo 'old_arm_chunks='.count($oldVectors).' embed_errors='.$embedErrors.PHP_EOL;

if (count($oldVectors) === 0) {
    $fail('old arm has no embeddings');
}

// ---- top-5 per question for the old arm, merged with the new arm ----
$both = [];
$qErrors = 0;
$done = 0;
foreach ($questions as $row) {
    try {
        $qv = $parseVector($embeddings->embed($row['q'], null));
    } catch (\Throwable $e) {
        $qv = null;
    }
    if ($qv === null) {
        $qErrors++;

        continue;
    }

    $scored = [];
    foreach ($oldVectors as $c) {
        $scored[] = ['sim' => $cos($qv, $c['v']), 'content' => $c['content']];
    }
    usort($scored, fn ($a, $b) => $b['sim'] <=> $a['sim']);
    $top = array_slice($scored, 0, 5);

    $both[] = [
        'q' => $row['q'],
        'recorded_sufficient' => (bool) $row['old_sufficient'],
        'old_chunks' => array_map(fn ($c, $i) => ['i' => $i, 'content' => $c['content']], $top, array_keys($top)),
        'new_chunks' => array_map(fn ($c) => ['i' => $c['i'], 'content' => $c['content']], $row['chunks']),
    ];

    $done++;
    if ($done % 20 === 0) {
        echo 'progress='.$done.'/'.count($questions).PHP_EOL;
    }
}

if (count($both) === 0) {
    $fail('no question produced both arms');
}

file_put_contents('/tmp/adr096-rerank-both.json', json_encode($both, JSON_UNESCAPED_UNICODE));
echo 'wrote /tmp/adr096-rerank-both.json questions='.count($both).' question_errors='.$qErrors.PHP_EOL;
echo '(read-only: no table touched, nothing embedded into the index)'.PHP_EOL;
