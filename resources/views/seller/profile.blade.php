<x-layouts::app :title="__('Seller Store Profile')">
    <div class="flex h-full w-full flex-1 flex-col gap-6 max-w-3xl mx-auto">
        @if (session('success'))
            <div class="rounded-2xl border border-emerald-200 bg-emerald-50 p-4 text-sm text-emerald-800">
                {{ session('success') }}
            </div>
        @endif

        <div class="rounded-3xl border border-[#202820]/10 bg-white p-6 sm:p-8 shadow-xs">
            <div class="inline-flex items-center gap-2 text-xs font-semibold text-[#69736B] uppercase tracking-wider">
                <a href="{{ route('seller.dashboard') }}" class="hover:underline">Seller Dashboard</a>
                <span>&bull;</span>
                <span>Store Profile</span>
            </div>
            <h1 class="text-2xl sm:text-3xl font-bold tracking-tight text-[#173F32] mt-2">
                Marketplace Store Profile
            </h1>
            <p class="text-xs sm:text-sm text-[#69736B] mt-1">
                Manage your public seller name, location, and introduction shown on your pet listings.
            </p>
        </div>

        <form method="POST" action="{{ route('seller.profile.update') }}" class="rounded-3xl border border-[#202820]/10 bg-white p-6 sm:p-8 shadow-xs space-y-5">
            @csrf
            @method('PUT')

            <div>
                <label for="name" class="block text-xs font-bold uppercase tracking-wider text-[#173F32] mb-1.5">
                    Store / Seller Display Name <span class="text-rose-500">*</span>
                </label>
                <input
                    type="text"
                    id="name"
                    name="name"
                    value="{{ old('name', $seller->name) }}"
                    required
                    class="w-full px-4 py-2.5 rounded-xl border border-[#202820]/15 bg-[#FAF8F2] text-sm text-[#202820] focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#245C45]"
                >
                @error('name') <span class="text-xs text-rose-500 block mt-1">{{ $message }}</span> @enderror
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label for="city" class="block text-xs font-bold uppercase tracking-wider text-[#173F32] mb-1.5">
                        City / Region
                    </label>
                    <input
                        type="text"
                        id="city"
                        name="city"
                        value="{{ old('city', $seller->city) }}"
                        placeholder="e.g. Austin, TX"
                        class="w-full px-4 py-2.5 rounded-xl border border-[#202820]/15 bg-[#FAF8F2] text-sm text-[#202820] focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#245C45]"
                    >
                    @error('city') <span class="text-xs text-rose-500 block mt-1">{{ $message }}</span> @enderror
                </div>

                <div>
                    <label for="phone" class="block text-xs font-bold uppercase tracking-wider text-[#173F32] mb-1.5">
                        Contact Phone (Internal / Handover)
                    </label>
                    <input
                        type="text"
                        id="phone"
                        name="phone"
                        value="{{ old('phone', $seller->phone) }}"
                        placeholder="+1 555 0100"
                        class="w-full px-4 py-2.5 rounded-xl border border-[#202820]/15 bg-[#FAF8F2] text-sm text-[#202820] focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#245C45]"
                    >
                    @error('phone') <span class="text-xs text-rose-500 block mt-1">{{ $message }}</span> @enderror
                </div>
            </div>

            <div>
                <label for="bio" class="block text-xs font-bold uppercase tracking-wider text-[#173F32] mb-1.5">
                    About Your Kennel / Rescue / Care Standards
                </label>
                <textarea
                    id="bio"
                    name="bio"
                    rows="4"
                    placeholder="Share your background, care routines, and handover standards..."
                    class="w-full px-4 py-2.5 rounded-xl border border-[#202820]/15 bg-[#FAF8F2] text-sm text-[#202820] focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#245C45]"
                >{{ old('bio', $seller->bio) }}</textarea>
                <p class="text-[11px] text-[#69736B] mt-1">Only your display name, city, and bio are visible on public pet listings. Your email and phone remain private.</p>
                @error('bio') <span class="text-xs text-rose-500 block mt-1">{{ $message }}</span> @enderror
            </div>

            <div class="flex items-center justify-end gap-3 pt-2">
                <a href="{{ route('seller.dashboard') }}" class="px-5 py-2.5 rounded-xl text-xs font-semibold text-[#69736B] hover:text-[#202820]">
                    Back to Dashboard
                </a>
                <button type="submit" class="px-5 py-2.5 rounded-xl text-xs font-semibold text-white bg-[#245C45] hover:bg-[#173F32] transition-colors shadow-xs">
                    Save Store Profile
                </button>
            </div>
        </form>
    </div>
</x-layouts::app>
