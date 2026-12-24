@props(['title', 'subtitle', 'settings'])
<x-page :title="$title" class="auth-page">
    <main class="auth-shell">
        <section class="auth-form">
            <x-brand />
            <div class="w-full max-w-sm mx-auto my-auto py-10">
                <h1>{{ $title }}</h1>
                <p class="mt-2 mb-7">{{ $subtitle }}</p>
                <x-alerts />
                {{ $slot }}
            </div>
            @if ($settings->landing_enabled)
                <a class="muted-link" href="{{ route('home') }}"><i class="fa-solid fa-arrow-left"></i> Kembali ke beranda</a>
            @endif
        </section>
        <aside class="auth-art" aria-hidden="true"><x-stack /></aside>
    </main>
</x-page>
