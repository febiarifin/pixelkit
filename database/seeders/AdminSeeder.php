<?php

namespace Database\Seeders;

use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use RuntimeException;

class AdminSeeder extends Seeder
{
    public function run(): void
    {
        $settings = config('auth.admin_seed');
        $email = strtolower(trim((string) $settings['email']));
        $local = app()->environment('local', 'testing');

        if ($email === '' && User::where('role_id', Role::ADMIN)->exists()) {
            $this->command?->info('Admin sudah tersedia. Akun lama dipertahankan.');

            return;
        }
        if ($email === '' && $local) {
            $email = 'admin@example.test';
        }
        $existing = User::whereRaw('LOWER(email) = ?', [$email])->first();
        if ($existing) {
            if (! $existing->isAdmin()) {
                throw new RuntimeException('ADMIN_EMAIL sudah digunakan oleh akun non-admin. Gunakan alamat lain.');
            }
            $this->command?->info('Admin sudah tersedia. Akun lama dipertahankan.');

            return;
        }

        $generate = blank($settings['password']);
        if (! $local && ($email === '' || $generate)) {
            throw new RuntimeException('Isi ADMIN_EMAIL dan ADMIN_PASSWORD sebelum menjalankan seeder admin.');
        }

        $data = Validator::make([
            'name' => trim((string) $settings['name']),
            'email' => $email,
            'password' => $generate ? Str::random(24) : $settings['password'],
        ], [
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'string', 'min:8', 'max:72'],
        ])->validate();

        $admin = new User($data);
        $admin->role_id = Role::ADMIN;
        $admin->save();

        $this->command?->info("Admin {$email} berhasil dibuat.");
        if ($generate) {
            $this->command?->line('Kata sandi sementara: '.$data['password']);
        }
    }
}
