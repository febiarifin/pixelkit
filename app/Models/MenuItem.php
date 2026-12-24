<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MenuItem extends Model
{
    use HasFactory;

    private ?array $columnNames = null;

    public function menu(): BelongsTo
    {
        return $this->belongsTo(Menu::class);
    }

    public function columnValue(string $key): ?string
    {
        if (! $this->exists) {
            return null;
        }

        $this->columnNames ??= Menu::catalog()->get('menu-'.$this->menu_id)->columnNames();
        $name = $this->columnNames[$key] ?? null;
        $value = $this->getAttributes()[$name] ?? null;

        return $value === null ? null : (string) $value;
    }

    public function getTitleAttribute(): ?string
    {
        return $this->columnValue('title');
    }

    public function getDescriptionAttribute(): ?string
    {
        return $this->columnValue('description');
    }
}
