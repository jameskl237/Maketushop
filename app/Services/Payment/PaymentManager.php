<?php

namespace App\Services\Payment;

use App\Models\Order;
use App\Models\Payment;
use App\Models\ShopSubscription;
use App\Services\Fapshi\FapshiService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Orchestration des paiements en ligne via Fapshi (MTN Mobile Money, Orange Money).
 */
class PaymentManager
{
    public function __construct(
        private FapshiService $fapshi,
        private PaymentFinalizer $finalizer
    ) {}

    public function provider(): string
    {
        return Payment::PROVIDER_FAPSHI;
    }

    /** Le paiement en ligne peut-il aller au bout ? */
    public function isOnlineConfigured(): bool
    {
        return $this->fapshi->isConfigured();
    }

    /** Faut-il afficher le paiement en ligne ? */
    public function isOnlineAdvertised(): bool
    {
        return $this->isOnlineConfigured();
    }

    public function notConfiguredMessage(): string
    {
        return 'Paiement en ligne indisponible : FAPSHI_API_USER / FAPSHI_API_KEY ne sont pas renseignés sur le serveur.';
    }

    public function generateTransactionId(): string
    {
        return $this->fapshi->generateTransactionId();
    }

    public function currency(): string
    {
        return $this->fapshi->currency();
    }

    /** Page de retour (le client revient de la page de paiement Fapshi). */
    public function returnUrl(string $transactionId): string
    {
        return route('payments.callback', ['transaction_id' => $transactionId]);
    }

    public function checkoutOrder(Order $order, array $customer = [], ?string $transactionId = null): array
    {
        $provider = $this->provider();
        $transactionId ??= $this->generateTransactionId();

        $payment = DB::transaction(function () use ($order, $transactionId, $provider) {
            $payment = Payment::create([
                'payable_type' => $order->getMorphClass(),
                'payable_id' => $order->id,
                'provider' => $provider,
                'transaction_id' => $transactionId,
                'reference' => $order->order_number,
                // Montant payé en ligne : articles et/ou livraison + frais de service.
                'amount' => (int) $order->amount_online,
                'currency' => $this->currency(),
                'status' => Payment::STATUS_PENDING,
            ]);

            $order->update(['payment_method' => $provider]);

            return $payment;
        });

        $designation = ($order->isCashOnDelivery() ? 'Frais de livraison - commande ' : 'Commande ')
            . $order->order_number . ' - MaketuShop';

        return $this->start($payment, $designation, $customer + [
            'first_name' => $order->customer_first_name,
            'last_name' => $order->customer_last_name,
            'phone' => $order->phone_number,
            'user_id' => $order->user_id,
        ], 'PaymentManager.checkout_error', ['order_id' => $order->id]);
    }

    public function checkoutSubscription(ShopSubscription $subscription, array $customer = []): array
    {
        $provider = $this->provider();
        $transactionId = $this->generateTransactionId();

        $payment = DB::transaction(function () use ($subscription, $transactionId, $provider) {
            $payment = Payment::create([
                'payable_type' => $subscription->getMorphClass(),
                'payable_id' => $subscription->id,
                'provider' => $provider,
                'transaction_id' => $transactionId,
                'reference' => 'SUB-' . $subscription->id . '-' . now()->format('Ymd'),
                'amount' => (int) $subscription->amount,
                'currency' => $this->currency(),
                'status' => Payment::STATUS_PENDING,
            ]);

            $subscription->update([
                'transaction_id' => $transactionId,
                'payment_method' => $provider,
            ]);

            return $payment;
        });

        $designation = 'Abonnement ' . $subscription->plan . ' - MaketuShop';

        return $this->start($payment, $designation, $customer, 'PaymentManager.subscription_checkout_error', [
            'subscription_id' => $subscription->id,
        ]);
    }

    /**
     * Retour du client depuis la page de paiement. Le paiement peut encore être
     * en cours (validation mobile money) : on ne le marque en échec que sur un
     * statut définitif. La finalisation est partagée avec le webhook.
     */
    public function handlePaymentReturn(string $transactionId): ?Payment
    {
        $payment = Payment::where('transaction_id', $transactionId)->first();

        if (!$payment) {
            return null;
        }

        return $this->sync($payment);
    }

    /**
     * Interroge Fapshi et applique le résultat
     * (webhook, retour navigateur, rattrapage planifié).
     */
    public function sync(Payment $payment, array $webhookPayload = []): Payment
    {
        if ($payment->isSuccess()) {
            return $payment;
        }

        // Anciens paiements d'une autre passerelle : plus vérifiables.
        if ($payment->provider !== Payment::PROVIDER_FAPSHI) {
            return $payment;
        }

        try {
            $verification = $this->verifyFapshi($payment);

            return $this->finalizer->apply($payment->transaction_id, $verification, $webhookPayload) ?? $payment->fresh();
        } catch (\Throwable $e) {
            Log::error('PaymentManager.verify_error', [
                'transaction_id' => $payment->transaction_id,
                'provider' => $payment->provider,
                'error' => $e->getMessage(),
            ]);
        }

        return $payment->fresh();
    }

    private function verifyFapshi(Payment $payment): array
    {
        if (blank($payment->provider_reference)) {
            return ['verified' => false, 'status' => 'PENDING'];
        }

        $verification = $this->fapshi->verifyPayment($payment->provider_reference);

        // Garde-fou : la transaction Fapshi doit bien correspondre à ce paiement.
        if ($verification['status'] === 'SUCCESS') {
            $amountOk = $verification['amount'] === null || $verification['amount'] >= $payment->amount;
            $externalOk = $verification['external_id'] === null
                || $verification['external_id'] === FapshiService::sanitizeId($payment->transaction_id);

            if (!$amountOk || !$externalOk) {
                Log::critical('Fapshi.verification_mismatch', [
                    'transaction_id' => $payment->transaction_id,
                    'expected_amount' => $payment->amount,
                    'paid_amount' => $verification['amount'],
                    'external_id' => $verification['external_id'],
                ]);

                return ['verified' => false, 'status' => 'PENDING'];
            }
        }

        return $verification;
    }

    private function start(Payment $payment, string $designation, array $customer, string $logKey, array $logContext): array
    {
        try {
            $result = $this->startFapshi($payment, $designation, $customer);

            return $result + [
                'success' => true,
                'transaction_id' => $payment->transaction_id,
                'payment' => $payment->refresh(),
            ];
        } catch (\Throwable $e) {
            $payment->update(['status' => Payment::STATUS_FAILED]);

            Log::error($logKey, $logContext + [
                'provider' => $payment->provider,
                'error' => $e->getMessage(),
            ]);

            throw $e;
        }
    }

    private function startFapshi(Payment $payment, string $designation, array $customer): array
    {
        $result = $this->fapshi->initiatePay([
            'amount' => $payment->amount,
            'externalId' => $payment->transaction_id,
            'userId' => !empty($customer['user_id']) ? 'user-' . $customer['user_id'] : null,
            'email' => $customer['email'] ?? null,
            'redirectUrl' => $this->returnUrl($payment->transaction_id),
            'message' => $designation,
        ]);

        $payment->update([
            'provider_reference' => $result['trans_id'],
            'provider_data' => ['initiate' => $result['raw']],
        ]);

        return [
            'payment_url' => $result['payment_url'],
            'token' => $result['trans_id'],
            'amount' => $payment->amount,
        ];
    }
}
