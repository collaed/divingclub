<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Models\ThemeSetting;
use App\Models\TrafficDailyStat;
use App\Models\TrafficIpVisit;
use App\Models\TrafficUriStat;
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

    private function line(float $ts, string $uri, string $ua, string $ip, ?string $cookie = null): string
    {
        $headers = ['User-Agent' => [$ua]];
        if ($cookie) {
            $headers['Cookie'] = [$cookie];
        }

        return json_encode([
            'logger' => 'http.log.access.log1',
            'ts' => $ts,
            'request' => ['uri' => $uri, 'headers' => $headers, 'remote_ip' => $ip],
        ]).PHP_EOL;
    }

    public function test_it_classifies_and_aggregates_a_fixture_log_into_the_three_tables(): void
    {
        $ts = now()->startOfDay()->addHours(10)->timestamp;
        $cookieName = config('session.cookie');

        file_put_contents($this->logPath, implode('', [
            $this->line($ts, '/events', 'Mozilla/5.0 (iPhone)', '203.0.113.5', $cookieName.'=abc'),
            $this->line($ts + 1, '/events', 'Mozilla/5.0 (iPhone)', '203.0.113.5', $cookieName.'=abc'),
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
}
