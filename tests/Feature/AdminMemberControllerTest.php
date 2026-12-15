<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\MemberStatus;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\SeedsRoles;
use Tests\TestCase;

class AdminMemberControllerTest extends TestCase
{
    use RefreshDatabase;
    use SeedsRoles;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        $this->admin = $this->createBureauUser();
    }

    public function test_guest_cannot_access_members(): void
    {
        $this->get(route('admin.members.index'))->assertRedirect(route('login'));
    }

    public function test_bureau_can_list_members(): void
    {
        $this->createMemberUser();

        $this->actingAs($this->admin)
            ->get(route('admin.members.index'))
            ->assertOk();
    }

    public function test_bureau_can_search_members(): void
    {
        if (config('database.default') === 'mysql') {
            $this->markTestSkipped('ILIKE not supported on MySQL — uses PostgreSQL in CI.');
        }

        $user = $this->createMemberUser();
        $user->detail->update(['first_name' => 'Alphonse', 'last_name' => 'Dupont']);

        $this->actingAs($this->admin)
            ->get(route('admin.members.index', ['search' => 'Alphonse']))
            ->assertOk();
    }

    public function test_bureau_can_view_member_profile(): void
    {
        $member = $this->createMemberUser();

        $this->actingAs($this->admin)
            ->get(route('admin.profile.show', $member))
            ->assertOk();
    }

    public function test_bureau_can_impersonate_member(): void
    {
        $member = $this->createMemberUser();

        $this->actingAs($this->admin)
            ->post(route('admin.impersonate', $member))
            ->assertRedirect();

        $this->assertEquals($member->id, auth()->id());
    }

    public function test_bureau_can_send_password_reset(): void
    {
        $member = $this->createMemberUser();

        $this->actingAs($this->admin)
            ->post(route('admin.send-reset', $member))
            ->assertRedirect()
            ->assertSessionHas('success');
    }

    public function test_bureau_can_create_a_member_manually(): void
    {
        MemberStatus::firstOrCreate(['slug' => 'actif'], ['name' => 'Actif']);

        $this->actingAs($this->admin)
            ->post(route('admin.members.store'), [
                'first_name' => 'Jean',
                'last_name' => 'Dupont',
                'email' => 'jean.dupont@example.com',
            ])
            ->assertRedirect();

        $user = User::where('primary_email', 'jean.dupont@example.com')->firstOrFail();
        $this->assertSame('Jean', $user->detail->first_name);
        $this->assertSame('Dupont', $user->detail->last_name);
        $this->assertNotNull($user->email_verified_at);
        $this->assertTrue($user->hasRole('member'));
        $this->assertTrue($user->emails()->where('email', 'jean.dupont@example.com')->where('is_primary', true)->exists());
        // Not left null (which would misread as "pending approval") — see
        // DashboardController::new_members_unconfirmed.
        $this->assertNotNull($user->status_id);
        $this->assertSame('actif', $user->status?->slug);
    }

    public function test_the_create_form_defaults_to_no_status_selected_even_when_a_former_status_sorts_first(): void
    {
        MemberStatus::firstOrCreate(['slug' => 'actif'], ['name' => 'Zctif']);
        // "Ancien membre" sorts before "Zctif" alphabetically — MemberStatus::offered()
        // orders by name, so a real <select> with no blank option would default to
        // this one and silently create every new member as a former member.
        MemberStatus::firstOrCreate(['slug' => 'former'], ['name' => 'Ancien membre']);

        $response = $this->actingAs($this->admin)->get(route('admin.members.create'));

        $response->assertOk();
        $html = $response->getContent();
        $selectPos = strpos($html, 'name="status_id"');
        $blankPos = strpos($html, '<option value="" selected>');
        $formerPos = strpos($html, '>Ancien membre<');
        $this->assertNotFalse($blankPos, 'Expected a blank, selected placeholder option.');
        $this->assertTrue($selectPos < $blankPos && $blankPos < $formerPos, 'Blank option must come first, before any real status.');
    }

    public function test_bureau_can_create_a_dependant_profile_with_no_personal_email(): void
    {
        MemberStatus::firstOrCreate(['slug' => 'actif'], ['name' => 'Actif']);

        $this->actingAs($this->admin)
            ->post(route('admin.members.store'), [
                'first_name' => 'Camille',
                'last_name' => 'Chirita',
                'no_personal_email' => '1',
                'date_of_birth' => now()->subYears(8)->format('Y-m-d'),
            ])
            ->assertRedirect();

        $user = User::whereHas('detail', fn ($q) => $q->where('first_name', 'Camille')->where('last_name', 'Chirita'))->firstOrFail();
        $this->assertTrue($user->detail->no_personal_email);
        $this->assertNotNull($user->email_verified_at);
        $this->assertStringEndsWith('@no-email.internal', $user->primary_email);
    }

    public function test_a_dependant_profile_must_be_a_minor(): void
    {
        MemberStatus::firstOrCreate(['slug' => 'actif'], ['name' => 'Actif']);

        $this->actingAs($this->admin)
            ->post(route('admin.members.store'), [
                'first_name' => 'Jean',
                'last_name' => 'Dupont',
                'no_personal_email' => '1',
                'date_of_birth' => now()->subYears(30)->format('Y-m-d'),
            ])
            ->assertSessionHasErrors('date_of_birth');

        $this->assertFalse(User::whereHas('detail', fn ($q) => $q->where('last_name', 'Dupont'))->exists());
    }

    public function test_a_dependant_profile_without_a_date_of_birth_is_refused(): void
    {
        $this->actingAs($this->admin)
            ->post(route('admin.members.store'), [
                'first_name' => 'Camille',
                'last_name' => 'Chirita',
                'no_personal_email' => '1',
            ])
            ->assertSessionHasErrors('date_of_birth');
    }

    public function test_active_only_filter_uses_isactive_not_the_literal_actif_status(): void
    {
        $paidUp = $this->createMemberUser();
        $paidUp->detail->update(['cotisation_years' => [(string) now()->year]]);

        $unpaid = $this->createMemberUser();

        $response = $this->actingAs($this->admin)
            ->get(route('admin.members.index', ['active_only' => '1']))
            ->assertOk();

        $this->assertTrue($response->viewData('members')->contains('id', $paidUp->id));
        $this->assertFalse($response->viewData('members')->contains('id', $unpaid->id));
    }

    public function test_creating_a_member_requires_a_unique_email(): void
    {
        $existing = $this->createMemberUser();

        $this->actingAs($this->admin)
            ->post(route('admin.members.store'), [
                'first_name' => 'Jean',
                'last_name' => 'Dupont',
                'email' => $existing->primary_email,
            ])
            ->assertSessionHasErrors('email');
    }

    public function test_erased_members_are_hidden_from_the_normal_list_but_shown_in_the_erased_view(): void
    {
        $visible = $this->createMemberUser();
        $erased = $this->erasedMemberUser();

        $normal = $this->actingAs($this->admin)->get(route('admin.members.index'))->assertOk();
        $this->assertTrue($normal->viewData('members')->contains('id', $visible->id));
        $this->assertFalse($normal->viewData('members')->contains('id', $erased->id));

        $erasedView = $this->actingAs($this->admin)->get(route('admin.members.index', ['erased' => '1']))->assertOk();
        $this->assertFalse($erasedView->viewData('members')->contains('id', $visible->id));
        $this->assertTrue($erasedView->viewData('members')->contains('id', $erased->id));
    }

    public function test_bureau_master_can_purge_an_erased_member(): void
    {
        $erased = $this->erasedMemberUser();

        $this->actingAs($this->admin)
            ->delete(route('admin.trash.force-delete', ['kind' => 'members', 'id' => $erased->id]))
            ->assertRedirect();

        $this->assertFalse(User::withTrashed()->whereKey($erased->id)->exists());
    }

    public function test_purging_a_member_with_audit_log_entries_does_not_violate_the_foreign_key(): void
    {
        // The erasure itself is audit-logged (see GdprController::confirmErasure()),
        // so a real erased member always has at least one audit_logs row
        // referencing them — that FK must not block the later hard-delete.
        $erased = $this->erasedMemberUser();
        $log = AuditLog::create([
            'user_id' => $erased->id,
            'action' => 'gdpr.erasure',
            'model_type' => User::class,
            'model_id' => $erased->id,
            'created_at' => now(),
        ]);

        $this->actingAs($this->admin)
            ->delete(route('admin.trash.force-delete', ['kind' => 'members', 'id' => $erased->id]))
            ->assertRedirect();

        $this->assertFalse(User::withTrashed()->whereKey($erased->id)->exists());
        $this->assertNull($log->fresh()->user_id);
    }

    public function test_bureau_finance_cannot_purge_an_erased_member(): void
    {
        $finance = $this->createBureauUser();
        $finance->syncRoles(['bureau_finance']);

        $erased = $this->erasedMemberUser();

        $this->actingAs($finance)
            ->delete(route('admin.trash.force-delete', ['kind' => 'members', 'id' => $erased->id]))
            ->assertForbidden();

        $this->assertTrue(User::withTrashed()->whereKey($erased->id)->exists());
    }

    public function test_a_legacy_erasure_with_no_soft_delete_is_backfilled_and_purgeable(): void
    {
        // Erasures done before soft-deleting was added to GdprController just
        // anonymized the row in place — deleted_at stayed null.
        $legacy = $this->createMemberUser();
        $legacy->detail->update(['first_name' => 'ERASED', 'last_name' => 'ERASED']);
        $legacy->update(['primary_email' => "erased-{$legacy->id}@erased.local"]);
        $this->assertNull($legacy->fresh()->deleted_at);

        $erasedView = $this->actingAs($this->admin)->get(route('admin.members.index', ['erased' => '1']))->assertOk();
        $this->assertTrue($erasedView->viewData('members')->contains('id', $legacy->id));
        $this->assertNotNull($legacy->fresh()->deleted_at);

        $this->actingAs($this->admin)
            ->delete(route('admin.trash.force-delete', ['kind' => 'members', 'id' => $legacy->id]))
            ->assertRedirect();
        $this->assertFalse(User::withTrashed()->whereKey($legacy->id)->exists());
    }

    private function erasedMemberUser(): User
    {
        $user = $this->createMemberUser();
        $user->detail->update(['first_name' => 'ERASED', 'last_name' => 'ERASED']);
        $user->update(['primary_email' => "erased-{$user->id}@erased.local"]);
        $user->detail->delete();
        $user->delete();

        return $user;
    }

    public function test_a_regular_member_cannot_create_a_member(): void
    {
        $this->actingAs($this->createMemberUser())
            ->post(route('admin.members.store'), [
                'first_name' => 'Jean',
                'last_name' => 'Dupont',
                'email' => 'jean.dupont@example.com',
            ])
            ->assertForbidden();
    }

    public function test_bureau_master_can_archive_a_stale_member(): void
    {
        $member = $this->createMemberUser();

        $this->actingAs($this->admin)
            ->delete(route('admin.members.archive', $member))
            ->assertRedirect();

        $this->assertTrue(User::onlyTrashed()->whereKey($member->id)->exists());

        // Shows up under the trash "members" kind — the existing restore/purge
        // path, unchanged.
        $this->actingAs($this->admin)
            ->get(route('admin.trash.index', ['kind' => 'members']))
            ->assertOk();
    }

    public function test_bureau_finance_cannot_archive_a_member(): void
    {
        $finance = $this->createBureauUser();
        $finance->syncRoles(['bureau_finance']);
        $member = $this->createMemberUser();

        $this->actingAs($finance)
            ->delete(route('admin.members.archive', $member))
            ->assertForbidden();

        $this->assertFalse(User::onlyTrashed()->whereKey($member->id)->exists());
    }

    public function test_bureau_master_cannot_archive_themself(): void
    {
        $this->actingAs($this->admin)
            ->delete(route('admin.members.archive', $this->admin))
            ->assertStatus(422);

        $this->assertFalse(User::onlyTrashed()->whereKey($this->admin->id)->exists());
    }

    public function test_members_list_can_be_sorted_by_last_activity_with_nulls_present(): void
    {
        $neverSeen = $this->createMemberUser();
        $seenRecently = $this->createMemberUser();
        $seenRecently->update(['last_seen_at' => now()]);

        $this->actingAs($this->admin)
            ->get(route('admin.members.index', ['sort' => 'last_seen_at', 'dir' => 'asc']))
            ->assertOk();

        $this->assertNull($neverSeen->fresh()->last_seen_at);
        $this->assertNotNull($seenRecently->fresh()->last_seen_at);
    }
}
