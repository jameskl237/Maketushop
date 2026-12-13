<?php

namespace App\Http\Controllers\Webhook;

use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Services\Fapshi\FapshiService;
use App\Services\Payment\PaymentManager;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Webhook Fapshi (URL à déclarer sur le service Fapshi : /webhooks/fapshi).
 *
 * Fapshi envoie un POST, une seule fois, quand une transaction passe à
 * SUCCESSFUL, FAILED ou EXPIRED. Le corps est celui de /payment-status.
 * On ne s'y fie pas : le statut est revérifié auprès de l'API avant toute
 * finalisation. L'en-tête x-wh-secret est contrôlé si FAPSHI_WEBHOOK_SECRET
 * est renseigné.
 */
class FapshiWebhookController extends Controller
{
    public function __construct(
        private FapshiService $fapshi,
        private PaymentManager $paymentManager
    ) {}

    public function __invoke(Request $request)
    {
        if (!$this->fapshi->webhookSecretIsValid($request->header('x-wh-secret'))) {
            Log::warning('Fapshi.webhook_bad_secret', ['ip' => $request->ip()]);

            return response()->json(['message' => 'Invalid webhook secret'], 401);
        }

        $payload = $request->all();
        $transId = isset($payload['transId']) ? (string) $payload['transId'] : null;
        $externalId = isset($payload['externalId']) ? (string) $payload['externalId'] : null;

        $log = $this->fapshi->logWebhook($request->headers->all(), $payload, $externalId ?? $transId);

        $payment = $transId
            ? Payment::where('provider', Payment::PROVIDER_FAPSHI)->where('provider_reference', $transId)->first()
            : null;

        // Repli : réponse d'initiate-pay perdue, transId jamais enregistré.
        if (!$payment && $externalId) {
            $payment = Payment::where('provider', Payment::PROVIDER_FAPSHI)
                ->where('transaction_id', $externalId)
                ->first();

            if ($payment && $transId && blank($payment->provider_reference)) {
                $payment->update(['provider_reference' => $transId]);
            }
        }

        if (!$payment) {
            $this->fapshi->markWebhookProcessed($log, 'Paiement introuvable');

            // 200 : la notification a bien été reçue, rien à faire de notre côté.
            return response()->json(['status' => 'ignored'], 200);
        }

        $payment = $this->paymentManager->sync($payment, $payload);
        $this->fapshi->markWebhookProcessed($log);

        return response()->json(['status' => $payment->status], 200);
    }
}
