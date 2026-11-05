<?php

namespace App\Engine\Console;

use App\Engine\Domain\Shared\Clock;
use App\Engine\EngineServiceProvider;
use App\Engine\Models\Admin;
use App\Engine\Models\ApiClient;
use App\Engine\Models\PriceList;
use App\Engine\Settings\EngineSettings;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Controlla che il motore sia pronto per l'uso (in particolare su Laravel Cloud).
 * Non modifica nulla: elenca cosa va e cosa manca, con il comando o la variabile da sistemare.
 */
class CheckEngineCommand extends Command
{
    protected $signature = 'engine:check';

    protected $description = 'Verifica la configurazione del motore prenotazioni (database, pagamenti, email, coda, ricevute, client, listini)';

    private int $errors = 0;

    public function handle(EngineSettings $settings, Clock $clock): int
    {
        $production = app()->environment('production');

        $this->section('Database');
        try {
            DB::connection(EngineServiceProvider::CONNECTION)->select('select 1');
            $migrated = Schema::connection(EngineServiceProvider::CONNECTION)->hasTable('reservations');
            $this->check($migrated, 'Schema del motore migrato', 'Esegui: php artisan engine:migrate --force (e aggiungilo ai comandi di deploy)');
        } catch (Throwable $e) {
            $this->check(false, 'Database del motore raggiungibile', $e->getMessage());

            return self::FAILURE;
        }

        if (! $migrated) {
            return self::FAILURE;
        }

        $this->section('Dati');
        $today = $clock->now()->format('Y-m-d');
        $nextYear = $clock->now()->modify('+11 months')->format('Y-m-d');
        $this->check(PriceList::query()->covering($today)->exists(), 'Listino per oggi', 'Importa i listini (engine:import-legacy-exceptions) o creali dal pannello /motore');
        $this->check(PriceList::query()->covering($nextYear)->exists(), 'Listino tra 11 mesi', 'Per ora vale il listino dell\'anno precedente: crea quelli nuovi dal pannello', warning: true);
        $this->check(Admin::query()->exists(), 'Almeno un utente del pannello', 'Esegui: php artisan engine:admin email@esempio.it --generate-password');

        $key = config('services.engine.key');
        $cms = is_string($key) && $key !== '' ? ApiClient::findByKey($key) : null;
        $this->check($cms !== null, 'Chiave del form del CMS (ENGINE_API_KEY) valida', 'Esegui: php artisan engine:client "Form del CMS" cms --origin=https://<dominio>, poi imposta ENGINE_API_KEY');

        $this->section('Pagamenti');
        $driver = EngineServiceProvider::paymentsDriver();
        $this->line("  Driver: {$driver}");
        if ($driver === 'paypal') {
            $paypal = (array) config('engine.payments.paypal');
            $this->check(filled($paypal['client_id'] ?? null) && filled($paypal['secret'] ?? null), 'Credenziali PayPal', 'Imposta PAYPAL_CLIENT_ID e PAYPAL_SECRET');
            $this->check(filled($paypal['webhook_id'] ?? null), 'Webhook PayPal', 'Registra https://<dominio>/api/v1/webhooks/paypal su PayPal e imposta PAYPAL_WEBHOOK_ID');
            $this->check(! $production || ($paypal['mode'] ?? '') === 'live', 'PayPal in modalità live', 'In produzione imposta PAYPAL_MODE=live', warning: true);
        } else {
            $this->check(! ($production && $driver === 'fake'), 'Niente PayPal simulato in produzione', 'Imposta ENGINE_PAYMENTS_DRIVER=disabled oppure paypal');
            $this->check(false, $driver === 'fake' ? 'Pagamento online reale' : 'Pagamento online attivo',
                $driver === 'fake' ? 'PayPal simulato: i pagamenti non sono reali' : 'Solo pagamento in parcheggio: con le credenziali imposta ENGINE_PAYMENTS_DRIVER=paypal', warning: true);
        }

        $this->section('Email, coda e ricevute');
        $mailer = (string) config('mail.default');
        $this->check(! in_array($mailer, ['log', 'array'], true), "Invio email reale (MAIL_MAILER={$mailer})", 'Configura MAIL_MAILER (es. resend, postmark, smtp) e MAIL_FROM_ADDRESS', warning: ! $production);
        $this->check($settings->managerEmail() !== null, 'Email del gestore per gli avvisi', 'Impostala nel pannello /motore → Impostazioni', warning: true);
        $queue = (string) config('queue.default');
        $this->line("  Coda: {$queue}".($queue === 'sync' ? ' (email e ricevute inviate durante la richiesta)' : ' (serve un worker o una Managed Queue)'));

        $disk = (string) config('engine.receipts_disk');
        try {
            $probe = 'engine/receipts/.check';
            Storage::disk($disk)->put($probe, 'ok');
            Storage::disk($disk)->delete($probe);
            $this->check(true, "Disco ricevute \"{$disk}\" scrivibile", '');
        } catch (Throwable $e) {
            $this->check(false, "Disco ricevute \"{$disk}\" scrivibile", $e->getMessage());
        }
        $this->check(! $production || ! in_array($disk, ['local', 'public'], true), 'Ricevute su storage persistente', 'Su Cloud il disco locale si perde a ogni deploy: imposta ENGINE_RECEIPTS_DISK sul disco di un bucket privato');
        $this->check(filled(config('engine.cancellation_url')), 'Link di cancellazione nelle email (ENGINE_CANCELLATION_URL)', 'Es. https://<dominio>/prenotazione/annulla/{token}', warning: true);

        $this->newLine();
        if ($this->errors > 0) {
            $this->components->error("Da sistemare: {$this->errors}.");

            return self::FAILURE;
        }

        $this->components->info('Il motore è pronto.');

        return self::SUCCESS;
    }

    private function section(string $title): void
    {
        $this->newLine();
        $this->line("<options=bold>{$title}</>");
    }

    private function check(bool $ok, string $label, string $fix, bool $warning = false): void
    {
        if ($ok) {
            $this->line("  <fg=green>✔</> {$label}");

            return;
        }

        if (! $warning) {
            $this->errors++;
        }
        $this->line($warning ? "  <fg=yellow>!</> {$label}" : "  <fg=red>✘</> {$label}");
        if ($fix !== '') {
            $this->line("    → {$fix}");
        }
    }
}
