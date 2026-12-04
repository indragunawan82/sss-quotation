<!doctype html>
<html lang="id"><meta charset="utf-8"><body style="margin:0;background:#f2f5f9;color:#22334a;font:15px Arial,sans-serif">
<table role="presentation" style="width:100%;background:#f2f5f9"><tr><td style="padding:24px 10px">
<table role="presentation" style="max-width:600px;width:100%;margin:auto;background:white;border-collapse:collapse">
<tr><td style="padding:20px 28px;background:#142a4d;color:white;font-weight:bold">SUMBER SUKMA SEJAHTERA</td></tr>
<tr><td style="padding:28px;line-height:1.6">
    <h1 style="margin:0;color:#142a4d;font-size:23px">{{ $vendor ? 'Permintaan Penawaran Harga' : 'Permintaan Sedang Diproses' }}</h1>
    <p style="color:#52637a;font-size:13px">{{ $entry->reference }}</p>
    @if ($vendor)
        <p>Yth. Tim Penjualan {{ $entry->vendor_name }},</p>
        <p>Kami mohon penawaran harga untuk suku cadang yang tercantum dalam dokumen terlampir. Mohon sertakan harga per unit, ketersediaan stok, estimasi pengiriman, dan masa berlaku penawaran.</p>
        <p>Mohon cantumkan nomor referensi di atas pada balasan Anda.</p>
    @else
        <p>Yth. {{ $entry->pic }},</p>
        <p>Permintaan suku cadang untuk {{ $entry->company }} dengan nomor referensi <strong>{{ $entry->reference }}</strong> sedang kami proses.</p>
        <p>Tim kami sedang memeriksa spesifikasi dan ketersediaan barang. Kami akan menghubungi Anda kembali setelah informasi yang diperlukan tersedia.</p>
    @endif
    <p>Terima kasih atas kerja sama Anda.</p>
    <p style="margin-bottom:0">Hormat kami,<br><strong>{{ $vendor ? 'Tim Pengadaan' : 'Tim Layanan' }}<br>Sumber Sukma Sejahtera</strong></p>
</td></tr></table></td></tr></table>
</body></html>
