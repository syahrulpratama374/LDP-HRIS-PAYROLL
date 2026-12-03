<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Slip Gaji - {{ $slip['nama'] }}</title>
    <style>
        body { font-family: Arial, sans-serif; font-size: 12px; color: #222; }
        .header { text-align: center; border-bottom: 2px solid #222; padding-bottom: 8px; margin-bottom: 16px; }
        .title { font-size: 16px; font-weight: bold; margin: 0; letter-spacing: 1px; }
        .perusahaan { font-size: 14px; font-weight: bold; margin: 4px 0 0; }
        .subtitle { font-size: 12px; margin: 4px 0 0; }
        .info-table { width: 100%; margin-bottom: 16px; }
        .info-table td { padding: 3px 0; vertical-align: top; }
        .data-table { width: 100%; border-collapse: collapse; margin-bottom: 14px; }
        .data-table th, .data-table td { border: 1px solid #bbb; padding: 6px 8px; text-align: left; }
        .data-table th { background-color: #f0f0f0; }
        .data-table .text-right, .text-right { text-align: right; }
        .total-row td { font-weight: bold; background-color: #f7f7f7; }
        .netto-row td { font-weight: bold; font-size: 13px; background-color: #e9e9e9; }
        .ket { margin-top: 6px; }
        .footer { margin-top: 24px; width: 100%; }
        .signature-box { float: right; width: 220px; text-align: center; }
        .signature-line { margin-top: 60px; border-top: 1px solid #222; padding-top: 4px; min-height: 14px; }
        .page-break { page-break-before: always; }
        .clear { clear: both; }
    </style>
</head>
<body>
    @php
        $rp = fn ($n) => $n === null ? '-' : number_format($n, 0, ',', '.');
        $rincian = $slip['rincian_pajak'];
    @endphp

    {{-- HALAMAN 1: format slip perusahaan --}}
    <div class="header">
        <p class="title">SLIP GAJI KARYAWAN</p>
        <p class="perusahaan">{{ \App\Services\Payroll\SusunanSlipGaji::NAMA_PERUSAHAAN }}</p>
        <p class="subtitle">Periode Bulan {{ $slip['periode'] }}</p>
    </div>

    <table class="info-table">
        <tr><td width="18%"><strong>Nama</strong></td><td>: {{ $slip['nama'] }}</td></tr>
        <tr><td><strong>Dept / IDK</strong></td><td>: {{ $slip['dept_idk'] }}</td></tr>
        <tr><td><strong>TMT</strong></td><td>: {{ $slip['tmt'] }}</td></tr>
    </table>

    <table class="data-table">
        <thead>
            <tr><th width="70%">Unsur Gaji</th><th width="30%" class="text-right">Rp</th></tr>
        </thead>
        <tbody>
            @foreach ($slip['unsur_gaji'] as $baris)
                <tr><td>{{ $baris['label'] }}</td><td class="text-right">{{ $rp($baris['nominal']) }}</td></tr>
            @endforeach
            <tr class="total-row"><td>Total Bruto</td><td class="text-right">{{ $rp($slip['total_bruto']) }}</td></tr>
        </tbody>
    </table>

    <table class="data-table">
        <thead>
            <tr><th width="70%">Pengurang</th><th width="30%" class="text-right">Rp</th></tr>
        </thead>
        <tbody>
            @foreach ($slip['pengurang'] as $baris)
                <tr><td>{{ $baris['label'] }}</td><td class="text-right">{{ $rp($baris['nominal']) }}</td></tr>
            @endforeach
            <tr class="total-row"><td>Total Pengurang</td><td class="text-right">{{ $rp($slip['total_pengurang']) }}</td></tr>
        </tbody>
    </table>

    <table class="data-table">
        <tr class="netto-row"><td width="70%">Penerimaan / Netto</td><td width="30%" class="text-right">{{ $rp($slip['netto']) }}</td></tr>
    </table>

    <p class="ket"><strong>Ket.</strong> :</p>

    <div class="footer">
        <div class="signature-box">
            <p>{{ $slip['tempat_tanggal'] }}</p>
            <p>HC Manager</p>
            <div class="signature-line">{{ $slip['nama_hc_manager'] }}</div>
        </div>
        <div class="clear"></div>
    </div>

    {{-- HALAMAN 2: rincian PPh 21 (Q7) --}}
    @if ($rincian)
        <div class="page-break"></div>
        <div class="header">
            <p class="title">RINCIAN PPh 21</p>
            <p class="subtitle">{{ $slip['nama'] }} · Periode Bulan {{ $slip['periode'] }}</p>
        </div>
        <p><strong>Metode: {{ $rincian['metode'] }} (Kategori {{ $rincian['kategori'] ?? '-' }})</strong></p>
        <table class="data-table">
            @if (isset($rincian['bruto_bulanan']))
                <tr><td width="70%">Penghasilan bruto bulan ini</td><td class="text-right">{{ $rp($rincian['bruto_bulanan']) }}</td></tr>
                <tr><td>Tarif efektif (TER)</td><td class="text-right">{{ $rincian['tarif'] }}%</td></tr>
            @else
                <tr><td width="70%">Bruto setahun</td><td class="text-right">{{ $rp($rincian['bruto_setahun']) }}</td></tr>
                <tr><td>Biaya jabatan</td><td class="text-right">{{ $rp($rincian['biaya_jabatan']) }}</td></tr>
                <tr><td>Iuran JHT + JP setahun</td><td class="text-right">{{ $rp($rincian['iuran_pensiun']) }}</td></tr>
                <tr><td>PTKP</td><td class="text-right">{{ $rp($rincian['ptkp']) }}</td></tr>
                <tr><td>PKP</td><td class="text-right">{{ $rp($rincian['pkp']) }}</td></tr>
                <tr><td>PPh 21 setahun (Pasal 17)</td><td class="text-right">{{ $rp($rincian['pph_setahun']) }}</td></tr>
                <tr><td>Dikurangi PPh Januari–November</td><td class="text-right">{{ $rp($rincian['pph_jan_nov']) }}</td></tr>
            @endif
            <tr class="total-row"><td>PPh 21 dipotong</td><td class="text-right">{{ $rp($slip['pph21']) }}</td></tr>
            <tr><td>Iuran BPJS porsi perusahaan (informasi)</td><td class="text-right">{{ $rp($slip['bpjs_perusahaan']) }}</td></tr>
        </table>
    @endif
</body>
</html>
