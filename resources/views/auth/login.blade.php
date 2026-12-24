<x-auth title="Selamat datang kembali" subtitle="Masuk untuk melanjutkan ke panel." :settings="$settings">
    <form action="{{ route('login.store') }}" method="POST" class="form-stack">
        @csrf
        <div class="field">
            <label for="email">Email</label>
            <input type="email" name="email" id="email" placeholder="nama@contoh.com" autocomplete="email" value="{{ old('email') }}" required autofocus>
        </div>
        <x-password autocomplete="current-password" />
        <label class="choice"><input type="checkbox" name="remember" value="1" @checked(old('remember'))> Ingat saya</label>
        <button class="btn primary large" type="submit">Masuk <i class="fa-solid fa-arrow-right"></i></button>
    </form>
    @if ($settings->registration_enabled)
        <p class="mt-6 text-center text-sm">Belum punya akun? <a class="link" href="{{ route('register') }}">Daftar</a></p>
    @endif
</x-auth>
