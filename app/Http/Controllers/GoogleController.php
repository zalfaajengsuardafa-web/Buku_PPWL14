<?php

namespace App\Http\Controllers;

use App\Jobs\KirimEmailSelamatDatang;
use App\Mail\LoginBaruMail;
use App\Models\User;
use App\Notifications\UserBaruNotification;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Laravel\Socialite\Facades\Socialite;

class GoogleController extends Controller
{
    // 1) Arahkan user ke halaman login Google
    public function redirect()
    {
        return Socialite::driver('google')->stateless()->redirect();
    }

    // 2) Google mengembalikan user ke sini setelah login berhasil
    public function callback(Request $request)
    {
        try {
            $googleUser = Socialite::driver('google')->stateless()->user();
        } catch (\Throwable $e) {
            Log::error('Google OAuth callback gagal: ' . $e->getMessage());

            return redirect()->route('login')
                ->with('error', 'Login dengan Google gagal atau dibatalkan. Silakan coba lagi.');
        }

        if (! $googleUser->getEmail()) {
            return redirect()->route('login')
                ->with('error', 'Akun Google tidak memiliki alamat email yang valid.');
        }

        try {
            // 3) Cari user berdasarkan google_id, atau email (jika dulu daftar manual)
            $user = User::where('google_id', $googleUser->getId())
                ->orWhere('email', $googleUser->getEmail())
                ->first();

            $userBaru = false;

            if (! $user) {
                // 4a) Belum terdaftar -> buat akun baru
                $user = User::create([
                    'name'              => $googleUser->getName() ?: explode('@', $googleUser->getEmail())[0],
                    'email'             => $googleUser->getEmail(),
                    'password'          => Hash::make(Str::random(24)),
                    'google_id'         => $googleUser->getId(),
                    'avatar'            => $googleUser->getAvatar(),
                    'email_verified_at' => now(),
                ]);
                $userBaru = true;
            } else {
                // 4b) Sudah terdaftar -> perbarui data Google-nya
                $user->update([
                    'google_id' => $googleUser->getId(),
                    'avatar'    => $googleUser->getAvatar() ?: $user->avatar,
                ]);
            }

            // 5) Login-kan user ke aplikasi Laravel
            Auth::login($user, remember: true);
            $request->session()->regenerate();

            // 6) Kirim email & notifikasi secara aman agar tidak menjatuhkan proses login (500)
            try {
                if ($userBaru) {
                    KirimEmailSelamatDatang::dispatch($user);
                    $admin = User::where('level', 'admin')->first();
                    $admin?->notify(new UserBaruNotification($user));
                } else {
                    Mail::to($user->email)->queue(
                        new LoginBaruMail($user, now()->format('d M Y H:i:s'), $request->ip() ?? '127.0.0.1')
                    );
                }
            } catch (\Throwable $mailOrQueueError) {
                Log::warning('Notifikasi/email SSO gagal dikirim: ' . $mailOrQueueError->getMessage());
            }

            return redirect()->route('home')
                ->with('success', 'Selamat datang, ' . $user->name . '!');
        } catch (\Throwable $e) {
            Log::error('Proses simpan/login Google SSO gagal: ' . $e->getMessage());

            return redirect()->route('login')
                ->with('error', 'Terjadi kendala saat memproses akun ke beranda. Silakan coba lagi.');
        }
    }
}