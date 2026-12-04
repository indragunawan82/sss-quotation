@extends('layouts.app')
@section('title', 'Dashboard Admin')
@section('content')
<div class="site-shell pt-7 sm:pt-10">
    <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-end">
        <div>
            <p class="eyebrow">Dashboard Admin</p>
            <h1 class="mt-2 text-3xl font-semibold text-navy sm:text-4xl">Permintaan spare part</h1>
            <p class="mt-2 text-sm text-slate-600">Kelola pengajuan customer, dokumen, dan pengiriman.</p>
        </div>
        <a class="btn w-full sm:w-auto" href="{{ route('requests.create') }}"><x-icon name="plus"/> Permintaan Baru</a>
    </div>

    <div class="my-6 grid grid-cols-3 gap-2 sm:gap-4">
        @foreach (['Baru', 'Diproses', 'Selesai'] as $status)
            <a href="{{ route('admin.index', ['q' => request('q'), 'status' => request('status') === $status ? null : $status]) }}"
                @class(['card px-3 py-4 transition hover:border-slate-400 sm:p-5', 'border-navy ring-1 ring-navy' => request('status') === $status])
                @if(request('status') === $status) aria-current="true" @endif>
                <p class="text-xs font-semibold text-slate-600 sm:text-sm">{{ $status }}</p>
                <p class="mt-2 text-2xl font-semibold tabular-nums text-navy sm:text-3xl">{{ $counts[$status] ?? 0 }}</p>
            </a>
        @endforeach
    </div>

    <section class="card mb-6 p-4 sm:p-5" aria-labelledby="connections-heading">
        <h2 class="mb-4 text-base font-semibold text-navy" id="connections-heading">Koneksi Google</h2>
        <div class="grid gap-3 lg:grid-cols-3">
            @foreach ([
                'mail' => ['Pengirim email', config('sss.sender')],
                'drive' => ['Arsip Excel di Drive', config('sss.drive_email')],
                'draft' => ['Draft vendor di Gmail', config('sss.draft_email') ?: 'Akun belum dikonfigurasi'],
            ] as $purpose => [$title, $email])
                @php($smtp = $purpose === 'mail' && config('sss.mail_transport') === 'smtp')
                <div class="flex min-w-0 flex-wrap items-center justify-between gap-x-3 gap-y-2 rounded-lg border border-slate-200 bg-slate-50 px-3.5 py-3">
                    <div class="min-w-0">
                        <h3 class="text-sm font-semibold">{{ $title }}</h3>
                        <p class="mt-1 break-words text-xs text-slate-600">{{ $email }}</p>
                        <p @class(['mt-2 text-xs font-medium', 'text-emerald-800' => isset($connections[$purpose]), 'text-slate-600' => $smtp, 'text-amber-800' => ! $smtp && ! isset($connections[$purpose])])>
                            {{ $smtp ? 'SMTP dikonfigurasi' : (isset($connections[$purpose]) ? 'Terhubung' : 'Belum terhubung') }}
                        </p>
                    </div>
                    @unless ($smtp)
                        <a href="{{ route('google.connect', $purpose) }}" class="nav-link underline underline-offset-4">
                            {{ isset($connections[$purpose]) ? 'Hubungkan ulang' : 'Hubungkan' }}
                            <span class="sr-only">{{ $title }}</span>
                        </a>
                    @endunless
                </div>
            @endforeach
        </div>
    </section>

    <section class="card" aria-labelledby="requests-heading">
        <div class="border-b border-slate-200 p-4 sm:p-5">
            <h2 id="requests-heading" class="text-lg font-semibold text-navy">Daftar permintaan</h2>
            <form action="{{ route('admin.index') }}" class="mt-4 grid items-end gap-3 sm:grid-cols-[minmax(0,1fr)_minmax(9rem,12rem)_auto]">
                <div class="field">
                    <label for="search">Cari permintaan</label>
                    <input id="search" name="q" value="{{ request('q') }}" placeholder="Nomor referensi atau nama customer">
                </div>
                <div class="field">
                    <label for="status">Status</label>
                    <select id="status" name="status">
                        <option value="">Semua status</option>
                        @foreach (['Baru', 'Diproses', 'Selesai'] as $status)
                            <option @selected(request('status') === $status)>{{ $status }}</option>
                        @endforeach
                    </select>
                </div>
                <button class="btn">Cari</button>
            </form>
        </div>

        <div class="request-list">
            <div class="request-row request-columns hidden bg-slate-50 text-xs font-semibold text-slate-600 lg:grid" aria-hidden="true">
                <span>Referensi</span><span>Customer dan unit</span><span>Status</span><span>Email</span><span>Drive</span><span>Aksi</span>
            </div>
            @forelse ($entries as $entry)
                @php($delivery = $entry->revisions->last()?->delivery)
                <article class="request-row request-columns" aria-label="Permintaan {{ $entry->reference }}">
                    <div class="min-w-0">
                        <a class="break-words font-semibold text-navy underline-offset-4 hover:underline" href="{{ route('admin.show', $entry) }}">{{ $entry->reference }}</a>
                        <p class="mt-1 text-xs text-slate-600">{{ $entry->created_at->format('d M Y, H:i') }} &middot; R{{ sprintf('%02d', $entry->revision) }}</p>
                    </div>
                    <div class="min-w-0">
                        <p class="break-words font-medium">{{ $entry->company }}</p>
                        <p class="mt-1 break-words text-xs text-slate-600">{{ $entry->items->pluck('unit_name')->unique()->implode(', ') }}</p>
                    </div>
                    <div><span class="request-label">Status</span><span class="badge">{{ $entry->status }}</span></div>
                    @foreach (['email_status' => 'Email', 'drive_status' => 'Drive'] as $field => $label)
                        <div>
                            <span class="request-label">{{ $label }}</span>
                            <span @class(['text-xs font-medium', 'text-emerald-800' => $delivery?->$field === 'sent', 'text-red-700' => $delivery?->$field !== 'sent' && $delivery?->error, 'text-slate-600' => $delivery?->$field !== 'sent' && ! $delivery?->error])>
                                {{ $delivery?->$field === 'sent' ? 'Selesai' : ($delivery?->error ? 'Perlu diperiksa' : 'Menunggu') }}
                            </span>
                        </div>
                    @endforeach
                    <a class="nav-link justify-self-start underline underline-offset-4" href="{{ route('admin.show', $entry) }}">Detail</a>
                </article>
            @empty
                <p class="p-8 text-center text-sm text-slate-600">Tidak ada permintaan yang ditampilkan.</p>
            @endforelse
        </div>
        @if ($entries->hasPages())
            <div class="border-t border-slate-200 p-4 sm:p-5">{{ $entries->links() }}</div>
        @endif
    </section>
</div>
@endsection
