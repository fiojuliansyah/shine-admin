<?php

namespace App\Http\Controllers;

use App\Imports\EmployeePegawaiImport;
use App\Models\DataConflict;
use App\Models\User;
use App\Services\AccountMerger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;

/**
 * Menu Validasi Data: tinjau baris import yang bentrok dengan akun yang sudah ada,
 * bandingkan berdampingan (data file vs akun pemilik email vs akun pemilik NIK),
 * ubah data bila perlu, lalu pilih penyelesaiannya.
 */
class DataValidationController extends Controller
{
    public function index(Request $request)
    {
        $status = $request->input('status', 'pending');

        $conflicts = DataConflict::with(['emailUser:id,name,email,employee_nik', 'nikUser:id,name,email,employee_nik'])
            ->when($status !== 'all', fn ($q) => $q->where('status', $status))
            ->when($request->filled('type'), fn ($q) => $q->where('type', $request->type))
            ->when($request->filled('q'), fn ($q) => $q->where(fn ($w) => $w
                ->where('employee_name', 'like', '%' . $request->q . '%')
                ->orWhere('employee_nik', 'like', '%' . $request->q . '%')
                ->orWhere('email', 'like', '%' . $request->q . '%')))
            ->latest('id')
            ->paginate(20)
            ->withQueryString();

        $counts = DataConflict::selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status');

        return view('admin.data-validations.index', compact('conflicts', 'counts', 'status'));
    }

    public function show(DataConflict $dataConflict)
    {
        if ($dataConflict->type === 'invalid') {
            $errors = $dataConflict->payload['errors'] ?? [];

            return view('admin.data-validations.invalid', [
                'conflict' => $dataConflict,
                'fields' => $this->fieldLabels(),
                'data' => $this->displayDates($dataConflict->payload['data'] ?? []),
                'rowErrors' => $errors, // bukan "errors": nama itu dipakai Laravel (MessageBag)
                // "NO NIK KTP" -> no_nik_ktp; "EMAIL / NIK KARYAWAN" -> email, nik_karyawan
                'errorFields' => collect($errors)->flatMap(fn ($e) => array_map(
                    fn ($f) => str_replace(' ', '_', strtolower(trim($f))),
                    explode('/', $e['field'] ?? '')
                ))->unique()->values()->all(),
            ]);
        }

        $accounts = collect([
            'email' => $this->accountSummary($dataConflict->emailUser),
            'nik' => $this->accountSummary($dataConflict->nikUser),
        ]);

        return view('admin.data-validations.show', [
            'conflict' => $dataConflict,
            'row' => $this->rowSummary($dataConflict->payload),
            'accounts' => $accounts,
        ]);
    }

    public function resolve(Request $request, DataConflict $dataConflict)
    {
        abort_unless($dataConflict->status === 'pending', 404);

        if ($dataConflict->type === 'invalid') {
            return $this->resolveInvalid($request, $dataConflict);
        }

        $data = $request->validate([
            'action' => ['required', Rule::in(array_keys(DataConflict::RESOLUTIONS))],
            'release_target' => ['nullable', Rule::in(['email_user', 'new'])],
            'note' => ['nullable', 'string', 'max:1000'],
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
            'employee_nik' => ['required', 'string', 'max:50'],
            'nik_ktp' => ['required', 'digits:16'],
            'phone' => ['nullable', 'string', 'max:20'],
        ], [
            'nik_ktp.digits' => 'NIK KTP wajib 16 digit angka.',
        ]);

        if ($data['action'] === 'ignore') {
            $this->markResolved($dataConflict, 'ignored', 'ignore', $data['note'] ?? null);

            return redirect()->route('data-validations.index')->with('success', 'Data bentrok diabaikan.');
        }

        // Data baris file + perubahan dari form
        $item = $dataConflict->payload;
        $item['name'] = trim($data['name']);
        $item['email'] = strtolower(trim($data['email']));
        $item['nik'] = strtoupper(preg_replace('/\s+/', '', $data['employee_nik']));
        $item['data']['nama'] = $item['name'];
        $item['data']['email'] = $item['email'];
        $item['data']['nik_karyawan'] = $item['nik'];
        $item['data']['no_nik_ktp'] = $data['nik_ktp'];
        $item['data']['handphone'] = $data['phone'] ?? ($item['data']['handphone'] ?? null);

        $emailUser = $dataConflict->emailUser;
        $nikUser = $dataConflict->nikUser;

        try {
            $result = DB::transaction(function () use ($data, $item, $emailUser, $nikUser) {
                switch ($data['action']) {
                    case 'merge':
                        if (! $emailUser || ! $nikUser) {
                            throw new \RuntimeException('Gabung akun hanya bisa bila ada dua akun (pemilik email & pemilik NIK).');
                        }
                        // Akun pegawai (pemilik NIK) dipertahankan; login (email/password) dari akun pemilik email.
                        AccountMerger::merge($emailUser, $nikUser, true);
                        $target = $nikUser->fresh();
                        break;

                    case 'release_nik':
                        $holder = $nikUser ?? User::whereRaw('UPPER(TRIM(employee_nik)) = ?', [$item['nik']])->first();
                        if ($holder) {
                            $holder->forceFill(['employee_nik' => null])->save();
                            Log::warning('NIK Karyawan dilepas lewat Validasi Data', [
                                'nik' => $item['nik'], 'from_user' => $holder->id, 'by' => Auth::id(),
                            ]);
                        }
                        $target = ($data['release_target'] ?? 'email_user') === 'email_user' ? $emailUser : null;
                        break;

                    case 'apply_email_user':
                        $target = $emailUser;
                        break;

                    case 'apply_nik_user':
                        $target = $nikUser;
                        break;

                    default: // apply_new
                        $target = null;
                }

                if (in_array($data['action'], ['apply_email_user', 'apply_nik_user'], true) && ! $target) {
                    throw new \RuntimeException('Akun tujuan tidak ditemukan.');
                }

                $this->assertUnique($item, $target?->id);

                $import = new EmployeePegawaiImport;
                $import->persist([$item + ($target ? ['user_id' => $target->id] : ['force_new' => true])]);

                return $target ? $target->fresh() : User::where('email', $item['email'])->first();
            });
        } catch (\RuntimeException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        } catch (\Throwable $e) {
            Log::error('Validasi Data gagal diterapkan (#' . $dataConflict->id . '): ' . $e->getMessage());

            return back()->withInput()->with('error', 'Gagal menerapkan data. Detail error dicatat di log.');
        }

        $this->markResolved($dataConflict, 'resolved', $data['action'], $data['note'] ?? null);

        return redirect()->route('data-validations.index')
            ->with('success', DataConflict::RESOLUTIONS[$data['action']] . ': data ' . ($result?->name ?? $item['name']) . ' berhasil diperbarui.');
    }

    /**
     * Baris error format: simpan perubahan, validasi ulang dengan aturan import yang sama,
     * lalu import bila valid. Bila valid tapi bentrok akun -> berubah jadi tampilan sandingan.
     */
    private function resolveInvalid(Request $request, DataConflict $conflict)
    {
        $request->validate([
            'action' => ['required', Rule::in(['revalidate', 'ignore'])],
            'data' => ['nullable', 'array'],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);

        if ($request->action === 'ignore') {
            $this->markResolved($conflict, 'ignored', 'ignore', $request->note);

            return redirect()->route('data-validations.index')->with('success', 'Baris diabaikan.');
        }

        $data = [];
        foreach (array_keys($this->fieldLabels()) as $key) {
            $value = $request->input("data.{$key}");
            $data[$key] = is_string($value) ? trim($value) : null;
        }

        $import = new EmployeePegawaiImport;
        $prepared = $import->validateRows([max(0, (int) $conflict->row_number - 2) => $data]);

        $base = [
            'employee_name' => $data['nama'] ?: null,
            'employee_nik' => $data['nik_karyawan'] ?: null,
            'email' => strtolower((string) $data['email']) ?: null,
        ];

        // Masih error: simpan perubahan agar tidak perlu input ulang
        if ($import->invalidRows) {
            $errors = $import->invalidRows[0]['errors'];
            $conflict->update($base + [
                'payload' => ['data' => $data, 'errors' => $errors],
                'message' => implode('; ', array_column($errors, 'message')),
            ]);

            return redirect()->route('data-validations.show', $conflict)
                ->with('error', 'Perubahan disimpan, tetapi masih ada ' . count($errors) . ' kesalahan. Perbaiki kolom yang ditandai.');
        }

        // Valid tapi bentrok dengan akun yang sudah ada -> pilih penyelesaian di tampilan sandingan
        if ($import->conflicts) {
            $c = $import->conflicts[0];
            $conflict->update($base + [
                'type' => $c['type'],
                'payload' => $c['item'],
                'email_user_id' => $c['email_user_id'],
                'nik_user_id' => $c['nik_user_id'],
                'message' => $c['message'],
            ]);

            return redirect()->route('data-validations.show', $conflict)
                ->with('warning', 'Data sudah valid, tetapi bentrok dengan akun yang sudah ada. Pilih penyelesaiannya di bawah.');
        }

        if (! $prepared) {
            return back()->withInput()->with('error', 'Baris kosong. Isi minimal NIK Karyawan, Nama, Email, PT, dan Project.');
        }

        try {
            DB::transaction(fn () => $import->persist($prepared));
        } catch (\Throwable $e) {
            Log::error('Validasi Data: import baris gagal (#' . $conflict->id . '): ' . $e->getMessage());

            return back()->withInput()->with('error', 'Gagal mengimport baris. Detail error dicatat di log.');
        }

        $conflict->update($base + ['payload' => ['data' => $data, 'errors' => []]]);
        $this->markResolved($conflict, 'resolved', 'revalidate', $request->note);

        return redirect()->route('data-validations.index')
            ->with('success', 'Data ' . ($data['nama'] ?: 'pegawai') . ' valid dan berhasil diimport.');
    }

    /** Tanggal angka serial Excel -> DD-MM-YYYY agar mudah dibaca & diedit di form. */
    private function displayDates(array $data): array
    {
        foreach (['tanggal_lahir', 'join_date', 'end_date', 'tgl_mutasi', 'tgl_resign'] as $key) {
            $value = $data[$key] ?? null;
            if (is_numeric($value) && $value > 0 && $value < 80000) {
                try {
                    $data[$key] = \PhpOffice\PhpSpreadsheet\Shared\Date::excelToDateTimeObject((float) $value)->format('d-m-Y');
                } catch (\Throwable) {
                }
            }
        }

        return $data;
    }

    /** Kolom template import => label (urutan sama dengan template). */
    private function fieldLabels(): array
    {
        $labels = (new \App\Exports\EmployeeDataExport(template: true))->headings();

        return array_combine(EmployeePegawaiImport::headers(), $labels);
    }

    /** Email & NIK Karyawan tidak boleh dipakai akun lain selain akun tujuan. */
    private function assertUnique(array $item, ?int $targetId): void
    {
        $emailOwner = User::where('email', $item['email'])->when($targetId, fn ($q) => $q->where('id', '!=', $targetId))->first();
        if ($emailOwner) {
            throw new \RuntimeException("Email {$item['email']} masih dipakai akun {$emailOwner->name}. Ubah email, gabungkan akun, atau terapkan ke akun tersebut.");
        }

        $nikOwner = User::whereRaw('UPPER(TRIM(employee_nik)) = ?', [$item['nik']])
            ->when($targetId, fn ($q) => $q->where('id', '!=', $targetId))->first();
        if ($nikOwner) {
            throw new \RuntimeException("NIK Karyawan {$item['nik']} masih dipakai akun {$nikOwner->name}. Lepaskan NIK dari akun tersebut atau ubah NIK di form.");
        }
    }

    private function markResolved(DataConflict $conflict, string $status, string $resolution, ?string $note): void
    {
        $conflict->update([
            'status' => $status,
            'resolution' => $resolution,
            'resolution_note' => $note,
            'resolved_by' => Auth::id(),
            'resolved_at' => now(),
        ]);
    }

    /** Ringkasan satu akun untuk tabel sandingan. */
    private function accountSummary(?User $user): ?array
    {
        if (! $user) {
            return null;
        }
        $user->loadMissing('profile', 'site.company', 'roles');

        return [
            'id' => $user->id,
            'Nama' => $user->name,
            'Email' => $user->email,
            'NIK Karyawan' => $user->employee_nik,
            'NIK KTP' => $user->nik,
            'No HP' => $user->phone,
            'Jabatan' => $user->getRoleNames()->implode(', '),
            'PT / Project' => trim(($user->site?->company?->short_name ?? '') . ' / ' . ($user->site?->name ?? ''), ' /'),
            'Status Kerja' => $user->is_employee
                ? ($user->profile?->isResigned() ? 'Resign' : 'Pegawai aktif')
                : 'Bukan pegawai (pelamar)',
            'Tanggal Lahir' => format_tanggal($user->profile?->birth_date, ''),
            'Join Date' => format_tanggal($user->profile?->join_date, ''),
            'Surat Terbit' => DB::table('generates')->where('user_id', $user->id)->count() . ' surat',
            'Lamaran' => DB::table('applicants')->where('user_id', $user->id)->count() . ' lamaran',
            'Dokumen' => DB::table('documents')->where('user_id', $user->id)->count() . ' dokumen',
            'Dibuat' => optional($user->created_at)->format('d-m-Y'),
        ];
    }

    /** Data baris file dengan label yang sama dengan ringkasan akun. */
    private function rowSummary(array $item): array
    {
        $d = $item['data'] ?? [];
        $company = \App\Models\Company::find($item['company_id'] ?? null);

        return [
            'Nama' => $item['name'] ?? '',
            'Email' => $item['email'] ?? '',
            'NIK Karyawan' => $item['nik'] ?? '',
            'NIK KTP' => preg_replace('/[\s.\-]+/', '', (string) ($d['no_nik_ktp'] ?? '')),
            'No HP' => $d['handphone'] ?? '',
            'Jabatan' => $item['role_code'] ?? '',
            'PT / Project' => trim(($company?->short_name ?? '') . ' / ' . ($item['project'] ?? ''), ' /'),
            'Status Kerja' => strtoupper((string) ($d['status'] ?? '')) === 'RESIGN' ? 'Resign' : 'Pegawai aktif',
            'Tanggal Lahir' => format_tanggal($item['dates']['tanggal_lahir'] ?? null, ''),
            'Join Date' => format_tanggal($item['dates']['join_date'] ?? null, ''),
            'Surat Terbit' => '',
            'Lamaran' => '',
            'Dokumen' => '',
            'Dibuat' => '',
        ];
    }
}
