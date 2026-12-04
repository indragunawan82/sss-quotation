<?php

namespace Tests\Feature;

use App\Jobs\DeliverRequest;
use App\Models\User;
use App\Services\RequestService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class WorkflowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Bus::fake();
        Storage::fake('local');
    }

    private function entry(string $company = 'PT Workflow')
    {
        return app(RequestService::class)->save([
            'submission_key' => (string) Str::uuid(), 'company' => $company,
            'pic' => 'QA', 'address' => 'Jakarta', 'request_date' => '2026-12-04',
            'items' => [['unit_name' => 'Crane', 'unit_type' => 'QA-001', 'qty' => 2,
                'photo1' => UploadedFile::fake()->image('front.jpg'), 'caption1' => 'Front View']],
        ]);
    }

    public function test_processing_queues_preparation_without_creating_a_revision(): void
    {
        $entry = $this->entry();
        Bus::fake();
        $this->actingAs(User::factory()->create());
        foreach (['Diproses', 'Selesai'] as $status) {
            $this->patch(route('admin.status', $entry), compact('status'))->assertRedirect();
            $this->assertSame($status, $entry->fresh()->status);
        }
        $this->patch(route('admin.status', $entry), ['status' => 'Invalid'])->assertSessionHasErrors('status');
        $this->patch(route('admin.status', $entry), ['status' => 'Baru'])->assertSessionHasErrors('status');
        $this->assertSame('Selesai', $entry->fresh()->status);
        $this->assertSame(1, $entry->revisions()->count());
        Bus::assertNotDispatched(DeliverRequest::class);
        Bus::assertDispatchedTimes(\App\Jobs\StartProcurement::class, 1);
        $item = $entry->items()->firstOrFail();
        $this->assertSame($item->unit_name, $item->procurement_name);
        $this->assertSame($item->unit_type, $item->procurement_type);
        $this->assertSame($item->qty, $item->procurement_qty);
    }

    public function test_admin_search_and_status_filter_work_together(): void
    {
        $selected = $this->entry('PT Workflow Selected');
        $selected->update(['status' => 'Selesai']);
        $this->entry('PT Workflow Pending');
        $this->entry('PT Other');
        $this->actingAs(User::factory()->create())
            ->get(route('admin.index', ['q' => 'Workflow', 'status' => 'Selesai']))
            ->assertOk()->assertSee('PT Workflow Selected')
            ->assertDontSee('PT Workflow Pending')->assertDontSee('PT Other');
        $this->get(route('admin.index', ['q' => $selected->reference]))
            ->assertOk()->assertSee('PT Workflow Selected')->assertDontSee('PT Other');
    }

    public function test_procurement_saves_vendor_and_adjustments_without_changing_the_customer_request(): void
    {
        $entry = $this->entry();
        $entry->update(['status' => 'Diproses']);
        $item = $entry->items()->firstOrFail();
        $this->actingAs(User::factory()->create());
        $this->put(route('admin.procurement.save', $entry), [
            'expected_revision' => 0,
            'vendor_name' => 'Vendor QA',
            'vendor_email' => 'vendor@example.com',
            'items' => [$item->id => [
                'procurement_name' => 'Seal Kit',
                'procurement_type' => 'C1-RFQ',
                'procurement_qty' => 3,
                'customer_unit_price' => '850000.00',
            ]],
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('vendor@example.com', $entry->fresh()->vendor_email);
        $this->assertSame('Crane', $item->fresh()->unit_name);
        $this->assertSame('QA-001', $item->fresh()->unit_type);
        $this->assertSame(2, $item->fresh()->qty);
        $this->assertSame('Seal Kit', $item->fresh()->procurement_name);
        $this->assertSame('C1-RFQ', $item->fresh()->procurement_type);
        $this->assertSame(3, $item->fresh()->procurement_qty);
        $this->get(route('admin.show', $entry))->assertOk()->assertSee('Persiapan Pengadaan')->assertSee('Vendor QA');
    }

    public function test_procurement_workbook_imports_prices_and_protects_unsynced_changes(): void
    {
        $entry = $this->entry();
        $entry->update(['status' => 'Diproses', 'drive_file_id' => 'drive-qa']);
        $item = $entry->items()->firstOrFail();
        $item->update(['procurement_name' => 'Seal Kit', 'procurement_type' => 'C1-RFQ', 'procurement_qty' => 3, 'customer_unit_price' => 125]);
        $revision = $entry->revisions()->firstOrFail();
        $revision->delivery->update(['drive_status' => 'sent']);
        Storage::makeDirectory($revision->directory());
        $base = new \PhpOffice\PhpSpreadsheet\Spreadsheet;
        $base->getActiveSheet()->setTitle('Required Part List');
        $path = Storage::path($revision->directory().'/request.xlsx');
        (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($base))->save($path);
        $remote = file_get_contents($path);
        $google = $this->mock(\App\Services\GoogleService::class);
        $google->shouldReceive('download')->with('drive-qa')->andReturnUsing(function () use (&$remote) {
            return $remote;
        });
        $google->shouldReceive('replaceWorkbook')->once()->andReturnUsing(function ($id, $contents) use (&$remote) {
            $remote = $contents;
        });
        $service = app(\App\Services\ProcurementWorkbook::class);
        $service->sync($entry, $google);

        Storage::put('remote.xlsx', $remote);
        $book = \PhpOffice\PhpSpreadsheet\IOFactory::load(Storage::path('remote.xlsx'));
        $this->assertSame(['Rincian Harga Part', 'Required Part List', 'Penawaran IDR'], $book->getSheetNames());
        $quote = $book->getSheetByName('Penawaran IDR');
        $this->assertSame('Seal Kit', $quote->getCell('B6')->getValue());
        $this->assertSame('C1-RFQ', $quote->getCell('F6')->getValue());
        $this->assertEquals(375, $quote->getCell('E30')->getCalculatedValue());
        $book->getSheetByName('Rincian Harga Part')->setCellValue('D6', 245.5);
        (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($book))->save(Storage::path('remote.xlsx'));
        $remote = Storage::get('remote.xlsx');
        try {
            $service->sync($entry->fresh(), $google);
            $this->fail('Publishing would overwrite a price edited in Drive.');
        } catch (\Illuminate\Validation\ValidationException $e) {
            $this->assertStringContainsString('Impor harga', $e->getMessage());
        }
        $service->sync($entry->fresh(), $google, true);
        $this->assertEquals(245.5, $item->fresh()->customer_unit_price);
    }

    public function test_rfq_is_printable_and_customer_status_email_is_sent_once(): void
    {
        $entry = $this->entry();
        $entry->update([
            'status' => 'Diproses', 'vendor_name' => 'Vendor QA',
            'vendor_email' => 'vendor@example.com', 'customer_email' => 'customer@example.com',
        ]);
        $pdf = app(\App\Services\VendorDraft::class)->pdf($entry);
        $this->assertStringStartsWith('%PDF-', $pdf);
        $this->assertGreaterThan(1000, strlen($pdf));

        $sender = $this->mock(\App\Services\EmailSender::class);
        $sender->shouldReceive('send')->once()->withArgs(fn ($email, $google) =>
            $email->getTo()[0]->getAddress() === 'customer@example.com' &&
            str_contains($email->getHtmlBody(), 'sedang kami proses')
        )->andReturn('message-qa');
        $workbook = $this->mock(\App\Services\ProcurementWorkbook::class);
        $workbook->shouldReceive('sync')->twice();
        $job = new \App\Jobs\StartProcurement($entry->id);
        $google = app(\App\Services\GoogleService::class);
        $job->handle($workbook, $sender, $google);
        $job->handle($workbook, $sender, $google);
        $this->assertSame('sent', $entry->fresh()->processing_mail_status);
    }

    public function test_vendor_draft_attaches_pdf_and_updates_the_same_gmail_draft(): void
    {
        $entry = $this->entry();
        $entry->update([
            'status' => 'Diproses', 'vendor_name' => 'Vendor QA', 'vendor_email' => 'vendor@example.com',
        ]);
        config(['sss.draft_email' => 'drafts@example.com']);
        \App\Models\GoogleConnection::create([
            'purpose' => 'draft', 'email' => 'drafts@example.com', 'refresh_token' => 'fake-token',
        ]);
        $google = $this->mock(\App\Services\GoogleService::class);
        $google->shouldReceive('token')->with('draft')->twice()->andReturn('fake-access');
        $http = \Illuminate\Support\Facades\Http::class;
        $url = 'https://gmail.googleapis.com/gmail/v1/users/me/drafts';
        $http::preventStrayRequests();
        $http::fake([$url => $http::response(['id' => 'draft-qa']), $url.'/draft-qa' => $http::response(['id' => 'draft-qa'])]);
        $service = app(\App\Services\VendorDraft::class);
        $service->save($entry, $google);
        $entry->update(['vendor_email' => 'vendor-updated@example.com']);
        $service->save($entry, $google);

        $this->assertSame('draft-qa', $entry->fresh()->vendor_draft_id);
        $http::assertSent(fn ($request) => $request->method() === 'POST' && $request->url() === $url &&
            str_contains(base64_decode(strtr($request['message']['raw'], '-_', '+/')), 'application/pdf'));
        $http::assertSent(fn ($request) => $request->method() === 'PUT' && $request->url() === $url.'/draft-qa' &&
            str_contains(base64_decode(strtr($request['message']['raw'], '-_', '+/')), 'To: vendor-updated@example.com'));
        $http::assertSentCount(2);
    }

    public function test_uncertain_email_requires_explicit_resolution_before_retry(): void
    {
        $revision = $this->entry()->revisions->first();
        $revision->delivery->update(['email_status' => 'uncertain']);
        Bus::fake();
        $this->actingAs(User::factory()->create())
            ->post(route('admin.retry', $revision))->assertSessionHasErrors('resolution');
        $this->assertSame('uncertain', $revision->delivery->fresh()->email_status);
        Bus::assertNothingDispatched();
        $this->post(route('admin.retry', $revision), ['resolution' => 'sent'])->assertRedirect();
        $this->assertSame('sent', $revision->delivery->fresh()->email_status);
        Bus::assertDispatched(DeliverRequest::class, fn ($job) => $job->revisionId === $revision->id);
    }

    public function test_admin_can_authorize_resending_an_uncertain_email(): void
    {
        $revision = $this->entry()->revisions->first();
        $revision->delivery->update(['email_status' => 'sending', 'error' => 'Timeout']);
        Bus::fake();
        $this->actingAs(User::factory()->create())
            ->post(route('admin.retry', $revision), ['resolution' => 'resend'])->assertRedirect();
        $this->assertSame('pending', $revision->delivery->fresh()->email_status);
        $this->assertNull($revision->delivery->fresh()->error);
        Bus::assertDispatched(DeliverRequest::class, fn ($job) => $job->revisionId === $revision->id);
    }

    public function test_cleanup_preserves_snapshot_photos_and_recent_orphans(): void
    {
        $photo = $this->entry()->items->first()->photos->first();
        $oldOrphan = 'private/requests/orphan/originals/old.jpg';
        $recentOrphan = 'private/requests/orphan/thumbnails/recent.jpg';
        Storage::put($oldOrphan, 'old');
        Storage::put($recentOrphan, 'recent');
        foreach ([$oldOrphan, $photo->path, $photo->thumbnail] as $path) {
            touch(Storage::path($path), time() - 90000);
        }
        $this->artisan('sss:cleanup')->assertSuccessful();
        Storage::assertMissing($oldOrphan);
        Storage::assertExists([$recentOrphan, $photo->path, $photo->thumbnail]);
    }

    public function test_sqlite_backup_restores_database_and_original_photo_bytes(): void
    {
        $entry = $this->entry();
        $photo = $entry->items->first()->photos->first();
        $original = Storage::get($photo->path);
        $this->artisan('sss:backup')->assertSuccessful();
        $archives = array_values(array_filter(Storage::allFiles('backups'), fn ($path) => str_ends_with($path, '.zip')));
        $this->assertCount(1, $archives);
        $zip = new \ZipArchive;
        $this->assertTrue($zip->open(Storage::path($archives[0])));
        try {
            $this->assertSame($original, $zip->getFromName($photo->path));
            $dump = $zip->getFromIndex(0);
            $this->assertIsString($dump);
            Storage::put('restore/database.sqlite', $dump);
            $pdo = new \PDO('sqlite:'.Storage::path('restore/database.sqlite'));
            $this->assertSame($entry->reference, $pdo->query('SELECT reference FROM part_requests')->fetchColumn());
            $this->assertSame(1, (int) $pdo->query('SELECT count(*) FROM request_revisions')->fetchColumn());
            $pdo = null;
        } finally {
            $zip->close();
        }
    }
}
