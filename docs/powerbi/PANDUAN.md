# Panduan Dashboard Power BI — SRN Tracker

Dokumen ini merangkum dashboard Power BI SRN Tracker: dari mana angka di tiap
kotak berasal, cara menyalakan di production, dan cara refresh otomatis di
Power BI Service. Detail endpoint API ada di [API.md](API.md).

- Project Power BI: `C:\laragon\www\srn\powerbi\SRN Tracker Dashboard.pbip`
- Halaman yang sudah jadi: **Ringkasan**, **Mitra**, **Produk**, **KAE**
- Status per 30 Nov 2026: API sudah **live di production** (tag terakhir
  `deploy-live-2026-11-30e`), Power BI Desktop sudah diarahkan ke production
  dan angkanya sudah dicocokkan dengan website.

---

## 1. Alur data (gambaran besar)

```
Database website (MySQL)
   │  dibaca oleh PowerBiController (read-only, tanpa data pribadi)
   ▼
API /api/powerbi/*   ← dijaga kunci POWERBI_API_KEY (header X-API-KEY)
   │  dipanggil Power Query lewat fungsi fnApiTabel
   ▼
Tabel di model Power BI  →  Measure (tabel "Ukuran")  →  Visual di halaman
```

Aturan utama: **setiap angka di Power BI harus sama dengan website**. Rumus
measure meniru rumus di `DashboardController` website.

## 2. Tabel di model dan sumber endpoint-nya

| Tabel Power BI | Endpoint | Isi | Ambil berhalaman? |
|---|---|---|---|
| Omset Harian | `omset-harian` | 1 baris = tanggal × mitra × KAE (omset, order, qty, diskon, segmen) | Ya (5.000/halaman) |
| Penjualan Produk | `penjualan-produk` | 1 baris = hari × mitra × produk (qty, omset item, brand dari order) | Ya |
| Target Mitra | `target-mitra` | target komit/target/stretch per mitra per bulan | Tidak |
| Target KAE | `target-kae` | target run-rate per KAE + baris "perusahaan" | Tidak |
| Omset Bulanan Info | `omset-bulanan-info` | omset order + omset parsial per bulan | Tidak |
| Mitra | `mitra` | daftar mitra (nama, kota, provinsi, KAE) | Tidak |
| Produk | `produk` | master produk | Tidak |
| KAE | `kae` | daftar KAE + "Tanpa KAE" + target mitra aktif | Tidak |
| Reaktivasi KAE | `reaktivasi-kae` | 1 baris = bulan × KAE (jumlah reaktivasi, new mitra) | Tidak |
| Kalender | (dibuat di Power BI) | tanggal, bulan, label bulan | — |
| Segmen | (dibuat di Power BI) | PARETO, RTP, REGULER, SPECIAL REGULER, OTHER + urutan | — |
| Wilayah | (dibuat di Power BI) | kunci pencocokan nama provinsi/kota untuk peta | — |
| Status Belanja | (dibuat di Power BI) | Belum Belanja, Kurang Belanja, Mendekati, Tercapai, Over RO + urutan & warna | — |
| Ukuran | (wadah measure) | semua rumus | — |

Periode data: 12 bulan kalender terakhir (termasuk bulan berjalan), dihitung
dari tanggal hari ini (WIB) saat refresh.

## 3. Peta visual → measure → endpoint (halaman Ringkasan)

| Visual di halaman | Measure / kolom yang dipakai | Rumus singkat | Endpoint |
|---|---|---|---|
| Kartu besar **Omset Real** | `SVG KPI Omset` → `Omset Real`, `Omset MoM %` | omset order + omset parsial; MoM dibanding bulan lalu s.d. tanggal yang sama | omset-harian, omset-bulanan-info |
| Kartu **Jumlah Order** | `SVG KPI Order` → `Jumlah Order`, `Order MoM %` | jumlah order; MoM sama seperti di atas | omset-harian |
| Kartu **Mitra Belanja** | `SVG KPI Mitra` → `Mitra Belanja`, `Mitra MoM %` | jumlah mitra berbeda yang belanja | omset-harian |
| Kartu **Rata-rata per Order** | `SVG KPI AOV` → `Rata-rata per Order`, `AOV MoM %` | total omset ÷ jumlah order | omset-harian |
| Panel **Target Real** | `SVG Panel Target` → `Pencapaian Real %`, `Target Run Rate` | (order + parsial) ÷ target run-rate. Tanpa filter KAE = target perusahaan; ada filter KAE = jumlah target KAE | omset-harian, omset-bulanan-info, target-kae |
| Kartu info **Omset Parsial** | `Omset Parsial` | jumlah omset parsial (input manual di Dashboard website) | omset-bulanan-info |
| Kartu info **Order + Parsial** | `Omset Order + Parsial` | total order + parsial per bulan | omset-bulanan-info |
| Tabel **Segmen** (bisa dibuka per mitra) | `Total Omset`, `Pencapaian Target Mitra %`, `SVG Bar Capai` | omset ÷ jumlah target berlaku mitra | omset-harian, target-mitra |
| Tabel **Mitra** | `Total Omset`, `Total Target Mitra`, `Pencapaian Target Mitra %`, `Status Target`, `Warna Status Target`, `SVG Bar Capai` + nama, kota, KAE | status: Tercapai / Belum Tercapai / Tanpa Target | omset-harian, target-mitra, mitra |
| Tabel **Produk** | `Omset Produk`, `Qty Produk` + nama produk, brand | jumlah subtotal item | penjualan-produk |
| Donut **Brand** | `Omset Produk` per brand / produk | — | penjualan-produk |
| Daftar **Brand** | `Omset Produk`, `Porsi Brand %` | omset brand ÷ omset semua brand | penjualan-produk |
| Peta **Provinsi** | `Total Omset` (warna), `Jumlah Order`, `Mitra Belanja` per `Kunci Provinsi` | — | omset-harian, mitra |
| Peta **Kab/Kota** | sama, per `Kunci Kota` | — | omset-harian, mitra |
| Filter **Bulan** | `Kalender[Label Bulan]` | — | — |
| Filter **KAE** | `KAE[kae_nama]` | — | kae |
| Filter **Segmen** | `Segmen[segmen]` | — | — |

Catatan penting soal angka:

- **Omset parsial** hanya angka total perusahaan. Begitu filter KAE, Segmen,
  atau Mitra dipakai, parsial otomatis dianggap 0 (measure `_Parsial Berlaku`),
  jadi kartu Omset Real menampilkan omset order saja.
- **MoM (naik/turun vs bulan lalu)**: kalau bulan yang dipilih masih berjalan,
  bulan lalu dipotong sampai tanggal hari ini (WIB). Sama dengan website.
- **Segmen** diambil dari menu Special Deal per kuartal. Mitra tanpa deal di
  kuartal itu masuk **OTHER**.
- **Omset Produk** bisa beda tipis dari Total Omset, karena ada order tanpa
  rincian item. Angka omset resmi tetap dari Omset Harian.
- Sekitar 151 dari 499 mitra belum punya kota/provinsi di website, jadi tidak
  muncul di peta (tetap terhitung di kartu dan tabel).

## 4. Langkah menyalakan di production

Rincian lengkap (file apa saja, urutan, cara batal) ada di
`deploy/2026-11-30-powerbi-api/DEPLOY.md`. Ringkasnya:

1. Upload 5 file Laravel ke server (route API, controller, middleware, config,
   bootstrap). Tidak ada perubahan database.
2. Tambah baris `POWERBI_API_KEY=` di `.env` server, isi dengan **kunci baru**
   (jangan pakai kunci yang ada di laptop).
3. Bersihkan cache config dan route di server.
4. Cek: buka `https://<domain>/api/powerbi/kae` di browser → harus muncul
   "API key tidak valid." (artinya API hidup dan terkunci).

## 5. Arahkan Power BI Desktop ke production

1. Tutup Power BI Desktop kalau sedang terbuka.
2. Buka `C:\laragon\www\srn\powerbi\SRN Tracker Dashboard.pbip`
   (file `.pbip`, bukan `.pbix` lama).
3. Di menu atas klik **Home → Transform data → Edit parameters**.
4. Isi **BaseUrl** dengan alamat website production (pakai `https://`,
   tanpa garis miring di akhir) dan **ApiKey** dengan kunci baru dari langkah 4.2.
5. Klik **OK**, lalu **Apply changes** → **Refresh**.
6. Cocokkan angka Omset bulan ini dengan kartu MTD di Dashboard website.

Kunci API tersimpan di file `definition/expressions.tmdl`, yang sengaja tidak
ikut ke GitHub (sudah ada di `.gitignore`).

## 6. Publish dan refresh otomatis di Power BI Service

Butuh akun kerja/sekolah Microsoft (akun Gmail tidak bisa). Untuk membagikan
ke orang lain, pengirim dan penerima perlu lisensi Power BI Pro; kalau cuma
dilihat sendiri di **My workspace**, akun gratis cukup.

0. Pastikan Power BI Desktop sudah login pakai akun kerja: lihat pojok kanan
   atas Desktop, kalau masih tulisan **Sign in**, klik lalu masuk dengan akun
   kerja. Lalu klik **Refresh** sekali dan simpan (**File → Save**).
1. Di Power BI Desktop klik **Home → Publish**, pilih **My workspace**
   (atau workspace tim), tunggu sampai muncul "Success".
2. Buka https://app.powerbi.com → **My workspace** → cari model semantik
   **SRN Tracker Dashboard** → klik **…** → **Settings**.
3. Bagian **Data source credentials** → **Edit credentials** pada sumber Web:
   - Authentication method: **Anonymous** (kunci sudah dikirim lewat header)
   - Privacy level: **Organizational**
   - Centang **Skip test connection** kalau tombol Sign in gagal
4. Bagian **Parameters**: pastikan BaseUrl = domain production dan ApiKey = kunci baru.
5. Bagian **Refresh** → nyalakan **Configure a refresh schedule**, zona waktu
   **(UTC+07:00) Bangkok, Hanoi, Jakarta**, tambah jam refresh (akun Pro maks
   8 kali sehari; saran: 07:00, 12:00, 17:00).
6. Klik **Apply**, lalu **Refresh now** sekali untuk tes.

Tidak perlu gateway, karena API bisa diakses publik lewat HTTPS.

Setelah publish, laporan bisa dibuka di https://app.powerbi.com → **My workspace**
→ laporan **SRN Tracker Dashboard** (bisa juga dari aplikasi Power BI di HP).
Kalau nanti rumus atau halaman diubah di Desktop, cukup **Publish** lagi ke
workspace yang sama dan pilih **Replace**; jadwal refresh tetap tersimpan, tapi
cek ulang **Data source credentials** kalau muncul tanda peringatan.

Kalau refresh gagal:

| Pesan | Artinya | Solusi |
|---|---|---|
| 401 / "API key tidak valid" | Kunci di parameter beda dengan `.env` server | Samakan ApiKey |
| 503 / "belum diaktifkan" | `POWERBI_API_KEY` di server kosong | Isi `.env`, bersihkan cache config |
| 429 | Lebih dari 60 panggilan per menit | Tunggu 1 menit, jangan refresh berkali-kali |
| "dynamic data source" | Alamat API dirakit dinamis | Tidak terjadi di model ini (BaseUrl tetap + RelativePath). Jangan ubah fungsi fnApiTabel |

## 7. Kalau mau menambah halaman atau mengubah rumus

- Tutup Power BI Desktop dulu sebelum file di folder `powerbi/` diedit.
- Rumus (measure) ada di `definition/tables/Ukuran.tmdl`. Ubah per measure,
  jangan bikin ulang seluruh model.
- Setiap rumus baru wajib dicocokkan dengan rumus yang sama di website.
- Measure tiap halaman dikelompokkan per folder (`Halaman Mitra`, `Halaman Produk`,
  `Halaman KAE`) di tabel Ukuran.

## 8. Halaman Mitra

Meniru menu **Weekly Plan** di website.

| Visual | Measure | Rumus | Sumber |
|---|---|---|---|
| 5 kartu | `SVG Kartu Weekly Plan / Belanja / Belum Belanja / Tercapai / Omset Order` | Weekly Plan = mitra aktif yang punya target **atau** order di bulan itu (= `WeeklyPlanController::rosterMitraIds`) | target-mitra, omset-harian, mitra |
| Donut / tabel **Status Belanja** | `Status Belanja`, `Warna Status Belanja`, `Jumlah Mitra per Status` | omset ÷ target berlaku mitra, aturannya sama dengan `AchievementStatus::resolveWeeklyPlan` | target-mitra, omset-harian |
| % vs bulan lalu | `Omset Order MoM %` | omset **order saja** (tanpa parsial), dibanding bulan lalu s.d. tanggal yang sama | omset-harian |

- Mitra yang belanja tapi tidak punya target dihitung **Tercapai** (sama dengan website).
- Cara cek di website: menu Weekly Plan → filter **Status Pencapaian**.
- Angka di menu Komit Tracker memang beda, karena dasar dan daftar mitranya lain.

## 9. Halaman Produk

| Visual | Measure | Rumus | Sumber |
|---|---|---|---|
| 5 kartu | `SVG Kartu Omset Produk / Qty Produk / SKU Terjual / Mitra Pembeli / SKU Belum Terjual` | omset = jumlah subtotal item (= omset order, tanpa parsial); % vs bulan lalu s.d. tanggal yang sama (`_Batas Hari MTD`, sama dengan DashboardController) | penjualan-produk, produk |
| Donut **Porsi Brand** | `Omset Produk` per brand | brand dari item order, sama dengan SalesOverviewController::buildBrandSegments() | penjualan-produk |
| **Top 10 Produk** | `Omset Produk` | filter Top N 10 | penjualan-produk |
| **Tren 6 Bulan** | `Omset Produk` per brand, filter `_Tren 6 Bulan` = 1 | tidak ikut slicer Bulan | penjualan-produk |
| Tabel **Semua Produk** | qty/omset + bulan lalu + MoM, `Kontribusi Produk %`, `Harga Rata-rata`, `Mitra Pembeli` | kontribusi = omset produk ÷ omset semua produk terpilih | penjualan-produk |

`SKU Aktif Belum Terjual` = produk berstatus aktif di master (ikut slicer Brand) yang qty-nya kosong di periode/filter terpilih.

## 10. Halaman KAE

Meniru kartu **Pencapaian KAE** dan **Kontribusi KAE** di menu Sales Overview
website (`SalesOverviewController::buildKaeAchievements` dan
`buildKaeContribSegments`). Halaman ini otomatis menyembunyikan baris
"Tanpa KAE" (filter halaman `kae_code` bukan `-`).

| Visual | Measure | Rumus | Sumber |
|---|---|---|---|
| Kartu **Omset KAE** | `SVG Kartu Omset KAE` → `Total Omset`, `Omset Order MoM %` | omset order (tanpa parsial) milik KAE; KAE diambil dari order | omset-harian |
| Kartu **Target KAE** | `SVG Kartu Target KAE` → `Target Run Rate KAE`, `Sisa Target KAE` | jumlah target run-rate level KAE saja (target perusahaan tidak ikut); sisa = target − omset (minimal 0) | target-kae |
| Kartu **Pencapaian** | `SVG Kartu Pencapaian KAE` → `Pencapaian KAE %` | omset ÷ target run-rate KAE | omset-harian, target-kae |
| Kartu **Mitra Aktif** | `SVG Kartu Mitra Aktif KAE` → `Mitra Belanja`, `Target Mitra Aktif`, `Mitra Aktif KAE %` | mitra yang order bulan itu ÷ target mitra aktif KAE | omset-harian, kae |
| Kartu **Reaktivasi** | `SVG Kartu Reaktivasi KAE` → `Reaktivasi`, `New Mitra` | dihitung server dengan `SpecialDealPerformanceService::reactivationCandidates` (KAE = KAE di data mitra) | reaktivasi-kae |
| Tabel **Pencapaian per KAE** | nama KAE, `Total Omset`, `Target Run Rate KAE`, `Pencapaian KAE %`, `SVG Bar Capai KAE`, `Sisa Target KAE`, `Omset Order MoM %`, `Mitra Belanja`, `Target Mitra Aktif`, `Mitra Aktif KAE %`, `Reaktivasi`, `New Mitra` | bar hijau kalau ≥ 100%, oranye kalau belum | semua di atas |
| Donut **Kontribusi Omset per KAE** | `Total Omset` per KAE (`Kontribusi KAE %`) | omset KAE ÷ omset semua KAE terpilih | omset-harian |
| Kolom **Tren Omset 6 Bulan** | `Total Omset` per bulan per KAE | 6 bulan terakhir | omset-harian |
| Garis **% Pencapaian 6 Bulan** | `Pencapaian KAE %` per bulan per KAE | 6 bulan terakhir | omset-harian, target-kae |
| Filter **Bulan**, **KAE** | `Kalender[Label Bulan]`, `KAE[kae_nama]` | — | — |

Catatan penting soal angka:

- **Omset** pakai KAE yang tercatat di order (`orders.kae_code`), sedangkan
  **Reaktivasi/New Mitra** pakai KAE di data mitra (`mitra.kae_code`). Ini sama
  dengan website, jadi kalau mitra pindah KAE, omset lamanya tetap ikut KAE lama.
- **Target Mitra Aktif** diambil dari data user KAE di website (bukan per bulan),
  jadi nilainya sama untuk semua bulan.
- Target run-rate diisi di website per bulan. Kalau target KAE bulan itu belum
  diisi, kolom Pencapaian dan Sisa kosong.
- Cara cek di website: menu **Sales Overview** → kartu Pencapaian KAE (bulan sama).
  Uji 30 Nov 2026: target 3M per KAE, Dita 118,7%, Nindya 86,9% — sama dengan website.
