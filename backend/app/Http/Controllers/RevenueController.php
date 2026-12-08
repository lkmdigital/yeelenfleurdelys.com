<?php

namespace App\Http\Controllers;

use App\Models\Payment;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Encaissements : les paiements réussis des clients, par établissement et par mois.
 * Les quatre établissements appartiennent au même propriétaire : pas de commission ni de
 * reversement (ces mécanismes de place de marché, hérités de BoSéjour, ont été retirés).
 */
class RevenueController extends Controller
{
    public function adminRevenue(Request $request)
    {
        if (!$request->user()->isAdmin()) {
            return response()->json(['message' => 'Forbidden'], 403);
        }

        return response()->json($this->report($request, $this->completed()));
    }

    public function hostRevenue(Request $request)
    {
        if (!$request->user()->isHost()) {
            return response()->json(['message' => 'Forbidden'], 403);
        }

        $hostId = $request->user()->hostScopeId();
        $scope = fn () => $this->completed()->whereHas('booking.accommodation', fn ($q) => $q->where('host_id', $hostId));

        return response()->json($this->report($request, $scope()));
    }

    /** Export CSV des encaissements (compatible Excel). */
    public function exportPaymentsCsv(Request $request): StreamedResponse
    {
        abort_unless($request->user()->isAdmin(), 403);

        $payments = $this->inPeriod($request, $this->completed())->with(['booking.accommodation', 'user'])->orderByDesc('paid_at')->get();

        return response()->streamDownload(function () use ($payments) {
            $out = fopen('php://output', 'w');
            fwrite($out, chr(0xEF) . chr(0xBB) . chr(0xBF));
            fputcsv($out, ['Date', 'Réservation', 'Établissement', 'Client', 'Montant (FCFA)', 'Moyen de paiement', 'Référence']);
            foreach ($payments as $p) {
                fputcsv($out, [
                    optional($p->paid_at ?? $p->created_at)->format('Y-m-d H:i'),
                    $p->booking->booking_number ?? '',
                    $p->booking->accommodation->name ?? '',
                    $p->user->name ?? '',
                    $p->amount,
                    $p->payment_method,
                    $p->transaction_id ?? $p->payment_reference,
                ]);
            }
            fclose($out);
        }, 'encaissements-' . now()->format('Y-m-d') . '.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function completed(): Builder
    {
        return Payment::query()->where('payments.status', 'completed');
    }

    private function inPeriod(Request $request, Builder $q): Builder
    {
        $date = DB::raw('COALESCE(payments.paid_at, payments.created_at)');
        if ($request->filled('from_date')) {
            $q->whereDate($date, '>=', $request->from_date);
        }
        if ($request->filled('to_date')) {
            $q->whereDate($date, '<=', $request->to_date);
        }

        return $q;
    }

    private function report(Request $request, Builder $base): array
    {
        $ref = $request->filled('to_date') ? Carbon::parse($request->to_date) : Carbon::now();
        $date = 'COALESCE(payments.paid_at, payments.created_at)';
        $period = $this->inPeriod($request, clone $base);

        $monthly = (clone $period)
            ->selectRaw("YEAR($date) as year, MONTH($date) as month, SUM(payments.amount) as total, COUNT(*) as payments")
            ->groupBy('year', 'month')->orderByDesc('year')->orderByDesc('month')->limit(12)->get();

        $byAccommodation = (clone $period)
            ->join('bookings', 'bookings.id', '=', 'payments.booking_id')
            ->join('accommodations', 'accommodations.id', '=', 'bookings.accommodation_id')
            ->selectRaw('accommodations.id, accommodations.name, SUM(payments.amount) as total, COUNT(*) as payments')
            ->groupBy('accommodations.id', 'accommodations.name')->orderByDesc('total')->get();

        return [
            'statistics' => [
                'total_revenue' => (float) (clone $period)->sum('payments.amount'),
                'total_payments' => (clone $period)->count(),
                'monthly_revenue' => (float) (clone $base)->whereYear(DB::raw($date), $ref->year)->whereMonth(DB::raw($date), $ref->month)->sum('payments.amount'),
                'daily_revenue' => (float) (clone $base)->whereDate(DB::raw($date), $ref->toDateString())->sum('payments.amount'),
            ],
            'monthly_revenue' => $monthly,
            'by_accommodation' => $byAccommodation,
            'payments' => (clone $period)->with(['booking:id,booking_number,accommodation_id', 'booking.accommodation:id,name', 'user:id,name'])
                ->orderByDesc(DB::raw($date))->paginate(20),
        ];
    }
}
