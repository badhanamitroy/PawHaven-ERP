<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full">
    <head>
        <meta charset="utf-8" />
        <meta name="viewport" content="width=device-width, initial-scale=1.0" />
        @php
            $brandName = (string) \App\Facades\Settings::get('brand.name', config('app.name', 'PawHaven'));
            $meta = $page['props']['meta'] ?? [];
            $metaTitle = $meta['title'] ?? null;
            $fullTitle = filled($metaTitle) ? $metaTitle.' - '.$brandName : $brandName;
            $description = $meta['description'] ?? 'PawHaven — Pet Shop, Adoption & Marketplace.';
            $canonical = $meta['canonical'] ?? url()->current();
            $ogType = $meta['og_type'] ?? 'website';
            $ogImage = $meta['og_image'] ?? null;
        @endphp

        <title inertia>{{ $fullTitle }}</title>
        <meta name="description" content="{{ $description }}" />
        <link rel="canonical" href="{{ $canonical }}" />

        <meta property="og:site_name" content="{{ $brandName }}" />
        <meta property="og:title" content="{{ $fullTitle }}" />
        <meta property="og:description" content="{{ $description }}" />
        <meta property="og:type" content="{{ $ogType }}" />
        <meta property="og:url" content="{{ $canonical }}" />
        @if(filled($ogImage))
            <meta property="og:image" content="{{ $ogImage }}" />
        @endif

        @include('partials.favicon')
        <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap">

        @viteReactRefresh
        @vite(['resources/css/app.css', 'resources/js/app.tsx'])
        @include('partials.appearance-script')
        @inertiaHead
    </head>
    <body class="inertia-app min-h-screen bg-[#faf8f2] text-[#202820] antialiased">
        @inertia
    </body>
</html>
