<?php

return [
    // URL segment of the media buyers' dashboard. Not linked from the public site.
    'path' => env('MARKETING_PATH', 'marketing'),

    // How long a campaign click is remembered for the lead it may bring (days).
    'attribution_days' => (int) env('ATTRIBUTION_DAYS', 90),

    // Meta Conversions API (server events). Version as shown in Meta's "Using the API" guide.
    'meta_graph_version' => env('META_GRAPH_VERSION', 'v26.0'),
];
