<?php

namespace App\Http\Controllers\Host;

use App\Enums\BookingStatus;
use App\Exceptions\RoomNotAvailableException;
use App\Http\Controllers\Controller;
use App\Http\Controllers\PaymentController;
use App\Mail\BookingApprovedPleasePay;
use App\Models\Booking;
use App\Models\NotificationLog;
use App\Models\Payment;
use App\Models\Room;
use App\Models\User;
use App\Services\BookingService;
use App\Services\StayQuoteService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/**
 * Réservation sur place : un client déjà à la réception. L'établissement saisit ses coordonnées, la chambre et
 * les dates, puis :
 *  - « online » : la réservation est créée déjà acceptée (pas d'étape de demande) avec un lien de paiement
 *    (affiché en QR code à la réception et envoyé par e-mail). Le client paie sur son téléphone ; le paiement
 *    confirme la réservation. Sans paiement dans le délai, la réservation expire et la chambre reste libre.
 *  - « cash » : le client règle en espèces à la réception ; le paiement est enregistré et la réservation
 *    confirmée immédiatement.
 * Objectif : que toutes les réservations passent par l'application.
 */
class HostWalkInController extends Controller
{
    /** Délai laissé au client pour payer par le lien (la tâche bookings:cancel-expired passe toutes les 15 min). */
    public const PAYMENT_WINDOW_MINUTES = 30;

    public const METHODS = ['online', 'cash'];

    public function __construct(private BookingService $bookingService) {}

    public function store(Request $request)
    {
        $hostId = $request->user()->hostScopeId();

        $data = $request->validate([
            'room_id' => 'required|integer',
            'check_in' => 'required|date|after_or_equal:today',
            'check_out' => 'required|date|after:check_in',
            'guests' => 'required|integer|min:1|max:50',
            'first_name' => 'required|string|max:120',
            'last_name' => 'required|string|max:120',
            'phone' => ['required', 'string', 'max:20', 'regex:/^[\+]?[0-9\s\-\(\)]{6,20}$/'],
            'email' => 'required|email|max:255',
            'payment_method' => 'required|in:' . implode(',', self::METHODS),
            'special_requests' => 'nullable|string|max:1000',
        ], [
            'check_in.after_or_equal' => "La date d'arrivée ne peut pas être passée.",
            'check_out.after' => "La date de départ doit être après la date d'arrivée.",
            'phone.regex' => 'Le numéro de téléphone ne doit contenir que des chiffres.',
        ]);

        $room = Room::with('accommodation')->where('is_active', true)->find($data['room_id']);
        if (!$room || (int) $room->accommodation?->host_id !== $hostId) {
            return response()->json(['message' => "Cette chambre n'existe pas dans votre établissement ou n'est pas active.", 'errors' => ['room_id' => ['Chambre introuvable.']]], 422);
        }
        if ($room->capacity && $data['guests'] > (int) $room->capacity) {
            return response()->json(['message' => "Cette chambre accueille {$room->capacity} personne(s) au maximum.", 'errors' => ['guests' => ["{$room->capacity} personne(s) au maximum pour cette chambre."]]], 422);
        }

        $email = Str::lower(trim($data['email']));
        $existing = User::where('email', $email)->first();
        if ($existing && $existing->role !== 'user') {
            return response()->json(['message' => "Cette adresse e-mail appartient à un compte de l'équipe, pas à un client.", 'errors' => ['email' => ['Adresse réservée à un compte de l’équipe.']]], 422);
        }

        $accommodation = $room->accommodation;
        $quote = StayQuoteService::quote($accommodation, $room->id, $data['check_in'], $data['check_out']);
        $total = (float) $quote['total'];
        if ($total <= 0) {
            return response()->json(['message' => "Le tarif de cette chambre n'est pas renseigné : complétez-le dans « Chambres et tarifs »."], 422);
        }

        $name = trim(strip_tags($data['first_name']) . ' ' . strip_tags($data['last_name']));
        $cash = $data['payment_method'] === 'cash';

        try {
            $booking = DB::transaction(function () use ($data, $room, $accommodation, $existing, $email, $name, $total, $quote, $request) {
                Room::lockForUpdate()->findOrFail($room->id);
                $this->bookingService->assertAvailable($room->id, Carbon::parse($data['check_in']), Carbon::parse($data['check_out']));

                $user = $existing ?? User::create([
                    'name' => $name,
                    'first_name' => strip_tags($data['first_name']),
                    'last_name' => strip_tags($data['last_name']),
                    'email' => $email,
                    'password' => Hash::make(Str::random(32)),
                    'phone' => $data['phone'],
                    'role' => 'user',
                    'status' => 'active',
                    'is_guest' => true, // le client pourra activer son compte plus tard
                ]);

                $booking = Booking::create([
                    'user_id' => $user->id,
                    'accommodation_id' => $accommodation->id,
                    'room_id' => $room->id,
                    'rooms_quantity' => 1,
                    'check_in' => $data['check_in'],
                    'check_out' => $data['check_out'],
                    'guests' => $data['guests'],
                    'total_price' => $total,
                    'base_price' => $total,
                    'deposit_amount' => 0,
                    'amount_paid' => 0,
                    'status' => BookingStatus::Pending->value,
                    'source' => 'walk_in',
                    'payment_status' => 'pending',
                    'is_non_refundable' => false,
                    'cancellation_policy_hours_snapshot' => (int) ($quote['cancellation_policy_hours'] ?? 48),
                    'special_requests' => $data['special_requests'] ?? null,
                    'booked_for_third_party' => false,
                    'traveler_name' => $name,
                    'traveler_phone' => $data['phone'],
                    'traveler_type' => 'individual',
                    'expires_at' => now()->addMinutes(self::PAYMENT_WINDOW_MINUTES),
                ]);

                $this->bookingService->logHistory(
                    $booking, BookingStatus::Pending, BookingStatus::Pending, 'walk_in_created', $request->user()->id,
                    'Réservation sur place saisie par l’établissement',
                    ['payment_method' => $data['payment_method']]
                );

                return $booking;
            });
        } catch (RoomNotAvailableException $e) {
            return response()->json(['message' => 'Cette chambre est déjà réservée sur ces dates.', 'errors' => ['room_id' => ['Chambre non disponible sur ces dates.']]], 409);
        }

        if ($cash) {
            $this->recordCashPayment($booking, $request->user());
        } else {
            $this->sendPaymentLink($booking);
        }

        return response()->json(['message' => $cash ? 'Réservation confirmée, paiement en espèces enregistré.' : 'Réservation créée : le client peut payer avec le lien.', 'data' => $this->summary($booking->fresh())], 201);
    }

    public function show(Request $request, int $id)
    {
        $booking = Booking::with(['room:id,name', 'accommodation:id,name,host_id', 'user:id,name,email,phone'])->find($id);
        if (!$booking || (int) $booking->accommodation?->host_id !== $request->user()->hostScopeId() || $booking->source !== 'walk_in') {
            return response()->json(['message' => 'Réservation introuvable.'], 404);
        }

        return response()->json(['data' => $this->summary($booking)]);
    }

    /** Espèces : le paiement passe par le même chemin qu'une confirmation de paiement (reçu, e-mails, blocage des dates). */
    private function recordCashPayment(Booking $booking, User $staff): void
    {
        $payment = Payment::create([
            'booking_id' => $booking->id,
            'user_id' => $booking->user_id,
            'amount' => $booking->total_price,
            'status' => 'pending',
            'purpose' => 'full',
            'payment_method' => 'Espèces',
            'payment_reference' => 'ESP-' . $booking->id . '-' . now()->format('YmdHis'),
            'payment_data' => ['walk_in' => true, 'recorded_by' => $staff->id],
        ]);

        app(PaymentController::class)->confirmPaymentSuccess(
            $payment->id,
            'ESPECES-' . $booking->id,
            null,
            ['source' => 'walk_in_cash', 'staff_id' => $staff->id, 'confirmed_at' => now()->toIso8601String()],
            'walk_in_cash'
        );
    }

    private function sendPaymentLink(Booking $booking): void
    {
        $booking->load(['user', 'accommodation', 'room']);
        if (!$booking->user?->email) {
            return;
        }
        try {
            Mail::to($booking->user->email)->send(new BookingApprovedPleasePay($booking));
            NotificationLog::record($booking->id, 'walk_in_payment_link', 'email', 'traveler', $booking->user->email, true);
        } catch (\Throwable $e) {
            Log::error('Walk-in payment link email failed', ['booking_id' => $booking->id, 'error' => $e->getMessage()]);
            NotificationLog::record($booking->id, 'walk_in_payment_link', 'email', 'traveler', $booking->user->email, false, $e->getMessage());
        }
    }

    private function summary(Booking $booking): array
    {
        $booking->loadMissing(['room:id,name', 'user:id,name,email,phone']);
        $status = $booking->status instanceof BookingStatus ? $booking->status : BookingStatus::from($booking->status);
        $awaitingPayment = $status === BookingStatus::Pending && $booking->payment_status !== 'paid'
            && (!$booking->expires_at || $booking->expires_at->isFuture());

        return [
            'id' => $booking->id,
            'booking_number' => $booking->booking_number,
            'status' => $status->value,
            'status_label' => $status->label(),
            'payment_status' => $booking->payment_status,
            'paid' => $booking->payment_status === 'paid',
            'awaiting_payment' => $awaitingPayment,
            'expires_at' => $booking->expires_at?->toIso8601String(),
            'client' => ['name' => $booking->traveler_name ?: $booking->user?->name, 'phone' => $booking->traveler_phone ?: $booking->user?->phone, 'email' => $booking->user?->email],
            'room' => $booking->room?->name,
            'check_in' => $booking->check_in?->toDateString(),
            'check_out' => $booking->check_out?->toDateString(),
            'nights' => $booking->check_in && $booking->check_out ? $booking->check_in->diffInDays($booking->check_out) : null,
            'guests' => $booking->guests,
            'total' => (float) $booking->total_price,
            'amount_paid' => (float) $booking->amount_paid,
            'payment_url' => $awaitingPayment ? route('bookings.payment', $booking->access_token) : null,
        ];
    }
}
