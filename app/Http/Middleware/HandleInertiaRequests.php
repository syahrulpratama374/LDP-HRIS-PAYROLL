<?php

namespace App\Http\Middleware;

use App\Models\ItTicket;
use App\Models\Menu;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    public function share(Request $request): array
    {
        $user = $request->user();
        $userMenus = [];

        if ($user) {
            // Ambil menu parent (parent_id IS NULL) beserta submenunya yang diizinkan untuk role user saat ini
            $userMenus = Menu::whereNull('parent_id')
                ->where('is_active', true)
                ->whereHas('roles', function ($query) use ($user) {
                    $query->where('roles.id', $user->role_id);
                })
                ->with(['children' => function ($query) use ($user) {
                    $query->where('is_active', true)
                        ->whereHas('roles', function ($q) use ($user) {
                            $q->where('roles.id', $user->role_id);
                        })
                        ->orderBy('order', 'asc');
                }])
                ->orderBy('order', 'asc')
                ->get();

            $userMenus = $this->saringMenuTiket($userMenus, Gate::forUser($user)->allows('tangani-it-ticket'));
        }

        return [
            ...parent::share($request),
            'auth' => [
                'user' => $user ? $user->load('role', 'karyawan.departemen', 'karyawan.jabatan') : null,
                'menus' => $userMenus, // <-- Menu dinamis terkirim ke semua komponen React!
            ],
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
                'warning' => fn () => $request->session()->get('warning'),
            ],
        ];
    }

    /**
     * Menu "Monitoring IT Ticket" hanya untuk penangan tiket (Gate `tangani-it-ticket`, aturan yang
     * sama dengan controller). Grup yang tidak menyisakan submenu ikut dibuang.
     *
     * @param  Collection<int, Menu>  $menus
     * @return Collection<int, Menu>
     */
    private function saringMenuTiket($menus, bool $bolehTangani)
    {
        if ($bolehTangani) {
            return $menus;
        }

        return $menus
            ->map(function (Menu $menu) {
                $semula = $menu->children->count();
                $sisa = $menu->children->reject(fn (Menu $anak) => $anak->route_name === ItTicket::ROUTE_MONITORING)->values();
                $menu->setRelation('children', $sisa);

                return ($semula > 0 && $sisa->isEmpty()) || $menu->route_name === ItTicket::ROUTE_MONITORING ? null : $menu;
            })
            ->filter()
            ->values();
    }
}
