<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Daftar Arsip Inaktif Usul Musnah</title>
    <style>
        @page { size: A4 landscape; margin: 8mm; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 6pt; color: #111827; }
        .title, .subtitle { width: 94.7619%; text-align: center; font-size: 12pt; font-weight: bold; }
        .title { margin-bottom: 2mm; }
        .subtitle { margin-bottom: 3mm; }
        table { width: 100%; border-collapse: collapse; table-layout: fixed; }
        th, td { border: 0.4pt solid #000; padding: 1.5px 1px; vertical-align: middle; text-align: center; word-wrap: break-word; }
        th { background-color: #ffcc00; font-size: 6pt; font-weight: bold; }
        td { font-size: 6pt; }
        td.series { text-align: left; }
        thead { display: table-header-group; }
        tr { page-break-inside: avoid; }
    </style>
</head>
<body>
    <div class="title">DAFTAR ARSIP INAKTIF USUL MUSNAH TH 2026</div>
    <div class="subtitle">BALAI KSDA JAKARTA</div>
    <table>
        <colgroup>
            <col style="width: 2.381%">
            <col style="width: 2.294%">
            <col style="width: 1.472%">
            <col style="width: 5.455%">
            <col style="width: 5.801%">
            <col style="width: 12.165%">
            <col style="width: 33.160%">
            <col style="width: 7.316%">
            <col style="width: 3.420%">
            <col style="width: 1.991%">
            <col style="width: 3.247%">
            <col style="width: 3.810%">
            <col style="width: 12.251%">
            <col style="width: 5.238%">
        </colgroup>
        <thead>
            <tr>
                <th>NO URUT</th>
                <th colspan="3">NOMOR ARSIP</th>
                <th>KODE KLASIFIKASI</th>
                <th>INDEX</th>
                <th>JENIS / SERIES ARSIP</th>
                <th>TK PERKEMBANGAN</th>
                <th>KURUN WAKTU</th>
                <th colspan="2">JUMLAH</th>
                <th>KONDISI</th>
                <th>BOX</th>
                <th>KETERANGAN NASIB AKHIR</th>
            </tr>
            <tr>
                <th>1</th>
                <th colspan="3">2</th>
                <th>3</th>
                <th>4</th>
                <th>5</th>
                <th>6</th>
                <th>7</th>
                <th colspan="2">8</th>
                <th>9</th>
                <th>10</th>
                <th>11</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($records as $record)
                <tr>
                    <td>{{ $record->no_urut }}</td>
                    <td>{{ $record->nomor_berkas }}</td>
                    <td></td>
                    <td>{{ $record->nomor_arsip }}</td>
                    <td>{{ $record->kode_klasifikasi ?? $record->kode_arsip }}</td>
                    <td>{{ $record->indeks ?? $record->judul_arsip }}</td>
                    <td class="series">{{ $record->jenis_series_arsip ?? $record->uraian_informasi }}</td>
                    <td>{{ $record->tingkat_perkembangan }}</td>
                    <td>{{ $record->kurun_waktu ?? ($record->tahun === null ? '' : (string) $record->tahun) }}</td>
                    <td>{{ $record->jumlah ?? $record->jumlah_fisik }}</td>
                    <td>{{ $record->satuan }}</td>
                    <td>{{ $record->kondisi ?? $record->keadaan }}</td>
                    <td>{{ $record->box ?? $record->no_boks }}</td>
                    <td>{{ $record->keterangan_nasib_akhir }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</body>
</html>
