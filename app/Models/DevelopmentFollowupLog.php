<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

#[Fillable([
    'tanggal_fu', 'minggu', 'mitra_id', 'user_id', 'tahap',
    'status_followup', 'alasan_kendala', 'catatan', 'bukti_chat',
    'jam_mulai', 'jam_selesai', 'total_menit',
])]
class DevelopmentFollowupLog extends Model
{
    public const TAHAP_PROFILING = 'profiling';

    public const TAHAP_SET_UP_LMS = 'set_up_lms';

    public const TAHAP_TRACKING_PERFORMANCE = 'tracking_performance';

    public const TAHAP_LABEL = [
        self::TAHAP_PROFILING => 'Profiling',
        self::TAHAP_SET_UP_LMS => 'Set Up LMS',
        self::TAHAP_TRACKING_PERFORMANCE => 'Tracking Performance',
    ];

    protected function casts(): array
    {
        return [
            'tanggal_fu' => 'date',
        ];
    }

    public function mitra()
    {
        return $this->belongsTo(Mitra::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function buktiChatUrl(): ?string
    {
        return $this->bukti_chat ? Storage::disk('public')->url($this->bukti_chat) : null;
    }

    /**
     * Label "FU 3" dipakai sebagai salah satu PEMICU status Red Zone
     * (lihat mitraIdsSedangRedZone()) — sengaja BUKAN disimpan literal
     * "Red Zone" di kolom status_followup buat follow-up BIASA, biar gak
     * dobel tampil "Red Zone" + "Red Zone" di tabel (chip histori + label
     * kolom Aksi) — chip histori tetap nampilin "FU 3" apa adanya, status
     * "Red Zone"-nya cuma muncul di kolom Aksi (2026-11-27, koreksi user).
     */
    public const STATUS_PEMICU_RED_ZONE = 'FU 3';

    /**
     * Pemicu KEDUA status Red Zone (2026-12-01) — literal ini DISIMPAN
     * langsung (bukan dihitung dari urutan FU) begitu GS klik tombol
     * "Red Zone" manual (lihat buatRedZoneManual()), independen dari sudah
     * FU berapa. Dua-duanya (ini dan STATUS_PEMICU_RED_ZONE) sama-sama
     * bikin mitraIdsSedangRedZone() nganggep mitra itu "sedang Red Zone".
     */
    public const STATUS_RED_ZONE_MANUAL = 'Red Zone';

    /**
     * Penanda RESET manual (2026-12-02, khusus dipakai tombol "Reset FU" di
     * Set Up LMS) — BUKAN follow-up beneran, cuma penanda batas siklus.
     * Jatah follow-up itu PER LANGKAH LMS (3x), begitu mitra pindah
     * langkah, GS klik "Reset FU" supaya hitungan FU-nya mulai dari 1 lagi
     * buat langkah barunya (histori follow-up sebelumnya TETAP tersimpan,
     * cuma gak ikut dihitung lagi — lihat hitungFollowupSiklusBerjalan()).
     * Efek samping yang disengaja: kalau mitra lagi Red Zone (otomatis
     * FU3) terus di-reset, dia otomatis KELUAR dari Red Zone juga — karena
     * mitraIdsSedangRedZone() cuma lihat status log TERAKHIR, dan baris
     * Reset ini bukan status pemicu Red Zone (lihat adalahPemicuRedZone()).
     */
    public const STATUS_RESET_MANUAL = 'Reset';

    /**
     * Status eskalasi follow-up buat mitra ini SETELAH baris baru ini
     * dicatat, DI TAHAP INI — all-time per tahap, gak reset bulanan:
     * follow-up ke-1 "FU 1", ke-2 "FU 2", ke-3 dan seterusnya "FU 3" (yang
     * otomatis bikin mitra ini masuk status Red Zone, lihat
     * mitraIdsSedangRedZone()). KECUALI mitra ini sudah pernah "lulus" dari
     * Red Zone di tahap ini (belanja lagi sesudahnya) ATAU di-reset manual
     * (tombol "Reset FU") — follow-up SESUDAH titik itu dihitung dari 1
     * lagi (siklus baru).
     */
    public static function statusUntukFollowupBaru(int $mitraId, string $tahap): string
    {
        $n = self::hitungFollowupSiklusBerjalan($mitraId, $tahap) + 1;

        return match (true) {
            $n === 1 => 'FU 1',
            $n === 2 => 'FU 2',
            default => self::STATUS_PEMICU_RED_ZONE,
        };
    }

    /**
     * Bikin 1 baris log Red Zone MANUAL (tombol, bukan hitungan FU) —
     * dipicu GS yang udah yakin duluan mitra gak mau diprofiling/lanjut,
     * gak perlu nunggu FU3. Wajib ada bukti_chat (sudah divalidasi &
     * disimpan ke storage oleh controller sebelum method ini dipanggil).
     */
    public static function buatRedZoneManual(int $mitraId, string $tahap, int $userId, string $buktiChatPath, ?string $catatan): self
    {
        $tanggal = now();

        return self::create([
            'tanggal_fu' => $tanggal,
            'minggu' => WeekPeriod::resolveWeek($tanggal),
            'mitra_id' => $mitraId,
            'tahap' => $tahap,
            'user_id' => $userId,
            'status_followup' => self::STATUS_RED_ZONE_MANUAL,
            'bukti_chat' => $buktiChatPath,
            'catatan' => $catatan,
        ]);
    }

    /**
     * Jumlah follow-up di siklus eskalasi yang BERJALAN SEKARANG, DI TAHAP
     * INI. Default-nya all-time (semua baris tahap ini), TAPI restart dari
     * 0 kalau ada titik batas siklus: mitra ini pernah kena Red Zone
     * (otomatis maupun manual) di tahap ini dan sesudahnya belanja lagi
     * ("lulus"), ATAU ada baris Reset manual (tombol "Reset FU" Set Up
     * LMS, 2026-12-02) — follow-up SEBELUM titik batas TERAKHIR (mana pun
     * yang paling baru) gak dihitung lagi. Baris Reset sendiri BUKAN
     * follow-up beneran, gak ikut dihitung.
     */
    private static function hitungFollowupSiklusBerjalan(int $mitraId, string $tahap): int
    {
        $logs = self::where('mitra_id', $mitraId)->where('tahap', $tahap)
            ->orderBy('tanggal_fu')->orderBy('id')->get(['tanggal_fu', 'status_followup']);

        if ($logs->isEmpty()) {
            return 0;
        }

        // Baris Reset dipotong berdasarkan URUTAN, bukan tanggal -- follow-up
        // yang dicatat di hari yang SAMA sesudah Reset/Pulihkan tetap
        // kehitung (2026-12-04, sebelumnya kelewat jadi "FU 1" dobel).
        $posisiReset = $logs->keys()->filter(fn ($i) => $logs[$i]->status_followup === self::STATUS_RESET_MANUAL)->last();
        if ($posisiReset !== null) {
            $logs = $logs->slice($posisiReset + 1);
        }

        $tanggalLulusTerakhir = $logs
            ->filter(fn ($l) => self::adalahPemicuRedZone($l->status_followup) && self::sudahBelanjaSetelah($mitraId, $l->tanggal_fu))
            ->last()?->tanggal_fu;

        return $tanggalLulusTerakhir === null
            ? $logs->count()
            : $logs->filter(fn ($l) => $l->tanggal_fu->gt($tanggalLulusTerakhir))->count();
    }

    /**
     * Bikin 1 baris penanda Reset manual (tombol "Reset FU" Set Up LMS) --
     * dipakai GS begitu mitra pindah ke langkah LMS berikutnya, biar jatah
     * follow-up (3x per langkah) mulai dari 1 lagi. Histori follow-up
     * SEBELUM reset ini TETAP tersimpan (gak dihapus), cuma gak ikut
     * dihitung lagi di siklus berjalan berikutnya.
     */
    public static function buatResetManual(int $mitraId, string $tahap, int $userId, ?string $catatan): self
    {
        // Penanda ini harus jadi log TERAKHIR -- kalau ada follow-up yang
        // tanggalnya kecatat di masa depan, ikut tanggal itu.
        $tanggalLogTerakhir = self::where('mitra_id', $mitraId)->where('tahap', $tahap)->max('tanggal_fu');
        $tanggal = $tanggalLogTerakhir ? now()->max(Carbon::parse($tanggalLogTerakhir)) : now();

        return self::create([
            'tanggal_fu' => $tanggal,
            'minggu' => WeekPeriod::resolveWeek($tanggal),
            'mitra_id' => $mitraId,
            'tahap' => $tahap,
            'user_id' => $userId,
            'status_followup' => self::STATUS_RESET_MANUAL,
            'catatan' => $catatan,
        ]);
    }

    private static function adalahPemicuRedZone(string $status): bool
    {
        return in_array($status, [self::STATUS_PEMICU_RED_ZONE, self::STATUS_RED_ZONE_MANUAL], true);
    }

    private static function sudahBelanjaSetelah(int $mitraId, Carbon $tanggal): bool
    {
        return DB::table('orders')
            ->where('mitra_id', $mitraId)
            ->whereDate('tanggal_order', '>', $tanggal)
            ->exists();
    }

    /**
     * Follow-up TERAKHIR per mitra DI TAHAP INI (cuma yang statusnya
     * pemicu Red Zone — "FU 3" otomatis ATAU "Red Zone" manual) — basis
     * buat mitraIdsSedangRedZone()/partisiRedZoneBelanja() di bawah.
     *
     * @return \Illuminate\Support\Collection<int, self> mitra_id => log terakhir
     */
    private static function redZoneMitraTerakhir(string $tahap): Collection
    {
        return self::where('tahap', $tahap)
            ->orderBy('tanggal_fu')->orderBy('id')
            ->get(['mitra_id', 'tanggal_fu', 'status_followup'])
            ->groupBy('mitra_id')
            ->map(fn ($logs) => $logs->last())
            ->filter(fn ($log) => self::adalahPemicuRedZone($log->status_followup));
    }

    /**
     * Pisahkan mitra yang follow-up terakhirnya (di tahap ini) Red Zone
     * jadi 2: yang BELUM belanja lagi (masih Red Zone, dikecualikan dari
     * follow-up baru) dan yang SUDAH belanja lagi (lulus, balik ke
     * pencarian + muncul di notifikasi). $latestResolvedAt = tanggal order
     * ter-baru di antara yang "lulus", dipakai notifikasi buat nentuin
     * unread/gak.
     *
     * @return array{belum: \Illuminate\Support\Collection<int,int>, sudah: \Illuminate\Support\Collection<int,int>, latestResolvedAt: ?Carbon}
     */
    public static function partisiRedZoneBelanja(string $tahap): array
    {
        $redZoneMitra = self::redZoneMitraTerakhir($tahap);

        if ($redZoneMitra->isEmpty()) {
            return ['belum' => collect(), 'sudah' => collect(), 'latestResolvedAt' => null];
        }

        $ordersByMitra = DB::table('orders')
            ->whereIn('mitra_id', $redZoneMitra->keys())
            ->get(['mitra_id', 'tanggal_order'])
            ->groupBy('mitra_id');

        $belum = collect();
        $sudah = collect();
        $latestResolvedAt = null;

        foreach ($redZoneMitra as $mitraId => $log) {
            $ordersSetelah = ($ordersByMitra->get($mitraId) ?? collect())
                ->map(fn ($o) => Carbon::parse($o->tanggal_order))
                ->filter(fn ($d) => $d->gt($log->tanggal_fu));

            if ($ordersSetelah->isNotEmpty()) {
                $sudah->push($mitraId);
                $maxDate = $ordersSetelah->max();
                if (! $latestResolvedAt || $maxDate->gt($latestResolvedAt)) {
                    $latestResolvedAt = $maxDate;
                }
            } else {
                $belum->push($mitraId);
            }
        }

        return ['belum' => $belum->values(), 'sudah' => $sudah->values(), 'latestResolvedAt' => $latestResolvedAt];
    }

    /**
     * Mitra yang SEKARANG masih Red Zone DI TAHAP INI (follow-up
     * terakhirnya di tahap itu Red Zone -- otomatis FU3 atau manual --
     * belum belanja lagi) — dipakai buat ngecualikan dari pencarian mitra
     * follow-up BARU, dan (khusus tahap Profiling) dari daftar menu Follow
     * Up Development sama sekali.
     */
    public static function mitraIdsSedangRedZone(string $tahap): Collection
    {
        return self::partisiRedZoneBelanja($tahap)['belum'];
    }

    /**
     * Histori log + status sedang-Red-Zone buat sekumpulan mitra DI TAHAP
     * INI — satu tempat yang dipakai bareng oleh controller-controller
     * yang nampilin chip FU (DevelopmentFollowupLogController,
     * SetUpLmsController, StandInLineController), biar gak duplikat query.
     *
     * @param  Collection<int,int>  $mitraIds
     * @return array{logsByMitra: Collection, sedangRedZone: Collection}
     */
    public static function historiDanRedZone(Collection $mitraIds, string $tahap): array
    {
        $logsByMitra = self::whereIn('mitra_id', $mitraIds)->where('tahap', $tahap)
            ->orderBy('tanggal_fu')->orderBy('id')
            ->get()
            ->groupBy('mitra_id');

        return [
            'logsByMitra' => $logsByMitra,
            'sedangRedZone' => self::mitraIdsSedangRedZone($tahap),
        ];
    }
}
