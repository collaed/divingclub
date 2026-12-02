<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\TrafficLogClassifier;
use Tests\TestCase;

class TrafficLogClassifierTest extends TestCase
{
    public function test_a_known_scanner_user_agent_is_a_bot(): void
    {
        $this->assertTrue(TrafficLogClassifier::isBot('Go-http-client/1.1', '/'));
    }

    public function test_an_uptime_monitor_is_a_bot_not_a_real_visitor(): void
    {
        $this->assertTrue(TrafficLogClassifier::isBot('Uptime-Kuma/1.23.17', '/'));
    }

    public function test_a_real_browser_probing_a_scanner_path_is_still_a_bot(): void
    {
        $this->assertTrue(TrafficLogClassifier::isBot(
            'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36',
            '/.env'
        ));
    }

    public function test_a_real_browser_on_a_real_page_is_not_a_bot(): void
    {
        $this->assertFalse(TrafficLogClassifier::isBot(
            'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) AppleWebKit/605.1.15',
            '/events'
        ));
    }

    public function test_real_app_routes_are_recognized(): void
    {
        $this->assertTrue(TrafficLogClassifier::isRealAppRoute('/'));
        $this->assertTrue(TrafficLogClassifier::isRealAppRoute('/events'));
        $this->assertTrue(TrafficLogClassifier::isRealAppRoute('/documents?folder=%2FBureau'));
        $this->assertTrue(TrafficLogClassifier::isRealAppRoute('/admin/library'));
    }

    public function test_scanner_and_legacy_widget_paths_are_not_real_app_routes(): void
    {
        $this->assertFalse(TrafficLogClassifier::isRealAppRoute('/.env'));
        $this->assertFalse(TrafficLogClassifier::isRealAppRoute('/wrapp/widgetCep.php?sorties=1'));
        $this->assertFalse(TrafficLogClassifier::isRealAppRoute('/wp-admin'));
    }

    public function test_browser_family_disambiguates_overlapping_user_agent_tokens(): void
    {
        // Edge, Opera and Samsung Internet UAs all also contain "Chrome",
        // and Chrome UAs also contain "Safari" — order must favor the
        // specific token over the generic one it's built on.
        $this->assertSame('Edge', TrafficLogClassifier::browserFamily('Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0 Safari/537.36 Edg/120.0'));
        $this->assertSame('Opera', TrafficLogClassifier::browserFamily('Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0 Safari/537.36 OPR/106.0'));
        $this->assertSame('Samsung Internet', TrafficLogClassifier::browserFamily('Mozilla/5.0 (Linux; Android 14) AppleWebKit/537.36 (KHTML, like Gecko) SamsungBrowser/25.0 Chrome/115.0 Mobile Safari/537.36'));
        $this->assertSame('Chrome', TrafficLogClassifier::browserFamily('Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0 Safari/537.36'));
        $this->assertSame('Safari', TrafficLogClassifier::browserFamily('Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.0 Safari/605.1.15'));
        $this->assertSame('Firefox', TrafficLogClassifier::browserFamily('Mozilla/5.0 (X11; Linux x86_64; rv:120.0) Gecko/20100101 Firefox/120.0'));
        $this->assertSame('Other', TrafficLogClassifier::browserFamily('curl/8.4.0'));
    }

    public function test_device_type_distinguishes_tablet_from_mobile_and_desktop(): void
    {
        $this->assertSame('Tablet', TrafficLogClassifier::deviceType('Mozilla/5.0 (iPad; CPU OS 17_0 like Mac OS X) AppleWebKit/605.1.15'));
        $this->assertSame('Tablet', TrafficLogClassifier::deviceType('Mozilla/5.0 (Linux; Android 13; SM-X200) AppleWebKit/537.36'));
        $this->assertSame('Mobile', TrafficLogClassifier::deviceType('Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) AppleWebKit/605.1.15'));
        $this->assertSame('Mobile', TrafficLogClassifier::deviceType('Mozilla/5.0 (Linux; Android 13; SM-G991B) AppleWebKit/537.36 Mobile'));
        $this->assertSame('Desktop', TrafficLogClassifier::deviceType('Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36'));
    }

    public function test_referrer_host_ignores_same_site_navigation_and_missing_referrers(): void
    {
        $this->assertNull(TrafficLogClassifier::referrerHost(null, 'clubcep.eu'));
        $this->assertNull(TrafficLogClassifier::referrerHost('https://clubcep.eu/events', 'clubcep.eu'));
        $this->assertSame('www.google.com', TrafficLogClassifier::referrerHost('https://www.google.com/search?q=diving', 'clubcep.eu'));
    }

    public function test_anonymous_detection_uses_the_configured_session_cookie_name(): void
    {
        $cookieName = config('session.cookie');

        $this->assertTrue(TrafficLogClassifier::isAnonymous(null));
        $this->assertTrue(TrafficLogClassifier::isAnonymous('other_cookie=abc'));
        $this->assertFalse(TrafficLogClassifier::isAnonymous($cookieName.'=some-session-value'));
    }
}
