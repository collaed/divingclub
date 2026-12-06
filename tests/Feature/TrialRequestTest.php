<?php

namespace Tests\Feature;

use App\Models\Article;
use App\Models\TrialRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\Group;
use Tests\Feature\Concerns\SeedsRoles;
use Tests\TestCase;

#[Group('p1')]
class TrialRequestTest extends TestCase
{
    use RefreshDatabase, SeedsRoles;

    public function test_trial_page_loads(): void
    {
        $this->get('/trial')->assertOk();
    }

    public function test_submit_trial_request(): void
    {
        $this->post('/trial', [
            'first_name' => 'Jean',
            'last_name' => 'Dupont',
            'email' => 'jean@example.com',
            'phone' => '+352 621 123 456',
            'message' => 'I want to try diving!',
            'website' => '', // honeypot
            '_ts' => time() - 5,
        ])->assertRedirect()->assertSessionHas('success');

        $this->assertDatabaseHas('trial_requests', ['email' => 'jean@example.com', 'first_name' => 'Jean']);
    }

    public function test_submitting_notifies_bureau_by_email(): void
    {
        $this->seedRoles();
        $bureau = $this->createBureauUser();

        $message = $this->createMock(Message::class);
        $message->expects($this->once())->method('to')->with([$bureau->primary_email])->willReturnSelf();
        $message->expects($this->once())->method('subject')->with(__('New trial dive request'))->willReturnSelf();

        Mail::shouldReceive('raw')
            ->once()
            ->withArgs(function ($text, $callback) use ($message) {
                $callback($message);

                return true;
            });

        $this->post('/trial', [
            'first_name' => 'Jean',
            'last_name' => 'Dupont',
            'email' => 'jean@example.com',
            'website' => '',
            '_ts' => time() - 5,
        ]);
    }

    public function test_source_is_stored_in_admin_notes(): void
    {
        $this->post('/trial', [
            'first_name' => 'Marie',
            'last_name' => 'Curie',
            'email' => 'marie@example.com',
            'source' => 'Article: session-speciale',
            'website' => '',
            '_ts' => time() - 5,
        ])->assertRedirect()->assertSessionHas('success');

        $this->assertDatabaseHas('trial_requests', [
            'email' => 'marie@example.com',
            'admin_notes' => 'Article: session-speciale',
        ]);
    }

    public function test_article_interest_form_placeholder_renders_a_form(): void
    {
        Article::create([
            'title' => 'Discovery evening',
            'slug' => 'discovery-evening',
            'body' => '<p>Come along.</p><p>[[interest-form]]</p>',
            'article_type' => 'news',
            'is_public' => true,
            'is_published' => true,
        ]);

        $this->get('/article/discovery-evening')
            ->assertOk()
            ->assertDontSee('[[interest-form]]', false)
            ->assertSee('name="first_name"', false)
            ->assertSee(route('trial.store'), false);
    }

    public function test_honeypot_rejects_bots(): void
    {
        $this->post('/trial', [
            'first_name' => 'Bot',
            'last_name' => 'Spam',
            'email' => 'bot@spam.com',
            'website' => 'https://spam.com', // honeypot filled = bot
            '_ts' => time() - 5,
        ]);

        $this->assertDatabaseMissing('trial_requests', ['email' => 'bot@spam.com']);
    }

    public function test_timestamp_rejects_fast_submit(): void
    {
        $this->post('/trial', [
            'first_name' => 'Fast',
            'last_name' => 'Bot',
            'email' => 'fast@bot.com',
            'website' => '',
            '_ts' => time(), // submitted instantly = bot
        ])->assertSessionHas('error');

        $this->assertDatabaseMissing('trial_requests', ['email' => 'fast@bot.com']);
    }

    public function test_validates_required_fields(): void
    {
        $this->post('/trial', ['website' => '', '_ts' => time() - 5])
            ->assertSessionHasErrors(['first_name', 'last_name', 'email']);
    }

    /**
     * The admin list's "Date"/"Preferred" columns are click-sortable
     * (resources/js/table-utils.js) by their formatted d/m/Y text unless each
     * cell also carries data-sort-value with the raw timestamp — without it,
     * clicking the header sorts lexicographically (e.g. "3/1/2026" after
     * "25/12/2025") instead of chronologically.
     */
    public function test_admin_index_marks_date_columns_sortable_by_timestamp(): void
    {
        $this->seedRoles();
        $admin = User::factory()->create(['email_verified_at' => now()]);
        $admin->assignRole('bureau_master');
        $trial = TrialRequest::create([
            'first_name' => 'Jane', 'last_name' => 'Diver', 'email' => 'jane@example.test',
            'preferred_date' => '2026-12-25', 'status' => 'pending',
        ]);

        $response = $this->actingAs($admin)->get('/admin/trial-requests');

        $response->assertOk()
            ->assertSee('data-sort-col', false)
            ->assertSee('data-sort-value="'.$trial->created_at->timestamp.'"', false)
            ->assertSee('data-sort-value="'.$trial->preferred_date->timestamp.'"', false);
    }
}
