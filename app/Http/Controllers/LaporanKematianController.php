<?php

namespace App\Http\Controllers;

use App\Models\LaporanKematian;
use App\Models\Tanaman;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class LaporanKematianController extends Controller
{
    public function index(Request $request)
    {
        return view('laporan-kematian.index', [
            'items' => LaporanKematian::with('tanaman', 'pengguna')
                ->when(! $request->boolean('arsip'), fn ($q) => $q->where('status_arsip', false))
                ->orderByDesc('tanggal_kematian')->paginate(10)->withQueryString(),
        ]);
    }
    public function create(Request $request)
    {
        abort_if($request->user()->isOwner(), 403);
        return view('laporan-kematian.form', ['item' => new LaporanKematian, 'tanaman' => Tanaman::aktif()->orderBy('id_tanaman')->get()]);
    }

    public function edit(Request $request, LaporanKematian $laporan_kematian)
    {
        $this->canEditOrSubmit($request, $laporan_kematian, [LaporanKematian::STATUS_RANCANGAN, LaporanKematian::STATUS_DITOLAK]);
        $tanaman = Tanaman::where(fn ($q) => $q->where('status_arsip', false)->orWhere('id_tanaman', $laporan_kematian->FK_tanaman))
            ->orderBy('id_tanaman')->get();
        return view('laporan-kematian.form', ['item' => $laporan_kematian, 'tanaman' => $tanaman]);
    }

    public function store(Request $request)
    {
        abort_if($request->user()->isOwner(), 403);
        LaporanKematian::create([
            ...$this->validated($request),
            'FK_pengguna' => $request->user()->id_pengguna,
            'status_verifikasi' => LaporanKematian::STATUS_RANCANGAN,
            'status_arsip' => false,
        ]);
        return redirect()->route('laporan-kematian.index')->with('success', 'Data Laporan Kematian Berhasil Dibuat.');
    }

    public function update(Request $request, LaporanKematian $laporan_kematian)
    {
        $this->canEditOrSubmit($request, $laporan_kematian, [LaporanKematian::STATUS_RANCANGAN, LaporanKematian::STATUS_DITOLAK]);
        $laporan_kematian->update([...$this->validated($request), 'status_verifikasi' => LaporanKematian::STATUS_RANCANGAN]);
        return redirect()->route('laporan-kematian.index')->with('success', 'Data Laporan Kematian Berhasil Diubah.');
    }

    public function submit(Request $request, LaporanKematian $laporan_kematian)
    {
        $this->canEditOrSubmit($request, $laporan_kematian, [LaporanKematian::STATUS_RANCANGAN]);
        $laporan_kematian->update(['status_verifikasi' => LaporanKematian::STATUS_TERKIRIM]);
        return back()->with('success', 'Rancangan laporan kematian berhasil dikirim ke Owner.');
    }

    public function review(Request $request, LaporanKematian $laporan_kematian)
    {
        $data = $request->validate(['aksi' => ['required', Rule::in([LaporanKematian::STATUS_DITERIMA, LaporanKematian::STATUS_DITOLAK])]]);
        abort_unless($request->user()->isOwner(), 403);
        abort_unless(! $laporan_kematian->status_arsip && $laporan_kematian->status_verifikasi === LaporanKematian::STATUS_TERKIRIM, 422);
        $laporan_kematian->update(['status_verifikasi' => $data['aksi']]);
        $msg = $data['aksi'] === LaporanKematian::STATUS_DITERIMA
            ? 'Data Laporan Kematian Berhasil Diverifikasi.'
            : 'Laporan kematian ditolak dan dikembalikan untuk revisi.';
        return back()->with('success', $msg);
    }

    public function archive(Request $request, LaporanKematian $laporan_kematian)
    {
        abort_unless($request->user()->isOwner(), 403);
        abort_unless(! $laporan_kematian->status_arsip && $laporan_kematian->status_verifikasi === LaporanKematian::STATUS_DITERIMA, 422);
        $laporan_kematian->update(['status_arsip' => true]);
        return back()->with('success', 'Data Laporan Kematian Berhasil Diarsipkan.');
    }

    private function canEditOrSubmit(Request $request, LaporanKematian $laporan, array $allowedStatuses): void
    {
        abort_if($request->user()->isOwner(), 403);
        abort_unless($request->user()->id_pengguna === $laporan->FK_pengguna, 403);
        abort_unless(! $laporan->status_arsip && in_array($laporan->status_verifikasi, $allowedStatuses, true), 403);
    }
    private function validated(Request $request): array
    {
        return $request->validate([
            'FK_tanaman' => ['required', 'integer', 'exists:tanaman,id_tanaman'],
            'tanggal_kematian' => ['required', 'date', 'before_or_equal:today'],
            'jumlah_mati' => ['required', 'integer', 'min:1', 'max:1000000'],
            'penyebab_kematian' => ['required', 'string', 'max:2000'],
        ]);
    }
}
