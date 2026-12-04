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

    public function test_status_changes_do_not_create_revisions_or_delivery_jobs(): void
    {
        $entry = $this->entry();
        Bus::fake();
        $this->actingAs(User::factory()->create());
        foreach (['Diproses', 'Selesai'] as $status) {
            $this->patch(route('admin.status', $entry), compact('status'))->assertRedirect();
            $this->assertSame($status, $entry->fresh()->status);
        }
        $this->patch(route('admin.status', $entry), ['status' => 'Invalid'])->assertSessionHasErrors('status');
        $this->assertSame('Selesai', $entry->fresh()->status);
        $this->assertSame(1, $entry->revisions()->count());
        Bus::assertNothingDispatched();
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
