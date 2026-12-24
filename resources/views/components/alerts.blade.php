@if (session('success'))
    <div class="alert success" role="status"><i class="fa-solid fa-circle-check"></i>{{ session('success') }}</div>
@endif
@if ($errors->any())
    <div class="alert error" role="alert">
        <i class="fa-solid fa-circle-exclamation"></i>
        <ul>@foreach ($errors->all() as $message)<li>{{ $message }}</li>@endforeach</ul>
    </div>
@endif
