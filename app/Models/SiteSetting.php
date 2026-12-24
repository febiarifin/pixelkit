<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['registration_enabled', 'landing_enabled', 'preferences', 'homepage_id'])]
class SiteSetting extends Model
{
    protected function casts(): array
    {
        return [
            'registration_enabled' => 'boolean', 'landing_enabled' => 'boolean',
            'preferences' => 'array', 'homepage_id' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::saved(fn () => request()->attributes->remove('site.settings'));
    }

    public static function current(): self
    {
        $attributes = request()->attributes;
        if (! $attributes->has('site.settings')) {
            $attributes->set('site.settings', self::query()->findOrFail(1));
        }

        return $attributes->get('site.settings');
    }

    public function option(string $key, mixed $default = null): mixed
    {
        return $this->preferences[$key] ?? $default;
    }

    public function name(): string
    {
        return $this->option('site_name', config('app.name'));
    }

    public function assetUrl(string $key): string
    {
        return $this->option($key) ? route('site.asset', ['type' => $key, 'v' => pathinfo($this->option($key), PATHINFO_FILENAME)]) : asset('pixelkit.svg');
    }
}
