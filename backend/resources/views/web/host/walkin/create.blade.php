@php use App\Support\Fmt; $today = now()->toDateString(); $tomorrow = now()->addDay()->toDateString(); @endphp
<x-layouts.panel space="host" title="Réservation sur place" heading="Réservation sur place">
    <p class="mb-4 max-w-2xl text-sm text-gray-600 dark:text-gray-400">Pour un client déjà à la réception : saisissez sa réservation ici, puis montrez-lui le QR code pour qu’il paie sur son téléphone, ou enregistrez son paiement en espèces. Toutes les réservations restent ainsi dans l’application.</p>

    @if (!$rooms)
        <x-empty title="Aucune chambre réservable" icon="bed-double">Activez au moins une chambre avec un tarif dans <a class="link" href="{{ route('host.rooms') }}">Chambres et tarifs</a>.</x-empty>
    @else
        <form method="POST" action="{{ route('host.walkin.store') }}" class="max-w-2xl space-y-5" x-data="{ method: '{{ old('payment_method', 'online') }}' }">
            @csrf
            <section class="card space-y-4">
                <h2 class="section-title">Séjour</h2>
                <x-select name="room_id" label="Chambre" required :options="collect($rooms)->mapWithKeys(fn ($r) => [$r['id'] => $r['name'] . ' · ' . Fmt::price($r['price_per_night']) . ' / nuit · ' . ($r['capacity'] ?? '?') . ' pers.'])->all()" />
                <div class="grid grid-cols-2 gap-3">
                    <x-input name="check_in" type="date" label="Arrivée" :value="$today" min="{{ $today }}" required />
                    <x-input name="check_out" type="date" label="Départ" :value="$tomorrow" min="{{ $tomorrow }}" required />
                </div>
                <x-input name="guests" type="number" label="Nombre de personnes" value="1" min="1" max="50" required inputmode="numeric" />
            </section>

            <section class="card space-y-4">
                <h2 class="section-title">Client</h2>
                <div class="grid grid-cols-2 gap-3">
                    <x-input name="first_name" label="Prénom" autocomplete="off" required />
                    <x-input name="last_name" label="Nom" autocomplete="off" required />
                </div>
                <x-input name="phone" type="tel" label="Téléphone" placeholder="07 00 00 00 00" autocomplete="off" required />
                <x-input name="email" type="email" label="Adresse e-mail" hint="Le client y reçoit le lien de paiement et son reçu." autocomplete="off" required />
                <x-textarea name="special_requests" label="Remarque (facultatif)" rows="2" maxlength="1000" />
            </section>

            <section class="card space-y-3">
                <h2 class="section-title">Paiement</h2>
                <label class="flex cursor-pointer items-start gap-3 rounded-lg border p-3" :class="method === 'online' ? 'border-primary bg-primary/5' : 'border-gray-200 dark:border-gray-700'">
                    <input type="radio" name="payment_method" value="online" x-model="method" class="mt-1 h-4 w-4 accent-[rgb(var(--brand))]">
                    <span><span class="font-medium">Lien de paiement (QR code)</span><span class="block text-sm text-gray-600 dark:text-gray-400">Le client scanne et paie sur son téléphone (Mobile Money ou carte). La réservation est confirmée dès le paiement ; sans paiement sous 30 min, elle expire.</span></span>
                </label>
                <label class="flex cursor-pointer items-start gap-3 rounded-lg border p-3" :class="method === 'cash' ? 'border-primary bg-primary/5' : 'border-gray-200 dark:border-gray-700'">
                    <input type="radio" name="payment_method" value="cash" x-model="method" class="mt-1 h-4 w-4 accent-[rgb(var(--brand))]">
                    <span><span class="font-medium">Espèces à la réception</span><span class="block text-sm text-gray-600 dark:text-gray-400">À choisir seulement une fois l’argent encaissé : la réservation est confirmée et le reçu envoyé au client.</span></span>
                </label>
                @error('payment_method')<p class="field-error">{{ $message }}</p>@enderror
            </section>

            <button class="btn-primary w-full sm:w-auto" type="submit">
                <span x-show="method === 'online'">Créer la réservation et afficher le QR code</span>
                <span x-show="method === 'cash'" x-cloak>Confirmer la réservation payée en espèces</span>
            </button>
        </form>
    @endif
</x-layouts.panel>
