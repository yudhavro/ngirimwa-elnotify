# Changelog

Semua perubahan penting pada plugin dicatat di file ini.

## 1.2.0 — Stabilitas & penanganan error

### Diperbaiki
- Plugin tidak lagi mengubah zona waktu PHP seluruh situs (`date_default_timezone_set('Asia/Jakarta')` dihapus); WordPress mengharuskan UTC.
- Tidak ada lagi warning "Undefined array key HTTP_HOST" saat WP-Cron/WP-CLI berjalan.
- Nomor admin berupa ID grup (`…@g.us`) tidak lagi rusak saat formulir baru disimpan.
- Timeout kirim 10 detik (sebelumnya 30), agar pengunjung tidak menunggu lama saat mengirim formulir.

### Ditambahkan
- Beberapa penerima admin sekaligus (pisahkan dengan koma), boleh campur nomor dan ID grup.
- Jeda otomatis saat error permanen (API Key salah/terhapus/nonaktif, perangkat logout, kuota habis, langganan nonaktif) + notice di admin. Lanjut lagi setelah Kunci API disimpan ulang.
- Simpan Kunci API langsung mengecek koneksi perangkat (`GET /devices/status`).
- `ref_id` `EF-<nama form>` di setiap pesan untuk Riwayat Pesan NgirimWA.
- Nama menu admin kini **NgirimWA ElNotify** (sebelumnya masih APIvro ElNotify).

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