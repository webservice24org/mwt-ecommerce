<?php

declare(strict_types=1);

return [
    // Foundation only. No runtime URL or response-header changes in D5.6A.
    // Future edge integration must verify the deployed asset allowlist first.
    'enabled' => env('MWT_CDN_ENABLED', false) === true,
];
