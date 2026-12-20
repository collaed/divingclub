<?php

declare(strict_types=1);

namespace Tests\Feature;

use Tests\TestCase;

class PrivacyPolicyPageTest extends TestCase
{
    public function test_privacy_policy_discloses_the_app_own_technical_logs_and_their_retention(): void
    {
        $response = $this->get('/legal/privacy');

        $response->assertOk();
        $response->assertSee('Cookies &amp; Technical Logs', false);
        $response->assertSee('Signed-in page views');
        $response->assertSee('Kept for 3 days, then deleted.');
        $response->assertSee('Visit counts by IP address');
        $response->assertSee('Kept for 30 days, then deleted.', false);
        $response->assertSee('Umami');
    }

    public function test_privacy_policy_states_the_3_year_post_membership_retention_and_that_its_enforced(): void
    {
        $response = $this->get('/legal/privacy');

        $response->assertOk();
        $response->assertSee('for 3 years after');
        $response->assertSee('enforced automatically');
    }
}
