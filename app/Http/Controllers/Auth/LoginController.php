<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class LoginController extends Controller
{
    /*
    |--------------------------------------------------------------------------
    | Login Controller
    |--------------------------------------------------------------------------
    |
    | Controller ini tugasnya megang urusan login sama logout user.
    | Pas user berhasil login, dia bakal dilempar ke halaman home.
    | Semua logika login, session, dan logout ditangani langsung di controller
    | ini tanpa trait AuthenticatesUsers bawaan laravel/ui agar aman di Vercel.
    |
    */

    /**
     * Nentukan user mau lempar ke mana abis BERHASIL LOGIN.
     * Default-nya diarahkan ke '/home'.
     *
     * @var string
     */
    protected $redirectTo = '/home';

    /**
     * Set up middleware buat ngatur hak akses route login & logout.
     *
     * @return void
     */
    public function __construct()
    {
        // Middleware 'guest': Cuma user yang BELUM login yang boleh buka halaman login.
        // `.except('logout')` artinya aturan ini berlaku buat semuanya KECUALI pas mau logout.
        $this->middleware('guest')->except('logout');

        // Middleware 'auth': Sebaliknya, tombol/fungsi logout CUMA BISA diakses kalau user-nya emang SUDAH login.
        $this->middleware('auth')->only('logout');
    }

    /**
     * Tampilkan halaman form login.
     */
    public function showLoginForm()
    {
        return view('auth.login');
    }

    /**
     * Proses autentikasi login user.
     */
    public function login(Request $request)
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required'],
        ]);

        $remember = $request->boolean('remember');

        if (Auth::attempt($credentials, $remember)) {
            $request->session()->regenerate();

            return redirect()->intended($this->redirectTo);
        }

        return back()
            ->withInput($request->only('email', 'remember'))
            ->withErrors([
                'email' => 'Email atau password tidak sesuai.',
            ]);
    }

    /**
     * Proses logout user dan bersihkan session.
     */
    public function logout(Request $request)
    {
        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return $this->loggedOut($request);
    }

    /**
     * Hook setelah user berhasil logout.
     */
    protected function loggedOut(Request $request)
    {
        return redirect('/login');
    }
}