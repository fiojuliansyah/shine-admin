<?php

namespace App\Http\Controllers;

use App\Models\Company;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Dashboard Direksi: ringkasan eksekutif SDM per PT & periode (bulan).
 * Tenaga kerja, pergerakan (masuk/resign/turnover), kontrak, rekrutmen, surat, kualitas data.
 * Hasil di-cache 10 menit per (PT, periode); ?refresh=1 untuk menghitung ulang.
 */
class DirectorDashboardController extends Controller
{
    public function index(Request $request)
    {
        abort_unless(Gate::allows('view-director-dashboard'), 403, 'Dashboard Direksi hanya untuk Direksi & App Administrator.');

        // PT yang boleh dilihat: semua (admin) atau sesuai akses akun Direksi
        $allowedIds = $request->user()->directorCompanyIds();
        $companies = Company::orderBy('name')
            ->when($allowedIds !== null, fn ($q) => $q->whereIn('id', $allowedIds))
            ->get(['id', 'name', 'short_name']);

        $companyId = $request->filled('company_id') ? (int) $request->company_id : null;
        if ($companyId && ! $companies->contains('id', $companyId)) {
            $companyId = null; // PT di luar akses -> abaikan
        }
        // Filter yang dipakai query: satu PT, atau semua PT yang diizinkan (null = tanpa batas)
        $companyIds = $companyId ? [$companyId] : $allowedIds;
        $noAccess = $allowedIds !== null && empty($allowedIds);

        try {
            $period = Carbon::createFromFormat('Y-m', (string) $request->input('period', now()->format('Y-m')))->startOfMonth();
        } catch (\Throwable) {
            $period = now()->startOfMonth();
        }
        if ($period->greaterThan(now())) {
            $period = now()->startOfMonth();
        }

        $key = 'director-dashboard:' . ($companyIds === null ? 'all' : (implode(',', $companyIds) ?: 'none')) . ':' . $period->format('Y-m');
        if ($request->boolean('refresh')) {
            Cache::forget($key);
        }

        $stats = Cache::remember($key, now()->addMinutes(10), fn () => $this->build($companyIds, $period));

        return view('director.dashboard', compact('stats', 'companies', 'companyId', 'period', 'noAccess', 'allowedIds'));
    }

    private function build(?array $companyIds, Carbon $period): array
    {
        $start = $period->copy()->startOfMonth();
        $end = $period->copy()->endOfMonth();
        $today = now()->startOfDay();
        $isCurrent = $period->isSameMonth(now());
        // Titik acuan "posisi" = akhir periode (atau hari ini untuk bulan berjalan)
        $asOf = $isCurrent ? $today->copy() : $end->copy();

        // Tanggal di-parse sekali per pegawai (dipakai berulang di tren 12 bulan)
        $employees = $this->employees($companyIds)->map(function ($e) {
            $e->join = $this->date($e->join_date);
            $e->resign = $this->date($e->resign_date);
            $e->contract_end = $this->date($e->end_date);
            $e->birth = $this->date($e->birth_date);

            return $e;
        });

        $isActiveAt = function ($e, Carbon $at) {
            if ($e->join && $e->join->gt($at)) {
                return false;
            }
            if ($e->resign) {
                return $e->resign->gt($at);
            }

            return $e->employment_status !== 'RESIGN';
        };

        $active = $employees->filter(fn ($e) => $isActiveAt($e, $asOf))->values();
        $inPeriod = fn (?Carbon $d) => $d && $d->betweenIncluded($start, $end);

        $joins = $employees->filter(fn ($e) => $inPeriod($e->join))->count();
        $resigns = $employees->filter(fn ($e) => $inPeriod($e->resign))->count();
        $openingHeadcount = $employees->filter(fn ($e) => $isActiveAt($e, $start->copy()->subDay()))->count();
        $avgHeadcount = max(1, ($openingHeadcount + $active->count()) / 2);

        // Tren 12 bulan (posisi akhir bulan, masuk, resign)
        $trend = ['labels' => [], 'headcount' => [], 'joins' => [], 'resigns' => []];
        for ($i = 11; $i >= 0; $i--) {
            $mStart = $period->copy()->subMonthsNoOverflow($i)->startOfMonth();
            $mEnd = $mStart->copy()->endOfMonth();
            $at = $mEnd->gt($today) ? $today : $mEnd;
            $trend['labels'][] = $mStart->translatedFormat('M y');
            $trend['headcount'][] = $employees->filter(fn ($e) => $isActiveAt($e, $at))->count();
            $trend['joins'][] = $employees->filter(fn ($e) => $e->join && $e->join->betweenIncluded($mStart, $mEnd))->count();
            $trend['resigns'][] = $employees->filter(fn ($e) => $e->resign && $e->resign->betweenIncluded($mStart, $mEnd))->count();
        }

        // Komposisi
        $byCompany = $active->groupBy(fn ($e) => $e->company_short ?: ($e->company_name ?: 'Tanpa PT'))
            ->map->count()->sortDesc();
        $byProject = $active->groupBy(fn ($e) => $e->site_name ?: 'Tanpa Project')
            ->map->count()->sortDesc();
        $gender = $active->groupBy(fn ($e) => match (true) {
            str_starts_with(strtoupper((string) $e->gender), 'L') => 'Laki-laki',
            str_starts_with(strtoupper((string) $e->gender), 'P') => 'Perempuan',
            default => 'Tidak diisi',
        })->map->count();

        $ageGroups = ['< 25' => 0, '25-34' => 0, '35-44' => 0, '45-54' => 0, '55+' => 0, 'Tidak diisi' => 0];
        $tenureGroups = ['< 1 tahun' => 0, '1-3 tahun' => 0, '3-5 tahun' => 0, '> 5 tahun' => 0, 'Tidak diisi' => 0];
        foreach ($active as $e) {
            $age = $e->birth ? (int) $e->birth->diffInYears($asOf, true) : null;
            $ageGroups[match (true) {
                $age === null || $age < 15 || $age > 80 => 'Tidak diisi',
                $age < 25 => '< 25', $age < 35 => '25-34', $age < 45 => '35-44', $age < 55 => '45-54',
                default => '55+',
            }]++;

            $years = $e->join ? $e->join->diffInDays($asOf, true) / 365 : null;
            $tenureGroups[match (true) {
                $years === null => 'Tidak diisi',
                $years < 1 => '< 1 tahun', $years < 3 => '1-3 tahun', $years < 5 => '3-5 tahun',
                default => '> 5 tahun',
            }]++;
        }

        // Kontrak (pegawai aktif yang punya tanggal akhir kontrak)
        $contracts = $active->filter(fn ($e) => $e->contract_end !== null)->map(function ($e) use ($today) {
            $e->contract_days = (int) $today->diffInDays($e->contract_end, false);

            return $e;
        });

        $expiring = $contracts->filter(fn ($e) => $e->contract_days >= 0 && $e->contract_days <= 60)->sortBy('contract_days')->values();
        $overdue = $contracts->filter(fn ($e) => $e->contract_days < 0)->sortBy('contract_days')->values();

        // Kualitas data pegawai aktif
        $quality = [
            'NIK KTP tidak 16 digit' => $active->filter(fn ($e) => ! preg_match('/^\d{16}$/', (string) $e->ktp))->count(),
            'Rekening bank kosong' => $active->filter(fn ($e) => blank($e->account_number))->count(),
            'NPWP kosong' => $active->filter(fn ($e) => blank($e->npwp_number))->count(),
            'Tanggal masuk kosong' => $active->filter(fn ($e) => ! $e->join)->count(),
            'Tanpa project' => $active->filter(fn ($e) => blank($e->site_name))->count(),
        ];

        // Pembanding: bulan sebelumnya (dari tren: indeks 10 = bulan lalu, 9 = dua bulan lalu)
        $prevHead = $trend['headcount'][10];
        $prevAvg = max(1, ($trend['headcount'][9] + $prevHead) / 2);
        $previous = [
            'active' => $prevHead,
            'joins' => $trend['joins'][10],
            'resigns' => $trend['resigns'][10],
            'turnover' => round($trend['resigns'][10] / $prevAvg * 100, 1),
            'label' => $period->copy()->subMonthNoOverflow()->translatedFormat('F Y'),
        ];

        return [
            'generated_at' => now()->format('d-m-Y H:i'),
            'previous' => $previous,
            'as_of' => $asOf->format('d-m-Y'),
            'is_current' => $isCurrent,
            'kpi' => [
                'active' => $active->count(),
                'opening' => $openingHeadcount,
                'joins' => $joins,
                'resigns' => $resigns,
                'net' => $joins - $resigns,
                'turnover' => round($resigns / $avgHeadcount * 100, 1),
                'projects' => $byProject->except('Tanpa Project')->count(),
                'expiring_30' => $expiring->where('contract_days', '<=', 30)->count(),
                'expiring_60' => $expiring->count(),
                'overdue' => $overdue->count(),
            ],
            'trend' => $trend,
            'by_company' => $byCompany->all(),
            'by_project' => $byProject->take(10)->all(),
            'project_total' => $byProject->count(),
            'gender' => $gender->all(),
            'age' => $ageGroups,
            'tenure' => $tenureGroups,
            'expiring' => $expiring->take(10)->map(fn ($e) => [
                'name' => $e->name, 'nik' => $e->employee_nik, 'project' => $e->site_name,
                'end' => $e->contract_end->format('d-m-Y'), 'days' => $e->contract_days, 'id' => $e->id,
            ])->all(),
            'overdue' => $overdue->take(10)->map(fn ($e) => [
                'name' => $e->name, 'nik' => $e->employee_nik, 'project' => $e->site_name,
                'end' => $e->contract_end->format('d-m-Y'), 'days' => abs($e->contract_days), 'id' => $e->id,
            ])->all(),
            'quality' => $quality,
            'movements' => $this->movements($companyIds, $start, $end),
            'recruitment' => $this->recruitment($start, $end),
            'letters' => $this->letters($companyIds, $start, $end),
            'operations' => $this->operations(),
        ];
    }

    /** Satu query: semua pegawai (bukan admin aplikasi) + profil + site + PT. */
    private function employees(?array $companyIds)
    {
        $adminIds = DB::table('model_has_roles')
            ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->where('roles.name', 'App Administrator')
            ->pluck('model_has_roles.model_id');

        return DB::table('users')
            ->leftJoin('profiles', 'profiles.user_id', '=', 'users.id')
            ->leftJoin('sites', 'sites.id', '=', 'users.site_id')
            ->leftJoin('companies', 'companies.id', '=', 'sites.company_id')
            ->where('users.is_employee', 1)
            ->whereNotIn('users.id', $adminIds)
            ->when($companyIds !== null, fn ($q) => $q->whereIn('sites.company_id', $companyIds))
            ->get([
                'users.id', 'users.name', 'users.employee_nik', 'users.nik as ktp',
                'profiles.join_date', 'profiles.resign_date', 'profiles.end_date', 'profiles.employment_status',
                'profiles.gender', 'profiles.birth_date', 'profiles.account_number', 'profiles.npwp_number',
                'sites.name as site_name', 'companies.name as company_name', 'companies.short_name as company_short',
            ]);
    }

    private function movements(?array $companyIds, Carbon $start, Carbon $end): array
    {
        $counts = DB::table('mutations')
            ->leftJoin('users', 'users.id', '=', 'mutations.user_id')
            ->leftJoin('sites', 'sites.id', '=', 'users.site_id')
            ->whereBetween('mutations.date', [$start->toDateString(), $end->toDateString()])
            ->when($companyIds !== null, fn ($q) => $q->whereIn('sites.company_id', $companyIds))
            ->selectRaw('mutations.type, COUNT(*) as total')
            ->groupBy('mutations.type')
            ->pluck('total', 'type');

        $labels = \App\Models\Mutation::TYPES;

        return collect(['mutasi', 'promosi', 'demosi', 'resign', 'aktif', 'kontrak'])
            ->mapWithKeys(fn ($t) => [$labels[$t] ?? ucfirst($t) => (int) ($counts[$t] ?? 0)])
            ->all();
    }

    private function recruitment(Carbon $start, Carbon $end): array
    {
        $pipeline = DB::table('applicants')
            ->join('statuses', 'statuses.id', '=', 'applicants.status_id')
            ->where(fn ($q) => $q->whereNull('applicants.done')->orWhere('applicants.done', 'document-digital'))
            ->selectRaw('statuses.name, COUNT(*) as total')
            ->groupBy('statuses.id', 'statuses.name')
            ->orderBy('statuses.id')
            ->pluck('total', 'name')
            ->all();

        return [
            'new_applicants' => DB::table('applicants')->whereBetween('created_at', [$start, $end->copy()->endOfDay()])->distinct('user_id')->count('user_id'),
            'in_process' => array_sum($pipeline),
            'pipeline' => $pipeline,
            'open_jobs' => DB::table('careers')->count(),
        ];
    }

    private function letters(?array $companyIds, Carbon $start, Carbon $end): array
    {
        $base = fn () => DB::table('generates')
            ->leftJoin('letters', 'letters.id', '=', 'generates.letter_id')
            ->leftJoin('sites', 'sites.id', '=', 'generates.site_id')
            ->when($companyIds !== null, fn ($q) => $q->whereIn('sites.company_id', $companyIds));

        $empty = fn ($col) => fn ($q) => $q->whereNull($col)->orWhere($col, '');

        return [
            'issued' => $base()->whereBetween('generates.created_at', [$start, $end->copy()->endOfDay()])->count(),
            'pending_hrd' => $base()->where('letters.require_hrd_signature', 1)->where($empty('generates.esign'))->count(),
            'pending_employee' => $base()->where('letters.require_employee_signature', 1)->where($empty('generates.second_party_esign'))->count(),
            'by_type' => $base()
                ->leftJoin('type_letters', 'type_letters.id', '=', 'letters.type_letter_id')
                ->whereBetween('generates.created_at', [$start, $end->copy()->endOfDay()])
                ->selectRaw("COALESCE(type_letters.name, 'Tanpa Tipe') as name, COUNT(*) as total")
                ->groupBy('name')
                ->orderByDesc('total')
                ->pluck('total', 'name')
                ->all(),
        ];
    }

    private function operations(): array
    {
        $safe = function (callable $fn) {
            try {
                return $fn();
            } catch (\Throwable) {
                return 0; // tabel belum di-migrate
            }
        };

        return [
            'data_conflicts' => $safe(fn () => DB::table('data_conflicts')->where('status', 'pending')->count()),
            'open_tickets' => $safe(fn () => DB::table('support_tickets')->whereIn('status', ['new', 'in_progress', 'waiting'])->count()),
            'open_bugs' => $safe(fn () => DB::table('support_tickets')->where('bug_status', 'confirmed')->whereNotIn('status', ['resolved', 'closed'])->count()),
        ];
    }

    /** Tanggal tersimpan sebagai teks (Y-m-d, kadang d-m-Y); null bila kosong / tidak valid. Tanpa exception. */
    private function date($value): ?Carbon
    {
        $value = trim((string) $value);
        if (preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})/', $value, $m)) {
            [$y, $mo, $d] = [(int) $m[1], (int) $m[2], (int) $m[3]];
        } elseif (preg_match('/^(\d{1,2})[-\/](\d{1,2})[-\/](\d{4})$/', $value, $m)) {
            [$d, $mo, $y] = [(int) $m[1], (int) $m[2], (int) $m[3]];
        } else {
            return null;
        }

        return $y > 1900 && checkdate($mo, $d, $y) ? Carbon::create($y, $mo, $d)->startOfDay() : null;
    }
}
