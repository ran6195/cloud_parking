@php
    use App\Support\SiteText;

    $when = fn (?string $iso) => $iso ? \Illuminate\Support\Carbon::parse($iso)->setTimezone('Europe/Rome')->locale('it')->isoFormat('dddd D MMMM YYYY, HH:mm') : '';
    $reasons = [
        'cancellation_window_closed' => 'Il termine per annullare gratuitamente è passato.',
        'already_cancelled' => 'Questa prenotazione è già stata annullata.',
        'not_cancellable_status' => 'Questa prenotazione non si può più annullare.',
    ];
@endphp
<div class="rounded-modulo bg-carta p-6 text-testo shadow-modulo sm:p-8" aria-live="polite">
    @if($unavailable)
        <p class="text-lg">Il servizio non è raggiungibile in questo momento. Riprova più tardi
            @if($general->phone) oppure chiamaci al <a class="font-bold underline" href="{{ SiteText::telHref($general->phone) }}">{{ $general->phone }}</a>@endif.</p>

    @elseif($notFound)
        <p class="text-lg">Il link non è valido. Controlla di aver aperto quello dell'email di conferma
            @if($general->phone) oppure chiamaci al <a class="font-bold underline" href="{{ SiteText::telHref($general->phone) }}">{{ $general->phone }}</a>@endif.</p>

    @elseif($result)
        <h2 class="font-display text-2xl font-extrabold">Prenotazione annullata</h2>
        <p class="mt-2">La prenotazione n. {{ $result['number'] }} è stata annullata. Ti abbiamo mandato la conferma per email.</p>
        @if(! empty($result['refund']))
            <p class="mt-3">
                @if($result['refund']['status'] === 'refunded')
                    Ti abbiamo rimborsato {{ SiteText::euro($result['refund']['amount']['amount_cents'] / 100) }} sul conto PayPal usato per pagare.
                @else
                    Riceverai il rimborso di {{ SiteText::euro($result['refund']['amount']['amount_cents'] / 100) }} nei prossimi giorni.
                @endif
            </p>
        @endif

    @elseif($preview)
        <p class="text-testo-soft">Prenotazione n. <strong class="text-testo">{{ $preview['reservation']['number'] }}</strong> · targa {{ $preview['reservation']['plate'] }}</p>
        <p class="mt-1">Dal {{ $when($preview['reservation']['start']) }}<br>al {{ $when($preview['reservation']['end']) }}</p>

        @if($preview['cancellable'])
            <p class="mt-4">Puoi annullare gratuitamente fino a {{ $when($preview['deadline']) }}.</p>
            <form wire:submit="annulla" class="mt-6 space-y-5" novalidate>
                <div>
                    <label for="cf-motivo" class="block font-bold">Motivo <span class="font-normal text-testo-soft">(facoltativo)</span></label>
                    <textarea id="cf-motivo" wire:model="motivo" rows="2" class="campo mt-2"></textarea>
                </div>
                @if($preview['refund_required'])
                    <div>
                        <label for="cf-codice" class="block font-bold">Codice fiscale di chi ha pagato</label>
                        <input id="cf-codice" type="text" wire:model="codiceFiscale" class="campo mt-2 uppercase" autocomplete="off"
                               @error('codiceFiscale') aria-invalid="true" aria-describedby="cf-codice-errore" @enderror>
                        @error('codiceFiscale') <p id="cf-codice-errore" class="mt-2 text-sm font-bold text-errore">{{ $message }}</p> @enderror
                        <p class="mt-2 text-sm text-testo-soft">Serve per il rimborso del pagamento online.</p>
                    </div>
                    <div>
                        <label for="cf-note" class="block font-bold">Note per il rimborso <span class="font-normal text-testo-soft">(facoltative)</span></label>
                        <input id="cf-note" type="text" wire:model="noteRimborso" class="campo mt-2">
                    </div>
                @endif
                @error('form') <p class="text-sm font-bold text-errore">{{ $message }}</p> @enderror
                <button type="submit" class="btn-primario w-full" wire:loading.attr="disabled" wire:target="annulla">
                    <span wire:loading.remove wire:target="annulla">Annulla la prenotazione</span>
                    <span wire:loading wire:target="annulla">Annullamento in corso…</span>
                </button>
            </form>
        @else
            <p class="mt-4 font-bold">{{ $reasons[$preview['reason']] ?? 'Questa prenotazione non si può annullare.' }}</p>
            @if($preview['reason'] === 'cancellation_window_closed')
                <p class="mt-1 text-testo-soft">Era possibile fino a {{ $when($preview['deadline']) }}.</p>
            @endif
            @if($general->phone)
                <a href="{{ SiteText::telHref($general->phone) }}" class="btn-outline mt-5">Chiamaci al {{ $general->phone }}</a>
            @endif
        @endif
    @endif
</div>
