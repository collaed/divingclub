<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Event;
use App\Models\PaymentExpected;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\SeedsRoles;
use Tests\TestCase;

/**
 * Undoing an event's payment setup must clear the deposit schedule and the
 * unpaid payment records it generated, but never touch a record that
 * already has money against it — that one represents a real payment.
 */
class EventPaymentDisableTest extends TestCase
{
    use RefreshDatabase;
    use SeedsRoles;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
    }

    private function eventWithDeposit(): Event
    {
        return Event::factory()->create(['deposit_1_amount' => 10, 'deposit_1_date' => now()]);
    }

    public function test_a_non_bureau_user_cannot_disable_payment(): void
    {
        $member = $this->createMemberUser();
        $event = $this->eventWithDeposit();

        $this->actingAs($member)->post(route('events.disable-payment', $event))->assertForbidden();

        $this->assertNotNull($event->fresh()->deposit_1_amount);
    }

    public function test_bureau_clears_the_deposit_schedule_and_removes_unpaid_payment_records(): void
    {
        $bureau = $this->createBureauUser();
        $event = $this->eventWithDeposit();
        $unpaid = PaymentExpected::factory()->event($event->id)->create(['amount_due' => 10, 'amount_paid' => 0, 'status' => 'pending']);

        $this->actingAs($bureau)->post(route('events.disable-payment', $event))->assertRedirect();

        $event->refresh();
        $this->assertNull($event->deposit_1_amount);
        $this->assertNull($event->deposit_1_date);
        $this->assertModelMissing($unpaid);
    }

    public function test_a_paid_payment_record_is_never_deleted(): void
    {
        $bureau = $this->createBureauUser();
        $event = $this->eventWithDeposit();
        $paid = PaymentExpected::factory()->event($event->id)->paid()->create(['amount_due' => 10]);

        $this->actingAs($bureau)->post(route('events.disable-payment', $event))->assertRedirect();

        $this->assertModelExists($paid);
        $this->assertSame('paid', $paid->fresh()->status);
    }

    public function test_a_reconciled_payment_record_is_never_deleted_even_if_unpaid(): void
    {
        $bureau = $this->createBureauUser();
        $event = $this->eventWithDeposit();
        $reconciled = PaymentExpected::factory()->event($event->id)->create([
            'amount_due' => 10, 'amount_paid' => 0, 'status' => 'pending', 'reconciled_at' => now(),
        ]);

        $this->actingAs($bureau)->post(route('events.disable-payment', $event))->assertRedirect();

        $this->assertModelExists($reconciled);
    }

    public function test_mixing_paid_and_unpaid_records_deletes_only_the_unpaid_ones(): void
    {
        $bureau = $this->createBureauUser();
        $event = $this->eventWithDeposit();
        $unpaid = PaymentExpected::factory()->event($event->id)->create(['amount_due' => 10, 'amount_paid' => 0, 'status' => 'pending']);
        $paid = PaymentExpected::factory()->event($event->id)->paid()->create(['amount_due' => 10]);

        $this->actingAs($bureau)->post(route('events.disable-payment', $event))->assertRedirect();

        $this->assertModelMissing($unpaid);
        $this->assertModelExists($paid);
    }
}
