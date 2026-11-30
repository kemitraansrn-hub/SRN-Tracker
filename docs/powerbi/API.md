# API Power BI — SRN Tracker

Endpoint read-only untuk Power BI Desktop / Service. Semua di bawah `/api/powerbi/`.

## Ringkas

| Hal | Aturan |
|---|---|
| Kunci | Header `X-API-KEY: <kunci>` **atau** `Authorization: Bearer <kunci>`. Nilai = `POWERBI_API_KEY` di `.env` server. |
| Kunci kosong di server | Semua request ditolak `503`. |
| Kunci salah / tidak ada | `401` |
| Batas | 60 request / menit per IP, lebih dari itu `429`. |
| Periode | `?start_date=YYYY-MM-DD&end_date=YYYY-MM-DD`. Default: awal bulan 11 bulan lalu s/d hari ini (WIB) = 12 bulan kalender. |
| Format | Flat JSON array. Tanggal `YYYY-MM-DD`. Angka Rupiah = number (bukan string). |
| Halaman | Hanya `omset-harian` & `penjualan-produk`: `?page=1&per_page=5000` (maks 10000). Info di header `X-Total-Count`, `X-Total-Pages`, `X-Page`, `X-Per-Page`. Lewat halaman terakhir → `[]`. |
| Data pribadi | Tidak dikirim: no HP/WA, alamat, kecamatan, desa, kodepos. |

## Definisi bisnis

- **Omset** = `orders.total_transaksi`, berdasarkan `tanggal_order`, semua status pembayaran ikut (sama dengan Dashboard).
- **KAE** pada data omset = `orders.kae_code` (sama dengan Dashboard). Kosong → `"-"` ("Tanpa KAE").
- **Segmen** = segmen mitra di menu Special Deal pada kuartal transaksi (deal yang paling baru diinput kalau ada lebih dari satu), sama dengan `SpecialDeal::segmenByMitraId()` di website. Mitra tanpa deal di kuartal itu → `"OTHER"`.
- **Target berlaku** = komit / target / stretch sesuai `tier_dipakai` (default `target`).
- **Omset parsial** (input manual di Dashboard) hanya di `omset-bulanan-info`, tidak bisa dipecah per mitra.
- `penjualan-produk.omset_item` = jumlah subtotal item. Total bisa beda tipis dari omset order (order tanpa rincian item). Untuk angka omset resmi pakai `omset-harian`.

## Contoh pemanggilan

Ganti `https://srn.perusahaan.com` dengan domain asli dan `KUNCI` dengan isi `POWERBI_API_KEY`.

```bash
curl -H "X-API-KEY: KUNCI" "https://srn.perusahaan.com/api/powerbi/omset-harian?start_date=2026-11-01&end_date=2026-11-30"
curl -H "Authorization: Bearer KUNCI" "https://srn.perusahaan.com/api/powerbi/penjualan-produk?page=2&per_page=5000"
```

---

### 1. `GET /api/powerbi/omset-harian` (berhalaman)
1 baris = 1 tanggal × 1 mitra × 1 KAE.

```bash
curl -H "X-API-KEY: KUNCI" "https://srn.perusahaan.com/api/powerbi/omset-harian"
```
```json
[
  {"tanggal":"2026-01-02","mitra_id":36,"kae_code":"B","segmen":"OTHER","jumlah_order":2,"qty":171,"omset":6384200,"diskon":0},
  {"tanggal":"2026-01-02","mitra_id":37,"kae_code":"B","segmen":"OTHER","jumlah_order":1,"qty":40,"omset":2125500,"diskon":0}
]
```

### 2. `GET /api/powerbi/penjualan-produk` (berhalaman)
1 baris = 1 **hari** × 1 mitra × 1 produk (`tanggal` = hari order, `bulan` = awal bulannya). `brand` diambil dari item order dulu (sama dengan Sales Overview), baru master produk kalau kosong. `produk_id` bisa `null` untuk item yang belum ter-mapping ke master produk (nama & brand tetap terisi).

```bash
curl -H "X-API-KEY: KUNCI" "https://srn.perusahaan.com/api/powerbi/penjualan-produk?page=1&per_page=5000"
```
```json
[
  {"tanggal":"2026-01-02","bulan":"2026-01-01","mitra_id":36,"kae_code":"B","segmen":"OTHER","produk_id":224,"produk_nama":"Amura Spotless Radiance Darkspot Treatment","brand":"Amura","qty":10,"omset_item":375214.2,"jumlah_order":1}
]
```

### 3. `GET /api/powerbi/target-mitra`
1 baris = 1 bulan × 1 mitra.

```bash
curl -H "X-API-KEY: KUNCI" "https://srn.perusahaan.com/api/powerbi/target-mitra"
```
```json
[
  {"bulan":"2026-08-01","mitra_id":36,"kae_code":"B","segmen":"REGULER","kategori":null,"komit":16400000,"target":18200000,"stretch":20000000,"tier_dipakai":"komit","target_berlaku":16400000}
]
```

### 4. `GET /api/powerbi/target-kae`
Target run-rate. `level = "perusahaan"` (kae_code `ALL`) adalah target total perusahaan — **jangan dijumlah bersama** baris `level = "kae"`.

```bash
curl -H "X-API-KEY: KUNCI" "https://srn.perusahaan.com/api/powerbi/target-kae"
```
```json
[
  {"bulan":"2026-08-01","level":"perusahaan","kae_code":"ALL","kae_nama":"Perusahaan","target":5800000000},
  {"bulan":"2026-08-01","level":"kae","kae_code":"B","kae_nama":"Dita","target":2900000000}
]
```

### 5. `GET /api/powerbi/omset-bulanan-info`
1 baris per bulan dalam periode (bulan tanpa data tetap muncul dengan 0). Untuk card info.

```bash
curl -H "X-API-KEY: KUNCI" "https://srn.perusahaan.com/api/powerbi/omset-bulanan-info"
```
```json
[
  {"bulan":"2026-10-01","omset_order":6013112620,"omset_parsial":133038260,"omset_total":6146150880}
]
```

### 6. `GET /api/powerbi/mitra` (tanpa filter tanggal)
```json
[
  {"mitra_id":37,"kode_mitra":"REB2025060085","nama":"Jamilah","kota":"Bantul","provinsi":"DI Yogyakarta","kae_code":"B","kae_nama":"Dita","status":"aktif"}
]
```

### 7. `GET /api/powerbi/produk` (tanpa filter tanggal)
```json
[
  {"produk_id":79,"kode_sku":"RG-RDC-20","nama":"Reglow Rice PDRN Brightening Day Cream","brand":"Reglow","kategori":null,"harga":51480,"status":"aktif"}
]
```

### 8. `GET /api/powerbi/kae` (tanpa filter tanggal)
Termasuk baris `"-"` = Tanpa KAE. `target_mitra_aktif` = target mitra aktif per KAE (users.target_mitra_aktif).
```json
[
  {"kae_code":"B","kae_nama":"Dita","target_mitra_aktif":110},
  {"kae_code":"C","kae_nama":"Nindya","target_mitra_aktif":90},
  {"kae_code":"-","kae_nama":"Tanpa KAE","target_mitra_aktif":null}
]
```

### 9. `GET /api/powerbi/reaktivasi-kae`
1 baris = 1 bulan × 1 KAE. Dihitung dengan `SpecialDealPerformanceService::reactivationCandidates()` yang sama dengan kartu Pencapaian KAE di Sales Overview (KAE = `mitra.kae_code`).
```json
[
  {"bulan":"2026-11-01","kae_code":"B","reaktivasi":6,"new_mitra":3}
]
```

## Contoh error

```json
// 401
{"message":"API key tidak valid."}
// 503 (POWERBI_API_KEY kosong di server)
{"message":"API Power BI belum diaktifkan di server."}
// 422
{"message":"The start date field must match the format Y-m-d.","errors":{"start_date":["..."]}}
```

## Hasil uji lokal (2026-11-29, data dump production 29 Nov)

- Total `omset-harian` per bulan Jan–Nov 2026 **sama persis** dengan `SUM(total_transaksi)` per bulan di database.
- `omset-harian` default: 2.133 baris (1 halaman). `penjualan-produk`: 18.623 baris (4 halaman @5000).
- Tanpa kunci / kunci salah → 401; kunci server kosong → 503; >60 request/menit → 429.
