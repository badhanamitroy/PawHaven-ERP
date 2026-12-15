<x-layouts::admin title="Employee Sales Overview" breadcrumbs="Sales / Employee Desk">
    <main class="ph-main">
        <header class="ph-header">
            <div class="ph-header-title">
                <div class="ph-crumb">Branch Operations / Employee Sales</div>
                <h1 class="ph-h1">Hello, {{ auth()->user()->name }}!</h1>
                <div class="ph-sub">
                    Assigned Branch: <strong>{{ $branch->name }}</strong> ({{ $branch->code }}) &bull; {{ $branch->city }}
                </div>
            </div>
            <div style="display:flex;gap:8px;flex-wrap:wrap">
                <a href="{{ route('admin.sales-desk.index') }}" class="ph-btn ph-btn-primary">Open POS Sales Desk &rarr;</a>
                <a href="{{ route('admin.sales-reports.my') }}" class="ph-btn ph-btn-secondary">View My Sales</a>
            </div>
        </header>

        {{-- Operational Guidance --}}
        <div class="ph-note">
            <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true" style="flex:none;margin-top:1px">
                <circle cx="12" cy="12" r="9"/>
                <path d="M12 11v5M12 8h.01"/>
            </svg>
            <span>
                Every in-store sale recorded through the <strong>Employee Sales Desk</strong> is attributed to your account and <strong>{{ $branch->name }}</strong>. Stock availability and branch pricing are verified at checkout.
            </span>
        </div>

        {{-- Employee Sales Summary KPIs --}}
        <section class="kpis" style="grid-template-columns:repeat(auto-fit, minmax(220px, 1fr))" aria-label="My Sales Summary">
            <div class="card" style="padding:20px">
                <div style="font-size:12px;letter-spacing:.08em;color:#5B6460;font-weight:600">MY POS ORDERS</div>
                <div style="font-size:32px;font-weight:700;margin:10px 0 4px;color:#12392A">{{ $summary['order_count'] }}</div>
                <a href="{{ route('admin.sales-reports.my') }}" style="font-size:13px;font-weight:600">View sales history &rarr;</a>
            </div>

            <div class="card" style="padding:20px">
                <div style="font-size:12px;letter-spacing:.08em;color:#5B6460;font-weight:600">MY SALES VALUE</div>
                <div style="font-size:32px;font-weight:700;margin:10px 0 4px;color:#12392A">
                    {{ $summary['currency'] }} {{ number_format($summary['order_value_minor'] / 100, 2) }}
                </div>
                <div style="font-size:13px;color:#5B6460">Non-cancelled orders</div>
            </div>

            <div class="card" style="padding:20px">
                <div style="font-size:12px;letter-spacing:.08em;color:#5B6460;font-weight:600">VERIFIED COLLECTED</div>
                <div style="font-size:32px;font-weight:700;margin:10px 0 4px;color:#12392A">
                    {{ $summary['currency'] }} {{ number_format($summary['verified_collected_minor'] / 100, 2) }}
                </div>
                <div style="font-size:13px;color:#5B6460">Confirmed receipts</div>
            </div>
        </section>

        {{-- Recent Authorized POS Transactions --}}
        <section class="card" style="overflow:hidden">
            <div style="display:flex;align-items:center;justify-content:space-between;padding:18px 24px;border-bottom:1px solid #E3E7E4;flex-wrap:wrap;gap:8px">
                <div>
                    <h2 style="margin:0;font-size:17px;font-weight:700;color:#101814">Recent POS Transactions</h2>
                    <p style="margin:2px 0 0;font-size:13px;color:#5B6460">Your latest sales recorded at {{ $branch->name }}.</p>
                </div>
                <a href="{{ route('admin.sales-reports.my') }}" style="font-size:13px;font-weight:600">All my sales &rarr;</a>
            </div>

            @if($recentTransactions->isEmpty())
                <div class="ph-empty">
                    <div style="font-weight:600;font-size:15px;color:#101814">No POS sales recorded yet</div>
                    <div style="font-size:13px;color:#5B6460;margin:4px 0 16px">Open the Employee Sales Desk to process your first in-store customer order.</div>
                    <a href="{{ route('admin.sales-desk.index') }}" class="ph-btn ph-btn-primary">Open POS Sales Desk</a>
                </div>
            @else
                <div class="ph-table-wrap">
                    <table class="ph-table">
                        <thead>
                            <tr>
                                <th>Order #</th>
                                <th>Customer</th>
                                <th>Total</th>
                                <th>Status</th>
                                <th>Date</th>
                                <th style="text-align:right">Receipt</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($recentTransactions as $sale)
                                <tr>
                                    <td class="ph-mono" style="font-weight:700;color:#17603F">#{{ $sale->order_number }}</td>
                                    <td>{{ $sale->customer_name }}</td>
                                    <td style="font-weight:600">{{ $sale->currency }} {{ number_format($sale->total_minor / 100, 2) }}</td>
                                    <td><span class="ph-badge ph-badge-neutral">{{ $sale->status->label() }}</span></td>
                                    <td style="color:#5B6460;white-space:nowrap">{{ $sale->created_at?->format('M d, Y H:i') }}</td>
                                    <td style="text-align:right">
                                        <a href="{{ route('admin.sales-reports.my.show', $sale) }}" class="ph-jb">View &rarr;</a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>
    </main>
</x-layouts::admin>
