@php($isSeller = request()->routeIs('seller.*'))

<x-layouts::app.sidebar :title="$title ?? null">
    @if($isSeller)
        <flux:main>
            {{ $slot }}
        </flux:main>
    @else
        <main class="cp-main">
            {{ $slot }}
        </main>
    @endif
</x-layouts::app.sidebar>
