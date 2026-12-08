{{-- Liste des paiements reçus (Finances gérant, Comptabilité admin). Cartes en mobile, tableau dès sm. --}}
@php use App\Support\Fmt; @endphp
<div class="card divide-y divide-gray-200 p-0 sm:hidden dark:divide-gray-800">
    @foreach ($payments as $p)
        <div class="flex items-start justify-between gap-3 px-4 py-3 text-sm">
            <div>
                @if ($p['booking'] ?? null)<a class="link font-medium" href="{{ route($showRoute, $p['booking']['id']) }}">{{ $p['booking']['booking_number'] ?? '#' . $p['booking']['id'] }}</a>@else — @endif
                <span class="block text-xs text-gray-500">{{ Fmt::date($p['paid_at'] ?? $p['created_at']) }}@if ($withAccommodation && ($p['booking']['accommodation']['name'] ?? null)) · {{ $p['booking']['accommodation']['name'] }}@endif @if ($p['payment_method'] ?? null)· {{ $p['payment_method'] }}@endif</span>
            </div>
            <span class="font-semibold tabular-nums">{{ Fmt::price($p['amount']) }}</span>
        </div>
    @endforeach
</div>
<div class="table-wrap hidden sm:block">
    <table class="table">
        <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wide text-gray-500 dark:bg-gray-800/50"><tr><th class="px-4 py-3">Réservation</th><th class="px-4 py-3">Date</th>@if ($withAccommodation)<th class="px-4 py-3">Établissement</th>@endif<th class="px-4 py-3">Client</th><th class="px-4 py-3">Moyen</th><th class="px-4 py-3 text-right">Montant</th></tr></thead>
        <tbody class="divide-y divide-gray-200 dark:divide-gray-800">
            @foreach ($payments as $p)
                <tr>
                    <td class="px-4 py-3">@if ($p['booking'] ?? null)<a class="link" href="{{ route($showRoute, $p['booking']['id']) }}">{{ $p['booking']['booking_number'] ?? '#' . $p['booking']['id'] }}</a>@else — @endif</td>
                    <td class="px-4 py-3">{{ Fmt::date($p['paid_at'] ?? $p['created_at']) }}</td>
                    @if ($withAccommodation)<td class="px-4 py-3">{{ $p['booking']['accommodation']['name'] ?? '—' }}</td>@endif
                    <td class="px-4 py-3">{{ $p['user']['name'] ?? '—' }}</td>
                    <td class="px-4 py-3">{{ $p['payment_method'] ?? '—' }}</td>
                    <td class="px-4 py-3 text-right font-semibold tabular-nums">{{ Fmt::price($p['amount']) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
