@props(['title','description'=>null,'accent'=>null,'private'=>false,'share'=>null])
@php
    $site = \App\Models\SiteSetting::current();
    $description ??= $site->option('meta_description');
    $accent ??= $site->option('accent','#345bfa');
    $color = preg_match('/\A#[0-9a-f]{6}\z/i',$accent) ? $accent : '#345bfa';
    [$r,$g,$b] = sscanf($color, '#%02x%02x%02x');
    $foreground = ($r * 299 + $g * 587 + $b * 114) > 150000 ? '#101a35' : '#fff';
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="{{ $color }}">
    @if ($description)<meta name="description" content="{{ $description }}">@endif
    @if ($private || ! $site->option('allow_index',true))<meta name="robots" content="noindex,nofollow">@endif
    <title>{{ $title }} · {{ $site->name() }}</title>
    @if ($share && ! $private)
        <link rel="canonical" href="{{ $share['url'] }}">
        <meta property="og:url" content="{{ $share['url'] }}">
        <meta property="og:type" content="{{ $share['type'] }}">
        <meta property="og:site_name" content="{{ $site->name() }}">
        <meta property="og:title" content="{{ $title }}">
        <meta name="twitter:title" content="{{ $title }}">
        <meta name="twitter:card" content="{{ $share['image'] ? 'summary_large_image' : 'summary' }}">
        @if ($description)
            <meta property="og:description" content="{{ $description }}">
            <meta name="twitter:description" content="{{ $description }}">
        @endif
        @if ($share['image'])
            <meta property="og:image" content="{{ $share['image'] }}">
            <meta property="og:image:alt" content="{{ $title }}">
            <meta name="twitter:image" content="{{ $share['image'] }}">
        @endif
    @endif
    <link rel="icon" href="{{ $site->assetUrl('favicon') }}">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <style>:root { --color-brand: {{ $color }}; --brand-foreground: {{ $foreground }}; }</style>
</head>
<body {{ $attributes }}>
    {{ $slot }}
</body>
</html>
