<x-auth title="Buat akun baru" subtitle="Lengkapi data di bawah untuk mendaftar." :settings="$settings">
    <form action="{{ route('register.store') }}" method="POST" class="form-stack">
        @csrf
        <div class="field">
            <label for="name">Nama lengkap</label>
            <input name="name" id="name" autocomplete="name" value="{{ old('name') }}" required autofocus maxlength="100">
        </div>
        <div class="field">
            <label for="email">Email</label>
            <input type="email" name="email" id="email" placeholder="nama@contoh.com" autocomplete="email" value="{{ old('email') }}" required>
        </div>
        <x-password />
        <x-password name="password_confirmation" label="Konfirmasi kata sandi" />
        <button class="btn primary large" type="submit">Daftar <i class="fa-solid fa-arrow-right"></i></button>
    </form>
    <p class="mt-6 text-center text-sm">Sudah punya akun? <a class="link" href="{{ route('login') }}">Masuk</a></p>
</x-auth>
