<?php

namespace Tests\Feature;

use App\Models\GoogleConnection;
use App\Services\GoogleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class GoogleServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_folder_and_file_ids_are_reused_after_upload_timeout(): void
    {
        Storage::fake('local');
        Storage::put('sample.xlsx', 'xlsx-bytes');
        GoogleConnection::create(['purpose' => 'drive', 'email' => config('sss.drive_email'), 'refresh_token' => 'secret']);
        $uploaded = false;
        $folderCreated = false;
        $first = true;
        Http::fake(function ($request) use (&$uploaded, &$folderCreated, &$first) {
            $url = $request->url();
            if (str_contains($url, 'oauth2.googleapis.com')) {
                return Http::response(['access_token' => 'token']);
            }
            if (str_contains($url, 'generateIds')) {
                return Http::response(['ids' => ['folder-stable']]);
            }
            if (str_contains($url, '/files/folder-stable')) {
                return Http::response($folderCreated ? ['id' => 'folder-stable'] : [], $folderCreated ? 200 : 404);
            }
            if ($url === 'https://www.googleapis.com/drive/v3/files' && $request->method() === 'POST') {
                $folderCreated = true;

                return Http::response(['id' => 'folder-stable']);
            }
            if (str_contains($url, '/upload/')) {
                $uploaded = true;
                if ($first) {
                    $first = false;
                    throw new \Illuminate\Http\Client\ConnectionException('Simulated response lost');
                }
                $this->assertSame('PATCH', $request->method());

                return Http::response(['id' => 'file-stable']);
            }
            if (str_contains($url, '/files/file-stable')) {
                return Http::response($uploaded ? ['id' => 'file-stable'] : [], $uploaded ? 200 : 404);
            }
            throw new \RuntimeException('Unexpected Google request');
        });
        $service = app(GoogleService::class);
        try {
            $service->upload(Storage::path('sample.xlsx'), 'test.xlsx', 'file-stable');
            $this->fail('Expected timeout');
        } catch (\Illuminate\Http\Client\ConnectionException $e) {
        }
        $this->assertSame('folder-stable', GoogleConnection::find('drive')->folder_id);
        $this->assertSame('file-stable', $service->upload(Storage::path('sample.xlsx'), 'test.xlsx', 'file-stable'));
        Http::assertSentCount(9);
    }

    public function test_oauth_callback_rejects_wrong_state(): void
    {
        $admin = \App\Models\User::factory()->create();
        $this->actingAs($admin)->withSession(['google_state' => 'expected', 'google_purpose' => 'drive'])->get('/admin/google/callback?state=wrong&code=fake')->assertForbidden();
    }
}
