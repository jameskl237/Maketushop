<?php

namespace App\Http\Controllers\Vendor;

use App\Http\Controllers\Controller;
use App\Services\Wallet\VendorWalletService;
use App\Services\Wallet\WithdrawalService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;

class VendorWalletController extends Controller
{
    public function __construct(
        private VendorWalletService $walletService,
        private WithdrawalService $withdrawalService
    ) {
    }

    public function index()
    {
        $vendor = Auth::user();

        return Inertia::render('Backoffice/Vendor/Wallet', [
            'stats' => $this->walletService->getStats($vendor),
            'transactions' => $this->walletService->getTransactions($vendor),
            'withdrawals' => $this->withdrawalService->getVendorRequests($vendor),
            'minWithdrawal' => (int) config('payments.min_withdrawal', 500),
        ]);
    }

    public function requestWithdrawal(Request $request)
    {
        $validated = $request->validate([
            'amount' => ['required', 'integer', 'min:' . config('payments.min_withdrawal', 500)],
            'phone_number' => ['required', 'string', 'max:20'],
            'operator' => ['required', 'string', 'in:ORANGE_MONEY,MTN_MOMO'],
        ], [
            'amount.min' => 'Montant minimum de retrait : ' . config('payments.min_withdrawal', 500) . ' FCFA.',
            'operator.in' => 'Choisissez Orange Money ou MTN Mobile Money.',
        ]);

        $phone = \App\Support\PhoneNumber::toE164($validated['phone_number']);
        if (!\App\Support\PhoneNumber::isValidMobile($phone)) {
            return back()->withErrors(['phone_number' => 'Numéro mobile money invalide (format 6XXXXXXXX).']);
        }
        $validated['phone_number'] = $phone;

        try {
            $this->withdrawalService->request(
                Auth::user(),
                $validated['amount'],
                $validated['phone_number'],
                $validated['operator']
            );

            return back()->with('success', 'Demande de retrait soumise. En attente de validation.');
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }
    }
}
