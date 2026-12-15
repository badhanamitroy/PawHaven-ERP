<x-layouts::admin :title="$isCentralAdmin ? __('Adoption Case Management') : __('Branch Adoption Coordination')">
    <div class="flex flex-col gap-6 max-w-7xl mx-auto">
        @if (session('success'))
            <div role="status" class="rounded-2xl border border-emerald-200 bg-emerald-50 p-4 text-sm font-semibold text-emerald-900">
                {{ session('success') }}
            </div>
        @endif

        <header class="rounded-3xl border border-[#202820]/10 bg-white p-6 sm:p-8 shadow-xs flex flex-wrap items-center justify-between gap-4">
            <div>
                <div class="text-xs font-semibold uppercase tracking-wider text-[#5B6460]">
                    {{ $isCentralAdmin ? 'Central Admin • Company-Wide Oversight' : 'Branch Manager • Assigned Branch Coordination' }}
                </div>
                <h1 class="text-2xl font-bold tracking-tight text-[#173F32] mt-1">
                    Coordinator-Mediated Adoption Cases
                </h1>
                <p class="text-xs sm:text-sm text-[#5B6460] mt-1">
                    Manage owner and applicant channels separately, record internal notes, and coordinate ethical adoptions.
                </p>
            </div>
        </header>

        {{-- Filters --}}
        <form method="GET" action="{{ route('admin.adoption-cases.index') }}" class="rounded-2xl border border-[#202820]/10 bg-white p-4 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-3">
            @if ($isCentralAdmin)
                <select name="branch_id" class="rounded-xl border border-[#202820]/15 bg-[#FAF8F2] px-3 py-2 text-xs">
                    <option value="">All Branches</option>
                    @foreach ($branches as $branch)
                        <option value="{{ $branch->id }}" @selected((int) request('branch_id') === (int) $branch->id)>{{ $branch->name }}</option>
                    @endforeach
                </select>
                <select name="coordinator_id" class="rounded-xl border border-[#202820]/15 bg-[#FAF8F2] px-3 py-2 text-xs">
                    <option value="">All Coordinators</option>
                    @foreach ($coordinators as $coord)
                        <option value="{{ $coord->id }}" @selected((int) request('coordinator_id') === (int) $coord->id)>{{ $coord->name }}</option>
                    @endforeach
                </select>
            @endif

            <select name="status" class="rounded-xl border border-[#202820]/15 bg-[#FAF8F2] px-3 py-2 text-xs">
                <option value="">All Statuses</option>
                @foreach ($statuses as $st)
                    <option value="{{ $st->value }}" @selected(request('status') === $st->value)>{{ ucfirst($st->value) }}</option>
                @endforeach
            </select>

            <input type="date" name="date_from" value="{{ request('date_from') }}" class="rounded-xl border border-[#202820]/15 bg-[#FAF8F2] px-3 py-2 text-xs" aria-label="From date">
            <input type="date" name="date_to" value="{{ request('date_to') }}" class="rounded-xl border border-[#202820]/15 bg-[#FAF8F2] px-3 py-2 text-xs" aria-label="To date">

            <button type="submit" class="rounded-xl bg-[#245C45] text-white text-xs font-semibold px-4 py-2 hover:bg-[#173F32]">
                Filter Cases
            </button>
        </form>

        {{-- Cases Table --}}
        <section class="rounded-3xl border border-[#202820]/10 bg-white p-6 shadow-xs overflow-x-auto">
            @if ($cases->isEmpty())
                <div class="py-10 text-center text-sm text-[#5B6460]">
                    No adoption cases match the current scope/filters.
                </div>
            @else
                <table class="w-full text-left text-xs">
                    <thead>
                        <tr class="border-b border-[#202820]/10 text-[#5B6460] uppercase">
                            <th class="py-3 pr-4">Case #</th>
                            <th class="py-3 pr-4">Listing</th>
                            <th class="py-3 pr-4">Branch</th>
                            <th class="py-3 pr-4">Coordinator</th>
                            <th class="py-3 pr-4">Status</th>
                            <th class="py-3 text-right">Action</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-[#202820]/10">
                        @foreach ($cases as $case)
                            <tr>
                                <td class="py-3 pr-4 font-bold text-[#245C45]">{{ $case->inquiry_number }}</td>
                                <td class="py-3 pr-4 font-semibold text-[#101814]">{{ $case->petListing?->title }}</td>
                                <td class="py-3 pr-4 text-[#5B6460]">{{ $case->branch?->name ?? 'Unassigned Branch' }}</td>
                                <td class="py-3 pr-4 text-[#5B6460]">{{ $case->assignedCoordinator?->name ?? 'Unassigned' }}</td>
                                <td class="py-3 pr-4">
                                    <span class="px-2.5 py-1 rounded-full bg-[#FAF8F2] border border-[#202820]/15 font-semibold">
                                        {{ ucfirst($case->status->value) }}
                                    </span>
                                </td>
                                <td class="py-3 text-right">
                                    <a href="{{ route('admin.adoption-cases.show', $case) }}" class="px-3 py-1.5 rounded-lg bg-[#245C45] text-white font-semibold hover:bg-[#173F32]">
                                        Open Case &rarr;
                                    </a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>

                <div class="mt-4">
                    {{ $cases->links() }}
                </div>
            @endif
        </section>
    </div>
</x-layouts::admin>
