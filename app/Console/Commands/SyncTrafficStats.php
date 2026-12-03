<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\ThemeSetting;
use App\Models\TrafficDailyStat;
use App\Models\TrafficHourlyStat;
use App\Models\TrafficIpUriStat;
use App\Models\TrafficIpVisit;
use App\Models\TrafficReferrerStat;
use App\Models\TrafficReferrerUriStat;
use App\Models\TrafficUriStat;
use App\Models\TrafficUserAgentStat;
use App\Services\TrafficLogClassifier;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

/**
 * Parses this server's Caddy JSON access log into the traffic_* tables
 * that feed /admin/analytics. See the class docblocks on
 * TrafficDailyStat/TrafficUriStat/TrafficIpVisit/TrafficHourlyStat/
 * TrafficReferrerStat/TrafficUserAgentStat for what each table is for.
 */
class SyncTrafficStats extends Command
{
    protected $signature = 'traffic:sync-stats {--backfill : Also process every rotated .gz archive on disk, ignoring the cursor}';

    protected $description = 'Parse the Caddy access log into traffic_daily_stats/traffic_uri_stats/traffic_ip_visits for /admin/analytics';

    private const CURSOR_KEY = 'traffic_log_last_synced_at';

    public function handle(): int
    {
        $path = config('tracking.access_log_path');
        if (! $path || ! is_file($path)) {
            $this->info('No access log configured or found — nothing to do.');

            return self::SUCCESS;
        }

        $backfill = (bool) $this->option('backfill');
        $cursor = $backfill ? 0.0 : (float) (ThemeSetting::get(self::CURSOR_KEY) ?? 0);

        $files = $this->filesToScan($path, $cursor, $backfill);

        /** @var array<string, array{total: int, anon: int, bot: int, ips: array<string, true>, bytes: int, duration: float, s2xx: int, s3xx: int, s4xx: int, s5xx: int}> $daily */
        $daily = [];
        /** @var array<string, int> $uriHits keyed "date|uri|is_bot" */
        $uriHits = [];
        /** @var array<string, int> $ipHits keyed "date|ip" */
        $ipHits = [];
        /** @var array<string, int> $hourHits keyed "date|hour", non-bot only */
        $hourHits = [];
        /** @var array<string, int> $referrerHits keyed "date|host", non-bot only */
        $referrerHits = [];
        /** @var array<string, int> $uaHits keyed "date|browser|device", non-bot only */
        $uaHits = [];
        /** @var array<string, int> $ipUriHits keyed "date|ip|uri", same population as $ipHits */
        $ipUriHits = [];
        /** @var array<string, int> $referrerUriHits keyed "date|host|uri", non-bot only */
        $referrerUriHits = [];

        $latestTs = $cursor;
        $lines = 0;

        foreach ($files as $file) {
            foreach ($this->readLines($file) as $json) {
                $row = json_decode($json, true);
                // The trailing log-id number (log0, log1, ...) is just Caddy's
                // internal counter and differs per site config — staging and
                // prod don't necessarily match.
                if (! is_array($row) || ! str_starts_with((string) ($row['logger'] ?? ''), 'http.log.access.')) {
                    continue;
                }

                $ts = (float) ($row['ts'] ?? 0);
                if ($ts <= $cursor) {
                    continue;
                }

                $request = $row['request'] ?? [];
                // A handful of malformed/abusive requests carry a "URI" that's
                // actually a huge embedded data: URL — truncate to the column
                // width rather than let one bad line crash the whole run.
                $uri = mb_substr((string) ($request['uri'] ?? '/'), 0, 500);
                $ua = (string) ($request['headers']['User-Agent'][0] ?? '');
                $ip = (string) ($request['remote_ip'] ?? '');
                $cookie = $request['headers']['Cookie'][0] ?? null;
                $referer = $request['headers']['Referer'][0] ?? null;
                $host = (string) ($request['host'] ?? '');
                $status = (int) ($row['status'] ?? 0);
                $bytes = (int) ($row['size'] ?? 0);
                $duration = (float) ($row['duration'] ?? 0);

                $date = Carbon::createFromTimestamp($ts)->format('Y-m-d');
                $isBot = TrafficLogClassifier::isBot($ua, $uri);
                $isAnon = TrafficLogClassifier::isAnonymous($cookie);
                $isReal = TrafficLogClassifier::isRealAppRoute($uri);

                $daily[$date] ??= ['total' => 0, 'anon' => 0, 'bot' => 0, 'ips' => [], 'bytes' => 0, 'duration' => 0.0, 's2xx' => 0, 's3xx' => 0, 's4xx' => 0, 's5xx' => 0];
                $daily[$date]['total']++;
                if ($isAnon) {
                    $daily[$date]['anon']++;
                }
                if ($isBot) {
                    $daily[$date]['bot']++;
                }
                if ($ip !== '') {
                    $daily[$date]['ips'][$ip] = true;
                }
                $daily[$date]['bytes'] += $bytes;
                $daily[$date]['duration'] += $duration;
                match (true) {
                    $status >= 500 => $daily[$date]['s5xx']++,
                    $status >= 400 => $daily[$date]['s4xx']++,
                    $status >= 300 => $daily[$date]['s3xx']++,
                    $status >= 200 => $daily[$date]['s2xx']++,
                    default => null,
                };

                $uriKey = $date.'|'.$uri.'|'.($isBot ? '1' : '0');
                $uriHits[$uriKey] = ($uriHits[$uriKey] ?? 0) + 1;

                if ($isReal && ! $isBot && $ip !== '') {
                    $ipKey = $date.'|'.$ip;
                    $ipHits[$ipKey] = ($ipHits[$ipKey] ?? 0) + 1;

                    $ipUriKey = $date.'|'.$ip.'|'.$uri;
                    $ipUriHits[$ipUriKey] = ($ipUriHits[$ipUriKey] ?? 0) + 1;
                }

                if (! $isBot) {
                    $hour = (int) Carbon::createFromTimestamp($ts)->format('G');
                    $hourKey = $date.'|'.$hour;
                    $hourHits[$hourKey] = ($hourHits[$hourKey] ?? 0) + 1;

                    $referrerHost = TrafficLogClassifier::referrerHost($referer, $host);
                    if ($referrerHost !== null) {
                        $referrerKey = $date.'|'.$referrerHost;
                        $referrerHits[$referrerKey] = ($referrerHits[$referrerKey] ?? 0) + 1;

                        $referrerUriKey = $date.'|'.$referrerHost.'|'.$uri;
                        $referrerUriHits[$referrerUriKey] = ($referrerUriHits[$referrerUriKey] ?? 0) + 1;
                    }

                    $uaKey = $date.'|'.TrafficLogClassifier::browserFamily($ua).'|'.TrafficLogClassifier::deviceType($ua);
                    $uaHits[$uaKey] = ($uaHits[$uaKey] ?? 0) + 1;
                }

                $lines++;
                $latestTs = max($latestTs, $ts);
            }
        }

        foreach ($daily as $date => $stats) {
            $model = TrafficDailyStat::firstOrNew(['date' => $date]);
            $model->total_requests = ($model->exists ? $model->total_requests : 0) + $stats['total'];
            $model->anon_requests = ($model->exists ? $model->anon_requests : 0) + $stats['anon'];
            $model->bot_requests = ($model->exists ? $model->bot_requests : 0) + $stats['bot'];
            // unique_ips is a per-run count re-merged with whatever was already
            // stored — not exact across multiple runs on the same day, but
            // good enough for the dashboard's "distinct visitors" number and
            // never shrinks what was already recorded.
            $model->unique_ips = max($model->unique_ips ?? 0, count($stats['ips']));
            $model->total_bytes = ($model->exists ? $model->total_bytes : 0) + $stats['bytes'];
            $model->duration_sum = ($model->exists ? $model->duration_sum : 0) + $stats['duration'];
            $model->status_2xx = ($model->exists ? $model->status_2xx : 0) + $stats['s2xx'];
            $model->status_3xx = ($model->exists ? $model->status_3xx : 0) + $stats['s3xx'];
            $model->status_4xx = ($model->exists ? $model->status_4xx : 0) + $stats['s4xx'];
            $model->status_5xx = ($model->exists ? $model->status_5xx : 0) + $stats['s5xx'];
            $model->save();
        }

        foreach ($hourHits as $key => $hits) {
            [$date, $hour] = explode('|', $key, 2);
            $model = TrafficHourlyStat::firstOrNew(['date' => $date, 'hour' => (int) $hour]);
            $model->total_requests = ($model->exists ? $model->total_requests : 0) + $hits;
            $model->save();
        }

        foreach ($referrerHits as $key => $hits) {
            [$date, $host] = explode('|', $key, 2);
            $model = TrafficReferrerStat::firstOrNew(['date' => $date, 'host' => $host]);
            $model->hits = ($model->exists ? $model->hits : 0) + $hits;
            $model->save();
        }

        foreach ($uaHits as $key => $hits) {
            [$date, $browser, $device] = explode('|', $key, 3);
            $model = TrafficUserAgentStat::firstOrNew(['date' => $date, 'browser' => $browser, 'device' => $device]);
            $model->hits = ($model->exists ? $model->hits : 0) + $hits;
            $model->save();
        }

        foreach ($uriHits as $key => $hits) {
            [$date, $uri, $isBot] = explode('|', $key, 3);
            $model = TrafficUriStat::firstOrNew(['date' => $date, 'uri' => $uri, 'is_bot' => (bool) $isBot]);
            $model->hits = ($model->exists ? $model->hits : 0) + $hits;
            $model->save();
        }

        foreach ($ipHits as $key => $hits) {
            [$date, $ip] = explode('|', $key, 2);
            $model = TrafficIpVisit::firstOrNew(['date' => $date, 'ip' => $ip]);
            $model->hits = ($model->exists ? $model->hits : 0) + $hits;
            $model->save();
        }

        foreach ($ipUriHits as $key => $hits) {
            [$date, $ip, $uri] = explode('|', $key, 3);
            $model = TrafficIpUriStat::firstOrNew(['date' => $date, 'ip' => $ip, 'uri' => $uri]);
            $model->hits = ($model->exists ? $model->hits : 0) + $hits;
            $model->save();
        }

        foreach ($referrerUriHits as $key => $hits) {
            [$date, $host, $uri] = explode('|', $key, 3);
            $model = TrafficReferrerUriStat::firstOrNew(['date' => $date, 'host' => $host, 'uri' => $uri]);
            $model->hits = ($model->exists ? $model->hits : 0) + $hits;
            $model->save();
        }

        if (! $backfill && $latestTs > $cursor) {
            ThemeSetting::set(self::CURSOR_KEY, (string) $latestTs);
        }

        $this->prune();

        $this->info("Processed {$lines} log line(s) across ".count($files).' file(s).');

        return self::SUCCESS;
    }

    /** @return list<string> */
    private function filesToScan(string $livePath, float $cursor, bool $backfill): array
    {
        $dir = dirname($livePath);
        $stem = pathinfo($livePath, PATHINFO_FILENAME);
        $rotated = glob($dir.'/'.$stem.'-*.log.gz') ?: [];

        if (! $backfill) {
            $rotated = array_filter($rotated, fn (string $f): bool => filemtime($f) >= $cursor);
        }

        sort($rotated);

        return [...$rotated, $livePath];
    }

    /** @return \Generator<string> */
    private function readLines(string $path): \Generator
    {
        $isGz = str_ends_with($path, '.gz');
        $handle = $isGz ? gzopen($path, 'r') : fopen($path, 'r');
        if (! $handle) {
            return;
        }

        $eof = $isGz ? 'gzeof' : 'feof';
        $gets = $isGz ? 'gzgets' : 'fgets';

        while (! $eof($handle)) {
            $line = $gets($handle);
            if ($line !== false && trim($line) !== '') {
                yield $line;
            }
        }

        $isGz ? gzclose($handle) : fclose($handle);
    }

    private function prune(): void
    {
        TrafficDailyStat::where('date', '<', today()->subDays((int) config('tracking.traffic_daily_retention_days')))->delete();
        TrafficUriStat::where('date', '<', today()->subDays((int) config('tracking.traffic_uri_retention_days')))->delete();
        TrafficIpVisit::where('date', '<', today()->subDays((int) config('tracking.traffic_ip_retention_days')))->delete();
        TrafficHourlyStat::where('date', '<', today()->subDays((int) config('tracking.traffic_daily_retention_days')))->delete();
        TrafficReferrerStat::where('date', '<', today()->subDays((int) config('tracking.traffic_uri_retention_days')))->delete();
        TrafficUserAgentStat::where('date', '<', today()->subDays((int) config('tracking.traffic_uri_retention_days')))->delete();
        TrafficIpUriStat::where('date', '<', today()->subDays((int) config('tracking.traffic_ip_retention_days')))->delete();
        TrafficReferrerUriStat::where('date', '<', today()->subDays((int) config('tracking.traffic_uri_retention_days')))->delete();
    }
}
