<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class AdminAuthController extends Controller
{
    public function session(Request $request)
    {
        return response()->json([
            'user' => $request->user()?->is_admin ? $request->user()->only(['name', 'email']) : null,
            'csrf_token' => csrf_token(),
        ])->header('Cache-Control', 'no-store');
    }

    public function login(Request $request)
    {
        $input = $request->validate(['email' => ['required', 'email', 'max:255'], 'password' => ['required', 'string', 'max:255']]);
        if (!Auth::attempt($input) || !Auth::user()?->is_admin) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
            throw ValidationException::withMessages(['email' => 'メールアドレスまたはパスワードが正しくありません。']);
        }
        $request->session()->regenerate();
        return $this->session($request);
    }

    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        return $this->session($request);
    }

    public function password(Request $request)
    {
        $input = $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'confirmed', 'max:255', Password::min(12)->letters()->numbers()],
        ]);
        $request->user()->forceFill(['password' => $input['password']])->save();
        $request->session()->regenerate();
        return $this->session($request);
    }
}
