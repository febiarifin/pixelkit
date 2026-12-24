@use('App\Models\MenuEditor')
@php
    $tools = [
        ['bold', 'bold', 'Tebal'], ['italic', 'italic', 'Miring'], ['underline', 'underline', 'Garis bawah'],
        ['formatBlock', 'heading', 'Subjudul', 'h2'], ['formatBlock', 'paragraph', 'Paragraf', 'p'],
        ['insertUnorderedList', 'list-ul', 'Daftar berpoin'], ['insertOrderedList', 'list-ol', 'Daftar bernomor'],
        ['formatBlock', 'quote-left', 'Kutipan', 'blockquote'], ['removeFormat', 'eraser', 'Hapus format teks'],
        ['undo', 'rotate-left', 'Urungkan'], ['redo', 'rotate-right', 'Ulangi'],
    ];
    $safe = MenuEditor::clean((string) $value);
@endphp
<div class="rich-editor" data-editor>
    <div class="editor-tools" role="group" aria-label="Format {{ $column['label'] }}" hidden>
        @foreach ($tools as $tool)
            <button type="button" class="icon-btn" data-command="{{ $tool[0] }}" data-value="{{ $tool[3] ?? '' }}"
                aria-label="{{ $tool[2] }}" title="{{ $tool[2] }}" aria-controls="{{ $key }}-editor">
                <i class="fa-solid fa-{{ $tool[1] }}" aria-hidden="true"></i>
            </button>
        @endforeach
    </div>
    <div id="{{ $key }}-editor" class="rich-text editor-content" contenteditable="true" role="textbox" aria-multiline="true"
        aria-labelledby="{{ $key }}-label" aria-required="{{ $required ? 'true' : 'false' }}" hidden>{!! $safe !!}</div>
    <textarea id="{{ $key }}" name="{{ $editorName ?? $key }}" rows="8" maxlength="{{ MenuEditor::MAX_LENGTH }}" @required($required)>{{ $safe }}</textarea>
</div>
