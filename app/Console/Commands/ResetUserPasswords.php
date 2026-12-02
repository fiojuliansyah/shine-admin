<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * Reset password semua akun KECUALI admin.
 *
 * Admin = user yang punya izin "view-desktop" (akses dashboard manage), langsung atau lewat
 * role, ditambah role "App Administrator". Akun admin tidak disentuh sama sekali.
 *
 * Contoh:
 *   php artisan users:reset-passwords --dry-run          # lihat dulu jumlah akun yang kena
 *   php artisan users:reset-passwords                    # reset ke 123456 (minta konfirmasi)
 *   php artisan users:reset-passwords --password=Rahasia1 --force
 */
class ResetUserPasswords extends Command
{
    protected $signature = 'users:reset-passwords
        {--password=123456 : Password baru untuk semua akun non-admin}
        {--dry-run : Hanya tampilkan jumlah & contoh akun, tanpa mengubah apa pun}
        {--force : Jalankan tanpa pertanyaan konfirmasi}';

    protected $description = 'Reset password semua akun kecuali admin (default: 123456)';

    public function handle(): int
    {
        $password = (string) $this->option('password');
        if (strlen($password) < 6) {
            $this->error('Password minimal 6 karakter (sesuai aturan login aplikasi).');

            return self::FAILURE;
        }

        $adminIds = $this->adminIds();
        if (empty($adminIds)) {
            // Tanpa admin terdeteksi, semua akun (termasuk admin) akan ikut direset -> batalkan.
            $this->error('Tidak ada akun admin yang terdeteksi. Dibatalkan agar akun admin tidak ikut direset.');

            return self::FAILURE;
        }

        $targets = User::query()->whereNotIn('id', $adminIds);
        $total = (clone $targets)->count();

        $this->info('Akun admin (TIDAK direset): ' . count($adminIds));
        $this->info('Akun yang akan direset   : ' . $total);

        if ($total === 0) {
            $this->line('Tidak ada akun yang perlu direset.');

            return self::SUCCESS;
        }

        $this->table(['ID', 'Nama', 'Email', 'NIK Karyawan'], (clone $targets)
            ->orderBy('id')->limit(10)
            ->get(['id', 'name', 'email', 'employee_nik'])
            ->map(fn ($u) => [$u->id, $u->name, $u->email, $u->employee_nik ?? '-'])
            ->all());
        if ($total > 10) {
            $this->line('... dan ' . ($total - 10) . ' akun lainnya.');
        }

        if ($this->option('dry-run')) {
            $this->warn('Mode simulasi (--dry-run): tidak ada yang diubah.');

            return self::SUCCESS;
        }

        if (! $this->option('force') && ! $this->confirm("Reset password {$total} akun di atas menjadi \"{$password}\"?", false)) {
            $this->line('Dibatalkan.');

            return self::SUCCESS;
        }

        // Satu hash dipakai untuk semua akun (bcrypt per akun bisa memakan waktu beberapa menit
        // untuk ribuan user). Update lewat query builder: tidak membuat ribuan baris activity log
        // berisi hash password. remember_token dikosongkan agar sesi "ingat saya" lama tidak berlaku.
        $hash = Hash::make($password);
        $updated = 0;

        DB::transaction(function () use ($targets, $hash, &$updated) {
            $updated = (clone $targets)->update([
                'password' => $hash,
                'remember_token' => null,
                'updated_at' => now(),
            ]);
        });

        Log::warning('users:reset-passwords dijalankan', [
            'updated' => $updated,
            'excluded_admins' => count($adminIds),
        ]);

        $this->info("Selesai. {$updated} akun direset. Akun admin tidak diubah.");
        $this->warn('Sarankan karyawan segera mengganti password setelah login.');

        return self::SUCCESS;
    }

    /** ID user admin: punya izin view-desktop (langsung / lewat role) atau role App Administrator. */
    private function adminIds(): array
    {
        $ids = collect();

        if (Permission::where('name', 'view-desktop')->exists()) {
            $ids = $ids->merge(User::permission('view-desktop')->pluck('id'));
        } else {
            $this->warn('Izin "view-desktop" tidak ditemukan; admin hanya dikenali dari role "App Administrator".');
        }

        if (Role::where('name', 'App Administrator')->exists()) {
            $ids = $ids->merge(User::role('App Administrator')->pluck('id'));
        }

        return $ids->unique()->values()->all();
    }
}
