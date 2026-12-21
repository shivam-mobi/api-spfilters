<?php

/*
|--------------------------------------------------------------------------
| Push notifications
|--------------------------------------------------------------------------
|
| batch_size   How many device tokens ONE queue job sends. Firebase (HTTP v1)
|              accepts one token per request, so the job sends them in parallel.
| concurrency  How many Firebase requests one job runs at the same time.
| retry_delay  Wait before retrying temporary Firebase errors.
|
*/

return [

    'batch_size' => (int) env('PUSH_BATCH_SIZE', 500),

    'concurrency' => (int) env('PUSH_CONCURRENCY', 100),

    // Seconds to wait before retrying tokens that got a temporary error (429 / 5xx); grows each round.
    'retry_delay' => (int) env('PUSH_RETRY_DELAY', 3),

];
