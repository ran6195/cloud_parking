<?php

namespace App\Livewire;

use App\Services\Engine\EngineApiError;
use App\Services\Engine\EngineClient;
use App\Services\Engine\EngineUnavailable;
use App\Settings\GeneralSettings;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Cancellazione da parte del cliente, con il token del link nell'email di conferma.
 * Usa l'API del motore (/cancellations/{token}).
 */
class CancellationForm extends Component
{
    #[Locked]
    public string $token = '';

    /** @var array<string, mixed>|null anteprima del motore */
    public ?array $preview = null;

    /** @var array<string, mixed>|null esito della cancellazione */
    public ?array $result = null;

    public bool $notFound = false;

    public bool $unavailable = false;

    public string $motivo = '';

    public string $codiceFiscale = '';

    public string $noteRimborso = '';

    public function mount(string $token, EngineClient $engine): void
    {
        $this->token = $token;

        try {
            $this->preview = $engine->cancellationPreview($token);
        } catch (EngineApiError $e) {
            $this->notFound = $e->status === 404;
            $this->unavailable = ! $this->notFound;
        } catch (EngineUnavailable) {
            $this->unavailable = true;
        }
    }

    public function annulla(EngineClient $engine): void
    {
        $refundRequired = ($this->preview['refund_required'] ?? false) === true;

        $this->validate(
            ['motivo' => ['nullable', 'string', 'max:500'], 'codiceFiscale' => $refundRequired ? ['required', 'string', 'max:20'] : ['nullable'], 'noteRimborso' => ['nullable', 'string', 'max:500']],
            ['codiceFiscale.required' => 'Per il rimborso serve il codice fiscale di chi ha pagato.'],
        );

        try {
            $this->result = $engine->cancel($this->token, [
                'reason' => trim($this->motivo) === '' ? null : trim($this->motivo),
                'refund' => $refundRequired ? ['tax_code' => $this->codiceFiscale, 'notes' => trim($this->noteRimborso) === '' ? null : trim($this->noteRimborso)] : null,
            ]);
        } catch (EngineApiError $e) {
            if ($e->errorCode() === 'validation_failed') {
                foreach ($e->fieldErrors() as $field => $messages) {
                    $this->addError(['refund.tax_code' => 'codiceFiscale', 'reason' => 'motivo', 'refund.notes' => 'noteRimborso'][$field] ?? 'form', $messages[0] ?? 'Valore non valido.');
                }

                return;
            }
            $this->addError('form', $e->getMessage());
        } catch (EngineUnavailable) {
            $this->unavailable = true;
        }
    }

    public function render(): View
    {
        return view('livewire.cancellation-form', ['general' => app(GeneralSettings::class)]);
    }
}
