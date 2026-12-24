<?php

namespace App\Console\Commands;

use App\Models\Role;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class CreateAdmin extends Command
{
    protected $signature = 'admin:create {email} {--name=Administrator} {--generate : Buat kata sandi acak dan tampilkan sekali}';

    protected $description = 'Buat akun admin baru tanpa mengubah akun yang sudah ada';

    public function handle(): int
    {
        $email = strtolower(trim($this->argument('email')));
        $name = trim($this->option('name'));
        $password = $this->option('generate') ? Str::random(20) : $this->secret('Kata sandi (minimal 8 karakter)');
        $validator = Validator::make(compact('email', 'name', 'password'), [
            'email' => ['required', 'email', 'max:255', 'unique:users'],
            'name' => ['required', 'string', 'max:100'],
            'password' => ['required', 'string', 'min:8', 'max:72'],
        ]);

        if ($validator->fails()) {
            $this->error($validator->errors()->first());

            return self::FAILURE;
        }

        $admin = new User($validator->validated());
        $admin->role_id = Role::ADMIN;
        $admin->save();

        $this->info("Admin {$email} berhasil dibuat.");
        if ($this->option('generate')) {
            $this->line("Kata sandi sementara: {$password}");
        }

        return self::SUCCESS;
    }
}
