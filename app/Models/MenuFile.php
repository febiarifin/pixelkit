<?php

namespace App\Models;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Mime\MimeTypes;

final class MenuFile
{
    public const EXTENSIONS = ['pdf', 'jpg', 'jpeg', 'png', 'webp', 'docx', 'xlsx', 'txt'];

    private const BLOCKED = [
        'php', 'php3', 'php4', 'php5', 'php7', 'php8', 'phtml', 'phar', 'phps', 'pht',
        'asp', 'aspx', 'jsp', 'cgi', 'html', 'htm', 'xhtml', 'js', 'mjs', 'cjs', 'svg', 'svgz',
        'exe', 'msi', 'dll', 'com', 'scr', 'cmd', 'bat', 'sh', 'bash', 'ps1', 'vbs', 'jar', 'lnk',
    ];

    /** @var list<string> */
    private array $created = [];

    /** @var list<string> */
    private array $obsolete = [];

    public static function serverLimitMb(): float
    {
        return floor(UploadedFile::getMaxFilesize() / 1048576 * 100) / 100;
    }

    public static function uploadLimit(): int
    {
        return (int) ini_get('max_file_uploads');
    }

    /** @return array{file_extensions:list<string>,file_max_mb:float,file_multiple:bool} */
    public static function settings(array $column): array
    {
        return [
            'file_extensions' => $column['file_extensions'] ?? self::EXTENSIONS,
            'file_max_mb' => min((float) ($column['file_max_mb'] ?? 10), self::serverLimitMb()),
            'file_multiple' => (bool) ($column['file_multiple'] ?? false),
        ];
    }

    /** @return list<string> */
    public static function mimeTypes(string $extension): array
    {
        if (! preg_match('/^[a-z0-9]{1,16}$/D', $extension) || in_array($extension, self::BLOCKED, true)) {
            return [];
        }
        $types = MimeTypes::getDefault()->getMimeTypes($extension);
        if (in_array($extension, ['csv', 'tsv'], true)) {
            $types[] = 'text/plain';
        }

        return $types;
    }

    /** @return array<string,string> Attachments by UUID. Single files retain the original storage format. */
    public static function entries(?string $stored): array
    {
        if ($stored === null) {
            return [];
        }
        $list = str_starts_with($stored, '[') ? json_decode($stored, true, flags: JSON_THROW_ON_ERROR) : [$stored];
        $entries = [];
        foreach ($list as $entry) {
            $id = Str::before($entry, '/');
            if (Str::isUuid($id) && str_contains($entry, '/')) {
                $entries[$id] = $entry;
            }
        }

        return $entries;
    }

    /** Apply edits to the locked row. Keep existing files until the database commits. */
    public function apply(Menu $menu, MenuItem $item, array $column, array $values, bool $required): ?string
    {
        $key = $column['key'];
        $multiple = $column['file_multiple'] ?? false;
        $existing = self::entries($item->columnValue($key));
        $uploads = $values[$key] ?? [];
        $uploads = $uploads instanceof UploadedFile ? [$uploads] : $uploads;
        $remove = $values['remove_files'][$key] ?? [];
        if (! $multiple && ($uploads || $remove)) {
            $remove = array_keys($existing);
        }
        if (array_diff($remove, array_keys($existing))) {
            throw ValidationException::withMessages([$key => 'Daftar lampiran berubah. Muat ulang formulir sebelum menyimpan.']);
        }
        foreach ($remove as $id) {
            $this->obsolete[] = self::path($menu, $key, $existing[$id]);
            unset($existing[$id]);
        }
        if ($required && ! $existing && ! $uploads) {
            throw ValidationException::withMessages([$key => $column['label'].' wajib diisi. Sisakan atau unggah setidaknya satu file.']);
        }
        if (! $uploads && ! $remove) {
            return $item->columnValue($key);
        }
        $entries = array_values($existing);
        foreach ($uploads as $file) {
            $value = self::store($menu, $key, $file);
            $this->created[] = self::path($menu, $key, $value);
            $entries[] = $value;
        }
        if (count($entries) <= 1) {
            return $entries[0] ?? null;
        }
        $encoded = json_encode($entries, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (strlen($encoded) > 65535) {
            throw ValidationException::withMessages([$key => 'Daftar lampiran terlalu panjang. Kurangi jumlah file atau pendekkan namanya.']);
        }

        return $encoded;
    }

    public function rollback(): void
    {
        self::delete($this->created);
    }

    public function commit(): void
    {
        self::delete($this->obsolete);
    }

    /** Only the generated ID is used for storage. The display name stays in the menu record. */
    public static function store(Menu $menu, string $key, UploadedFile $upload): string
    {
        $id = (string) Str::uuid();
        $stem = pathinfo($upload->getClientOriginalName(), PATHINFO_FILENAME);
        $stem = trim(preg_replace('/[^\pL\pN _().-]/u', '', $stem) ?? '', ' .');
        $name = (mb_substr($stem, 0, 120) ?: 'file').'.'.strtolower($upload->getClientOriginalExtension());
        $value = $id.'/'.$name;

        if (! Storage::disk('local')->putFileAs(self::directory($menu, $key), $upload, $id, 'private')) {
            throw ValidationException::withMessages([$key => 'File gagal disimpan. Silakan unggah kembali.']);
        }

        return $value;
    }

    private static function directory(Menu $menu, string $key): string
    {
        return 'menu-files/'.$menu->id.'/'.$key;
    }

    public static function name(string $value): string
    {
        return Str::after($value, '/');
    }

    public static function path(Menu $menu, string $key, ?string $value): ?string
    {
        if (! $value || ! str_contains($value, '/')) {
            return null;
        }
        $id = Str::before($value, '/');

        return Str::isUuid($id) ? self::directory($menu, $key).'/'.$id : null;
    }

    /** @param list<string> $paths */
    public static function delete(array $paths): void
    {
        if ($paths && ! Storage::disk('local')->delete($paths)) {
            logger()->warning('Sebagian file menu tidak dapat dihapus.', ['paths' => $paths]);
        }
    }
}
