<dialog id="confirm-delete" class="card p-6 w-[min(410px,92vw)] m-auto">
    <form method="POST">
        @csrf
        @method('DELETE')
        <span class="tile error mb-4"><i class="fa-solid fa-trash-can"></i></span>
        <h2>Konfirmasi penghapusan</h2>
        <p class="mt-3 mb-6 wrap-anywhere">Hapus <strong></strong> secara permanen? Tindakan ini tidak dapat dibatalkan.</p>
        <div class="flex justify-end gap-2">
            <button type="button" class="btn" data-cancel autofocus>Batal</button>
            <button type="submit" class="btn delete-btn">Ya, hapus</button>
        </div>
    </form>
</dialog>
