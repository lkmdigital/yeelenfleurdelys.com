<?php

namespace App\Http\Controllers\Web\Host;

use App\Support\InternalApi;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Http\Request;

/**
 * Réservation sur place : l'établissement saisit le client présent à la réception, puis lui montre un QR code
 * (lien de paiement) ou enregistre un paiement en espèces. Voir App\Http\Controllers\Host\HostWalkInController.
 */
class WalkInController extends HostController
{
    public function create()
    {
        $rooms = InternalApi::get('accommodations/' . $this->propertyId() . '/rooms/manage')->items();
        $rooms = array_values(array_filter($rooms, fn ($r) => ($r['is_active'] ?? false) && (float) ($r['price_per_night'] ?? 0) > 0));

        return $this->page('walkin.create', ['rooms' => $rooms]);
    }

    public function store(Request $request)
    {
        $res = InternalApi::post('host/walk-in-bookings', $request->only(
            'room_id', 'check_in', 'check_out', 'guests', 'first_name', 'last_name', 'phone', 'email', 'payment_method', 'special_requests'
        ));
        if ($fail = $res->failBack()) {
            return $fail;
        }

        return redirect()->route('host.walkin.show', $res->json('data.id'))->with('success', $res->message());
    }

    public function show(int $id)
    {
        $res = InternalApi::get("host/walk-in-bookings/{$id}");
        abort_unless($res->ok(), 404);
        $b = $res->json('data');

        return $this->page('walkin.show', [
            'b' => $b,
            'qr' => $b['payment_url'] ? $this->qrSvg($b['payment_url']) : null,
        ]);
    }

    /** État léger, interrogé par la page du QR code pour passer à « Payé » sans recharger. */
    public function status(int $id)
    {
        $res = InternalApi::get("host/walk-in-bookings/{$id}");
        abort_unless($res->ok(), 404);

        return response()->json([
            'paid' => (bool) $res->json('data.paid'),
            'awaiting_payment' => (bool) $res->json('data.awaiting_payment'),
        ]);
    }

    private function qrSvg(string $url): string
    {
        $svg = (new Writer(new ImageRenderer(new RendererStyle(280, 1), new SvgImageBackEnd())))->writeString($url);

        // Retire l'en-tête XML pour l'insérer directement dans la page.
        return preg_replace('/^<\?xml[^>]*\?>\s*/', '', $svg);
    }
}
