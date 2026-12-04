<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;

class CreateAdmin extends Command
{
    protected $signature = 'sss:admin {email?}';

    protected $description = 'Buat akun admin SSS secara interaktif';

    public function handle(): int
    {
        $email = $this->argument('email') ?: $this->ask('Email admin');
        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->error('Email tidak valid.');

            return 1;
        }
        if (User::where('email', $email)->exists()) {
            $this->error('Email sudah terdaftar.');

            return 1;
        }
        $name = $this->ask('Nama admin', 'Admin SSS');
        $password = $this->secret('Password (minimal 12 karakter)');
        if (strlen($password ?? '') < 12) {
            $this->error('Password minimal 12 karakter.');

            return 1;
        }
        User::create(['name' => $name, 'email' => $email, 'password' => Hash::make($password)]);
        $this->info('Akun admin berhasil dibuat.');

        return 0;
    }
}
