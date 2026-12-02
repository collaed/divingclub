<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\TrafficDailyStat;
use App\Models\TrafficHourlyStat;
use App\Models\TrafficIpVisit;
use App\Models\TrafficReferrerStat;
use App\Models\TrafficUriStat;
use App\Models\TrafficUserAgentStat;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Config;
use Tests\TestCase;

/**
 * Exercises `traffic:sync-stats` against a synthetic Caddy JSON access log,
 * covering the fields it parses into traffic_daily_stats (bytes, duration,
 * status buckets) and the three breakdown tables (hourly, referrer, user
 * agent) added alongside them.
 */
class SyncTrafficStatsTest extends TestCase
{
    use RefreshDatabase;

    private string $logPath;

    protected function setUp(): void
    {
        parent::setUp();
        $this->logPath = storage_path('framework/testing/caddy-access-'.uniqid().'.log');
        Config::set('tracking.access_log_path', $this->logPath);
    }

    protected function tearDown(): void
    {
        @unlink($this->logPath);
        parent::tearDown();
    }

    private function logLine(array $overrides = []): string
    {
        $ts = Carbon::parse($overrides['when'] ?? '2026-12-02 14:30:00')->timestamp;

        $row = [
            'level' => 'info',
            'ts' => $ts,
            'logger' => 'http.log.access.log0',
            'msg' => 'handled request',
            'request' => [
                'remote_ip' => $overrides['ip'] ?? '203.0.113.10',
                'remote_port' => '54321',
                'proto' => 'HTTP/2.0',
                'method' => 'GET',
                'host' => 'www.clubcep.eu',
                'uri' => $overrides['uri'] ?? '/events',
                'headers' => array_filter([
                    'User-Agent' => [$overrides['ua'] ?? 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0 Safari/537.36'],
                    'Cookie' => isset($overrides['cookie']) ? [$overrides['cookie']] : null,
                    'Referer' => isset($overrides['referer']) ? [$overrides['referer']] : null,
                ]),
            ],
            'status' => $overrides['status'] ?? 200,
            'size' => $overrides['bytes'] ?? 10_000,
            'duration' => $overrides['duration'] ?? 0.1,
        ];

        return json_encode($row)."\n";
    }

    public function test_sync_populates_daily_bytes_duration_and_status_buckets(): void
    {
        file_put_contents($this->logPath, implode('', [
            $this->logLine(['status' => 200, 'bytes' => 10_000, 'duration' => 0.1]),
            $this->logLine(['status' => 301, 'bytes' => 500, 'duration' => 0.01]),
            $this->logLine(['status' => 404, 'bytes' => 300, 'duration' => 0.02]),
            $this->logLine(['status' => 500, 'bytes' => 200, 'duration' => 0.5]),
        ]));

        $this->artisan('traffic:sync-stats')->assertSuccessful();

        $stat = TrafficDailyStat::where('date', '2026-12-02')->first();
        $this->assertNotNull($stat);
        $this->assertSame(4, $stat->total_requests);
        $this->assertSame(10_000 + 500 + 300 + 200, $stat->total_bytes);
        $this->assertEqualsWithDelta(0.63, $stat->duration_sum, 0.0001);
        $this->assertSame(1, $stat->status_2xx);
        $this->assertSame(1, $stat->status_3xx);
        $this->assertSame(1, $stat->status_4xx);
        $this->assertSame(1, $stat->status_5xx);
    }

    public function test_sync_records_non_bot_hourly_referrer_and_user_agent_breakdowns(): void
    {
        file_put_contents($this->logPath, implode('', [
            $this->logLine(['when' => '2026-12-02 09:15:00', 'referer' => 'https://www.google.com/search?q=plongee']),
            $this->logLine(['when' => '2026-12-02 09:45:00', 'ua' => 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.0 Mobile/15E148 Safari/604.1']),
            // Same-site referrer must not count as an external referrer.
            $this->logLine(['when' => '2026-12-02 09:50:00', 'referer' => 'https://www.clubcep.eu/events']),
            // A bot/scanner hit must not pollute the hourly/referrer/UA breakdowns.
            $this->logLine(['when' => '2026-12-02 09:55:00', 'ua' => 'python-requests/2.31', 'referer' => 'https://evil-scanner.example']),
        ]));

        $this->artisan('traffic:sync-stats')->assertSuccessful();

        $hourly = TrafficHourlyStat::where('date', '2026-12-02')->where('hour', 9)->first();
        $this->assertNotNull($hourly);
        $this->assertSame(3, $hourly->total_requests); // the bot hit excluded

        $referrer = TrafficReferrerStat::where('date', '2026-12-02')->where('host', 'www.google.com')->first();
        $this->assertNotNull($referrer);
        $this->assertSame(1, $referrer->hits);
        $this->assertSame(0, TrafficReferrerStat::where('host', 'www.clubcep.eu')->count());
        $this->assertSame(0, TrafficReferrerStat::where('host', 'evil-scanner.example')->count());

        $chromeDesktop = TrafficUserAgentStat::where('date', '2026-12-02')->where('browser', 'Chrome')->where('device', 'Desktop')->first();
        $this->assertNotNull($chromeDesktop);
        $this->assertSame(2, $chromeDesktop->hits);

        $safariMobile = TrafficUserAgentStat::where('date', '2026-12-02')->where('browser', 'Safari')->where('device', 'Mobile')->first();
        $this->assertNotNull($safariMobile);
        $this->assertSame(1, $safariMobile->hits);
    }

    public function test_running_twice_accumulates_rather_than_duplicates(): void
    {
        file_put_contents($this->logPath, $this->logLine(['status' => 200, 'bytes' => 1_000]));
        $this->artisan('traffic:sync-stats')->assertSuccessful();

        file_put_contents($this->logPath, $this->logLine(['when' => '2026-12-02 14:31:00', 'status' => 200, 'bytes' => 1_000]), FILE_APPEND);
        $this->artisan('traffic:sync-stats')->assertSuccessful();

        $stat = TrafficDailyStat::where('date', '2026-12-02')->first();
        $this->assertSame(2, $stat->total_requests);
        $this->assertSame(2_000, $stat->total_bytes);
        // Same request/day/uri -> same existing rows, hits summed not duplicated.
        $this->assertSame(1, TrafficUriStat::where('date', '2026-12-02')->where('uri', '/events')->count());
        $this->assertSame(2, TrafficUriStat::where('date', '2026-12-02')->where('uri', '/events')->value('hits'));
        $this->assertSame(1, TrafficIpVisit::where('date', '2026-12-02')->count());
    }
}
