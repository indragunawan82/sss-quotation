<?php

namespace App\Console\Commands;

use App\Models\RequestRevision;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class CleanupUploads extends Command
{
    protected $signature = 'sss:cleanup';

    protected $description = 'Hapus upload yatim lebih dari 24 jam tanpa menghapus foto riwayat revisi';

    public function handle(): int
    {
        $keep = [];
        RequestRevision::chunkById(100, function ($revisions) use (&$keep) {
            foreach ($revisions as $r) {
                foreach ($r->snapshot['items'] as $i) {
                    foreach ($i['photos'] as $p) {
                        $keep[$p['path']] = true;
                        $keep[$p['thumbnail']] = true;
                    }
                }
            }
        });
        $count = 0;
        foreach (Storage::allFiles('private/requests') as $file) {
            if (preg_match('~/(originals|thumbnails)/~', $file) && ! isset($keep[$file]) && Storage::lastModified($file) < time() - 86400) {
                Storage::delete($file);
                $count++;
            }
        }
        $this->info($count.' berkas yatim dibersihkan.');

        return 0;
    }
}
