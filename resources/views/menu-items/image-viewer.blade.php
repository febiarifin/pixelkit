@use('App\Models\MenuImage')
<dialog class="image-viewer" data-image-viewer data-image-extensions="{{ implode(',', array_keys(MenuImage::TYPES)) }}" aria-labelledby="preview-title">
    <div class="viewer-frame">
        <header class="viewer-toolbar">
            <h2 id="preview-title" aria-live="polite">Pratinjau gambar</h2>
            <button type="button" data-zoom aria-label="Perbesar gambar" aria-pressed="false" title="Perbesar gambar">
                <i class="fa-solid fa-magnifying-glass-plus" aria-hidden="true"></i>
            </button>
            <button type="button" data-close-preview aria-label="Tutup pratinjau" title="Tutup (Esc)" autofocus>
                <i class="fa-solid fa-xmark" aria-hidden="true"></i>
            </button>
        </header>
        <div class="viewer-stage" data-viewer-stage>
            <img alt="" data-viewer-image>
            <p role="status" data-viewer-message></p>
        </div>
        <div class="viewer-controls" data-viewer-controls hidden>
            <button type="button" data-previous aria-label="Gambar sebelumnya" title="Sebelumnya (←)">
                <i class="fa-solid fa-chevron-left" aria-hidden="true"></i>
            </button>
            <span data-viewer-position aria-live="polite"></span>
            <button type="button" data-next aria-label="Gambar berikutnya" title="Berikutnya (→)">
                <i class="fa-solid fa-chevron-right" aria-hidden="true"></i>
            </button>
        </div>
    </div>
</dialog>
