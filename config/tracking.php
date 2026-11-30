<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Page-visit logging
    |--------------------------------------------------------------------------
    |
    | When enabled, the TrackActivity middleware records every authenticated
    | GET page view (path, route name, HTTP status) in the `page_visits`
    | table so bureau_master can reconstruct what a member actually did when
    | they report "it doesn't work". When disabled, only `users.last_seen_at`
    | is kept up to date. Flip this off to stop logging without a deploy.
    |
    */

    'page_visits' => (bool) env('TRACKING_PAGE_VISITS', true),

    /*
    |--------------------------------------------------------------------------
    | Retention
    |--------------------------------------------------------------------------
    |
    | Days of `page_visits` history to keep. Older rows are deleted daily by
    | the `tracking:prune` scheduled command.
    |
    */

    'retention_days' => (int) env('TRACKING_RETENTION_DAYS', 3),

    /*
    |--------------------------------------------------------------------------
    | Traffic log stats (/admin/analytics)
    |--------------------------------------------------------------------------
    |
    | Path to this server's Caddy JSON access log (staging: access.log,
    | prod: prod-access.log — see .kiro/steering/deployment.md). Unset
    | locally — `traffic:sync-stats` logs a notice and exits cleanly when
    | the path isn't configured or doesn't exist, same as other legacy-sync
    | commands that expect a server-only path.
    |
    */

    'access_log_path' => env('ACCESS_LOG_PATH'),

    'traffic_daily_retention_days' => (int) env('TRACKING_TRAFFIC_DAILY_RETENTION_DAYS', 90),
    'traffic_uri_retention_days' => (int) env('TRACKING_TRAFFIC_URI_RETENTION_DAYS', 90),
    'traffic_ip_retention_days' => (int) env('TRACKING_TRAFFIC_IP_RETENTION_DAYS', 30),

];
