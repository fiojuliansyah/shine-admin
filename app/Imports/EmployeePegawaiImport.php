<?php

namespace App\Imports;

use App\Models\Company;
use App\Models\Profile;
use App\Models\Site;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Spatie\Permission\Models\Role;

class EmployeePegawaiImport implements WithHeadingRow
{
    public int $created = 0;

    public int $updated = 0;

    public int $sitesCreated = 0;

    public int $rolesCreated = 0;

    public array $rowErrors = [];

    /** NIK Karyawan / email yang sudah muncul di file => nomor baris (lintas chunk, disimpan di cache import). */
    public array $seenNiks = [];

    public array $seenEmails = [];

    /**
     * Baris yang bentrok dengan akun yang sudah ada. Tidak menggagalkan import; disimpan ke
     * menu Validasi Data untuk diputuskan admin (lihat DataConflict).
     */
    public array $conflicts = [];

    /** Baris dengan error format (data mentah + daftar error) -> menu Validasi Data. */
    public array $invalidRows = [];

    public int $totalRows = 0;

    private const HEADERS = [
        'status', 'pt', 'nik_karyawan', 'nama', 'email', 'handphone',
        'nama_ibu_kandung', 'jabatan', 'project', 'area_wilayah',
        'tempat_lahir', 'tanggal_lahir', 'jenis_kelamin', 'no_nik_ktp',
        'no_npwp', 'no_kk', 'alamat_ktp', 'agama', 'status_pernikahan',
        'manager', 'join_date', 'end_date', 'tgl_mutasi', 'tgl_resign',
        'no_rekening', 'nama_bank', 'nama_rekenig', 'no_bpjs_tk',
        'no_bpjs_kes', 'keterangan',
    ];

    private const DATE_FIELDS = [
        'tanggal_lahir', 'join_date', 'end_date', 'tgl_mutasi', 'tgl_resign',
    ];

    public function collection(\Illuminate\Support\Collection $rows): void
    {
        $prepared = $this->validateRows($rows);
        foreach ($this->conflicts as $c) {
            $this->addError($c['row'], $c['item']['name'], $c['field'], $c['message']);
        }
        if (! $this->rowErrors) {
            $this->persist($prepared);
        }
    }

    public static function headers(): array
    {
        return self::HEADERS;
    }

    public function failed(): bool
    {
        return (bool) $this->rowErrors;
    }

    /**
     * Validate a chunk of rows without touching the database writes.
     * Array keys must be the original zero-based row indexes.
     */
    public function validateRows(iterable $rows): array
    {
        $prepared = [];

        foreach ($rows as $index => $row) {
            $line = $index + 2;
            $data = is_array($row) ? $row : $row->toArray();

            $nik = $this->str($data['nik_karyawan'] ?? null);
            $email = strtolower($this->str($data['email'] ?? null));
            $name = $this->str($data['nama'] ?? null);
            $companyCode = $this->str($data['pt'] ?? null);
            $project = $this->str($data['project'] ?? null);
            $roleCode = $this->str($data['jabatan'] ?? null);

            if ($nik === '' && $email === '' && $name === '' && $companyCode === '' && $project === '') {
                continue;
            }

            $this->totalRows++;
            $who = $name !== '' ? $name : ($nik !== '' ? "NIK {$nik}" : ($email !== '' ? $email : 'tanpa nama'));
            $errorsBefore = count($this->rowErrors);

            if ($name === '') {
                $this->addError($line, $who, 'NAMA', "NAMA pegawai (NIK {$nik}) kosong");
            }
            if ($nik === '') {
                $this->addError($line, $who, 'NIK KARYAWAN', "NIK atas nama {$who} kosong");
            }
            if ($email === '') {
                $this->addError($line, $who, 'EMAIL', "EMAIL atas nama {$who} kosong");
            } elseif (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $this->addError($line, $who, 'EMAIL', "EMAIL {$email} atas nama {$who} tidak valid");
            }

            $company = null;
            if ($companyCode === '') {
                $this->addError($line, $who, 'PT', "PT atas nama {$who} kosong");
            } else {
                $company = Company::where('short_name', $companyCode)
                    ->orWhere('unique_id', $companyCode)
                    ->first();
                if (! $company) {
                    $this->addError($line, $who, 'PT', "PT {$companyCode} belum dibuat");
                }
            }

            if ($project === '') {
                $this->addError($line, $who, 'PROJECT', "SITE atas nama {$who} kosong");
            }

            if ($roleCode === '') {
                $this->addError($line, $who, 'JABATAN', "JABATAN atas nama {$who} kosong");
            }

            $ktp = $this->digits($data['no_nik_ktp'] ?? null);
            if ($ktp === '') {
                $this->addError($line, $who, 'NO NIK KTP', "NIK KTP atas nama {$who} kosong");
            } elseif (! preg_match('/^\d{16}$/', $ktp)) {
                $this->addError($line, $who, 'NO NIK KTP', $this->sixteenDigitMessage('NIK KTP', $ktp, $who));
            }

            $kk = $this->digits($data['no_kk'] ?? null);
            if ($kk !== '' && ! preg_match('/^\d{16}$/', $kk)) {
                $this->addError($line, $who, 'NO KK', $this->sixteenDigitMessage('No KK', $kk, $who));
            }

            $dates = [];
            foreach (self::DATE_FIELDS as $key) {
                $dates[$key] = $this->date($data[$key] ?? null);
            }

            // Duplikat di dalam file (seluruh file, bukan hanya chunk ini)
            if ($nik !== '') {
                $key = mb_strtoupper($nik);
                if (isset($this->seenNiks[$key])) {
                    $this->addError($line, $who, 'NIK KARYAWAN', "NIK Karyawan {$nik} juga ada di baris {$this->seenNiks[$key]}");
                } else {
                    $this->seenNiks[$key] = $line;
                }
            }
            if ($email !== '') {
                if (isset($this->seenEmails[$email])) {
                    $this->addError($line, $who, 'EMAIL', "EMAIL {$email} juga ada di baris {$this->seenEmails[$email]}");
                } else {
                    $this->seenEmails[$email] = $line;
                }
            }

            // Bentrok dengan akun yang sudah ada
            $matchedUserId = null;
            $conflict = null;
            if ($nik !== '' && $email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
                [$matchedUserId, $conflict] = $this->matchExistingUser($email, $nik, $ktp, $name);
            }

            if (count($this->rowErrors) > $errorsBefore) {
                $this->invalidRows[] = [
                    'row' => $line,
                    'name' => $name,
                    'nik' => $nik,
                    'email' => $email,
                    'data' => $data,
                    'errors' => array_values(array_slice($this->rowErrors, $errorsBefore)),
                ];
                continue;
            }

            $item = [
                'user_id' => $matchedUserId,
                'data' => $data,
                'dates' => $dates,
                'name' => $name,
                'email' => $email,
                'nik' => $nik,
                'company_id' => $company->id,
                'project' => $project,
                'role_code' => $roleCode,
            ];

            if ($conflict) {
                // Bukan error: dipindah ke menu Validasi Data, baris lain tetap diimport.
                $this->conflicts[] = $conflict + ['row' => $line, 'item' => $item];
                continue;
            }

            $prepared[] = $item;
        }

        return $prepared;
    }

    public function persist(array $prepared): void
    {
        foreach ($prepared as $item) {
            $data = $item['data'];
            $area = $this->str($data['area_wilayah'] ?? null) ?: null;

            $site = Site::firstOrCreate(
                ['company_id' => $item['company_id'], 'name' => $item['project']],
                ['area' => $area]
            );

            if ($site->wasRecentlyCreated) {
                $this->sitesCreated++;
            } elseif ($area) {
                $site->update(['area' => $area]);
            }

            // Akun yang dimaksud sudah ditentukan saat validasi (email lalu NIK Karyawan).
            // Jalur tanpa validasi chunk (collection()) mencocokkan ulang dengan aturan yang sama.
            // force_new: admin memilih "buat akun baru" di menu Validasi Data.
            $user = match (true) {
                ! empty($item['force_new']) => null,
                ! empty($item['user_id']) => User::find($item['user_id']),
                default => User::find($this->matchExistingUser(
                    $item['email'], $item['nik'], $this->digits($data['no_nik_ktp'] ?? null), $item['name']
                )[0]),
            };

            $payload = [
                'name' => $item['name'],
                'email' => $item['email'],
                'employee_nik' => $item['nik'],
                'nik' => $this->digits($data['no_nik_ktp'] ?? null) ?: null,
                'phone' => $this->str($data['handphone'] ?? null) ?: null,
                'site_id' => $site->id,
                'is_employee' => 1,
            ];

            if ($user) {
                // Sel kosong tidak menimpa data yang sudah ada.
                $user->fill($this->filled($payload))->save();
                $this->updated++;
            } else {
                $payload['password'] = Hash::make(Str::random(12));
                $user = User::create($payload);
                $this->created++;
            }

            // Kolom JABATAN berisi NAMA jabatan (tidak peka huruf besar/kecil & spasi).
            // Kode jabatan tetap diterima untuk file lama.
            $roleInput = trim(preg_replace('/\s+/', ' ', $item['role_code']));
            $role = Role::where('guard_name', 'web')->whereRaw('LOWER(TRIM(name)) = ?', [mb_strtolower($roleInput)])->first()
                ?? Role::where('guard_name', 'web')->whereRaw('UPPER(TRIM(code)) = ?', [mb_strtoupper($roleInput)])->first();

            if (! $role) {
                // Jabatan baru: kode mengikuti pola bawaan penomoran (3 huruf awal nama),
                // bisa diubah di menu Role bila perlu.
                $role = Role::create([
                    'name' => $roleInput,
                    'code' => strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', '', $roleInput) ?: 'XX', 0, 3)),
                    'guard_name' => 'web',
                ]);
                $this->rolesCreated++;
            }

            // Hanya jabatan yang diganti; role admin (akses dashboard) tetap dipertahankan.
            $user->syncRoles($user->roles->filter(fn ($r) => $this->isAdminRole($r))->push($role)->unique('id')->values());

            $profile = Profile::firstOrNew(['user_id' => $user->id]);
            $isNewProfile = ! $profile->exists;

            $profileData = [
                'mother_name' => $this->str($data['nama_ibu_kandung'] ?? null) ?: null,
                'birth_place' => $this->str($data['tempat_lahir'] ?? null) ?: null,
                'birth_date' => $item['dates']['tanggal_lahir'],
                'gender' => $this->normalizeGender($data['jenis_kelamin'] ?? null),
                'npwp_number' => $this->str($data['no_npwp'] ?? null) ?: null,
                'no_kk' => $this->digits($data['no_kk'] ?? null) ?: null,
                'address' => $this->str($data['alamat_ktp'] ?? null) ?: null,
                'religion' => $this->str($data['agama'] ?? null) ?: null,
                'marriage_status' => $this->str($data['status_pernikahan'] ?? null) ?: null,
                'manager' => $this->str($data['manager'] ?? null) ?: null,
                'join_date' => $item['dates']['join_date'],
                'end_date' => $item['dates']['end_date'],
                'mutation_date' => $item['dates']['tgl_mutasi'],
                'account_number' => $this->str($data['no_rekening'] ?? null) ?: null,
                'bank_name' => $this->str($data['nama_bank'] ?? null) ?: null,
                'account_name' => $this->str($data['nama_rekenig'] ?? null) ?: null,
                'bpjs_tk_number' => $this->str($data['no_bpjs_tk'] ?? null) ?: null,
                'bpjs_kes_number' => $this->str($data['no_bpjs_kes'] ?? null) ?: null,
                'keterangan' => $this->str($data['keterangan'] ?? null) ?: null,
            ];
            // Profil yang sudah ada: hanya kolom yang diisi di file yang diperbarui.
            $profile->fill($isNewProfile ? $profileData : $this->filled($profileData));

            // Status kerja: RESIGN / aktif hanya diubah bila kolom STATUS diisi.
            $status = strtoupper($this->str($data['status'] ?? ''));
            $resignDate = $item['dates']['tgl_resign'];
            if ($status === 'RESIGN') {
                $profile->employment_status = 'RESIGN';
                $profile->resign_date = $resignDate ?: ($profile->resign_date ?: now()->toDateString());
            } elseif ($status !== '' || $isNewProfile) {
                // Aktif secara eksplisit (atau pegawai baru): tanggal resign hanya dari file
                $profile->employment_status = 'ACTIVE';
                $profile->resign_date = $resignDate;
            } elseif ($resignDate) {
                $profile->resign_date = $resignDate;
            }

            $profile->save();
        }
    }

    /** Akun lama dianggap orang yang sama bila NIK KTP atau namanya cocok dengan baris file. */
    private function isSamePerson(User $user, string $ktp, string $name): bool
    {
        $oldNik = preg_replace('/\D/', '', (string) $user->employee_nik);
        $userKtp = preg_replace('/\D/', '', (string) $user->nik);
        $normalize = fn ($v) => preg_replace('/[^A-Z]/', '', mb_strtoupper((string) $v));

        return ($ktp !== '' && ($oldNik === $ktp || $userKtp === $ktp))
            || ($name !== '' && $normalize($user->name) === $normalize($name));
    }

    /** Buang nilai kosong (null / '') agar sel kosong di file tidak menghapus data lama. */
    private function filled(array $values): array
    {
        return array_filter($values, fn ($v) => $v !== null && $v !== '');
    }

    /** Role admin = App Administrator atau role yang memberi akses dashboard manage. */
    private function isAdminRole($role): bool
    {
        if ($role->name === 'App Administrator') {
            return true;
        }

        static $hasDesktopPermission = null;
        $hasDesktopPermission ??= \Spatie\Permission\Models\Permission::where('name', 'view-desktop')->exists();

        return $hasDesktopPermission && $role->hasPermissionTo('view-desktop');
    }

    /**
     * Cari akun yang dimaksud baris ini (email dulu, lalu NIK Karyawan) dan deteksi bentrok.
     * Tidak ada lagi pencocokan berdasarkan nama saja.
     *
     * @return array{0: ?int, 1: ?array{field: string, message: string}}
     */
    private function matchExistingUser(string $email, string $nik, string $ktp = '', string $name = ''): array
    {
        $byEmail = User::where('email', $email)->first(['id', 'name', 'email', 'employee_nik', 'nik']);
        $byNik = User::whereRaw('UPPER(TRIM(employee_nik)) = ?', [mb_strtoupper($nik)])->first(['id', 'name', 'email', 'employee_nik', 'nik']);

        if ($byEmail && $byNik && $byEmail->id !== $byNik->id) {
            return [null, ['type' => 'email_nik_split', 'field' => 'EMAIL / NIK KARYAWAN',
                'email_user_id' => $byEmail->id, 'nik_user_id' => $byNik->id, 'message' =>
                "EMAIL {$email} milik akun {$byEmail->name}, sedangkan NIK Karyawan {$nik} milik akun {$byNik->name} (dua akun berbeda)"]];
        }

        // Email cocok tapi NIK Karyawan di akun berbeda: tetap di-update (NIK Karyawan diganti)
        // bila jelas orang yang sama. Data lama sering menyimpan NIK KTP di kolom NIK Karyawan.
        if ($byEmail && ! $byNik && filled($byEmail->employee_nik)
            && mb_strtoupper(trim($byEmail->employee_nik)) !== mb_strtoupper($nik)
            && ! $this->isSamePerson($byEmail, $ktp, $name)) {
            return [null, ['type' => 'email_taken', 'field' => 'EMAIL',
                'email_user_id' => $byEmail->id, 'nik_user_id' => null, 'message' =>
                "EMAIL {$email} sudah dipakai akun lain ({$byEmail->name}, NIK Karyawan {$byEmail->employee_nik}); nama & NIK KTP berbeda"]];
        }

        return [($byEmail ?? $byNik)?->id, null];
    }

    private function addError(int $line, string $who, string $field, string $message): void
    {
        $this->rowErrors[] = [
            'row' => $line,
            'employee' => $who,
            'field' => $field,
            'message' => $message,
        ];
    }

    private function str($value): string
    {
        return trim((string) ($value ?? ''));
    }

    /** Nomor identitas tanpa spasi / titik / strip. */
    private function digits($value): string
    {
        return preg_replace('/[\s.\-]+/', '', $this->str($value));
    }

    private function sixteenDigitMessage(string $label, string $value, string $who): string
    {
        // Sel berformat angka di Excel terbaca seperti "3.2012345678912E+15" dan digit terakhirnya sudah hilang.
        if (stripos($value, 'E+') !== false) {
            return "{$label} atas nama {$who} terbaca sebagai angka ({$value}); ubah format kolom menjadi Teks di Excel lalu ketik ulang 16 digitnya";
        }

        return "{$label} {$value} atas nama {$who} harus 16 digit (sekarang ".strlen($value).' digit)';
    }

    private function date($value): ?string
    {
        $value = $this->str($value);
        if ($value === '') {
            return null;
        }
        if (is_numeric($value)) {
            try {
                return \PhpOffice\PhpSpreadsheet\Shared\Date::excelToDateTimeObject((float) $value)->format('Y-m-d');
            } catch (\Throwable) {
            }
        }
        foreach (['d-m-Y', 'd/m/Y', 'Y-m-d', 'd-m-y'] as $fmt) {
            $dt = \DateTime::createFromFormat($fmt, $value);
            if ($dt && $dt->format($fmt) === $value) {
                return $dt->format('Y-m-d');
            }
        }

        return null;
    }

    private function normalizeGender($value): ?string
    {
        // "LAKI - LAKI" / "Laki Laki" -> LAKILAKI; disimpan sama dengan pilihan di form profil & wizard.
        $v = preg_replace('/[\s\-]+/', '', strtoupper($this->str($value)));

        return match ($v) {
            'P', 'PEREMPUAN', 'F', 'W', 'WANITA' => 'Perempuan',
            'L', 'LAKILAKI', 'LAKI', 'M', 'PRIA' => 'Laki-Laki',
            default => null,
        };
    }
}
