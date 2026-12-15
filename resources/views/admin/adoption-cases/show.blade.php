<x-layouts::admin :title="'Case ' . $inquiry->inquiry_number">
    <div class="flex flex-col gap-6 max-w-7xl mx-auto">
        @if (session('success'))
            <div role="status" class="rounded-2xl border border-emerald-200 bg-emerald-50 p-4 text-sm font-semibold text-emerald-900">
                {{ session('success') }}
            </div>
        @endif
        @if ($errors->any())
            <div role="alert" class="rounded-2xl border border-rose-200 bg-rose-50 p-4 text-xs text-rose-800">
                <ul class="list-disc list-inside space-y-0.5">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        {{-- Case Header --}}
        <header class="rounded-3xl border border-[#202820]/10 bg-white p-6 shadow-xs flex flex-wrap items-center justify-between gap-4">
            <div>
                <div class="text-xs font-semibold uppercase tracking-wider text-[#5B6460]">
                    <a href="{{ route('admin.adoption-cases.index') }}" class="text-[#245C45] hover:underline">Adoption Cases</a> &bull; {{ $inquiry->inquiry_number }}
                </div>
                <h1 class="text-2xl font-bold text-[#173F32] mt-1">
                    {{ $inquiry->petListing?->title ?? 'Adoption Case' }}
                </h1>
                <div class="flex flex-wrap gap-3 text-xs text-[#5B6460] mt-2">
                    <span><strong>Status:</strong> {{ ucfirst($inquiry->status->value) }}</span>
                    <span>&bull; <strong>Branch:</strong> {{ $inquiry->branch?->name ?? 'Unassigned' }}</span>
                    <span>&bull; <strong>Coordinator:</strong> {{ $inquiry->assignedCoordinator?->name ?? 'Unassigned' }}</span>
                    <span>&bull; <strong>Owner (Customer 1):</strong> {{ $inquiry->petListing?->seller?->name }}</span>
                    <span>&bull; <strong>Applicant (Customer 2):</strong> {{ $inquiry->applicant?->name }}</span>
                </div>
            </div>
        </header>

        {{-- Dual Isolated Coordinator Channels --}}
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
            {{-- Channel 1: Owner <-> Coordinator --}}
            <section class="rounded-3xl border border-[#202820]/10 bg-white p-6 shadow-xs space-y-4">
                <h2 class="text-sm font-bold uppercase tracking-wider text-[#173F32]">
                    Channel 1: Pet Owner &harr; Coordinator ({{ $ownerMessages->count() }})
                </h2>
                <div class="space-y-3 max-h-96 overflow-y-auto pr-1">
                    @forelse ($ownerMessages as $msg)
                        <div class="rounded-2xl border border-[#202820]/10 bg-[#FAF8F2] p-3 text-xs">
                            <div class="font-semibold text-[#173F32] mb-1">
                                {{ $msg->sender?->name }} ({{ $msg->sender_role }}) &middot; {{ $msg->created_at?->format('d M Y, H:i') }}
                            </div>
                            <div class="whitespace-pre-line text-[#202820]">{{ $msg->body }}</div>
                            @if ($inquiry->status->canReply() && $msg->sender_role === 'owner')
                                <form method="POST" action="{{ route('admin.adoption-cases.relay', [$inquiry, $msg]) }}" class="mt-2 pt-2 border-t border-[#202820]/10 flex gap-2">
                                    @csrf
                                    <input type="text" name="body" required value="Coordinator update from pet owner: {{ $msg->body }}" class="flex-1 rounded-lg border border-[#202820]/15 bg-white px-2.5 py-1 text-[11px]">
                                    <button type="submit" class="px-2.5 py-1 rounded-lg bg-[#245C45] text-white text-[11px] font-semibold">Relay to Applicant</button>
                                </form>
                            @endif
                        </div>
                    @empty
                        <p class="text-xs text-[#5B6460]">No messages on Owner channel yet.</p>
                    @endforelse
                </div>

                @if ($inquiry->status->canReply())
                    <form method="POST" action="{{ route('admin.adoption-cases.reply', $inquiry) }}" class="space-y-2 pt-3 border-t border-[#202820]/10">
                        @csrf
                        <input type="hidden" name="channel" value="owner">
                        <textarea name="body" rows="2" required placeholder="Message Pet Owner (Customer 1)..." class="w-full rounded-xl border border-[#202820]/15 bg-[#FAF8F2] p-3 text-xs"></textarea>
                        <button type="submit" class="px-4 py-2 rounded-xl bg-[#245C45] text-white text-xs font-semibold">Send to Pet Owner</button>
                    </form>
                @endif
            </section>

            {{-- Channel 2: Applicant <-> Coordinator --}}
            <section class="rounded-3xl border border-[#202820]/10 bg-white p-6 shadow-xs space-y-4">
                <h2 class="text-sm font-bold uppercase tracking-wider text-[#173F32]">
                    Channel 2: Applicant &harr; Coordinator ({{ $applicantMessages->count() }})
                </h2>
                <div class="space-y-3 max-h-96 overflow-y-auto pr-1">
                    @forelse ($applicantMessages as $msg)
                        <div class="rounded-2xl border border-[#202820]/10 bg-[#FAF8F2] p-3 text-xs">
                            <div class="font-semibold text-[#173F32] mb-1">
                                {{ $msg->sender?->name }} ({{ $msg->sender_role }}) &middot; {{ $msg->created_at?->format('d M Y, H:i') }}
                            </div>
                            <div class="whitespace-pre-line text-[#202820]">{{ $msg->body }}</div>
                            @if ($inquiry->status->canReply() && $msg->sender_role === 'applicant')
                                <form method="POST" action="{{ route('admin.adoption-cases.relay', [$inquiry, $msg]) }}" class="mt-2 pt-2 border-t border-[#202820]/10 flex gap-2">
                                    @csrf
                                    <input type="text" name="body" required value="Coordinator update from applicant: {{ $msg->body }}" class="flex-1 rounded-lg border border-[#202820]/15 bg-white px-2.5 py-1 text-[11px]">
                                    <button type="submit" class="px-2.5 py-1 rounded-lg bg-[#245C45] text-white text-[11px] font-semibold">Relay to Owner</button>
                                </form>
                            @endif
                        </div>
                    @empty
                        <p class="text-xs text-[#5B6460]">No messages on Applicant channel yet.</p>
                    @endforelse
                </div>

                @if ($inquiry->status->canReply())
                    <form method="POST" action="{{ route('admin.adoption-cases.reply', $inquiry) }}" class="space-y-2 pt-3 border-t border-[#202820]/10">
                        @csrf
                        <input type="hidden" name="channel" value="applicant">
                        <textarea name="body" rows="2" required placeholder="Message Applicant (Customer 2)..." class="w-full rounded-xl border border-[#202820]/15 bg-[#FAF8F2] p-3 text-xs"></textarea>
                        <button type="submit" class="px-4 py-2 rounded-xl bg-[#245C45] text-white text-xs font-semibold">Send to Applicant</button>
                    </form>
                @endif
            </section>
        </div>

        {{-- Coordinator Actions & Internal Notes --}}
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
            {{-- Internal Case Notes --}}
            <section class="rounded-3xl border border-[#202820]/10 bg-white p-6 shadow-xs space-y-4">
                <h2 class="text-sm font-bold uppercase tracking-wider text-[#173F32]">
                    Internal Case Notes (Staff / Central Admin Only)
                </h2>
                <div class="space-y-2.5 max-h-64 overflow-y-auto">
                    @forelse ($inquiry->notes as $note)
                        <div class="rounded-xl border border-amber-200 bg-amber-50 p-3 text-xs">
                            <div class="font-semibold text-amber-900">{{ $note->author?->name }} &middot; {{ $note->created_at?->format('d M Y, H:i') }}</div>
                            <div class="text-amber-950 mt-1 whitespace-pre-line">{{ $note->body }}</div>
                        </div>
                    @empty
                        <p class="text-xs text-[#5B6460]">No internal notes recorded.</p>
                    @endforelse
                </div>
                <form method="POST" action="{{ route('admin.adoption-cases.notes.store', $inquiry) }}" class="space-y-2 pt-2 border-t border-[#202820]/10">
                    @csrf
                    <textarea name="body" rows="2" required placeholder="Add private internal coordination note..." class="w-full rounded-xl border border-[#202820]/15 bg-[#FAF8F2] p-3 text-xs"></textarea>
                    <button type="submit" class="px-4 py-2 rounded-xl bg-[#173F32] text-white text-xs font-semibold">Add Internal Note</button>
                </form>
            </section>

            {{-- Coordination Progress, Recommendation & Central Admin Decisions --}}
            <section class="rounded-3xl border border-[#202820]/10 bg-white p-6 shadow-xs space-y-5">
                @if (! $inquiry->status->isTerminal())
                    <div class="space-y-3">
                        <h2 class="text-sm font-bold uppercase tracking-wider text-[#173F32]">Coordination Progress &amp; Recommendation</h2>
                        <div class="flex flex-wrap gap-2">
                            <form method="POST" action="{{ route('admin.adoption-cases.progress', $inquiry) }}">
                                @csrf @method('PATCH')
                                <input type="hidden" name="status" value="reviewing">
                                <button type="submit" class="px-3 py-1.5 rounded-xl border border-[#202820]/15 bg-[#FAF8F2] text-xs font-semibold">Mark Reviewing</button>
                            </form>
                            <form method="POST" action="{{ route('admin.adoption-cases.progress', $inquiry) }}">
                                @csrf @method('PATCH')
                                <input type="hidden" name="status" value="coordinating">
                                <button type="submit" class="px-3 py-1.5 rounded-xl border border-[#202820]/15 bg-[#FAF8F2] text-xs font-semibold">Mark Coordinating</button>
                            </form>
                        </div>

                        <form method="POST" action="{{ route('admin.adoption-cases.recommend', $inquiry) }}" class="space-y-2 pt-2 border-t border-[#202820]/10">
                            @csrf
                            <div class="flex gap-2">
                                <select name="recommended_outcome" required class="rounded-xl border border-[#202820]/15 bg-[#FAF8F2] px-3 py-2 text-xs">
                                    <option value="accept">Recommend Accept</option>
                                    <option value="decline">Recommend Decline</option>
                                </select>
                                <input type="text" name="recommendation_note" required placeholder="Recommendation summary for Central Admin..." class="flex-1 rounded-xl border border-[#202820]/15 bg-[#FAF8F2] px-3 py-2 text-xs">
                            </div>
                            <button type="submit" class="px-4 py-2 rounded-xl bg-[#245C45] text-white text-xs font-semibold">Submit Recommendation</button>
                        </form>
                    </div>
                @endif

                @if ($isCentralAdmin)
                    <div class="space-y-3 pt-4 border-t border-[#202820]/10">
                        <h2 class="text-sm font-bold uppercase tracking-wider text-[#173F32]">Central Admin Controls</h2>
                        <form method="POST" action="{{ route('admin.adoption-cases.assign', $inquiry) }}" class="flex flex-wrap gap-2">
                            @csrf
                            <select name="coordinator_id" class="rounded-xl border border-[#202820]/15 bg-[#FAF8F2] px-3 py-2 text-xs">
                                <option value="">Unassigned</option>
                                @foreach ($eligibleCoordinators as $coord)
                                    <option value="{{ $coord->id }}" @selected((int) $inquiry->assigned_coordinator_id === (int) $coord->id)>{{ $coord->name }}</option>
                                @endforeach
                            </select>
                            <input type="text" name="reason" placeholder="Assignment reason..." class="flex-1 rounded-xl border border-[#202820]/15 bg-[#FAF8F2] px-3 py-2 text-xs">
                            <button type="submit" class="px-4 py-2 rounded-xl bg-[#173F32] text-white text-xs font-semibold">Assign Coordinator</button>
                        </form>

                        @if (! $inquiry->status->isTerminal())
                            <form method="POST" action="{{ route('admin.adoption-cases.decide', $inquiry) }}" class="space-y-2 pt-2">
                                @csrf
                                <input type="text" name="decision_note" placeholder="Final decision note (optional)..." class="w-full rounded-xl border border-[#202820]/15 bg-[#FAF8F2] px-3 py-2 text-xs">
                                <div class="flex flex-wrap gap-2">
                                    <button type="submit" name="decision" value="accepted" class="px-4 py-2 rounded-xl bg-[#245C45] text-white text-xs font-semibold">Accept Application (Final)</button>
                                    <button type="submit" name="decision" value="declined" class="px-4 py-2 rounded-xl border border-rose-200 bg-rose-50 text-rose-700 text-xs font-semibold">Decline Application (Final)</button>
                                    <button type="submit" name="decision" value="closed" class="px-4 py-2 rounded-xl border border-[#202820]/15 bg-[#FAF8F2] text-xs font-semibold">Close Case</button>
                                </div>
                            </form>
                        @endif
                    </div>
                @endif
            </section>
        </div>

        {{-- Assignment History --}}
        @if ($inquiry->assignments->isNotEmpty())
            <section class="rounded-3xl border border-[#202820]/10 bg-white p-6 shadow-xs">
                <h2 class="text-sm font-bold uppercase tracking-wider text-[#173F32] mb-3">Coordinator Assignment History</h2>
                <div class="space-y-2 text-xs text-[#5B6460]">
                    @foreach ($inquiry->assignments as $assignment)
                        <div>
                            {{ $assignment->created_at?->format('d M Y, H:i') }} —
                            <strong>{{ $assignment->previousCoordinator?->name ?? 'Unassigned' }}</strong>
                            &rarr;
                            <strong>{{ $assignment->newCoordinator?->name ?? 'Unassigned' }}</strong>
                            @if($assignment->assignedBy) (by {{ $assignment->assignedBy->name }}) @endif
                            @if($assignment->reason) — {{ $assignment->reason }} @endif
                        </div>
                    @endforeach
                </div>
            </section>
        @endif
    </div>
</x-layouts::admin>
