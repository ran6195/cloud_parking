<?php

namespace App\Engine\Infrastructure\Payments;

use App\Engine\Domain\Payments\GatewayCapture;
use App\Engine\Domain\Payments\GatewayOrder;
use App\Engine\Domain\Payments\GatewayRefund;
use App\Engine\Domain\Payments\PaymentGateway;
use App\Engine\Domain\Payments\PaymentProviderError;
use App\Engine\Domain\Shared\Money;

/**
 * Pagamenti online non configurati (ENGINE_PAYMENTS_DRIVER=disabled, il predefinito in produzione).
 * Le prenotazioni da pagare in parcheggio funzionano; i preventivi online vengono rifiutati.
 */
final class DisabledPaymentGateway implements PaymentGateway
{
    public function provider(): string
    {
        return 'paypal';
    }

    public function createOrder(string $reference, Money $amount, string $description): GatewayOrder
    {
        throw PaymentProviderError::because('pagamenti online non attivi');
    }

    public function captureOrder(string $orderId): GatewayCapture
    {
        throw PaymentProviderError::because('pagamenti online non attivi');
    }

    public function refundCapture(string $captureId, Money $amount, string $note): GatewayRefund
    {
        throw PaymentProviderError::because('pagamenti online non attivi');
    }

    public function verifyWebhook(array $headers, string $body): bool
    {
        return false;
    }
}
