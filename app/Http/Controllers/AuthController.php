<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function login(Request $request)
    {
        $data = $request->validate(['email' => ['required', 'string', 'max:254', 'not_regex:/[\r\n]/'], 'password' => 'required|string']);
        if (strtolower($data['email']) === 'admin') {
            $data['email'] = 'admin@sss.local';
        }
        if (! Auth::attempt($data)) {
            throw ValidationException::withMessages(['email' => 'Username, email, atau password tidak sesuai.']);
        }
        $request->session()->regenerate();

        return redirect()->intended(route('admin.index'));
    }

    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/');
    }
}
