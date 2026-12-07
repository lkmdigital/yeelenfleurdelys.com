<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\Payment;

/**
 * Règle de solde d'une réservation : elle est soldée quand les paiements encaissés couvrent son prix total (paiement intégral, ou
 * garantie puis solde). Il n'y a pas de réduction pour paiement intégral.
 */
final class PaymentSettlement
{
    /** Écart toléré (arrondis à l'unité de la monnaie). */
    private const TOLERANCE = 1.0;

    /** Vrai si le montant déjà encaissé couvre le prix total de la réservation. */
    public static function fullPaymentCovers(Booking $booking): bool
    {
        $total = (float) $booking->total_price;

        return $total > 0 && (float) $booking->amount_paid >= $total - self::TOLERANCE;
    }

    /**
     * Vrai si les paiements déjà encaissés suffisent à solder la réservation même si son statut
     * n'a pas été mis à jour. Sert de garde-fou aux annulations automatiques : une réservation payée ne doit jamais être annulée « faute de
     * paiement ».
     */
    public static function settledByPayments(Booking $booking): bool
    {
        $paid = (float) Payment::where('booking_id', $booking->id)->where('status', 'completed')->sum('amount');
        if ($paid <= 0) {
            return false;
        }

        $probe = clone $booking;
        $probe->amount_paid = max((float) $booking->amount_paid, min((float) $booking->total_price, $paid));

        return self::fullPaymentCovers($probe);
    }
}
