<?php

use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use League\Flysystem\UnableToRetrieveMetadata;

Artisan::command('serap:buat-admin', function (): int {
    if (! $this->input->isInteractive()) {
        $this->error('Jalankan perintah ini dari terminal interaktif.');

        return 1;
    }

    $name = $this->ask('Nama admin');
    $email = mb_strtolower(trim((string) $this->ask('Email admin')));
    $password = $this->secret('Kata sandi (minimal 12 karakter)');
    $confirmation = $this->secret('Ulangi kata sandi');
    $validator = Validator::make([
        'name' => $name, 'email' => $email,
        'password' => $password, 'password_confirmation' => $confirmation,
    ], [
        'name' => ['required', 'string', 'max:255'],
        'email' => ['required', 'email', 'max:255', 'unique:users,email'],
        'password' => ['required', 'string', 'min:12', 'confirmed'],
    ]);

    if ($validator->fails() || strlen((string) $password) > 72) {
        $this->error('Akun tidak dibuat. Periksa nama, email unik, dan kata sandi (minimal 12 karakter, maksimal 72 byte).');

        return 1;
    }

    User::create($validator->safe()->only(['name', 'email', 'password']) + [
        'role' => User::ROLE_ADMIN, 'is_active' => true,
    ]);
    $this->info('Akun admin dibuat.');

    return 0;
})->purpose('Buat akun administrator Serap secara interaktif');

Artisan::command('serap:bersihkan-unggahan', function (): void {
    $disk = Storage::disk('local');
    $cutoff = now()->subMinutes((int) config('session.lifetime'))->timestamp;

    foreach ($disk->files('rekap-temp') as $path) {
        try {
            if ($disk->lastModified($path) < $cutoff) {
                $disk->delete($path);
            }
        } catch (UnableToRetrieveMetadata $exception) {
            if ($disk->exists($path)) {
                throw $exception;
            }
        }
    }
})->purpose('Hapus unggahan rekap sementara yang kedaluwarsa');

Schedule::command('serap:bersihkan-unggahan')->hourly()->withoutOverlapping();
