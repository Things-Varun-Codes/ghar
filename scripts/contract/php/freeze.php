<?php

// Auto-prepended into every PHP process of a contract run (PHP_INI_SCAN_DIR, see
// scripts/smoke/contract.config.mjs): the seed is relative to "today", so a fixed clock keeps
// the recorded payloads the same on any day. In the future, or the browser drops the session
// cookie as expired.
require_once __DIR__.'/../../../vendor/autoload.php';

$frozen = '2035-06-15 10:00:00';

foreach ([Carbon\Carbon::class, Carbon\CarbonImmutable::class, Illuminate\Support\Carbon::class] as $carbon) {
    $carbon::setTestNow(new Carbon\CarbonImmutable($frozen, 'UTC'));
}
