<?php

namespace App\Services;

use App\Models\GoogleConnection;
use App\Models\PartRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Mime\Email;
use Symfony\Component\Process\Process;

class VendorDraft
{
    public function pdf(PartRequest $entry): string
    {
        $entry->loadMissing('items.photos');
        $logo = 'data:image/png;base64,'.base64_encode(file_get_contents(public_path('brand/logo.png')));
        $path = 'private/requests/'.$entry->uuid.'/rfq-'.bin2hex(random_bytes(8));
        try {
            Storage::put($path.'.html', view('documents.vendor-rfq', compact('entry', 'logo'))->render());
            $process = new Process([config('sss.node_binary'), base_path('scripts/render-summary.mjs'),
                Storage::path($path.'.html'), Storage::path($path.'.pdf')]);
            $process->setTimeout(45)->mustRun();

            return Storage::get($path.'.pdf');
        } finally {
            Storage::delete([$path.'.html', $path.'.pdf']);
        }
    }

    public function save(PartRequest $entry, GoogleService $google): void
    {
        $account = config('sss.draft_email');
        if (! $account || ! GoogleConnection::where('purpose', 'draft')->where('email', $account)->exists()) {
            throw ValidationException::withMessages(['procurement' => 'Hubungkan akun Gmail penyimpan draft dari dashboard.']);
        }
        if ($entry->vendor_draft_id === 'pending') {
            throw ValidationException::withMessages(['procurement' => 'Hasil pembuatan draft sebelumnya belum pasti. Periksa folder Drafts Gmail.']);
        }

        $email = (new Email)->from($account)->to($entry->vendor_email)
            ->subject('Permintaan Penawaran Harga | '.$entry->reference)
            ->text('Yth. Tim Penjualan '.$entry->vendor_name.",\n\nMohon penawaran harga, ketersediaan, estimasi pengiriman, dan masa berlaku sesuai dokumen terlampir.\n\nHormat kami,\nTim Pengadaan Sumber Sukma Sejahtera")
            ->html(view('emails.procurement', ['entry' => $entry, 'vendor' => true])->render())
            ->attach($this->pdf($entry), 'Permintaan-Penawaran-Harga.pdf', 'application/pdf');
        $raw = rtrim(strtr(base64_encode($email->toString()), '+/', '-_'), '=');
        $client = Http::withToken($google->token('draft'))->timeout(30);
        $url = 'https://gmail.googleapis.com/gmail/v1/users/me/drafts';
        $payload = ['message' => ['raw' => $raw]];

        if ($entry->vendor_draft_id) {
            $client->put($url.'/'.rawurlencode($entry->vendor_draft_id), $payload)->throw();

            return;
        }

        $entry->update(['vendor_draft_id' => 'pending']);
        $response = $client->post($url, $payload);
        if ($response->clientError() && $response->status() !== 408) {
            $entry->update(['vendor_draft_id' => null]);
        }
        $id = $response->throw()->json('id');
        if (! is_string($id) || $id === '') {
            throw new \RuntimeException('Gmail tidak mengembalikan ID draft.');
        }
        $entry->update(['vendor_draft_id' => $id]);
    }
}
