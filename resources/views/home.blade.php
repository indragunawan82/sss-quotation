@extends('layouts.app')
@section('title', 'Layanan Permintaan Spare Part')
@section('content')
<section class="site-shell grid items-center gap-8 py-9 sm:py-14 lg:grid-cols-[1.12fr_1fr] lg:gap-16 lg:py-20">
    <div>
        <p class="eyebrow">Layanan pelanggan SSS</p>
        <h1 class="mt-4 max-w-[13ch] text-4xl font-semibold leading-[1.1] text-navy sm:text-6xl">Permintaan Spare Part</h1>
        <p class="mt-5 max-w-[48ch] leading-7 text-slate-600">Sampaikan kebutuhan suku cadang Anda kepada tim Sumber Sukma Sejahtera. Isi data unit, unggah foto, dan simpan nomor referensi pengajuan Anda.</p>
        <a href="{{ route('requests.create') }}" class="btn mt-7 w-full sm:w-auto"><x-icon name="plus"/> Buat Permintaan Part</a>
        <p class="mt-4 flex items-center gap-2 text-sm text-slate-600"><x-icon name="check" class="h-4 w-4"/> Pengajuan dapat dibuat tanpa akun.</p>
    </div>

    <section class="home-guide rounded-2xl p-5 text-white sm:p-8" aria-labelledby="submission-guide">
        <h2 id="submission-guide" class="text-xl font-semibold">Cara mengajukan permintaan</h2>
        <ol class="mt-3 divide-y divide-white/15">
            @foreach ([
                ['Data customer', 'Isi nama perusahaan, kontak, alamat, dan tanggal kebutuhan.'],
                ['Data unit dan foto', 'Isi nama unit, tipe atau serial number, dan qty. Tambahkan satu atau dua foto untuk setiap unit.'],
                ['Periksa dan kirim', 'Pastikan detail sudah benar, lalu simpan nomor referensi.'],
            ] as [$title, $description])
                <li class="grid grid-cols-[auto_1fr] gap-3 py-4 sm:gap-4">
                    <span class="guide-number" aria-hidden="true">{{ $loop->iteration }}</span>
                    <div>
                        <h3 class="font-semibold">{{ $title }}</h3>
                        <p class="mt-1 text-sm leading-6 text-slate-200">{{ $description }}</p>
                    </div>
                </li>
            @endforeach
        </ol>
    </section>
</section>
@endsection
