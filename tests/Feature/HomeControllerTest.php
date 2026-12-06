<?php

namespace Tests\Feature;

use App\Jobs\TranslateArticle;
use App\Models\Article;
use App\Models\ArticleTranslation;
use App\Models\MemberDetail;
use App\Models\MemberStatus;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role as SpatieRole;
use Tests\TestCase;

class HomeControllerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $roleTable = \Schema::hasTable('legacy_roles') ? 'legacy_roles' : 'roles';
        DB::table($roleTable)->insertOrIgnore(['id' => 2, 'name' => 'Member', 'slug' => 'member']);
        DB::table('member_statuses')->insertOrIgnore(['id' => 1, 'name' => 'Active', 'slug' => 'active']);
        SpatieRole::findOrCreate('member', 'web');
    }

    public function test_homepage_loads_for_guest(): void
    {
        $this->get('/')->assertOk();
    }

    public function test_home2_loads_for_guest(): void
    {
        $this->get('/home2')->assertOk();
    }

    public function test_home3_loads_for_guest(): void
    {
        $this->get('/home3')->assertOk();
    }

    public function test_home3_member_count_uses_the_canonical_active_definition(): void
    {
        Cache::forget('member_stats');

        $paidUp = User::factory()->create(['status_id' => 1]);
        MemberDetail::create(['user_id' => $paidUp->id, 'first_name' => 'P', 'last_name' => 'U', 'cotisation_years' => [(string) now()->year]]);

        $unpaid = User::factory()->create(['status_id' => 1]);
        MemberDetail::create(['user_id' => $unpaid->id, 'first_name' => 'U', 'last_name' => 'P']);

        $honoraireStatus = MemberStatus::firstOrCreate(['slug' => 'honoraire'], ['name' => 'Honoraire']);
        $honoraire = User::factory()->create(['status_id' => $honoraireStatus->id]);
        MemberDetail::create(['user_id' => $honoraire->id, 'first_name' => 'H', 'last_name' => 'M']);

        $response = $this->get(route('home3'))->assertOk();

        // Paid-up + honoraire count, unpaid does not — matches User::active().
        $response->assertSee('data-target="2"', false);
    }

    public function test_home4_loads_for_authenticated_user(): void
    {
        $user = $this->createUser();
        $this->actingAs($user)->get('/home4')->assertOk();
    }

    public function test_article_show_loads(): void
    {
        $user = $this->createUser();
        $article = Article::create([
            'title' => 'Test Article',
            'slug' => 'test-article',
            'body' => '<p>Content</p>',
            'article_type' => 'news',
            'is_published' => true,
            'is_public' => true,
            'author_id' => $user->id,
        ]);

        $this->get('/article/test-article')->assertOk();
    }

    public function test_article_404_for_invalid_slug(): void
    {
        $this->get('/article/nonexistent-slug')->assertNotFound();
    }

    /**
     * Translating a large article body can mean dozens of individual provider
     * calls (see ArticleTranslationService::cloudflareTranslateHtml) — doing
     * that inline blocked the request for 15s+ in practice. The missing
     * locale must be queued instead, never translated synchronously.
     */
    public function test_article_show_queues_a_translation_job_instead_of_translating_inline(): void
    {
        Bus::fake();
        $user = $this->createUser();
        $article = Article::create([
            'title' => 'Test Article',
            'slug' => 'test-article',
            'body' => '<p>Content</p>',
            'article_type' => 'news',
            'is_published' => true,
            'is_public' => true,
            'author_id' => $user->id,
        ]);

        // Testing's default locale ('en', see .env.testing) has no translation yet.
        $this->get('/article/test-article')->assertOk();

        Bus::assertDispatched(TranslateArticle::class, fn ($job): bool => $job->articleId === $article->id);
    }

    public function test_article_show_does_not_queue_a_translation_job_when_one_already_exists(): void
    {
        Bus::fake();
        $user = $this->createUser();
        $article = Article::create([
            'title' => 'Test Article',
            'slug' => 'test-article',
            'body' => '<p>Content</p>',
            'article_type' => 'news',
            'is_published' => true,
            'is_public' => true,
            'author_id' => $user->id,
        ]);
        ArticleTranslation::create([
            'article_id' => $article->id,
            'locale' => 'en',
            'title' => 'Translated title',
            'body' => '<p>Translated content</p>',
        ]);

        $this->get('/article/test-article')->assertOk();

        Bus::assertNotDispatched(TranslateArticle::class);
    }

    private function createUser(): User
    {
        $roleTable = \Schema::hasTable('legacy_roles') ? 'legacy_roles' : 'roles';
        $roleId = DB::table($roleTable)->where('slug', 'member')->value('id')
            ?? DB::table($roleTable)->where('name', 'member')->value('id') ?? 2;

        $u = User::create([
            'username' => fake()->userName(),
            'primary_email' => fake()->unique()->safeEmail(),
            'password' => 'Password1',
            'role_id' => $roleId,
            'status_id' => 1,
            'email_verified_at' => now(),
        ]);
        $u->assignRole('member');
        MemberDetail::create(['user_id' => $u->id, 'first_name' => 'Test', 'last_name' => 'User']);

        return $u;
    }
}
