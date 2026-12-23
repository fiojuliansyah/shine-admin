<?php

namespace App\Http\Controllers;

use DataTables;
use App\Models\Site;
use App\Models\User;
use App\Models\Document;
use App\Models\Mutation;
use App\Exports\UserExport;
use App\Models\UserHasSites;
use Illuminate\Http\Request;
use App\Imports\EmployeeImport;
use App\Models\UserNotification;
use App\Services\FileStorage;
use App\Support\IdentityRules;
use App\DataTables\AdminsDataTable;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Maatwebsite\Excel\Facades\Excel;
use Spatie\Activitylog\Models\Activity;

class AdminController extends Controller
{
    public function index(AdminsDataTable $dataTable)
    {
        $sites = Site::orderBy('name', 'asc')->get();

        return $dataTable->render('admin.admins.index', compact('sites'));
    }

    public function create()
    {
        return view('admin.admins.create', [
            'sites' => Site::with('company:id,name')->orderBy('name')->get(['id', 'name', 'company_id']),
            'roles' => $this->assignableAdminRoles(),
        ]);
    }

    public function store(Request $request)
    {
        $request->merge(['email' => strtolower(trim((string) $request->email))]);
        $roles = $this->assignableAdminRoles();

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', \Illuminate\Validation\Rule::unique('users', 'email')],
            'phone' => ['nullable', 'string', 'max:20'],
            'password' => \App\Support\IdentityRules::password(),
            'role' => ['required', \Illuminate\Validation\Rule::in($roles->pluck('name')->all())],
            'site_id' => ['nullable', 'exists:sites,id'],
            'employee_nik' => ['nullable', 'string', 'max:50', \Illuminate\Validation\Rule::unique('users', 'employee_nik')],
            'department_id' => ['nullable', \Illuminate\Validation\Rule::in(['1', '2', '3'])],
        ], [
            'name.required' => 'Nama wajib diisi.',
            'email.unique' => 'Email sudah dipakai akun lain.',
            'password.min' => 'Password minimal 8 karakter.',
            'password.confirmed' => 'Konfirmasi password tidak cocok.',
            'role.required' => 'Pilih jabatan / role admin.',
            'role.in' => 'Role tersebut tidak bisa dipilih.',
            'employee_nik.unique' => 'NIK Karyawan sudah dipakai akun lain.',
        ]);

        $user = DB::transaction(function () use ($data) {
            $user = new User;
            $user->forceFill([
                'name' => $data['name'],
                'email' => $data['email'],
                'phone' => $data['phone'] ?? null,
                'password' => Hash::make($data['password']),
                'site_id' => $data['site_id'] ?? null,
                'employee_nik' => filled($data['employee_nik'] ?? null) ? strtoupper(trim($data['employee_nik'])) : null,
                'department_id' => $data['department_id'] ?? '1',
                'is_employee' => 1,
                'is_admin' => 1, // tampil di daftar Admin
            ])->save();

            $user->assignRole($data['role']);
            $user->profile()->firstOrCreate(['user_id' => $user->id]);

            return $user;
        });

        \Illuminate\Support\Facades\Log::info('Admin baru dibuat', ['user_id' => $user->id, 'role' => $data['role'], 'by' => Auth::id()]);

        return redirect()->route('users.account', $user->id)
            ->with('success', "Admin {$user->name} berhasil dibuat. Lengkapi data lainnya di halaman ini bila perlu.");
    }

    /** Role untuk admin baru; App Administrator hanya bisa diberikan oleh App Administrator. */
    private function assignableAdminRoles()
    {
        return \Spatie\Permission\Models\Role::with('permissions:id,name')
            ->where('guard_name', 'web')
            ->where('name', '!=', 'Direksi')
            ->when(! Auth::user()->hasRole('App Administrator'), fn ($q) => $q->where('name', '!=', 'App Administrator'))
            ->orderBy('name')
            ->get(['id', 'name']);
    }

    public function indexResume($id)
    {
        $user = User::findOrFail($id);
        return view('admin.admins.profiles.resume', compact('user'));
    }

    public function indexAccount($id)
    {
        $user = User::with('notificationSettings')->findOrFail($id);

        $notificationSettings = $user->notificationSettings;

        $users = User::where('has_sign_leader', 1)->get();
        $sites = Site::all();
        $roles = Role::pluck('name', 'name')->all();
        $userRoles = $user->roles->pluck('name', 'name')->all();
        $mutations = Mutation::with(['from', 'to', 'creator', 'generate.letter.numberConfig', 'generate.site.company'])->where('user_id', $id)->orderByDesc('date')->orderByDesc('id')->get();
        // Template surat untuk proses karier (mutasi/promosi/demosi/resign)
        $movementLetters = \App\Models\Letter::with(['site:id,name', 'type:id,name'])
            ->orderBy('title')
            ->get(['id', 'title', 'site_id', 'type_letter_id']);
        $roleOptions = EmployeeMovementController::roleOptions();
        $contracts = $user->generates()->with('letter.type')->whereNotNull('start_date')->latest()->get();
        $activities = Activity::where('causer_id', $id)
            ->orderBy('created_at', 'desc')
            ->paginate(10);
        $documents = Document::where('user_id', $user->id)->get();
        $sites = Site::all();
        $userSites = User::with('sites_leader')->find($id);
        $userHasSignLeader = User::where('id', $id)->first();

        return view('admin.admins.profiles.index', compact('user', 'users', 'userSites', 'sites', 'roles', 'userRoles', 'mutations', 'documents', 'activities', 'notificationSettings', 'userHasSignLeader', 'roleOptions', 'contracts', 'movementLetters'));
    }


    public function updateAccount(Request $request, $id)
    {
        $user = User::findOrFail($id);

        IdentityRules::normalize($request, ['nik']);
        $request->validate([
            'nik' => IdentityRules::nik(required: (bool) $user->is_employee, ignoreUserId: $user->id),
            'email' => ['nullable', 'email', 'max:255', \Illuminate\Validation\Rule::unique('users', 'email')->ignore($user->id)],
            'password' => IdentityRules::password(required: false, confirmed: false),
            'roles' => ['nullable', 'array'],
            'roles.*' => ['string', \Illuminate\Validation\Rule::exists('roles', 'name')->where('guard_name', 'web')],
        ], IdentityRules::messages());

        // Hanya kolom yang memang ada di form Edit Akun (bukan $request->all(), yang bisa
        // dipakai mengubah kolom lain seperti is_employee lewat request yang dimodifikasi).
        $input = $request->only(['name', 'email', 'nik', 'phone', 'employee_nik', 'leader_id', 'department_id', 'password']);

        // Update site_id tunggal; perubahan site dicatat sebagai riwayat mutasi
        if ($request->has('site_id')) {
            if (filled($request->site_id) && (string) $request->site_id !== (string) $user->site_id) {
                Mutation::create([
                    'type' => 'mutasi',
                    'date' => now()->toDateString(),
                    'user_id' => $user->id,
                    'from_id' => $user->site_id,
                    'to_id' => $request->site_id,
                    'description' => 'Perubahan Site Utama melalui Edit Akun',
                    'created_by' => Auth::id(),
                ]);
            }

            $user->site_id = $request->site_id;
            $user->save();
        }

        if($request->has('has_sign_leader')){
            $user->has_sign_leader = 1;
            $user->save();
        } else {
            $user->has_sign_leader = 0;
            $user->save();
        }
        // Update user data
        if (isset($input['password']) && $input['password'] != '') {
            $input['password'] = Hash::make($input['password']);
        } else {
            unset($input['password']);
        }
        $user->update($input);

        // Update roles
        // Role: admin biasa tidak bisa memberi/mencabut App Administrator (cegah naik hak akses),
        // dan role Direksi tetap dipertahankan (diatur dari menu Direksi).
        $requested = collect($request->input('roles', []))->filter()->values();
        $isSuperAdmin = Auth::user()->hasRole('App Administrator');
        $protected = collect(['Direksi'])->when(! $isSuperAdmin, fn ($c) => $c->push('App Administrator'));

        if (! $isSuperAdmin) {
            $requested = $requested->reject(fn ($role) => $role === 'App Administrator');
        }
        $kept = $user->getRoleNames()->intersect($protected);
        $user->syncRoles($requested->merge($kept)->unique()->values()->all());

        // Update notification settings
        $notificationSettings = $user->notificationSettings()->firstOrNew(['user_id' => $user->id]);
        $notificationSettings->user_id = $user->id;
        $notificationSettings->job_portal_email = $request->has('job_portal_email');
        $notificationSettings->job_portal_sms = $request->has('job_portal_sms');
        $notificationSettings->job_portal_whatsapp = $request->has('job_portal_whatsapp');
        $notificationSettings->job_portal_push = $request->has('job_portal_push');
        $notificationSettings->save();

        // **Update multi-sites**
        // otomatis hapus/insert sesuai array terbaru (klik X di select2 = terhapus di pivot)
        $user->sites_leader()->sync($request->sites ?? []);

        return redirect()->back()->with('success', 'Profil ' . $user->name . ' berhasil diperbarui');
    }



    public function updateProfile(Request $request, $id)
    {
        $user = User::findOrFail($id);

        IdentityRules::normalize($request, ['no_kk', 'account_number']);
        $request->validate(['no_kk' => IdentityRules::kk()] + IdentityRules::bank(), IdentityRules::messages());

        $profileData = $request->only([
            'no_kk',
            'address',
            'rt_rw',
            'kelurahan',
            'kecamatan',
            'gender',
            'birth_place',
            'birth_date',
            'mother_name',
            'npwp_number',
            'marriage_status',
            'bank_name',
            'account_name',
            'account_number',
            'join_date',
            'resign_date',
            'emergency_name',
            'emergency_phone',
            'emergency_relation',
            'emergency_address',
        ]);

        // Status karyawan selalu mengikuti tanggal resign
        if ($request->exists('resign_date')) {
            $profileData['employment_status'] = filled($profileData['resign_date'] ?? null) ? 'RESIGN' : 'ACTIVE';
        }

        if ($request->hasFile('avatar')) {
            $request->validate(['avatar' => 'image|mimes:jpg,jpeg,png,webp|max:5120'], ['avatar.image' => 'Pas foto harus berupa gambar.', 'avatar.mimes' => 'Pas foto harus JPG/PNG/WebP.', 'avatar.max' => 'Ukuran pas foto maksimal 5 MB.']);
            $avatar = FileStorage::upload($request->file('avatar'), 'avatars');
            $profileData['avatar_url'] = $avatar['url'];
            $profileData['avatar_public_id'] = $avatar['path'];
        }

        $user->profile()->updateOrCreate(['user_id' => $user->id], $profileData);

        return redirect()->back()->with('success', $user->name . ' berhasil diperbarui');
    }

    /** Nonaktifkan / aktifkan kembali akun (akun nonaktif tidak bisa login di mana pun). */
    public function toggleActive(Request $request, $id)
    {
        $user = User::findOrFail($id);
        $deactivate = $user->isActiveAccount();

        if ($deactivate) {
            if ((int) $user->id === (int) Auth::id()) {
                return back()->with('error', 'Anda tidak bisa menonaktifkan akun Anda sendiri.');
            }
            if ($user->hasRole('App Administrator') && ! Auth::user()->hasRole('App Administrator')) {
                return back()->with('error', 'Hanya App Administrator yang bisa menonaktifkan akun App Administrator.');
            }
        }

        $data = $request->validate([
            'reason' => [$deactivate ? 'required' : 'nullable', 'string', 'max:255'],
        ], ['reason.required' => 'Alasan menonaktifkan akun wajib diisi.']);

        DB::transaction(function () use ($user, $deactivate, $data) {
            $user->forceFill($deactivate
                ? ['is_active' => false, 'deactivated_at' => now(), 'deactivated_by' => Auth::id(), 'deactivation_reason' => $data['reason']]
                : ['is_active' => true, 'deactivated_at' => null, 'deactivated_by' => null, 'deactivation_reason' => null]
            )->save();

            if ($deactivate) {
                // Keluarkan dari semua perangkat: token API mobile, sesi web, "ingat saya"
                $user->tokens()->delete();
                if (config('session.driver') === 'database') {
                    DB::table(config('session.table', 'sessions'))->where('user_id', $user->id)->delete();
                }
                $user->forceFill(['remember_token' => null])->save();
            }
        });

        \Illuminate\Support\Facades\Log::info($deactivate ? 'Akun dinonaktifkan' : 'Akun diaktifkan', [
            'user_id' => $user->id, 'by' => Auth::id(), 'reason' => $data['reason'] ?? null,
        ]);

        return back()->with('success', $deactivate
            ? "Akun {$user->name} dinonaktifkan dan dikeluarkan dari semua perangkat."
            : "Akun {$user->name} diaktifkan kembali.");
    }

    public function storeDocument(Request $request, $id)
    {
        $user = User::findOrFail($id);

        $request->validate([
            'file' => 'required|file|mimes:png,jpg,jpeg,pdf|max:2048',
            'name' => 'required|string|max:255',
        ]);

        $file = FileStorage::upload($request->file('file'), 'Documents');

        $document = new Document;
        $document->user_id = $user->id;
        $document->name = $request->name;
        $document->description = $request->description ?? null;
        $document->validate = $request->validate ?? null;
        $document->file_url = $file['url'];
        $document->file_public_id = $file['path'];
        $document->save();

        return redirect()->back()->with('success', 'Dokumen ' . $document->name . ' berhasil diunggah');
    }

    public function storeNotification(Request $request, $id)
    {
        $user = User::findOrFail($id);

        $userNotif = new UserNotification;
        $userNotif->user_id = $user->id;
        $userNotif->module = $request->module;
        $userNotif->email = $request->email;
        $userNotif->sms = $request->sms;
        $userNotif->whatsapp = $request->whatsapp;
        $userNotif->push = $request->push;
        $userNotif->save();

        return redirect()->back()->with('success', 'Update Notifikasi ' . $user->name . ' berhasil dilakukan');
    }

    public function destroy($id)
    {
        $user = User::findOrFail($id);

        if ((int) $user->id === (int) Auth::id()) {
            return redirect()->back()->with('error', 'Anda tidak bisa menghapus akun Anda sendiri.');
        }
        if ($user->hasRole('App Administrator') && ! Auth::user()->hasRole('App Administrator')) {
            return redirect()->back()->with('error', 'Hanya App Administrator yang bisa menghapus akun App Administrator.');
        }

        $user->tokens()->delete();
        $user->notificationSettings()->delete(); 
        $user->delete();

        return redirect()->back()
            ->with('success', 'Berhasil Dihapus');
    }

    public function import(Request $request)
    {
         $request->validate([
            'site_id' => 'required|exists:sites,id',
            'file' => 'required|mimes:xlsx,xls,csv'
        ]);

        Excel::import(new EmployeeImport($request->site_id), $request->file('file'));
        return redirect()->back()->with('success', 'Data pegawai berhasil diimport!');
    }

    public function export(Request $request)
    {
        $request->validate([
            'site_id' => 'required|exists:sites,id'
        ]);
        $filename = 'users_' . date('d-m-Y') . '.xlsx';
        return Excel::download(new UserExport($request->site_id), $filename);
    }
}
