<?php

namespace App\Http\Controllers\Seller;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SellerProfileController extends Controller
{
    public function edit(Request $request): View
    {
        /** @var User $seller */
        $seller = $request->user();

        return view('seller.profile', [
            'seller' => $seller,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        /** @var User $seller */
        $seller = $request->user();

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'city' => ['nullable', 'string', 'max:100'],
            'phone' => ['nullable', 'string', 'max:30'],
            'bio' => ['nullable', 'string', 'max:1000'],
        ]);

        $seller->update([
            'name' => trim($validated['name']),
            'city' => isset($validated['city']) ? trim($validated['city']) : null,
            'phone' => isset($validated['phone']) ? trim($validated['phone']) : null,
            'bio' => isset($validated['bio']) ? trim($validated['bio']) : null,
        ]);

        return back()->with('success', 'Your Seller Store Profile has been updated.');
    }
}
