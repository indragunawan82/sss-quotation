<section class="card my-7 p-5 sm:p-7" aria-labelledby="procurement-title">
    <h2 id="procurement-title" class="text-lg font-semibold">Persiapan Pengadaan</h2>
    @error('procurement')<p class="mt-3 text-sm text-red-700">{{ $message }}</p>@enderror
    @if ($entry->procurement_error)<p class="mt-3 text-sm text-red-700">{{ $entry->procurement_error }}</p>@endif
    <p class="mt-2 text-sm text-slate-600">Email status customer:
        {{ match ($entry->processing_mail_status) {
            'sent' => 'Terkirim', 'failed' => 'Gagal', 'sending', 'uncertain' => 'Periksa Gmail pengirim',
            default => $entry->customer_email ? 'Menunggu' : 'Alamat email belum diisi',
        } }}
    </p>
    <form method="post" action="{{ route('admin.procurement.save', $entry) }}" class="mt-5 space-y-5">
        @csrf
        @method('PUT')
        <input type="hidden" name="expected_revision" value="{{ $entry->revision }}">
        <div class="grid gap-4 sm:grid-cols-2">
            <div class="field"><label for="vendor_name">Nama vendor</label>
                <input id="vendor_name" name="vendor_name" maxlength="200" value="{{ old('vendor_name', $entry->vendor_name) }}">
            </div>
            <div class="field"><label for="vendor_email">Email vendor</label>
                <input id="vendor_email" name="vendor_email" type="email" maxlength="254" value="{{ old('vendor_email', $entry->vendor_email) }}">
            </div>
        </div>
        @foreach ($entry->items as $item)
            <div class="grid gap-4 rounded-xl border border-slate-200 p-4 sm:grid-cols-2">
                <div class="rounded-lg bg-slate-50 p-4" aria-label="Data customer, hanya baca">
                    <p class="text-xs text-slate-500">Data customer · Unit {{ $item->position }}</p>
                    <p class="mt-1 font-semibold">{{ $item->unit_name }}</p>
                    <p class="text-sm">{{ $item->unit_type }} · Qty {{ $item->qty }}</p>
                    <div class="mt-3 flex flex-wrap gap-2">
                        @foreach ($item->photos as $photo)
                            <img class="h-20 w-24 rounded object-contain" src="{{ route('admin.photo', $photo) }}" alt="{{ $photo->caption }}">
                        @endforeach
                    </div>
                </div>
                <div class="space-y-3">
                    <div class="field"><label for="part-{{ $item->id }}">Nama unit / part untuk pengadaan</label>
                        <input id="part-{{ $item->id }}" name="items[{{ $item->id }}][procurement_name]"
                            value="{{ old('items.'.$item->id.'.procurement_name', $item->procurement_name ?? $item->unit_name) }}" maxlength="200" required>
                    </div>
                    <div class="field"><label for="type-{{ $item->id }}">Tipe unit / Serial Number untuk pengadaan</label>
                        <input id="type-{{ $item->id }}" name="items[{{ $item->id }}][procurement_type]"
                            value="{{ old('items.'.$item->id.'.procurement_type', $item->procurement_type ?? $item->unit_type) }}" maxlength="200" required>
                    </div>
                    <div class="field"><label for="qty-{{ $item->id }}">Qty untuk pengadaan</label>
                        <input id="qty-{{ $item->id }}" name="items[{{ $item->id }}][procurement_qty]" type="number"
                            value="{{ old('items.'.$item->id.'.procurement_qty', $item->procurement_qty ?? $item->qty) }}" min="1" max="999999" required>
                    </div>
                    <div class="field"><label for="price-{{ $item->id }}">Harga jual per pcs (IDR)</label>
                        <input id="price-{{ $item->id }}" name="items[{{ $item->id }}][customer_unit_price]" type="number"
                            value="{{ old('items.'.$item->id.'.customer_unit_price', $item->customer_unit_price) }}" min="0" step="0.01">
                    </div>
                </div>
            </div>
        @endforeach
        <div class="grid gap-4 sm:grid-cols-2">
            <div class="field"><label for="quote_freight">Packing &amp; freight (IDR)</label>
                <input id="quote_freight" name="quote_freight" type="number" min="0" step="0.01" value="{{ old('quote_freight', $entry->quote_freight) }}">
            </div>
            <div class="field"><label for="quote_tax_rate">PPN (%)</label>
                <input id="quote_tax_rate" name="quote_tax_rate" type="number" min="0" max="100" step="0.01" value="{{ old('quote_tax_rate', $entry->quote_tax_rate) }}">
            </div>
        </div>
        <button class="btn">Simpan Persiapan</button>
    </form>
    <div class="mt-5 flex flex-wrap items-center gap-3 border-t border-slate-200 pt-5">
        <form method="post" action="{{ route('admin.procurement.workbook', $entry) }}" class="flex flex-wrap gap-2">
            @csrf
            <button class="btn-light" name="action" value="publish">Perbarui Excel di Drive</button>
            <button class="btn-light" name="action" value="import">Impor Harga dari Drive</button>
        </form>
        <form method="post" action="{{ route('admin.procurement.draft', $entry) }}">
            @csrf
            <button class="btn-light">{{ $entry->vendor_draft_id ? 'Perbarui Draft Gmail' : 'Buat Draft Gmail' }}</button>
        </form>
        @if ($entry->vendor_email && $entry->vendor_name)
            <a class="btn-light" href="{{ route('admin.procurement.pdf', $entry) }}">Unduh PDF Vendor</a>
        @endif
    </div>
</section>
