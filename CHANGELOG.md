# Changelog

Semua perubahan penting pada plugin dicatat di file ini.

## 1.1.0 — Update API dan Rebranding

### Diubah
- API endpoint diubah dari api.yudhavro.com ke dash.ngirimwa.com
- Authentication header diubah dari X-API-Key ke x-api-key (lowercase)
- Semua teks user-facing diperbarui untuk menggunakan branding NgirimWA
- Dokumentasi README diperbarui dengan nama plugin baru

### Catatan
- Implementasi API NgirimWA sudah benar dan tidak ada perubahan fungsional
- Nama fungsi internal tetap menggunakan prefix `apivro_` untuk kompatibilitas backward

## 1.0.0 — Rilis awal yang stabil

### Fitur
- Plugin notifikasi WhatsApp untuk Elementor Pro: kirim pesan ke pengguna dan admin saat formulir dikirim.
- Format pesan kustom untuk pengguna dan admin.

### Peningkatan
- Helper redirect yang aman (apivro_elnotify_redirect) dengan fallback JS/meta refresh untuk menghindari peringatan "headers already sent".
- Sistem notifikasi (admin notice) berbahasa Indonesia untuk aksi: simpan kunci API, tambah formulir, edit formulir, hapus formulir.
- Validasi nonce pada operasi simpan dan hapus.

### Perbaikan
- Mengatasi peringatan "Cannot modify header information" dari output yang sudah terkirim sebelumnya dengan pola redirect yang robust.
- Penanganan error yang lebih jelas untuk sesi tidak valid, data tidak lengkap, dan duplikasi nama formulir.

### Catatan
- Untuk menggunakan plugin ini Anda memerlukan API Key dari layanan NgirimWA. Ambil API Key di https://dash.ngirimwa.com