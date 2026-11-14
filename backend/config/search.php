<?php

return [
    'strategy' => env('SEARCH_STRATEGY', 'baseline'),
    'semantic_url' => env('SEMANTIC_SEARCH_URL', 'http://127.0.0.1:8001'),
    'semantic_enabled' => env('SEMANTIC_SEARCH_ENABLED', false),
    // 少数の質問例で確認した初期値。収録用語・質問が増えたら再評価する。
    'semantic_threshold' => (float) env('SEMANTIC_SEARCH_THRESHOLD', 0.82),
    'include_drafts' => env('GLOSSARY_INCLUDE_DRAFTS', false),
];
