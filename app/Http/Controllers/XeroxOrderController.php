<?php

namespace App\Http\Controllers;

use App\Mail\XeroxOrder as XeroxOrderMail;
use App\Models\XeroxOrder;
use App\Models\XeroxProduct;
use App\Services\XeroxSupplies;
use Aws\Exception\AwsException;
use Aws\Exception\CredentialsException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use PHPMailer\PHPMailer\Exception as MailException;

class XeroxOrderController extends Controller
{
    public function levels(XeroxSupplies $supplies): JsonResponse
    {
        return response()->json($supplies->levels())->header('Cache-Control', 'private, no-store');
    }

    public function index(Request $request): View
    {
        Gate::authorize('place-xerox-orders');

        $products = XeroxProduct::query()->orderBy('name')->orderBy('reference')->get()->keyBy('id');
        $cart = $request->session()->get('xerox_cart', []);
        $availableCart = array_intersect_key($cart, $products->all());
        $request->session()->put('xerox_cart', $availableCart);

        return view('xerox.order', [
            'products' => $products,
            'cart' => $availableCart,
            'removedUnavailableProducts' => $availableCart !== $cart,
            'recipientsConfigured' => $this->recipientsConfigured(),
            'orderToken' => $request->session()->remember('xerox_order_token', fn (): string => Str::random(40)),
        ]);
    }

    public function add(Request $request): RedirectResponse
    {
        Gate::authorize('place-xerox-orders');

        $validated = $request->validate([
            'product_id' => ['required', 'integer'],
        ], [
            'product_id.*' => 'Sélectionnez un consommable dans le menu.',
        ]);
        $product = XeroxProduct::query()->find($validated['product_id']);

        if ($product === null) {
            throw ValidationException::withMessages(['product_id' => 'Ce consommable n’est plus disponible.']);
        }

        $cart = $request->session()->get('xerox_cart', []);
        $cart[$product->id] = ($cart[$product->id] ?? 0) + 1;
        $request->session()->put('xerox_cart', $cart);

        return to_route('xerox-order')->with('cart_status', 'Consommable ajouté au panier.');
    }

    public function updateCart(Request $request): RedirectResponse
    {
        Gate::authorize('place-xerox-orders');

        if ($request->has('remove')) {
            $validated = $request->validate(['remove' => ['required', 'integer']]);
            $cart = $request->session()->get('xerox_cart', []);
            unset($cart[$validated['remove']]);
            $request->session()->put('xerox_cart', $cart);

            return to_route('xerox-order')->with('cart_status', 'Consommable retiré du panier.');
        }

        $request->session()->put('xerox_cart', $this->validatedQuantities($request));

        return to_route('xerox-order')->with('cart_status', 'Panier mis à jour.');
    }

    public function store(Request $request, XeroxOrderMail $mailer): RedirectResponse
    {
        Gate::authorize('place-xerox-orders');

        $validated = $request->validate([
            'order_token' => ['required', 'string', Rule::in([(string) $request->session()->get('xerox_order_token')])],
        ], [
            'order_token.*' => 'Ce formulaire a expiré ou la commande a déjà été envoyée. Vérifiez votre panier avant de valider.',
        ]);

        if (! $this->recipientsConfigured()) {
            return to_route('xerox-order')->withErrors(['order' => 'Les commandes Xerox ne sont pas encore configurées.']);
        }

        $quantities = $this->validatedQuantities($request);
        $products = XeroxProduct::query()->whereKey(array_keys($quantities))->get()->keyBy('id');
        $lines = [];

        if ($products->count() !== count($quantities)) {
            throw ValidationException::withMessages(['quantities' => 'Un consommable n’est plus disponible. Vérifiez votre panier avant de valider.']);
        }

        foreach ($quantities as $productId => $quantity) {
            $product = $products[$productId];
            $lines[] = ['reference' => $product->reference, 'name' => $product->name, 'quantity' => $quantity];
        }

        $user = $request->user();
        $order = XeroxOrder::withTrashed()->firstOrCreate(
            ['submission_key' => hash('sha256', $validated['order_token'])],
            ['user_id' => $user->id, 'requester_email' => $user->email, 'lines' => $lines],
        );

        if (! $order->wasRecentlyCreated) {
            if ($order->sent_at !== null) {
                return $this->completeCheckout($request);
            }

            return back()->withErrors(['order' => 'L’envoi de cette commande est à confirmer. Vérifiez l’historique avant de repasser commande.']);
        }

        $request->session()->put('xerox_cart', $quantities);
        try {
            $mailer->send($lines, $user);
        } catch (AwsException|CredentialsException|MailException $exception) {
            $awsCode = $exception instanceof AwsException ? $exception->getAwsErrorCode() : null;
            $status = $exception instanceof AwsException ? $exception->getStatusCode() : null;
            $rejected = $awsCode === 'MessageRejected' || ($status >= 400 && $status < 500 && $status !== 408);
            $unverifiedAddress = $exception instanceof AwsException
                && $awsCode === 'MessageRejected'
                && str_contains(strtolower((string) $exception->getAwsErrorMessage()), 'not verified');

            Log::warning('Échec de l’envoi de la commande Xerox via Amazon SES.', [
                'exception_type' => $exception::class,
                'aws_code' => $awsCode,
                'aws_request_id' => $exception instanceof AwsException ? $exception->getAwsRequestId() : null,
                'unverified_address' => $unverifiedAddress,
                'order_id' => $order->id,
            ]);

            if ($rejected || ! $exception instanceof AwsException) {
                $order->forceDelete();
            }

            $message = match (true) {
                $unverifiedAddress => 'Amazon SES a refusé la commande car une adresse doit être vérifiée. Votre panier a été conservé.',
                $awsCode === 'MessageRejected' => 'Amazon SES a refusé votre commande. Votre panier a été conservé.',
                default => 'L’envoi de la commande Xerox n’a pas pu être confirmé.',
            };

            return back()->withInput()->withErrors(['order' => $message]);
        }

        $order->update(['sent_at' => now()]);

        return $this->completeCheckout($request);
    }

    private function completeCheckout(Request $request): RedirectResponse
    {
        $request->session()->forget(['xerox_cart', 'xerox_order_token']);

        return to_route('xerox-order')->with('status', 'Votre commande Xerox a été envoyée.');
    }

    /**
     * @return array<int, int>
     */
    private function validatedQuantities(Request $request): array
    {
        $cart = $request->session()->get('xerox_cart', []);

        if ($cart === []) {
            throw ValidationException::withMessages(['quantities' => 'Votre panier est vide.']);
        }

        $validated = $request->validate([
            'quantities' => ['required', Rule::array(array_keys($cart)), 'size:'.count($cart)],
            'quantities.*' => ['required', 'integer', 'min:1'],
        ], [
            'quantities.required' => 'Vérifiez les consommables du panier avant de valider.',
            'quantities.array' => 'Votre panier a changé. Vérifiez les consommables avant de valider.',
            'quantities.size' => 'Votre panier a changé. Vérifiez les consommables avant de valider.',
            'quantities.*.required' => 'Saisissez une quantité pour chaque consommable du panier.',
            'quantities.*.integer' => 'Saisissez des quantités entières.',
            'quantities.*.min' => 'La quantité doit être au moins égale à 1.',
        ]);

        return array_map(intval(...), $validated['quantities']);
    }

    private function recipientsConfigured(): bool
    {
        return filter_var(config('xerox.to'), FILTER_VALIDATE_EMAIL) !== false
            && filter_var(config('xerox.cc'), FILTER_VALIDATE_EMAIL) !== false
            && filter_var(config('mail.reply_to.address'), FILTER_VALIDATE_EMAIL) !== false
            && filter_var(config('mail.from.address'), FILTER_VALIDATE_EMAIL) !== false;
    }
}
