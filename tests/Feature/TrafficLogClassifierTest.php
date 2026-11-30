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

    public function test_anonymous_detection_uses_the_configured_session_cookie_name(): void
    {
        $cookieName = config('session.cookie');

        $this->assertTrue(TrafficLogClassifier::isAnonymous(null));
        $this->assertTrue(TrafficLogClassifier::isAnonymous('other_cookie=abc'));
        $this->assertFalse(TrafficLogClassifier::isAnonymous($cookieName.'=some-session-value'));
    }
}
