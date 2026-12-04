<?php

namespace App\Console\Commands;

use App\Models\PartRequest;
use App\Models\User;
use App\Services\DocumentService;
use App\Services\RequestService;
use Illuminate\Console\Command;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class DemoSetup extends Command
{
    protected $signature = 'sss:demo';

    protected $description = 'Buat akun dan data contoh lokal; tidak mengirim email atau upload Drive';

    public function handle(RequestService $requests, DocumentService $documents): int
    {
        if (! app()->environment('local')) {
            $this->error('Hanya tersedia di environment local.');

            return 1;
        }
        if (! User::where('email', 'admin@sss.local')->exists()) {
            $password = Str::random(20);
            User::create(['name' => 'Admin SSS', 'email' => 'admin@sss.local', 'password' => Hash::make($password)]);
            Storage::put('private/local-admin.txt', "Preview lokal SSS\nEmail: admin@sss.local\nPassword: ".$password."\n");
            $this->info('Kredensial tersimpan di storage/app/private/local-admin.txt');
        }
        if (! PartRequest::exists()) {
            Bus::fake();
            Storage::makeDirectory('private/demo');
            $path = Storage::path('private/demo/part.jpg');
            $img = imagecreatetruecolor(640, 480);
            $bg = imagecolorallocate($img, 240, 243, 247);
            imagefill($img, 0, 0, $bg);
            $metal = imagecolorallocate($img, 100, 117, 141);
            $light = imagecolorallocate($img, 196, 207, 221);
            $dark = imagecolorallocate($img, 31, 51, 79);
            imagefilledellipse($img, 320, 245, 300, 300, $dark);
            imagefilledellipse($img, 320, 230, 300, 300, $metal);
            imagefilledellipse($img, 320, 230, 240, 240, $light);
            imagefilledellipse($img, 320, 230, 145, 145, $dark);
            imagefilledellipse($img, 320, 230, 112, 112, $bg);
            imagestring($img, 4, 230, 410, 'DEMO PART / ILUSTRASI', $dark);
            imagejpeg($img, $path, 85);
            imagedestroy($img);
            $entry = $requests->save(['submission_key' => (string) Str::uuid(), 'company' => 'PT Contoh Customer (Demo)', 'pic' => 'Budi Santoso', 'address' => 'Jl. Industri Raya No. 10, Jakarta Utara', 'request_date' => now()->format('Y-m-d'), 'unit_name' => 'Mobile Crane', 'unit_type' => 'Tadano / SN DEMO-001', 'items' => [['unit_name' => 'Mobile Crane', 'unit_type' => 'Tadano / SN DEMO-001', 'qty' => 2, 'photo1' => new UploadedFile($path, 'part.jpg', 'image/jpeg', null, true), 'caption1' => 'Front View']]]);
            $revision = $entry->revisions->first();
            $documents->build($revision);
            Storage::put($revision->directory().'/email.eml', $documents->email($revision)->toString());
            $revision->delivery->update(['document_status' => 'ready']);
            $this->info('Data contoh dan dokumen berhasil dibuat. Tidak ada email terkirim.');
        }

        return 0;
    }
}
