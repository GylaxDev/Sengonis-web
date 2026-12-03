@extends('layouts.app')
@section('title', $item->exists ? 'Edit Pengguna' : 'Tambah Petugas')
@section('content')
<div class="ph"><div><h1><i data-lucide="user-plus"></i>{{ $item->exists ? 'Edit Pengguna' : 'Tambah Pengguna' }}</h1><p>Atur peran dan detail akun pengguna.</p></div><a class="btn ghost" href="{{ route('pengguna.index') }}"><i data-lucide="arrow-left"></i>Kembali</a></div>
<section class="card form-card"><form method="POST" action="{{ $item->exists ? route('pengguna.update', $item) : route('pengguna.store') }}">@csrf @if($item->exists)@method('PUT')@endif
<div class="form-grid">
<label class="fld">Role<select name="role" required>@foreach(['Field Officer', 'Owner'] as $r)<option value="{{ $r }}" @selected(old('role', $item->role ?? 'Field Officer') === $r)>{{ $r }}</option>@endforeach</select></label>
<label class="fld">Nama lengkap<input name="nama_pengguna" required maxlength="50" value="{{ old('nama_pengguna', $item->nama_pengguna) }}"></label>
<label class="fld">Username<input name="username" required maxlength="100" autocomplete="off" value="{{ old('username', $item->username) }}"></label>
<label class="fld">Nomor telepon<input name="no_telepon" maxlength="15" value="{{ old('no_telepon', $item->no_telepon) }}"></label>
<label class="fld">Password {{ $item->exists ? '(kosongkan bila tidak berubah)' : '' }}<input name="password" type="password" {{ $item->exists ? '' : 'required' }} autocomplete="new-password" minlength="8"><small>Minimal 8 karakter.</small></label>
@if($item->exists)<label class="fld">Status akun<select name="status_aktif"><option value="1" @selected(old('status_aktif', $item->status_aktif) ? true : false)>Aktif</option><option value="0" @selected(!old('status_aktif', $item->status_aktif))>Nonaktif</option></select></label>@endif
</div>
<div class="form-actions"><button class="btn"><i data-lucide="save"></i>Simpan akun</button><a class="btn ghost" href="{{ route('pengguna.index') }}">Batal</a></div>
</form></section>
@endsection
