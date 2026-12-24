<?php

namespace App\Http\Requests;

use App\Models\Menu;
use App\Models\MenuEditor;
use App\Models\MenuFile;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;
use Illuminate\Validation\Validator;

class SaveMenuItemRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $menu = $this->route('menu');
        foreach ($menu->columns() as $column) {
            if ($column['type'] !== 'editor' || $this->user()->role->columnMode($menu, $column) !== 'edit') {
                continue;
            }
            $key = $column['key'];
            $value = $this->input($key);
            if (is_string($value) && mb_strlen($value) <= MenuEditor::MAX_LENGTH) {
                $this->merge([$key => MenuEditor::clean($value)]);
            }
        }
    }

    public function rules(): array
    {
        $rules = [];
        $removable = [];
        $menu = $this->route('menu');
        $sources = $menu->readableSources($this->user());
        foreach ($menu->columns() as $column) {
            if ($this->user()->role->columnMode($menu, $column) !== 'edit') {
                $rules[$column['key']] = ['missing'];

                continue;
            }
            if ($column['type'] === 'relation') {
                $source = $sources->get($column['source_menu_id']);
                $linked = $this->route('item')?->columnValue($column['key']);
                if (! $source || $menu->assignsCreator($column, $this->user())
                    || ($linked && $this->user()->role->ownOnly($source, 'view')
                        && ! $source->visibleItems($this->user())->whereKey($linked)->exists())) {
                    $rules[$column['key']] = ['missing'];

                    continue;
                }
            }

            $required = $this->user()->role->requiresColumn($column);
            if ($column['type'] === 'file') {
                $key = $column['key'];
                $settings = MenuFile::settings($column);
                $multiple = $settings['file_multiple'];
                $stored = $this->route('item')?->columnValue($key);
                if ($stored !== null && (! $required || $multiple)) {
                    $removable[] = $key;
                    $rules['remove_files.'.$key] = $multiple ? ['sometimes', 'array', 'list'] : ['sometimes', 'accepted'];
                    if ($multiple) {
                        $rules['remove_files.'.$key.'.*'] = ['required', 'uuid', 'distinct'];
                    }
                }
                $presence = $required && $stored === null ? 'required' : 'nullable';
                $fileRules = $this->fileRules($settings);
                if ($multiple) {
                    $rules[$key] = ['bail', $presence, 'array', 'list'];
                    $rules[$key.'.*'] = ['bail', 'required', ...$fileRules];
                } else {
                    $rules[$key] = ['bail', $presence, ...$fileRules];
                }

                continue;
            }
            $typeRules = match ($column['type']) {
                'editor' => ['string', 'max:'.MenuEditor::MAX_LENGTH],
                'number' => ['numeric', 'regex:/^-?\d{1,18}(\.\d{1,8})?$/D'],
                'date' => ['string', 'date_format:Y-m-d'],
                'email' => ['string', 'email', 'max:254'],
                'select' => ['string', Rule::in($column['options'])],
                'relation' => ['integer', $this->relationRule($source)],
                'textarea' => ['string', 'max:5000'],
                default => ['string', $column['key'] === 'title' ? 'max:150' : 'max:255'],
            };
            $rules[$column['key']] = ['bail', $required ? 'required' : 'nullable', ...$typeRules];
        }
        $rules['remove_files'] = $removable ? ['sometimes', Rule::array($removable)] : ['missing'];
        $rules['upload_count'] = ['sometimes', 'integer', 'min:0'];

        return $rules;
    }

    private function fileRules(array $settings): array
    {
        return [
            'file', 'max:'.($settings['file_max_mb'] * 1024),
            'extensions:'.implode(',', $settings['file_extensions']),
            function (string $attribute, UploadedFile $file, Closure $fail): void {
                $extension = strtolower($file->getClientOriginalExtension());
                if (! in_array($file->getMimeType(), MenuFile::mimeTypes($extension), true)) {
                    $fail('Isi file :attribute tidak sesuai dengan ekstensi .'.$extension.'.');
                }
            },
        ];
    }

    private function relationRule(Menu $source): Exists
    {
        $rule = Rule::exists($source->relationTable(), 'id');
        if (! $source->isUserSource()) {
            $rule->where('menu_id', $source->id);
            if ($this->user()->role->ownOnly($source, 'view')) {
                abort_if($source->ownerKey() === null, 403);
                $rule->where('user_id', $this->user()->id);
            }
        }

        return $rule;
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            $menu = $this->route('menu');
            $count = count(array_filter(Arr::flatten($this->allFiles())));
            if ($count > MenuFile::uploadLimit() || $this->integer('upload_count') > MenuFile::uploadLimit()) {
                $validator->errors()->add('upload_count', 'Unggah maksimal '.MenuFile::uploadLimit().' file baru dalam satu kali simpan.');
            } elseif ($this->has('upload_count') && $this->integer('upload_count') !== $count) {
                $validator->errors()->add('upload_count', 'Sebagian file belum diterima. Pilih kembali file dan coba lagi.');
            }
            $sources = $menu->readableSources($this->user());
            foreach ($menu->readableColumns($this->user()) as $column) {
                if ($this->user()->role->columnMode($menu, $column) !== 'edit') {
                    continue;
                }
                if ($column['type'] === 'file' && empty($column['file_multiple']) && $this->hasFile($column['key']) && $this->has('remove_files.'.$column['key'])) {
                    $validator->errors()->add($column['key'], 'Pilih salah satu tindakan untuk '.$column['label'].', ganti file atau hapus file.');
                }
                if ($column['type'] === 'relation' && ! $menu->assignsCreator($column, $this->user()) && $this->user()->role->requiresColumn($column) && ! $sources->has($column['source_menu_id'])
                    && ! $this->route('item')?->columnValue($column['key'])) {
                    $validator->errors()->add($column['key'], 'Sumber untuk '.$column['label'].' tidak tersedia. Hubungi Admin untuk memeriksa status menu dan izin Lihat.');
                }
            }
        }];
    }

    public function attributes(): array
    {
        $columns = $this->route('menu')->readableColumns($this->user());
        $labels = array_column($columns, 'label', 'key');
        foreach ($columns as $column) {
            if (! empty($column['file_multiple'])) {
                $labels[$column['key'].'.*'] = $column['label'].' ke-:position';
            }
        }

        return $labels;
    }

    public function messages(): array
    {
        return [
            '*.regex' => ':Attribute harus berupa angka dengan maksimal 18 digit dan 8 angka desimal.',
            '*.missing' => 'Anda tidak dapat mengatur :attribute secara manual.',
            '*.exists' => 'Pilihan :attribute tidak ditemukan di menu sumber.',
            '*.file' => ':Attribute harus berupa file.',
            '*.uploaded' => 'Unggahan :attribute gagal. Periksa ukuran file dan coba kembali.',
            '*.extensions' => 'Ekstensi file :attribute tidak diizinkan.',
            '*.array' => 'Pilih file untuk :attribute melalui formulir unggahan.',
            'remove_files.missing' => 'Anda tidak dapat menghapus file ini.',
            'remove_files.array' => 'File yang dipilih tidak dapat dihapus.',
            'remove_files.*.*.uuid' => 'Identitas file tidak valid.',
            'remove_files.*.*.distinct' => 'File yang sama dipilih lebih dari sekali.',
        ];
    }
}
