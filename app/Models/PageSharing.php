<?php

namespace App\Models;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

final class PageSharing
{
    public static function coverUrl(SitePage $page): ?string
    {
        $path = $page->appearance['cover'] ?? null;

        return $path ? route('pages.cover', [$page->slug, basename($path)]) : null;
    }

    public static function save(SitePage $page, array $data, ?UploadedFile $upload, bool $remove): void
    {
        $previous = $page->appearance['cover'] ?? null;
        $cover = $remove ? null : $previous;
        if ($upload) {
            $cover = $upload->store('page-covers', 'local');
            if (! $cover) {
                throw ValidationException::withMessages(['share_image' => 'Gambar untuk berbagi gagal disimpan.']);
            }
        }
        if ($cover) {
            $data['appearance']['cover'] = $cover;
        }
        try {
            $page->fill($data)->saveOrFail();
        } catch (Throwable $error) {
            if ($cover && $cover !== $previous) {
                Storage::disk('local')->delete($cover);
            }
            throw $error;
        }
        if ($previous && $previous !== $cover) {
            Storage::disk('local')->delete($previous);
        }
    }

    public static function duplicate(SitePage $page): SitePage
    {
        $copy = $page->replicate();
        $copy->published = false;
        $copy->show_nav = false;
        $copy->title = 'Salinan '.mb_substr($page->title, 0, 112);
        $stem = rtrim(substr($page->slug, 0, 80), '-').'-salinan';
        $slug = $stem;
        for ($i = 2; SitePage::where('slug', $slug)->exists(); $i++) {
            $slug = $stem.'-'.$i;
        }
        $copy->slug = $slug;
        $appearance = $page->appearance;
        $path = null;
        if (isset($appearance['cover'])) {
            $path = 'page-covers/'.Str::uuid().'.'.pathinfo($appearance['cover'], PATHINFO_EXTENSION);
            if (! Storage::disk('local')->copy($appearance['cover'], $path)) {
                throw ValidationException::withMessages(['share_image' => 'Gambar halaman tidak dapat disalin.']);
            }
            $appearance['cover'] = $path;
            $copy->appearance = $appearance;
        }
        try {
            $copy->saveOrFail();
        } catch (Throwable $error) {
            if ($path) {
                Storage::disk('local')->delete($path);
            }
            throw $error;
        }

        return $copy;
    }
}
