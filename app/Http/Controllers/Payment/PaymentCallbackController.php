<?php

namespace App\Http\Controllers\Payment;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Payment;
use App\Models\ShopSubscription;
use App\Services\Payment\PaymentManager;
use Illuminate\Http\Request;

class PaymentCallbackController extends Controller
{
    public function __construct(
        private PaymentManager $paymentManager
    ) {}

    public function callback(Request $request)
    {
        $transactionId = $request->query('transaction_id');

        if (!$transactionId) {
            return redirect()->route('home')->with('error', 'Référence de paiement manquante.');
        }

        $payment = $this->paymentManager->handlePaymentReturn($transactionId);

        if (!$payment) {
            return redirect()->route('home')->with('error', 'Transaction introuvable.');
        }

        $payable = $payment->payable;

        if ($payable instanceof Order) {
            // La page de suivi prend le relais : message WhatsApp au vendeur,
            // infos de la boutique, ou attente de la confirmation de Fapshi.
            $target = route('orders.track', ['order' => $payable->id, 'placed' => 1]);

            if ($payment->isSuccess()) {
                return redirect($target)->with('success', 'Paiement réussi ! Envoyez maintenant le message à la boutique.');
            }
            if ($payment->isPending()) {
                return redirect($target)->with('message', 'Paiement en cours de confirmation. Validez la demande sur votre téléphone.');
            }
            return redirect($target)->with('error', 'Le paiement n\'a pas abouti. Vous pouvez recommencer depuis la fiche du produit.');
        }

        if ($payable instanceof ShopSubscription) {
            if ($payment->isSuccess()) {
                return redirect()->route('backoffice.supplier.subscriptions.index')
                    ->with('success', 'Abonnement Standard activé avec succès !');
            }
            if ($payment->isPending()) {
                return redirect()->route('backoffice.supplier.subscriptions.index')
                    ->with('message', 'Paiement en cours de confirmation. L\'abonnement sera activé dès réception de la confirmation du paiement.');
            }
            return redirect()->route('backoffice.supplier.subscriptions.index')
                ->with('error', 'Le paiement de l\'abonnement a échoué.');
        }

        return redirect()->route('home');
    }
}
