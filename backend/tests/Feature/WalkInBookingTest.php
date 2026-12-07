<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Mail\BookingApprovedPleasePay;
use App\Models\Accommodation;
use App\Models\Booking;
use App\Models\Payment;
use App\Models\Room;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Réservation sur place : l'établissement saisit un client présent à la réception, puis le client paie par
 * lien / QR code, ou en espèces (réservation confirmée tout de suite).
 */
class WalkInBookingTest extends TestCase
{
    use RefreshDatabase;

    private function setUpHost(): array
    {
        $host = User::factory()->create(['role' => 'host']);
        $accommodation = Accommodation::factory()->create(['status' => 'published', 'host_id' => $host->id, 'cancellation_policy_hours' => 48]);
        $room = Room::create([
            'accommodation_id' => $accommodation->id, 'name' => 'Chambre standard', 'type' => 'double',
            'capacity' => 2, 'price_per_night' => 25000, 'is_active' => true, 'quantity' => 1,
        ]);

        return [$host, $room];
    }

    private function payload(Room $room, array $overrides = []): array
    {
        return $overrides + [
            'room_id' => $room->id,
            'check_in' => now()->toDateString(),
            'check_out' => now()->addDays(2)->toDateString(),
            'guests' => 2,
            'first_name' => 'Awa',
            'last_name' => 'Koné',
            'phone' => '0700000000',
            'email' => 'awa.kone@example.test',
            'payment_method' => 'online',
        ];
    }

    public function test_online_walk_in_creates_an_accepted_booking_with_a_payment_link(): void
    {
        Mail::fake();
        [$host, $room] = $this->setUpHost();
        Sanctum::actingAs($host);

        $res = $this->postJson('/api/host/walk-in-bookings', $this->payload($room))->assertCreated();

        $booking = Booking::findOrFail($res->json('data.id'));
        $this->assertSame(BookingStatus::Pending, $booking->status, 'acceptée d’office : pas d’étape de demande');
        $this->assertSame('walk_in', $booking->source);
        $this->assertEquals(50000, $booking->total_price);
        $this->assertTrue($booking->expires_at->between(now()->addMinutes(25), now()->addMinutes(35)));
        $this->assertTrue($booking->user->is_guest);
        $this->assertStringContainsString("/bookings/{$booking->access_token}/payment", $res->json('data.payment_url'));
        $res->assertJsonPath('data.awaiting_payment', true)->assertJsonPath('data.paid', false);
        Mail::assertSent(BookingApprovedPleasePay::class, fn ($m) => $m->hasTo('awa.kone@example.test'));
    }

    public function test_cash_walk_in_is_confirmed_and_paid_immediately(): void
    {
        Mail::fake();
        [$host, $room] = $this->setUpHost();
        Sanctum::actingAs($host);

        $res = $this->postJson('/api/host/walk-in-bookings', $this->payload($room, ['payment_method' => 'cash']))->assertCreated();

        $booking = Booking::findOrFail($res->json('data.id'));
        $this->assertSame(BookingStatus::Confirmed, $booking->status);
        $this->assertSame('paid', $booking->payment_status);
        $this->assertNotEmpty($booking->booking_number);
        $payment = Payment::where('booking_id', $booking->id)->firstOrFail();
        $this->assertSame('completed', $payment->status);
        $this->assertSame('Espèces', $payment->payment_method);
        $this->assertEquals(50000, $payment->amount);
        $res->assertJsonPath('data.paid', true)->assertJsonPath('data.payment_url', null);
    }

    public function test_a_room_already_confirmed_on_those_dates_is_refused(): void
    {
        Mail::fake();
        [$host, $room] = $this->setUpHost();
        Sanctum::actingAs($host);

        $this->postJson('/api/host/walk-in-bookings', $this->payload($room, ['payment_method' => 'cash']))->assertCreated();
        $this->postJson('/api/host/walk-in-bookings', $this->payload($room, ['email' => 'autre@example.test']))->assertStatus(409);
    }

    public function test_a_host_cannot_book_a_room_of_another_establishment(): void
    {
        [, $room] = $this->setUpHost();
        [$otherHost] = $this->setUpHost();
        Sanctum::actingAs($otherHost);

        $this->postJson('/api/host/walk-in-bookings', $this->payload($room))->assertStatus(422)->assertJsonValidationErrors('room_id');
        $this->assertSame(0, Booking::count());
    }

    public function test_too_many_guests_for_the_room_is_refused(): void
    {
        [$host, $room] = $this->setUpHost();
        Sanctum::actingAs($host);

        $this->postJson('/api/host/walk-in-bookings', $this->payload($room, ['guests' => 3]))->assertStatus(422)->assertJsonValidationErrors('guests');
    }

    public function test_a_staff_account_email_cannot_be_used_as_a_client(): void
    {
        [$host, $room] = $this->setUpHost();
        Sanctum::actingAs($host);

        $this->postJson('/api/host/walk-in-bookings', $this->payload($room, ['email' => $host->email]))->assertStatus(422)->assertJsonValidationErrors('email');
    }

    public function test_the_summary_is_only_visible_to_its_establishment(): void
    {
        Mail::fake();
        [$host, $room] = $this->setUpHost();
        [$otherHost] = $this->setUpHost();
        Sanctum::actingAs($host);
        $id = $this->postJson('/api/host/walk-in-bookings', $this->payload($room))->json('data.id');

        $this->getJson("/api/host/walk-in-bookings/{$id}")->assertOk()->assertJsonPath('data.client.name', 'Awa Koné');

        Sanctum::actingAs($otherHost);
        $this->getJson("/api/host/walk-in-bookings/{$id}")->assertNotFound();
    }

    public function test_the_host_pages_render(): void
    {
        Mail::fake();
        [$host, $room] = $this->setUpHost();
        $this->actingAs($host);

        $this->get(route('host.walkin'))->assertOk()->assertSee('Réservation sur place')->assertSee('Chambre standard');

        $this->post(route('host.walkin.store'), $this->payload($room))->assertRedirect();
        $booking = Booking::latest('id')->firstOrFail();

        $this->get(route('host.walkin.show', $booking->id))->assertOk()->assertSee('Le client scanne pour payer')->assertSee('<svg', false);
        $this->getJson(route('host.walkin.status', $booking->id))->assertOk()->assertJson(['paid' => false, 'awaiting_payment' => true]);
    }
}
