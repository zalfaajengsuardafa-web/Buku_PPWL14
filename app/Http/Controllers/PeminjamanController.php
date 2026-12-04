<?php

namespace App\Http\Controllers;

use App\Jobs\KirimEmailPeminjaman;
use App\Mail\StatusPeminjamanMail;
use App\Models\Buku;
use App\Models\Peminjaman;
use App\Models\User;
use App\Notifications\PeminjamanBaruNotification;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;

class PeminjamanController extends Controller
{
    public function index()
    {
        // Ambil data pengguna yang sedang login.
        $user = Auth::user();

        // Kalau yang login admin, tampilkan semua pengajuan.
        // Kalau pengguna biasa, tampilkan pengajuan miliknya sendiri.
        // Data pengguna dan buku juga diambil agar bisa ditampilkan di halaman.
        $peminjaman = $user->isAdmin()
            ? Peminjaman::with(['user', 'buku'])->latest()->get()
            : Peminjaman::with(['user', 'buku'])->where('user_id', $user->id)->latest()->get();

        return view('peminjaman.index', compact('peminjaman'));
    }

    public function create()
    {
        // Ambil daftar buku, lalu urutkan berdasarkan judul untuk pilihan di formulir.
        $daftarBuku = Buku::orderBy('judul')->get();

        return view('peminjaman.create', compact('daftarBuku'));
    }

    public function store(Request $request)
    {
        // Periksa isian sebelum pengajuan disimpan.
        // Buku harus ada di database, berkas harus PDF maksimal 2 MB,
        // dan catatan boleh kosong dengan panjang maksimal 500 karakter.
        $request->validate([
            'buku_id' => 'required|exists:buku,id',
            'berkas'  => 'required|mimes:pdf|max:2048',
            'catatan' => 'nullable|string|max:500',
        ]);

        // Simpan berkas ke folder berkas_peminjaman pada disk public.
        // Yang disimpan ke variabel $path adalah lokasi berkasnya.
        $path = $request->file('berkas')->store('berkas_peminjaman', 'public');

        // Buat pengajuan baru atas nama pengguna yang sedang login.
        // Status awalnya menunggu karena belum diputuskan oleh admin.
        $peminjaman = Peminjaman::create([
            'user_id' => Auth::id(),
            'buku_id' => $request->buku_id,
            'berkas'  => $path,
            'catatan' => $request->catatan,
            'status'  => 'menunggu',
        ]);

        // Jalankan job untuk memproses email terkait pengajuan baru.
        KirimEmailPeminjaman::dispatch($peminjaman);

        // Cari semua admin, lalu beri mereka notifikasi bahwa ada pengajuan baru.
        $admins = User::where('level', 'admin')->get();
        Notification::send($admins, new PeminjamanBaruNotification($peminjaman));

        // Kembali ke daftar pengajuan dan tampilkan pesan berhasil.
        return redirect()->route('peminjaman.index')
            ->with('success', 'Pengajuan berhasil dikirim! Cek email Anda.');
    }

    public function updateStatus(Request $request, Peminjaman $peminjaman)
    {
        // Hanya admin yang boleh menyetujui atau menolak pengajuan.
        abort_unless($request->user()->isAdmin(), 403);

        // Status yang diterima hanya disetujui atau ditolak.
        $request->validate(['status' => 'required|in:disetujui,ditolak']);

        // Simpan status terbaru ke data pengajuan.
        $peminjaman->update(['status' => $request->status]);

        // Masukkan email pemberitahuan status ke antrean untuk pengguna.
        Mail::to($peminjaman->user->email)->queue(new StatusPeminjamanMail($peminjaman));

        return back()->with('success', 'Status pengajuan diperbarui dan email dikirim.');
    }
}