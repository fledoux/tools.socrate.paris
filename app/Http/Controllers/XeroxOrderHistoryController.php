<?php

namespace App\Http\Controllers;

use App\Models\XeroxOrder;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class XeroxOrderHistoryController extends Controller
{
    public function index(): View
    {
        return view('xerox-order-history', [
            'orders' => XeroxOrder::with('requester:id,name')->latest('id')->paginate(20),
        ]);
    }

    public function destroy(XeroxOrder $order): RedirectResponse
    {
        $order->delete();

        return to_route('xerox-order.history')->with('status', 'La commande a été supprimée de l’historique.');
    }
}
