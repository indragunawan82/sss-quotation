<?php

namespace Tests\Feature;

use App\Exceptions\EmailDeliveryException;
use App\Services\EmailSender;
use App\Services\GoogleService;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mime\Email;
use Tests\TestCase;

class EmailSenderTest extends TestCase
{
    public function test_smtp_sends_mime_message_without_google_authorization(): void
    {
        config(['sss.recipients' => ['servicecrane.sss@gmail.com', 'parts@example.com']]);
        config(['sss.mail_transport' => 'smtp', 'mail.mailers.smtp.transport' => 'array']);
        Http::fake();
        $google = $this->mock(GoogleService::class);
        $google->shouldNotReceive('token');
        $email = (new Email)->from(config('sss.sender'))->to(...config('sss.recipients'))->subject('SMTP test')->html('<p>Request</p>')->attach('image-bytes', 'part.jpg', 'image/jpeg');
        $id = app(EmailSender::class)->send($email, $google);
        $this->assertNotEmpty($id);
        $this->assertCount(1, Mail::mailer('smtp')->getSymfonyTransport()->messages());
        $sent = Mail::mailer('smtp')->getSymfonyTransport()->messages()->first();
        $this->assertSame('servicecrane.sss@gmail.com', $sent->getOriginalMessage()->getTo()[0]->getAddress());
        $this->assertSame('parts@example.com', $sent->getOriginalMessage()->getTo()[1]->getAddress());
        $this->assertCount(1, $sent->getOriginalMessage()->getAttachments());
        Http::assertNothingSent();
    }

    public function test_smtp_authentication_error_is_retriable_and_does_not_expose_transport_details(): void
    {
        config(['sss.mail_transport' => 'smtp']);
        $transport = \Mockery::mock(\Symfony\Component\Mailer\Transport\TransportInterface::class);
        $transport->shouldReceive('send')->once()->andThrow(new \RuntimeException('535 Failed to authenticate secret-password'));
        $mailer = \Mockery::mock(\Illuminate\Mail\Mailer::class);
        $mailer->shouldReceive('getSymfonyTransport')->andReturn($transport);
        Mail::shouldReceive('mailer')->with('smtp')->andReturn($mailer);
        try {
            app(EmailSender::class)->send((new Email)->from('a@example.com')->to('b@example.com')->text('test'), app(GoogleService::class));
            $this->fail('Expected authentication failure');
        } catch (EmailDeliveryException $e) {
            $this->assertFalse($e->uncertain);
            $this->assertStringNotContainsString('secret-password', $e->getMessage());
        }
    }
}
