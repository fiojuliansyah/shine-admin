<?php

/*
|--------------------------------------------------------------------------
| Update Log (catatan pembaruan aplikasi) — tampil di Dashboard Admin
|--------------------------------------------------------------------------
| Tambahkan entri BARU di paling atas. Setiap entri:
|   'version' => kode unik (dipakai untuk penanda "baru" di browser admin),
|   'date'    => tanggal rilis (Y-m-d),
|   'title'   => judul singkat,
|   'items'   => daftar perubahan: ['type' => 'new'|'fix'|'security'|'improve', 'text' => '...']
*/

return [
    [
        'version' => '2026.12.24',
        'date' => '2026-12-24',
        'title' => 'Pengamanan aplikasi',
        'items' => [
            ['type' => 'security', 'text' => 'Header keamanan di semua halaman (anti clickjacking, HTTPS dipaksa, browser tidak menjalankan file upload sebagai script).'],
            ['type' => 'security', 'text' => 'Password baru minimal 8 karakter berisi huruf & angka; login admin dikunci 15 menit setelah 5 kali gagal; captcha di Lupa Password.'],
            ['type' => 'security', 'text' => 'Admin biasa tidak bisa lagi memberi dirinya role App Administrator; kelola jabatan, tambah/hapus admin, akun Direksi & reset QR khusus App Administrator.'],
            ['type' => 'fix', 'text' => 'Mengedit jabatan tidak lagi menghapus semua izinnya (sebelumnya bisa membuat admin terkunci); role sistem & jabatan yang masih dipakai tidak bisa dihapus.'],
            ['type' => 'security', 'text' => 'Token aplikasi mobile kedaluwarsa setelah 30 hari, pesan error tidak lagi membocorkan detail server, dan akun hasil import tidak lagi memakai password 123456.'],
        ],
    ],
    [
        'version' => '2026.12.23c',
        'date' => '2026-12-23',
        'title' => 'Dashboard Direksi terpisah, akun Direksi & Tambah Admin',
        'items' => [
            ['type' => 'improve', 'text' => 'Dashboard Direksi kini terpisah dari dashboard admin (/direksi), dengan tampilan baru: ringkasan insight, perbandingan bulan lalu, grafik mini, dan navigasi bulan.'],
            ['type' => 'new', 'text' => 'Menu Direksi di manage: buat akun Direksi (email & password) dan pilih perusahaan yang boleh dilihat dengan checkbox.'],
            ['type' => 'new', 'text' => 'Tombol Tambah Admin di menu Admin untuk membuat akun admin baru beserta role dan site.'],
        ],
    ],
    [
        'version' => '2026.12.23b',
        'date' => '2026-12-23',
        'title' => 'Validasi NIK pendaftaran & nonaktifkan akun',
        'items' => [
            ['type' => 'security', 'text' => 'Daftar pelamar wajib mengisi NIK KTP; NIK yang sudah terdaftar tidak bisa dipakai mendaftar lagi (berlaku juga saat mengubah NIK di profil, wizard, OCR & API).'],
            ['type' => 'new', 'text' => 'Nonaktifkan / aktifkan akun dari profil pegawai/admin: akun nonaktif tidak bisa login di dashboard, portal, maupun aplikasi mobile, dan langsung dikeluarkan dari semua perangkat.'],
        ],
    ],
    [
        'version' => '2026.12.23',
        'date' => '2026-12-23',
        'title' => 'Dashboard Direksi',
        'items' => [
            ['type' => 'new', 'text' => 'Dashboard Direksi: pegawai aktif, masuk, resign, turnover, tren 12 bulan, komposisi per PT & project, jenis kelamin, usia, dan masa kerja — dengan filter PT dan periode.'],
            ['type' => 'new', 'text' => 'Daftar kontrak yang akan habis (≤ 60 hari) dan yang sudah lewat tanggal, ringkasan rekrutmen, surat, pergerakan karier, serta kualitas data.'],
        ],
    ],
    [
        'version' => '2026.12.17',
        'date' => '2026-12-17',
        'title' => 'Menu Validasi Data',
        'items' => [
            ['type' => 'new', 'text' => 'Import Data Pegawai: baris yang valid langsung diimport; baris yang tidak valid atau bentrok dengan akun yang sudah ada masuk ke menu Validasi Data.'],
            ['type' => 'new', 'text' => 'Baris tidak valid diperbaiki langsung di menu Validasi Data (kolom bermasalah ditandai), lalu Validasi Ulang & Import.'],
            ['type' => 'new', 'text' => 'Tampilan sandingan Data File vs Akun Pemilik Email vs Akun Pemilik NIK, dengan penanda kolom yang berbeda; data file bisa diubah sebelum diterapkan.'],
            ['type' => 'new', 'text' => 'Penyelesaian: gabungkan akun dobel, lepaskan NIK dari akun yang salah, terapkan ke akun tertentu, buat akun baru, atau abaikan — dengan saran otomatis.'],
        ],
    ],
    [
        'version' => '2026.12.16',
        'date' => '2026-12-16',
        'title' => 'No KK & NPWP wajib, jabatan pakai nama, import pegawai lebih aman',
        'items' => [
            ['type' => 'fix', 'text' => 'Import Data Pegawai: sel kosong tidak lagi menghapus data pegawai yang sudah ada; akses admin tidak ikut hilang saat jabatan diganti.'],
            ['type' => 'improve', 'text' => 'Import Data Pegawai menolak baris dengan NIK/Email ganda di file, NIK/Email milik akun lain, atau Email & NIK yang menunjuk ke dua akun berbeda; pencocokan berdasarkan nama saja dihapus.'],
            ['type' => 'fix', 'text' => 'Jenis kelamin hasil import ("LAKI - LAKI") kini terbaca dan tersimpan sama dengan pilihan di form profil.'],
            ['type' => 'improve', 'text' => 'No KK dan No NPWP wajib diisi di profil pelamar dan wizard Lengkapi Profil (NPWP 15 digit lama atau 16 digit baru).'],
            ['type' => 'improve', 'text' => 'Export & Import Data Pegawai memakai Nama Jabatan, bukan kode jabatan (file lama berisi kode tetap bisa di-import).'],
        ],
    ],
    [
        'version' => '2026.12.15',
        'date' => '2026-12-15',
        'title' => 'Support Ticket',
        'items' => [
            ['type' => 'new', 'text' => 'Menu Support Ticket: laporkan bug/permintaan fitur/pertanyaan dengan deskripsi dan hingga 5 foto screenshot.'],
            ['type' => 'new', 'text' => 'Status progress (Baru, Diproses, Menunggu Info, Selesai, Ditutup) dan status bug (Belum Diverifikasi, Terkonfirmasi, Tidak Bisa Direproduksi, Bukan Bug, Sudah Diperbaiki), dengan riwayat setiap perubahan & komentar.'],
            ['type' => 'improve', 'text' => 'Jumlah tiket yang belum selesai tampil di menu sidebar; foto lampiran bersifat privat dan dibuka lewat pratinjau.'],
        ],
    ],
    [
        'version' => '2026.12.14',
        'date' => '2026-12-14',
        'title' => 'Revisi surat massal, pratinjau dokumen & dialog seragam',
        'items' => [
            ['type' => 'new', 'text' => 'Revisi Surat Massal di Surat Terbit: kolom mengikuti template surat (periode kontrak, kolom surat & variabel kustom), dengan notifikasi WhatsApp/Email ke karyawan.'],
            ['type' => 'new', 'text' => 'Pratinjau dokumen (KTP, KK, Ijazah, dll.) di modal; file dibuka lewat aplikasi, bukan link storage.'],
            ['type' => 'improve', 'text' => 'Semua pesan sukses, error, konfirmasi & loading memakai dialog seragam dengan warna netral.'],
            ['type' => 'fix', 'text' => 'Import PKWT: NIK berawalan huruf tidak lagi tertukar ke satu karyawan; satu karyawan hanya mendapat satu surat per import.'],
            ['type' => 'fix', 'text' => 'Bulk Delete surat mengembalikan nomor surat secara berurutan.'],
            ['type' => 'new', 'text' => 'Tombol Update Log di Dashboard Admin untuk melihat catatan pembaruan aplikasi (khusus admin), dengan penanda titik merah bila ada pembaruan baru.'],
        ],
    ],
    [
        'version' => '2026.12.02',
        'date' => '2026-12-02',
        'title' => 'Crop dokumen pelamar & proses karier dengan surat',
        'items' => [
            ['type' => 'new', 'text' => 'Crop dokumen pelamar dengan deteksi sudut otomatis dan pelurusan perspektif; dokumen langsung terunggah setelah crop.'],
            ['type' => 'new', 'text' => 'Mutasi, promosi, demosi & resign wajib menerbitkan surat; data proses terisi otomatis ke variabel template.'],
            ['type' => 'new', 'text' => 'Revisi periode kontrak per karyawan & massal tanpa mereset tanda tangan.'],
            ['type' => 'new', 'text' => 'Command users:reset-passwords untuk reset password akun non-admin.'],
            ['type' => 'improve', 'text' => 'Wizard onboarding: preview & scan KTP otomatis saat foto dipilih, badge "File siap" pada dokumen, isian tidak hilang saat ada kesalahan input, dan loading di setiap proses.'],
            ['type' => 'improve', 'text' => 'Deteksi sudut dokumen berjalan di latar belakang sehingga halaman tidak membeku; pelurusan dokumen jauh lebih cepat.'],
            ['type' => 'fix', 'text' => 'Halaman konfigurasi WhatsApp menampilkan alasan bila QR Code tidak muncul, dengan tombol Coba Lagi.'],
        ],
    ],
    [
        'version' => '2026.11.27',
        'date' => '2026-11-27',
        'title' => 'Onboarding pelamar & keamanan',
        'items' => [
            ['type' => 'new', 'text' => 'Wizard "Lengkapi Profil" 5 langkah untuk pelamar baru (data diri, alamat, fisik, kontak & rekening, dokumen).'],
            ['type' => 'new', 'text' => 'Template Pesan & konfirmasi notifikasi WhatsApp/Email saat memindahkan status pelamar.'],
            ['type' => 'new', 'text' => 'Lupa password pelamar via Email, dan captcha Cloudflare Turnstile di login & daftar.'],
            ['type' => 'security', 'text' => 'Menutup akses import/export data pegawai dari akun pelamar, membatasi surat hanya untuk pemiliknya, dan mengamankan upload file serta isi surat.'],
            ['type' => 'fix', 'text' => 'OTP lupa password kini kedaluwarsa setelah 10 menit dan dibatasi 5 kali salah.'],
            ['type' => 'security', 'text' => 'Isi surat & tanda tangan tidak bisa disisipi kode berbahaya; login API & pelamar dibatasi jumlah percobaannya.'],
            ['type' => 'fix', 'text' => 'Menghapus surat tidak lagi mengosongkan NIK karyawan; nomor surat tidak lagi bisa dobel saat diproses bersamaan.'],
            ['type' => 'fix', 'text' => 'Bulk Update / Offering tidak membuat data dobel saat tombol diklik dua kali.'],
            ['type' => 'improve', 'text' => 'Halaman admin lebih cepat: jumlah pelamar per status di sidebar dihitung dalam satu query.'],
        ],
    ],

    [
        'version' => '2026.11.24',
        'date' => '2026-11-24',
        'title' => 'Data pegawai, Surat Terbit & OCR KTP',
        'items' => [
            ['type' => 'new', 'text' => 'Menu Actions di Data Pegawai: Lihat Resume (sama dengan Surat Terbit) dan Edit Profil untuk proses mutasi/resign.'],
            ['type' => 'improve', 'text' => 'Kolom No Surat di Data Pegawai menampilkan semua surat (mis. Penempatan & PKWT), tidak hanya yang terbaru.'],
            ['type' => 'improve', 'text' => 'Variabel surat yang datanya kosong tidak lagi menampilkan teks "belum ada ...".'],
            ['type' => 'improve', 'text' => 'Export & Import Surat Terbit memakai satu file dan satu modal, dengan pilihan template & site berbasis pencarian.'],
            ['type' => 'improve', 'text' => 'Popup loading otomatis tertutup setelah file selesai diunduh.'],
            ['type' => 'new', 'text' => 'OCR KTP memakai layanan Amanai tanpa pilihan metode; foto KTP otomatis tersimpan ke dokumen karyawan.'],
            ['type' => 'improve', 'text' => 'Pilihan posisi di halaman resume dapat dicari; tombol login Google di halaman daftar pelamar dihapus.'],
        ],
    ],
];
