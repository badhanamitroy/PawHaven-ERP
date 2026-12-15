<x-layouts::app :title="__('Seller Dashboard')">
    <style>
        .sd-wrap { display: flex; flex-direction: column; gap: 20px; }
        .sd-card { background: #fff; border: 1px solid #E3E7E4; border-radius: 10px; box-shadow: 0 1px 2px rgba(16,24,20,.04); }
        .sd-btn { display: inline-flex; align-items: center; gap: 8px; min-height: 44px; padding: 0 18px; border-radius: 8px; font-size: 14px; font-weight: 600; box-sizing: border-box; text-decoration: none; }
        .sd-btn:hover { text-decoration: none; }
        .sd-pillb { display: inline-flex; align-items: center; gap: 6px; padding: 4px 10px; border-radius: 999px; background: #E3F3E9; color: #14573A; font-size: 12px; font-weight: 600; }
        .sd-pillb i { width: 7px; height: 7px; border-radius: 50%; background: #1F9D5C; display: inline-block; }
        .sd-k5 { display: grid; grid-template-columns: repeat(5, 1fr); gap: 16px; }
        .sd-k3 { display: grid; grid-template-columns: repeat(3, 1fr); gap: 16px; }
        @media(max-width: 1200px) { .sd-k5 { grid-template-columns: repeat(3, 1fr); } }
        @media(max-width: 800px) { .sd-k5, .sd-k3 { grid-template-columns: 1fr 1fr; } }
        @media(max-width: 520px) { .sd-k5, .sd-k3 { grid-template-columns: 1fr; } }
        .sd-stat { padding: 18px 20px; display: flex; flex-direction: column; }
        .sd-stat .k { font-size: 12px; letter-spacing: .06em; color: #5B6460; font-weight: 600; text-transform: uppercase; }
        .sd-stat .v { font-size: 30px; font-weight: 700; margin: 6px 0 4px; color: #101814; letter-spacing: -.02em; line-height: 1.15; }
        .sd-stat a { font-size: 13px; font-weight: 600; color: #17603F; text-decoration: none; }
        .sd-stat a:hover { text-decoration: underline; }
        .sd-stat .d { font-size: 13px; color: #5B6460; }
        .sd-stat.hot { border-color: #F3D9A8; background: #FFFBF3; }
        .sd-stat.hot .v { color: #8A4B06; }
        .sd-two { display: grid; grid-template-columns: minmax(0, 1fr) 320px; gap: 20px; align-items: start; }
        @media(max-width: 1100px) { .sd-two { grid-template-columns: 1fr; } }
        .sd-hd { display: flex; align-items: flex-start; gap: 12px; padding: 20px 24px 14px; flex-wrap: wrap; }
        .sd-hd h2 { margin: 0; font-size: 17px; font-weight: 700; color: #101814; }
        .sd-hd p { margin: 2px 0 0; font-size: 13px; color: #5B6460; }
        .sd-table { width: 100%; border-collapse: collapse; font-size: 14px; min-width: 620px; }
        .sd-table th { text-align: left; font-size: 11px; letter-spacing: .08em; text-transform: uppercase; color: #5B6460; font-weight: 600; padding: 12px 20px; background: #F4F6F5; border-bottom: 1px solid #E3E7E4; white-space: nowrap; }
        .sd-table td { padding: 14px 20px; border-bottom: 1px solid #EEF1EF; vertical-align: middle; }
        .sd-table tr:last-child td { border-bottom: 0; }
        .sd-s { display: inline-flex; padding: 3px 10px; border-radius: 999px; font-size: 12px; font-weight: 600; white-space: nowrap; }
        .sd-s.new { background: #FFF1DC; color: #8A4B06; }
        .sd-s.processing { background: #EAF2FB; color: #173F7A; }
        .sd-s.payment { background: #F0E8FA; color: #5A2A97; }
        .sd-s.live { background: #E3F3E9; color: #14573A; }
        .sd-s.draft { background: #ECEEED; color: #46504A; }
        .sd-s.review { background: #FDECEA; color: #9B1C12; }
        .sd-empty { border: 1.5px dashed #D3D9D5; border-radius: 10px; padding: 40px 20px; text-align: center; }
        .sd-empty b { display: block; font-size: 15px; margin-bottom: 4px; color: #101814; }
        .sd-empty span { font-size: 13px; color: #5B6460; }
        .sd-empty .sd-btn { margin-top: 14px; }
        .sd-cl { display: flex; flex-direction: column; }
        .sd-ci { display: flex; align-items: center; gap: 12px; padding: 12px 0; border-bottom: 1px solid #EEF1EF; font-size: 14px; }
        .sd-ci:last-child { border-bottom: 0; }
        .sd-ck { width: 24px; height: 24px; border-radius: 50%; border: 2px solid #C4CCC7; display: flex; align-items: center; justify-content: center; flex: none; color: #fff; }
        .sd-ci.done .sd-ck { background: #17603F; border-color: #17603F; }
        .sd-ci.done span.t { color: #5B6460; text-decoration: line-through; }
        .sd-bar2 { height: 8px; border-radius: 99px; background: #E3E7E4; overflow: hidden; }
        .sd-bar2 > i { display: block; height: 100%; background: #17603F; transition: width .25s; }
    </style>

    @php
        $doneSteps = collect($gettingStarted)->where('done', true)->count();
        $totalSteps = count($gettingStarted);
        $progressPct = $totalSteps > 0 ? round(($doneSteps / $totalSteps) * 100) : 0;
    @endphp

    <div class="sd-wrap">
        {{-- Flash Messages --}}
        @if (session('success'))
            <div style="border-radius:10px;border:1px solid #9BCFB0;background:#E3F3E9;padding:12px 16px;font-size:13.5px;font-weight:600;color:#14573A">
                {{ session('success') }}
            </div>
        @endif
        @if (session('error'))
            <div style="border-radius:10px;border:1px solid #F7C7C3;background:#FDECEA;padding:12px 16px;font-size:13.5px;font-weight:600;color:#9B1C12">
                {{ session('error') }}
            </div>
        @endif
        @if (! $marketplaceEnabled)
            <div style="border-radius:10px;border:1px solid #F3D9A8;background:#FFFBF3;padding:12px 16px;font-size:13px;font-weight:600;color:#8A4B06">
                Marketplace Seller listing creation and new review submissions are currently paused by the Shop Owner. Your existing listings, orders, and earnings history remain preserved.
            </div>
        @endif

        {{-- Welcome Header --}}
        <header class="sd-card" style="padding:24px 28px;display:flex;align-items:center;gap:16px;flex-wrap:wrap">
            <div style="flex:1;min-width:260px">
                <span class="sd-pillb"><i></i>Seller portal &middot; Verified marketplace seller</span>
                <h1 style="margin:10px 0 2px;font-size:28px;font-weight:700;letter-spacing:-.02em;color:#101814">
                    Hello, {{ auth()->user()->name }}!
                </h1>
                <div style="font-size:14px;color:#5B6460">
                    Here's what's happening with your shop today.
                </div>
            </div>
            <div style="display:flex;gap:8px;flex-wrap:wrap">
                <a class="sd-btn" href="{{ route('seller.listings.create') }}" style="background:#17603F;color:#fff">
                    + Create New Listing
                </a>
                <a class="sd-btn" href="{{ route('listings.index') }}" style="background:#fff;border:1px solid #D3D9D5;color:#1B2420">
                    Browse Marketplace &rarr;
                </a>
            </div>
        </header>

        {{-- 5-Card Activity KPIs --}}
        <section class="sd-k5" aria-label="Activity">
            <div class="sd-card sd-stat {{ $metrics['new_requests'] > 0 ? 'hot' : '' }}">
                <div class="k">New Requests</div>
                <div class="v">{{ $metrics['new_requests'] }}</div>
                <a href="{{ route('seller.requests.index', ['status' => 'pending']) }}">Awaiting response &rarr;</a>
            </div>
            <div class="sd-card sd-stat">
                <div class="k">Awaiting Action</div>
                <div class="v">{{ $metrics['awaiting_action'] }}</div>
                <a href="{{ route('seller.requests.index', ['status' => 'awaiting']) }}">Pending &amp; processing &rarr;</a>
            </div>
            <div class="sd-card sd-stat {{ $metrics['pending_payment'] > 0 ? 'hot' : '' }}">
                <div class="k">Payment Verification</div>
                <div class="v">{{ $metrics['pending_payment'] }}</div>
                <a href="{{ route('seller.requests.index', ['payment' => 'pending']) }}">Requires verification &rarr;</a>
            </div>
            <div class="sd-card sd-stat">
                <div class="k">Live &amp; Published</div>
                <div class="v">{{ $metrics['active_listings'] }}</div>
                <a href="{{ route('seller.listings.index', ['status' => 'published']) }}">Total Listings: {{ $metrics['total_listings'] }} &rarr;</a>
            </div>
            <div class="sd-card sd-stat {{ $metrics['attention_listings'] > 0 ? 'hot' : '' }}">
                <div class="k">Pending Review</div>
                <div class="v">{{ $metrics['attention_listings'] }}</div>
                <a href="{{ route('seller.listings.index', ['status' => 'attention']) }}">Needs attention &rarr;</a>
            </div>
        </section>

        {{-- 3-Card Performance Metrics --}}
        <section class="sd-k3" aria-label="Performance">
            <div class="sd-card sd-stat">
                <div class="k">Verified seller earnings</div>
                <div class="v">{{ $currency }} {{ number_format($metrics['earnings_minor'] / 100, 2) }}</div>
                <div class="d">Confirmed paid marketplace orders</div>
            </div>
            <div class="sd-card sd-stat">
                <div class="k">Completed handovers</div>
                <div class="v">{{ $metrics['completed_orders'] }}</div>
                <div class="d">Delivered purchase &amp; adoption requests</div>
            </div>
            <div class="sd-card sd-stat">
                <div class="k">Adoption inquiries</div>
                <div class="v">{{ $metrics['inquiries_count'] }}</div>
                <div class="d">Total adoption &amp; rescue applications</div>
            </div>
        </section>

        {{-- Main Two-Column Content --}}
        <div class="sd-two">
            <div style="display:flex;flex-direction:column;gap:20px;min-width:0">
                {{-- Incoming Purchase & Adoption Requests --}}
                <section class="sd-card" style="overflow:hidden">
                    <div class="sd-hd">
                        <div style="flex:1">
                            <h2>Incoming purchase &amp; adoption requests</h2>
                            <p>Requests submitted by verified customers for your pet listings.</p>
                        </div>
                        <a href="{{ route('seller.requests.index') }}" style="font-size:13px;font-weight:600;white-space:nowrap;color:#17603F;text-decoration:none">
                            View all requests ({{ $metrics['awaiting_action'] + $metrics['new_requests'] }}) &rarr;
                        </a>
                    </div>

                    @if($recentRequests->isEmpty())
                        <div style="padding:0 24px 24px">
                            <div class="sd-empty">
                                <b>No requests yet</b>
                                <span>When customers request your pets, they will appear here.</span>
                            </div>
                        </div>
                    @else
                        <div style="overflow-x:auto">
                            <table class="sd-table">
                                <thead>
                                    <tr>
                                        <th>Request #</th>
                                        <th>Customer</th>
                                        <th>Pet / Subject</th>
                                        <th>Status</th>
                                        <th>Payment</th>
                                        <th>Received</th>
                                        <th style="text-align:right">Action</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach($recentRequests as $order)
                                        @php
                                            $reqBadge = match ($order->status) {
                                                \App\Enums\OrderStatus::Pending => 'new',
                                                \App\Enums\OrderStatus::Processing, \App\Enums\OrderStatus::Shipped => 'processing',
                                                \App\Enums\OrderStatus::Delivered => 'live',
                                                \App\Enums\OrderStatus::Cancelled => 'review',
                                                default => 'draft',
                                            };
                                        @endphp
                                        <tr>
                                            <td style="font-family:ui-monospace,Menlo,monospace;font-weight:600;color:#17603F">
                                                <a href="{{ route('seller.requests.show', $order) }}" style="color:#17603F;text-decoration:none">
                                                    #{{ $order->order_number }}
                                                </a>
                                            </td>
                                            <td style="font-weight:600;color:#101814">
                                                {{ $order->customer_name }}
                                                <div style="font-size:12px;font-weight:400;color:#5B6460">{{ $order->customer_phone }}</div>
                                            </td>
                                            <td>{{ $order->items->first()?->product_name ?? ($order->petListing?->title ?? 'Pet Request') }}</td>
                                            <td><span class="sd-s {{ $reqBadge }}">{{ $order->status->label() }}</span></td>
                                            <td>
                                                <span class="sd-s {{ $order->payment_status === \App\Enums\PaymentStatus::Paid ? 'live' : 'payment' }}">
                                                    {{ $order->payment_status->label() }}
                                                </span>
                                            </td>
                                            <td style="color:#5B6460;white-space:nowrap">{{ $order->created_at->format('M d, Y') }}</td>
                                            <td style="text-align:right">
                                                <a href="{{ route('seller.requests.show', $order) }}" style="font-size:13px;font-weight:600;color:#17603F">Manage &rarr;</a>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </section>

                {{-- My Pet Listings --}}
                <section class="sd-card" style="overflow:hidden">
                    <div class="sd-hd">
                        <div style="flex:1">
                            <h2>My pet listings</h2>
                            <p>Manage your active listings, drafts and moderation responses.</p>
                        </div>
                        <a href="{{ route('seller.listings.index') }}" style="font-size:13px;font-weight:600;white-space:nowrap;color:#17603F;text-decoration:none">
                            View all listings ({{ $metrics['total_listings'] }}) &rarr;
                        </a>
                    </div>

                    @if($recentListings->isEmpty())
                        <div style="padding:0 24px 24px">
                            <div class="sd-empty">
                                <b>You haven't created any pet listings yet</b>
                                <span>Listings are reviewed by our moderation team before going live.</span><br>
                                <a class="sd-btn" href="{{ route('seller.listings.create') }}" style="background:#17603F;color:#fff">+ Create your first listing</a>
                            </div>
                        </div>
                    @else
                        <div style="overflow-x:auto">
                            <table class="sd-table">
                                <thead>
                                    <tr>
                                        <th>Listing</th>
                                        <th>Category</th>
                                        <th>Price</th>
                                        <th>Status</th>
                                        <th>Updated</th>
                                        <th style="text-align:right">Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach($recentListings as $listing)
                                        @php
                                            $lstBadge = match ($listing->status) {
                                                \App\Enums\PetListingStatus::Published => 'live',
                                                \App\Enums\PetListingStatus::PendingReview => 'new',
                                                \App\Enums\PetListingStatus::Rejected, \App\Enums\PetListingStatus::Removed => 'review',
                                                \App\Enums\PetListingStatus::Paused => 'payment',
                                                default => 'draft',
                                            };
                                        @endphp
                                        <tr>
                                            <td style="font-weight:600;color:#101814">
                                                <div style="display:flex;align-items:center;gap:10px">
                                                    @if($listing->images->isNotEmpty())
                                                        <img src="{{ $listing->images->first()->url() }}" alt="{{ $listing->title }}" style="width:36px;height:36px;border-radius:8px;object-fit:cover;border:1px solid #E3E7E4;flex:none">
                                                    @endif
                                                    <div>
                                                        <a href="{{ route('seller.listings.edit', $listing) }}" style="color:#101814;text-decoration:none">
                                                            {{ $listing->title }}
                                                        </a>
                                                        <div style="font-size:12px;font-weight:400;color:#5B6460">{{ $listing->location }}</div>
                                                    </div>
                                                </div>
                                            </td>
                                            <td>
                                                <div>{{ $listing->petCategory?->name ?? 'Uncategorized' }}</div>
                                                <div style="font-size:12px;color:#5B6460">{{ $listing->breed?->name ?? 'Mixed / Unknown' }}</div>
                                            </td>
                                            <td style="font-weight:600">
                                                @if($listing->listing_type === \App\Enums\PetListingType::Sale && $listing->price_minor)
                                                    {{ $listing->currency }} {{ number_format($listing->price_minor / 100, 2) }}
                                                @else
                                                    <span style="color:#14573A">Free Adoption</span>
                                                @endif
                                            </td>
                                            <td><span class="sd-s {{ $lstBadge }}">{{ ucfirst(str_replace('_', ' ', $listing->status->value)) }}</span></td>
                                            <td style="color:#5B6460;white-space:nowrap">{{ $listing->updated_at->format('M d, Y') }}</td>
                                            <td style="text-align:right;white-space:nowrap">
                                                <a href="{{ route('seller.listings.edit', $listing) }}" style="font-size:13px;font-weight:600;color:#17603F">Edit</a>
                                                @if($listing->status === \App\Enums\PetListingStatus::Published)
                                                    &middot; <a href="{{ route('listings.show', $listing) }}" target="_blank" style="font-size:13px;color:#5B6460">View &rarr;</a>
                                                @endif
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </section>
            </div>

            {{-- Right Column: Getting Started Checklist --}}
            <aside class="sd-card" style="padding:22px;position:sticky;top:20px">
                <h2 style="margin:0;font-size:16px;font-weight:700;color:#101814">Getting started</h2>
                <p style="margin:2px 0 14px;font-size:13px;color:#5B6460">{{ $doneSteps }} of {{ $totalSteps }} steps complete</p>
                <div class="sd-bar2"><i style="width:{{ $progressPct }}%"></i></div>
                <div class="sd-cl" style="margin-top:8px">
                    @foreach($gettingStarted as $step)
                        <div class="sd-ci {{ $step['done'] ? 'done' : '' }}">
                            <span class="sd-ck">
                                @if($step['done'])
                                    <svg viewBox="0 0 24 24" width="13" height="13" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m5 12 5 5 9-10"/></svg>
                                @endif
                            </span>
                            <div style="flex:1">
                                @if(! $step['done'] && $step['url'])
                                    <a href="{{ $step['url'] }}" class="t" style="font-weight:600;color:#101814">{{ $step['title'] }}</a>
                                @else
                                    <span class="t">{{ $step['title'] }}</span>
                                @endif
                                @if(! $step['done'])
                                    <div style="font-size:12.5px;color:#5B6460;margin-top:2px">{{ $step['hint'] }}</div>
                                @endif
                            </div>
                        </div>
                    @endforeach
                </div>
            </aside>
        </div>
    </div>
</x-layouts::app>
