<?php

namespace App\Services;

use App\Models\Room;
use Carbon\Carbon;

/**
 * Tarifs des chambres : le tarif de base, éventuellement remplacé par une période tarifaire ou un prix du jour.
 *
 * Les plans tarifaires hérités de BoSéjour (remise long séjour, remise non remboursable, majoration « tarif
 * modifiable ») ont été retirés en décembre 2026 : le prix affiché est le prix payé.
 */
class RoomPricingService
{
    /** Prix par nuit facturé (signature conservée pour les appelants). */
    public static function getEffectivePricePerNight(float $basePrice, int $cancellationPolicyHours = 0, int $nights = 1, mixed $accommodation = null, ?string $checkIn = null): float
    {
        return round($basePrice, 2);
    }

    /** Prix par nuit affiché (fiche, cartes, liste des chambres) : identique au prix facturé. */
    public static function getDisplayPricePerNight(float $basePrice, mixed $accommodation = null): float
    {
        return round($basePrice, 2);
    }

    /**
     * Prix de base par nuit pour chaque date d'un séjour (tarification par période).
     * Priorité pour chaque nuit :
     *   1. price_override du jour (room_availabilities)
     *   2. période tarifaire active couvrant la date (room_price_periods)
     *   3. tarif de base de la chambre (price_per_night)
     *
     * @param Room $room
     * @param string $checkIn Date d'arrivée (Y-m-d), incluse
     * @param string $checkOut Date de départ (Y-m-d), exclue
     * @return array<string, float> prix par date (clé Y-m-d)
     */
    public static function getNightlyBasePrices(Room $room, string $checkIn, string $checkOut): array
    {
        $start = Carbon::parse($checkIn)->startOfDay();
        $end = Carbon::parse($checkOut)->startOfDay();

        if ($end->lte($start)) {
            return [];
        }

        $periods = $room->pricePeriods()
            ->where('is_active', true)
            ->where('start_date', '<', $end->toDateString())
            ->where('end_date', '>=', $start->toDateString())
            ->orderBy('start_date')
            ->get();

        $overrides = $room->availabilities()
            ->whereNotNull('price_override')
            ->where('date', '>=', $start->toDateString())
            ->where('date', '<', $end->toDateString())
            ->get()
            ->mapWithKeys(fn ($a) => [$a->date->toDateString() => (float) $a->price_override]);

        $prices = [];
        $cursor = $start->copy();
        while ($cursor->lt($end)) {
            $dateStr = $cursor->toDateString();

            if (isset($overrides[$dateStr])) {
                $prices[$dateStr] = $overrides[$dateStr];
            } else {
                $period = $periods->first(fn ($p) => $p->coversDate($dateStr));
                $prices[$dateStr] = $period
                    ? (float) $period->price_per_night
                    : (float) $room->price_per_night;
            }

            $cursor->addDay();
        }

        return $prices;
    }

    /**
     * Prix de base moyen par nuit sur un séjour, en tenant compte des périodes
     * tarifaires. Ce prix moyen remplace price_per_night comme base de calcul :
     * moyenne × nuits = somme exacte des tarifs nuit par nuit.
     */
    public static function getAverageBasePricePerNight(Room $room, string $checkIn, string $checkOut): float
    {
        $prices = self::getNightlyBasePrices($room, $checkIn, $checkOut);

        if (empty($prices)) {
            return (float) $room->price_per_night;
        }

        return round(array_sum($prices) / count($prices), 2);
    }
}
