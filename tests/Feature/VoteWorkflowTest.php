<?php

namespace Tests\Feature;

use App\Models\EmailLog;
use App\Models\GuardianLink;
use App\Models\MemberDetail;
use App\Models\MemberStatus;
use App\Models\Role;
use App\Models\Season;
use App\Models\User;
use App\Models\Vote;
use App\Models\VoteBallot;
use App\Models\VoteOption;
use App\Models\VoteToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Group;
use Spatie\Permission\Models\Role as SpatieRole;
use Tests\TestCase;

#[Group('p1')]
class VoteWorkflowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Role::upsert([['id' => 2, 'name' => 'Member', 'slug' => 'member'], ['id' => 6, 'name' => 'Bureau Master', 'slug' => 'bureau_master']], ['id']);
        foreach (['member', 'bureau_master'] as $r) {
            SpatieRole::findOrCreate($r, 'web');
        }
        MemberStatus::upsert([['id' => 1, 'name' => 'Active', 'slug' => 'active']], ['id']);
    }

    private function admin(): User
    {
        $u = User::create(['primary_email' => fake()->unique()->safeEmail(), 'password' => 'P', 'role_id' => 6, 'status_id' => 1, 'email_verified_at' => now()]);
        $u->assignRole('bureau_master');
        MemberDetail::create(['user_id' => $u->id, 'first_name' => 'A', 'last_name' => 'D']);

        return $u;
    }

    private function member(): User
    {
        $u = User::create(['primary_email' => fake()->unique()->safeEmail(), 'password' => 'P', 'role_id' => 2, 'status_id' => 1, 'email_verified_at' => now()]);
        $u->assignRole('member');
        MemberDetail::create(['user_id' => $u->id, 'first_name' => 'M', 'last_name' => 'E']);

        return $u;
    }

    private function openVote(string $mode = 'simple'): Vote
    {
        $creator = User::first() ?? $this->member();
        $vote = Vote::create(['title' => 'Test Vote', 'mode' => $mode, 'status' => 'open', 'allow_change' => $mode === 'simple', 'allow_multiple' => false, 'created_by' => $creator->id]);
        VoteOption::create(['vote_id' => $vote->id, 'label' => 'Option A']);
        VoteOption::create(['vote_id' => $vote->id, 'label' => 'Option B']);

        return $vote;
    }

    public function test_simple_vote_cast(): void
    {
        $vote = $this->openVote();
        $member = $this->member();
        $token = VoteToken::create(['vote_id' => $vote->id, 'user_id' => $member->id, 'token' => 'test-token-123']);
        $optionA = $vote->options->first();

        $this->post('/vote/test-token-123', ['option_id' => $optionA->id])->assertSessionHas('success');
        $this->assertDatabaseHas('vote_ballots', ['vote_id' => $vote->id, 'vote_option_id' => $optionA->id]);
    }

    public function test_cannot_cast_ballot_for_an_option_from_another_vote(): void
    {
        $vote = $this->openVote();
        $otherVote = $this->openVote();
        $foreignOption = $otherVote->options->first();

        $member = $this->member();
        VoteToken::create(['vote_id' => $vote->id, 'user_id' => $member->id, 'token' => 'cross-vote-token']);

        $this->post('/vote/cross-vote-token', ['option_id' => $foreignOption->id])
            ->assertSessionHasErrors('option_id');
        $this->assertDatabaseMissing('vote_ballots', ['vote_id' => $vote->id, 'vote_option_id' => $foreignOption->id]);
    }

    public function test_election_ballot_rejects_option_from_another_vote(): void
    {
        $vote = $this->openVote('election');
        $otherVote = $this->openVote('election');
        $foreignOption = $otherVote->options->first();

        $member = $this->member();
        $token = VoteToken::create(['vote_id' => $vote->id, 'user_id' => $member->id, 'token' => 'cross-election-token']);

        $this->post('/vote/cross-election-token', ['option_id' => $foreignOption->id])
            ->assertSessionHasErrors('option_id');
        $token->refresh();
        $this->assertFalse((bool) $token->is_consumed);
        $this->assertDatabaseMissing('vote_ballots', ['vote_id' => $vote->id]);
    }

    public function test_simple_vote_can_change(): void
    {
        $vote = $this->openVote();
        $member = $this->member();
        VoteToken::create(['vote_id' => $vote->id, 'user_id' => $member->id, 'token' => 'change-token']);
        $options = $vote->options;

        $this->post('/vote/change-token', ['option_id' => $options[0]->id]);
        $this->post('/vote/change-token', ['option_id' => $options[1]->id]);

        $this->assertEquals(1, VoteBallot::where('vote_id', $vote->id)->count());
        $this->assertDatabaseHas('vote_ballots', ['vote_option_id' => $options[1]->id]);
    }

    public function test_election_vote_is_irreversible(): void
    {
        $vote = $this->openVote('election');
        $member = $this->member();
        VoteToken::create(['vote_id' => $vote->id, 'user_id' => $member->id, 'token' => 'election-token']);
        $optionA = $vote->options->first();

        $this->post('/vote/election-token', ['option_id' => $optionA->id]);
        $this->post('/vote/election-token', ['option_id' => $optionA->id])->assertSessionHas('error');
    }

    public function test_election_ballot_is_anonymous(): void
    {
        $vote = $this->openVote('election');
        $member = $this->member();
        VoteToken::create(['vote_id' => $vote->id, 'user_id' => $member->id, 'token' => 'anon-token']);

        $this->post('/vote/anon-token', ['option_id' => $vote->options->first()->id]);

        $ballot = VoteBallot::where('vote_id', $vote->id)->first();
        $this->assertNull($ballot->token_hash);
    }

    public function test_closed_vote_rejects_ballot(): void
    {
        $vote = $this->openVote();
        $vote->update(['status' => 'closed']);
        $member = $this->member();
        VoteToken::create(['vote_id' => $vote->id, 'user_id' => $member->id, 'token' => 'closed-token']);

        $this->post('/vote/closed-token', ['option_id' => $vote->options->first()->id])->assertSessionHas('error');
        $this->assertEquals(0, VoteBallot::where('vote_id', $vote->id)->count());
    }

    public function test_token_generation(): void
    {
        $admin = $this->admin();
        $member = $this->member();
        $year = Season::currentDuesYear();
        $admin->detail->update(['cotisation_years' => [$year]]);
        $member->detail->update(['cotisation_years' => [$year]]);
        $vote = Vote::create(['title' => 'Token Test', 'mode' => 'simple', 'status' => 'open', 'allow_change' => true, 'allow_multiple' => false, 'created_by' => $admin->id]);
        VoteOption::create(['vote_id' => $vote->id, 'label' => 'Yes']);

        $this->actingAs($admin)->post("/admin/votes/{$vote->id}/tokens");

        // Both admin and member should get tokens (both verified and paid up)
        $this->assertTrue(VoteToken::where('vote_id', $vote->id)->where('user_id', $member->id)->exists());
    }

    public function test_token_generation_excludes_unpaid_members(): void
    {
        $admin = $this->admin();
        $admin->detail->update(['cotisation_years' => [Season::currentDuesYear()]]);
        $unpaid = $this->member();
        $vote = Vote::create(['title' => 'Token Test', 'mode' => 'simple', 'status' => 'open', 'allow_change' => true, 'allow_multiple' => false, 'created_by' => $admin->id]);
        VoteOption::create(['vote_id' => $vote->id, 'label' => 'Yes']);

        $this->actingAs($admin)->post("/admin/votes/{$vote->id}/tokens");

        $this->assertFalse(VoteToken::where('vote_id', $vote->id)->where('user_id', $unpaid->id)->exists());
    }

    /**
     * sendTokens() used to always queue a real email regardless of staging
     * mode — VoteGroupController's own sendTokens() already captured instead
     * (status 'staging_captured') on staging, so a vote created through this
     * older, single-vote flow could still send a real voting-link email to a
     * real address on staging. Same check now applies to both.
     */
    public function test_send_tokens_is_captured_not_sent_in_staging_mode(): void
    {
        config(['app.staging_mode' => true, 'app.staging_use_smtp' => false]);

        $admin = $this->admin();
        $vote = Vote::create(['title' => 'Staging Test', 'mode' => 'simple', 'status' => 'open', 'allow_change' => true, 'allow_multiple' => false, 'created_by' => $admin->id]);
        VoteToken::create(['vote_id' => $vote->id, 'user_id' => $admin->id, 'token' => 'tok-'.$admin->id]);

        $this->actingAs($admin)->post("/admin/votes/{$vote->id}/send-tokens");

        $log = EmailLog::where('template_slug', 'vote-token-'.$vote->id)->firstOrFail();
        $this->assertSame('staging_captured', $log->status);
    }

    public function test_a_dependants_voting_link_is_emailed_to_their_guardian_instead(): void
    {
        $admin = $this->admin();
        $guardian = $this->member();
        $dependant = $this->member();
        $dependant->detail->update(['no_personal_email' => true]);
        GuardianLink::create(['guardian_user_id' => $guardian->id, 'minor_user_id' => $dependant->id, 'relationship' => 'parent']);

        $vote = Vote::create(['title' => 'Token Test', 'mode' => 'simple', 'status' => 'open', 'allow_change' => true, 'allow_multiple' => false, 'created_by' => $admin->id]);
        VoteOption::create(['vote_id' => $vote->id, 'label' => 'Yes']);
        VoteToken::create(['vote_id' => $vote->id, 'user_id' => $dependant->id, 'token' => 'tok-'.$dependant->id]);

        $this->actingAs($admin)->post("/admin/votes/{$vote->id}/send-tokens");

        $log = EmailLog::where('template_slug', 'vote-token-'.$vote->id)->where('user_id', $dependant->id)->firstOrFail();
        $this->assertSame($guardian->primary_email, $log->to_email);
        $this->assertStringContainsString($dependant->name, $log->body);
    }

    public function test_a_dependant_with_no_guardian_linked_yet_gets_no_email_at_all(): void
    {
        $admin = $this->admin();
        $dependant = $this->member();
        $dependant->detail->update(['no_personal_email' => true]);

        $vote = Vote::create(['title' => 'Token Test', 'mode' => 'simple', 'status' => 'open', 'allow_change' => true, 'allow_multiple' => false, 'created_by' => $admin->id]);
        VoteOption::create(['vote_id' => $vote->id, 'label' => 'Yes']);
        VoteToken::create(['vote_id' => $vote->id, 'user_id' => $dependant->id, 'token' => 'tok-'.$dependant->id]);

        $this->actingAs($admin)->post("/admin/votes/{$vote->id}/send-tokens");

        $this->assertFalse(EmailLog::where('template_slug', 'vote-token-'.$vote->id)->where('user_id', $dependant->id)->exists());
    }
}
