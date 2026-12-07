@php use App\Support\Fmt; $mLabel = fn ($m) => \Carbon\Carbon::create($m['year'], $m['month'], 1)->locale('fr')->isoFormat('MMM YY'); @endphp
<x-layouts.panel space="host" title="Finances" heading="Finances">
    @if ($denied)
        <x-empty title="Accès réservé" icon="wallet">Votre compte n’a pas accès aux finances de l’établissement.</x-empty>
    @else
        <div class="grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-3">
            <x-kpi label="Encaissé ce mois" :value="Fmt::price($stats['monthly_revenue'] ?? 0)" icon="calendar" />
            <x-kpi label="Encaissé aujourd’hui" :value="Fmt::price($stats['daily_revenue'] ?? 0)" icon="clock" />
            <x-kpi label="Total encaissé" :value="Fmt::price($stats['total_revenue'] ?? 0)" icon="wallet" :hint="($stats['total_payments'] ?? 0) . ' paiement(s)'" class="col-span-2 lg:col-span-1" />
        </div>

        <section class="card mt-6">
            <h2 class="section-title">Encaissements par mois</h2>
            @if ($monthly)
                <div class="mt-4 h-64"><canvas x-data="chart({ type: 'bar', labels: @js(array_map($mLabel, $monthly)), datasets: [{ label: 'Encaissé (FCFA)', data: @js(array_map(fn ($m) => (float) $m['total'], $monthly)) }] })"></canvas></div>
            @else
                <p class="mt-3 text-sm text-gray-500">Aucun paiement encaissé pour le moment.</p>
            @endif
        </section>

        <section class="mt-6">
            <h2 class="section-title mb-3">Paiements reçus</h2>
            @if ($payments)
                @include('web.partials._payments-table', ['payments' => $payments, 'showRoute' => 'host.bookings.show', 'withAccommodation' => false])
                <x-pager :meta="$meta" />
            @else
                <x-empty title="Aucun paiement encaissé" icon="wallet" />
            @endif
        </section>
    @endif
</x-layouts.panel>
