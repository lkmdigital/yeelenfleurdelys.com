<?php

namespace App\Http\Controllers\Web\Host;

use App\Support\InternalApi;
use Illuminate\Http\Request;

/** Encaissements, statistiques et programme fidélité (en veille). */
class FinanceController extends HostController
{
    public function finances(Request $request)
    {
        $this->property();
        $rev = InternalApi::get('revenue/host', array_filter(['page' => $request->integer('page') ?: null]));

        return $this->page('finances', [
            'denied' => $rev->status() === 403,
            'stats' => $rev->json('statistics', []),
            'monthly' => array_reverse($rev->json('monthly_revenue', [])),
            'payments' => $rev->json('payments.data', []),
            'meta' => $rev->json('payments', []),
        ]);
    }

    public function stats()
    {
        $this->property();
        $res = InternalApi::get('analytics/host');
        return $this->page('stats', ['s' => $res->ok() ? $res->json() : null]);
    }

    public function programme()
    {
        $acc = $this->property();
        $res = InternalApi::get('host/loyalty/stats');
        return $this->page('programme', ['loyalty' => $res->json('data', []), 'acc' => $acc]);
    }

    public function updateProgramme(Request $request)
    {
        $join = $request->boolean('join');
        $res = InternalApi::put('accommodations/' . $this->propertyId(), ['loyalty_program_joined' => $join]);
        return $res->failBack() ?? back()->with('success', $join ? 'Votre établissement participe au programme fidélité.' : 'Votre établissement ne participe plus au programme fidélité.');
    }
}
