<?php

namespace App\Http\Controllers;

use App\Enums\SalesChannel;
use App\Models\Product;
use App\Services\HomepageCatalogService;
use App\Services\PricingService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ShopCartController extends Controller
{
    public const SESSION_KEY = 'shop_cart';

    public function index(Request $request, PricingService $pricing, HomepageCatalogService $catalog): View|RedirectResponse
    {
        if ($this->isStorefrontAdmin($request)) {
            return redirect()->route('shop.index');
        }

        $rawCart = $request->session()->get(self::SESSION_KEY, []);
        $items = [];
        $cartMap = [];

        if (is_array($rawCart) && $rawCart !== []) {
            $products = $catalog->publishedStorefrontQuery()
                ->whereIn('id', array_map('intval', array_keys($rawCart)))
                ->with(['category' => fn ($category) => $category->withoutGlobalScope('business_access')])
                ->get()
                ->keyBy('id');

            $displayPricing = $products->isNotEmpty()
                ? $pricing->resolveDisplayPricing($products->values(), SalesChannel::Online)
                : [];

            foreach ($rawCart as $productId => $qty) {
                $product = $products->get((int) $productId);
                if (! $product || $product->stock_quantity <= 0) {
                    continue;
                }

                $quantity = max(1, min((int) $qty, min(10, (int) $product->stock_quantity)));
                $cartMap[(int) $product->id] = $quantity;

                $linePricing = $displayPricing[(int) $product->id] ?? null;
                $unitMinor = (int) ($linePricing['effective_unit_minor'] ?? $product->sale_price_minor ?? $product->price_minor);

                $items[] = [
                    'product' => $product,
                    'quantity' => $quantity,
                    'unit_minor' => $unitMinor,
                    'line_total_minor' => $unitMinor * $quantity,
                ];
            }

            if ($cartMap !== $rawCart) {
                $request->session()->put(self::SESSION_KEY, $cartMap);
            }
        }

        $subtotalMinor = array_sum(array_column($items, 'line_total_minor'));
        $currency = $items !== [] ? $items[0]['product']->currency : 'USD';

        return view('shop.cart', [
            'items' => $items,
            'subtotalMinor' => $subtotalMinor,
            'currency' => $currency,
            'cartCount' => array_sum($cartMap),
        ]);
    }

    public function add(Request $request, HomepageCatalogService $catalog): RedirectResponse
    {
        abort_if($this->isStorefrontAdmin($request), 403, 'Admin accounts cannot use customer shopping cart actions.');

        $validated = $request->validate([
            'product_id' => ['required', 'integer', 'exists:products,id'],
            'quantity' => ['nullable', 'integer', 'min:1', 'max:10'],
        ]);

        $product = $catalog->publishedStorefrontQuery()
            ->findOrFail((int) $validated['product_id']);

        if ($product->stock_quantity <= 0) {
            return back()->with('error', "'{$product->name}' is currently out of stock.");
        }

        $cart = $request->session()->get(self::SESSION_KEY, []);
        $currentQty = (int) ($cart[$product->id] ?? 0);
        $requestedAdd = (int) ($validated['quantity'] ?? 1);
        $maxAllowed = min(10, (int) $product->stock_quantity);
        $newQty = min($maxAllowed, $currentQty + $requestedAdd);

        if ($currentQty >= $maxAllowed) {
            return back()->with('error', "Maximum available quantity ({$maxAllowed}) for '{$product->name}' is already in your cart.");
        }

        $cart[$product->id] = $newQty;
        $request->session()->put(self::SESSION_KEY, $cart);

        return back()->with('success', "Added '{$product->name}' to your cart.");
    }

    public function update(Request $request, Product $product): RedirectResponse
    {
        abort_if($this->isStorefrontAdmin($request), 403, 'Admin accounts cannot use customer shopping cart actions.');

        $validated = $request->validate([
            'quantity' => ['required', 'integer', 'min:0', 'max:10'],
        ]);

        $cart = $request->session()->get(self::SESSION_KEY, []);
        $qty = (int) $validated['quantity'];

        if ($qty <= 0) {
            unset($cart[$product->id]);
            $request->session()->put(self::SESSION_KEY, $cart);

            return $this->cartActionRedirect($request)->with('success', "Removed '{$product->name}' from your cart.");
        }

        if (! $product->isPurchasable() || $product->stock_quantity < $qty) {
            return $this->cartActionRedirect($request)->with('error', "Only {$product->stock_quantity} unit(s) of '{$product->name}' are currently available.");
        }

        $cart[$product->id] = min(10, $qty);
        $request->session()->put(self::SESSION_KEY, $cart);

        return $this->cartActionRedirect($request)->with('success', "Updated quantity for '{$product->name}'.");
    }

    public function remove(Request $request, Product $product): RedirectResponse
    {
        abort_if($this->isStorefrontAdmin($request), 403, 'Admin accounts cannot use customer shopping cart actions.');

        $cart = $request->session()->get(self::SESSION_KEY, []);
        unset($cart[$product->id]);
        $request->session()->put(self::SESSION_KEY, $cart);

        return $this->cartActionRedirect($request)->with('success', "Removed '{$product->name}' from your cart.");
    }

    private function isStorefrontAdmin(Request $request): bool
    {
        $user = $request->user();

        return $user !== null && ($user->isAdmin() || $user->isStaff());
    }

    private function cartActionRedirect(Request $request): RedirectResponse
    {
        if ($request->boolean('dashboard_cart') && $request->user()?->isCustomer()) {
            return redirect()->to(route('dashboard').'#cart');
        }

        return redirect()->route('shop.cart');
    }
}
