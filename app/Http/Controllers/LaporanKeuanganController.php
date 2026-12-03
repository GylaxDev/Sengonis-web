<?php

namespace App\Http\Controllers;

use App\Models\Keuangan;
use App\Models\LaporanKeuangan;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class LaporanKeuanganController extends Controller
{
    public function index(Request $request)
    {
        return view('laporan-keuangan.index', [
            'items' => LaporanKeuangan::with('pengguna', 'keuangan')
                ->when(! $request->boolean('arsip'), fn ($q) => $q->where('status_arsip', false))
                ->orderByDesc('periode')->orderByDesc('id_laporan_keuangan')->paginate(10)->withQueryString(),
        ]);
    }

    public function create(Request $request)
    {
        abort_if($request->user()->isOwner(), 403);
        return view('laporan-keuangan.form', ['item' => new LaporanKeuangan, 'transaksi' => Keuangan::where('status_validasi', 'Validated')->orderByDesc('tanggal_transaksi')->get()]);
    }

    public function edit(Request $request, LaporanKeuangan $laporan_keuangan)
    {
        $this->canEditOrSubmit($request, $laporan_keuangan, [LaporanKeuangan::STATUS_RANCANGAN, LaporanKeuangan::STATUS_DITOLAK]);
        return view('laporan-keuangan.form', ['item' => $laporan_keuangan, 'transaksi' => Keuangan::where('status_validasi', 'Validated')->orderByDesc('tanggal_transaksi')->get()]);
    }

    public function store(Request $request)
    {
        abort_if($request->user()->isOwner(), 403);
        $data = $this->validated($request);
        LaporanKeuangan::create([
            ...$data,
            'FK_pengguna' => $request->user()->id_pengguna,
            'status_verifikasi' => LaporanKeuangan::STATUS_RANCANGAN,
            'status_arsip' => false,
        ]);
        return redirect()->route('laporan-keuangan.index')->with('success', 'Data Laporan Keuangan Berhasil Dibuat.');
    }

    public function update(Request $request, LaporanKeuangan $laporan_keuangan)
    {
        $this->canEditOrSubmit($request, $laporan_keuangan, [LaporanKeuangan::STATUS_RANCANGAN, LaporanKeuangan::STATUS_DITOLAK]);
        $laporan_keuangan->update([...$this->validated($request), 'status_verifikasi' => LaporanKeuangan::STATUS_RANCANGAN]);
        return redirect()->route('laporan-keuangan.index')->with('success', 'Data Laporan Keuangan Berhasil Diubah.');
    }

    public function submit(Request $request, LaporanKeuangan $laporan_keuangan)
    {
        $this->canEditOrSubmit($request, $laporan_keuangan, [LaporanKeuangan::STATUS_RANCANGAN]);
        $laporan_keuangan->update(['status_verifikasi' => LaporanKeuangan::STATUS_TERKIRIM]);
        return back()->with('success', 'Rancangan laporan keuangan berhasil dikirim ke Owner.');
    }

    public function review(Request $request, LaporanKeuangan $laporan_keuangan)
    {
        $data = $request->validate(['aksi' => ['required', Rule::in([LaporanKeuangan::STATUS_DITERIMA, LaporanKeuangan::STATUS_DITOLAK])]]);
        abort_unless($request->user()->isOwner(), 403);
        abort_unless($laporan_keuangan->status_verifikasi === LaporanKeuangan::STATUS_TERKIRIM && ! $laporan_keuangan->status_arsip, 422);
        $laporan_keuangan->update(['status_verifikasi' => $data['aksi']]);
        $msg = $data['aksi'] === LaporanKeuangan::STATUS_DITERIMA
            ? 'Data Laporan Keuangan Berhasil Diverifikasi.'
            : 'Laporan keuangan ditolak dan dikembalikan untuk revisi.';
        return back()->with('success', $msg);
    }

    public function archive(Request $request, LaporanKeuangan $laporan_keuangan)
    {
        abort_unless($request->user()->isOwner(), 403);
        abort_unless(! $laporan_keuangan->status_arsip && $laporan_keuangan->status_verifikasi === LaporanKeuangan::STATUS_DITERIMA, 422);
        $laporan_keuangan->update(['status_arsip' => true]);
        return back()->with('success', 'Data Laporan Keuangan Berhasil Diarsipkan.');
    }

    private function canEditOrSubmit(Request $request, LaporanKeuangan $laporan, array $allowedStatuses): void
    {
        abort_if($request->user()->isOwner(), 403);
        abort_unless($request->user()->id_pengguna === $laporan->FK_pengguna, 403);
        abort_unless(! $laporan->status_arsip && in_array($laporan->status_verifikasi, $allowedStatuses, true), 403);
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'periode' => ['required', 'date_format:Y-m'],
            'FK_keuangan' => ['nullable', 'integer', 'exists:keuangan,id_keuangan'],
            'total_pendapatan' => ['required', 'numeric', 'min:0', 'max:9999999999999'],
            'total_pengeluaran' => ['required', 'numeric', 'min:0', 'max:9999999999999'],
        ]);
    }
}
