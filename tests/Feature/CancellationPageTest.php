<?php

namespace Tests\Feature;

use App\Livewire\CancellationForm;
use App\Settings\GeneralSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\Concerns\FakesEngineApi;
use Tests\TestCase;

class CancellationPageTest extends TestCase
{
    use FakesEngineApi;
    use RefreshDatabase;

    private const TOKEN = 'a3f1c0d2e4b5a6978877665544332211a3f1c0d2e4b5a6978877665544332211';

    protected function setUp(): void
    {
        parent::setUp();
        $this->configureEngine();

        $general = app(GeneralSettings::class);
        $general->phone = '051 000 0000';
        $general->save();
    }

    /**
     * @return array<string, mixed>
     */
    private function preview(array $overrides = []): array
    {
        return array_replace([
            'reservation' => ['number' => 22171, 'status' => 'confirmed', 'start' => '2026-12-20T08:00:00+01:00', 'end' => '2026-12-23T07:00:00+01:00', 'plate' => 'AB123CD'],
            'cancellable' => true,
            'reason' => null,
            'deadline' => '2026-12-19T08:00:00+01:00',
            'refund_required' => false,
        ], $overrides);
    }

    private function url(): string
    {
        return self::ENGINE.'/cancellations/'.self::TOKEN;
    }

    public function test_the_page_shows_the_reservation_and_is_not_indexed(): void
    {
        Http::fake([$this->url() => Http::response($this->preview())]);

        $this->get('/prenotazione/annulla/'.self::TOKEN)
            ->assertOk()
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertSee('Prenotazione n.')
            ->assertSee('22171')
            ->assertSee('Puoi annullare gratuitamente fino a');
    }

    public function test_malformed_tokens_are_not_found(): void
    {
        $this->get('/prenotazione/annulla/non-un-token')->assertNotFound();
    }

    public function test_cancels_the_reservation(): void
    {
        Http::fake([$this->url() => Http::sequence()
            ->push($this->preview())
            ->push(['number' => 22171, 'status' => 'cancelled', 'cancelled_at' => '2026-12-10T18:22:05+01:00', 'notifications' => ['email_sent' => true], 'refund' => null])]);

        Livewire::test(CancellationForm::class, ['token' => self::TOKEN])
            ->set('motivo', 'Volo cancellato')
            ->call('annulla')
            ->assertSee('Prenotazione annullata')
            ->assertSee('22171');

        Http::assertSent(fn (Request $request) => $request->method() === 'POST' && $request['reason'] === 'Volo cancellato' && $request['refund'] === null);
    }

    public function test_paid_reservations_ask_for_the_tax_code_and_show_the_refund(): void
    {
        Http::fake([$this->url() => Http::sequence()
            ->push($this->preview(['refund_required' => true]))
            ->push(['number' => 22171, 'status' => 'cancelled', 'cancelled_at' => '2026-12-10T18:22:05+01:00', 'notifications' => ['email_sent' => true], 'refund' => ['status' => 'requested', 'amount' => ['amount_cents' => 3780, 'currency' => 'EUR']]])]);

        Livewire::test(CancellationForm::class, ['token' => self::TOKEN])
            ->assertSee('Codice fiscale di chi ha pagato')
            ->call('annulla')
            ->assertHasErrors(['codiceFiscale' => 'required'])
            ->set('codiceFiscale', 'RSSMRA80A41A944I')
            ->call('annulla')
            ->assertHasNoErrors()
            ->assertSee('Riceverai il rimborso di € 37,80');

        Http::assertSent(fn (Request $request) => $request->method() === 'POST' && $request['refund'] === ['tax_code' => 'RSSMRA80A41A944I', 'notes' => null]);
    }

    public function test_explains_why_a_reservation_cannot_be_cancelled(): void
    {
        Http::fake([$this->url() => Http::response($this->preview(['cancellable' => false, 'reason' => 'cancellation_window_closed']))]);

        Livewire::test(CancellationForm::class, ['token' => self::TOKEN])
            ->assertSee('Il termine per annullare gratuitamente è passato.')
            ->assertSee('Chiamaci al 051 000 0000')
            ->assertDontSee('Annulla la prenotazione</span>', false);
    }

    public function test_unknown_tokens_say_the_link_is_invalid(): void
    {
        Http::fake([$this->url() => Http::response($this->engineProblem(404, 'not_found', 'La risorsa richiesta non esiste.'), 404)]);

        Livewire::test(CancellationForm::class, ['token' => self::TOKEN])->assertSet('notFound', true)->assertSee('Il link non è valido');
    }
}
