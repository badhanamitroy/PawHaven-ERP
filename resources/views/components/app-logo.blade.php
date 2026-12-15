@props([
    'sidebar' => false,
])

@php
    $brandName = \App\Facades\Settings::get('brand.name', config('app.name', 'PawHaven'));
    $isSeller = request()->routeIs('seller.*');
@endphp

@if($sidebar)
    <flux:sidebar.brand :name="$brandName" {{ $attributes }}>
        @if($isSeller)
            <x-slot name="logo" class="flex aspect-square size-8 items-center justify-center rounded-md bg-white p-1 shadow-sm border border-black/10">
                <x-app-logo-icon class="size-6 object-contain" />
            </x-slot>
        @else
            <x-slot name="logo" class="flex aspect-square size-[34px] items-center justify-center rounded-lg bg-[#0F2A20] text-white font-bold text-sm">
                {{ strtoupper(substr($brandName, 0, 1)) }}
            </x-slot>
        @endif
    </flux:sidebar.brand>
@else
    <flux:brand :name="$brandName" {{ $attributes }}>
        @if($isSeller)
            <x-slot name="logo" class="flex aspect-square size-8 items-center justify-center rounded-md bg-white p-1 shadow-sm border border-black/10">
                <x-app-logo-icon class="size-6 object-contain" />
            </x-slot>
        @else
            <x-slot name="logo" class="flex aspect-square size-[34px] items-center justify-center rounded-lg bg-[#0F2A20] text-white font-bold text-sm">
                {{ strtoupper(substr($brandName, 0, 1)) }}
            </x-slot>
        @endif
    </flux:brand>
@endif
