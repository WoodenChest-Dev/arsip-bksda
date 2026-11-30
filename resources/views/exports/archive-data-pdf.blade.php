<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Daftar Arsip BKSDA Jakarta</title>
    <style>
        @page { margin: 14mm 10mm 12mm 10mm; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 7px; color: #111827; }
        .watermark {
            position: fixed;
            top: 42%;
            left: 19%;
            transform: rotate(-35deg);
            color: rgba(16, 185, 129, 0.10);
            font-size: 46px;
            font-weight: bold;
            letter-spacing: 4px;
            z-index: -1;
        }
        .kop { text-align: center; border-bottom: 2px solid #111827; padding-bottom: 6px; margin-bottom: 8px; }
        .kop h1 { margin: 0; font-size: 14px; }
        .kop p { margin: 2px 0 0; }
        .meta { margin-bottom: 6px; }
        table { width: 100%; border-collapse: collapse; table-layout: fixed; }
        th { background: #d1fae5; }
        th, td { border: 1px solid #374151; padding: 3px 2px; vertical-align: top; word-wrap: break-word; }
        th { font-weight: bold; text-align: center; }
    </style>
</head>
<body>
    <div class="watermark">BKSDA JAKARTA</div>
    <header class="kop">
        <h1>BKSDA JAKARTA</h1>
        <p>BALAI KONSERVASI SUMBER DAYA ALAM DKI JAKARTA</p>
        <p><strong>DAFTAR ARSIP TERPILAH</strong></p>
    </header>
    <div class="meta">Tanggal ekspor: {{ $exportedAt }}</div>
    <table>
        <thead>
            <tr>
                <th>No. Urut</th>
                <th>No.</th>
                <th>Tahun</th>
                <th>Unit Kerja</th>
                <th>Kode Klasifikasi</th>
                <th>Indeks</th>
                <th>Isi Ringkas</th>
                <th>Tgl</th>
                <th>TK. Perkembangan</th>
                <th>Keadaan</th>
                <th>Jumlah</th>
                <th>No. Boks</th>
                <th>Tempat Simpan</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($records as $record)
                <tr>
                    <td>{{ $record->no_urut }}</td>
                    <td>{{ $record->nomor_berkas ?? $record->nomor_arsip }}</td>
                    <td>{{ $record->tahun ?? $record->kurun_waktu }}</td>
                    <td>{{ $record->unit_kerja ?: 'BKSDA Jakarta' }}</td>
                    <td>{{ $record->kode_klasifikasi ?? $record->kode_arsip }}</td>
                    <td>{{ $record->judul_arsip ?? $record->indeks }}</td>
                    <td>{{ $record->isi_ringkas }}</td>
                    <td>{{ $record->tanggal_arsip }}</td>
                    <td>{{ $record->tingkat_perkembangan }}</td>
                    <td>{{ $record->keadaan ?: 'Baik' }}</td>
                    <td>{{ $record->jumlah_fisik ?? $record->jumlah }}</td>
                    <td>{{ $record->no_boks ?? $record->box }}</td>
                    <td>{{ $record->tempat_simpan ?: 'Ruang Arsip BKSDA Jakarta' }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</body>
</html>
