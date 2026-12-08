@php use App\Support\Fmt; $mLabel = fn ($m) => \Carbon\Carbon::create($m['year'], $m['month'], 1)->locale('fr')->isoFormat('MMM YY'); @endphp
<x-layouts.panel space="admin" title="Comptabilité" heading="Comptabilité">
    <div class="grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-3">
        <x-kpi label="Encaissé ce mois" :value="Fmt::price($stats['monthly_revenue'] ?? 0)" icon="calendar" />
        <x-kpi label="Encaissé aujourd’hui" :value="Fmt::price($stats['daily_revenue'] ?? 0)" icon="clock" />
        <x-kpi label="Total encaissé" :value="Fmt::price($stats['total_revenue'] ?? 0)" icon="wallet" :hint="($stats['total_payments'] ?? 0) . ' paiement(s)'" class="col-span-2 lg:col-span-1" />
    </div>

    <div class="mt-6 grid gap-6 lg:grid-cols-[1fr_340px]">
        <section class="card">
            <h2 class="section-title">Encaissements par mois</h2>
            @if ($monthly)
                <div class="mt-4 h-64"><canvas x-data="chart({ type: 'bar', labels: @js(array_map($mLabel, $monthly)), datasets: [{ label: 'Encaissé (FCFA)', data: @js(array_map(fn ($m) => (float) $m['total'], $monthly)) }] })"></canvas></div>
            @else
                <p class="mt-3 text-sm text-gray-500">Aucun paiement encaissé pour le moment.</p>
            @endif
        </section>
        <section class="card self-start">
            <h2 class="section-title">Par établissement</h2>
            <ul class="mt-3 divide-y divide-gray-200 text-sm dark:divide-gray-800">
                @forelse ($byAccommodation as $a)
                    <li class="flex items-center justify-between gap-3 py-2"><span>{{ $a['name'] }}<span class="block text-xs text-gray-500">{{ $a['payments'] }} paiement(s)</span></span><span class="font-semibold tabular-nums">{{ Fmt::price($a['total']) }}</span></li>
                @empty
                    <li class="py-2 text-gray-500">Aucun encaissement.</li>
                @endforelse
            </ul>
        </section>
    </div>

    <section class="mt-6">
        <h2 class="section-title mb-3">Paiements reçus</h2>
        @if ($payments)
            @include('web.partials._payments-table', ['payments' => $payments, 'showRoute' => 'admin.reservations.show', 'withAccommodation' => true])
            <x-pager :meta="$meta" />
        @else
            <x-empty title="Aucun paiement encaissé" icon="wallet" />
        @endif
    </section>
</x-layouts.panel>
