<?php

namespace Tests\Feature\Persuratan;

use App\Models\SuratKeluar;
use App\Models\User;
use App\Services\SanitasiHtmlSurat;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * P6 — isi surat dan konten template adalah HTML dari editor (Quill) yang dirender apa adanya:
 * `dangerouslySetInnerHTML` di form Buat/Edit/Template dan `{!! !!}` di PDF (DomPDF).
 * Skrip, atribut event, dan URL javascript: harus dibuang; format editor (tebal, rata, warna, daftar) tetap.
 */
class SanitasiIsiSuratTest extends PersuratanTestCase
{
    /** Muatan uji: skrip, atribut event, URL javascript:, iframe, dan skrip PDF (DomPDF). */
    private const MUATAN = '<p>Isi surat</p>'
        .'<img src="x" onerror="alert(document.cookie)">'
        .'<script>alert(1)</script>'
        .'<a href="javascript:alert(2)">klik</a>'
        .'<iframe src="https://contoh.test"></iframe>'
        .'<p onclick="alert(3)">teks</p>';

    /** Format yang dihasilkan editor Quill dan harus tetap ada setelah disaring. */
    private const FORMAT_EDITOR = '<h2>Judul</h2>'
        .'<p class="ql-align-center"><strong>Tebal</strong> <em>miring</em> <u>garis</u> <s>coret</s></p>'
        .'<p class="ql-indent-1"><span style="color: rgb(230, 0, 0);">merah</span></p>'
        .'<ol><li>satu</li></ol><ul><li>dua</li></ul>'
        .'<p><a href="https://ldp.net.id" rel="noopener noreferrer" target="_blank">tautan</a><br></p>';

    private User $pembuat;

    protected function setUp(): void
    {
        parent::setUp();
        $this->pembuat = $this->buatUser(6);
    }

    private function assertTanpaSkrip(?string $html): void
    {
        $kecil = strtolower((string) $html);
        foreach (['<script', 'onerror', 'onclick', 'javascript:', '<iframe'] as $terlarang) {
            $this->assertStringNotContainsString($terlarang, $kecil, "HTML masih memuat {$terlarang}.");
        }
    }

    public function test_konten_template_dari_hc_tidak_membawa_skrip_ke_form_buat_surat_karyawan_lain(): void
    {
        $hc = $this->buatUser(3);
        $this->beriMenu(3, 'template.index');

        $this->actingAs($hc)->post(route('template.store'), [
            'nama_template' => 'Surat Uji', 'kode_surat' => 'UJI', 'konten' => self::MUATAN.self::FORMAT_EDITOR,
            'rute_approvals' => [['urutan' => 1, 'jabatan_id' => $this->jabatanDirut, 'label_ttd' => 'Menyetujui']],
        ])->assertSessionHas('success');

        $this->assertTanpaSkrip(DB::table('master_template_surats')->where('kode_surat', 'UJI')->value('konten'));
        $this->actingAs($this->pembuat)->get(route('keluar.create'))->assertOk()
            ->assertInertia(fn (Assert $p) => $p->where('templates', function ($templates) {
                $konten = collect($templates)->firstWhere('kode_surat', 'UJI')['konten'];
                $this->assertTanpaSkrip($konten);
                $this->assertStringContainsString('<p class="ql-align-center"><strong>Tebal</strong>', $konten);

                return true;
            }));
    }

    public function test_isi_surat_disaring_saat_dibuat_dan_diubah_tanpa_menghilangkan_format_editor(): void
    {
        $templateId = $this->buatTemplate('SKET');

        $this->actingAs($this->pembuat)->post(route('keluar.store'), [
            'template_id' => $templateId, 'unit_penerbit_id' => $this->unit('LDP-HC')->id,
            'isi_surat_final' => self::MUATAN.self::FORMAT_EDITOR,
        ])->assertRedirect(route('keluar.index'));

        $surat = SuratKeluar::sole();
        $this->assertTanpaSkrip($surat->isi_surat_final);
        foreach (['<h2>Judul</h2>', '<p class="ql-align-center">', '<em>miring</em>', '<u>garis</u>', '<s>coret</s>',
            '<p class="ql-indent-1"><span style="color: rgb(230, 0, 0);">merah</span></p>', '<ol><li>satu</li></ol>',
            '<a href="https://ldp.net.id"', '<p>Isi surat</p>', '<p>teks</p>'] as $format) {
            $this->assertStringContainsString($format, $surat->isi_surat_final);
        }

        $this->actingAs($this->pembuat)->put(route('keluar.update', $surat->id), [
            'unit_penerbit_id' => $surat->unit_penerbit_id, 'karyawan_id' => null, 'isi_surat_final' => self::MUATAN,
        ])->assertSessionHas('success');
        $this->assertTanpaSkrip($surat->fresh()->isi_surat_final);
    }

    public function test_gaya_dan_kelas_di_luar_daftar_putih_dibuang(): void
    {
        $templateId = $this->buatTemplate('SKET');
        $this->actingAs($this->pembuat)->post(route('keluar.store'), [
            'template_id' => $templateId, 'unit_penerbit_id' => $this->unit('LDP-HC')->id,
            'isi_surat_final' => '<p class="ql-align-right fixed inset-0 z-50" style="position: fixed; color: #000; background-image: url(https://contoh.test/x.png)">isi</p>',
        ]);

        $this->assertSame('<p class="ql-align-right" style="color: #000">isi</p>', SuratKeluar::sole()->isi_surat_final);
    }

    public function test_penyaring_style_class_tautan_dan_masukan_panjang(): void
    {
        $saring = fn (string $html) => app(SanitasiHtmlSurat::class)->saring($html);

        // Nilai yang seluruhnya diizinkan dipertahankan apa adanya
        $this->assertSame('<p style="color: red; text-align: center">a</p>', $saring('<p style="color: red; text-align: center">a</p>'));
        $this->assertSame('<span style="background-color: #ff0">a</span>', $saring('<span style="background-color: #ff0">a</span>'));
        $this->assertSame('<li class="ql-indent-2 ql-align-justify">a</li>', $saring('<li class="ql-indent-2 ql-align-justify">a</li>'));
        // CSS berbahaya / di luar daftar dibuang; atribut tanpa sisa nilai dihapus
        $this->assertSame('<p>b</p>', $saring('<p style="color: expression(alert(1))">b</p>'));
        $this->assertSame('<p>b</p>', $saring('<p style="background: url(javascript:alert(1))" class="hidden">b</p>'));
        $this->assertSame('<span class="ql-size-large">c</span>', $saring('<span class="ql-size-large evil" style="">c</span>'));
        // Tautan: hanya http/https/mailto
        $this->assertSame('<a>x</a>', $saring('<a href="data:text/html;base64,PHNjcmlwdD4=">x</a>'));
        // Paket menulis @ di atribut sebagai &#64; (setara di HTML)
        $this->assertSame('<a href="mailto:hc&#64;ldp.net.id">x</a>', $saring('<a href="mailto:hc@ldp.net.id">x</a>'));
        // Elemen lain dilepas tag-nya, teksnya tetap; skrip dibuang beserta isinya
        $this->assertSame('teks sel', $saring('<div>teks <table><tr><td>sel</td></tr></table></div>'));
        $this->assertSame('<p>a</p>x', $saring('<p>a</p><script>alert(1)</script>x'));

        // Paket memotong > 20.000 byte secara bawaan; isi surat tidak boleh terpotong
        $panjang = str_repeat('<p>Paragraf isi surat yang cukup panjang.</p>', 1000);
        $this->assertSame($panjang, $saring($panjang));
    }

    public function test_isi_lama_di_db_disaring_saat_dikirim_ke_halaman_edit_dan_form_buat(): void
    {
        $surat = $this->buatDraf($this->pembuat, 'SKET');
        DB::table('surat_keluars')->where('id', $surat->id)->update(['isi_surat_final' => self::MUATAN]);
        DB::table('master_template_surats')->where('kode_surat', 'SKET')->update(['konten' => self::MUATAN]);

        $this->actingAs($this->pembuat)->get(route('keluar.edit', $surat->id))->assertOk()
            ->assertInertia(fn (Assert $p) => $p->where('surat.isi_surat_final', function ($isi) {
                $this->assertTanpaSkrip($isi);

                return true;
            }));
        $this->actingAs($this->pembuat)->get(route('keluar.create'))->assertOk()
            ->assertInertia(fn (Assert $p) => $p->where('templates', function ($templates) {
                $this->assertTanpaSkrip(collect($templates)->firstWhere('kode_surat', 'SKET')['konten']);

                return true;
            }));
    }

    public function test_pdf_surat_tidak_menyertakan_javascript_pdf_dari_isi_lama(): void
    {
        $surat = $this->buatDraf($this->pembuat, 'SKET');
        DB::table('surat_keluars')->where('id', $surat->id)
            ->update(['isi_surat_final' => '<p>Isi</p><script type="text/javascript">app.alert("xss-pdf");</script>']);

        $pdf = $this->actingAs($this->pembuat)->get(route('keluar.pdf', $surat->id))->assertOk()->getContent();

        $this->assertStringStartsWith('%PDF', $pdf);
        $this->assertStringNotContainsString('/JavaScript', $pdf, 'PDF memuat aksi JavaScript (dijalankan pembaca PDF).');
        $this->assertStringNotContainsString('xss-pdf', $pdf);
    }
}
