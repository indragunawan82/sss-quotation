<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Process\Process;
use ZipArchive;

class Backup extends Command
{
    protected $signature = 'sss:backup';

    protected $description = 'Backup database dan berkas privat ke storage/app/backups';

    public function handle(): int
    {
        Storage::makeDirectory('backups');
        $dir = Storage::path('backups');
        $stamp = now()->format('Ymd-His');
        $connection = config('database.default');
        $config = config('database.connections.'.$connection);
        $dump = $dir.'/database-'.$stamp.($connection === 'sqlite' ? '.sqlite' : '.sql');
        if ($connection === 'sqlite') {
            // VACUUM INTO provides a consistent SQLite snapshot, including WAL data.
            \Illuminate\Support\Facades\DB::statement('VACUUM INTO '.\Illuminate\Support\Facades\DB::getPdo()->quote($dump));
        } elseif ($connection === 'mysql') {
            $process = new Process(['mysqldump', '--single-transaction', '--no-tablespaces', '--host='.$config['host'], '--port='.$config['port'], '--user='.$config['username'], $config['database']], base_path(), ['MYSQL_PWD' => $config['password']]);
            $process->setTimeout(300);
            $stream = fopen($dump, 'wb');
            try {
                $process->mustRun(function ($type, $buffer) use ($stream) {
                    if ($type === Process::OUT) {
                        fwrite($stream, $buffer);
                    }
                });
            } finally {
                fclose($stream);
            }
        } else {
            $this->error('Database tidak didukung.');

            return 1;
        }
        $archive = $dir.'/sss-'.$stamp.'.zip';
        $zip = new ZipArchive;
        if ($zip->open($archive, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException('Tidak dapat membuat arsip backup.');
        }
        try {
            $zip->addFile($dump, basename($dump));
            foreach (Storage::allFiles('private/requests') as $file) {
                $zip->addFile(Storage::path($file), $file);
            }
        } finally {
            $zip->close();
        }
        unlink($dump);
        $this->info('Backup tersimpan: '.$archive);

        return 0;
    }
}
