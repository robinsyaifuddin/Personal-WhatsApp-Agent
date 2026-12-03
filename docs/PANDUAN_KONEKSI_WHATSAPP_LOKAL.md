# Panduan Lengkap: Cara Menyambungkan AI Agent ke WhatsApp Asli di Komputer Lokal (Pemula-Friendly)

Panduan ini dibuat khusus untuk memandu Anda **langkah demi langkah dari awal** dalam menghubungkan **ROBSCORS AI WhatsApp Agent** di komputer lokal Anda (Windows / XAMPP) ke akun **WhatsApp asli di HP Anda**.

---

## 📋 Ringkasan Alur Kerja

```text
[ HP Anda (WhatsApp App) ]
         │
         │ (Scan QR Code untuk login)
         ▼
 [ WAHA Gateway Lokal ] (Menjalankan WhatsApp Web di background: http://localhost:3000)
         │
         │ (Mengirim pesan masuk via Webhook)
         ▼
 [ Webhook PHP Anda ] (http://localhost/wa-agent/public/webhook.php)
         │
         ├── Otak AI (Gemini API)
         ├── Memori MySQL (XAMPP MariaDB)
         └── Pengeksekusi Tools (Reminder & Waktu)
         │
         │ (Mengirim balasan AI kembali ke WAHA)
         ▼
 [ HP Pengirim Pesan ] (Menerima balasan AI secara otomatis di WhatsApp!)
```

---

## 🛠️ Persiapan Awal (Prasyarat)

Sebelum mulai, pastikan Anda memiliki:
1. **HP dengan Aplikasi WhatsApp** yang aktif.
2. **XAMPP / Apache + MySQL** yang sudah berjalan di Windows Anda (sudah ada di komputer Anda).
3. **Docker Desktop untuk Windows** *(Rekomendasi terbaik & termudah)*:
   - Jika belum punya Docker Desktop, Anda bisa mendownloadnya gratis di: [https://www.docker.com/products/docker-desktop/](https://www.docker.com/products/docker-desktop/)
   - Install dan buka Docker Desktop sampai statusnya menunjukkan **Docker is running** (ikon paus di taskbar).

---

## 🚀 Langkah demi Langkah dari Awal

### Langkah 1: Pastikan Web Server XAMPP Aktif

1. Buka **XAMPP Control Panel** di Windows Anda.
2. Klik tombol **Start** pada **Apache** dan **MySQL**.
3. Buka browser (Chrome/Edge) dan akses URL berikut untuk memastikan file webhook proyek Anda dapat diakses oleh server lokal:
   ```text
   http://localhost/wa-agent/public/webhook.php
   ```
   *(Atau sesuaikan nama folder jika berada di `htdocs` XAMPP, contoh: `http://localhost:8000/public/webhook.php`)*.
4. Jika tampil pesan JSON berikut, berarti Web Server PHP Anda **sudah siap**:
   ```json
   {"error":"Method Not Allowed. Use POST."}
   ```

---

### Langkah 2: Jalankan WAHA Gateway di Komputer Lokal

WAHA (WhatsApp HTTP API) adalah program gratis yang berfungsi menghubungkan WhatsApp di HP Anda dengan script PHP kita.

1. Buka **Command Prompt (CMD)** atau **PowerShell** di Windows Anda.
2. Ketik command berikut lalu tekan **Enter**:
   ```bash
   docker run -it --rm -p 3000:3000/tcp devlikeapro/waha
   ```
3. Tunggu beberapa saat sampai Docker selesai mendownload dan menampilkan log bertuliskan `Server is listening on http://0.0.0.0:3000`.

> **Catatan:** Jangan tutup jendela Command Prompt/PowerShell ini selama Anda ingin menggunakan AI WhatsApp Agent.

---

### Langkah 3: Scan QR Code dengan HP Anda

1. Buka browser di komputer Anda dan buka alamat ini:
   ```text
   http://localhost:3000/dashboard
   ```
2. Anda akan melihat **Dashboard WAHA**.
3. Buka aplikasi **WhatsApp** di HP Anda:
   - Ketik **Menu titik tiga (⋮)** di kanan atas (Android) atau **Pengaturan / Settings** (iPhone).
   - Pilih **Perangkat Tertaut (Linked Devices)**.
   - Ketik **Tautkan Perangkat (Link a Device)**.
4. Arahkan kamera HP Anda untuk **Scan QR Code** yang muncul di layar laptop (`http://localhost:3000/dashboard`).
5. Tunggu 5-10 detik sampai status di Dashboard WAHA berubah menjadi **CONNECTED / WORKING**.

---

### Langkah 4: Hubungkan Webhook WAHA ke Script PHP Lokal

Agar setiap ada pesan WA masuk di HP Anda, WAHA langsung meneruskannya ke AI Agent PHP Anda:

1. Di **Dashboard WAHA** (`http://localhost:3000/dashboard`), masuk ke menu **Sessions** -> klik **default** (atau Webhook Settings).
2. Isi kolom **Webhook URL** dengan alamat script PHP Anda:
   ```text
   http://host.docker.internal/wa-agent/public/webhook.php
   ```
   *Catatan:* `host.docker.internal` digunakan agar kontainer Docker WAHA dapat menghubungi XAMPP Apache yang berjalan di Windows Host Anda.
   *(Jika XAMPP Anda berjalan di port custom, misal 8000, gunakan `http://host.docker.internal:8000/public/webhook.php`)*.
3. Centang event: **message** dan **message.any**.
4. Klik **Save / Update**.

---

### Langkah 5: Aktifkan Provider WAHA di File `.env` Project

1. Buka folder project Anda di VS Code / Antigravity: `c:\Users\ACER\Documents\Website\wa-agent`.
2. Buka file `.env` (atau buat dari `.env.example` jika belum ada).
3. Cari baris konfigurasi WhatsApp dan ubah nilainya menjadi:
   ```env
   # WhatsApp Gateway Configuration
   WHATSAPP_PROVIDER=waha
   WAHA_BASE_URL=http://localhost:3000
   WAHA_SESSION=default
   WAHA_API_KEY=
   ```
4. Simpan file `.env`.

---

### Langkah 6: Uji Coba Chatting Langsung di WhatsApp! 🎉

Sekarang AI WhatsApp Agent Anda **SUDAH AKTIF LIVE** di HP Anda!

Cobalah melakukan pengujian:
1. Minta teman/nomor WA lain mengirim pesan ke nomor WhatsApp yang baru saja Anda tautkan.
2. Atau kirim pesan dari nomor Anda sendiri / nomor lain:
   - **Tes Menyapa:**
     > *"Halo! Siapa kamu?"*
   - **Tes Ingatan / Memori:**
     > *"Saya suka belajar AI Engineering dan bahasa Python."*
   - **Tes Reminder (Pengingat):**
     > *"Ingatkan saya besok jam 8 pagi untuk belajar Python."*
   - **Tes Cek Waktu:**
     > *"Jam berapa sekarang?"*

3. AI Agent akan secara otomatis:
   - Memahami pesan Anda;
   - Mengambil/menyimpan informasi di MySQL;
   - Membalas pesan secara instan langsung di WhatsApp!

---

## 🔍 FAQ & Troubleshooting (Solusi Jika Terjadi Masalah)

### ❓ Bagaimana cara mematikan WAHA jika sudah selesai?
Tekan `Ctrl + C` pada jendela Command Prompt yang menjalankan Docker WAHA.

### ❓ Mengapa WAHA tidak membalas pesan WhatsApp saya?
1. **Cek Log Agent**: Buka file `c:\Users\ACER\Documents\Website\wa-agent\logs\agent.log` untuk melihat apakah ada error di script PHP.
2. **Cek Koneksi Webhook**: Pastikan URL Webhook di WAHA menggunakan `http://host.docker.internal/...` bukan `http://localhost/...` agar Docker bisa mengakses XAMPP Windows.
3. **Cek API Key Gemini**: Pastikan `GEMINI_API_KEY` di file `.env` terisi dengan benar.

---

## 📚 Dokumen Terkait
- [ROBSCORS_PROJECT_CONTEXT.md](file:///c:/Users/ACER/Documents/Website/wa-agent/ROBSCORS_PROJECT_CONTEXT.md) — Konteks Lengkap Proyek
- [.devin/skills/robscors-agent/SKILL.md](file:///c:/Users/ACER/Documents/Website/wa-agent/.devin/skills/robscors-agent/SKILL.md) — Panduan Skill Proyek
- [walkthrough.md](file:///C:/Users/ACER/.gemini/antigravity/brain/b9aca650-e24b-4539-b47d-79187ea1137e/walkthrough.md) — Laporan Milestone Terakhir
