<?php

namespace App\Http\Controllers;

use App\Models\GoogleConnection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class GoogleController extends Controller
{
    public function connect(string $purpose)
    {
        abort_unless(in_array($purpose, ['mail', 'drive', 'draft']), 404);
        $email = $this->account($purpose);
        if (! $email) {
            return back()->with('notice', 'Atur SSS_DRAFT_EMAIL untuk akun penyimpan draft Gmail.');
        }
        $scope = match ($purpose) {
            'mail' => 'https://www.googleapis.com/auth/gmail.send',
            'drive' => 'https://www.googleapis.com/auth/drive.file',
            'draft' => 'https://www.googleapis.com/auth/gmail.compose',
        };
        if (! config('sss.google_client_id') || ! config('sss.google_client_secret')) {
            return back()->with('notice', 'Isi GOOGLE_CLIENT_ID dan GOOGLE_CLIENT_SECRET di .env terlebih dahulu.');
        }
        $state = Str::random(48);
        session(['google_state' => $state, 'google_purpose' => $purpose]);

        return redirect()->away('https://accounts.google.com/o/oauth2/v2/auth?'.http_build_query([
            'client_id' => config('sss.google_client_id'), 'redirect_uri' => route('google.callback'), 'response_type' => 'code',
            'scope' => 'openid email '.$scope,
            'access_type' => 'offline', 'prompt' => 'consent', 'state' => $state,
            'login_hint' => $email,
        ]));
    }

    public function callback(Request $request)
    {
        $state = session()->pull('google_state');
        $purpose = session()->pull('google_purpose');
        abort_unless($state && hash_equals($state, (string) $request->state) && in_array($purpose, ['mail', 'drive', 'draft']), 403);
        if ($request->error || ! $request->code) {
            return redirect()->route('admin.index')->with('notice', 'Koneksi Google dibatalkan.');
        }
        $tokens = Http::asForm()->post('https://oauth2.googleapis.com/token', [
            'client_id' => config('sss.google_client_id'), 'client_secret' => config('sss.google_client_secret'),
            'code' => $request->code, 'redirect_uri' => route('google.callback'), 'grant_type' => 'authorization_code',
        ])->throw()->json();
        $profile = Http::withToken($tokens['access_token'])->get('https://openidconnect.googleapis.com/v1/userinfo')->throw()->json();
        $expected = strtolower((string) $this->account($purpose));
        if (strtolower($profile['email'] ?? '') !== $expected || empty($profile['email_verified'])) {
            return redirect()->route('admin.index')->with('notice', 'Gunakan akun Google '.$expected.'.');
        }
        if (empty($tokens['refresh_token'])) {
            return redirect()->route('admin.index')->with('notice', 'Google tidak memberikan refresh token. Ulangi koneksi dan berikan izin.');
        }
        GoogleConnection::updateOrCreate(['purpose' => $purpose], ['email' => $expected, 'refresh_token' => $tokens['refresh_token']]);

        return redirect()->route('admin.index')->with('notice', 'Akun '.$expected.' berhasil terhubung.');
    }

    private function account(string $purpose): ?string
    {
        return match ($purpose) {
            'mail' => config('sss.sender'),
            'drive' => config('sss.drive_email'),
            'draft' => config('sss.draft_email'),
        };
    }
}
