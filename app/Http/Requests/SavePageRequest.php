<?php

namespace App\Http\Requests;

use App\Models\Menu;
use App\Models\MenuEditor;
use App\Models\PageContent;
use App\Models\SitePage;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class SavePageRequest extends FormRequest
{
    public function authorize(): bool
    {
        $actor = $this->user();
        $page = $this->route('page');

        return ($actor->isAdmin() || $this->input('audience') !== 'public')
            && (! $page || $page->manageableBy($actor));
    }

    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:120'],
            'slug' => ['required', 'string', 'max:100', 'regex:/\A[a-z0-9]+(?:-[a-z0-9]+)*\z/', Rule::unique(SitePage::class)->ignore($this->route('page'))],
            'summary' => ['nullable', 'string', 'max:500'],
            'audience' => ['required', Rule::in(['members', 'public'])],
            'published' => ['required', 'boolean'],
            'show_nav' => ['required', 'boolean'],
            'appearance' => ['required', 'array:theme,align,width,accent,button,url,meta_title,meta_description'],
            'appearance.theme' => ['required', Rule::in(array_keys(SitePage::THEMES))],
            'appearance.align' => ['required', Rule::in(['left', 'center'])],
            'appearance.width' => ['required', Rule::in(['narrow', 'wide'])],
            'appearance.accent' => ['nullable', 'regex:/\A#[a-f0-9]{6}\z/i'],
            'appearance.button' => ['required_with:appearance.url', 'nullable', 'string', 'max:48'],
            'appearance.url' => ['required_with:appearance.button', 'nullable', 'string', 'max:500', $this->safeUrl(...)],
            'appearance.meta_title' => ['nullable', 'string', 'max:100'],
            'appearance.meta_description' => ['nullable', 'string', 'max:250'],
            'share_image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048', 'dimensions:max_width=4000,max_height=4000'],
            'remove_share_image' => ['sometimes', 'boolean'],
            'builder' => ['sometimes', 'boolean'],
            'builder_complete' => ['required_with:builder', 'boolean'],
            'blocks' => ['required', 'array', 'min:1', 'max:'.SitePage::MAX_BLOCKS],
            'blocks.*' => ['array:type,heading,body,menu_id,fields,layout,order,limit,ids,options'],
            'blocks.*.type' => ['required', Rule::in(['text', 'data'])],
            'blocks.*.heading' => ['nullable', 'string', 'max:120'],
            'blocks.*.body' => ['required_if:blocks.*.type,text', 'nullable', 'string', 'max:'.MenuEditor::MAX_LENGTH],
            'blocks.*.menu_id' => ['required_if:blocks.*.type,data', 'nullable', 'integer', 'min:1'],
            'blocks.*.fields' => ['required_if:blocks.*.type,data', 'array', 'list', 'min:1', 'max:'.Menu::MAX_COLUMNS],
            'blocks.*.fields.*' => ['string', 'max:80'],
            'blocks.*.layout' => ['required_if:blocks.*.type,data', Rule::in(array_keys(SitePage::LAYOUTS))],
            'blocks.*.order' => ['required_if:blocks.*.type,data', Rule::in(array_keys(Menu::TABLE_ORDERS))],
            'blocks.*.limit' => ['required_if:blocks.*.type,data', 'integer', 'between:1,60'],
            'blocks.*.ids' => ['nullable', 'string', 'max:1200', 'regex:/\A[1-9]\d{0,17}(?:\s*,\s*[1-9]\d{0,17}){0,59}\z/'],
            'blocks.*.options' => ['sometimes', 'array:columns,gap,image,align,search,paginate,filters,detail_by,details,detail_label,prefix,phone,message,wa_label,download,download_label,link,link_label'],
            'blocks.*.options.columns' => ['nullable', 'integer', 'between:1,6'],
            'blocks.*.options.gap' => [Rule::in(array_keys(SitePage::GAPS))],
            'blocks.*.options.image' => [Rule::in(array_keys(SitePage::IMAGE_SIZES))],
            'blocks.*.options.align' => [Rule::in(array_keys(SitePage::POSITIONS))],
            'blocks.*.options.search' => ['boolean'],
            'blocks.*.options.paginate' => ['boolean'],
            'blocks.*.options.filters' => ['array', 'max:3'],
            'blocks.*.options.filters.*' => ['array:field,operator,value'],
            'blocks.*.options.filters.*.field' => ['nullable', 'string', 'max:80'],
            'blocks.*.options.filters.*.operator' => ['required_with:blocks.*.options.filters.*.field', Rule::in(array_keys(SitePage::OPERATORS))],
            'blocks.*.options.filters.*.value' => ['nullable', 'string', 'max:200'],
            'blocks.*.options.detail_by' => ['nullable', 'string', 'max:80'],
            'blocks.*.options.details' => ['array', 'list', 'min:1', 'max:'.Menu::MAX_COLUMNS],
            'blocks.*.options.details.*' => ['string', 'max:80'],
            'blocks.*.options.prefix' => ['nullable', 'string', 'max:48', 'regex:/\A[a-z0-9]+(?:-[a-z0-9]+)*\z/'],
            'blocks.*.options.detail_label' => ['nullable', 'string', 'max:48'],
            'blocks.*.options.phone' => ['nullable', 'string', 'regex:/\A\+?[1-9][0-9]{6,14}\z/'],
            'blocks.*.options.message' => ['nullable', 'string', 'max:500'],
            'blocks.*.options.wa_label' => ['nullable', 'string', 'max:48'],
            'blocks.*.options.download' => ['nullable', 'string', 'max:80'],
            'blocks.*.options.download_label' => ['nullable', 'string', 'max:48'],
            'blocks.*.options.link' => ['nullable', 'string', 'max:500', $this->safeUrl(...)],
            'blocks.*.options.link_label' => ['nullable', 'string', 'max:48'],
        ];
    }

    private function safeUrl(string $attribute, mixed $url, \Closure $fail): void
    {
        if (! is_string($url) || preg_match('/[\x00-\x20\\\\]/', $url) ||
            (! preg_match('~^/(?!/)~', $url) && ! (preg_match('~^https?://~i', $url) && filter_var($url, FILTER_VALIDATE_URL)))) {
            $fail('Gunakan alamat tombol berawalan /, https:// atau http://.');
        }
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            $content = new PageContent($this->input('audience') === 'public' ? null : $this->user());
            $prefixes = [];
            foreach ($this->input('blocks') as $index => $block) {
                if ($block['type'] === 'text') {
                    if (! MenuEditor::clean($block['body'])) {
                        $validator->errors()->add("blocks.$index.body", 'Isi teks tidak boleh kosong.');
                    }

                    continue;
                }
                $menu = Menu::catalog()->get('menu-'.$block['menu_id']);
                $fields = $menu ? $content->fields($menu) : [];
                if (array_diff($block['fields'], array_keys($fields)) || count($block['fields']) !== count(array_unique($block['fields']))) {
                    $validator->errors()->add("blocks.$index.fields", 'Periksa menu dan pilihan kolom. Kolom harus tersedia untuk audiens yang dipilih.');
                }
                if (in_array($block['order'], ['az', 'za'], true) && ! in_array('title', $block['fields'], true)) {
                    $validator->errors()->add("blocks.$index.order", 'Sertakan kolom utama untuk urutan A–Z atau Z–A.');
                }
                $options = $block['options'] ?? [];
                $key = "blocks.$index.options";
                $by = $options['detail_by'] ?? null;
                if ($by !== null) {
                    if ($by !== 'id' && ! in_array($fields[$by]['type'] ?? null, ['text', 'textarea'], true)) {
                        $validator->errors()->add("$key.detail_by", 'Pilih ID atau kolom teks yang dapat dibaca untuk alamat detail.');
                    }
                    $prefix = $options['prefix'] ?? '';
                    if (isset($prefixes[$prefix])) {
                        $validator->errors()->add("$key.prefix", 'Gunakan awalan alamat berbeda jika beberapa bagian memiliki halaman detail.');
                    }
                    $prefixes[$prefix] = true;
                }
                $details = $options['details'] ?? [];
                if (array_diff($details, array_keys($fields)) || count(array_unique($details)) !== count($details)) {
                    $validator->errors()->add("$key.details", 'Periksa kembali hak akses kolom detail.');
                }
                if (isset($options['download']) && ($fields[$options['download']]['type'] ?? null) !== 'file') {
                    $validator->errors()->add("$key.download", 'Pilih kolom file yang tersedia untuk audiens ini.');
                }
                if (! empty($options['search']) && ! array_diff(array_column(array_intersect_key($fields, array_flip($block['fields'])), 'type'), ['file', 'relation'])) {
                    $validator->errors()->add("$key.search", 'Tampilkan setidaknya satu kolom selain file dan relasi untuk pencarian.');
                }
                foreach ($options['filters'] ?? [] as $filter) {
                    $field = $filter['field'] ?? null;
                    $value = $filter['value'] ?? null;
                    if ($field === null && $value === null) {
                        continue;
                    }
                    $type = $fields[$field]['type'] ?? null;
                    if ($value === null || ! $type || in_array($type, ['file', 'relation', 'editor'], true)
                        || ($type === 'number' && ! is_numeric($value))
                        || ($type === 'date' && validator(['date' => $value], ['date' => 'date_format:Y-m-d'])->fails())
                        || ($filter['operator'] === 'contains' && in_array($type, ['date', 'number'], true))) {
                        $validator->errors()->add("$key.filters", 'Periksa kolom, pembanding, dan nilai filter. Gunakan angka atau tanggal YYYY-MM-DD sesuai tipe kolom.');
                    }
                }
            }
        }];
    }

    public function messages(): array
    {
        return [
            'builder_complete.required_with' => 'Isian melampaui batas server. Kurangi jumlah kolom atau bagian sebelum menyimpan.',
            'blocks.*.options.phone.regex' => 'Gunakan kode negara dan angka tanpa spasi, misalnya 628123456789.',
            'blocks.*.options.prefix.regex' => 'Awalan detail hanya boleh berisi huruf kecil, angka, dan tanda hubung.',
            'slug.regex' => 'Gunakan huruf kecil, angka dan tanda hubung pada alamat halaman.',
            'slug.unique' => 'Alamat halaman sudah digunakan.',
            'blocks.required' => 'Tambahkan setidaknya satu bagian.',
            'blocks.*.fields.required_if' => 'Pilih minimal satu kolom untuk setiap bagian data.',
            'blocks.*.body.required_if' => 'Isi bagian teks sebelum melanjutkan.',
            'blocks.*.ids.regex' => 'Gunakan paling banyak 60 ID angka positif yang dipisah koma.',
            'appearance.url.required_with' => 'Isi alamat tujuan tombol.',
            'appearance.button.required_with' => 'Isi tulisan pada tombol.',
        ];
    }

    public function pageAttributes(): array
    {
        $data = $this->safe()->except(['share_image', 'remove_share_image', 'builder', 'builder_complete']);
        $data['blocks'] = array_map(function (array $block): array {
            $base = ['type' => $block['type'], 'heading' => $block['heading'] ?? null];
            if ($block['type'] === 'text') {
                return $base + ['body' => MenuEditor::clean($block['body'])];
            }

            $options = $block['options'] ?? [];
            $fields = array_column(Menu::catalog()->get('menu-'.$block['menu_id'])->columns(), null, 'key');
            $filters = [];
            foreach ($options['filters'] ?? [] as $filter) {
                if (isset($filter['field'])) {
                    $filters[] = $filter + ['type' => $fields[$filter['field']]['type']];
                }
            }
            $options['filters'] = $filters;
            if (empty($options['detail_by'])) {
                unset($options['details'],$options['prefix']);
            }

            return $base + [
                'options' => $options,
                'menu_id' => (int) $block['menu_id'], 'fields' => $block['fields'], 'order' => $block['order'],
                'layout' => $block['layout'], 'limit' => (int) $block['limit'],
                'ids' => empty($block['ids']) ? [] : array_values(array_unique(array_map('intval', explode(',', $block['ids'])))),
            ];
        }, array_values($data['blocks']));

        return $data;
    }
}
