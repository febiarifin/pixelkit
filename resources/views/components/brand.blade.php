@php($brand = \App\Models\SiteSetting::current())
<a href="{{ route('home') }}" class="brand">
    <img src="{{ $brand->assetUrl('logo') }}" width="36" height="36" alt="">
    <span>{{ $brand->name() }}</span>
</a>
