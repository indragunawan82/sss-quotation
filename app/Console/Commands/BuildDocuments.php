<?php

namespace App\Console\Commands;

use App\Models\RequestRevision;
use App\Services\DocumentService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class BuildDocuments extends Command
{
    protected $signature = 'sss:documents {revision : ID snapshot revisi}';

    protected $description = 'Buat ulang Excel, screenshot dan preview email lokal tanpa mengirim email';

    public function handle(DocumentService $service): int
    {
        $revision = RequestRevision::findOrFail($this->argument('revision'));
        $service->build($revision);
        $email = $service->email($revision);
        Storage::put($revision->directory().'/email.eml', $email->toString());
        $revision->delivery->update(['document_status' => 'ready']);
        $this->info('Dokumen dan email.eml tersimpan: '.Storage::path($revision->directory()));

        return 0;
    }
}
