# Product Requirement Document (PRD) - Mazdandy Web Portal

## 1. Overview & Project Background
Project ini adalah portal web pribadi untuk **Dwi Fajar Dandy Saputra** (seorang QA Engineer), dengan brand **Mazdandy**. Selain halaman *landing page* dan portofolio profesional, situs ini juga memuat blog dengan konten otomatis, peninjau CV berbasis AI, pengunduh video TikTok, panel admin, dan folder **Lab** berisi banyak alat kecil yang berjalan murni di peramban. Gaya visualnya interaktif dan bersih, serta menonjolkan keahlian profesional di bidang pengujian perangkat lunak (*Quality Assurance*), pengalaman kerja, keterampilan teknis, dan sarana kontak langsung.

Halaman statis dibangun ringan dengan teknologi inti web tanpa *framework* berat, sedangkan fitur blog (tarik konten, parafrase AI, review) berjalan di atas PHP + MySQL dan di-deploy pada hosting cPanel dengan domain kanonik `https://loveonthe.cloud`.

---

## 2. Target Pengguna & Tujuan Produk
- **Target Pengguna:**
  - Rekruter (*Recruiter*) dan *HR Talent Acquisition* bidang teknologi.
  - *Hiring Manager* dan *Engineering Lead* yang mencari QA Engineer / Automation QA.
  - Kolega profesional atau klien yang ingin melihat portofolio dan riwayat karier.
- **Tujuan Produk:**
  - Menyajikan profil profesional secara menarik dan interaktif.
  - Menampilkan pengalaman kerja, proyek, serta keahlian teknis (*Testing Tools & Frameworks*).
  - Menyediakan akses mudah untuk menghubungi pemilik portofolio melalui tautan eksternal (Email, LinkedIn, dll).
  - Menjalankan blog yang terisi otomatis dari sumber RSS, dengan kurasi lewat panel admin.

---

## 3. Fitur Utama & Ruang Lingkup

### 3.1 Halaman Statis & Portofolio
1. **Hero Section:** sambutan utama dengan tipografi animasi dan tombol *Call-to-Action* (CTA).
2. **About Section:** pengenalan latar belakang dan fokus di dunia QA.
3. **Work Experience Section:** riwayat pekerjaan sebagai QA Engineer dan IT Automation.
4. **Skills & Tools Section:** daftar keahlian teknis (manual testing, automation testing, API testing, performance testing, dan tools terkait).
5. **Contact & Footer Section:** kontak langsung, tautan sosial media profesional, dan hak cipta.

### 3.2 Blog Konten Otomatis (PHP + MySQL)
1. **Pipeline konten** dengan empat tahap: (1) *crawl* dari sumber RSS/Atom aktif, (2) mengelompokkan artikel yang topiknya mirip/sama, (3) parafrase via Google Gemini untuk topik gabungan maupun artikel individual, (4) publikasi sesuai konfigurasi.
2. **Publikasi otomatis per kategori** (`auto_publish_categories`); artikel di luar daftar disimpan sebagai draft untuk ditinjau.
3. **Halaman publik blog:** daftar artikel dengan filter kategori dan halaman detail artikel.
4. **Panel Admin** (`admin.php`, dilindungi HTTP Basic Auth): menjalankan pipeline manual, meninjau/mempublikasikan/menghapus artikel, mengelola sumber crawl, dan menyalakan/mematikan crawl otomatis.
5. **QC sederhana:** memberi skor kelengkapan tiap artikel (panjang isi, gambar, ringkasan, struktur paragraf, tag, tautan sumber, panjang judul) sebelum publikasi massal.
6. **Cron** (`cron/fetch-content.php`): menjalankan pipeline otomatis sesuai jadwal cPanel.
7. **Pulse** (`pulse.php`): papan denyut editorial yang dihitung langsung dari database (topik naik/surut, sumber paling aktif, distribusi kategori, ritme publikasi, tren 30 hari). Bersifat **khusus admin** dengan autentikasi Basic.

### 3.3 Alat Interaktif
1. **CV Reviewer** (`cv-reviewer.html` + `cv-review.php`): penilai CV berbasis AI dengan hasil multi-bahasa; API key tetap di server.
2. **TikTok Downloader** (`tiktok-downloader.html`): pengunduh video TikTok.
3. **Lab** (`lab/index.php`): hub berisi **50 alat kecil** yang berjalan murni di sisi klien (tanpa server/DB), mis. konverter satuan, generator sandi/hash/UUID, alat kripto & JWT, kalkulator, konverter CSV/JSON, penjelas cron, subnet IPv4, generator CSS, dan utilitas teks.

---

## 4. Stack Teknologi & Arsitektur
- **Frontend:**
  - HTML5 (struktur semantik)
  - CSS3 (styling responsif, animasi, kustom properti; file terpisah seperti `styles.css` dan `cv-reviewer.css`)
  - Vanilla JavaScript (`script.js`, `cv-reviewer.js`) untuk interaktivitas dinamis
  - API peramban di folder `lab/`: Web Crypto, Web Audio, Canvas, localStorage
- **Backend (blog):**
  - PHP 8+ (pipeline konten otomatis: ambil RSS/Atom → kelompokkan topik → parafrase via Google Gemini → simpan draft/terbit) dan MySQL
  - Modul di `lib/`: `helpers.php`, `rss.php`, `ai.php`, `pipeline.php`, `seo.php`, plus `config.php`/`config.example.php`
- **SEO:**
  - `sitemap.php` dinamis, `robots.txt`, tag `canonical` HTTPS, OpenGraph/Twitter, dan JSON-LD (schema.org)
- **Deployment & Hosting:**
  - Hosting cPanel (PHP + MySQL + Cron) untuk blog
  - Halaman statis juga tersedia di GitHub Pages melalui GitHub Actions (`.github/workflows/deploy.yml`)
  - `.htaccess` (`dothtaccess`) memaksa HTTPS dan domain kanonik

---

## 5. Struktur Berkas Proyek
- [index.php](file:///Users/dfdandys/Documents/Project/Private%20Project/landing%20pages/index.php) : Halaman utama (blog dengan konten otomatis).
- [admin.php](file:///Users/dfdandys/Documents/Project/Private%20Project/landing%20pages/admin.php) : Panel admin (Basic Auth) untuk menjalankan pipeline, review, dan publikasi artikel.
- [pulse.php](file:///Users/dfdandys/Documents/Project/Private%20Project/landing%20pages/pulse.php) : Papan denyut editorial (khusus admin).
- [portfolio.html](file:///Users/dfdandys/Documents/Project/Private%20Project/landing%20pages/portfolio.html) : Halaman profil portofolio.
- [cv-reviewer.html](file:///Users/dfdandys/Documents/Project/Private%20Project/landing%20pages/cv-reviewer.html) / [cv-review.php](file:///Users/dfdandys/Documents/Project/Private%20Project/landing%20pages/cv-review.php) : Fitur peninjau CV interaktif beserta endpoint API-nya.
- [tiktok-downloader.html](file:///Users/dfdandys/Documents/Project/Private%20Project/landing%20pages/tiktok-downloader.html) : Fitur pengunduh video TikTok.
- [lab/](file:///Users/dfdandys/Documents/Project/Private%20Project/landing%20pages/lab) : Kumpulan alat sisi klien dan hub-nya (`lab/index.php`, `lab/lab.css`).
- [lib/](file:///Users/dfdandys/Documents/Project/Private%20Project/landing%20pages/lib) : Backend blog (`helpers.php`, `rss.php`, `ai.php`, `pipeline.php`, `seo.php`) + konfigurasi.
- [cron/](file:///Users/dfdandys/Documents/Project/Private%20Project/landing%20pages/cron) : Entry point cron (`fetch-content.php`).
- [schema.sql](file:///Users/dfdandys/Documents/Project/Private%20Project/landing%20pages/schema.sql) : Skema database.
- [sitemap.php](file:///Users/dfdandys/Documents/Project/Private%20Project/landing%20pages/sitemap.php) / [robots.txt](file:///Users/dfdandys/Documents/Project/Private%20Project/landing%20pages/robots.txt) : SEO (sitemap dinamis + aturan crawler).
- [styles.css](file:///Users/dfdandys/Documents/Project/Private%20Project/landing%20pages/styles.css) & [cv-reviewer.css](file:///Users/dfdandys/Documents/Project/Private%20Project/landing%20pages/cv-reviewer.css) : Lembar gaya visual.
- [script.js](file:///Users/dfdandys/Documents/Project/Private%20Project/landing%20pages/script.js) & [cv-reviewer.js](file:///Users/dfdandys/Documents/Project/Private%20Project/landing%20pages/cv-reviewer.js) : Logika klien.
- [.github/workflows/deploy.yml](file:///Users/dfdandys/Documents/Project/Private%20Project/landing%20pages/.github/workflows/deploy.yml) : Konfigurasi otomatisasi *deployment* ke GitHub Pages.

---

## 6. Kriteria Keberhasilan (*Acceptance Criteria*)
- Halaman web dapat diakses dengan mulus di berbagai ukuran layar (*Responsive Design* untuk desktop dan perangkat seluler).
- Navigasi antar bagian (*Smooth Scrolling*) berfungsi dengan baik tanpa lag.
- Fitur interaktif tambahan (*CV Reviewer*, *TikTok Downloader*, dan alat Lab) berjalan sesuai skenario klien masing-masing.
- Waktu muat (*load time*) cepat karena ketiadaan dependensi pustaka eksternal yang besar.
- Pipeline blog berjalan dari cron tanpa intervensi manual: menarik artikel baru, mengelompokkan topik serupa, memparafrase, lalu menerbitkan sesuai `auto_publish_categories` atau menyimpannya sebagai draft.
- `admin.php` dan `pulse.php` tidak dapat diakses tanpa kredensial admin (mengembalikan HTTP 401).
- Halaman publik punya URL kanonik HTTPS yang konsisten dan terdaftar di `sitemap.php`, sementara halaman admin dilarang di `robots.txt` dan diberi `noindex`.
