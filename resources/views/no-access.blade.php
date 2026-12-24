<x-panel title="Belum ada akses">
    <section class="card p-7">
        <span class="tile blue mb-4"><i class="fa-solid fa-lock"></i></span>
        <h2>Akun Anda sudah terhubung</h2>
        <p class="mt-2">Hubungi admin untuk mengaktifkan menu yang Anda perlukan.</p>
        <form action="{{ route('logout') }}" method="POST" class="mt-5">
            @csrf
            <button type="submit" class="btn">Keluar dari akun</button>
        </form>
    </section>
</x-panel>
