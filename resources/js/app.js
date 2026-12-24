import { setupBuilder } from './page-builder';

const menu = document.querySelector('[data-menu]');
const nav = menu && document.getElementById(menu.getAttribute('aria-controls'));

const viewer = document.querySelector('[data-image-viewer]');
if (viewer) {
    const extensions = new Set(viewer.dataset.imageExtensions.split(','));
    const stage = viewer.querySelector('[data-viewer-stage]');
    const image = viewer.querySelector('[data-viewer-image]');
    const message = viewer.querySelector('[data-viewer-message]');
    const zoom = viewer.querySelector('[data-zoom]');
    let gallery = [];
    let position = 0;

    function setZoom(enlarged) {
        stage.classList.toggle('zoomed', enlarged);
        zoom.setAttribute('aria-pressed', String(enlarged));
        zoom.title = enlarged ? 'Sesuaikan ke layar' : 'Perbesar gambar';
        zoom.setAttribute('aria-label', zoom.title);
        zoom.firstElementChild.className = 'fa-solid fa-magnifying-glass-' + (enlarged ? 'minus' : 'plus');
        stage.scrollLeft = (stage.scrollWidth - stage.clientWidth) / 2;
        stage.scrollTop = (stage.scrollHeight - stage.clientHeight) / 2;
    }

    function showImage(index) {
        position = (index + gallery.length) % gallery.length;
        const link = gallery[position];
        const name = link.querySelector('img').alt;
        viewer.querySelector('#preview-title').textContent = name;
        viewer.querySelector('[data-viewer-controls]').hidden = gallery.length < 2;
        viewer.querySelector('[data-viewer-position]').textContent = (position + 1) + ' / ' + gallery.length;
        setZoom(false);
        zoom.disabled = true;
        image.hidden = true;
        message.hidden = false;
        message.textContent = 'Memuat gambar…';
        image.alt = name;
        image.src = link.dataset.imagePreview || link.href;
    }

    image.addEventListener('load', () => {
        image.hidden = zoom.disabled = false;
        message.hidden = true;
    });
    image.addEventListener('error', () => {
        message.textContent = 'Gambar tidak dapat ditampilkan.';
    });
    document.addEventListener('click', event => {
        const link = event.target.closest('[data-image-preview]');
        if (!link || !viewer.showModal || event.ctrlKey || event.metaKey || event.shiftKey) return;
        event.preventDefault();
        const group = link.closest('.field') || link.closest('.attachments');
        gallery = [...group.querySelectorAll('[data-image-preview]')].filter(item => !item.hidden);
        viewer.showModal();
        showImage(gallery.indexOf(link));
    });
    viewer.querySelector('[data-close-preview]').addEventListener('click', () => viewer.close());
    viewer.querySelector('[data-previous]').addEventListener('click', () => showImage(position - 1));
    viewer.querySelector('[data-next]').addEventListener('click', () => showImage(position + 1));
    viewer.addEventListener('keydown', event => {
        if (gallery.length < 2 || !['ArrowLeft', 'ArrowRight'].includes(event.key)) return;
        event.preventDefault();
        showImage(position + (event.key === 'ArrowLeft' ? -1 : 1));
    });
    viewer.addEventListener('click', event => {
        if (event.target === viewer) viewer.close();
        if (event.target === image || zoom.contains(event.target)) setZoom(!stage.classList.contains('zoomed'));
    });
    viewer.addEventListener('close', () => {
        image.removeAttribute('src');
        gallery = [];
    });

    document.querySelectorAll('[data-image-preview] img').forEach(thumb => {
        const hideBroken = () => { thumb.parentElement.hidden = true; };
        thumb.addEventListener('error', hideBroken);
        if (thumb.complete && !thumb.naturalWidth) hideBroken();
    });

    document.querySelectorAll('[data-file-drop]').forEach(zone => setupUpload(zone, extensions));
}

function setupUpload(zone, imageExtensions) {
    const field = zone.closest('.field');
    const input = zone.querySelector('input[type=file]');
    const removeStored = field.querySelector('[data-remove-file]');
    const list = field.querySelector('[data-pending-images]');
    const template = field.querySelector('[data-pending-file]');
    const count = field.querySelector('[data-pending-count]');
    const warning = field.querySelector('[data-upload-warning]');
    const accepted = new Set(input.accept.toLowerCase().split(','));
    const urls = new Map();
    let selected = [...input.files];
    let enhanced = false;

    function showWarning(text) {
        warning.textContent = text;
        warning.hidden = !text;
    }

    function addPreview(card, file) {
        if (!urls.has(file)) urls.set(file, URL.createObjectURL(file));
        const placeholder = card.querySelector('.pending-document');
        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'image-thumb';
        button.dataset.imagePreview = urls.get(file);
        button.title = 'Perbesar gambar';
        button.setAttribute('aria-label', 'Perbesar ' + file.name);
        button.setAttribute('aria-haspopup', 'dialog');
        const thumb = new Image();
        thumb.alt = file.name;
        thumb.addEventListener('error', () => button.replaceWith(placeholder));
        const icon = document.createElement('i');
        icon.className = 'fa-solid fa-magnifying-glass-plus';
        icon.setAttribute('aria-hidden', 'true');
        button.append(thumb, icon);
        placeholder.replaceWith(button);
        thumb.src = urls.get(file);
    }

    function renderSelection() {
        for (const [file, url] of urls) {
            if (!selected.includes(file)) {
                URL.revokeObjectURL(url);
                urls.delete(file);
            }
        }
        list.replaceChildren();
        let error = '';
        selected.forEach((file, index) => {
            const card = template.content.firstElementChild.cloneNode(true);
            const caption = card.querySelector('figcaption');
            caption.textContent = caption.title = file.name;
            const extension = file.name.slice(file.name.lastIndexOf('.') + 1).toLowerCase();
            const invalidType = !file.name.includes('.') || !accepted.has('.' + extension);
            if (invalidType || file.size > Number(input.dataset.maxMb) * 1048576) {
                card.classList.add('invalid');
                error ||= invalidType ? 'Ekstensi ' + file.name + ' tidak diizinkan.'
                    : file.name + ' melebihi batas ' + input.dataset.maxMb + ' MB.';
            } else if (imageExtensions.has(extension)) {
                addPreview(card, file);
            }
            const discard = card.querySelector('[data-remove-pending]');
            discard.setAttribute('aria-label', 'Hapus ' + file.name + ' dari pilihan');
            discard.hidden = !enhanced && selected.length > 1;
            discard.addEventListener('click', () => {
                setSelection(selected.filter((_, i) => i !== index));
                const buttons = list.querySelectorAll('[data-remove-pending]');
                (buttons[index] || buttons[index - 1] || input).focus();
            });
            list.append(card);
        });
        input.setCustomValidity(error);
        showWarning(error);
        list.hidden = count.hidden = selected.length === 0;
        count.textContent = selected.length + ' file dipilih';
        field.classList.toggle('replacing-image', !input.multiple && selected.length > 0);
    }

    // Multipart submission and the form's upload count both read the native FileList.
    function setSelection(files) {
        if (enhanced) {
            const transfer = new DataTransfer();
            files.forEach(file => transfer.items.add(file));
            input.files = transfer.files;
        } else if (!files.length) {
            input.value = '';
        }
        selected = files;
        if (removeStored && files.length) removeStored.checked = false;
        renderSelection();
    }

    function addFiles(batch) {
        if (!batch.length) {
            setSelection(enhanced ? selected : []);
            return;
        }
        if (!input.multiple && batch.length > 1) {
            showWarning('Kolom ini hanya menerima satu file. Pilih satu file untuk melanjutkan.');
            return;
        }
        const files = enhanced && input.multiple ? [...selected, ...batch] : batch;
        const limit = Number(input.form.dataset.uploadLimit);
        if (enhanced && files.length > limit) {
            setSelection(selected);
            showWarning('File baru belum ditambahkan. Maksimal ' + limit + ' file sekali simpan.');
            return;
        }
        setSelection(files);
    }

    try {
        const probe = document.createElement('input');
        probe.type = 'file';
        probe.files = new DataTransfer().files;
        enhanced = true;
    } catch {
        // Keep the native picker available when a browser cannot rebuild a FileList.
    }
    if (enhanced) {
        zone.classList.add('enhanced');
        const dragOver = event => {
            event.preventDefault();
            event.dataTransfer.dropEffect = 'copy';
            zone.classList.add('drag-over');
        };
        zone.addEventListener('dragenter', dragOver);
        zone.addEventListener('dragover', dragOver);
        zone.addEventListener('dragleave', event => {
            if (!zone.contains(event.relatedTarget)) zone.classList.remove('drag-over');
        });
        zone.addEventListener('drop', event => {
            event.preventDefault();
            zone.classList.remove('drag-over');
            const files = [...event.dataTransfer.files];
            if (files.length) addFiles(files);
            else showWarning('Pilih file dari perangkat Anda.');
        });
    }
    input.addEventListener('change', () => addFiles([...input.files]));
    removeStored?.addEventListener('change', () => { if (removeStored.checked) setSelection([]); });
    input.form.addEventListener('reset', () => setSelection([]));
    window.addEventListener('pagehide', event => {
        if (!event.persisted) urls.forEach(url => URL.revokeObjectURL(url));
    });
    if (selected.length) renderSelection();
}

document.querySelectorAll('form[data-upload-limit]').forEach(form => {
    const inputs = [...form.querySelectorAll('input[type=file]')];
    if (!inputs.length) return;
    const count = document.createElement('input');
    count.type = 'hidden';
    count.name = 'upload_count';
    form.append(count);
    form.addEventListener('submit', event => {
        const selected = inputs.reduce((total, input) => total + input.files.length, 0);
        count.value = String(selected);
        if (selected > Number(form.dataset.uploadLimit)) {
            event.preventDefault();
            const input = inputs.find(field => field.files.length);
            input.setCustomValidity('Maksimal ' + form.dataset.uploadLimit + ' file baru sekali simpan untuk seluruh formulir.');
            input.reportValidity();
            input.setCustomValidity('');
        }
    });
});

function setupEditor(wrapper) {
    if (typeof document.execCommand !== 'function') return;
    const textarea = wrapper.querySelector('textarea');
    const editor = wrapper.querySelector('[contenteditable]');
    const tools = wrapper.querySelector('.editor-tools');
    const required = textarea.required;
    const error = document.createElement('small');
    error.id = textarea.id + '-error';
    error.setAttribute('role', 'alert');
    error.hidden = true;
    wrapper.after(error);
    editor.setAttribute('aria-describedby', error.id);
    editor.hidden = tools.hidden = false;
    textarea.required = false;
    textarea.hidden = true;
    textarea.labels[0]?.addEventListener('click', () => editor.focus());

    function syncEditor() {
        const blank = !editor.textContent.replace(/[\s\p{Z}\p{Cf}]/gu, '');
        textarea.value = blank ? '' : editor.innerHTML;
        const tooLong = [...textarea.value].length > textarea.maxLength;
        error.textContent = tooLong ? 'Isi editor melebihi ' + textarea.maxLength + ' karakter termasuk format.'
            : (required && blank ? 'Teks wajib diisi.' : '');
        error.hidden = !error.textContent;
        editor.setAttribute('aria-invalid', String(!error.hidden));
    }

    tools.addEventListener('mousedown', event => event.preventDefault());
    tools.addEventListener('click', event => {
        const button = event.target.closest('[data-command]');
        if (!button) return;
        editor.focus();
        document.execCommand(button.dataset.command, false, button.dataset.value || null);
        syncEditor();
    });
    editor.addEventListener('paste', event => {
        event.preventDefault();
        document.execCommand('insertText', false, event.clipboardData.getData('text/plain'));
    });
    editor.addEventListener('drop', event => event.preventDefault());
    editor.addEventListener('input', syncEditor);
    textarea.form.addEventListener('submit', event => {
        if (!wrapper.isConnected) return;
        syncEditor();
        if (!error.hidden && !event.defaultPrevented) {
            event.preventDefault();
            editor.focus();
        }
    });
}

document.querySelectorAll('[data-editor]').forEach(setupEditor);
document.querySelectorAll('[data-builder]').forEach(form => setupBuilder(form, setupEditor));
document.querySelector('[data-accent]')?.addEventListener('input', event => {
    document.querySelector('[data-accent-output]').textContent = event.target.value;
});

function toggleMenu(open) {
    nav.classList.toggle('open', open);
    menu.setAttribute('aria-expanded', String(open));
    document.querySelector('[data-shade]')?.toggleAttribute('hidden', !open);
}

menu?.addEventListener('click', () => toggleMenu(!nav.classList.contains('open')));
nav?.addEventListener('click', event => {
    if (event.target.closest('a')) toggleMenu(false);
});
document.querySelector('[data-shade]')?.addEventListener('click', () => toggleMenu(false));
document.addEventListener('keydown', event => {
    if (event.key === 'Escape' && nav?.classList.contains('open')) {
        toggleMenu(false);
        menu.focus();
    }
});

const links = [...document.querySelectorAll('.main-nav a[href^="#"]')];
if (links.length) {
    function highlightSection() {
        const atEnd = window.innerHeight + window.scrollY >= document.body.scrollHeight - 2;
        const current = atEnd ? links.at(-1) : links.findLast(link =>
            document.querySelector(link.hash).getBoundingClientRect().top <= 110
        );
        links.forEach(link => link.removeAttribute('aria-current'));
        (current ?? links[0]).setAttribute('aria-current', 'location');
    }
    window.addEventListener('scroll', highlightSection, { passive: true });
    highlightSection();
}

document.querySelectorAll('[data-password]').forEach(button => {
    button.addEventListener('click', () => {
        const input = button.previousElementSibling;
        const visible = input.type === 'password';
        input.type = visible ? 'text' : 'password';
        button.setAttribute('aria-pressed', String(visible));
        button.setAttribute('aria-label', visible ? 'Sembunyikan kata sandi' : 'Tampilkan kata sandi');
        button.firstElementChild.className = visible ? 'fa-solid fa-eye-slash' : 'fa-solid fa-eye';
    });
});

const dialog = document.querySelector('#confirm-delete');
document.querySelectorAll('[data-delete]').forEach(button => {
    button.addEventListener('click', () => {
        dialog.querySelector('strong').textContent = button.dataset.delete;
        dialog.querySelector('form').action = button.dataset.url;
        dialog.showModal();
    });
});
dialog?.querySelector('[data-cancel]').addEventListener('click', () => dialog.close());

const matrix = document.querySelector('[data-permissions]');

function syncDataScopes(hasOwner) {
    if (!matrix) return;
    if (hasOwner !== undefined) {
        matrix.querySelector('[data-scope-info]')?.toggleAttribute('hidden', !hasOwner);
        matrix.querySelector('[data-scope-help]')?.toggleAttribute('hidden', hasOwner);
    }
    matrix.querySelectorAll('tbody tr').forEach(row => {
        const view = row.querySelector('[data-scope="view"]');
        if (!view) return;
        row.querySelectorAll('[data-scope]').forEach(select => {
            if (hasOwner !== undefined) select.hidden = !hasOwner;
            const checked = row.querySelector('[data-action="' + select.dataset.scope + '"]').checked;
            select.disabled = select.hidden || !checked;
            const own = select.hasAttribute('data-limited') || (select !== view && view.value === 'own');
            select.querySelector('[value="all"]').disabled = own;
            if (own) select.value = 'own';
        });
    });
}

if (matrix) {
    const selectAll = matrix.querySelector('[data-select-all]');
    const count = matrix.querySelector('[data-count]');
    const boxes = [...matrix.querySelectorAll('[data-action]')];

    function syncSelection() {
        syncDataScopes();
        const selected = boxes.filter(box => box.checked).length;
        selectAll.disabled = boxes.length === 0;
        selectAll.checked = boxes.length > 0 && selected === boxes.length;
        selectAll.indeterminate = selected > 0 && !selectAll.checked;
        count.textContent = boxes.length ? selected + ' dari ' + boxes.length + ' izin dipilih' : 'Izin hanya dapat dilihat';
    }

    matrix.addEventListener('change', ({ target }) => {
        if (target === selectAll) {
            boxes.forEach(box => { box.checked = selectAll.checked; });
        } else if (target.matches('[data-action]')) {
            const row = target.closest('tr');
            if (target.checked) {
                row.querySelector('[data-action="view"]').checked = true;
            } else if (target.dataset.action === 'view') {
                row.querySelectorAll('[data-action]').forEach(box => { box.checked = false; });
            }
        }
        syncSelection();
    });

    syncSelection();
    window.addEventListener('pageshow', syncSelection);
}

const builder = document.querySelector('[data-table-builder]');
if (builder) {
    const list = builder.querySelector('[data-columns]');
    const template = builder.querySelector('[data-column-template]');
    const add = builder.querySelector('[data-add-column]');
    const counter = builder.querySelector('[data-column-count]');

    function syncColumnAccess(row) {
        const panel = row.querySelector('[data-field-permissions]');
        if (!panel) return;
        const adminOnly = panel.querySelector('[data-admin-only]').checked;
        const modes = [...panel.querySelectorAll('[data-column-mode]')];
        panel.querySelector('[data-admin-note]').hidden = !adminOnly;
        panel.querySelector('[data-role-options]').hidden = adminOnly;
        modes.forEach(mode => { mode.disabled = adminOnly; });
        const restricted = modes.filter(mode => mode.value !== 'edit').length;
        const status = adminOnly ? 'Hanya Admin'
            : (restricted ? restricted + ' role dibatasi' : 'Sesuai izin menu');
        const required = row.querySelector('[data-required-default]').checked;
        const requirements = [...panel.querySelectorAll('[data-requirement]')];
        const custom = requirements.some(input => input.value !== 'default');
        panel.querySelector('[data-column-status]').textContent = status + (custom ? ' · Wajib per role' : '');
        const automatic = row.querySelector('[data-creator] input:enabled:checked');
        const blocked = requirements.filter(input => !input.hasAttribute('data-admin')).filter((input, i) => {
            const mandatory = input.value === 'required' || (input.value === 'default' && required);
            return mandatory && (adminOnly || modes[i]?.value !== 'edit');
        });
        const warning = panel.querySelector('[data-required-warning]');
        warning.hidden = !blocked.length || !!automatic;
        const names = blocked.map(input => input.previousElementSibling.textContent).join(', ');
        warning.textContent = names + ' tidak bisa menambah data jika kolom wajib ini tidak dapat diisi. Pilih Opsional atau berikan izin edit.';
    }

    function syncOwner() {
        const hasOwner = [...list.children].some(row => {
            const source = row.querySelector('[data-source]');
            const name = row.querySelector('[data-sql-column]');
            return !source.disabled && source.selectedOptions[0]?.hasAttribute('data-users')
                && (name.value.trim() || name.dataset.saved || 'user_id') === 'user_id';
        });
        syncDataScopes(hasOwner);
    }

    function updateType(row) {
        const type = row.querySelector('[data-column-type]').value;
        const options = row.querySelector('[data-options]');
        options.hidden = type !== 'select';
        options.querySelector('input').required = !options.hidden;
        const files = row.querySelector('[data-file-settings]');
        files.hidden = files.disabled = type !== 'file';
        const relation = row.querySelector('[data-relation]');
        const source = relation.querySelector('[data-source]');
        relation.hidden = type !== 'relation';
        source.disabled = relation.hidden;
        source.required = !relation.hidden;
        const users = !relation.hidden && source.selectedOptions[0]?.hasAttribute('data-users');
        const creator = relation.querySelector('[data-creator]');
        creator.hidden = !users;
        creator.querySelector('input').disabled = !users;
        const retained = relation.querySelector('[data-retain-creator]');
        if (retained) retained.disabled = relation.hidden || !source.selectedOptions[0]?.defaultSelected;
        const sqlColumn = row.querySelector('[data-sql-column]');
        sqlColumn.placeholder = sqlColumn.dataset.saved || (users ? 'user_id' : 'Otomatis');
    }

    function syncColumns() {
        const rows = [...list.children];
        rows.forEach((row, index) => {
            row.querySelectorAll('[name]').forEach(input => {
                input.name = input.name.replace(/^table_columns\[[^\]]+\]/, 'table_columns[' + index + ']');
            });
            if (index > 0) {
                row.querySelector('[data-move-up]').disabled = index === 1;
                row.querySelector('[data-move-down]').disabled = index === rows.length - 1;
            }
            updateType(row);
            syncColumnAccess(row);
        });
        add.disabled = rows.length >= Number(builder.dataset.limit);
        syncOwner();
        counter.textContent = rows.length + ' dari ' + builder.dataset.limit + ' kolom';
    }

    add.addEventListener('click', () => {
        list.append(template.content.cloneNode(true));
        syncColumns();
        list.lastElementChild.querySelector('[data-column-name]').focus();
    });
    list.addEventListener('change', ({ target }) => {
        if (target.matches('[data-column-type], [data-source]')) {
            updateType(target.closest('[data-column]'));
            syncOwner();
        }
        syncColumnAccess(target.closest('[data-column]'));
    });
    list.addEventListener('input', ({ target }) => {
        if (target.matches('[data-sql-column]')) syncOwner();
    });
    list.addEventListener('click', ({ target }) => {
        const button = target.closest('button');
        if (!button || button.disabled) return;
        const row = button.closest('[data-column]');
        if (button.matches('[data-remove-column]')) row.remove();
        if (button.matches('[data-move-up]')) list.insertBefore(row, row.previousElementSibling);
        if (button.matches('[data-move-down]')) list.insertBefore(row.nextElementSibling, row);
        syncColumns();
    });
    syncColumns();
    window.addEventListener('pageshow', syncColumns);
}
