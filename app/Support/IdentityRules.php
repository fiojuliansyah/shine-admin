<?php

namespace App\Support;

use Illuminate\Http\Request;

/**
 * Aturan validasi bersama untuk data identitas & rekening karyawan / pelamar.
 */
class IdentityRules
{
    /**
     * Buang spasi, titik, dan strip dari nomor identitas sebelum validasi
     * (mis. "3201 2345 6789 0123" atau rekening "123-456-789").
     */
    public static function normalize(Request $request, array $fields = ['nik', 'no_kk', 'account_number']): void
    {
        $clean = [];

        foreach ($fields as $field) {
            if ($request->filled($field)) {
                $clean[$field] = preg_replace('/[\s.\-]+/', '', (string) $request->input($field));
            }
        }

        $request->merge($clean);
    }

    /**
     * NIK KTP: 16 digit & belum dipakai akun lain (satu NIK = satu akun).
     * $ignoreUserId = akun yang sedang diedit (NIK miliknya sendiri boleh).
     */
    public static function nik(bool $required = true, ?int $ignoreUserId = null): array
    {
        return [
            $required ? 'required' : 'nullable',
            'digits:16',
            \Illuminate\Validation\Rule::unique('users', 'nik')->ignore($ignoreUserId),
        ];
    }

    /**
     * Password baru: min. 8 karakter, berisi huruf & angka.
     * $confirmed = wajib cocok dengan field password_confirmation.
     */
    public static function password(bool $required = true, bool $confirmed = true): array
    {
        return array_values(array_filter([
            $required ? 'required' : 'nullable',
            'string',
            \Illuminate\Validation\Rules\Password::min(8)->letters()->numbers(),
            $confirmed ? 'confirmed' : null,
        ]));
    }

    public static function kk(): array
    {
        return ['nullable', 'digits:16'];
    }

    /** No KK & NPWP wajib (profil pelamar). "sometimes": form lain di endpoint yang sama tidak mengirim field ini. */
    public static function applicantKkNpwp(): array
    {
        return [
            'no_kk' => ['sometimes', 'required', 'digits:16'],
            'npwp_number' => ['sometimes', 'required', 'regex:/^(\d{15}|\d{16})$/'],
        ];
    }

    /**
     * Data rekening wajib (dibutuhkan penggajian). Memakai "sometimes" karena form profil
     * lain (data diri, kontak darurat) memakai endpoint yang sama tanpa mengirim field ini.
     */
    public static function bank(): array
    {
        return [
            'bank_name' => ['sometimes', 'required', 'string', 'max:100'],
            'account_name' => ['sometimes', 'required', 'string', 'max:150'],
            'account_number' => ['sometimes', 'required', 'digits_between:5,20'],
        ];
    }

    public static function messages(): array
    {
        return [
            'nik.required' => 'NIK KTP wajib diisi.',
            'password.required' => 'Password wajib diisi.',
            'password.min' => 'Password minimal 8 karakter.',
            'password.letters' => 'Password harus berisi huruf.',
            'password.numbers' => 'Password harus berisi angka.',
            'password.confirmed' => 'Konfirmasi password tidak cocok.',
            'nik.digits' => 'NIK KTP wajib 16 digit angka (tidak boleh lebih atau kurang).',
            'nik.unique' => 'NIK KTP ini sudah terdaftar pada akun lain. Silakan masuk dengan akun tersebut atau hubungi HRD bila merasa belum pernah mendaftar.',
            'no_kk.required' => 'No Kartu Keluarga wajib diisi.',
            'no_kk.digits' => 'No Kartu Keluarga wajib 16 digit angka.',
            'npwp_number.required' => 'No NPWP wajib diisi.',
            'npwp_number.regex' => 'No NPWP harus 15 digit (format lama) atau 16 digit (sama dengan NIK).',
            'bank_name.required' => 'Nama bank wajib diisi (dibutuhkan untuk penggajian).',
            'account_name.required' => 'Nama pemilik rekening wajib diisi (dibutuhkan untuk penggajian).',
            'account_number.required' => 'No rekening wajib diisi (dibutuhkan untuk penggajian).',
            'account_number.digits_between' => 'No rekening hanya boleh berisi angka (5–20 digit).',
        ];
    }
}
