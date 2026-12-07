<?php

namespace Tests\Feature;

use App\Http\Controllers\PaymentController;
use App\Models\Accommodation;
use App\Models\Booking;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Paiement intégral : la réservation est soldée et confirmée quand le prix total est encaissé. Il n'y a pas de réduction pour paiement
 * intégral : un montant inférieur ne solde pas la réservation.
 */
class FullPaymentSettlementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Bus::fake();
        Http::fake();
    }

    private function booking(float $total = 44000, string $type = 'full', float $deposit = 44000): Booking
    {
        return Booking::factory()->for(User::factory()->create(['role' => 'user']))->create([
            'accommodation_id' => Accommodation::factory()->create(['status' => 'published'])->id,
            'status' => 'pending', 'payment_status' => 'pending', 'total_price' => $total, 'base_price' => $total,
            'amount_paid' => 0, 'payment_type' => $type, 'deposit_amount' => $deposit, 'expires_at' => now()->addDay(),
        ]);
    }

    private function pay(Booking $booking, float $amount, string $purpose = 'full'): Booking
    {
        $payment = Payment::create([
            'booking_id' => $booking->id, 'user_id' => $booking->user_id, 'amount' => $amount, 'status' => 'pending',
            'purpose' => $purpose, 'payment_method' => 'wave-ci', 'payment_reference' => 'REF-' . uniqid(), 'transaction_id' => 'txn-' . uniqid(),
        ]);

        app(PaymentController::class)->confirmPaymentSuccess($payment->id, $payment->transaction_id, (int) $amount, [], 'test');

        return $booking->fresh();
    }

    public function test_a_full_payment_of_the_total_settles_and_confirms_the_booking(): void
    {
        $booking = $this->pay($this->booking(), 44000);

        $this->assertSame('paid', $booking->payment_status);
        $this->assertSame('confirmed', $booking->status->value);
        $this->assertEquals(0, $booking->remainingBalance());
        $this->assertEquals(44000, $booking->total_price, 'le prix ne change pas');
        $this->assertNull($booking->expires_at, 'la réservation n\'expire plus');
        $this->assertNotEmpty($booking->confirmation_code);
    }

    public function test_five_percent_less_than_the_total_does_not_settle(): void
    {
        $booking = $this->pay($this->booking(), 41800);

        $this->assertSame('pending', $booking->payment_status, 'plus de réduction pour paiement intégral');
        $this->assertSame('pending', $booking->status->value);
        $this->assertEquals(44000, $booking->total_price);
        $this->assertEquals(2200, $booking->remainingBalance());
    }

    public function test_a_payment_well_below_the_total_does_not_settle(): void
    {
        $booking = $this->pay($this->booking(), 30000);

        $this->assertSame('pending', $booking->payment_status);
        $this->assertEquals(14000, $booking->remainingBalance());
    }
}
