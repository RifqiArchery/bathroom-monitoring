# Bathroom Monitoring

![Laravel 13](https://img.shields.io/badge/Laravel-13-FF2D20?logo=laravel&logoColor=white)
![PHP 8.4+](https://img.shields.io/badge/PHP-8.4%2B-777BB4?logo=php&logoColor=white)
![SQLite](https://img.shields.io/badge/SQLite-003B57?logo=sqlite&logoColor=white)
![ESP8266](https://img.shields.io/badge/ESP8266-Wemos%20D1%20Mini-E7352C?logo=espressif&logoColor=white)

Sistem IoT untuk memantau ketersediaan kamar mandi. Sensor magnet di pintu membaca status buka/tutup, Wemos D1 Mini mengirimnya ke server Laravel lewat Wi-Fi, dan dashboard web menampilkannya.

![Tampilan dashboard Bathroom Monitoring](docs/images/dashboard.png)

## Daftar isi

- [Fitur](#fitur)
- [Cara kerja](#cara-kerja)
- [Kebutuhan sistem](#kebutuhan-sistem)
- [Instalasi server](#instalasi-server)
- [Pemasangan perangkat](#pemasangan-perangkat)
- [Penggunaan API](#penggunaan-api)
- [Struktur proyek](#struktur-proyek)
- [Fungsi utama](#fungsi-utama)
- [Pengujian](#pengujian)
- [Keamanan dan keterbatasan](#keamanan-dan-keterbatasan)

## Fitur

- Status **DIGUNAKAN**, **TERSEDIA**, atau **OFFLINE** untuk setiap kamar mandi, diperbarui setiap 5 detik.
- Perkiraan persentase baterai perangkat, berwarna merah mulai 20% ke bawah.
- Tambah, edit, dan hapus kamar mandi langsung dari dashboard.
- Wi-Fi, alamat server, dan token perangkat diatur lewat portal di ponsel, tanpa mengunggah ulang firmware.
- API dengan Bearer token dan dokumentasi Swagger.

## Cara kerja

```mermaid
flowchart LR
    A[Reed switch<br/>di pintu] --> B[Wemos D1 Mini<br/>ESP8266]
    C[Baterai] --> B
    B -- "POST /api/bathroom/update<br/>JSON + Bearer token" --> D[Laravel]
    D <--> E[(SQLite)]
    F[Dashboard web] -- "GET /api/bathroom/status<br/>setiap 5 detik" --> D
```

1. Perangkat membaca posisi pintu dan tegangan baterai.
2. Data dikirim saat perangkat menyala, saat pintu berubah, dan setiap 60 detik.
3. Laravel memvalidasi data, memeriksa token, lalu mencocokkan `device_code`.
4. Status pintu diubah menjadi status hunian dan disimpan ke database.
5. Dashboard mengambil status terbaru setiap 5 detik.

| Kondisi | Tampilan |
|---|---|
| Pintu tertutup | DIGUNAKAN |
| Pintu terbuka | TERSEDIA |
| Belum ada data, atau data terakhir berumur 90 detik atau lebih | OFFLINE |

Sistem membaca posisi pintu, bukan keberadaan orang. Kamar mandi kosong yang pintunya tertutup tetap tampil DIGUNAKAN.

## Kebutuhan sistem

### Server

| Kebutuhan | Versi | Keterangan |
|---|---|---|
| PHP | 8.4.1 atau lebih baru | Dibutuhkan oleh paket di `composer.lock` |
| Ekstensi PHP | – | `pdo_sqlite`, `mbstring`, `openssl`, `fileinfo`, `dom`, `xml` |
| Composer | 2.x | Memasang paket PHP |
| Git | – | Mengunduh proyek |

Daftar paket PHP ada di `composer.json` dan dipasang otomatis oleh `composer install`. Node.js tidak diperlukan karena dashboard tidak memakai proses build.

### Perangkat keras (per pintu)

| Komponen | Jumlah | Keterangan |
|---|---|---|
| Wemos D1 Mini (ESP8266) | 1 | Hanya mendukung Wi-Fi 2,4 GHz |
| Reed switch tipe NO dan magnet | 1 set | Sensor pintu |
| Push button | 1 | Membuka portal konfigurasi |
| Resistor 100K | 2 | Pembagi tegangan baterai |
| Kapasitor 100nF | 1 | Menstabilkan pembacaan A0 |
| Baterai AA NiMH | 2 | Dipasang seri |
| Regulator/boost 3,3 V | 1 | Harus kuat menangani lonjakan arus Wi-Fi |

### Perangkat lunak untuk firmware

| Kebutuhan | Versi yang digunakan |
|---|---|
| Arduino IDE | – |
| Board package `esp8266` | 3.1.2 |
| Library `WiFiManager` oleh tzapu | 2.0.17 |

## Instalasi server

**1. Unduh proyek dan pasang paket**

```bash
git clone https://github.com/RifqiArchery/bathroom-monitoring.git
cd bathroom-monitoring
composer install
```

**2. Siapkan konfigurasi**

Windows (PowerShell):

```powershell
Copy-Item .env.example .env
New-Item database/database.sqlite
```

Linux/macOS:

```bash
cp .env.example .env
touch database/database.sqlite
```

**3. Buat kunci aplikasi dan token perangkat**

```bash
php artisan key:generate
php -r "echo bin2hex(random_bytes(32));"
```

Salin hasil perintah kedua ke `.env`:

```env
BATHROOM_API_TOKEN=token_hasil_perintah_di_atas
```

**4. Buat tabel dan jalankan server**

```bash
php artisan migrate
php artisan serve --host=0.0.0.0 --port=8000
```

`--host=0.0.0.0` diperlukan agar perangkat ESP8266 bisa menjangkau server.

| Halaman | Alamat |
|---|---|
| Dashboard | `http://localhost:8000/bathroom-monitor` |
| Dokumentasi API (Swagger) | `http://localhost:8000/api/documentation` |

## Pemasangan perangkat

### Pengkabelan

| Pin Wemos | Terhubung ke |
|---|---|
| D5 | Reed switch, kaki lain ke GND |
| D7 | Tombol konfigurasi, kaki lain ke GND |
| A0 | Titik tengah pembagi tegangan 100K/100K, dengan 100nF ke GND |
| 3V3 | Keluaran regulator 3,3 V |
| GND | Ground bersama dengan negatif baterai |

> [!WARNING]
> Jangan hubungkan baterai langsung ke A0, dan jangan hubungkan 2×AA langsung ke 3V3 atau VIN.

### Unggah firmware

1. Di Arduino IDE, buka **File → Preferences** dan tambahkan URL board berikut:
   `https://arduino.esp8266.com/stable/package_esp8266com_index.json`
2. Pasang board **esp8266** dan library **WiFiManager** oleh tzapu.
3. Buka `Universal_IoT_Device_Wemos_D1_Mini/Universal_IoT_Device_Wemos_D1_Mini.ino`.
4. Ganti `AP_PASSWORD` dengan kata sandi sendiri, minimal 8 karakter.
5. Pilih board **LOLIN(WEMOS) D1 R2 & mini**, lalu unggah.

### Hubungkan ke server

1. Di dashboard, klik **Tambah Kamar Mandi** dan isi `device_code`, misalnya `ESP8266_BATHROOM_001`.
2. Nyalakan perangkat. Jika Wi-Fi sudah pernah diatur, tahan tombol D7 selama 2 detik untuk membuka portal.
3. Sambungkan ponsel ke Wi-Fi `SETUP`, lalu buka `http://192.168.4.1`.
4. Pilih **Configure WiFi** dan isi:
   - SSID dan kata sandi Wi-Fi
   - **Device ID**: sama persis dengan `device_code`
   - **API URL**: `http://<IP-server>:8000/api/bathroom/update`
   - **API Token**: nilai `BATHROOM_API_TOKEN` dari `.env`
5. Simpan. Serial Monitor (115200 baud) akan menampilkan `[HTTP] 200 (SUCCESS)`.

## Penggunaan API

| Metode | Endpoint | Token | Fungsi |
|---|---|---|---|
| POST | `/api/bathroom/update` | Ya | Menerima data dari perangkat |
| GET | `/api/bathroom/status` | Tidak | Mengambil status semua kamar mandi |

Contoh pengiriman data tanpa perangkat:

```bash
curl -X POST http://localhost:8000/api/bathroom/update \
  -H "Authorization: Bearer <BATHROOM_API_TOKEN>" \
  -H "Accept: application/json" \
  -H "Content-Type: application/json" \
  -d '{"device_code":"ESP8266_BATHROOM_001","door_state":"closed","battery_percent":78}'
```

```json
{
  "success": true,
  "message": "Data kamar mandi berhasil diperbarui",
  "data": {
    "device_code": "ESP8266_BATHROOM_001",
    "door_state": "closed",
    "occupancy_status": "occupied",
    "battery_percent": 78,
    "last_seen_at": "2026-12-29 04:33:20"
  }
}
```

`device_code` harus sudah terdaftar di dashboard. Setelah mengubah anotasi di `app/Docs/OpenApi.php`, perbarui Swagger dengan `php artisan l5-swagger:generate`.

## Struktur proyek

Hanya bagian yang khusus untuk aplikasi ini; sisanya bawaan Laravel.

```text
bathroom-monitoring/
├── app/
│   ├── Docs/OpenApi.php                      # Anotasi dokumentasi Swagger
│   ├── Http/Controllers/Api/
│   │   └── BathroomController.php            # Logika API perangkat dan status
│   └── Models/                               # Bathroom, Device, BathroomLog
├── config/services.php                       # Membaca BATHROOM_API_TOKEN
├── database/migrations/                      # Skema tabel
├── docs/images/                              # Gambar untuk README
├── resources/views/
│   └── bathroom-dashboard.blade.php          # Dashboard (HTML, CSS, JavaScript)
├── routes/
│   ├── api.php                               # Endpoint perangkat dan status
│   └── web.php                               # Dashboard dan tambah/edit/hapus
├── storage/api-docs/api-docs.json            # Hasil generate Swagger
├── Universal_IoT_Device_Wemos_D1_Mini/       # Firmware ESP8266
├── .env.example                              # Contoh konfigurasi
├── DOKUMENTASI.md                            # Dokumentasi teknis lengkap
└── README.md
```

| Tabel | Isi |
|---|---|
| `bathrooms` | Nama, lokasi, status pintu, dan status hunian |
| `devices` | `device_code`, baterai, dan waktu terakhir aktif |
| `bathroom_logs` | Disiapkan untuk riwayat, belum diisi oleh aplikasi |

## Fungsi utama

**Server**

| Lokasi | Fungsi | Tugas |
|---|---|---|
| `BathroomController.php` | `update()` | Memvalidasi data dan token, lalu menyimpan status pintu dan baterai |
| `BathroomController.php` | `status()` | Mengembalikan semua kamar mandi beserta data perangkatnya |
| `routes/web.php` | Route POST, PUT, DELETE | Menambah, mengubah, dan menghapus kamar mandi |

**Dashboard**

| Fungsi | Tugas |
|---|---|
| `loadDashboard()` | Mengambil data, menentukan status OFFLINE, dan menampilkan kartu |
| `openModal()`, `openEditModal()` | Membuka formulir tambah dan edit |
| `parseServerDate()` | Mengubah waktu UTC dari server menjadi waktu browser |

**Firmware**

| Fungsi | Tugas |
|---|---|
| `setup()` | Memuat konfigurasi, menyambung Wi-Fi, mengirim data pertama |
| `loop()` | Memantau pintu, baterai, koneksi Wi-Fi, dan tombol |
| `updateMagneticSensor()` | Membaca reed switch dengan debounce 50 ms |
| `updateBattery()` | Membaca tegangan dan memperkirakan persentase baterai |
| `postTelemetry()` | Mengirim JSON ke server lewat HTTP/HTTPS |
| `loadConfig()`, `saveConfig()` | Membaca dan menyimpan konfigurasi di EEPROM |
| `startManualConfigurationPortal()` | Membuka portal konfigurasi `SETUP` |

## Pengujian

```bash
php artisan test
```

Tes yang tersedia masih contoh bawaan Laravel; API dan dashboard belum memiliki tes otomatis.

## Keamanan dan keterbatasan

- **Belum ada login.** Siapa pun yang bisa menjangkau server dapat melihat, mengubah, dan menghapus data. Gunakan hanya di jaringan lokal tepercaya.
- Untuk produksi, atur `APP_ENV=production`, `APP_DEBUG=false`, dan gunakan HTTPS.
- Firmware belum memvalidasi sertifikat HTTPS (`setInsecure()`).
- Semua perangkat memakai satu token yang sama.
- Persentase baterai hanya perkiraan dan perlu dikalibrasi.

Kalibrasi baterai, skema lengkap, pemecahan masalah, dan daftar masalah yang diketahui ada di [DOKUMENTASI.md](DOKUMENTASI.md).
