# Atlas Negara Dunia — PHP Native REST Client

Aplikasi web **REST Client** berbasis **PHP Native (`cURL`)** untuk mengeksplorasi data negara di dunia secara *real-time*—mulai dari katalog bendera kebangsaan, filter benua dan sub-wilayah, direktori mata uang resmi, peringkat populasi, ibu kota, hingga profil lengkap negara—tanpa menggunakan basis data (*database-less*).

**Akses Website (Live Demo):** [https://negara.site.je](https://negara.site.je)

---

## Daftar Isi

- [Tautan Website & Demo Laman](#tautan-website--demo-laman)
- [Gambaran Umum](#gambaran-umum)
- [Arsitektur & Alur Kerja REST Client](#arsitektur--alur-kerja-rest-client)
- [Pembagian Modul & Kontribusi Anggota](#pembagian-modul--kontribusi-anggota)
- [Struktur Direktori](#struktur-direktori)
- [Teknologi yang Digunakan](#teknologi-yang-digunakan)
- [Cara Menjalankan Secara Lokal](#cara-menjalankan-secara-lokal)
- [Alur Kolaborasi Git & Pull Request](#alur-kolaborasi-git--pull-request)
- [Sumber Data Eksternal](#sumber-data-eksternal)

---

## Tautan Website & Demo Laman

Aplikasi ini telah di-*hosting* dan dapat diakses langsung melalui peramban pada tautan berikut:

* **Halaman Utama (Katalog Bendera):** [https://negara.site.je](https://negara.site.je)
* **Laman Filter Benua (Adit):** [https://negara.site.je/benua_Adit/](https://negara.site.je/benua_Adit/)
* **Laman Direktori Mata Uang (Annanta):** [https://negara.site.je/mata-uang_Annanta/](https://negara.site.je/mata-uang_Annanta/)
* **Laman Populasi & Detail Negara (Rahman):** [https://negara.site.je/detail_Rahman/](https://negara.site.je/detail_Rahman/)

---

## Gambaran Umum

**Atlas Negara Dunia** dibangun sebagai implementasi arsitektur *Server-Side REST Client* murni. Aplikasi ini tidak menggunakan database (seperti MySQL atau PostgreSQL), melainkan menarik data berformat **JSON** dari endpoint publik **REST Countries v3.1** melalui pustaka `cURL` bawaan PHP, memvalidasi skema responsnya, lalu menyajikan antarmuka web minimalis, rapi, dan responsif.

Untuk mengoptimalkan kecepatan muat antarlaman dan mencegah pemanggilan jaringan berulang di setiap perpindahan halaman, aplikasi menerapkan penyimpanan *cache* sementara berbasis `$_SESSION` dan berkas *temporary* dengan masa berlaku (*Time-To-Live*) 30 menit serta tombol penyegaran paksa (*Segarkan Data*).

---

## Arsitektur & Alur Kerja REST Client

```mermaid
flowchart LR
    User["Peramban Pengguna"] -->|"1. Buka negara.site.je"| PHP["Server PHP Native"]
    PHP -->|"2. Cek Cache Sesi"| Cache{"Tersedia di Cache?"}
    Cache -->|"Ya (< 30 Menit)"| Process["Filter, Sorting, & Paginasi Array"]
    Cache -->|"Tidak / Refresh"| Curl["PHP cURL Client"]
    Curl -->|"3. HTTP GET"| API["REST Countries v3.1 Endpoint"]
    API -->|"4. Payload JSON"| Curl
    Curl -->|"5. json_decode & Normalisasi"| Process
    Process -->|"6. Render HTML5 + SVG"| User
```

### Tahapan Pemrosesan Data
1. **Permintaan Klien:** Pengguna membuka laman utama atau mengirimkan parameter kueri (`GET`) seperti kata kunci pencarian, pilihan benua, kode mata uang, atau kode ISO negara.
2. **Eksekusi `cURL` & *Failover*:** Modul `config/api_client.php` mengeksekusi permintaan HTTP GET ke sumber data publik REST Countries v3.1 (dilengkapi *automatic failover* ke *mirror* cadangan apabila sumber utama mengalami kendala).
3. **Validasi & Normalisasi Skema:** Server memeriksa status HTTP (`200 OK`), mengurai JSON menjadi *Associative Array* PHP menggunakan `json_decode()`, serta menyeragamkan atribut negara (nama umum/resmi, bendera SVG/PNG, ibu kota, mata uang ISO 4217, bahasa resmi, zona waktu, dan tautan peta).
4. **Penyaringan di Memori Server:** Proses pencarian (`array_filter`), pengurutan (`usort`), dan pembagian halaman (*pagination*) diolah langsung pada *array* PHP sebelum dirender ke antarmuka HTML.

---

## Pembagian Modul & Kontribusi Anggota

Proyek ini dipisahkan secara modular ke dalam **4 fitur/laman mandiri** agar setiap anggota memiliki tanggung jawab fitur, riwayat *commit*, dan *Pull Request* yang terstruktur:

| Modul / Laman | Direktori / Berkas | Penanggung Jawab | Deskripsi Fungsionalitas |
| :--- | :--- | :--- | :--- |
| **Pondasi REST Client & Katalog Bendera** | `config/`, `includes/`, `assets/`, `index.php` | **Ketua Kelompok** | Konfigurasi inti PHP `cURL`, pengelolaan *cache*, komponen navigasi & desain global, serta laman beranda berisi ringkasan metrik global, katalog bendera seluruh negara, pencarian nama negara/kode ISO/ibu kota, pengurutan, dan paginasi. |
| **Eksplorasi & Filter Benua** | `benua_Adit/index.php` | **Adit** | Navigasi interaktif 6 wilayah benua utama (*Asia, Eropa, Afrika, Amerika, Oseania, Antarktika*), ringkasan total populasi dan luas wilayah per benua, serta penyaringan lanjutan per sub-wilayah (*subregion*). |
| **Direktori Mata Uang Dunia** | `mata-uang_Annanta/index.php` | **Annanta** | Katalog mata uang resmi dunia berdasarkan standar ISO 4217, simbol mata uang, penyaringan mata uang lintas negara, serta rincian daftar negara pengguna untuk setiap kode mata uang. |
| **Demografi Populasi & Profil Negara** | `detail_Rahman/index.php` | **Rahman** | Tabel peringkat populasi negara beserta rasio terhadap populasi dunia, kepadatan penduduk (`jiwa/km²`), serta laman profil detail negara lengkap (bendera, lambang negara, bahasa resmi, zona waktu, negara perbatasan, dan tautan Google Maps/OpenStreetMap). |

---

## Struktur Direktori

```text
countries-geography/
├── assets/
│   └── style.css                 # Stylesheet utama bernuansa monokrom minimalis & responsif
├── config/
│   └── api_client.php            # Modul inti PHP cURL REST Client, normalisasi JSON, cache, & helper SVG
├── includes/
│   ├── header.php                # Header situs & bilah navigasi responsif
│   └── footer.php                # Footer situs & atribusi sumber API
├── benua_Adit/
│   └── index.php                 # Laman Filter Benua & Statistik Regional (Modul Adit)
├── mata-uang_Annanta/
│   └── index.php                 # Laman Eksplorasi & Direktori Mata Uang (Modul Annanta)
├── detail_Rahman/
│   └── index.php                 # Laman Peringkat Populasi & Profil Detail Negara (Modul Rahman)
├── index.php                     # Laman Utama Katalog Bendera & Pencarian Negara
├── .gitignore                    # Konfigurasi pengecualian berkas Git
└── README.md                     # Dokumentasi proyek
```

---

## Teknologi yang Digunakan

* **Backend / REST Client:** PHP Native (8.0+) dengan ekstensi `cURL` & `JSON`
* **Frontend:** Semantic HTML5 & Custom CSS3 (*CSS Grid*, *Flexbox*, *Tabular Numerals*)
* **Ikonografi:** *Inline Stroke SVG Icons* tanpa pustaka eksternal
* **Arsitektur Data:** *Stateless / Database-less* (API Publik + *Session/Temp Cache*)
* **Deployment Production:** [https://negara.site.je](https://negara.site.je)

---

## Cara Menjalankan Secara Lokal

Selain mengakses langsung melalui [https://negara.site.je](https://negara.site.je), aplikasi juga dapat dijalankan di lingkungan lokal:

### Opsi 1 — Menggunakan PHP Built-in Web Server
1. Buka terminal (*PowerShell* / *Command Prompt*) di dalam direktori proyek:
   ```powershell
   cd "C:\Countries geography"
   ```
2. Jalankan server lokal PHP:
   ```powershell
   php -S localhost:8000
   ```
   *(Atau menggunakan path bawaan XAMPP di Windows):*
   ```powershell
   & "C:\xampp\php\php.exe" -S localhost:8000
   ```
3. Buka `http://localhost:8000` pada peramban.

### Opsi 2 — Menggunakan XAMPP / Laragon
1. Salin seluruh folder proyek ke dalam direktori `htdocs` (XAMPP) atau `www` (Laragon).
2. Aktifkan modul **Apache** melalui panel kontrol.
3. Buka `http://localhost/<nama-folder>/` pada peramban.

---

## Alur Kolaborasi Git & Pull Request

Pengelolaan kode sumber pada repositori ini menggunakan alur *feature branch* dan *Pull Request*:

1. **Inisialisasi Pondasi (`main`):** Unggahan awal pondasi `cURL` REST Client, aset antarmuka global, serta laman katalog utama.
2. **Kontribusi Fitur per Anggota:** Masing-masing anggota membuat *branch* fitur mandiri, melakukan *commit* pada folder modulnya (`benua_Adit/`, `mata-uang_Annanta/`, `detail_Rahman/`), dan mengajukan **Pull Request** ke *branch* `main`.
3. **Penggabungan (*Merge*):** Setiap *Pull Request* ditinjau dan digabungkan ke *branch* utama tanpa konflik (*merge conflict*) berkat pemisahan direktori fitur yang terstruktur.

---

## Sumber Data Eksternal

* **REST Countries v3.1 Open Dataset** — Data profil negara, wilayah benua, populasi, ibu kota, kode ISO, bahasa, zona waktu, dan mata uang.
* **FlagCDN (`flagcdn.com`) & MainFacts** — Aset gambar vektor (SVG/PNG) bendera kebangsaan dan lambang resmi negara.
