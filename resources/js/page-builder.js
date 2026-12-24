export function setupBuilder(form, setupEditor) {
    const catalog = JSON.parse(form.dataset.sources);
    const audience = form.querySelector('[data-audience]');
    const list = form.querySelector('[data-blocks]');
    const title = form.querySelector('[data-page-title]');
    const slug = form.querySelector('[data-page-slug]');
    let next = list.children.length;
    let manual = Boolean(slug.value);
    slug.addEventListener('input', () => { manual = Boolean(slug.value); });
    title.addEventListener('input', () => {
        if (!manual) slug.value = title.value.normalize('NFKD').replace(/\p{M}/gu, '').toLowerCase()
            .replace(/[^a-z0-9]+/g, '-').slice(0, 100).replace(/^-|-$/g, '');
    });

    const choice = form.querySelector('[data-color-choice]');
    const accent = form.querySelector('[data-color-text]');
    choice.addEventListener('input', () => { accent.value = choice.value; });
    accent.addEventListener('input', () => { if (accent.value && accent.validity.valid) choice.value = accent.value; });

    function updateOrder() {
        const blocks = [...list.children];
        form.querySelector('[data-empty]').hidden = blocks.length > 0;
        blocks.forEach((block, index) => {
            block.querySelector('[data-position]').textContent = index + 1;
            block.querySelector('[data-up]').disabled = index === 0;
            block.querySelector('[data-down]').disabled = index === blocks.length - 1;
        });
        form.querySelector('[data-block-count]').textContent = blocks.length + ' / ' + form.dataset.max + ' bagian';
        form.querySelectorAll('[data-add-block]').forEach(button => { button.disabled = blocks.length >= Number(form.dataset.max); });
    }

    function loadSource(block, initial = false) {
        const select = block.querySelector('[data-source]');
        if (!select) return;
        const id = initial ? select.dataset.current : select.value;
        const selected = initial ? JSON.parse(block.dataset.chosen) :
            [...block.querySelectorAll('[data-fields] input:checked')].map(input => input.value);
        select.replaceChildren(new Option('Pilih menu', ''));
        for (const [value, menu] of Object.entries(catalog[audience.value])) {
            select.add(new Option(menu.name, value));
        }
        select.value = id;
        drawFields(block, selected, initial ? 'initial' : 'audience');
        if (id && !select.value) {
            block.querySelector('[data-source-warning]').textContent = 'Sumber tidak tersedia untuk audiens ini. Pilih menu lain atau hapus bagian.';
        }
    }

    function drawFields(block, selected, mode = 'reset') {
        const select = block.querySelector('[data-source]');
        const source = catalog[audience.value][select.value];
        configureOptions(block, source, mode, slug);
        const box = block.querySelector('[data-fields]');
        box.replaceChildren();
        block.querySelector('[data-picker]').hidden = true;
        block.querySelector('[data-choose]').disabled = !source?.fields.title;
        const warning = block.querySelector('[data-source-warning]');
        warning.textContent = !Object.keys(catalog[audience.value]).length ? 'Belum ada menu data yang tersedia.' : '';
        if (!source) return;
        const keys = Object.keys(source.fields);
        if (selected.some(key => !keys.includes(key))) warning.textContent = 'Sebagian kolom tidak tersedia. Periksa kembali pilihan sebelum menyimpan.';
        for (const key of new Set([...selected, ...keys])) {
            if (!keys.includes(key)) continue;
            const row = document.createElement('div');
            const label = document.createElement('label');
            label.className = 'choice';
            const input = document.createElement('input');
            input.type = 'checkbox';
            input.name = block.dataset.prefix + '[fields][]';
            input.value = key;
            input.checked = selected.includes(key);
            label.append(input, source.fields[key]);
            row.append(label);
            for (const up of [true, false]) {
                const button = document.createElement('button');
                button.type = 'button';
                button.className = 'icon-btn';
                button.title = (up ? 'Naikkan ' : 'Turunkan ') + source.fields[key];
                button.setAttribute('aria-label', button.title);
                const icon = document.createElement('i');
                icon.className = 'fa-solid fa-angle-' + (up ? 'up' : 'down');
                button.append(icon);
                button.addEventListener('click', () => {
                    if (up && row.previousElementSibling) row.previousElementSibling.before(row);
                    if (!up && row.nextElementSibling) row.nextElementSibling.after(row);
                    button.focus();
                });
                row.append(button);
            }
            box.append(row);
        }
    }

    function bind(block) {
        const select = block.querySelector('[data-source]');
        if (!select) return;
        loadSource(block, true);
        const paginate = block.querySelector('[data-paginate]');
        const updateLimit = () => {
            block.querySelector('[data-limit-label]').textContent = paginate.checked ? 'Jumlah per halaman' : 'Jumlah maksimum';
        };
        paginate.addEventListener('change', updateLimit);
        updateLimit();
        block.querySelectorAll('[data-filter]').forEach(row => {
            row.querySelector('select').addEventListener('change', () => {
                row.querySelector('[data-filter-value]').value = '';
                updateFilter(row, catalog[audience.value][select.value]);
            });
        });
        block.querySelector('[data-option-source="detail"]').addEventListener('change', () => updateDetail(block,slug));
        block.querySelector('[data-detail-prefix]').addEventListener('input', () => updateDetail(block,slug));
        const ids = block.querySelector('[data-ids]');
        const picker = block.querySelector('[data-picker]');
        const search = block.querySelector('[data-search]');
        const results = block.querySelector('[data-results]');
        const prev = block.querySelector('[data-prev]');
        const nextPage = block.querySelector('[data-next]');
        let page = 1;
        let timer, request;
        const values = () => new Set(ids.value.split(',').map(id => id.trim()).filter(Boolean));
        select.addEventListener('change', () => {
            ids.value = search.value = '';
            drawFields(block, []);
        });
        async function load(pageNumber) {
            if (picker.hidden) return;
            request?.abort();
            request = new AbortController();
            const url = new URL(catalog[audience.value][select.value].rows);
            url.searchParams.set('page', pageNumber);
            url.searchParams.set('search', search.value);
            prev.disabled = nextPage.disabled = true;
            results.textContent = 'Memuat data…';
            try {
                const response = await fetch(url, {headers: {Accept: 'application/json'}, signal: request.signal});
                if (!response.ok) throw new Error();
                const data = await response.json();
                page = pageNumber;
                prev.disabled = page === 1;
                nextPage.disabled = !data.more;
                results.textContent = data.items.length ? '' : 'Data tidak ditemukan.';
                for (const item of data.items) {
                    const label = document.createElement('label');
                    label.className = 'choice';
                    const check = document.createElement('input');
                    check.type = 'checkbox';
                    check.value = String(item.id);
                    check.checked = values().has(check.value);
                    check.addEventListener('change', () => {
                        const set = values();
                        if (check.checked) set.add(check.value);
                        else set.delete(check.value);
                        ids.value = [...set].join(', ');
                    });
                    label.append(check, '#' + item.id + ' · ' + (item.label || 'Tanpa judul'));
                    results.append(label);
                }
            } catch (error) {
                if (error.name !== 'AbortError') results.textContent = 'Data tidak dapat dimuat. Periksa izin dan coba kembali.';
            }
        }
        ids.addEventListener('input', () => {
            const selected = values();
            results.querySelectorAll('input').forEach(check => { check.checked = selected.has(check.value); });
        });
        block.querySelector('[data-choose]').addEventListener('click', () => {
            picker.hidden = !picker.hidden;
            if (!picker.hidden) { search.focus(); load(1); }
        });
        prev.addEventListener('click', () => load(page-1));
        nextPage.addEventListener('click', () => load(page+1));
        search.addEventListener('keydown', event => { if (event.key === 'Enter') event.preventDefault(); });
        search.addEventListener('input', () => {
            clearTimeout(timer);
            timer = setTimeout(() => load(1), 250);
        });
    }

    function explain() {
        form.querySelector('[data-access-hint]').textContent = audience.value === 'public'
            ? 'Setelah terbit, siapa pun bisa melihat data dan gambar terpilih dari semua pemilik. Batasi pilihan ke ID tertentu untuk mencegah data baru tampil otomatis.'
            : 'Data yang terlihat mengikuti izin menu, kolom, dan cakupan data setiap pengguna.';
    }
    audience.addEventListener('change', () => {
        explain();
        for (const block of list.children) loadSource(block);
    });
    form.querySelectorAll('[data-add-block]').forEach(button => button.addEventListener('click', () => {
        if (list.children.length >= Number(form.dataset.max)) return;
        const template = form.querySelector('[data-block-template="' + button.dataset.addBlock + '"]');
        const block = template.content.firstElementChild.cloneNode(true);
        for (const node of [block, ...block.querySelectorAll('*')]) {
            for (const attr of node.attributes) attr.value = attr.value.replaceAll('__INDEX__', next);
        }
        next++;
        list.append(block);
        block.querySelectorAll('[data-editor]').forEach(setupEditor);
        bind(block);
        updateOrder();
        block.querySelector('input:not([type=hidden])').focus();
    }));
    list.addEventListener('click', event => {
        const button = event.target.closest('[data-up],[data-down],[data-remove-block]');
        if (!button) return;
        const block = button.closest('[data-block]');
        if (button.hasAttribute('data-up')) block.previousElementSibling?.before(block);
        if (button.hasAttribute('data-down')) block.nextElementSibling?.after(block);
        if (button.hasAttribute('data-remove-block') && confirm('Hapus bagian ini dari halaman?')) block.remove();
        updateOrder();
    });
    [...list.children].forEach(bind);
    setupDrag(list, updateOrder);
    setupSharePreview(form, title);
    form.addEventListener('invalid', event => {
        const details = event.target.closest('details');
        if (details) details.open = true;
    }, true);
    for (const field of [slug,title]) {
        field.addEventListener('input', () => list.querySelectorAll('[data-source]').forEach(select => updateDetail(select.closest('[data-block]'),slug)));
    }
    updateOrder();
    explain();
}

function configureOptions(block, source, mode, slug) {
    for (const select of block.querySelectorAll('[data-option-source]')) {
        const type = select.dataset.optionSource;
        const current = mode === 'initial' ? select.dataset.selected : mode === 'audience' ? select.value : '';
        select.length = type === 'detail' ? 2 : 1;
        for (const [key, name] of Object.entries(source?.fields ?? {})) {
            const field = source.types[key];
            if (type === 'filter' && ['relation','editor','file'].includes(field)) continue;
            if (type === 'detail' && !['text','textarea'].includes(field)) continue;
            if (type === 'download' && field !== 'file') continue;
            select.add(new Option(type === 'detail' ? 'Slug dari ' + name : name,key));
        }
        select.value = current;
        if (current && !select.value) {
            select.add(new Option('Kolom tidak tersedia, pilih ulang', current));
            select.value = current;
            select.closest('details').open = true;
        }
        if (type === 'filter') {
            const row = select.closest('[data-filter]');
            if (mode === 'reset') row.querySelector('[data-filter-value]').value = '';
            updateFilter(row, source);
        }
    }
    const box = block.querySelector('[data-details]');
    const chosen = mode === 'initial' ? JSON.parse(box.dataset.selected)
        : mode === 'audience' ? [...box.querySelectorAll(':checked')].map(input => input.value) : [];
    box.replaceChildren();
    for (const [key, name] of Object.entries(source?.fields ?? {})) {
        const label = document.createElement('label');
        label.className = 'choice';
        const input = document.createElement('input');
        input.type = 'checkbox';
        input.name = block.dataset.prefix + '[options][details][]';
        input.value = key;
        input.checked = chosen.includes(key);
        label.append(input, name);
        box.append(label);
    }
    updateDetail(block,slug);
}

function updateDetail(block, slug) {
    const by = block.querySelector('[data-option-source="detail"]').value;
    const panel = block.querySelector('[data-detail-panel]');
    panel.hidden = !by;
    panel.querySelectorAll('input').forEach(field => { field.disabled = !by; });
    const prefix = panel.querySelector('[data-detail-prefix]').value;
    panel.querySelector('[data-detail-example]').textContent = ['','p',slug.value || 'halaman',...(prefix ? [prefix] : []),by === 'id' ? '123' : 'contoh-slug'].join('/');
}

function updateFilter(row, source) {
    const field = row.querySelector('select').value;
    const operator = row.querySelector('[data-operator]');
    const input = row.querySelector('[data-filter-value]');
    const list = row.querySelector('datalist');
    const type = source?.types[field];
    operator.disabled = input.disabled = !field;
    row.querySelector('select').disabled = false;
    input.required = Boolean(field);
    const numerical = ['date','number'].includes(type);
    operator.querySelector('[value="contains"]').disabled = numerical;
    if (numerical && operator.value === 'contains') operator.value = '=';
    input.type = type === 'date' ? 'date' : type === 'number' ? 'number' : 'text';
    input.step = 'any';
    list.replaceChildren(...(source?.choices[field] ?? []).map(value => new Option(value,value)));
}

function setupSharePreview(form, title) {
    const cover = form.querySelector('[data-cover]');
    const image = form.querySelector('[data-share-image]');
    const remove = form.querySelector('[data-remove-cover]');
    let objectUrl;
    function refresh() {
        form.querySelector('[data-share-title]').textContent = form.querySelector('[data-meta-title]').value || title.value || 'Judul halaman';
        form.querySelector('[data-share-description]').textContent = form.querySelector('[data-meta-description]').value || form.elements.summary.value || 'Ringkasan halaman';
    }
    function showCover() {
        if (objectUrl) URL.revokeObjectURL(objectUrl);
        objectUrl = cover.files[0] ? URL.createObjectURL(cover.files[0]) : null;
        const src = objectUrl || (!remove?.checked && image.dataset.original);
        image.hidden = !src;
        if (src) image.src = src;
    }
    cover.addEventListener('change', () => { if (remove) remove.checked = false; showCover(); });
    remove?.addEventListener('change', () => { cover.value = ''; showCover(); });
    for (const field of [title,form.elements.summary,form.querySelector('[data-meta-title]'),form.querySelector('[data-meta-description]')]) {
        field.addEventListener('input', refresh);
    }
    refresh();
    showCover();
}

function setupDrag(list, refresh) {
    let active, marker, start, target, frame;
    function move() {
        if (!active) return;
        const distance = target - start;
        if (Math.abs(distance) > 6 || marker.isConnected) {
            const candidates = [...list.children].filter(node => node !== active && node !== marker);
            const before = candidates.find(node => {
                const bounds = node.getBoundingClientRect();
                return target < bounds.top + bounds.height / 2;
            });
            list.insertBefore(marker, before || null);
            if (target < 90) window.scrollBy({top:-16,behavior:'instant'});
            if (target > window.innerHeight - 90) window.scrollBy({top:16,behavior:'instant'});
        }
        frame = requestAnimationFrame(move);
    }
    function finish(commit) {
        if (!active) return;
        cancelAnimationFrame(frame);
        if (commit && marker.isConnected) marker.before(active);
        marker.remove();
        active.classList.remove('is-moving');
        active = null;
        refresh();
    }
    list.addEventListener('pointerdown', event => {
        if (!event.target.closest('[data-grip]') || event.button !== 0 || active) return;
        event.preventDefault();
        active = event.target.closest('[data-block]');
        list.setPointerCapture(event.pointerId);
        marker = document.createElement('div');
        marker.className = 'drop-line';
        start = target = event.clientY;
        active.classList.add('is-moving');
        move();
    });
    list.addEventListener('pointermove', event => { if (active) target = event.clientY; });
    list.addEventListener('pointerup', () => finish(true));
    list.addEventListener('lostpointercapture', () => finish(false));
    document.addEventListener('keydown', event => { if (event.key === 'Escape') finish(false); });
}
