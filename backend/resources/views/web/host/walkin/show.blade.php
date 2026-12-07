@php use App\Support\Fmt; @endphp
<x-layouts.panel space="host" title="Réservation sur place" heading="Réservation sur place">
    <div class="mx-auto max-w-md space-y-5"
         x-data="{ paid: @js((bool) $b['paid']), open: @js((bool) $b['awaiting_payment']) }"
         @if ($b['awaiting_payment']) x-init="const t = setInterval(async () => { try { const r = await fetch('{{ route('host.walkin.status', $b['id']) }}', { headers: { Accept: 'application/json' } }); const s = await r.json(); if (s.paid || !s.awaiting_payment) { clearInterval(t); window.location.reload(); } } catch (e) {} }, 5000)" @endif>

        @if ($b['paid'])
            <section class="card text-center">
                <x-icon name="check-circle" class="mx-auto h-12 w-12 text-green-600" />
                <h2 class="mt-2 text-lg font-semibold">Réservation payée et confirmée</h2>
                <p class="mt-1 text-sm text-gray-600 dark:text-gray-400">Le reçu a été envoyé à {{ $b['client']['email'] }}.</p>
                @if ($b['booking_number'])<p class="mt-2 text-sm">N° de réservation : <strong>{{ $b['booking_number'] }}</strong></p>@endif
            </section>
        @elseif ($b['awaiting_payment'])
            <section class="card text-center">
                <h2 class="section-title">Le client scanne pour payer</h2>
                <p class="mt-1 text-sm text-gray-600 dark:text-gray-400">{{ Fmt::price($b['total']) }} · lien valable jusqu’à {{ \Carbon\Carbon::parse($b['expires_at'])->setTimezone('Africa/Abidjan')->format('H:i') }}</p>
                <div class="mx-auto mt-4 w-64 max-w-full rounded-lg bg-white p-3 [&>svg]:h-auto [&>svg]:w-full" role="img" aria-label="QR code du lien de paiement">{!! $qr !!}</div>
                <p class="mt-3 text-xs text-gray-500">Le lien a aussi été envoyé par e-mail à {{ $b['client']['email'] }}. Cette page passe à « Payé » toute seule.</p>
                <div class="mt-4 flex flex-col gap-2 sm:flex-row sm:justify-center" x-data="{ copied: false }">
                    <button type="button" class="btn-secondary" @click="navigator.clipboard.writeText(@js($b['payment_url'])); copied = true; setTimeout(() => copied = false, 2000)"><x-icon name="copy" /> <span x-text="copied ? 'Lien copié' : 'Copier le lien'"></span></button>
                    <a class="btn-ghost" href="{{ $b['payment_url'] }}" target="_blank" rel="noopener"><x-icon name="external-link" /> Ouvrir la page de paiement</a>
                </div>
            </section>
        @else
            <section class="card text-center">
                <x-icon name="x-circle" class="mx-auto h-12 w-12 text-gray-400" />
                <h2 class="mt-2 text-lg font-semibold">Lien de paiement expiré</h2>
                <p class="mt-1 text-sm text-gray-600 dark:text-gray-400">La réservation n’a pas été payée à temps ({{ $b['status_label'] }}). Créez-en une nouvelle si le client souhaite toujours séjourner.</p>
            </section>
        @endif

        <section class="card">
            <h2 class="section-title">Récapitulatif</h2>
            <dl class="mt-3 space-y-2 text-sm">
                <div class="flex justify-between gap-3"><dt class="text-gray-500">Client</dt><dd class="text-right font-medium">{{ $b['client']['name'] }}<span class="block text-xs font-normal text-gray-500">{{ $b['client']['phone'] }}</span></dd></div>
                <div class="flex justify-between gap-3"><dt class="text-gray-500">Chambre</dt><dd class="text-right font-medium">{{ $b['room'] }}</dd></div>
                <div class="flex justify-between gap-3"><dt class="text-gray-500">Dates</dt><dd class="text-right font-medium">{{ Fmt::date($b['check_in']) }} → {{ Fmt::date($b['check_out']) }}<span class="block text-xs font-normal text-gray-500">{{ $b['nights'] }} nuit(s) · {{ $b['guests'] }} pers.</span></dd></div>
                <div class="flex justify-between gap-3 border-t border-gray-200 pt-2 dark:border-gray-800"><dt class="font-semibold">Total</dt><dd class="font-semibold tabular-nums">{{ Fmt::price($b['total']) }}</dd></div>
            </dl>
        </section>

        <div class="flex flex-col gap-2 sm:flex-row">
            <a href="{{ route('host.walkin') }}" class="btn-primary"><x-icon name="plus" /> Nouvelle réservation sur place</a>
            <a href="{{ route('host.bookings.show', $b['id']) }}" class="btn-secondary">Voir la réservation</a>
        </div>
    </div>
</x-layouts.panel>
