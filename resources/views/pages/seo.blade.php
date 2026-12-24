@php($cover = \App\Models\PageSharing::coverUrl($page))
<section class="card config-box">
    <h2><i class="fa-solid fa-share-nodes"></i>SEO & pratinjau tautan</h2>
    <div class="config-grid">
        <div class="form-stack">
            <label class="field">Judul SEO
                <input name="appearance[meta_title]" maxlength="100" data-meta-title value="{{ $look('meta_title') }}" placeholder="Ikuti judul halaman">
            </label>
            <label class="field">Deskripsi SEO
                <textarea name="appearance[meta_description]" rows="3" maxlength="250" data-meta-description placeholder="Ikuti ringkasan halaman">{{ $look('meta_description') }}</textarea>
            </label>
            <label class="field">Gambar saat dibagikan
                <input type="file" name="share_image" data-cover accept="image/jpeg,image/png,image/webp">
                <small>JPG, PNG, atau WebP hingga 2 MB. Disarankan 1200 × 630 piksel.</small>
            </label>
            @if ($cover)
                <label class="choice"><input name="remove_share_image" value="1" type="checkbox" data-remove-cover @checked(old('remove_share_image'))>Hapus gambar saat disimpan</label>
            @endif
        </div>
        <div class="share-card">
            <div><i class="fa-solid fa-image"></i><img data-share-image data-original="{{ $cover }}" alt="Pratinjau gambar berbagi" hidden></div>
            <small>{{ request()->getHost() }}</small>
            <strong data-share-title></strong>
            <p data-share-description></p>
        </div>
    </div>
    <small>Pratinjau media sosial tersedia untuk halaman publik yang telah diterbitkan. Halaman detail mengikuti judul data bila kolom utamanya diizinkan.</small>
</section>
