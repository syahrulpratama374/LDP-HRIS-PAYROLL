<?php

namespace App\Http\Controllers;

use App\Models\MasterTarifTer;
use Illuminate\Http\Request;
use Inertia\Inertia;

class MasterTarifTerController extends Controller
{
    /** Kategori TER sesuai PP 58/2023. */
    private const KATEGORI = ['A', 'B', 'C'];

    private const PILIHAN_PER_HALAMAN = [25, 50, 100];

    /**
     * Daftar tarif dengan filter kategori, pencarian bruto bulanan, dan pagination.
     * Pencarian bruto menampilkan baris yang dipakai Pph21TerCalculator: per kategori,
     * baris terakhir dengan batas_bawah <= bruto. Nilai tarif tidak diubah.
     */
    public function index(Request $request)
    {
        $search = trim((string) $request->query('search', ''));
        // Hanya digit yang dipakai, mis. "Rp 5.000.000" -> 5000000 (dibatasi 15 digit)
        $bruto = substr(preg_replace('/\D/', '', $search), 0, 15);
        $kategori = in_array($request->query('kategori'), self::KATEGORI, true) ? $request->query('kategori') : null;
        $perPage = in_array((int) $request->query('per_page'), self::PILIHAN_PER_HALAMAN, true)
            ? (int) $request->query('per_page')
            : self::PILIHAN_PER_HALAMAN[0];

        $tarifs = MasterTarifTer::query()
            ->when($kategori !== null, fn ($query) => $query->where('kategori', $kategori))
            // Pencarian tanpa angka tidak cocok dengan baris mana pun
            ->when($search !== '' && $bruto === '', fn ($query) => $query->whereRaw('1 = 0'))
            ->when($bruto !== '', function ($query) use ($bruto) {
                $nilai = (int) $bruto;
                $query->where('batas_bawah', '<=', $nilai)
                    ->whereNotExists(fn ($lain) => $lain->from('master_tarif_ter as lain')
                        ->whereColumn('lain.kategori', 'master_tarif_ter.kategori')
                        ->whereColumn('lain.batas_bawah', '>', 'master_tarif_ter.batas_bawah')
                        ->where('lain.batas_bawah', '<=', $nilai));
            })
            ->orderBy('kategori')
            ->orderBy('batas_bawah')
            ->orderBy('id')
            ->paginate($perPage)
            ->withQueryString();

        return Inertia::render('MasterData/TarifTer/Index', [
            'tarifs' => $tarifs,
            'filters' => [
                'search' => $search,
                'kategori' => $kategori ?? '',
                'per_page' => $perPage,
            ],
            'brutoDicari' => $bruto === '' ? null : (int) $bruto,
            'pilihanPerHalaman' => self::PILIHAN_PER_HALAMAN,
            'kategoris' => self::KATEGORI,
        ]);
    }

    private function rules(): array
    {
        return [
            'kategori' => 'required|in:A,B,C',
            'batas_bawah' => 'required|numeric|min:0',
            'batas_atas' => 'nullable|numeric|gt:batas_bawah',
            'tarif' => 'required|numeric|min:0|max:100',
        ];
    }

    public function store(Request $request)
    {
        MasterTarifTer::create($request->validate($this->rules()));

        return redirect()->back()->with('success', 'Tarif TER berhasil ditambahkan.');
    }

    public function update(Request $request, $id)
    {
        MasterTarifTer::findOrFail($id)->update($request->validate($this->rules()));

        return redirect()->back()->with('success', 'Tarif TER berhasil diperbarui.');
    }

    public function destroy($id)
    {
        MasterTarifTer::findOrFail($id)->delete();

        return redirect()->back()->with('success', 'Tarif TER berhasil dihapus.');
    }
}
