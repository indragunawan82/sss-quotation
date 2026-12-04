<?php

namespace Tests\Feature;

use App\Services\DocumentService;
use App\Services\RequestService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class DocumentsTest extends TestCase
{
    use RefreshDatabase;

    public function test_real_excel_screenshot_and_mime_email_are_generated(): void
    {
        Bus::fake();
        Storage::fake('local');
        $entry = app(RequestService::class)->save(['submission_key' => (string) Str::uuid(), 'company' => '=HYPERLINK("test")', 'pic' => 'Budi', 'address' => 'Jakarta', 'request_date' => '2026-12-02', 'items' => [['unit_name' => '=1+1', 'unit_type' => 'SSS-01', 'qty' => 2, 'photo1' => UploadedFile::fake()->image('front.jpg', 400, 300), 'caption1' => 'Front View']]]);
        $revision = $entry->revisions->first();
        $service = app(DocumentService::class);
        $service->build($revision);
        Storage::assertExists($revision->directory().'/request.xlsx');
        Storage::assertExists($revision->directory().'/summary-1.jpg');
        $book = IOFactory::load(Storage::path($revision->directory().'/request.xlsx'));
        $sheet = $book->getActiveSheet();
        $this->assertSame(DataType::TYPE_STRING, $sheet->getCell('B6')->getDataType());
        $this->assertSame('=HYPERLINK("test")', $sheet->getCell('B6')->getValue());
        $this->assertSame('=1+1', $sheet->getCell('B12')->getValue());
        $this->assertSame('SSS-01', $sheet->getCell('C12')->getValue());
        $this->assertSame(2, $sheet->getCell('D12')->getValue());
        $this->assertSame('Nama Unit', $sheet->getCell('B11')->getValue());
        $this->assertCount(2, $sheet->getDrawingCollection());
        $image = getimagesize(Storage::path($revision->directory().'/summary-1.jpg'));
        $this->assertSame(1200, $image[0]);
        $email = $service->email($revision);
        $mime = $email->toString();
        $this->assertStringContainsString('multipart/mixed', $mime);
        $this->assertStringContainsString('Unit-1-Picture-1-Front-View.jpg', $mime);
        $this->assertStringContainsString('Content-ID:', $mime);
        $this->assertLessThan(24 * 1024 * 1024, strlen($mime));

        // Archived snapshots retain the original part-based document format.
        $legacy = $revision->snapshot;
        unset($legacy['schema_version']);
        $legacy['items'][0]['part_id'] = 'OLD-001';
        $legacy['items'][0]['part_name'] = 'Legacy Seal Kit';
        $revision->snapshot = $legacy;
        $service->build($revision);
        $legacyBook = IOFactory::load(Storage::path($revision->directory().'/request.xlsx'));
        $this->assertSame('Part ID', $legacyBook->getActiveSheet()->getCell('B13')->getValue());
        $this->assertSame('OLD-001', $legacyBook->getActiveSheet()->getCell('B14')->getValue());
        $this->assertStringContainsString('Legacy Seal Kit', $service->email($revision)->getHtmlBody());
    }
}
