<?php

use App\Engine\Domain\Payments\PaymentGateway;
use App\Engine\EngineServiceProvider;
use App\Engine\Infrastructure\Payments\DisabledPaymentGateway;
use App\Engine\Models\Admin;
use App\Engine\Models\ApiClient;
use App\Engine\Models\Reservation;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\RefreshEngineDatabase;
use Tests\Concerns\ValidatesOpenApi;
use Tests\Engine\Support\EngineApi;

uses(RefreshEngineDatabase::class, ValidatesOpenApi::class);

beforeEach(fn () => EngineApi::freezeClock());

function disablePayments(): void
{
    config(['engine.payments.driver' => 'disabled']);
    app()->forgetInstance(PaymentGateway::class);
}

it('con i pagamenti online spenti rifiuta i preventivi online e accetta quelli in parcheggio', function () {
    disablePayments();
    EngineApi::novemberPriceList();
    $headers = EngineApi::client()['headers'];

    $online = $this->postJson('/api/v1/quotes', ['start' => '2026-11-20T08:00:00+01:00', 'end' => '2026-11-21T08:00:00+01:00', 'payment_method' => 'online'], $headers);

    $this->assertMatchesOpenApi($online, '/quotes', 'post');
    $online->assertUnprocessable();
    expect($online->json('errors')['payment_method'])->toBe(['Il pagamento online non è disponibile: scegli il pagamento in parcheggio.'])
        ->and(app(PaymentGateway::class))->toBeInstanceOf(DisabledPaymentGateway::class);

    $this->postJson('/api/v1/quotes', ['start' => '2026-11-20T08:00:00+01:00', 'end' => '2026-11-21T08:00:00+01:00', 'payment_method' => 'on_site'], $headers)->assertCreated();
});

it('con i pagamenti online spenti le cancellazioni in parcheggio funzionano', function () {
    Mail::fake();
    disablePayments();
    $reservation = Reservation::factory()->between('2026-11-20 08:00', '2026-11-23 08:00')->create()->refresh();

    $this->postJson('/api/v1/cancellations/'.$reservation->cancellation_token, [], EngineApi::client()['headers'])
        ->assertOk()
        ->assertJsonPath('status', 'cancelled');
});

it('senza driver configurato usa "disabled" in produzione e "fake" altrove', function () {
    config(['engine.payments.driver' => null]);

    expect(EngineServiceProvider::paymentsDriver())->toBe('fake');

    app()->detectEnvironment(fn () => 'production');
    expect(EngineServiceProvider::paymentsDriver())->toBe('disabled');

    config(['engine.payments.driver' => 'paypal']);
    expect(EngineServiceProvider::paymentsDriver())->toBe('paypal');
});

it('pianifica la scadenza delle prenotazioni ogni ora, per non impedire l\'ibernazione', function () {
    $event = collect(app(Schedule::class)->events())->first(fn (Event $e) => str_contains((string) $e->command, 'engine:expire-pending'));

    expect($event?->expression)->toBe('0 * * * *');
});

it('engine:check elenca cosa manca e fallisce finché manca qualcosa di essenziale', function () {
    $this->artisan('engine:check')
        ->expectsOutputToContain('Schema del motore migrato')
        ->expectsOutputToContain('php artisan engine:admin email@esempio.it --generate-password')
        ->expectsOutputToContain('Da sistemare:')
        ->assertFailed();
});

it('engine:check passa con listino, utente del pannello e chiave del CMS', function () {
    EngineApi::novemberPriceList();
    Admin::factory()->create();
    config(['services.engine.key' => ApiClient::issue('Form del CMS', 'cms')['secret_key']]);

    $this->artisan('engine:check')->expectsOutputToContain('Il motore è pronto.')->assertSuccessful();
});

it('engine:admin può generare la password, per i comandi di Laravel Cloud senza prompt', function () {
    $this->artisan('engine:admin', ['email' => 'gestore@example.com', '--generate-password' => true])
        ->expectsOutputToContain('Password generata')
        ->assertSuccessful();

    expect(Admin::query()->where('email', 'gestore@example.com')->exists())->toBeTrue();
});
