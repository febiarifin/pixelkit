@use('App\Models\MenuFile')
@use('App\Models\MenuEditor')
<x-panel :title="$item->exists ? 'Edit data' : 'Tambah data'" :section="$menu->name" :subtitle="$menu->name">
    <form class="card max-w-3xl" method="POST" enctype="multipart/form-data" data-upload-limit="{{ MenuFile::uploadLimit() }}" action="{{ $item->exists ? route('menu.update', [$menu->slug, $item]) : route('menu.store', $menu->slug) }}">
        @csrf
        @if ($item->exists) @method('PUT') @endif
        @php
            $canSubmit = true;
        @endphp
        <div class="form-stack p-5 sm:p-6">
            @foreach ($columns as $column)
                @php
                    $key = $column['key'];
                    $required = auth()->user()->role->requiresColumn($column);
                    $editable = auth()->user()->role->columnMode($menu, $column) === 'edit';
                    $hasFile = $column['type'] === 'file' && $item->columnValue($key) !== null;
                    $linked = $column['type'] === 'relation' && $item->columnValue($key) !== null;
                    $value = old($key, $item->columnValue($key));
                    $value = is_scalar($value) ? $value : '';
                @endphp
                <div class="field min-w-0">
                    <label id="{{ $key }}-label" for="{{ $key }}">
                        {{ $column['label'] }}
                        @if ($editable && ! $menu->assignsCreator($column, auth()->user()))
                            @if ($required)<span class="text-brand font-normal">(wajib)</span>
                            @else<span class="text-muted font-normal">(opsional)</span>@endif
                        @endif
                    </label>
                    @if ($menu->assignsCreator($column, auth()->user()))
                        @php
                            $creator = $linked
                                ? ($options->get($column['source_menu_id'])?->get($item->columnValue($key)) ?? 'Terbatas')
                                : 'Belum terisi';
                        @endphp
                        <input id="{{ $key }}" disabled value="{{ $item->exists ? $creator : auth()->user()->name }}">
                        <small><i class="fa-solid fa-user-lock mr-1"></i>Diisi otomatis saat data dibuat dan tetap saat diedit.</small>
                    @elseif (! $editable)
                        @php
                            $stored = $item->columnValue($key);
                            if ($linked) {
                                $stored = $options->get($column['source_menu_id'])?->get($stored) ?? 'Terbatas';
                            }
                        @endphp
                        @if ($column['type'] === 'file')
                            @include('menu-items.attachment')
                        @elseif ($column['type'] === 'editor')
                            <div id="{{ $key }}" class="rich-text readonly-value">{!! MenuEditor::clean($stored) ?? '—' !!}</div>
                        @else
                            <output id="{{ $key }}" class="readonly-value">{{ $stored ?? '—' }}</output>
                        @endif
                        <small><i class="fa-solid fa-lock mr-1"></i>Hanya lihat</small>
                    @elseif ($column['type'] === 'file')
                        @php
                            $settings = MenuFile::settings($column);
                            $multiple = $settings['file_multiple'];
                        @endphp
                        @if ($hasFile)
                            @include('menu-items.attachment', ['allowRemoval' => $multiple])
                            @if (! $multiple && ! $required)
                                <label class="choice text-sm">
                                    <input type="checkbox" name="remove_files[{{ $key }}]" value="1" data-remove-file>
                                    Hapus file saat disimpan
                                </label>
                            @endif
                        @endif
                        <div class="file-drop" data-file-drop>
                            <input type="file" id="{{ $key }}" name="{{ $key }}{{ $multiple ? '[]' : '' }}" accept=".{{ implode(',.', $settings['file_extensions']) }}"
                                data-max-mb="{{ $settings['file_max_mb'] }}" @if ($multiple) multiple @endif
                                @required($required && ! $hasFile) aria-describedby="{{ $key }}-help {{ $key }}-warning">
                            <div class="file-drop-prompt" aria-hidden="true">
                                <i class="fa-solid fa-cloud-arrow-up"></i>
                                <span>Seret dan lepas {{ $multiple ? 'file' : 'satu file' }} di sini atau <b>pilih file</b></span>
                                @if ($multiple)<small>Anda bisa menambahkan file secara bertahap.</small>@endif
                            </div>
                        </div>
                        <small id="{{ $key }}-help">
                            {{ strtoupper(implode(', ', $settings['file_extensions'])) }} · Maksimal {{ $settings['file_max_mb'] }} MB per file.
                            @if ($multiple)
                                Maksimal {{ MenuFile::uploadLimit() }} file baru sekali simpan untuk seluruh formulir.
                                @if ($hasFile) File baru ditambahkan ke lampiran yang ada. @endif
                                @if ($hasFile && $required) Sisakan atau unggah setidaknya satu file. @endif
                            @elseif ($hasFile)
                                Biarkan kosong untuk mempertahankan file lama.
                            @endif
                            @if ($errors->any()) Pilih kembali file jika ingin mengunggahnya. @endif
                        </small>
                        <small class="upload-warning" id="{{ $key }}-warning" data-upload-warning role="alert" hidden></small>
                        <small class="pending-count" data-pending-count role="status" hidden></small>
                        <div class="pending-images" data-pending-images hidden></div>
                        <template data-pending-file>
                            <figure>
                                <div class="pending-document"><i class="fa-solid fa-file-lines" aria-hidden="true"></i></div>
                                <button type="button" class="pending-remove" data-remove-pending title="Hapus dari pilihan">
                                    <i class="fa-solid fa-xmark" aria-hidden="true"></i>
                                </button>
                                <figcaption></figcaption>
                            </figure>
                        </template>
                    @elseif ($column['type'] === 'editor')
                        @include('menu-items.editor')
                    @elseif ($column['type'] === 'relation')
                        @php
                            $source = $sources->get($column['source_menu_id']);
                            $choices = $options->get($column['source_menu_id'], collect());
                            $restricted = $linked && ! $choices->has($item->columnValue($key));
                            $blocked = ! $source || $choices->isEmpty() || $restricted;
                            if ($blocked && $required && ! $linked) {
                                $canSubmit = false;
                            }
                        @endphp
                        <select id="{{ $key }}" name="{{ $key }}" @required($required) @disabled($blocked) aria-describedby="{{ $key }}-source">
                            <option value="">{{ $blocked ? 'Pilihan tidak tersedia' : 'Pilih '.$column['label'] }}</option>
                            @foreach ($choices as $choiceId => $choiceTitle)
                                <option value="{{ $choiceId }}" @selected((string) $value === (string) $choiceId)>{{ $choiceTitle }}@if ($source->isUserSource()) · #{{ $choiceId }}@endif</option>
                            @endforeach
                        </select>
                        <small id="{{ $key }}-source">
                            <i class="fa-solid fa-link mr-1"></i>
                            @if (! $source)
                                Menu sumber nonaktif atau Anda belum memiliki izin Lihat.
                                @if ($linked) Pilihan yang tersimpan tetap dipertahankan. @endif
                            @elseif ($restricted)
                                Pilihan tersimpan berada di luar cakupan akses Anda dan tetap dipertahankan.
                            @elseif ($choices->isEmpty())
                                Belum ada data di <a class="link" href="{{ $source->url() }}">{{ $source->name }}</a>.
                            @else
                                Pilihan dari {{ $source->name }}.
                            @endif
                            @if ($blocked && $required && ! $linked) Kolom wajib ini perlu diisi sebelum menyimpan. @endif
                        </small>
                    @elseif ($column['type'] === 'textarea')
                        <textarea id="{{ $key }}" name="{{ $key }}" rows="4" maxlength="5000" @required($required)>{{ $value }}</textarea>
                    @elseif ($column['type'] === 'select')
                        <select id="{{ $key }}" name="{{ $key }}" @required($required)>
                            <option value="">Pilih {{ $column['label'] }}</option>
                            @foreach ($column['options'] as $option)
                                <option value="{{ $option }}" @selected($value === $option)>{{ $option }}</option>
                            @endforeach
                        </select>
                    @else
                        <input type="{{ $column['type'] }}" id="{{ $key }}" name="{{ $key }}" value="{{ $value }}" @required($required)
                            @if ($column['type'] === 'number') step="any" @elseif ($column['type'] === 'text') maxlength="{{ $key === 'title' ? 150 : 255 }}" @endif>
                    @endif
                </div>
            @endforeach
        </div>
        <div class="form-actions">
            <a class="btn" href="{{ $menu->url() }}">Batal</a>
            <button class="btn primary" type="submit" @disabled(! $canSubmit)><i class="fa-solid fa-check"></i>{{ $item->exists ? 'Simpan perubahan' : 'Tambah data' }}</button>
        </div>
    </form>
    @if (collect($columns)->contains('type', 'file'))
        @include('menu-items.image-viewer')
    @endif
</x-panel>
