<?php

namespace App\Http\Controllers;

use App\Http\Requests\StorePartRequest;
use App\Jobs\DeliverRequest;
use App\Models\GoogleConnection;
use App\Models\PartRequest;
use App\Models\RequestRevision;
use App\Services\RequestService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class AdminController extends Controller
{
    public function index(Request $request)
    {
        $query = PartRequest::query()->with('revisions.delivery', 'items')->latest();
        if ($q = $request->string('q')->toString()) {
            $query->where(fn ($b) => $b->where('reference', 'like', '%'.$q.'%')->orWhere('company', 'like', '%'.$q.'%'));
        }
        if (in_array($request->status, ['Baru', 'Diproses', 'Selesai'])) {
            $query->where('status', $request->status);
        }

        return view('admin.index', ['entries' => $query->paginate(15)->withQueryString(), 'counts' => PartRequest::selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status'), 'connections' => GoogleConnection::all()->keyBy('purpose')]);
    }

    public function show(PartRequest $entry)
    {
        return view('admin.show', ['entry' => $entry->load('items.photos', 'revisions.delivery')]);
    }

    public function edit(PartRequest $entry)
    {
        return view('requests.form', ['entry' => $entry->load('items.photos')]);
    }

    public function update(StorePartRequest $input, PartRequest $entry, RequestService $service)
    {
        $service->save($input->validated(), $entry);

        return redirect()->route('admin.show', $entry)->with('notice', 'Koreksi disimpan. Email revisi dan Excel masuk antrean pemrosesan.');
    }

    public function status(Request $request, PartRequest $entry)
    {
        $data = $request->validate(['status' => 'required|in:Baru,Diproses,Selesai']);
        \Illuminate\Support\Facades\DB::transaction(function () use ($entry, $data) {
            $current = PartRequest::lockForUpdate()->findOrFail($entry->id);
            if ($current->status !== 'Baru' && $data['status'] === 'Baru') {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'status' => 'Permintaan yang sudah diproses tidak dapat dikembalikan ke Baru.',
                ]);
            }
            if ($current->status !== $data['status']) {
                $current->update($data);
                if ($data['status'] === 'Diproses') {
                    foreach ($current->items()->get() as $item) {
                        $item->update([
                            'procurement_name' => $item->procurement_name ?? $item->unit_name,
                            'procurement_type' => $item->procurement_type ?? $item->unit_type,
                            'procurement_qty' => $item->procurement_qty ?? $item->qty,
                        ]);
                    }
                    \App\Jobs\StartProcurement::dispatch($current->id)->onConnection('database');
                }
            }
        });

        return back()->with('notice', 'Status diperbarui.');
    }

    public function retry(Request $input, RequestRevision $revision)
    {
        $delivery = $revision->delivery;
        if (in_array($delivery->email_status, ['sending', 'uncertain'])) {
            $action = $input->validate(['resolution' => 'required|in:sent,resend'])['resolution'];
            if ($action === 'sent') {
                $delivery->update(['email_status' => 'sent', 'error' => null]);
            } else {
                $delivery->update(['email_status' => 'pending', 'error' => null]);
            }
        }
        DeliverRequest::dispatch($revision->id);

        return back()->with('notice', 'Pemrosesan dimasukkan kembali ke antrean.');
    }

    public function download(RequestRevision $revision, string $file)
    {
        abort_unless($file === 'request.xlsx' || preg_match('/^summary-\d+\.jpg$/', $file), 404);
        $path = $revision->directory().'/'.$file;
        abort_unless(Storage::exists($path), 404);

        return Storage::download($path, $file === 'request.xlsx' ? str_replace('/', '-', $revision->request->reference).' - '.preg_replace('/[^\pL\pN ._-]/u', '_', $revision->snapshot['company']).'.xlsx' : $file);
    }

    public function emailPreview(RequestRevision $revision, \App\Services\DocumentService $documents)
    {
        $data = $revision->snapshot;
        $screenshots = $documents->screenshots($revision);
        $html = view('emails.request', compact('data', 'revision', 'screenshots'))->render();
        $sources = ['sss-logo' => 'data:image/png;base64,'.base64_encode(file_get_contents(public_path('brand/logo.png')))];
        foreach ($data['items'] as $i => $item) {
            foreach ($item['photos'] as $photo) {
                $sources[(($data['schema_version'] ?? 1) >= 2 ? 'Unit-' : 'Part-').($i + 1).'-Picture-'.$photo['slot']] = 'data:image/jpeg;base64,'.base64_encode(Storage::get($photo['thumbnail']));
            }
        }
        foreach ($screenshots as $i => $path) {
            $sources['summary-'.($i + 1)] = 'data:image/jpeg;base64,'.base64_encode(Storage::get($path));
        }
        foreach ($sources as $cid => $uri) {
            $html = str_replace('cid:'.$cid.'"', $uri.'"', $html);
        }

        return response($html)->header('Cache-Control', 'private, no-store')->header('Content-Security-Policy', "default-src 'none'; img-src data:; style-src 'unsafe-inline'");
    }
}
