<div style="max-width:960px;margin:0 auto;display:flex;flex-direction:column;gap:18px">
    <div style="display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap">
        <div>
            <div style="font-size:12px;color:#5B6460;font-weight:600;text-transform:uppercase;letter-spacing:.06em">Inbox</div>
            <h1 style="margin:2px 0 0;font-size:24px;font-weight:700;color:#101814">Notifications</h1>
            <p style="margin:2px 0 0;font-size:13px;color:#5B6460">
                {{ $unreadCount }} unread notification{{ $unreadCount === 1 ? '' : 's' }}
            </p>
        </div>
        @if($unreadCount > 0)
            <form method="POST" action="{{ route('notifications.read-all') }}" style="margin:0">
                @csrf
                <button
                    type="submit"
                    style="min-height:40px;padding:0 16px;border-radius:8px;border:1px solid #D3D9D5;background:#fff;color:#17603F;font:inherit;font-size:13.5px;font-weight:600;cursor:pointer"
                >
                    Mark all as read
                </button>
            </form>
        @endif
    </div>

    <div style="display:flex;gap:8px;border-bottom:1px solid #E3E7E4;padding-bottom:8px">
        <a
            href="{{ route('notifications.index', ['filter' => 'all']) }}"
            style="min-height:36px;display:inline-flex;align-items:center;padding:0 14px;border-radius:999px;font-size:13px;font-weight:600;text-decoration:none;{{ $filter === 'all' ? 'background:#17603F;color:#fff;' : 'background:#fff;border:1px solid #D3D9D5;color:#1B2420;' }}"
        >
            All
        </a>
        <a
            href="{{ route('notifications.index', ['filter' => 'unread']) }}"
            style="min-height:36px;display:inline-flex;align-items:center;gap:6px;padding:0 14px;border-radius:999px;font-size:13px;font-weight:600;text-decoration:none;{{ $filter === 'unread' ? 'background:#17603F;color:#fff;' : 'background:#fff;border:1px solid #D3D9D5;color:#1B2420;' }}"
        >
            <span>Unread</span>
            @if($unreadCount > 0)
                <span style="padding:1px 7px;border-radius:999px;font-size:11px;{{ $filter === 'unread' ? 'background:rgba(255,255,255,.22);color:#fff;' : 'background:#EEF1EF;color:#101814;' }}">{{ $unreadCount }}</span>
            @endif
        </a>
    </div>

    <div style="background:#fff;border:1px solid #E3E7E4;border-radius:12px;overflow:hidden">
        @forelse($notifications as $item)
            <div style="padding:16px 20px;border-bottom:1px solid #EEF1EF;display:flex;align-items:flex-start;justify-content:space-between;gap:16px;flex-wrap:wrap;{{ $item->read_at === null ? 'background:#F4FAF6;' : '' }}">
                <div style="flex:1;min-width:240px">
                    <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap">
                        @if($item->read_at === null)
                            <span aria-label="Unread" style="width:8px;height:8px;border-radius:50%;background:#17603F;display:inline-block"></span>
                        @endif
                        <span style="font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.06em;padding:2px 8px;border-radius:999px;background:#EEF1EF;color:#3B4540">
                            {{ $item->category }}
                        </span>
                        <span style="font-size:12px;color:#5B6460">{{ $item->created_at?->diffForHumans() }}</span>
                    </div>
                    <h2 style="margin:6px 0 2px;font-size:15px;font-weight:600;color:#101814">{{ $item->title }}</h2>
                    <p style="margin:0;font-size:13.5px;color:#46504A;line-height:1.45">{{ $item->body }}</p>
                </div>

                <div style="display:flex;align-items:center;gap:8px;flex-shrink:0">
                    @if($item->action_url)
                        <a
                            href="{{ route('notifications.open', $item) }}"
                            style="min-height:36px;display:inline-flex;align-items:center;padding:0 12px;border-radius:8px;background:#17603F;color:#fff;font-size:13px;font-weight:600;text-decoration:none"
                        >
                            Open
                        </a>
                    @endif
                    @if($item->read_at === null)
                        <form method="POST" action="{{ route('notifications.read', $item) }}" style="margin:0">
                            @csrf
                            <button
                                type="submit"
                                style="min-height:36px;padding:0 12px;border-radius:8px;border:1px solid #D3D9D5;background:#fff;color:#1B2420;font:inherit;font-size:13px;font-weight:600;cursor:pointer"
                            >
                                Mark as read
                            </button>
                        </form>
                    @endif
                </div>
            </div>
        @empty
            <div style="padding:48px 20px;text-align:center">
                <div style="font-size:15px;font-weight:600;color:#101814">No notifications found</div>
                <p style="margin:4px 0 0;font-size:13px;color:#5B6460">
                    {{ $filter === 'unread' ? 'You have read all your notifications.' : 'Relevant updates and alerts will appear here.' }}
                </p>
            </div>
        @endforelse
    </div>

    @if($notifications instanceof \Illuminate\Pagination\LengthAwarePaginator && $notifications->hasPages())
        <div>{{ $notifications->links() }}</div>
    @endif
</div>
