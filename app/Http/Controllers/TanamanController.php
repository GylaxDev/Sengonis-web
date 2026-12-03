<?php

namespace App\Http\Controllers;

use App\Models\Tanaman;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class TanamanController extends Controller
{
    public function index(Request $request)
    {
        $query = Tanaman::aktif()->with('pengguna')->orderByDesc('id_tanaman');
        if ($request->filled('blok')) $query->where('lokasi_blok', $request->input('blok'));
        if ($request->filled('status')) $query->where('status_pertumbuhan', $request->input('status'));
        if ($request->filled('q')) {
            $q = $request->input('q');
            $query->where(function ($builder) use ($q) {
                $builder->where('id_tanaman', 'like', "%{$q}%")
                    ->orWhere('lokasi_blok', 'like', "%{$q}%");
            });
        }
        return view('tanaman.index', [
            'items' => $query->paginate(10)->withQueryString(),
            'blok' => Tanaman::aktif()->distinct()->orderBy('lokasi_blok')->pluck('lokasi_blok'),
            'jumlahHidup' => Tanaman::hidup()->count(),
            'jumlahTanaman' => Tanaman::aktif()->count(),
        ]);
    }

    public function create() { return view('tanaman.form', ['item' => new Tanaman]); }
    public function edit(Request $request, Tanaman $tanaman)
    {
        $this->authorizeEditor($request, $tanaman->FK_pengguna);
        abort_if($tanaman->status_arsip, 404);
        return view('tanaman.form', ['item' => $tanaman]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        Tanaman::create([...$data, 'FK_pengguna' => $request->user()->id_pengguna, 'status_arsip' => false]);
        return redirect()->route('tanaman.index')->with('success', 'Data Tanaman Berhasil Ditambahkan.');
    }

    public function update(Request $request, Tanaman $tanaman)
    {
        $this->authorizeEditor($request, $tanaman->FK_pengguna);
        abort_if($tanaman->status_arsip, 404);
        $tanaman->update($this->validated($request, $tanaman));
        return redirect()->route('tanaman.index')->with('success', 'Data Tanaman Berhasil Diubah.');
    }

    public function destroy(Request $request, Tanaman $tanaman)
    {
        $this->authorizeEditor($request, $tanaman->FK_pengguna);
        $tanaman->update(['status_arsip' => true]);
        return back()->with('success', 'Data Tanaman Berhasil Dihapus.');
    }

    private function validated(Request $request, ?Tanaman $tanaman = null): array
    {
        $allowedStatuses = $tanaman
            ? (Tanaman::TRANSITIONS[$tanaman->status_pertumbuhan] ?? Tanaman::STATUSES)
            : Tanaman::STATUSES;

        return $request->validate([
            'tanggal_tanam' => ['required', 'date', 'before_or_equal:today'],
            'tinggi_pohon' => ['required', 'numeric', 'min:0', 'max:999999'],
            'diameter_pohon' => ['required', 'numeric', 'min:0', 'max:999999'],
            'lokasi_blok' => ['required', 'integer', 'min:1', 'max:1000000'],
            'status_pertumbuhan' => ['required', Rule::in($allowedStatuses)],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
        ]);
    }

    private function authorizeEditor(Request $request, int $creatorId): void
    {
        abort_unless($request->user()->isOwner() || $request->user()->id_pengguna === $creatorId, 403);
    }
}
