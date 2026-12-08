<?php

namespace App\Http\Controllers\Host;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use Illuminate\Http\Request;

class HostCheckInController extends Controller
{
    /**
     * Marquer l'arrivée d'un client (début du séjour) via le code réservation.
     */
    public function store(Request $request)
    {
        $request->validate([
            'confirmation_code' => 'required|string|size:8',
        ]);

        $code = strtoupper(trim($request->confirmation_code));
        $hostId = $request->user()->hostScopeId();

        $booking = Booking::with(['accommodation', 'user'])
            ->where('confirmation_code', $code)
            ->whereHas('accommodation', fn ($q) => $q->where('host_id', $hostId))
            ->where('status', 'confirmed')
            ->whereNull('checked_in_at')
            ->first();

        if (!$booking) {
            return response()->json([
                'message' => 'Code invalide, réservation introuvable ou déjà enregistrée.',
            ], 404);
        }

        $booking->checked_in_at = now();
        $booking->save();

        return response()->json([
            'message' => 'Arrivée enregistrée. Début du séjour marqué.',
            'booking' => $booking->load(['accommodation:id,name', 'room:id,name']),
        ]);
    }
}
