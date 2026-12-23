<?php

return [

    'subscriptions' => [
        // Up to this many follower emails are sent right after the page answers; larger
        // batches wait for the scheduler. Set 0 to always leave them to cron.
        'send_inline_up_to' => (int) env('FEEDBOARD_SEND_INLINE_UP_TO', 20),
    ],

    'github' => [
        // GitHub's REST API. For GitHub Enterprise Server use https://your-host/api/v3.
        'api_url' => env('FEEDBOARD_GITHUB_API_URL', 'https://api.github.com'),

        // Webhook bodies larger than this are refused before the signature is checked.
        'max_webhook_kilobytes' => 1024,

        // Minutes to wait before each new try of a change that GitHub did not accept.
        'retry_minutes' => [1, 5, 15, 60, 180],
    ],

];
