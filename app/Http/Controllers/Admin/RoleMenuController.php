<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditTrail;
use App\Models\Menu;
use App\Models\Role;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class RoleMenuController extends Controller
{
    /** Nama modul di Audit Trail untuk setiap perubahan di halaman ini. */
    public const MODUL_AUDIT = 'Hak Akses';

    public function index(): Response
    {
        $roles = Role::with('menus')->get();
        $menus = Menu::whereNull('parent_id')
            ->with('children')
            ->orderBy('order', 'asc')
            ->get();

        return Inertia::render('Admin/RoleManagement/Index', [
            'roles' => $roles,
            'menus' => $menus,
        ]);
    }

    public function updatePermissions(Request $request): RedirectResponse
    {
        $request->validate([
            'role_id' => 'required|exists:roles,id',
            'menu_ids' => 'array',
            'menu_ids.*' => 'exists:menus,id',
        ]);

        $role = Role::findOrFail($request->role_id);

        DB::transaction(function () use ($request, $role) {
            $sebelum = $role->menus()->pluck('menus.id')->map(fn ($id) => (int) $id);
            $role->menus()->sync($request->menu_ids ?? []);
            $sesudah = $role->menus()->pluck('menus.id')->map(fn ($id) => (int) $id);

            $ditambah = $sesudah->diff($sebelum)->values();
            $dicabut = $sebelum->diff($sesudah)->values();

            // Simpan tanpa perubahan tidak dicatat
            if ($ditambah->isEmpty() && $dicabut->isEmpty()) {
                return;
            }

            $this->catatAudit(
                $request,
                'Ubah Hak Akses: '.$role->nama_role,
                ['role_id' => $role->id, 'nama_role' => $role->nama_role, 'jumlah_menu' => $sebelum->count()],
                [
                    'role_id' => $role->id,
                    'nama_role' => $role->nama_role,
                    'jumlah_menu' => $sesudah->count(),
                    'ditambah' => $this->uraianMenu($ditambah),
                    'dicabut' => $this->uraianMenu($dicabut),
                ],
            );
        });

        return back()->with('success', 'Hak akses role berhasil diperbarui!');
    }

    public function storeRole(Request $request): RedirectResponse
    {
        $request->validate([
            'nama_role' => 'required|string|max:50|unique:roles,nama_role',
        ]);

        DB::transaction(function () use ($request) {
            $role = Role::create([
                'nama_role' => $request->nama_role,
            ]);

            $this->catatAudit(
                $request,
                'Tambah Role: '.$role->nama_role,
                null,
                ['role_id' => $role->id, 'nama_role' => $role->nama_role],
            );
        });

        return back()->with('success', 'Role baru berhasil ditambahkan!');
    }

    /**
     * Uraian menu yang mudah dibaca di Audit Trail: id, judul (dengan grup induk), dan nama route.
     *
     * @param  Collection<int, int>  $menuIds
     * @return list<array{id: int, menu: string, route_name: ?string}>
     */
    private function uraianMenu(Collection $menuIds): array
    {
        if ($menuIds->isEmpty()) {
            return [];
        }

        return Menu::with('parent')
            ->whereIn('id', $menuIds)
            ->orderBy('id')
            ->get()
            ->map(fn (Menu $menu) => [
                'id' => $menu->id,
                'menu' => $menu->parent ? "{$menu->parent->title} › {$menu->title}" : $menu->title,
                'route_name' => $menu->route_name,
            ])
            ->all();
    }

    /**
     * @param  array<string, mixed>|null  $lama
     * @param  array<string, mixed>  $baru
     */
    private function catatAudit(Request $request, string $aksi, ?array $lama, array $baru): void
    {
        $json = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;

        AuditTrail::create([
            'user_id' => $request->user()->id,
            'modul' => self::MODUL_AUDIT,
            'aksi' => Str::limit($aksi, 49, '…'), // kolom aksi varchar(50)
            'data_lama' => $lama === null ? null : json_encode($lama, $json),
            'data_baru' => json_encode($baru, $json),
            'waktu' => now(),
        ]);
    }
}
