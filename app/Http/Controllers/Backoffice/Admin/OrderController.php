<?php

namespace App\Http\Controllers\Backoffice\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class OrderController extends Controller
{
    public function index(Request $request): \Illuminate\Http\RedirectResponse
    {
        return redirect()->route('backoffice.admin.management', ['tab' => 'orders']);
    }

    public function show(Order $order)
    {
        // Pas de page de détail dédiée : on renvoie vers l'onglet de gestion.
        return redirect()->route('backoffice.admin.management', ['tab' => 'orders']);
    }

    public function destroy(Order $order)
    {
        $order->delete();

        return redirect()->route('backoffice.admin.management', ['tab' => 'orders'])->with('success', 'Commande supprimée.');
    }
}
