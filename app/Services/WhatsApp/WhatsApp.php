<?php

namespace App\Services\WhatsApp;

use App\Jobs\KirimPesanWhatsApp;
use App\Models\WhatsappLog;
use App\Services\WhatsApp\Driver\DriverWhatsApp;
use App\Services\WhatsApp\Driver\FakeDriver;
use App\Services\WhatsApp\Driver\FonnteDriver;
use App\Services\WhatsApp\Driver\LogDriver;
use InvalidArgumentException;

/**
 * Titik masuk notifikasi WhatsApp: menentukan tujuan (termasuk mode uji) dan driver.
 */
class WhatsApp
{
    public const DRIVER = ['log', 'fonnte', 'fake'];

    /** Mode uji selalu aktif di luar production. */
    public function modeUji(): bool
    {
        return ! app()->environment('production');
    }

    public function namaDriver(): string
    {
        return (string) config('whatsapp.driver', 'log');
    }

    public function driver(): DriverWhatsApp
    {
        return match ($this->namaDriver()) {
            'log' => app(LogDriver::class),
            'fonnte' => app(FonnteDriver::class),
            'fake' => app(FakeDriver::class),
            default => throw new InvalidArgumentException("Driver WhatsApp '{$this->namaDriver()}' tidak dikenal."),
        };
    }

    /** Nomor tujuan mode uji yang sudah dinormalisasi (null bila kosong/tidak valid). */
    public function nomorUji(): ?string
    {
        return NomorWhatsApp::normalisasi(config('whatsapp.test_recipient'));
    }

    /**
     * Tentukan tujuan akhir pesan. Di mode uji, tujuan selalu diganti WA_TEST_RECIPIENT
     * dan pesan diberi penanda; bila WA_TEST_RECIPIENT kosong, pesan dilewati.
     */
    public function rencanakan(?string $nomor, string $pesan): RencanaKirim
    {
        $nomorAsli = NomorWhatsApp::normalisasi($nomor);
        $tersamar = NomorWhatsApp::samarkan($nomorAsli ?? $nomor);
        $modeUji = $this->modeUji();

        if (! config('whatsapp.enabled')) {
            $alasan = 'Notifikasi WhatsApp nonaktif (WA_ENABLED=false).'
                .($modeUji && $this->nomorUji() === null ? ' WA_TEST_RECIPIENT juga kosong.' : '');

            return new RencanaKirim(RencanaKirim::DILEWATI, null, $pesan, $modeUji, $tersamar, $alasan);
        }

        if ($modeUji) {
            $nomorUji = $this->nomorUji();

            if ($nomorUji === null) {
                return new RencanaKirim(RencanaKirim::DILEWATI, null, $pesan, true, $tersamar, 'Mode uji: WA_TEST_RECIPIENT kosong atau tidak valid, pesan tidak dikirim.');
            }

            $penanda = '[UJI · tujuan asli '.($tersamar ?? 'tidak ada').']';

            return new RencanaKirim(RencanaKirim::KIRIM, $nomorUji, $penanda."\n".$pesan, true, $tersamar);
        }

        if ($nomorAsli === null) {
            return new RencanaKirim(RencanaKirim::GAGAL, null, $pesan, false, $tersamar, 'Nomor tujuan kosong atau tidak valid.');
        }

        return new RencanaKirim(RencanaKirim::KIRIM, $nomorAsli, $pesan, false, $tersamar);
    }

    /**
     * Catat lalu antrekan pesan dari template. Tidak pernah melempar karena nomor/konfigurasi;
     * hasil keputusan tercatat di status log (antri/dilewati/gagal).
     *
     * @param  array<string, scalar|null>  $data
     */
    public function antrekan(?string $nomor, string $template, array $data = [], ?int $karyawanId = null): WhatsappLog
    {
        return $this->antrekanPesan($nomor, TemplatePesan::isi($template, $data), $template, $karyawanId);
    }

    /**
     * Catat lalu antrekan pesan berisi teks jadi. $jenis disimpan di kolom template.
     */
    public function antrekanPesan(?string $nomor, string $pesan, string $jenis, ?int $karyawanId = null): WhatsappLog
    {
        $rencana = $this->rencanakan($nomor, $pesan);

        $log = WhatsappLog::create([
            'karyawan_id' => $karyawanId,
            'nomor_tersamar' => $rencana->nomorAsliTersamar,
            'template' => $jenis,
            'isi_pesan' => $rencana->pesan,
            'driver' => $this->namaDriver(),
            'mode_uji' => $rencana->modeUji,
            'status' => match ($rencana->keputusan) {
                RencanaKirim::KIRIM => WhatsappLog::STATUS_ANTRI,
                RencanaKirim::DILEWATI => WhatsappLog::STATUS_DILEWATI,
                default => WhatsappLog::STATUS_GAGAL,
            },
            'respons_ringkas' => $rencana->alasan,
        ]);

        if ($rencana->akanDikirim()) {
            // Job baru dikirim setelah transaksi DB (bila ada) berhasil di-commit
            KirimPesanWhatsApp::dispatch($log->id, $rencana->tujuan)->afterCommit();
        }

        return $log->refresh();
    }
}
