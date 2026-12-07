<?php

namespace App\Http\Controllers\Web\Admin;

use App\Support\InternalApi;
use Illuminate\Http\Request;

/** Comptabilité (encaissements par établissement) et paiements des clients. */
class FinanceController extends AdminController
{
    public function accounting(Request $request)
    {
        $rev = InternalApi::get('revenue/admin', $this->only(['page' => $request->integer('page') ?: null]));

        return view('web.admin.accounting', [
            'stats' => $rev->json('statistics', []),
            'monthly' => array_reverse($rev->json('monthly_revenue', [])),
            'byAccommodation' => $rev->json('by_accommodation', []),
            'payments' => $rev->json('payments.data', []),
            'meta' => $rev->json('payments', []),
        ]);
    }

    public function payments(Request $request)
    {
        $status = in_array($request->query('status'), ['completed', 'failed'], true) ? $request->query('status') : null;
        $res = InternalApi::get('admin/payments', $this->only(['status' => $status, 'page' => $request->integer('page') ?: null, 'per_page' => 20]));
        $stuck = InternalApi::get('admin/payments/stuck');

        return view('web.admin.payments', [
            'payments' => $res->json('data', []),
            'meta' => $this->meta($res),
            'summary' => $res->json('summary', []),
            'stuck' => $stuck->json('data', $stuck->items()),
            'status' => $status,
        ]);
    }

    public function paymentAct(Request $request, int $id, string $action)
    {
        if ($action === 'confirm') {
            $request->validate(['transaction_id' => 'required|string|max:255', 'note' => 'nullable|string|max:1000'], ['transaction_id.required' => 'Indiquez la référence de la transaction vue chez le prestataire de paiement.']);
            $res = InternalApi::post("admin/payments/{$id}/confirm-manually", $request->only('transaction_id', 'note'));
        } else {
            $res = InternalApi::post("admin/payments/{$id}/reconcile");
        }
        return $res->failBack() ?? back()->with('success', $res->message('Paiement mis à jour.'));
    }
}
