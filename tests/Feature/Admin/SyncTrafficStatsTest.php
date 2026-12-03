<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Models\ThemeSetting;
use App\Models\TrafficDailyStat;
use App\Models\TrafficHourlyStat;
use App\Models\TrafficIpUriStat;
use App\Models\TrafficIpVisit;
use App\Models\TrafficReferrerStat;
use App\Models\TrafficReferrerUriStat;
use App\Models\TrafficUriStat;
use App\Models\TrafficUserAgentStat;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SyncTrafficStatsTest extends TestCase
{
    use RefreshDatabase;

    private string $logPath;

    protected function setUp(): void
    {
        parent::setUp();
        $this->logPath = storage_path('framework/testing/traffic-test.log');
    }

    protected function tearDown(): void
    {
        @unlink($this->logPath);
        parent::tearDown();
    }

    /** @param array{cookie?: string, referer?: string, host?: string, status?: int, bytes?: int, duration?: float} $extra */
    private function line(float $ts, string $uri, string $ua, string $ip, array $extra = []): string
    {
        $headers = ['User-Agent' => [$ua]];
        if (isset($extra['cookie'])) {
            $headers['Cookie'] = [$extra['cookie']];
        }
        if (isset($extra['referer'])) {
            $headers['Referer'] = [$extra['referer']];
        }

        return json_encode([
            'logger' => 'http.log.access.log1',
            'ts' => $ts,
            'request' => ['uri' => $uri, 'headers' => $headers, 'remote_ip' => $ip, 'host' => $extra['host'] ?? 'www.clubcep.eu'],
            'status' => $extra['status'] ?? 200,
            'size' => $extra['bytes'] ?? 10_000,
            'duration' => $extra['duration'] ?? 0.1,
        ]).PHP_EOL;
    }

    public function test_it_classifies_and_aggregates_a_fixture_log_into_the_three_tables(): void
    {
        $ts = now()->startOfDay()->addHours(10)->timestamp;
        $cookieName = config('session.cookie');

        file_put_contents($this->logPath, implode('', [
            $this->line($ts, '/events', 'Mozilla/5.0 (iPhone)', '203.0.113.5', ['cookie' => $cookieName.'=abc']),
            $this->line($ts + 1, '/events', 'Mozilla/5.0 (iPhone)', '203.0.113.5', ['cookie' => $cookieName.'=abc']),
            $this->line($ts + 2, '/.env', 'Go-http-client/1.1', '198.51.100.9'),
        ]));
        config(['tracking.access_log_path' => $this->logPath]);

        $this->artisan('traffic:sync-stats')->assertExitCode(0);

        $daily = TrafficDailyStat::where('date', today())->sole();
        $this->assertSame(3, $daily->total_requests);
        $this->assertSame(1, $daily->anon_requests); // the bot request (no cookie)
        $this->assertSame(1, $daily->bot_requests);

        $this->assertSame(2, TrafficUriStat::where('uri', '/events')->where('is_bot', false)->sole()->hits);
        $this->assertSame(1, TrafficUriStat::where('uri', '/.env')->where('is_bot', true)->sole()->hits);

        // Only the real-page, non-bot IP is recorded — the bot IP is excluded entirely.
        $this->assertSame(0, TrafficIpVisit::where('ip', '198.51.100.9')->count());
        $this->assertSame(2, TrafficIpVisit::where('ip', '203.0.113.5')->sole()->hits);
    }

    public function test_running_it_twice_does_not_double_count(): void
    {
        $ts = now()->startOfDay()->addHours(10)->timestamp;
        file_put_contents($this->logPath, $this->line($ts, '/events', 'Mozilla/5.0', '203.0.113.5'));
        config(['tracking.access_log_path' => $this->logPath]);

        $this->artisan('traffic:sync-stats')->assertExitCode(0);
        $this->artisan('traffic:sync-stats')->assertExitCode(0);

        $this->assertSame(1, TrafficDailyStat::where('date', today())->sole()->total_requests);
    }

    public function test_backfill_ignores_the_cursor(): void
    {
        $ts = now()->startOfDay()->addHours(10)->timestamp;
        file_put_contents($this->logPath, $this->line($ts, '/events', 'Mozilla/5.0', '203.0.113.5'));
        config(['tracking.access_log_path' => $this->logPath]);

        ThemeSetting::set('traffic_log_last_synced_at', (string) ($ts + 1000));

        $this->artisan('traffic:sync-stats --backfill')->assertExitCode(0);

        $this->assertSame(1, TrafficDailyStat::where('date', today())->sole()->total_requests);
    }

    public function test_an_overlong_uri_is_truncated_instead_of_crashing_the_run(): void
    {
        $ts = now()->startOfDay()->addHours(10)->timestamp;
        file_put_contents($this->logPath, $this->line($ts, '/'.str_repeat('a', 600), 'Mozilla/5.0', '203.0.113.5'));
        config(['tracking.access_log_path' => $this->logPath]);

        $this->artisan('traffic:sync-stats')->assertExitCode(0);

        $this->assertSame(1, TrafficDailyStat::where('date', today())->sole()->total_requests);
        $this->assertSame(500, mb_strlen(TrafficUriStat::sole()->uri));
    }

    public function test_it_is_a_no_op_when_no_log_path_is_configured(): void
    {
        config(['tracking.access_log_path' => null]);

        $this->artisan('traffic:sync-stats')->assertExitCode(0);

        $this->assertSame(0, TrafficDailyStat::count());
    }

    public function test_it_aggregates_bytes_duration_and_status_buckets(): void
    {
        $ts = now()->startOfDay()->addHours(10)->timestamp;
        file_put_contents($this->logPath, implode('', [
            $this->line($ts, '/events', 'Mozilla/5.0', '203.0.113.5', ['status' => 200, 'bytes' => 10_000, 'duration' => 0.1]),
            $this->line($ts + 1, '/events', 'Mozilla/5.0', '203.0.113.5', ['status' => 301, 'bytes' => 500, 'duration' => 0.01]),
            $this->line($ts + 2, '/events', 'Mozilla/5.0', '203.0.113.5', ['status' => 404, 'bytes' => 300, 'duration' => 0.02]),
            $this->line($ts + 3, '/events', 'Mozilla/5.0', '203.0.113.5', ['status' => 500, 'bytes' => 200, 'duration' => 0.5]),
        ]));
        config(['tracking.access_log_path' => $this->logPath]);

        $this->artisan('traffic:sync-stats')->assertExitCode(0);

        $daily = TrafficDailyStat::where('date', today())->sole();
        $this->assertSame(10_000 + 500 + 300 + 200, $daily->total_bytes);
        $this->assertEqualsWithDelta(0.63, $daily->duration_sum, 0.0001);
        $this->assertSame(1, $daily->status_2xx);
        $this->assertSame(1, $daily->status_3xx);
        $this->assertSame(1, $daily->status_4xx);
        $this->assertSame(1, $daily->status_5xx);
    }

    public function test_it_records_non_bot_hourly_referrer_and_user_agent_breakdowns(): void
    {
        $morning = now()->startOfDay()->addHours(9);
        file_put_contents($this->logPath, implode('', [
            $this->line($morning->timestamp, '/events', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0 Safari/537.36', '203.0.113.5', ['referer' => 'https://www.google.com/search?q=plongee']),
            $this->line($morning->copy()->addMinutes(30)->timestamp, '/events', 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.0 Mobile/15E148 Safari/604.1', '203.0.113.6'),
            // Same-site referrer must not count as an external referrer.
            $this->line($morning->copy()->addMinutes(35)->timestamp, '/events', 'Mozilla/5.0 Chrome/120.0 Safari/537.36', '203.0.113.5', ['referer' => 'https://www.clubcep.eu/events']),
            // A bot/scanner hit must not pollute the hourly/referrer/UA breakdowns.
            $this->line($morning->copy()->addMinutes(40)->timestamp, '/events', 'python-requests/2.31', '198.51.100.9', ['referer' => 'https://evil-scanner.example']),
        ]));
        config(['tracking.access_log_path' => $this->logPath]);

        $this->artisan('traffic:sync-stats')->assertExitCode(0);

        $hourly = TrafficHourlyStat::where('date', today())->where('hour', 9)->sole();
        $this->assertSame(3, $hourly->total_requests); // the bot hit excluded

        $this->assertSame(1, TrafficReferrerStat::where('date', today())->where('host', 'www.google.com')->sole()->hits);
        $this->assertSame(0, TrafficReferrerStat::where('host', 'www.clubcep.eu')->count());
        $this->assertSame(0, TrafficReferrerStat::where('host', 'evil-scanner.example')->count());

        $this->assertSame(2, TrafficUserAgentStat::where('date', today())->where('browser', 'Chrome')->where('device', 'Desktop')->sole()->hits);
        $this->assertSame(1, TrafficUserAgentStat::where('date', today())->where('browser', 'Safari')->where('device', 'Mobile')->sole()->hits);
    }

    public function test_it_records_ip_uri_and_referrer_uri_breakdowns_for_drill_down(): void
    {
        $ts = now()->startOfDay()->addHours(10)->timestamp;
        file_put_contents($this->logPath, implode('', [
            $this->line($ts, '/events', 'Mozilla/5.0', '203.0.113.5', ['referer' => 'https://www.google.com/search']),
            $this->line($ts + 1, '/events', 'Mozilla/5.0', '203.0.113.5', ['referer' => 'https://www.google.com/search']),
            // Bot traffic must not pollute either breakdown.
            $this->line($ts + 2, '/events', 'python-requests/2.31', '198.51.100.9', ['referer' => 'https://evil-scanner.example']),
        ]));
        config(['tracking.access_log_path' => $this->logPath]);

        $this->artisan('traffic:sync-stats')->assertExitCode(0);

        $this->assertSame(2, TrafficIpUriStat::where('ip', '203.0.113.5')->where('uri', '/events')->sole()->hits);
        $this->assertSame(0, TrafficIpUriStat::where('ip', '198.51.100.9')->count());

        $this->assertSame(2, TrafficReferrerUriStat::where('host', 'www.google.com')->where('uri', '/events')->sole()->hits);
        $this->assertSame(0, TrafficReferrerUriStat::where('host', 'evil-scanner.example')->count());
    }
}
