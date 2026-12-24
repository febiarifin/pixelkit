@props(['settings'])
<footer class="site-bottom wrap flex flex-wrap items-center justify-between gap-5 py-8">
    <div class="grid gap-3">
        <x-brand />
        <small>{{ $settings->option('footer','© '.now()->year.' '.$settings->name()) }}</small>
    </div>
    <div class="grid gap-2 text-sm text-muted">
        @if ($settings->option('address'))<span>{{ $settings->option('address') }}</span>@endif
        @if ($settings->option('contact_email'))<a href="mailto:{{ $settings->option('contact_email') }}">{{ $settings->option('contact_email') }}</a>@endif
        @if ($settings->option('phone'))<a href="tel:{{ preg_replace('/[^0-9+]/','',$settings->option('phone')) }}">{{ $settings->option('phone') }}</a>@endif
    </div>
    <div class="flex gap-1">
        @foreach (['instagram','facebook','youtube'] as $network)
            @if ($settings->option($network))
                <a class="icon-btn" href="{{ $settings->option($network) }}" aria-label="{{ ucfirst($network) }}" target="_blank" rel="noopener noreferrer"><i class="fa-brands fa-{{ $network }} text-lg"></i></a>
            @endif
        @endforeach
    </div>
</footer>
