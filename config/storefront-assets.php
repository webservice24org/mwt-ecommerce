<?php

declare(strict_types=1);

return [
    // Opt in after validating real HTTP delivery. Keep HTML Vite hints unchanged.
    'coordinate_app_preload' => (bool) env('MWT_COORDINATE_APP_PRELOAD', false),

    // Opt in locally after building and validating both stylesheet scopes.
    // Full CSS remains the default until the authored-content and UI gates pass.
    'split_css' => (bool) env('MWT_STOREFRONT_CSS_SPLIT', false),
];
