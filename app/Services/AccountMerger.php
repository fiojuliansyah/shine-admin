<?php

namespace App\Services;

use App\Models\Profile;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Gabungkan akun dobel milik orang yang sama: semua data akun $source dipindah ke $target,
 * lalu akun $source dihapus. Dipakai menu Validasi Data.
 *
 * - Lamaran, dokumen, surat terbit, riwayat karier, tiket, notifikasi, site, jabatan -> pindah.
 * - Profil & pengaturan gaji: kolom kosong di target diisi dari source (tidak menimpa).
 * - Email, password & No HP source dipakai bila $useSourceLogin (agar pemilik tetap bisa login
 *   dengan email/password yang ia kenal).
 */
class AccountMerger
{
    /** Tabel dengan kolom user_id yang cukup dipindahkan ke akun target. */
    private const USER_ID_TABLES = [
        'applicants', 'documents', 'generates', 'mutations', 'support_tickets',
        'support_ticket_updates', 'user_notifications', 'careers',
    ];

    public static function merge(User $source, User $target, bool $useSourceLogin = true): array
    {
        if ($source->id === $target->id) {
            throw new \InvalidArgumentException('Akun sumber dan tujuan sama.');
        }

        $moved = [];

        DB::transaction(function () use ($source, $target, $useSourceLogin, &$moved) {
            foreach (self::USER_ID_TABLES as $table) {
                if (! \Illuminate\Support\Facades\Schema::hasTable($table)) {
                    continue;
                }
                $count = DB::table($table)->where('user_id', $source->id)->update(['user_id' => $target->id]);
                if ($count) {
                    $moved[$table] = $count;
                }
            }

            // Kolom rujukan lain ke akun
            DB::table('mutations')->where('created_by', $source->id)->update(['created_by' => $target->id]);
            DB::table('applicants')->where('approve_id', $source->id)->update(['approve_id' => $target->id]);
            DB::table('users')->where('leader_id', $source->id)->update(['leader_id' => $target->id]);

            // Site yang dipimpin (pivot) tanpa duplikat
            $targetSites = DB::table('user_has_sites')->where('user_id', $target->id)->pluck('site_id')->all();
            DB::table('user_has_sites')->where('user_id', $source->id)->whereNotIn('site_id', $targetSites)
                ->update(['user_id' => $target->id]);
            DB::table('user_has_sites')->where('user_id', $source->id)->delete();

            // Profil: isi kolom kosong target dari source
            $sourceProfile = Profile::where('user_id', $source->id)->first();
            if ($sourceProfile) {
                $targetProfile = Profile::firstOrNew(['user_id' => $target->id]);
                foreach ($sourceProfile->getAttributes() as $column => $value) {
                    if (in_array($column, ['id', 'user_id', 'created_at', 'updated_at'], true)) {
                        continue;
                    }
                    if (blank($targetProfile->{$column}) && filled($value)) {
                        $targetProfile->{$column} = $value;
                    }
                }
                $targetProfile->save();
                $sourceProfile->delete();
            }

            // Pengaturan gaji: pakai milik source bila target belum punya
            if (\Illuminate\Support\Facades\Schema::hasTable('salary_settings')) {
                if (! DB::table('salary_settings')->where('user_id', $target->id)->exists()) {
                    DB::table('salary_settings')->where('user_id', $source->id)->update(['user_id' => $target->id]);
                }
                DB::table('salary_settings')->where('user_id', $source->id)->delete();
            }

            // Jabatan & role: gabungan keduanya
            $target->syncRoles($target->roles->merge($source->roles)->unique('id')->values());

            // Data akun: isi kolom kosong target; login dari source bila diminta
            $updates = [];
            foreach (['nik', 'phone', 'site_id', 'employee_nik', 'profile_qr'] as $column) {
                if (blank($target->{$column}) && filled($source->{$column})) {
                    $updates[$column] = $source->{$column};
                }
            }
            if ($useSourceLogin && filled($source->email)) {
                $updates['email'] = $source->email;
                $updates['password'] = $source->getRawOriginal('password');
                if (filled($source->phone)) {
                    $updates['phone'] = $source->phone;
                }
            }
            if ($source->is_employee) {
                $updates['is_employee'] = 1;
            }

            // Akun source dihapus lebih dulu agar email/NIK unik bisa dipakai target
            $sourceEmail = $source->email;
            $source->tokens()->delete();
            if (\Illuminate\Support\Facades\Schema::hasTable('sessions')) {
                DB::table('sessions')->where('user_id', $source->id)->delete();
            }
            $source->syncRoles([]);
            DB::table('users')->where('id', $source->id)->delete();

            if ($updates) {
                DB::table('users')->where('id', $target->id)->update($updates + ['updated_at' => now()]);
            }

            Log::info('Akun digabung', [
                'source_id' => $source->id, 'source_email' => $sourceEmail,
                'target_id' => $target->id, 'moved' => $moved, 'by' => auth()->id(),
            ]);
        });

        return $moved;
    }
}
