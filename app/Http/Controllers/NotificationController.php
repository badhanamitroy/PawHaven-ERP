<?php

namespace App\Http\Controllers;

use App\Models\InAppNotification;
use App\Models\User;
use App\Services\BusinessAccessService;
use App\Services\InAppNotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class NotificationController extends Controller
{
    public function index(
        Request $request,
        BusinessAccessService $businessAccess,
    ): View|RedirectResponse {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        if ($user->isCustomer()) {
            return redirect(route('dashboard').'#notifications');
        }

        $filter = $request->query('filter', 'all') === 'unread' ? 'unread' : 'all';

        if (! Schema::hasTable('in_app_notifications')) {
            $notifications = collect();
            $unreadCount = 0;
        } else {
            $baseQuery = InAppNotification::query()->visibleTo($user, $businessAccess);
            $unreadCount = (clone $baseQuery)->whereNull('read_at')->count();

            $notifications = (clone $baseQuery)
                ->when($filter === 'unread', fn ($query) => $query->whereNull('read_at'))
                ->latest('id')
                ->paginate(20)
                ->withQueryString();
        }

        $view = ($user->isAdmin() || $businessAccess->hasBusinessAccess($user))
            ? 'notifications.admin'
            : 'notifications.app';

        return view($view, compact('notifications', 'unreadCount', 'filter'));
    }

    public function feed(
        Request $request,
        InAppNotificationService $notifications,
    ): JsonResponse {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return response()->json($notifications->feedFor($user));
    }

    public function markRead(
        Request $request,
        InAppNotification $notification,
        InAppNotificationService $notifications,
    ): JsonResponse|RedirectResponse {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        abort_unless($notifications->markAsRead($user, $notification), 404);

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'unread_count' => $notifications->feedFor($user)['unread_count'],
            ]);
        }

        return back()->with('success', 'Notification marked as read.');
    }

    public function markAllRead(
        Request $request,
        InAppNotificationService $notifications,
    ): JsonResponse|RedirectResponse {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        $notifications->markAllAsRead($user);

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'unread_count' => 0,
            ]);
        }

        return back()->with('success', 'All notifications marked as read.');
    }

    public function open(
        Request $request,
        InAppNotification $notification,
        InAppNotificationService $notifications,
    ): RedirectResponse {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        abort_unless($notifications->markAsRead($user, $notification), 404);

        return redirect($notifications->safeResolveActionUrl($notification, $user));
    }
}
