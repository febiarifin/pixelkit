<x-panel title="Profil saya" subtitle="Informasi akun dan keamanan">
    <div class="grid xl:grid-cols-3 gap-6 items-start">
        <section class="card p-6 wrap-anywhere">
            <x-avatar :user="auth()->user()" />
            <h2 class="mt-4">{{ auth()->user()->name }}</h2>
            <p class="mt-1 mb-4">{{ auth()->user()->email }}</p>
            <span class="pill blue">{{ auth()->user()->role->name }}</span>
        </section>
        @can('edit-profile')
            <form class="card form-stack p-6 xl:col-span-2" method="POST" action="{{ route('profile.password') }}">
                @csrf
                @method('PUT')
                <h2>Ubah kata sandi</h2>
                <x-password name="current_password" autocomplete="current-password" label="Kata sandi saat ini" />
                <x-password label="Kata sandi baru" />
                <x-password name="password_confirmation" label="Konfirmasi kata sandi baru" />
                <button class="btn primary justify-self-start" type="submit">Simpan kata sandi</button>
            </form>
        @endcan
    </div>
</x-panel>
