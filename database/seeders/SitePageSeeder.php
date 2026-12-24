<?php

namespace Database\Seeders;

use App\Models\SitePage;
use Illuminate\Database\Seeder;

class SitePageSeeder extends Seeder
{
    public function run(): void
    {
        SitePage::firstOrCreate(['slug' => 'tentang-kami'], [
            'title' => 'Tentang kami', 'summary' => 'Kenali tim dan layanan kami.',
            'appearance' => ['theme' => 'soft', 'align' => 'center', 'width' => 'narrow'],
            'blocks' => [['type' => 'text', 'heading' => 'Cerita kami', 'body' => '<p>Tambahkan cerita tentang awal perjalanan tim Anda di sini.</p>']],
            'audience' => 'members', 'published' => false, 'show_nav' => false,
        ]);
    }
}
