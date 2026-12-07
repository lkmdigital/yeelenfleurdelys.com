<?php

namespace App\Services;

use App\Models\Accommodation;
use App\Models\Room;
use Carbon\Carbon;

/**
 * Devis d'un séjour : prix effectif par nuit, total, remise long séjour et options de
 * paiement (paiement intégral / garantie de réservation).
 *
 * Source unique du calcul, partagée par l'aperçu de prix de la fiche et du récapitulatif
 * (AccommodationController::pricePreview) et par l'assistant IA voyageur : ils annoncent
 * ainsi exactement les mêmes montants que la page de paiement.
 */
class StayQuoteService
{
    /**
     * @param int|null $roomId chambre choisie ; sans chambre, le tarif de base de l'établissement s'applique
     * @param int $extraBreakfastQuantity petits-déjeuners supplémentaires (entrent dans le total payé)
     */
    public static function quote(
        Accommodation $accommodation,
        ?int $roomId,
        string $checkIn,
        string $checkOut,
        int $roomsQuantity = 1,
        int $extraBreakfastQuantity = 0
    ): array {
        $roomsQuantity = max(1, $roomsQuantity);

        $nights = Carbon::parse($checkIn)->diffInDays(Carbon::parse($checkOut));
        $cancellationHours = $accommodation->cancellation_policy_hours ?? 48;

        $basePricePerNight = $accommodation->price_per_night;
        $room = null;

        if ($roomId) {
            $room = Room::where('accommodation_id', $accommodation->id)->where('is_active', true)->find($roomId);
            if ($room) {
                // Tarification par période : prix moyen par nuit selon les périodes
                // tarifaires programmées par l'hôte (sinon tarif de base)
                $basePricePerNight = RoomPricingService::getAverageBasePricePerNight(
                    $room,
                    $checkIn,
                    $checkOut
                );
            }
        }

        $effectivePricePerNight = RoomPricingService::getEffectivePricePerNight(
            (float) $basePricePerNight,
            (int) $cancellationHours,
            $nights,
            $accommodation,
            $checkIn
        );

        $total = round($effectivePricePerNight * $nights * $roomsQuantity, 2);
        // Même total que celui que BookingController enregistrera (petits-déjeuners compris)
        $extraBreakfastTotal = 0.0;
        if ($extraBreakfastQuantity > 0 && (float) $accommodation->breakfast_price > 0) {
            $extraBreakfastTotal = $extraBreakfastQuantity * (float) $accommodation->breakfast_price;
        }
        $paymentOptions = PaymentOptionsService::previewPaymentOptions(
            $total + $extraBreakfastTotal, $checkIn, $checkOut, (int) $cancellationHours, $accommodation
        );

        return [
            'base_price_per_night' => (float) $basePricePerNight,
            'effective_price_per_night' => $effectivePricePerNight,
            'nights' => $nights,
            'total' => $total,
            'extra_breakfast_total' => $extraBreakfastTotal,
            'rate_type' => 'base',
            'cancellation_policy_hours' => $cancellationHours,
            'payment_options' => $paymentOptions,
        ];
    }
}
