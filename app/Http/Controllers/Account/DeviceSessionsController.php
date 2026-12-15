<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use App\Models\UserDeviceSession;
use App\Services\UserDeviceSessionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class DeviceSessionsController extends Controller
{
    public function index(Request $request): InertiaResponse|RedirectResponse
    {
        if ($request->user()->isCustomer()) {
            return redirect()->to(route('dashboard').'#devices');
        }

        $currentDeviceId = (int) $request->session()->get(UserDeviceSessionService::SESSION_KEY, 0);
        $devices = $request->user()->deviceSessions()
            ->latest('last_activity_at')
            ->limit(50)
            ->get();

        $deviceItems = [];
        foreach ($devices as $device) {
            $deviceItems[] = [
                'id' => $device->id,
                'device_name' => $device->device_name ?: 'Unknown device',
                'browser' => null,
                'platform' => $device->platform,
                'ip_address' => $device->ip_address,
                'last_activity_diff' => $device->last_activity_at->diffForHumans(),
                'revoked_at' => $device->revoked_at?->toIso8601String(),
                'is_current' => $device->id === $currentDeviceId,
            ];
        }

        return Inertia::render('Settings/Devices', [
            'devices' => $deviceItems,
            'currentDeviceId' => $currentDeviceId,
            'meta' => ['title' => 'Active devices'],
        ]);
    }

    public function revoke(
        Request $request,
        int $deviceSession,
        UserDeviceSessionService $deviceSessions,
    ): RedirectResponse {
        $device = $request->user()->deviceSessions()->findOrFail($deviceSession);
        $deviceSessions->revoke($device);

        if ((int) $request->session()->get(UserDeviceSessionService::SESSION_KEY) === $device->getKey()) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
            $deviceSessions->queueExpiredCookie();

            return redirect()->route('public.home');
        }

        return back()->with('success', 'That device has been signed out.');
    }

    public function revokeOthers(Request $request, UserDeviceSessionService $deviceSessions): RedirectResponse
    {
        $currentDeviceId = $request->session()->get(UserDeviceSessionService::SESSION_KEY);
        $deviceSessions->revokeAllForUser((int) $request->user()->getKey(), $currentDeviceId ? (int) $currentDeviceId : null);

        return back()->with('success', 'All other devices have been signed out.');
    }

    public function revokeAll(Request $request, UserDeviceSessionService $deviceSessions): RedirectResponse
    {
        $request->validate([
            'confirmation' => ['required', 'in:LOG OUT ALL DEVICES'],
        ]);

        $deviceSessions->revokeAllForUser((int) $request->user()->getKey());
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        $deviceSessions->queueExpiredCookie();

        return redirect()->route('public.home');
    }
}
