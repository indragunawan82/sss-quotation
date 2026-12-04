<?php

namespace App\Jobs;

use App\Exceptions\EmailDeliveryException;
use App\Models\RequestRevision;
use App\Services\DocumentService;
use App\Services\EmailSender;
use App\Services\GoogleService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class DeliverRequest implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $tries = 5;

    public $timeout = 600;

    public function __construct(public int $revisionId) {}

    public function backoff(): array
    {
        return [30, 120, 300, 900];
    }

    public function middleware(): array
    {
        $revision = RequestRevision::findOrFail($this->revisionId);

        return [(new WithoutOverlapping('request-'.$revision->part_request_id))->shared()->releaseAfter(30)->expireAfter(650)];
    }

    public function handle(DocumentService $documents, GoogleService $google): void
    {
        $revision = RequestRevision::with('request', 'delivery')->findOrFail($this->revisionId);
        $delivery = $revision->delivery;
        $blocked = $revision->request->revisions()->where('number', '<', $revision->number)->whereHas('delivery', fn ($q) => $q->where('drive_status', '!=', 'sent'))->exists();
        if ($blocked) {
            $this->release(120);

            return;
        }
        try {
            if ($delivery->document_status !== 'ready') {
                $documents->build($revision);
                $delivery->update(['document_status' => 'ready', 'error' => null]);
            }
            if (in_array($delivery->email_status, ['sending', 'uncertain'])) {
                throw new RuntimeException('Hasil pengiriman email tidak pasti. Periksa folder Sent Gmail dan tentukan tindakan di dashboard.');
            }
            if ($delivery->email_status !== 'sent') {
                $email = $documents->email($revision);
                if (strlen($email->toString()) > 24 * 1024 * 1024) {
                    throw new RuntimeException('Ukuran email melebihi batas aman 24 MB.');
                }
                $delivery->update(['email_status' => 'sending', 'error' => null]);
                try {
                    $messageId = app(EmailSender::class)->send($email, $google);
                } catch (EmailDeliveryException $e) {
                    $delivery->update(['email_status' => $e->uncertain ? 'uncertain' : 'failed']);
                    throw $e;
                } catch (\Throwable $e) {
                    $delivery->update(['email_status' => 'failed']);
                    throw $e;
                }
                $delivery->update(['email_status' => 'sent', 'message_id' => $messageId]);
            }
            if ($delivery->drive_status !== 'sent') {
                $request = $revision->request->fresh();
                if (! $request->drive_file_id) {
                    $request->update(['drive_file_id' => $google->reserveFileId()]);
                }
                $name = str_replace('/', '-', $request->reference).' - '.preg_replace('/[^\pL\pN ._-]/u', '_', $revision->snapshot['company']).'.xlsx';
                if ($request->quote_price_hash) {
                    app(\App\Services\ProcurementWorkbook::class)->sync($request, $google, archiving: $revision);
                } else {
                    $google->upload(Storage::path($revision->directory().'/request.xlsx'), $name, $request->drive_file_id);
                }
                $delivery->update(['drive_status' => 'sent', 'error' => null]);
                if ($request->status === 'Diproses' && ! $request->quote_price_hash) {
                    StartProcurement::dispatch($request->id)->onConnection('database');
                }
            }
        } catch (\Throwable $e) {
            $delivery->update(['error' => mb_substr($e->getMessage(), 0, 1500)]);
            throw $e;
        }
    }
}
