<?php

namespace Tests\Feature;

use App\Jobs\DeliverRequest;
use App\Models\GoogleConnection;
use App\Models\PartRequest;
use App\Models\User;
use App\Services\DocumentService;
use App\Services\GoogleService;
use App\Services\RequestService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class PartRequestTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Bus::fake();
        Storage::fake('local');
    }

    private function payload(array $overrides = []): array
    {
        return array_replace(['submission_key' => (string) Str::uuid(), 'company' => 'PT Contoh', 'pic' => 'Budi', 'address' => 'Jakarta', 'request_date' => '2026-12-02', 'items' => [['unit_name' => 'Crane', 'unit_type' => 'SSS-01', 'qty' => 2, 'photo1' => UploadedFile::fake()->image('front.jpg', 400, 300), 'caption1' => 'Front View']]], $overrides);
    }

    public function test_home_and_form_render_and_admin_is_private(): void
    {
        $this->get('/')->assertOk()->assertSee('Permintaan Spare Part');
        $this->get('/permintaan/baru')->assertOk()->assertSee('Buat permintaan part');
        $this->get('/admin')->assertRedirect('/login');
    }

    public function test_submit_stores_original_and_snapshot_and_queues_delivery(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 2));
        $response = $this->post('/permintaan', $this->payload());
        $entry = PartRequest::firstOrFail();
        $response->assertRedirect(route('requests.success', $entry->uuid));
        $this->assertSame('001/SSS-SRV/XII/2026', $entry->reference);
        $this->assertCount(1, $entry->items);
        $this->assertCount(1, $entry->revisions);
        Storage::assertExists($entry->items->first()->photos->first()->path);
        $this->assertSame('Crane', $entry->revisions->first()->snapshot['items'][0]['unit_name']);
        $this->assertSame('2026-12-02', $entry->revisions->first()->snapshot['request_date']);
        Bus::assertDispatched(DeliverRequest::class);
        $this->get($response->headers->get('Location'))->assertOk()->assertSee($entry->reference);
    }

    public function test_repeated_submission_is_idempotent_and_monthly_sequence_resets(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 2));
        $data = $this->payload();
        $this->post('/permintaan', $data)->assertRedirect();
        $this->post('/permintaan', $data)->assertRedirect();
        $this->assertDatabaseCount('part_requests', 1);
        $this->post('/permintaan', $this->payload())->assertRedirect();
        $this->assertSame('002/SSS-SRV/XII/2026', PartRequest::latest('id')->first()->reference);
        $this->travelTo(now()->setDate(2027, 1, 1));
        $this->post('/permintaan', $this->payload())->assertRedirect();
        $this->assertSame('001/SSS-SRV/I/2027', PartRequest::latest('id')->first()->reference);
    }

    public function test_first_photo_is_required_and_failed_transaction_is_clean(): void
    {
        $data = $this->payload();
        unset($data['items'][0]['photo1']);
        $this->post('/permintaan', $data)->assertSessionHasErrors('items');
        $this->assertDatabaseCount('part_requests', 0);
    }

    public function test_multiple_units_have_independent_quantities_and_at_most_two_photos(): void
    {
        $data = $this->payload();
        $data['items'][0]['qty'] = 3;
        $data['items'][0]['photo2'] = UploadedFile::fake()->image('side.jpg');
        $data['items'][0]['caption2'] = 'Side View';
        $data['items'][] = ['unit_name' => 'Forklift', 'unit_type' => 'SN-FORK', 'qty' => 5,
            'photo1' => UploadedFile::fake()->image('forklift.jpg'), 'caption1' => 'Front View'];
        $this->post('/permintaan', $data)->assertRedirect();
        $entry = PartRequest::firstOrFail();
        $this->assertCount(2, $entry->items);
        $this->assertSame('Crane', $entry->items[0]->unit_name);
        $this->assertSame(3, $entry->items[0]->qty);
        $this->assertCount(2, $entry->items[0]->photos);
        $this->assertSame('Forklift', $entry->items[1]->unit_name);
        $this->assertSame(5, $entry->items[1]->qty);
        $this->assertCount(1, $entry->items[1]->photos);
        $this->assertSame(2, $entry->revisions->first()->snapshot['schema_version']);
        $this->assertCount(2, $entry->revisions->first()->snapshot['items']);
    }

    public function test_third_photo_for_one_unit_is_rejected(): void
    {
        $data = $this->payload();
        $data['items'][0]['photo3'] = UploadedFile::fake()->image('third.jpg');
        $this->post('/permintaan', $data)->assertSessionHasErrors('items.0');
        $this->assertDatabaseCount('part_requests', 0);
    }

    public function test_bad_quantity_and_executable_disguised_as_image_are_rejected(): void
    {
        $data = $this->payload();
        $data['items'][0]['qty'] = 0;
        $data['items'][0]['photo1'] = UploadedFile::fake()->create('evil.jpg', 1, 'application/x-php');
        $this->post('/permintaan', $data)->assertSessionHasErrors(['items.0.qty', 'items.0.photo1']);
        $this->assertDatabaseCount('part_requests', 0);
    }

    public function test_newlines_in_customer_name_cannot_enter_email_subject(): void
    {
        $this->post('/permintaan', $this->payload(['company' => "PT Test\r\nBcc: attacker@example.com"]))->assertSessionHasErrors('company');
        $this->assertDatabaseCount('part_requests', 0);
    }

    public function test_total_photo_budget_rolls_back_and_removes_uncommitted_uploads(): void
    {
        $data = $this->payload();
        $data['items'][0]['photo1']->size(4096);
        $data['items'][0]['photo2'] = UploadedFile::fake()->image('back.jpg')->size(4096);
        $data['items'][0]['caption2'] = 'Back View';
        $data['items'][] = ['unit_name' => 'Forklift', 'unit_type' => 'SN-002', 'qty' => 1, 'photo1' => UploadedFile::fake()->image('front2.jpg')->size(4096), 'caption1' => 'Front View'];
        $this->post('/permintaan', $data)->assertSessionHasErrors('items');
        $this->assertDatabaseCount('part_requests', 0);
        $this->assertSame([], Storage::allFiles('private/requests'));
    }

    public function test_admin_revision_preserves_number_and_old_photo_snapshot(): void
    {
        $this->post('/permintaan', $this->payload());
        $entry = PartRequest::firstOrFail();
        $original = $entry->revisions->first()->snapshot;
        $admin = User::factory()->create();
        $this->actingAs($admin);
        $data = $this->payload(['expected_revision' => 0, 'company' => 'PT Koreksi']);
        $data['items'][0]['existing_id'] = $entry->items->first()->id;
        unset($data['items'][0]['photo1']);
        $this->put(route('admin.update', $entry), $data)->assertRedirect();
        $entry->refresh();
        $this->assertSame(1, $entry->revision);
        $this->assertSame($original['reference'], $entry->reference);
        $this->assertSame('PT Contoh', $entry->revisions->first()->snapshot['company']);
        $this->assertCount(2, $entry->revisions);
        $this->assertSame($original['items'][0]['photos'][0]['path'], $entry->items->first()->photos->first()->path);
        $this->put(route('admin.update', $entry), $data)->assertSessionHasErrors('form');
        $this->get(route('admin.index'))->assertOk();
        $this->get(route('admin.show', $entry))->assertOk();
        $this->get(route('admin.edit', $entry))->assertOk();
    }

    public function test_success_page_and_photos_cannot_be_accessed_by_other_sessions(): void
    {
        $entry = app(RequestService::class)->save($this->payload());
        $this->get(route('requests.success', $entry->uuid))->assertNotFound();
        $photo = $entry->items->first()->photos->first();
        $this->get(route('admin.photo', $photo))->assertRedirect('/login');
    }

    public function test_google_refresh_token_is_encrypted(): void
    {
        $connection = GoogleConnection::create(['purpose' => 'mail', 'email' => config('sss.sender'), 'refresh_token' => 'secret-token']);
        $this->assertSame('secret-token', $connection->refresh_token);
        $this->assertNotSame('secret-token', $connection->getRawOriginal('refresh_token'));
    }

    public function test_job_is_persisted_atomically_with_request(): void
    {
        Bus::fake()->except([DeliverRequest::class]);
        $this->post('/permintaan', $this->payload())->assertRedirect();
        $this->assertDatabaseCount('jobs', 1);
        $this->assertDatabaseCount('part_requests', 1);
    }

    public function test_delivery_sends_email_then_uploads_and_replay_does_not_send_twice(): void
    {
        $entry = app(RequestService::class)->save($this->payload());
        $revision = $entry->revisions->first();
        $documents = $this->mock(DocumentService::class);
        $documents->shouldReceive('build')->once();
        $email = (new \Symfony\Component\Mime\Email)->from(config('sss.sender'))->to(...config('sss.recipients'))->subject('test')->text('test');
        $documents->shouldReceive('email')->once()->andReturn($email);
        $google = $this->mock(GoogleService::class);
        $google->shouldReceive('token')->once()->with('mail')->andReturn('token');
        $google->shouldReceive('reserveFileId')->once()->andReturn('reserved-file');
        $google->shouldReceive('upload')->once()->andReturn('reserved-file');
        Http::fake(['gmail.googleapis.com/*' => Http::response(['id' => 'gmail-id'])]);
        $job = new DeliverRequest($revision->id);
        $job->handle($documents, $google);
        $job->handle($documents, $google);
        $this->assertSame('sent', $revision->delivery->fresh()->email_status);
        $this->assertSame('sent', $revision->delivery->fresh()->drive_status);
        $this->assertSame('reserved-file', $entry->fresh()->drive_file_id);
        Http::assertSentCount(1);
    }

    public function test_uncertain_email_is_not_automatically_resent(): void
    {
        $entry = app(RequestService::class)->save($this->payload());
        $revision = $entry->revisions->first();
        $revision->delivery->update(['document_status' => 'ready', 'email_status' => 'uncertain']);
        Http::fake();
        try {
            (new DeliverRequest($revision->id))->handle(app(DocumentService::class), app(GoogleService::class));
            $this->fail('Expected failure');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('tidak pasti', $e->getMessage());
        }
        Http::assertNothingSent();
    }
}
