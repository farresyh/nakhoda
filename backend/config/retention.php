<?php

/**
 * ADR-095 S4 — retention for the two append-only log tables.
 *
 * Both are operational evidence, not source-of-truth data: chat outcome counts come from
 * `messages`, and the usage analytics report defaults to a 30-day window. 180 days leaves
 * room for a quarter-over-quarter question while keeping `re_ranker_logs.question_text`
 * (customer text) from accumulating forever.
 *
 * Nothing reads these cutoffs except `logs:prune`; a code path must not hard-code its own
 * number, which is why the values live here rather than in the command signature.
 */
return [

    'llm_usage_logs_days' => (int) env('RETENTION_LLM_USAGE_LOGS_DAYS', 180),

    're_ranker_logs_days' => (int) env('RETENTION_RE_RANKER_LOGS_DAYS', 180),

];
