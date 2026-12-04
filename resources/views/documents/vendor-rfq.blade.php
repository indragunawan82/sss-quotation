<!doctype html>
<html lang="id">
<meta charset="utf-8">
<title>Permintaan Penawaran Harga</title>
<style>
    @page { size: A4; margin: 19mm; }
    body { font: 11pt Arial, sans-serif; color: #202b3b; line-height: 1.45; }
    header { border-bottom: 3px solid #142a4d; display: flex; align-items: center; gap: 24px; padding-bottom: 16px; }
    header img { width: 120px; } h1 { font-size: 19pt; color: #142a4d; }
    table { width: 100%; border-collapse: collapse; margin: 18px 0; }
    th { background: #142a4d; color: white; text-align: left; }
    td, th { padding: 8px; border: 1px solid #d8dfe8; }
    tr, footer { break-inside: avoid; }
    td img { max-width: 95px; max-height: 82px; margin: 3px; object-fit: contain; }
    small { color: #57677b; }
    .signature { font-family: cursive; font-style: italic; color: #142a4d; }
</style>
<body>
<header><img src="{{ $logo }}" alt="SSS"><div><strong>SUMBER SUKMA SEJAHTERA</strong><br>Service · Spare Part · Installation</div></header>
<h1>Permintaan Penawaran Harga</h1>
<p><strong>Nomor</strong> {{ $entry->reference }}<br><strong>Tanggal</strong> {{ now()->format('d/m/Y') }}</p>
<p>Yth. Tim Penjualan {{ $entry->vendor_name }},</p>
<p>Mohon penawaran untuk kebutuhan suku cadang berikut, termasuk harga per unit, ketersediaan, estimasi pengiriman, dan masa berlaku penawaran.</p>
<table>
    <thead><tr><th>No.</th><th>Nama part dan tipe unit</th><th>Qty</th><th>Foto referensi</th></tr></thead>
    <tbody>
    @foreach ($entry->items as $item)
        <tr><td>{{ $loop->iteration }}</td><td>{{ $item->procurement_name ?? $item->unit_name }}<br><small>{{ $item->procurement_type ?? $item->unit_type }}</small></td>
            <td>{{ $item->procurement_qty ?? $item->qty }}</td><td>
                @foreach ($item->photos as $photo)
                    <img src="data:image/jpeg;base64,{{ base64_encode(\Illuminate\Support\Facades\Storage::get($photo->thumbnail)) }}" alt="{{ $photo->caption }}">
                @endforeach
            </td></tr>
    @endforeach
    </tbody>
</table>
<footer>Hormat kami,<br><span class="signature">Tim Pengadaan</span><br><small>Contoh tanda tangan</small><br><strong>Sumber Sukma Sejahtera</strong></footer>
</body>
</html>
