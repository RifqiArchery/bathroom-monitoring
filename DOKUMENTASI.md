# Dokumentasi Bathroom Monitor

Sistem pemantau ketersediaan kamar mandi. Setiap pintu dipasangi Wemos D1 Mini (ESP8266) dengan sensor magnet (reed switch). Perangkat mengirim status pintu dan baterai ke server Laravel dalam format JSON, lalu dashboard web menampilkannya.

Diperiksa terhadap kode pada 29 Desember 2026.

## Daftar isi

1. [Gambaran sistem](#1-gambaran-sistem)
2. [Teknologi dan versi](#2-teknologi-dan-versi)
3. [Struktur file](#3-struktur-file)
4. [Instalasi server Laravel](#4-instalasi-server-laravel)
5. [Database](#5-database)
6. [API perangkat dan format JSON](#6-api-perangkat-dan-format-json)
7. [Route web dan dashboard](#7-route-web-dan-dashboard)
8. [Perangkat keras dan pinout ESP8266](#8-perangkat-keras-dan-pinout-esp8266)
9. [Firmware](#9-firmware)
10. [Memasang perangkat baru](#10-memasang-perangkat-baru)
11. [Pemecahan masalah](#11-pemecahan-masalah)
12. [Keterbatasan dan masalah yang diketahui](#12-keterbatasan-dan-masalah-yang-diketahui)
13. [Keamanan sebelum produksi](#13-keamanan-sebelum-produksi)

---

## 1. Gambaran sistem

```text
 Reed switch ─┐
 Baterai ─────┼─► Wemos D1 Mini ──Wi-Fi──► POST /api/bathroom/update ──► Laravel ──► SQLite
 Tombol ──────┘    (ESP8266)               JSON + Bearer token                         │
                                                                                      │
 Browser  ◄── /bathroom-monitor ◄── GET /api/bathroom/status (setiap 5 detik) ◄────────┘
```

Alur data:

1. ESP8266 membaca reed switch. Pintu tertutup menjadi `closed`, pintu terbuka menjadi `open`.
2. Data dikirim saat perangkat menyala, saat status pintu berubah, dan setiap 60 detik (heartbeat).
3. Laravel memvalidasi JSON, memeriksa token, lalu mencari perangkat berdasarkan `device_code`.
4. Laravel menerjemahkan status pintu menjadi status hunian dan menyimpannya.
5. Dashboard mengambil status terbaru setiap 5 detik.

| `door_state` | `occupancy_status` | Tampilan dashboard |
|---|---|---|
| `closed` | `occupied` | DIGUNAKAN |
| `open` | `vacant` | TERSEDIA |
| `unknown` (belum pernah ada data) | `unknown` | OFFLINE |
| apa pun, tetapi data terakhir berumur 90 detik atau lebih | tidak berubah di database | OFFLINE |

> Sistem hanya mendeteksi posisi pintu, bukan keberadaan orang. Kamar mandi kosong yang pintunya tertutup akan tampil DIGUNAKAN.

## 2. Teknologi dan versi

| Bagian | Teknologi | Versi terpasang |
|---|---|---|
| Backend | Laravel | 13.48.0 |
| Bahasa | PHP | 8.6.1 (minimum 8.4.1, mengikuti `composer.lock`) |
| Database | SQLite | file `database/database.sqlite` |
| Frontend | Blade, CSS, dan JavaScript biasa | tanpa proses build |
| Board | Wemos D1 Mini (ESP8266) | core ESP8266 3.1.2 |
| Library Wi-Fi | WiFiManager (tzapu) | 2.0.17 |
| Pengujian | PHPUnit | 12.5.50 |

Laravel Sanctum juga terpasang, tetapi **tidak dipakai** untuk autentikasi perangkat. Vite dan Tailwind ada dari kerangka bawaan; dashboard tidak memakainya, sehingga `npm install` tidak wajib.

## 3. Struktur file

Hanya file yang relevan yang ditampilkan. Sisanya bawaan Laravel.

```text
bathroom-monitor/
├── app/
│   ├── Docs/OpenApi.php                  # Anotasi Swagger
│   ├── Http/Controllers/Api/
│   │   └── BathroomController.php        # Logika API: update() dan status()
│   └── Models/
│       ├── Bathroom.php                  # Model kosong, belum dipakai
│       ├── BathroomLog.php               # Model kosong, belum dipakai
│       ├── Device.php                    # Model kosong, belum dipakai
│       └── User.php                      # Bawaan Laravel
├── bootstrap/app.php                     # Pendaftaran route; error api/* selalu JSON
├── config/
│   ├── app.php                           # Zona waktu: UTC
│   └── services.php                      # Membaca BATHROOM_API_TOKEN dari .env
├── database/
│   ├── database.sqlite                   # File database
│   └── migrations/
│       ├── ..._create_bathrooms_table.php
│       ├── ..._create_devices_table.php
│       └── ..._create_bathroom_logs_table.php
├── resources/views/
│   ├── bathroom-dashboard.blade.php      # Dashboard (HTML + CSS + JS satu file)
│   └── welcome.blade.php                 # Halaman bawaan Laravel di "/"
├── routes/
│   ├── api.php                           # Route untuk ESP8266 dan status
│   └── web.php                           # Dashboard serta tambah/edit/hapus
├── tests/                                # Hanya contoh tes bawaan
├── Universal_IoT_Device_Wemos_D1_Mini/
│   └── Universal_IoT_Device_Wemos_D1_Mini.ino   # Firmware ESP8266
├── .env                                  # Konfigurasi dan token (rahasia)
├── .env.example                          # Contoh konfigurasi
└── DOKUMENTASI.md                        # Dokumen ini
```

Controller dan `routes/web.php` mengakses database lewat `DB::table(...)`, bukan lewat model Eloquent.

## 4. Instalasi server Laravel

Perintah berikut untuk PowerShell, dijalankan dari folder proyek.

```powershell
composer install
Copy-Item .env.example .env          # lewati jika .env sudah ada
php artisan key:generate             # hanya untuk instalasi baru
New-Item database/database.sqlite    # lewati jika file sudah ada
```

Buat token acak:

```powershell
php -r "echo bin2hex(random_bytes(32));"
```

Isi nilainya di `.env`:

```env
BATHROOM_API_TOKEN=isi_dengan_token_acak
```

Buat tabel, lalu jalankan server:

```powershell
php artisan migrate
php artisan serve --host=0.0.0.0 --port=8000
```

`--host=0.0.0.0` wajib agar ESP8266 dapat menjangkau server. Tanpa opsi itu, server hanya bisa diakses dari komputer itu sendiri.

- Dashboard: `http://localhost:8000/bathroom-monitor`
- Dari perangkat lain: `http://<IP-komputer>:8000/bathroom-monitor`. IP dapat dilihat dengan `ipconfig`.

Jika konfigurasi pernah di-cache, jalankan `php artisan config:clear` setelah mengubah `.env`.

## 5. Database

```text
bathrooms 1 ──── n devices
bathrooms 1 ──── n bathroom_logs n ──── 0..1 devices
```

Skema mengizinkan beberapa perangkat per kamar mandi, tetapi aplikasi selalu membuat tepat satu.

### `bathrooms`

| Kolom | Tipe | Keterangan |
|---|---|---|
| `id` | bigint | Primary key |
| `name` | string | Nama kamar mandi |
| `code` | string, unik | Dibuat otomatis: `BATH-` + 12 karakter acak |
| `location` | string, nullable | Lokasi |
| `door_state` | string | `unknown` (awal), `open`, `closed` |
| `occupancy_status` | string | `unknown` (awal), `vacant`, `occupied` |
| `last_changed_at` | timestamp, nullable | Waktu terakhir status pintu berubah |
| `created_at`, `updated_at` | timestamp | |

### `devices`

| Kolom | Tipe | Keterangan |
|---|---|---|
| `id` | bigint | Primary key |
| `bathroom_id` | foreign key | Ikut terhapus bila kamar mandi dihapus |
| `device_code` | string, unik | Harus sama persis dengan Device ID di firmware |
| `api_token_hash` | string | SHA-256 token global. Kolom lama, tidak dipakai saat autentikasi |
| `last_seen_at` | timestamp, nullable | Waktu data terakhir diterima (UTC) |
| `battery_percent` | tinyint, nullable | 0–100 |
| `is_active` | boolean | `true` secara default. Bila `false`, data perangkat ditolak |
| `created_at`, `updated_at` | timestamp | |

### `bathroom_logs`

Berisi `bathroom_id`, `device_id`, `door_state`, `occupancy_status`, `battery_percent`, dan timestamp. Tabel ini disiapkan untuk riwayat, tetapi **belum ada kode yang mengisinya**.

## 6. API perangkat dan format JSON

### `POST /api/bathroom/update`

Dipanggil oleh ESP8266.

**Header**

```http
Content-Type: application/json
Accept: application/json
Authorization: Bearer <BATHROOM_API_TOKEN>
```

**JSON yang dikirim ESP8266**

```json
{
  "device_code": "ESP8266_BATHROOM_001",
  "door_state": "closed",
  "battery_percent": 78
}
```

| Field | Tipe | Wajib | Aturan | Sumber di firmware |
|---|---|---|---|---|
| `device_code` | string | Ya | Harus terdaftar dan aktif | `config.deviceId` |
| `door_state` | string | Ya | `open` atau `closed` | Reed switch di D5 |
| `battery_percent` | integer | Tidak | 0–100. Bila tidak dikirim, nilai di database menjadi `null` | A0, hasil estimasi |

Tegangan baterai, status baterai (`NORMAL`/`LOW`/`CRITICAL`), nama perangkat, dan lokasi **tidak dikirim**. Nilai itu hanya ada di perangkat dan Serial Monitor. Nama dan lokasi di dashboard berasal dari database.

**Respons berhasil, 200**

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

**Respons gagal**

| Kode | Penyebab | `message` |
|---|---|---|
| 401 | Token salah, kosong, atau belum diatur di server | `API token tidak valid atau belum dikonfigurasi.` |
| 401 | `device_code` tidak terdaftar atau nonaktif | `Device Code tidak terdaftar atau perangkat tidak aktif.` |
| 405 | Metode selain POST | `The GET method is not supported for route ...` |
| 422 | Isi JSON tidak valid | Lihat contoh berikut |

```json
{
  "message": "The selected door state is invalid. (and 1 more error)",
  "errors": {
    "door_state": ["The selected door state is invalid."],
    "battery_percent": ["The battery percent field must not be greater than 100."]
  }
}
```

Validasi berjalan sebelum pemeriksaan token. JSON yang salah menghasilkan 422 walaupun tokennya juga salah.

**Uji tanpa perangkat (PowerShell)**

```powershell
$token = "isi_token_anda"
$body = @{ device_code = "ESP8266_BATHROOM_001"; door_state = "closed"; battery_percent = 78 } | ConvertTo-Json

Invoke-RestMethod -Method Post -Uri "http://localhost:8000/api/bathroom/update" `
  -Headers @{ Authorization = "Bearer $token"; Accept = "application/json" } `
  -ContentType "application/json" -Body $body
```

Perintah ini mengubah data sungguhan, jadi gunakan `device_code` khusus pengujian.

### `GET /api/bathroom/status`

Dipakai dashboard. Tidak memerlukan token.

```json
{
  "success": true,
  "data": [
    {
      "id": 1,
      "name": "Kamar Mandi Lantai 1",
      "code": "BATH-A1B2C3D4E5F6",
      "location": "Gedung Utama",
      "door_state": "closed",
      "occupancy_status": "occupied",
      "device_code": "ESP8266_BATHROOM_001",
      "battery_percent": 78,
      "last_seen_at": "2026-12-29 04:33:20"
    }
  ]
}
```

`last_seen_at` memakai UTC tanpa penanda zona waktu. Dashboard menambahkan `Z` saat membacanya, jadi **jangan mengubah `timezone` di `config/app.php`** tanpa menyesuaikan `parseServerDate()` di dashboard.

## 7. Route web dan dashboard

| Metode | URL | Fungsi | Hasil |
|---|---|---|---|
| GET | `/` | Halaman bawaan Laravel | 200 |
| GET | `/bathroom-monitor` | Dashboard | 200 |
| POST | `/bathroom-monitor/bathrooms` | Tambah kamar mandi dan perangkat | 201, 422, 500 |
| PUT | `/bathroom-monitor/bathrooms/{id}` | Ubah nama, lokasi, `device_code` | 200, 404, 422 |
| DELETE | `/bathroom-monitor/bathrooms/{id}` | Hapus kamar mandi dan perangkatnya | 200, 404 |
| GET | `/api/documentation` | Dokumentasi API (Swagger) | 200 |
| GET | `/up` | Pemeriksaan kesehatan Laravel | 200 |

POST, PUT, dan DELETE memerlukan cookie sesi serta header `X-CSRF-TOKEN`; tanpa itu hasilnya 419. Respons 500 pada POST berarti `BATHROOM_API_TOKEN` belum diatur.

**JSON untuk tambah dan ubah**

```json
{
  "name": "Kamar Mandi Lantai 1",
  "location": "Gedung Utama",
  "device_code": "ESP8266_BATHROOM_001"
}
```

| Field | Aturan |
|---|---|
| `name` | Wajib, maksimal 150 karakter |
| `location` | Wajib, maksimal 150 karakter |
| `device_code` | Wajib, unik, hanya huruf, angka, `_`, dan `-`. Server menerima 100 karakter, tetapi firmware hanya 40, jadi **gunakan maksimal 40** |

**Perilaku dashboard**

- Data diperbarui setiap 5 detik (`setInterval(loadDashboard, 5000)`).
- Perangkat dianggap OFFLINE jika data terakhir berumur 90 detik atau lebih (`OFFLINE_AFTER_MS`). Perhitungan ini memakai jam komputer pengguna, jadi jam yang meleset dapat memunculkan status OFFLINE yang keliru.
- Baterai 20% ke bawah tampil merah.

## 8. Perangkat keras dan pinout ESP8266

### Pin yang dipakai

| Pin Wemos | GPIO | Terhubung ke | Mode | Logika |
|---|---|---|---|---|
| **D5** | GPIO14 | Reed switch, kaki lain ke GND | `INPUT_PULLUP` | LOW = tertutup, HIGH = terbuka |
| **D7** | GPIO13 | Tombol konfigurasi, kaki lain ke GND | `INPUT_PULLUP` | Tahan 2 detik untuk membuka portal |
| **A0** | ADC0 | Titik tengah pembagi tegangan baterai | Analog | 0–1023 |
| **3V3** | – | Keluaran regulator 3,3 V | Daya | Jangan dihubungkan langsung ke 2×AA |
| **GND** | – | Ground bersama | Daya | Harus menyatu dengan negatif baterai |

Reed switch dan tombol tidak memerlukan resistor tambahan karena memakai pull-up internal.

### Skema pengkabelan

```text
            Wemos D1 Mini
          ┌───────────────┐
          │            D5 ├──────[ Reed switch ]──────┐
          │            D7 ├──────[ Tombol ]───────────┤
          │           GND ├───────────────────────────┴── GND bersama
          │           3V3 ├────── keluaran regulator/boost 3,3 V
          │            A0 ├──┐
          └───────────────┘  │
                             │
  Baterai (+) ───[ 100K ]────┼────[ 100K ]─── GND
                             │
                             └────[ 100nF ]── GND
```

Catatan pemasangan:

- Baterai yang diasumsikan firmware adalah **2 sel AA NiMH seri**. Gunakan boost/regulator 3,3 V yang sanggup menangani lonjakan arus Wi-Fi. Jangan hubungkan 2×AA langsung ke 3V3 atau VIN.
- Jangan hubungkan baterai langsung ke A0. Batas A0 board Wemos sekitar 3,2 V; periksa dulu bila memakai board kloning.
- Pasang magnet di daun pintu dan reed switch di kusen, sehingga kontak tersambung saat pintu tertutup.

### Seluruh pin Wemos D1 Mini

Berguna bila ingin menambah sensor.

| Pin | GPIO | Status | Catatan |
|---|---|---|---|
| D0 | 16 | Bebas | Dipakai untuk bangun dari deep sleep |
| D1 | 5 | Bebas | SCL I2C, pilihan aman |
| D2 | 4 | Bebas | SDA I2C, pilihan aman |
| D3 | 0 | Hati-hati | Harus HIGH saat boot |
| D4 | 2 | Hati-hati | Harus HIGH saat boot, terhubung LED bawaan |
| D5 | 14 | **Dipakai** | Reed switch |
| D6 | 12 | Bebas | Pilihan aman |
| D7 | 13 | **Dipakai** | Tombol konfigurasi |
| D8 | 15 | Hati-hati | Harus LOW saat boot |
| TX | 1 | Serial | Dipakai Serial Monitor |
| RX | 3 | Serial | Dipakai Serial Monitor |
| A0 | ADC0 | **Dipakai** | Satu-satunya input analog |

### Kalibrasi baterai

Tegangan dihitung dari rata-rata 32 pembacaan:

```text
tegangan = rata-rata ADC × (6.4 / 1023) × BATTERY_CAL_FACTOR
```

**Kalibrasi perlu dilakukan.** Angka 6,4 V mengandaikan pembagi 100K/100K tepat membagi dua. Wemos D1 Mini asli sudah memiliki pembagi 220K/100K di dalam A0, yang membebani resistor bawah. Akibatnya, menurut perhitungan, tegangan terbaca sekitar 13,5% terlalu rendah dan persentase baterai ikut terlalu rendah.

1. Ukur tegangan baterai dengan multimeter.
2. Baca baris `[BATTERY] x.xxx V` di Serial Monitor.
3. Hitung `BATTERY_CAL_FACTOR = tegangan multimeter / tegangan Serial`. Hasilnya diperkirakan mendekati 1,156 untuk board asli.
4. Ubah nilai itu di firmware, lalu unggah ulang.

Persentase diperoleh dari interpolasi tabel berikut dan hanya berupa perkiraan:

| Volt | 2,00 | 2,10 | 2,20 | 2,28 | 2,36 | 2,44 | 2,52 | 2,60 | 2,70 | 2,85 | 2,95 |
|---|---|---|---|---|---|---|---|---|---|---|---|
| % | 0 | 5 | 10 | 20 | 30 | 40 | 50 | 60 | 70 | 90 | 100 |

Status di Serial Monitor: di bawah 2,10 V `CRITICAL`, di bawah 2,25 V `LOW`, selebihnya `NORMAL`.

## 9. Firmware

File: `Universal_IoT_Device_Wemos_D1_Mini/Universal_IoT_Device_Wemos_D1_Mini.ino`

### Mengunggah dengan Arduino IDE

1. Buka **File → Preferences**, lalu isi Additional Boards Manager URLs dengan
   `https://arduino.esp8266.com/stable/package_esp8266com_index.json`.
2. Pasang **esp8266** di Boards Manager (terpasang di komputer ini: 3.1.2).
3. Pasang **WiFiManager** oleh tzapu di Library Manager (terpasang: 2.0.17).
4. Pilih board **LOLIN(WEMOS) D1 R2 & mini** dan port COM yang sesuai.
5. Unggah, lalu buka Serial Monitor pada **115200 baud**.

Library lain (`EEPROM`, `ESP8266WiFi`, `ESP8266HTTPClient`, `WiFiClientSecure`) sudah termasuk dalam core ESP8266.

### Konstanta utama

| Konstanta | Nilai | Fungsi |
|---|---|---|
| `MAGNETIC_DEBOUNCE_MS` | 50 ms | Peredam getaran kontak reed switch |
| `TELEMETRY_INTERVAL_MS` | 60 detik | Jarak heartbeat |
| `BATTERY_READ_INTERVAL_MS` | 60 detik | Jarak pembacaan baterai |
| `CONFIG_BUTTON_HOLD_MS` | 2 detik | Lama menahan tombol D7 |
| `WIFI_RETRY_INTERVAL_MS` | 15 detik | Jarak percobaan sambung ulang |
| `AP_NAME` / `AP_PASSWORD` | `SETUP` / `admin123` | Wi-Fi portal konfigurasi |
| `DEFAULT_API_URL` | `http://192.168.1.37:8000/api/bathroom/update` | Alamat server awal |

Jika `TELEMETRY_INTERVAL_MS` dinaikkan, naikkan juga `OFFLINE_AFTER_MS` di dashboard. Perbandingan saat ini 60 detik banding 90 detik.

### Konfigurasi yang tersimpan (EEPROM)

Konfigurasi bertahan walau perangkat dimatikan. Penanda `0x574D4431` ("WMD1") dipakai untuk mengenali data yang sah.

| Isian portal | Maksimal | Nilai awal |
|---|---|---|
| Device Name | 40 karakter | `Kamar Mandi Lantai 1` |
| Device ID | 40 karakter | `ESP8266_BATHROOM_001` |
| Device Location | 60 karakter | `Gedung Utama` |
| API URL | 180 karakter | `DEFAULT_API_URL` |
| API Token | 180 karakter | Kosong |

Struktur ini sudah memenuhi seluruh 512 byte EEPROM yang dialokasikan. Jika menambah field, naikkan `EEPROM_SIZE_BYTES`.

### Alur program

**`setup()`**

1. Menyiapkan tombol dan reed switch, memuat konfigurasi, membaca baterai.
2. Menyambung ke Wi-Fi tersimpan (batas 20 detik).
3. Jika gagal, membuka portal `SETUP` selama maksimal 300 detik, lalu restart bila tidak ada yang mengonfigurasi.
4. Jika tersambung, menyimpan konfigurasi dan mengirim data pertama (`boot`).

**`loop()`**

1. Membaca baterai setiap 60 detik.
2. Mengirim data segera jika status pintu berubah.
3. Mengirim heartbeat setiap 60 detik.
4. Menyambung ulang Wi-Fi setiap 15 detik jika terputus.
5. Membuka portal jika D7 ditahan 2 detik, lalu restart setelah selesai.

### Fungsi penting

| Fungsi | Tugas |
|---|---|
| `loadConfig()`, `saveConfig()` | Baca dan tulis EEPROM |
| `savePortalFields()` | Menyimpan isian portal; token kosong berarti token lama dipertahankan |
| `updateMagneticSensor()` | Debounce, mengembalikan `true` jika status pintu berubah |
| `updateBattery()` | Membaca tegangan dan menghitung persentase |
| `buildTelemetryJson()` | Menyusun JSON secara manual |
| `postTelemetry()` | Mengirim HTTP/HTTPS POST, timeout 8 detik |

## 10. Memasang perangkat baru

1. Di dashboard, klik **Tambah Kamar Mandi** dan isi nama, lokasi, serta `device_code`, misalnya `ESP8266_BATHROOM_002`.
2. Nyalakan perangkat. Jika belum memiliki Wi-Fi, ia membuka portal sendiri. Jika sudah, tahan tombol D7 selama 2 detik.
3. Sambungkan ponsel ke Wi-Fi `SETUP` dengan kata sandi `admin123`.
4. Buka `http://192.168.4.1` jika halaman tidak muncul otomatis, lalu pilih **Configure WiFi**.
5. Isi SSID dan kata sandi Wi-Fi. ESP8266 hanya mendukung 2,4 GHz.
6. Isi **Device ID** sama persis dengan `device_code`, **API URL** `http://<IP-server>:8000/api/bathroom/update`, dan **API Token** sesuai `.env`.
7. Simpan. Serial Monitor seharusnya menampilkan `[HTTP] 200 (SUCCESS)` dan dashboard berubah dari OFFLINE.

Konfigurasi hanya disimpan jika perangkat **berhasil tersambung ke Wi-Fi**. Untuk mengganti token saja pun, isi kembali SSID dan kata sandi Wi-Fi.

Semua perangkat memakai token yang sama. Jika token di `.env` diganti, setiap perangkat harus diperbarui lewat portal.

## 11. Pemecahan masalah

| Gejala | Kemungkinan penyebab dan tindakan |
|---|---|
| `API URL, Device ID, or API token missing` | Token belum diisi. Buka portal dan masukkan token |
| `[HTTP] -1` atau connection failed | Server mati, tidak memakai `--host=0.0.0.0`, IP server berubah, atau port 8000 diblokir Windows Firewall |
| `[HTTP] 401` | Baca `message`: token tidak cocok, atau `device_code` belum terdaftar/nonaktif |
| `[HTTP] 404` | API URL keliru. Harus berakhiran `/api/bathroom/update` |
| `[HTTP] 422` | Isi JSON tidak sesuai aturan. Lihat bagian 6 |
| Tambah kamar mandi menghasilkan 500 | `BATHROOM_API_TOKEN` kosong. Isi `.env`, lalu `php artisan config:clear` |
| Dashboard selalu OFFLINE padahal HTTP 200 | Jam komputer meleset, atau `timezone` Laravel bukan UTC |
| Status pintu terbalik | Reed switch bertipe NC. Gunakan tipe NO atau balik logika `getDoorState()` |
| Persentase baterai terlalu rendah | Lakukan kalibrasi di bagian 8 |
| Perangkat sering restart | Catu daya 3,3 V tidak kuat saat Wi-Fi aktif |

IP server sebaiknya dibuat tetap (DHCP reservation di router), karena alamatnya tersimpan di setiap perangkat.

Log error server berada di `storage/logs/laravel.log`.

## 12. Keterbatasan dan masalah yang diketahui

Temuan dari pembacaan kode. Belum ada yang diperbaiki.

**Firmware**

1. **Data terkirim dua kali setiap pintu berubah.** Di `loop()`, `now` diambil sebelum pengiriman, sedangkan `lastTelemetryAttemptMs` diisi `millis()` sesudahnya. Hasil `now - lastTelemetryAttemptMs` menjadi negatif dan, karena bertipe unsigned, berubah menjadi angka sangat besar sehingga heartbeat langsung ikut terkirim. Data tetap benar, tetapi boros daya dan lalu lintas. Perbaikannya: gunakan `millis() - lastTelemetryAttemptMs` pada pemeriksaan heartbeat.
2. **Perubahan saat offline tidak langsung dikirim setelah tersambung.** Status terkini baru terkirim pada heartbeat berikutnya, hingga sekitar 60 detik. Perubahan di antaranya hilang.
3. **Pengiriman gagal tidak diulang** sampai heartbeat atau perubahan pintu berikutnya.
4. **Pengiriman memblokir program** hingga timeout. Buka-tutup pintu yang singkat selama itu bisa terlewat.
5. **Router yang lambat menyala setelah listrik padam** membuat perangkat masuk ke portal dan baru mencoba lagi setelah 5 menit.
6. **Wi-Fi tersimpan bisa terhapus** jika tombol D7 ditahan pada sesi yang sama setelah portal awal berhasil (belum restart), lalu portal dibiarkan habis waktu.

**Server**

1. `bathroom_logs` belum diisi, sehingga belum ada riwayat atau statistik.
2. Belum ada tes otomatis untuk API dan dashboard.
3. Aplikasi belum menyediakan cara mengubah `is_active`; nilainya harus diubah langsung di database.

## 13. Keamanan sebelum produksi

- [ ] **Tambahkan login.** Dashboard, tambah/edit/hapus, dan `/api/bathroom/status` saat ini terbuka bagi siapa pun yang dapat menjangkau server.
- [ ] Atur `APP_ENV=production` dan `APP_DEBUG=false`. Mode debug menampilkan path dan stack trace.
- [ ] Gunakan HTTPS. Dengan HTTP, token terkirim tanpa enkripsi.
- [ ] Ganti `secureClient.setInsecure()` di firmware dengan validasi sertifikat CA.
- [ ] Ganti `AP_PASSWORD` dari `admin123` (minimal 8 karakter).
- [ ] Tambahkan pembatasan laju (rate limit) pada route API.
- [ ] Jalankan `composer audit` lalu perbarui paket. Pada 29 Desember 2026 ada 6 peringatan pada 4 paket: `egulias/email-validator`, `league/commonmark`, `nesbot/carbon`, dan `nette/utils`.
- [ ] Jangan membagikan `.env` atau `database/database.sqlite`.
- [ ] Gunakan web server seperti Nginx atau Apache, bukan `php artisan serve`.
