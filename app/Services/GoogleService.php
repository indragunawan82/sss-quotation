<?php

namespace App\Services;

use App\Models\GoogleConnection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class GoogleService
{
    public function token(string $purpose): string
    {
        $connection = GoogleConnection::find($purpose);
        if (! $connection) {
            throw new RuntimeException('Hubungkan akun Google '.$purpose.' melalui dashboard admin.');
        }
        $response = Http::asForm()->timeout(30)->post('https://oauth2.googleapis.com/token', [
            'client_id' => config('sss.google_client_id'), 'client_secret' => config('sss.google_client_secret'),
            'refresh_token' => $connection->refresh_token, 'grant_type' => 'refresh_token',
        ]);
        if (! $response->successful()) {
            throw new RuntimeException('Otorisasi Google '.$purpose.' gagal. Hubungkan kembali akun.');
        }

        return $response->json('access_token');
    }

    public function upload(string $path, string $name, ?string $fileId): string
    {
        $token = $this->token('drive');
        $connection = Cache::lock('sss-drive-folder', 120)->block(10, function () use ($token) {
            $connection = GoogleConnection::findOrFail('drive');
            if (! $connection->folder_id) {
                $id = Http::withToken($token)->get('https://www.googleapis.com/drive/v3/files/generateIds', ['count' => 1, 'space' => 'drive'])->throw()->json('ids.0');
                $connection->update(['folder_id' => $id]);
            }
            $folder = Http::withToken($token)->get('https://www.googleapis.com/drive/v3/files/'.$connection->folder_id, ['fields' => 'id,trashed']);
            if ($folder->status() === 404) {
                Http::withToken($token)->post('https://www.googleapis.com/drive/v3/files', ['id' => $connection->folder_id, 'name' => 'Penawaran', 'mimeType' => 'application/vnd.google-apps.folder'])->throw();
            } else {
                $folder->throw();
                if ($folder->json('trashed')) {
                    throw new RuntimeException('Folder Penawaran berada di Trash Drive. Pulihkan folder sebelum mencoba lagi.');
                }
            }

            return $connection;
        });
        // Reserve a stable file ID before upload: retry updates this ID, even after a network timeout.
        if (! $fileId) {
            throw new RuntimeException('Drive file ID belum dialokasikan.');
        }
        $exists = Http::withToken($token)->get('https://www.googleapis.com/drive/v3/files/'.$fileId);
        if (! $exists->successful() && $exists->status() !== 404) {
            $exists->throw();
        }
        $metadata = ['name' => $name];
        if ($exists->status() === 404) {
            $metadata += ['id' => $fileId, 'parents' => [$connection->folder_id]];
        }
        $boundary = 'sss_'.bin2hex(random_bytes(12));
        $body = '--'.$boundary."\r\nContent-Type: application/json; charset=UTF-8\r\n\r\n".json_encode($metadata)."\r\n--".$boundary."\r\nContent-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet\r\n\r\n".file_get_contents($path)."\r\n--".$boundary.'--';
        $url = 'https://www.googleapis.com/upload/drive/v3/files'.($exists->successful() ? '/'.$fileId : '').'?uploadType=multipart';
        Http::withToken($token)->timeout(90)->withBody($body, 'multipart/related; boundary='.$boundary)->send($exists->successful() ? 'PATCH' : 'POST', $url)->throw();

        return $fileId;
    }

    public function reserveFileId(): string
    {
        return Http::withToken($this->token('drive'))->get('https://www.googleapis.com/drive/v3/files/generateIds', ['count' => 1, 'space' => 'drive'])->throw()->json('ids.0');
    }

    public function download(string $fileId): string
    {
        return Http::withToken($this->token('drive'))->timeout(45)
            ->get('https://www.googleapis.com/drive/v3/files/'.rawurlencode($fileId), ['alt' => 'media'])
            ->throw()->body();
    }

    public function replaceWorkbook(string $fileId, string $contents): void
    {
        Http::withToken($this->token('drive'))->timeout(45)
            ->withBody($contents, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')
            ->patch('https://www.googleapis.com/upload/drive/v3/files/'.rawurlencode($fileId).'?uploadType=media')
            ->throw();
    }
}
