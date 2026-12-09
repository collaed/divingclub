<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Jobs\SendMedicalCertificateApprovedEmail;
use App\Jobs\SendMedicalCertificateRejectedEmail;
use App\Models\Document;
use App\Models\MedicalReviewComment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Tests\Feature\Concerns\SeedsRoles;
use Tests\TestCase;

class MedicalReviewTest extends TestCase
{
    use RefreshDatabase;
    use SeedsRoles;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
    }

    private function member(): User
    {
        $user = User::create([
            'username' => 'm'.uniqid(),
            'primary_email' => 'member'.uniqid().'@example.com',
            'password' => 'Password1',
            'role_id' => 2,
            'status_id' => 1,
            'email_verified_at' => now(),
        ]);
        $user->assignRole('member');

        return $user;
    }

    private function pendingDoc(User $member): Document
    {
        return Document::create([
            'user_id' => $member->id,
            'category' => 'medical',
            'file_path' => 'private/medical/test.pdf',
            'original_filename' => 'cert.pdf',
            'mime_type' => 'application/pdf',
            'size_bytes' => 1024,
            'date_established' => now()->subDay(),
            'is_current' => true,
        ]);
    }

    public function test_only_bureau_can_reach_the_review_page(): void
    {
        $this->actingAs($this->member())->get(route('admin.medical-review.index'))->assertForbidden();
        $this->actingAs($this->createBureauUser())->get(route('admin.medical-review.index'))->assertOk();
    }

    public function test_pending_list_only_shows_unreviewed_current_medical_documents(): void
    {
        $member = $this->member();
        $pending = $this->pendingDoc($member);
        $verified = $this->pendingDoc($member);
        $verified->update(['is_verified' => true, 'verified_at' => now(), 'is_current' => false]);
        $rejected = $this->pendingDoc($member);
        $rejected->update(['rejected_at' => now()]);

        $response = $this->actingAs($this->createBureauUser())->get(route('admin.medical-review.index'));

        $response->assertOk()->assertSee($member->name);
        $this->assertTrue($response->viewData('pending')->contains('id', $pending->id));
        $this->assertFalse($response->viewData('pending')->contains('id', $verified->id));
        $this->assertFalse($response->viewData('pending')->contains('id', $rejected->id));
    }

    public function test_validate_without_comment_marks_verified(): void
    {
        Bus::fake();
        $doc = $this->pendingDoc($this->member());
        $bureau = $this->createBureauUser();

        $this->actingAs($bureau)->post(route('admin.medical-review.validate', $doc))->assertRedirect();

        $doc->refresh();
        $this->assertTrue($doc->is_verified);
        $this->assertSame($bureau->id, $doc->verified_by);
        $this->assertNull($doc->review_comment);
        $this->assertFalse($doc->isRejected());
        Bus::assertDispatched(SendMedicalCertificateApprovedEmail::class, fn ($job) => $job->documentId === $doc->id);
    }

    public function test_validate_with_comment_marks_verified_and_stores_the_comment(): void
    {
        Bus::fake();
        $doc = $this->pendingDoc($this->member());

        $this->actingAs($this->createBureauUser())
            ->post(route('admin.medical-review.validate', $doc), ['comment' => 'Please resubmit next year with a sharper scan.'])
            ->assertRedirect();

        $doc->refresh();
        $this->assertTrue($doc->is_verified);
        $this->assertSame('Please resubmit next year with a sharper scan.', $doc->review_comment);
        Bus::assertDispatched(SendMedicalCertificateApprovedEmail::class, fn ($job) => $job->documentId === $doc->id);
    }

    /**
     * Caught live: a member submitted "01/01/2026" as a cert's exam date and
     * the bureau had no way to correct it before validating — see
     * MedicalCertificateUploadTest for the matching upload-form default fix.
     */
    public function test_validating_can_correct_the_date_established(): void
    {
        Bus::fake();
        $doc = $this->pendingDoc($this->member());
        $doc->update(['date_established' => '2026-01-01']);

        $this->actingAs($this->createBureauUser())
            ->post(route('admin.medical-review.validate', $doc), ['date_established' => '2026-09-15'])
            ->assertRedirect();

        $this->assertSame('2026-09-15', $doc->fresh()->date_established->toDateString());
    }

    public function test_validating_with_a_blank_date_does_not_wipe_the_existing_one(): void
    {
        Bus::fake();
        $doc = $this->pendingDoc($this->member());
        $doc->update(['date_established' => '2026-01-01']);

        $this->actingAs($this->createBureauUser())
            ->post(route('admin.medical-review.validate', $doc), ['date_established' => ''])
            ->assertRedirect();

        $this->assertSame('2026-01-01', $doc->fresh()->date_established->toDateString());
    }

    public function test_validating_can_set_special_care_restrictions(): void
    {
        Bus::fake();
        $doc = $this->pendingDoc($this->member());

        $this->actingAs($this->createBureauUser())
            ->post(route('admin.medical-review.validate', $doc), [
                'restriction_depth_limit_m' => 20,
                'restriction_dives_per_day' => 2,
                'restriction_no_apnea' => '1',
                'restriction_nitrox_only' => '1',
                'restriction_notes' => 'Buddy must carry a spare mask.',
            ])
            ->assertRedirect();

        $doc->refresh();
        $this->assertTrue($doc->is_verified);
        $this->assertSame(20, $doc->restriction_depth_limit_m);
        $this->assertSame(2, $doc->restriction_dives_per_day);
        $this->assertTrue($doc->restriction_no_apnea);
        $this->assertTrue($doc->restriction_nitrox_only);
        $this->assertSame('Buddy must carry a spare mask.', $doc->restriction_notes);
        $this->assertTrue($doc->hasRestrictions());
        $this->assertCount(5, $doc->restrictionBadges());
    }

    public function test_validating_with_no_restriction_fields_leaves_a_clean_certificate(): void
    {
        Bus::fake();
        $doc = $this->pendingDoc($this->member());

        $this->actingAs($this->createBureauUser())->post(route('admin.medical-review.validate', $doc))->assertRedirect();

        $this->assertFalse($doc->fresh()->hasRestrictions());
    }

    /**
     * A restriction only applies for as long as the certificate that
     * states it is current — leaving the fields blank on a later review
     * (e.g. a renewal where the doctor lifted the restriction) must clear
     * it, not just leave whatever was there before untouched.
     */
    public function test_validating_a_renewal_without_restrictions_clears_a_previous_ones_restrictions(): void
    {
        Bus::fake();
        $member = $this->member();
        $previous = $this->pendingDoc($member);
        $previous->update(['restriction_depth_limit_m' => 20, 'restriction_no_apnea' => true, 'is_verified' => true, 'is_current' => false]);
        $renewal = $this->pendingDoc($member);

        $this->actingAs($this->createBureauUser())->post(route('admin.medical-review.validate', $renewal))->assertRedirect();

        $this->assertFalse($renewal->fresh()->hasRestrictions());
    }

    public function test_rejecting_can_also_correct_the_date_established(): void
    {
        Bus::fake();
        $doc = $this->pendingDoc($this->member());
        $doc->update(['date_established' => '2026-01-01']);

        $this->actingAs($this->createBureauUser())
            ->post(route('admin.medical-review.reject', $doc), ['comment' => 'Wrong exam date, please resubmit.', 'date_established' => '2026-09-15'])
            ->assertRedirect();

        $this->assertSame('2026-09-15', $doc->fresh()->date_established->toDateString());
    }

    public function test_reject_requires_a_comment_and_emails_the_member(): void
    {
        Bus::fake();
        $doc = $this->pendingDoc($this->member());
        $bureau = $this->createBureauUser();

        $this->actingAs($bureau)->post(route('admin.medical-review.reject', $doc), [])
            ->assertSessionHasErrors('comment');
        $this->assertFalse($doc->fresh()->isRejected());

        $this->actingAs($bureau)
            ->post(route('admin.medical-review.reject', $doc), ['comment' => 'Scan is illegible.'])
            ->assertRedirect();

        $doc->refresh();
        $this->assertTrue($doc->isRejected());
        $this->assertSame($bureau->id, $doc->rejected_by);
        $this->assertSame('Scan is illegible.', $doc->review_comment);
        $this->assertFalse($doc->is_verified);
        Bus::assertDispatched(SendMedicalCertificateRejectedEmail::class, fn ($job) => $job->documentId === $doc->id);
    }

    public function test_a_legacy_document_with_is_verified_true_but_no_verified_at_can_still_be_reviewed(): void
    {
        // Some documents were marked is_verified=true by an older/import path
        // that never set verified_at — they still show up in the pending
        // queue (index() filters on verified_at), so validate/reject must not
        // 404 on them either.
        $doc = $this->pendingDoc($this->member());
        $doc->update(['is_verified' => true]);

        $this->actingAs($this->createBureauUser())
            ->post(route('admin.medical-review.validate', $doc))
            ->assertRedirect();

        $doc->refresh();
        $this->assertNotNull($doc->verified_at);
    }

    public function test_a_regular_member_cannot_validate_or_reject(): void
    {
        $doc = $this->pendingDoc($this->member());
        $other = $this->member();

        $this->actingAs($other)->post(route('admin.medical-review.validate', $doc))->assertForbidden();
        $this->actingAs($other)->post(route('admin.medical-review.reject', $doc), ['comment' => 'x'])->assertForbidden();
    }

    public function test_bureau_can_manage_predefined_comments(): void
    {
        $bureau = $this->createBureauUser();

        $this->actingAs($bureau)->post(route('admin.medical-review-comments.store'), ['text' => 'Date missing on the scan.'])->assertRedirect();
        $comment = MedicalReviewComment::firstOrFail();
        $this->assertSame('Date missing on the scan.', $comment->text);

        $this->actingAs($bureau)->delete(route('admin.medical-review-comments.destroy', $comment))->assertRedirect();
        $this->assertDatabaseMissing('medical_review_comments', ['id' => $comment->id]);
    }
}
