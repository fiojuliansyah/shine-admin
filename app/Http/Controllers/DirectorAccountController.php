<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Spatie\Permission\Models\Role;

/**
 * Menu Direksi (manage): akun Direksi = email + password + PT yang boleh dilihat.
 * Akun ini hanya bisa membuka Dashboard Direksi (/direksi), bukan dashboard admin.
 */
class DirectorAccountController extends Controller
{
    private const ROLE = 'Direksi';

    public function index()
    {
        // Role dibuat otomatis bila belum ada (User::role() error kalau role belum terdaftar)
        Role::findOrCreate(self::ROLE, 'web');

        $directors = User::role(self::ROLE)
            ->with('directorCompanies:id,name,short_name')
            ->orderBy('name')
            ->get();

        $companies = Company::orderBy('name')->get(['id', 'name', 'short_name']);

        return view('admin.directors.index', compact('directors', 'companies'));
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);

        $user = DB::transaction(function () use ($data) {
            $user = new User;
            $user->forceFill([
                'name' => $data['name'] ?: Str::headline(Str::before($data['email'], '@')),
                'email' => $data['email'],
                'password' => Hash::make($data['password']),
                'is_employee' => null,
            ])->save();

            $user->assignRole(Role::findOrCreate(self::ROLE, 'web'));
            $user->directorCompanies()->sync($data['companies']);

            return $user;
        });

        return redirect()->route('directors.index')->with('success', "Akun Direksi {$user->email} berhasil dibuat.");
    }

    public function update(Request $request, User $director)
    {
        abort_unless($director->hasRole(self::ROLE), 404);

        $data = $this->validated($request, $director);

        DB::transaction(function () use ($director, $data) {
            $fill = ['email' => $data['email'], 'name' => $data['name'] ?: $director->name];
            if (filled($data['password'] ?? null)) {
                $fill['password'] = Hash::make($data['password']);
            }
            $director->forceFill($fill)->save();
            $director->directorCompanies()->sync($data['companies']);
        });

        return redirect()->route('directors.index')->with('success', "Akun Direksi {$director->email} diperbarui.");
    }

    public function destroy(User $director)
    {
        abort_unless($director->hasRole(self::ROLE), 404);
        // Hanya akun yang murni Direksi (bukan pegawai/admin) yang boleh dihapus dari menu ini
        abort_if($director->is_employee || $director->can('view-desktop'), 403, 'Akun ini juga pegawai/admin; cabut role Direksi lewat menu Admin.');

        $email = $director->email;
        DB::transaction(function () use ($director) {
            $director->tokens()->delete();
            $director->directorCompanies()->detach();
            $director->syncRoles([]);
            $director->delete();
        });

        return redirect()->route('directors.index')->with('success', "Akun Direksi {$email} dihapus.");
    }

    private function validated(Request $request, ?User $director = null): array
    {
        $request->merge(['email' => strtolower(trim((string) $request->email))]);

        return $request->validate([
            'name' => ['nullable', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($director?->id)],
            'password' => [$director ? 'nullable' : 'required', 'string', 'min:8', 'confirmed'],
            'companies' => ['required', 'array', 'min:1'],
            'companies.*' => ['integer', 'exists:companies,id'],
        ], [
            'email.unique' => 'Email sudah dipakai akun lain.',
            'password.required' => 'Password wajib diisi.',
            'password.min' => 'Password minimal 8 karakter.',
            'password.confirmed' => 'Konfirmasi password tidak cocok.',
            'companies.required' => 'Pilih minimal satu perusahaan yang bisa diakses.',
        ]);
    }
}
