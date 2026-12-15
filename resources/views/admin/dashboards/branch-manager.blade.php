<x-layouts::admin title="Branch Operations Overview" breadcrumbs="Branch / Dashboard">
    <main class="ph-main">
        <header class="ph-header">
            <div class="ph-header-title">
                <div class="ph-crumb">Branch Operations / {{ $branch->name }}</div>
                <h1 class="ph-h1">Branch overview &mdash; {{ $branch->name }}</h1>
                <div class="ph-sub">Branch sales, pending orders, inventory alerts, and assigned staff ({{ $branch->code }})</div>
            </div>
            <div style="display:flex;gap:8px;flex-wrap:wrap">
                <a href="{{ route('admin.sales-reports.branch') }}" class="ph-btn ph-btn-primary">Branch Sales Report &rarr;</a>
                <a href="{{ route('admin.fulfilment.index') }}" class="ph-btn ph-btn-secondary">Order Fulfilment</a>
            </div>
        </header>

        {{-- Branch KPIs --}}
        <section class="kpis" aria-label="Branch metrics">
            <div class="card" style="padding:20px">
                <div style="font-size:12px;letter-spacing:.08em;color:#5B6460;font-weight:600">BRANCH SALES</div>
                <div style="font-size:30px;font-weight:700;margin:10px 0 4px;color:#12392A">
                    {{ $summary['currency'] }} {{ number_format($summary['order_value_minor'] / 100, 2) }}
                </div>
                <a href="{{ route('admin.sales-reports.branch') }}" style="font-size:13px;font-weight:600">{{ $summary['order_count'] }} branch orders &rarr;</a>
            </div>

            <div class="card" style="padding:20px">
                <div style="font-size:12px;letter-spacing:.08em;color:#5B6460;font-weight:600">PENDING ORDERS</div>
                <div style="font-size:30px;font-weight:700;margin:10px 0 4px;color:#12392A">{{ $pendingOrdersCount }}</div>
                <a href="{{ route('admin.orders.index', ['status' => 'pending']) }}" style="font-size:13px;font-weight:600;color:#9A4A06">Review branch orders &rarr;</a>
            </div>

            <div class="card" style="padding:20px">
                <div style="font-size:12px;letter-spacing:.08em;color:#5B6460;font-weight:600">INVENTORY ALERTS</div>
                <div style="font-size:30px;font-weight:700;margin:10px 0 4px;color:{{ $lowStockCount > 0 ? '#9B1C12' : '#12392A' }}">{{ $lowStockCount }}</div>
                <a href="{{ route('admin.inventory.index') }}" style="font-size:13px;font-weight:600">Inspect stock &rarr;</a>
            </div>

            <div class="card" style="padding:20px">
                <div style="font-size:12px;letter-spacing:.08em;color:#5B6460;font-weight:600">ASSIGNED STAFF</div>
                <div style="font-size:30px;font-weight:700;margin:10px 0 4px;color:#12392A">{{ $assignedStaff->count() }}</div>
                <a href="{{ route('admin.business.index') }}" style="font-size:13px;font-weight:600">View branch team &rarr;</a>
            </div>
        </section>

        {{-- Two-Column Grid: Pending/Recent Orders & Assigned Staff --}}
        <section class="row2">
            <div class="card" style="padding:24px">
                <div style="display:flex;justify-content:space-between;align-items:baseline">
                    <h2 style="margin:0;font-size:17px;font-weight:700;color:#101814">Recent branch orders</h2>
                    <a href="{{ route('admin.orders.index') }}" style="font-size:13px;font-weight:600">View all &rarr;</a>
                </div>
                <p style="margin:2px 0 16px;font-size:13px;color:#5B6460">Orders scoped to {{ $branch->name }}.</p>

                @if($recentOrders->isEmpty())
                    <div class="ph-empty" style="padding:28px 16px">
                        <div style="font-weight:600;font-size:14px">No branch orders yet</div>
                        <div style="font-size:13px;color:#5B6460;margin-top:4px">Orders assigned to {{ $branch->name }} will appear here.</div>
                    </div>
                @else
                    <div style="display:flex;flex-direction:column">
                        @foreach($recentOrders as $order)
                            <div style="display:flex;align-items:center;justify-content:space-between;padding:12px 0;border-bottom:1px solid #EAEFEA">
                                <div>
                                    <a href="{{ route('admin.orders.show', $order) }}" class="ph-mono" style="font-weight:700;font-size:13.5px;color:#17603F">
                                        #{{ $order->order_number }}
                                    </a>
                                    <div style="color:#5B6460;font-size:12px;margin-top:2px">
                                        {{ $order->customer_name }} &bull; {{ $order->currency }} {{ number_format($order->total_minor / 100, 2) }}
                                    </div>
                                </div>
                                <span class="ph-badge ph-badge-neutral">{{ $order->status->label() }}</span>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>

            <div class="card" style="padding:24px">
                <div style="display:flex;justify-content:space-between;align-items:baseline">
                    <h2 style="margin:0;font-size:17px;font-weight:700;color:#101814">Assigned branch staff</h2>
                    <a href="{{ route('admin.business.index') }}" style="font-size:13px;font-weight:600">Manage &rarr;</a>
                </div>
                <p style="margin:2px 0 16px;font-size:13px;color:#5B6460">Active team members in {{ $branch->name }}.</p>

                @if($assignedStaff->isEmpty())
                    <div class="ph-empty" style="padding:28px 16px">
                        <div style="font-weight:600;font-size:14px">No staff assigned</div>
                        <div style="font-size:13px;color:#5B6460;margin-top:4px">Active branch managers and employee sellers appear here.</div>
                    </div>
                @else
                    <div style="display:flex;flex-direction:column">
                        @foreach($assignedStaff as $member)
                            <div style="display:flex;align-items:center;justify-content:space-between;padding:12px 0;border-bottom:1px solid #EAEFEA">
                                <div>
                                    <div style="font-weight:600;font-size:13.5px;color:#101814">{{ $member->user?->name ?? 'Staff' }}</div>
                                    <div style="color:#5B6460;font-size:12px">{{ $member->user?->email }}</div>
                                </div>
                                <span class="ph-badge {{ $member->role === 'manager' ? 'ph-badge-info' : 'ph-badge-success' }}">
                                    {{ $member->role === 'manager' ? 'Branch Manager' : 'Employee Seller' }}
                                </span>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>
        </section>

        {{-- Recent Branch Activity --}}
        <section class="card" style="padding:24px">
            <div style="display:flex;justify-content:space-between;align-items:baseline">
                <h2 style="margin:0;font-size:17px;font-weight:700;color:#101814">Recent branch activity</h2>
                <a href="{{ route('admin.audit-logs.index') }}" style="font-size:13px;font-weight:600">Full audit trail &rarr;</a>
            </div>
            <p style="margin:2px 0 12px;font-size:13px;color:#5B6460">Operational events logged for {{ $branch->name }}.</p>

            @if($recentAuditLogs->isEmpty())
                <div class="ph-empty" style="padding:20px">
                    <div style="font-size:13px;color:#5B6460">No branch activity logs recorded yet.</div>
                </div>
            @else
                <div style="display:flex;flex-direction:column">
                    @foreach($recentAuditLogs as $log)
                        <div style="display:flex;align-items:center;justify-content:space-between;padding:10px 0;border-bottom:1px solid #EAEFEA;font-size:13px;gap:12px">
                            <div style="display:flex;align-items:center;gap:10px;min-width:0">
                                <span class="ph-mono" style="font-size:11px;font-weight:700;color:#17603F;padding:2px 6px;border-radius:4px;background:#EEF5F0;border:1px solid #C9D8CF">{{ $log->action }}</span>
                                <span style="color:#1B2420">{{ $log->description }}</span>
                            </div>
                            <div style="font-size:11px;color:#5B6460;flex-shrink:0">{{ $log->user->name ?? 'System' }} &bull; {{ $log->created_at?->diffForHumans() }}</div>
                        </div>
                    @endforeach
                </div>
            @endif
        </section>
    </main>
</x-layouts::admin>
