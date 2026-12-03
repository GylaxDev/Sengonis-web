<?php

namespace Tests\Feature;

use App\Models\LaporanKematian;
use App\Models\LaporanKeuangan;
use App\Models\Pengguna;
use App\Models\Tanaman;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class AdplSyncTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->app->detectEnvironment(fn () => 'testing');
        config([
            'app.key' => 'base64:'.base64_encode(random_bytes(32)),
            'database.default' => 'adpl_test',
            'database.connections.adpl_test' => ['driver' => 'sqlite', 'database' => ':memory:', 'foreign_key_constraints' => true],
            'session.driver' => 'array',
            'cache.default' => 'array',
        ]);
        $this->app->make(Kernel::class)->call('migrate', ['--force' => true]);
    }

    private function user(string $role): Pengguna
    {
        return Pengguna::create([
            'role' => $role,
            'nama_pengguna' => $role.' Uji',
            'username' => Str::random(12),
            'password' => Str::random(24),
            'status_aktif' => true,
        ]);
    }

    public function test_tanaman_soft_delete_works_even_with_laporan_kematian(): void
    {
        $officer = $this->user('Field Officer');
        $this->actingAs($officer);

        $tanaman = Tanaman::create([
            'FK_pengguna' => $officer->id_pengguna,
            'tanggal_tanam' => now()->subMonth()->toDateString(),
            'tinggi_pohon' => 1.5,
            'diameter_pohon' => 3.2,
            'lokasi_blok' => 1,
            'status_pertumbuhan' => 'Pembibitan',
            'status_arsip' => false,
        ]);

        LaporanKematian::create([
            'FK_pengguna' => $officer->id_pengguna,
            'FK_tanaman' => $tanaman->id_tanaman,
            'tanggal_kematian' => now()->toDateString(),
            'jumlah_mati' => 1,
            'penyebab_kematian' => 'Hama',
            'status_verifikasi' => LaporanKematian::STATUS_RANCANGAN,
            'status_arsip' => false,
        ]);

        $this->delete(route('tanaman.destroy', $tanaman))->assertRedirect();
        $this->assertTrue($tanaman->fresh()->status_arsip);
        $this->get(route('tanaman.index'))->assertOk()->assertDontSeeText('#'.$tanaman->id_tanaman);
    }

    public function test_tanaman_state_transitions_follow_adpl_state_diagram(): void
    {
        $officer = $this->user('Field Officer');
        $this->actingAs($officer);

        $tanaman = Tanaman::create([
            'FK_pengguna' => $officer->id_pengguna,
            'tanggal_tanam' => now()->subMonth()->toDateString(),
            'tinggi_pohon' => 1.5,
            'diameter_pohon' => 3.2,
            'lokasi_blok' => 1,
            'status_pertumbuhan' => 'Pembibitan',
            'status_arsip' => false,
        ]);

        // Invalid jump: Pembibitan -> Terjual
        $this->put(route('tanaman.update', $tanaman), [
            'tanggal_tanam' => $tanaman->tanggal_tanam->toDateString(),
            'tinggi_pohon' => 2.0,
            'diameter_pohon' => 4.0,
            'lokasi_blok' => 1,
            'status_pertumbuhan' => 'Terjual',
        ])->assertSessionHasErrors('status_pertumbuhan');

        // Valid chain: Pembibitan -> Vegetatif -> Dewasa -> Terjual
        foreach (['Vegetatif', 'Dewasa', 'Terjual'] as $next) {
            $this->put(route('tanaman.update', $tanaman), [
                'tanggal_tanam' => $tanaman->tanggal_tanam->toDateString(),
                'tinggi_pohon' => 2.0,
                'diameter_pohon' => 4.0,
                'lokasi_blok' => 1,
                'status_pertumbuhan' => $next,
            ])->assertSessionHasNoErrors();
            $this->assertSame($next, $tanaman->fresh()->status_pertumbuhan);
        }

        // Terminal state Terjual cannot transition back to Dewasa
        $this->put(route('tanaman.update', $tanaman), [
            'tanggal_tanam' => $tanaman->tanggal_tanam->toDateString(),
            'tinggi_pohon' => 2.0,
            'diameter_pohon' => 4.0,
            'lokasi_blok' => 1,
            'status_pertumbuhan' => 'Dewasa',
        ])->assertSessionHasErrors('status_pertumbuhan');
    }

    public function test_laporan_kematian_4_state_verification_and_role_guards(): void
    {
        $owner = $this->user('Owner');
        $officer = $this->user('Field Officer');

        $tanaman = Tanaman::create([
            'FK_pengguna' => $officer->id_pengguna,
            'tanggal_tanam' => now()->subMonth()->toDateString(),
            'tinggi_pohon' => 1.5,
            'diameter_pohon' => 3.2,
            'lokasi_blok' => 1,
            'status_pertumbuhan' => 'Pembibitan',
            'status_arsip' => false,
        ]);

        // Owner cannot create laporan kematian
        $this->actingAs($owner)->get(route('laporan-kematian.create'))->assertForbidden();

        // Petugas creates Rancangan
        $this->actingAs($officer)->post(route('laporan-kematian.store'), [
            'FK_tanaman' => $tanaman->id_tanaman,
            'tanggal_kematian' => now()->toDateString(),
            'jumlah_mati' => 2,
            'penyebab_kematian' => 'Kekeringan',
        ])->assertRedirect(route('laporan-kematian.index'));

        $laporan = LaporanKematian::firstOrFail();
        $this->assertSame(LaporanKematian::STATUS_RANCANGAN, $laporan->status_verifikasi);

        // Petugas submits -> Terkirim
        $this->post(route('laporan-kematian.submit', $laporan))->assertRedirect();
        $this->assertSame(LaporanKematian::STATUS_TERKIRIM, $laporan->fresh()->status_verifikasi);

        // Owner rejects -> Ditolak
        $this->actingAs($owner)->post(route('laporan-kematian.review', $laporan), ['aksi' => LaporanKematian::STATUS_DITOLAK])
            ->assertRedirect();
        $this->assertSame(LaporanKematian::STATUS_DITOLAK, $laporan->fresh()->status_verifikasi);

        // Petugas edits Ditolak -> resets to Rancangan, then submits -> Terkirim
        $this->actingAs($officer)->put(route('laporan-kematian.update', $laporan), [
            'FK_tanaman' => $tanaman->id_tanaman,
            'tanggal_kematian' => now()->toDateString(),
            'jumlah_mati' => 3,
            'penyebab_kematian' => 'Hama boktor',
        ])->assertRedirect(route('laporan-kematian.index'));
        $this->assertSame(LaporanKematian::STATUS_RANCANGAN, $laporan->fresh()->status_verifikasi);

        $this->post(route('laporan-kematian.submit', $laporan))->assertRedirect();

        // Owner accepts -> Diterima, then archives
        $this->actingAs($owner)->post(route('laporan-kematian.review', $laporan), ['aksi' => LaporanKematian::STATUS_DITERIMA])
            ->assertRedirect();
        $this->assertSame(LaporanKematian::STATUS_DITERIMA, $laporan->fresh()->status_verifikasi);

        $this->post(route('laporan-kematian.archive', $laporan))->assertRedirect();
        $this->assertTrue($laporan->fresh()->status_arsip);
    }

    public function test_laporan_keuangan_4_state_verification(): void
    {
        $owner = $this->user('Owner');
        $officer = $this->user('Field Officer');

        $this->actingAs($owner)->get(route('laporan-keuangan.create'))->assertForbidden();

        $this->actingAs($officer)->post(route('laporan-keuangan.store'), [
            'periode' => now()->format('Y-m'),
            'total_pendapatan' => 5000000,
            'total_pengeluaran' => 2000000,
        ])->assertRedirect(route('laporan-keuangan.index'));

        $laporan = LaporanKeuangan::firstOrFail();
        $this->assertSame(LaporanKeuangan::STATUS_RANCANGAN, $laporan->status_verifikasi);

        $this->post(route('laporan-keuangan.submit', $laporan))->assertRedirect();
        $this->assertSame(LaporanKeuangan::STATUS_TERKIRIM, $laporan->fresh()->status_verifikasi);

        $this->actingAs($owner)->post(route('laporan-keuangan.review', $laporan), ['aksi' => LaporanKeuangan::STATUS_DITERIMA])
            ->assertRedirect();
        $this->assertSame(LaporanKeuangan::STATUS_DITERIMA, $laporan->fresh()->status_verifikasi);

        $this->post(route('laporan-keuangan.archive', $laporan))->assertRedirect();
        $this->assertTrue($laporan->fresh()->status_arsip);
    }

    public function test_cuaca_falls_back_to_last_cached_data_when_api_is_down(): void
    {
        $this->actingAs($this->user('Field Officer'));

        Http::fakeSequence()
            ->push([
                'current' => [
                    'temperature_2m' => 28.5,
                    'relative_humidity_2m' => 78,
                    'apparent_temperature' => 31.0,
                    'precipitation' => 0.0,
                    'weather_code' => 1,
                    'wind_speed_10m' => 8.4,
                    'wind_direction_10m' => 120,
                    'is_day' => 1,
                ],
                'daily' => [
                    'time' => [now()->toDateString()],
                    'weather_code' => [1],
                    'temperature_2m_max' => [32.0],
                    'temperature_2m_min' => [23.0],
                    'precipitation_sum' => [0.0],
                ],
            ], 200)
            ->push(null, 503);

        $this->getJson(route('cuaca.index'))
            ->assertOk()
            ->assertJsonPath('stale', false)
            ->assertJsonPath('current.temperature_2m', 28.5);

        // Hapus cache 15 menit sambil mempertahankan cache cadangan (:last)
        $geo = app(\App\Services\GeometriPeta::class);
        [$lon, $lat] = $geo->pusat([]);
        $key = 'sengonis:cuaca:'.sprintf('%.4f:%.4f', round($lat, 4), round($lon, 4));
        Cache::forget($key);

        $this->getJson(route('cuaca.index'))
            ->assertOk()
            ->assertJsonPath('stale', true)
            ->assertJsonPath('sumber', 'Cache terakhir')
            ->assertJsonPath('current.temperature_2m', 28.5);
    }

    public function test_dashboard_composition_and_all_core_pages_render_without_errors(): void
    {
        $owner = $this->user('Owner');
        $officer = $this->user('Field Officer');
        $otherOfficer = $this->user('Field Officer');

        $t1 = Tanaman::create([
            'FK_pengguna' => $officer->id_pengguna, 'tanggal_tanam' => now()->subMonth()->toDateString(),
            'tinggi_pohon' => 2.5, 'diameter_pohon' => 4.0, 'lokasi_blok' => 1,
            'status_pertumbuhan' => 'Vegetatif', 'status_arsip' => false,
        ]);
        $t2 = Tanaman::create([
            'FK_pengguna' => $officer->id_pengguna, 'tanggal_tanam' => now()->subMonths(6)->toDateString(),
            'tinggi_pohon' => 5.0, 'diameter_pohon' => 9.0, 'lokasi_blok' => 1,
            'status_pertumbuhan' => 'Terjual', 'status_arsip' => false,
        ]);
        $t3 = Tanaman::create([
            'FK_pengguna' => $officer->id_pengguna, 'tanggal_tanam' => now()->subMonths(2)->toDateString(),
            'tinggi_pohon' => 1.0, 'diameter_pohon' => 2.0, 'lokasi_blok' => 1,
            'status_pertumbuhan' => 'Mati', 'status_arsip' => true,
        ]);

        $keu = \App\Models\Keuangan::create([
            'FK_pengguna' => $officer->id_pengguna, 'tanggal_transaksi' => now()->toDateString(),
            'jenis_transaksi' => 'Sale', 'nominal' => 1000000, 'status_pembayaran' => 'Paid',
            'status_validasi' => 'Validated',
        ]);

        // Edit guards
        $this->actingAs($otherOfficer)->get(route('tanaman.edit', $t1))->assertForbidden();
        $this->actingAs($officer)->get(route('tanaman.edit', $t3))->assertNotFound();
        $this->actingAs($officer)->get(route('keuangan.edit', $keu))->assertForbidden();

        // Dashboard shows Indonesian status counts & excludes Terjual from living count (1/2)
        $this->actingAs($owner)->get(route('dashboard'))
            ->assertOk()
            ->assertSeeText('Vegetatif 1')
            ->assertSeeText('Terjual 1')
            ->assertSeeText('1/2');

        // Smoke test all core GET routes for Owner
        foreach (['/tanaman', '/tanaman/create', '/peta', '/keuangan', '/keuangan/create', '/laporan-keuangan', '/laporan-kematian', '/profil', '/pengguna', '/pengguna/create'] as $url) {
            $this->actingAs($owner)->get($url)->assertOk();
        }
        // Smoke test Field Officer create pages
        foreach (['/laporan-keuangan/create', '/laporan-kematian/create'] as $url) {
            $this->actingAs($officer)->get($url)->assertOk();
        }
    }

    public function test_peta_hides_edit_url_for_plants_owned_by_another_officer(): void
    {
        $officerA = $this->user('Field Officer');
        $officerB = $this->user('Field Officer');

        $plant = Tanaman::create([
            'FK_pengguna' => $officerA->id_pengguna,
            'tanggal_tanam' => now()->subMonth()->toDateString(),
            'tinggi_pohon' => 2.0,
            'diameter_pohon' => 4.0,
            'lokasi_blok' => 1,
            'status_pertumbuhan' => 'Vegetatif',
            'status_arsip' => false,
            'latitude' => -8.1400000,
            'longitude' => 113.7180000,
        ]);

        $editUrlJson = json_encode(route('tanaman.edit', $plant));
        $this->actingAs($officerB)->get(route('peta.index'))
            ->assertOk()
            ->assertDontSee($editUrlJson, false);

        $this->actingAs($officerA)->get(route('peta.index'))
            ->assertOk()
            ->assertSee($editUrlJson, false);
    }

    public function test_profil_password_update_preserves_phone_number(): void
    {
        $user = Pengguna::create([
            'role' => 'Field Officer',
            'nama_pengguna' => 'Petugas Profil',
            'username' => Str::random(12),
            'password' => 'password123',
            'no_telepon' => '081234567890',
            'status_aktif' => true,
        ]);

        $this->actingAs($user)->put(route('profil.update'), [
            'nama_pengguna' => 'Petugas Profil',
            'password_lama' => 'password123',
            'password_baru' => 'newpassword123',
            'password_baru_confirmation' => 'newpassword123',
        ])->assertRedirect()->assertSessionHas('success');

        $this->assertSame('081234567890', $user->fresh()->no_telepon);
    }
}
