<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Spatie\Permission\Models\Permission;

class RoleController extends Controller
{
    /** Role yang dipakai sistem untuk hak akses: tidak boleh dihapus / diganti namanya. */
    private const SYSTEM_ROLES = ['App Administrator', 'Direksi', 'Direktur'];

    public function index(Request $request)
    {
        $permissions = Permission::get();
        $roles = Role::orderBy('id','DESC')->get();
        return view('admin.roles.index',compact('roles','permissions'))
            ->with('i', ($request->input('page', 1) - 1) * 5);
    }

    // public function store(Request $request)
    // {
    //     $this->validate($request, [
    //         'name' => 'required',
    //         'code' => 'required',
    //         'permissions' => 'required',

    //     ]);
    
    //     $role = Role::create(
    //         ['name' => $request->input('name'), 'code' => $request->input('code')]);
    //     $role->syncPermissions($request->input('permissions'));
    
    //     return redirect()->route('roles.index')
    //                     ->with('success', 'Jabatan ' . $role->name . ' berhasil dibuat');
    // }

    // public function update(Request $request, $id)
    // {
    //     $this->validate($request, [
    //         'name' => 'required',
    //         'code' => 'required',
    //         'permissions' => 'required',
    //     ]);
    
    //     $role = Role::find($id);
    //     $role->name = $request->input('name');
    //     $role->code = $request->input('code');
    //     $role->save();
    
    //     $role->syncPermissions($request->input('permissions'));
    
    //     return redirect()->route('roles.index')
    //                     ->with('success', 'Jabatan ' . $role->name . ' berhasil diubah');
    // }

    public function store(Request $request)
    {
        $this->validate($request, [
            'name' => 'required|unique:roles,name',
            'code' => 'required',
        ]);

        $role = Role::create([
            'name' => $request->input('name'), 
            'code' => $request->input('code')
        ]);

        // Izin bawaan jabatan baru (bila izinnya terdaftar)
        if (\Spatie\Permission\Models\Permission::where('name', 'cleaning-app')->where('guard_name', 'web')->exists()) {
            $role->givePermissionTo('cleaning-app');
        }

        return redirect()->route('roles.index')
                        ->with('success', 'Jabatan ' . $role->name . ' berhasil dibuat');
    }

    public function update(Request $request, $id)
    {
        $this->validate($request, [
            'name' => 'required',
            'code' => 'required',
        ]);

        $role = Role::findOrFail($id);

        // Nama role sistem tidak boleh diganti (dipakai untuk hak akses)
        if (in_array($role->name, self::SYSTEM_ROLES, true) && $request->input('name') !== $role->name) {
            return redirect()->route('roles.index')->with('error', "Nama role {$role->name} tidak bisa diubah karena dipakai sistem.");
        }

        $role->name = $request->input('name');
        $role->code = $request->input('code');
        $role->save();
        // Izin role TIDAK lagi ditimpa saat jabatan diedit (dulu: semua izin hilang -> admin bisa terkunci).

        return redirect()->route('roles.index')
                        ->with('success', 'Jabatan ' . $role->name . ' berhasil diubah');
    }

    public function destroy($id)
    {
        $role = Role::findOrFail($id);

        if (in_array($role->name, self::SYSTEM_ROLES, true)) {
            return redirect()->route('roles.index')->with('error', "Role {$role->name} dipakai sistem dan tidak bisa dihapus.");
        }
        if ($role->users()->exists()) {
            return redirect()->route('roles.index')->with('error', "Jabatan {$role->name} masih dipakai " . $role->users()->count() . ' akun. Pindahkan dulu akun tersebut.');
        }

        $role->delete(); // Spatie membersihkan relasi izin & cache
        return redirect()->route('roles.index')
                        ->with('success', 'Berhasil Dihapus');
    }
}
