<?php

namespace App\Services;

use App\Exceptions\EmailDeliveryException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mime\Email;

class EmailSender
{
    public function send(Email $email, GoogleService $google): ?string
    {
        if (config('sss.mail_transport') === 'smtp') {
            try {
                $sent = Mail::mailer('smtp')->getSymfonyTransport()->send($email);
                if (! $sent) {
                    throw new EmailDeliveryException('SMTP tidak memberikan hasil pengiriman.', true);
                }

                return $sent->getMessageId();
            } catch (EmailDeliveryException $e) {
                throw $e;
            } catch (\Throwable $e) {
                // Do not persist transport exception details: they may include credentials.
                $knownRejected = preg_match('/authenticat|535|534|connection could not be established/i', $e->getMessage());
                throw new EmailDeliveryException($knownRejected
                    ? 'SMTP gagal terhubung atau autentikasi ditolak. Periksa pengaturan Gmail dan App Password pengirim.'
                    : 'Hasil pengiriman SMTP tidak pasti. Periksa Sent Gmail sebelum mencoba ulang.', ! $knownRejected);
            }
        }
        if (config('sss.mail_transport') !== 'google') {
            throw new EmailDeliveryException('SSS_MAIL_TRANSPORT harus smtp atau google.');
        }
        $token = $google->token('mail');
        try {
            $response = Http::withToken($token)->timeout(90)->post('https://gmail.googleapis.com/gmail/v1/users/me/messages/send', [
                'raw' => rtrim(strtr(base64_encode($email->toString()), '+/', '-_'), '='),
            ]);
        } catch (\Throwable $e) {
            throw new EmailDeliveryException('Koneksi terputus saat mengirim email. Periksa Sent Gmail sebelum mencoba ulang.', true);
        }
        if (! $response->successful()) {
            throw new EmailDeliveryException('Gmail menolak pengiriman (HTTP '.$response->status().'). Periksa koneksi akun atau kuota.', $response->serverError());
        }

        return $response->json('id');
    }
}
