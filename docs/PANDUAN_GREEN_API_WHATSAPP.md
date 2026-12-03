# Panduan Lengkap: Cara Menggunakan Green-API WhatsApp Gateway (Pemula-Friendly)

Panduan ini dibuat khusus untuk memandu Anda **langkah demi langkah dari awal** sesuai dengan tampilan layar Green-API Console yang sedang Anda buka saat ini.

---

## 📋 Ringkasan Alur Kerja

```text
[ HP Pengirim Pesan ]
         │
         │ (Kirim pesan WA)
         ▼
 [ Green-API Cloud ] (Menerima pesan via WhatsApp)
         │
         │ (Mengirim pesan masuk via Webhook / ngrok)
         ▼
 [ Webhook PHP Anda ] (http://localhost/wa-agent/public/webhook.php)
         │
         ├── Otak AI (Gemini API)
         ├── Memori MySQL (XAMPP MariaDB)
         └── Pengeksekusi Tools (Reminder & Waktu)
         │
         │ (Mengirim balasan AI kembali via REST API Green-API)
         ▼
 [ HP Pengirim Pesan ] (Menerima balasan AI secara otomatis!)
```

---

## 🚀 Langkah 1: Buat Instance Baru di Green-API

1. Di layar browser Anda yang sedang terbuka (**console.green-api.com**):
   - Klik tombol hijau **`+ Create an instance`** (atau tombol *Create an instance* di sebelah kiri).
2. Pada pilihan tarif/plan:
   - Pilih tarif **Developer** / **Free** (Rp 0 / $0 per bulan).
   - Klik **Create**.
3. Instance baru Anda berhasil dibuat!

---

## 🔑 Langkah 2: Dapatkan `idInstance` dan `apiTokenInstance`

1. Setelah instance dibuat, klik pada instance tersebut untuk membuka halaman detailnya.
2. Di bagian atas layar, Anda akan melihat dua informasi penting:
   - **`idInstance`** (Contoh: `7101234567`)
   - **`apiTokenInstance`** (Contoh: `d1e2f3a4b5c6d7e8f9...`)
3. **Catat / salin kedua kode tersebut**.

---

## 📱 Langkah 3: Scan QR Code dengan WhatsApp HP Anda

1. Pada halaman instance Green-API tersebut, cari menu/tombol **QR code** (atau **Get QR code**).
2. Di layar laptop Anda akan muncul **QR Code**.
3. Buka aplikasi **WhatsApp** di HP Anda:
   - Ketik **Menu titik tiga (⋮)** di kanan atas (Android) atau **Pengaturan / Settings** (iPhone).
   - Pilih **Perangkat Tertaut (Linked Devices)**.
   - Ketik **Tautkan Perangkat (Link a Device)**.
4. Arahkan kamera HP Anda untuk **Scan QR Code** yang ada di layar laptop.
5. Tunggu beberapa detik hingga status di Green-API berubah menjadi **Authorized** / **Authorized (Working)**.

---

## ⚙️ Langkah 4: Masukkan Credentials ke File `.env` Project

1. Buka folder project Anda di VS Code / Antigravity editor:
   `c:\Users\ACER\Documents\Website\wa-agent\.env`
2. Cari atau tambahkan konfigurasi berikut pada file `.env`:
   ```env
   # WhatsApp Provider Configuration
   WHATSAPP_PROVIDER=green-api
   GREEN_API_ID_INSTANCE=7101xxxxxx        <-- Ganti dengan idInstance Anda
   GREEN_API_TOKEN_INSTANCE=d1e2f3xxxxxx   <-- Ganti dengan apiTokenInstance Anda
   GREEN_API_HOST=https://api.green-api.com
   ```
3. Simpan file `.env` (Ctrl + S).

---

## 🌐 Langkah 5: Buat URL Webhook Lokal Menggunakan npx (localtunnel / ngrok)

Green-API di internet membutuhkan akses untuk mengirim pesan masuk ke script PHP di komputer Anda (`localhost`). 
*(Di laptop Anda sudah terinstall Node.js & npx, jadi Anda tidak perlu mengunduh installer terpisah!)*

Buka **Command Prompt (CMD)** atau **PowerShell**, lalu jalankan salah satu perintah berikut:

### Opsi A: Menggunakan LocalTunnel (Paling Mudah, Tanpa Daftar Akun)
Ketik perintah ini di Command Prompt:
```bash
npx localtunnel --port 80
```
*(Ganti `80` dengan port XAMPP Anda jika menggunakan port custom, misal `8000`)*.

Akan muncul URL online seperti:
`your url is: https://funny-tiger-99.loca.lt`
Salin URL tersebut (`https://funny-tiger-99.loca.lt`).

---

### Opsi B: Menggunakan ngrok via npx
Atau jika ingin menggunakan ngrok, ketik perintah ini di Command Prompt:
```bash
npx ngrok http 80
```
Salin URL HTTPS pada bagian **Forwarding** (contoh: `https://a1b2-34-56-78.ngrok-free.app`).

---

## 🔗 Langkah 6: Hubungkan Webhook di Dashboard Green-API

1. Kembali ke browser di halaman **Console Green-API**.
2. Masuk ke tab **Settings** pada Instance Anda.
3. Cari bagian **Webhook Settings**:
   - Kolom **URL for receiving notifications**: Masukkan URL ngrok Anda diikuti path webhook PHP.
     *Contoh:*
     `https://a1b2-34-56-78.ngrok-free.app/wa-agent/public/webhook.php`
     *(Atau jika di dalam htdocs langsung: `https://a1b2-34-56-78.ngrok-free.app/public/webhook.php`)*
4. Centang pada pilihan event:
   - ✅ **`incomingMessageReceived`**
5. Klik **Save** / **Save Settings**.

---

## 🎉 Langkah 7: Uji Coba Chatting Live di WhatsApp!

Sekarang AI Agent Anda **SUDAH LIVE DAN AKTIF**!

Cobalah melakukan pengujian:
1. Kirim pesan WhatsApp dari nomor lain ke nomor WhatsApp yang Anda pertautkan tadi:
   - **Tes Menyapa:**
     > *"Halo! Siapa kamu?"*
   - **Tes Ingatan / Memori:**
     > *"Saya suka belajar AI Engineering."*
   - **Tes Pengingat (Reminder):**
     > *"Ingatkan saya besok jam 8 pagi untuk rapat project."*
2. AI Agent akan memproses pesan melalui Gemini API & MariaDB XAMPP, lalu membalasnya secara otomatis langsung di WhatsApp!

---

## 🔍 Troubleshooting (Solusi Jika Mengalami Kendala)

* **Status Green-API belum Ready?**
  Jalankan pengujian via terminal:
  ```bash
  php test_green_api.php
  ```
  Jika muncul tulisan *SIAP*, berarti file `.env` Anda sudah berhasil dibaca dengan benar.

* **Pesan Masuk Tidak Dibalas?**
  1. Pastikan jendela Command Prompt `ngrok` **tetap terbuka/aktif**.
  2. Pastikan Apache & MySQL di XAMPP Control Panel dalam keadaan **Start/Running**.
  3. Cek log error di file `logs/agent.log`.
