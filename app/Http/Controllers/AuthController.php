<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Password;

class AuthController extends Controller
{
    public function showLogin()
    {
        return view('auth.login');
    }

    public function showRegister()
    {
        return view('auth.register');
    }

    public function login(Request $request)
    {
        $request->validate([
            'login' => ['required', 'string'],
            'password' => ['required', 'string'],
        ]);

        $identifier = trim((string) $request->input('login'));
        $password = (string) $request->input('password');
        $remember = $request->boolean('remember');

        if (filter_var($identifier, FILTER_VALIDATE_EMAIL)) {
            $attempt = Auth::attempt(
                ['email' => $identifier, 'password' => $password, 'status' => 'active'],
                $remember
            );
        } else {
            $fields = ctype_digit($identifier) ? ['nip', 'username'] : ['username', 'nip'];
            $attempt = false;

            foreach ($fields as $field) {
                if (Auth::attempt([$field => $identifier, 'password' => $password, 'status' => 'active'], $remember)) {
                    $attempt = true;
                    break;
                }
            }
        }

        if (! $attempt) {
            return back()
                ->withErrors(['login' => 'Email/NIP/username atau kata sandi salah.'])
                ->onlyInput('login');
        }

        $request->session()->regenerate();

        return redirect()->intended(route('notulensi.create'));
    }

    public function register(Request $request)
    {
        $request->merge([
            'name' => trim((string) $request->input('name')),
            'username' => trim((string) $request->input('username')),
            'nip' => trim((string) $request->input('nip')),
            'unit' => trim((string) $request->input('unit')),
            'email' => trim((string) $request->input('email')),
            'nomor_hp' => trim((string) $request->input('nomor_hp')),
        ]);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'username' => ['required', 'string', 'max:50', 'alpha_dash', 'unique:users,username'],
            'nip' => ['required', 'string', 'max:30', 'unique:users,nip'],
            'unit' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'nomor_hp' => ['required', 'string', 'max:20'],
            'password' => ['required', 'confirmed', Password::min(8)->mixedCase()->numbers()],
        ]);

        User::create($data);

        return redirect()->route('login')->with('status', 'Akun berhasil dibuat. Silakan login.');
    }

    public function logout(Request $request)
    {
        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
