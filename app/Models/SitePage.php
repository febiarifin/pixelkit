<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['title', 'slug', 'summary', 'appearance', 'blocks', 'published', 'audience', 'show_nav'])]
class SitePage extends Model
{
    use HasFactory;

    public const THEMES = ['light' => 'Terang', 'soft' => 'Lembut', 'dark' => 'Gelap'];

    public const LAYOUTS = ['cards' => 'Kartu', 'list' => 'Daftar', 'table' => 'Tabel'];

    public const MAX_BLOCKS = 12;

    public const OPERATORS = ['=' => 'Sama dengan', '!=' => 'Berbeda dari', 'contains' => 'Mengandung', '>' => 'Lebih dari', '>=' => 'Minimal', '<' => 'Kurang dari', '<=' => 'Maksimal'];

    public const IMAGE_SIZES = ['auto' => 'Otomatis', 'small' => 'Kecil', 'medium' => 'Sedang', 'large' => 'Besar', 'original' => 'Rasio asli'];

    public const GAPS = ['compact' => 'Rapat', 'regular' => 'Normal', 'airy' => 'Renggang'];

    public const POSITIONS = ['left' => 'Kiri', 'center' => 'Tengah', 'right' => 'Kanan'];

    protected function casts(): array
    {
        return ['appearance' => 'array', 'blocks' => 'array', 'published' => 'boolean', 'show_nav' => 'boolean'];
    }

    public function isPublic(): bool
    {
        return $this->audience === 'public';
    }

    public function url(): string
    {
        return route('pages.show', $this->slug);
    }

    public function manageableBy(User $actor): bool
    {
        return ! $this->isPublic() || $actor->isAdmin();
    }

    public function detailUrl(array $options, string $record): string
    {
        $route = empty($options['prefix']) ? 'pages.detail' : 'pages.group-detail';

        return route($route, array_filter(['page' => $this->slug, 'prefix' => $options['prefix'] ?? null, 'record' => $record], fn ($part) => $part !== null));
    }
}
