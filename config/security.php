<?php

return [
    /*
    | Content-Security-Policy mode: "report-only" (default; browsers log violations,
    | nothing is blocked), "enforce", or "off". Roll out as report-only, watch
    | storage/logs for "CSP violation" entries (and the browser console), then flip
    | CSP_MODE=enforce.
    */
    'csp' => env('CSP_MODE', 'report-only'),

    // Extra origins to allow, comma separated (e.g. a CDN serving built assets).
    'csp_extra_script' => env('CSP_EXTRA_SCRIPT'),
    'csp_extra_connect' => env('CSP_EXTRA_CONNECT'),
];
