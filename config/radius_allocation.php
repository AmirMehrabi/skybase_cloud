<?php

return [
    'tokens' => json_decode(env('RADIUS_ALLOCATION_TOKENS', '{}'), true) ?: [],
    'reconcile_confirmed' => (bool) env('RADIUS_RECONCILE_CONFIRMED', false),
    'pending_seconds' => 120,
];
