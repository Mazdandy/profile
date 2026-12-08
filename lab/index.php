<?php
/**
 * Lab — kumpulan eksperimen kecil yang tidak berhubungan dengan blog.
 *
 * Halaman hub statis yang menautkan beberapa alat interaktif mandiri (murni
 * sisi klien, tanpa database). Ditaruh di folder tersendiri agar tidak mencampur
 * urusan konten blog dengan eksperimen lain.
 */

declare(strict_types=1);
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Lab — Eksperimen Kecil | Mazdandy</title>
    <meta name="description" content="Kumpulan alat kecil dan eksperimen interaktif di luar blog: konverter satuan, timer fokus, generator sandi, studio JSON, generator hash, dan banyak lagi — semuanya berjalan di peramban.">
    <link rel="canonical" href="https://loveonthe.cloud/lab/">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&family=Poppins:wght@600;700;800&display=swap" rel="stylesheet">
    <style>
        :root { --coral: #ff6b6b; --teal: #4ecdc4; --dark: #292f36; --gray: #6b7280; }
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Inter', -apple-system, sans-serif; color: var(--dark); background: #f7f9fb; line-height: 1.65; }
        a { color: inherit; text-decoration: none; }
        .topbar { padding: 20px 24px; display: flex; align-items: center; justify-content: space-between; max-width: 1080px; margin: 0 auto; }
        .logo { font-family: 'Poppins', sans-serif; font-weight: 800; font-size: 1.15rem; }
        .topbar a.back { font-size: .9rem; color: var(--gray); font-weight: 500; }
        .topbar a.back:hover { color: var(--coral); }
        .hero { max-width: 1080px; margin: 0 auto; padding: 40px 24px 8px; }
        .hero h1 { font-family: 'Poppins', sans-serif; font-size: clamp(2rem, 5vw, 3.2rem); font-weight: 800; line-height: 1.1; }
        .hero h1 span { color: var(--coral); }
        .hero p { color: var(--gray); max-width: 620px; margin-top: 12px; font-size: 1.05rem; }
        .grid { max-width: 1080px; margin: 0 auto; padding: 28px 24px 80px; display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 22px; }
        .card { position: relative; display: block; background: #fff; border-radius: 20px; padding: 28px; border: 2px solid rgba(78, 205, 196, .18); box-shadow: 0 18px 40px rgba(41, 47, 54, .07); transition: transform .18s ease, box-shadow .18s ease; overflow: hidden; }
        .card:hover { transform: translateY(-4px); box-shadow: 0 26px 55px rgba(41, 47, 54, .12); }
        .card .icon { font-size: 2rem; }
        .card h2 { font-family: 'Poppins', sans-serif; font-size: 1.25rem; margin: 14px 0 6px; }
        .card p { color: var(--gray); font-size: .95rem; }
        .card .tag { display: inline-block; margin-top: 16px; font-size: .72rem; font-weight: 700; letter-spacing: .6px; text-transform: uppercase; color: #d64545; background: rgba(255, 107, 107, .12); padding: 4px 12px; border-radius: 20px; }
        .card::after { content: ""; position: absolute; inset: 0 auto 0 0; width: 6px; background: linear-gradient(var(--coral), #ffb199); opacity: 0; transition: opacity .18s ease; }
        .card:hover::after { opacity: 1; }
        .foot { max-width: 1080px; margin: 0 auto; padding: 0 24px 60px; color: var(--gray); font-size: .85rem; }
    </style>
</head>

<body>
    <div class="topbar">
        <span class="logo">✨ Mazdandy <span style="color:var(--teal)">/ Lab</span></span>
        <a class="back" href="../portfolio.html">← Kembali ke situs</a>
    </div>

    <header class="hero">
        <h1>Lab <span>Eksperimen</span></h1>
        <p>Kumpulan alat kecil di luar urusan blog. Semuanya berjalan langsung di peramban Anda —
            tanpa server, tanpa melacak apa pun.</p>
    </header>

    <main class="grid">
        <a class="card" href="life.html">
            <div class="icon">🫀</div>
            <h2>Hidup dalam Angka</h2>
            <p>Masukkan tanggal lahir, lihat berapa detak jantung, napas, dan putaran mengelilingi
                Matahari yang sudah berjalan — diperbarui tiap detik.</p>
            <span class="tag">personal</span>
        </a>

        <a class="card" href="regex.html">
            <div class="icon">🧪</div>
            <h2>Regex Forge</h2>
            <p>Uji pola regular expression secara langsung: sorot hasil, tampilkan grup, dan
                simpan pola yang sering dipakai.</p>
            <span class="tag">utilitas</span>
        </a>

        <a class="card" href="fakedata.html">
            <div class="icon">🎲</div>
            <h2>Test Data Studio</h2>
            <p>Bangkitkan data uji palsu (nama, email, kota, UUID, dll.) lalu ekspor sebagai
                JSON, CSV, atau SQL. Hasil bisa diulang dengan seed.</p>
            <span class="tag">quality assurance</span>
        </a>

        <a class="card" href="diff.html">
            <div class="icon">🔀</div>
            <h2>Pembanding Teks</h2>
            <p>Tempel dua versi teks, lihat bedanya per baris atau per kata dengan sorotan
                tambah/hapus — berguna untuk meninjau revisi.</p>
            <span class="tag">utilitas</span>
        </a>

        <a class="card" href="color.html">
            <div class="icon">🎨</div>
            <h2>Studio Warna</h2>
            <p>Buat palet harmonis dari satu warna dasar, lalu periksa rasio kontras teks
                agar lolos standar aksesibilitas WCAG AA/AAA.</p>
            <span class="tag">desain</span>
        </a>

        <a class="card" href="bpm.html">
            <div class="icon">🥁</div>
            <h2>Tap Tempo</h2>
            <p>Ketuk mengikuti irama untuk mengukur tempo (BPM) dan kestabilan ketukan,
                lengkap dengan metronom latihan.</p>
            <span class="tag">audio</span>
        </a>

        <a class="card" href="unit.html">
            <div class="icon">📐</div>
            <h2>Konverter Satuan</h2>
            <p>Ubah nilai antar satuan panjang, berat, suhu, volume, luas, kecepatan, data,
                dan waktu — plus tabel semua satuan.</p>
            <span class="tag">utilitas</span>
        </a>

        <a class="card" href="pomodoro.html">
            <div class="icon">⏳</div>
            <h2>Timer Fokus</h2>
            <p>Kelola waktu dengan teknik Pomodoro atau ukur durasi memakai stopwatch
                beserta catatan putarannya.</p>
            <span class="tag">produktivitas</span>
        </a>

        <a class="card" href="password.html">
            <div class="icon">🔐</div>
            <h2>Generator Sandi</h2>
            <p>Buat kata sandi acak atau frasa sandi, lalu lihat kekuatannya dari sisi
                entropi dan perkiraan waktu tebak.</p>
            <span class="tag">keamanan</span>
        </a>

        <a class="card" href="codec.html">
            <div class="icon">🔁</div>
            <h2>Codec Teks</h2>
            <p>Encode dan decode Base64, URL (percent-encoding), serta entitas HTML
                bolak-balik dengan cepat.</p>
            <span class="tag">utilitas</span>
        </a>

        <a class="card" href="json.html">
            <div class="icon">🧩</div>
            <h2>Studio JSON</h2>
            <p>Rapikan, kecilkan, urutkan kunci, dan validasi JSON — lengkap dengan
                penunjuk baris tempat kesalahannya.</p>
            <span class="tag">utilitas</span>
        </a>

        <a class="card" href="markdown.html">
            <div class="icon">📝</div>
            <h2>Pratinjau Markdown</h2>
            <p>Tulis Markdown, lihat hasil HTML-nya secara langsung. Berguna untuk menyusun
                catatan dan draf tulisan.</p>
            <span class="tag">penulisan</span>
        </a>

        <a class="card" href="wordcount.html">
            <div class="icon">🔢</div>
            <h2>Analisis Teks</h2>
            <p>Hitung kata, kalimat, dan paragraf, perkirakan waktu baca, serta temukan
                kata yang paling sering muncul.</p>
            <span class="tag">penulisan</span>
        </a>

        <a class="card" href="textcase.html">
            <div class="icon">🔤</div>
            <h2>Gaya Huruf</h2>
            <p>Ubah kapitalisasi teks dalam sekali klik: Title Case, camelCase, snake_case,
                kebab-case, dan lainnya.</p>
            <span class="tag">utilitas</span>
        </a>

        <a class="card" href="hash.html">
            <div class="icon">#️⃣</div>
            <h2>Generator Hash</h2>
            <p>Hitung sidik jari SHA-1/256/384/512 dari teks dan buat HMAC-SHA-256 memakai
                Web Crypto bawaan peramban.</p>
            <span class="tag">keamanan</span>
        </a>

        <a class="card" href="timestamp.html">
            <div class="icon">🕒</div>
            <h2>Konverter Waktu</h2>
            <p>Ubah Unix timestamp ke tanggal dan sebaliknya, dengan jam berjalan serta
                dukungan beberapa zona waktu.</p>
            <span class="tag">utilitas</span>
        </a>

        <a class="card" href="nosleep.html">
            <div class="icon">😴</div>
            <h2>No Sleep</h2>
            <p>Jaga layar tetap menyala selama membaca atau presentasi memakai Screen Wake
                Lock API, dengan batas durasi dan jam besar.</p>
            <span class="tag">produktivitas</span>
        </a>

        <a class="card" href="typing.html">
            <div class="icon">⌨️</div>
            <h2>Tes Mengetik</h2>
            <p>Ukur kecepatan dan ketepatan mengetik (WPM & akurasi) dengan teks latihan
                yang disorot salah/benar secara langsung.</p>
            <span class="tag">latihan</span>
        </a>

        <a class="card" href="random.html">
            <div class="icon">🎰</div>
            <h2>Pengocok Acak</h2>
            <p>Bilangan acak, dadu, koin, dan undian nama memakai keacakan kriptografis
                supaya hasilnya benar-benar tidak bias.</p>
            <span class="tag">utilitas</span>
        </a>

        <a class="card" href="gradient.html">
            <div class="icon">🌈</div>
            <h2>Pembuat Gradasi</h2>
            <p>Rancang gradasi CSS linear, radial, atau conic, tambah hentian warna, lalu
                salin kodenya.</p>
            <span class="tag">desain</span>
        </a>

        <a class="card" href="datecalc.html">
            <div class="icon">📅</div>
            <h2>Kalkulator Tanggal</h2>
            <p>Hitung selisih dua tanggal, tambah/kurangi hari, ketahui jumlah hari kerja,
                dan hitung usia secara tepat.</p>
            <span class="tag">utilitas</span>
        </a>

        <a class="card" href="loan.html">
            <div class="icon">🏦</div>
            <h2>Kalkulator Pinjaman</h2>
            <p>Hitung angsuran bulanan, total bunga, dan telusuri tabel amortisasi lengkap
                dari pokok, suku bunga, dan tenor.</p>
            <span class="tag">keuangan</span>
        </a>

        <a class="card" href="bmi.html">
            <div class="icon">⚖️</div>
            <h2>BMI &amp; Kalori</h2>
            <p>Hitung indeks massa tubuh, kebutuhan kalori harian (BMR & TDEE), dan berat
                badan ideal berdasarkan tinggi dan aktivitas.</p>
            <span class="tag">kesehatan</span>
        </a>

        <a class="card" href="pixel.html">
            <div class="icon">🖌️</div>
            <h2>Editor Pixel Art</h2>
            <p>Gambar pixel art langsung di peramban, pilih palet, lalu ekspor menjadi PNG
                berukuran besar dan tajam.</p>
            <span class="tag">kreatif</span>
        </a>

        <a class="card" href="morse.html">
            <div class="icon">📡</div>
            <h2>Penerjemah Morse</h2>
            <p>Ubah teks ke kode Morse dan sebaliknya, lengkap dengan pemutaran bunyi titik
                dan garis serta tabel referensi.</p>
            <span class="tag">utilitas</span>
        </a>

        <a class="card" href="lorem.html">
            <div class="icon">📄</div>
            <h2>Generator Lorem</h2>
            <p>Buat teks placeholder Lorem Ipsum dalam jumlah paragraf, kalimat, atau kata
                yang bisa diatur, lalu salin.</p>
            <span class="tag">penulisan</span>
        </a>

        <a class="card" href="image.html">
            <div class="icon">🖼️</div>
            <h2>Kompres Gambar</h2>
            <p>Perkecil ukuran berkas dan ubah dimensi gambar langsung di peramban — tanpa
                mengunggah apa pun ke server.</p>
            <span class="tag">utilitas</span>
        </a>

        <a class="card" href="crypto.html">
            <div class="icon">🔐</div>
            <h2>Enkripsi &amp; Dekripsi</h2>
            <p>Sandi-pesan teks bolak-balik: AES-256 berbasis kata sandi, plus sandi klasik
                Caesar, Vigenère, XOR, dan ROT13.</p>
            <span class="tag">keamanan</span>
        </a>

        <a class="card" href="jwt.html">
            <div class="icon">🪪</div>
            <h2>JWT Decoder</h2>
            <p>Bongkar token JWT: tampilkan header dan payload, periksa masa berlaku klaim,
                lalu verifikasi tanda tangan HMAC secara lokal.</p>
            <span class="tag">keamanan</span>
        </a>

        <a class="card" href="calc.html">
            <div class="icon">🧮</div>
            <h2>Kalkulator Ilmiah</h2>
            <p>Hitung ekspresi dengan tanda kurung, pangkat, akar, dan fungsi trigonometri,
                lengkap dengan riwayat perhitungan.</p>
            <span class="tag">utilitas</span>
        </a>

        <a class="card" href="percentage.html">
            <div class="icon">％</div>
            <h2>Kalkulator Persentase</h2>
            <p>Enam cara hitung persentase: nilai dari persen, perubahan, tambah/kurang
                persen, dan lainnya — hasil otomatis.</p>
            <span class="tag">utilitas</span>
        </a>

        <a class="card" href="base.html">
            <div class="icon">💻</div>
            <h2>Basis Bilangan</h2>
            <p>Ubah bilangan antar biner, oktal, desimal, heksadesimal, dan basis kustom
                2–36, dengan informasi jumlah bit.</p>
            <span class="tag">utilitas</span>
        </a>

        <a class="card" href="roman.html">
            <div class="icon">🏛️</div>
            <h2>Angka Romawi</h2>
            <p>Ubah angka ke angka Romawi dan sebaliknya (1–3999), dengan validasi dan tabel
                simbol referensi.</p>
            <span class="tag">utilitas</span>
        </a>

        <a class="card" href="csvjson.html">
            <div class="icon">🗂️</div>
            <h2>Konverter CSV ↔ JSON</h2>
            <p>Ubah data tabel CSV menjadi JSON dan sebaliknya, dengan pilihan pemisah kolom
                dan penanganan tanda kutip.</p>
            <span class="tag">data</span>
        </a>

        <a class="card" href="urlparse.html">
            <div class="icon">🔎</div>
            <h2>Pengurai URL</h2>
            <p>Bongkar URL menjadi protokol, host, port, path, dan hash, plus tabel parameter
                query yang sudah didekode.</p>
            <span class="tag">utilitas</span>
        </a>

        <a class="card" href="cron.html">
            <div class="icon">⏰</div>
            <h2>Penjelas Cron</h2>
            <p>Terjemahkan ekspresi cron menjadi bahasa manusia dan lihat perkiraan jadwal
                jalan berikutnya.</p>
            <span class="tag">utilitas</span>
        </a>

        <a class="card" href="netmask.html">
            <div class="icon">🌐</div>
            <h2>Subnet IPv4</h2>
            <p>Hitung alamat jaringan, broadcast, rentang host, wildcard mask, dan jumlah host
                dari sebuah IP dan CIDR.</p>
            <span class="tag">jaringan</span>
        </a>

        <a class="card" href="boxshadow.html">
            <div class="icon">🪟</div>
            <h2>Generator Box Shadow</h2>
            <p>Rancang bayangan CSS secara visual dengan penggeser offset, blur, sebaran, dan
                warna, lalu salin CSS-nya.</p>
            <span class="tag">desain</span>
        </a>

        <a class="card" href="borderradius.html">
            <div class="icon">⬭</div>
            <h2>Generator Border Radius</h2>
            <p>Atur lengkung keempat sudut elemen CSS secara visual dan salin nilainya, lengkap
                dengan preset bentuk.</p>
            <span class="tag">desain</span>
        </a>

        <a class="card" href="bezier.html">
            <div class="icon">📈</div>
            <h2>Cubic Bézier</h2>
            <p>Seret titik kontrol untuk membentuk kurva percepatan CSS, lihat pratinjau
                animasinya, lalu salin <code>cubic-bezier()</code>.</p>
            <span class="tag">desain</span>
        </a>

        <a class="card" href="tone.html">
            <div class="icon">🔊</div>
            <h2>Generator Nada</h2>
            <p>Hasilkan nada pada frekuensi apa pun dengan pilihan gelombang sinus, kotak,
                segitiga, atau gigi gergaji.</p>
            <span class="tag">audio</span>
        </a>

        <a class="card" href="tts.html">
            <div class="icon">🗣️</div>
            <h2>Text to Speech</h2>
            <p>Jadikan teks menjadi ucapan memakai mesin suara bawaan peramban, dengan pilihan
                suara, kecepatan, dan nada.</p>
            <span class="tag">audio</span>
        </a>

        <a class="card" href="emoji.html">
            <div class="icon">😀</div>
            <h2>Pemilih Emoji</h2>
            <p>Cari dan salin emoji dari daftar berkategori, dengan riwayat emoji yang sering
                dipakai tersimpan di perangkat.</p>
            <span class="tag">utilitas</span>
        </a>

        <a class="card" href="notes.html">
            <div class="icon">🗒️</div>
            <h2>Catatan Cepat</h2>
            <p>Beberapa catatan dalam satu tempat, tersimpan otomatis di peramban. Tanpa akun,
                tanpa server.</p>
            <span class="tag">produktivitas</span>
        </a>

        <a class="card" href="todo.html">
            <div class="icon">✅</div>
            <h2>Daftar Tugas</h2>
            <p>Tambah, tandai selesai, saring, dan hapus tugas. Tersimpan lokal di peramban
                Anda.</p>
            <span class="tag">produktivitas</span>
        </a>

        <a class="card" href="uuid.html">
            <div class="icon">🆔</div>
            <h2>Generator UUID</h2>
            <p>Buat UUID versi 4 dalam jumlah banyak sekaligus, dengan opsi huruf besar, tanpa
                tanda hubung, dan kurung.</p>
            <span class="tag">utilitas</span>
        </a>

        <a class="card" href="aspect.html">
            <div class="icon">🖼️</div>
            <h2>Rasio Aspek</h2>
            <p>Hitung rasio aspek dari lebar dan tinggi, sederhanakan, lalu tentukan dimensi
                baru yang proporsional.</p>
            <span class="tag">desain</span>
        </a>

        <a class="card" href="gpa.html">
            <div class="icon">🎓</div>
            <h2>Kalkulator IPK</h2>
            <p>Hitung rata-rata nilai dan IPK berbobot kredit. Tambah mata kuliah, pilih nilai
                huruf, lihat hasilnya langsung.</p>
            <span class="tag">pendidikan</span>
        </a>

        <a class="card" href="favicon.html">
            <div class="icon">⭐</div>
            <h2>Generator Favicon</h2>
            <p>Buat favicon dari huruf atau emoji, pilih warna dan bentuk, lalu unduh PNG atau
                salin sebagai data URI.</p>
            <span class="tag">desain</span>
        </a>

        <a class="card" href="reaction.html">
            <div class="icon">⚡</div>
            <h2>Waktu Reaksi</h2>
            <p>Uji kecepatan reaksi Anda: tunggu layar berubah warna, lalu klik secepat mungkin.
                Catat waktu terbaik dan rata-rata.</p>
            <span class="tag">latihan</span>
        </a>
    </main>

    <p class="foot">Dibuat oleh Dwi Fajar Dandy Saputra · <?= date('Y') ?></p>
</body>

</html>
