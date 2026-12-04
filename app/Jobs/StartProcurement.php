<?php

namespace App\Jobs;

use App\Exceptions\EmailDeliveryException;
use App\Models\PartRequest;
use App\Services\EmailSender;
use App\Services\GoogleService;
use App\Services\ProcurementWorkbook;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Queue\SerializesModels;
use Symfony\Component\Mime\Email;

class StartProcurement implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $tries = 5;
    public $timeout = 180;

    public function __construct(public int $requestId) {}

    public function middleware(): array
    {
        return [(new WithoutOverlapping('request-'.$this->requestId))->shared()->releaseAfter(30)->expireAfter(650)];
    }

    public function handle(ProcurementWorkbook $workbook, EmailSender $sender, GoogleService $google): void
    {
        $entry = PartRequest::findOrFail($this->requestId);
        if ($entry->customer_email && in_array($entry->processing_mail_status, [null, 'failed'], true)) {
            $email = (new Email)->from(config('sss.sender'))->to($entry->customer_email)
                ->subject('Permintaan Sedang Diproses | '.$entry->reference)
                ->text('Yth. '.$entry->pic.",\n\nPermintaan ".$entry->reference." sedang kami proses. Kami akan menghubungi Anda setelah informasi spesifikasi dan ketersediaan tersedia.\n\nHormat kami,\nTim Layanan Sumber Sukma Sejahtera")
                ->html(view('emails.procurement', ['entry' => $entry, 'vendor' => false])->render());
            $entry->update(['processing_mail_status' => 'sending']);
            try {
                $sender->send($email, $google);
                $entry->update(['processing_mail_status' => 'sent']);
            } catch (EmailDeliveryException $e) {
                $entry->update(['processing_mail_status' => $e->uncertain ? 'uncertain' : 'failed']);
            }
        }

        if (! $entry->quote_price_hash) {
            try {
                $workbook->sync($entry, $google);
                $entry->update(['procurement_error' => null]);
            } catch (\Illuminate\Validation\ValidationException $e) {
                $entry->update(['procurement_error' => $e->validator->errors()->first()]);
            } catch (\Throwable $e) {
                $entry->update(['procurement_error' => 'Sinkronisasi Excel gagal. Periksa koneksi Drive dan coba dari panel pengadaan.']);
            }
        }

        if ($entry->processing_mail_status === 'failed' && $this->attempts() < $this->tries) {
            $this->release(120);
        }
    }
}
