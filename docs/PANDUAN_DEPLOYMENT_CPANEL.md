# Panduan Lengkap: Deployment Project wa-agent ke cPanel Hosting (Metode Subfolder)

Panduan ini dibuat khusus untuk memandu Anda **langkah demi langkah dari awal** dalam men-deploy **ROBSCORS AI WhatsApp Agent** ke cPanel Hosting (menggunakan Metode 2: Subfolder di `public_html`).

---

## 📋 Ringkasan Alur Deployment

```text
[ Laptop Anda ]
    └── Kompres seluruh project jadi file wa-agent.zip
         │
         ▼ (Upload via File Manager cPanel)
[ cPanel Hosting ] (public_html/wa-agent/)
         ├── Database MySQL cPanel (phpMyAdmin)
         └── File .env Konfigurasi Cloud
         │
         ▼ (Set Webhook URL Baru)
[ Green-API Console ] (https://domain-anda.com/wa-agent/public/webhook.php)
         │
         ▼
[ AI WhatsApp Agent AKTIF 24/7 NONSTOP ] (Laptop Boleh Dimatikan!)
```

---

## 🚀 Langkah demi Langkah Deployment ke cPanel

### Langkah 1: Zip File Project di Laptop Anda

1. Buka File Explorer di laptop Anda:
   `c:\Users\ACER\Documents\Website\wa-agent`
2. Pastikan file tersembunyi (*Hidden items*) diaktifkan di menu View Windows agar file `.env` ikut terbawa.
3. Pilih seluruh folder & file di dalam proyek (`config`, `public`, `src`, `vendor`, `logs`, `.env`, `composer.json`, dll).
4. Klik kanan -> **Compress to ZIP file** (atau *Send to -> Compressed (zipped) folder*).
5. Beri nama file: **`wa-agent.zip`**.

---

### Langkah 2: Buat Database MySQL & Import di cPanel

1. Login ke **cPanel Hosting** Anda.
2. Cari dan masuk ke menu **MySQL® Databases**:
   - Buat Database Baru, misal: `namaku_robscors`.
   - Buat User Database Baru, misal: `namaku_agent`, isi passwordnya yang kuat.
   - Di bagian **Add User To Database**, pilih user & database tadi, klik **Add**, lalu centang **ALL PRIVILEGES** -> klik **Make Changes**.
3. Kembali ke menu cPanel utama, buka **phpMyAdmin**:
   - Pilih nama database `namaku_robscors` di sebelah kiri.
   - Klik tab **Import** di bagian atas.
   - Klik **Choose File**, pilih file `database/schema.sql` (atau file export database Anda).
   - Klik **Import** di bagian bawah.

---

### Langkah 3: Upload & Ekstrak File di cPanel File Manager

1. Di cPanel utama, masuk ke menu **File Manager**.
2. Masuk ke folder **`public_html`**.
3. Klik tombol **+ Folder** (di kiri atas cPanel File Manager), buat folder baru bernama:
   **`wa-agent`**
4. Masuk ke dalam folder `public_html/wa-agent/`.
5. Klik tombol **Upload** (di atas), pilih file **`wa-agent.zip`** dari laptop Anda.
6. Tunggu proses upload sampai bar hijau mencapai **100%**.
7. Kembali ke File Manager, klik kanan pada file `wa-agent.zip` -> pilih **Extract** -> klik **Extract File(s)**.

---

### Langkah 4: Sesuaikan File `.env` di cPanel

1. Di dalam folder `public_html/wa-agent/`, cari file **`.env`**.
   *(Jika file `.env` tidak kelihatan, klik tombol **Settings** di pojok kanan atas File Manager cPanel, centang **Show Hidden Files (dotfiles)**, lalu klik Save)*.
2. Klik kanan file `.env` -> pilih **Edit**.
3. Sesuaikan informasi database dengan data cPanel dari Langkah 2:
   ```env
   # Database Configuration (cPanel MySQL)
   DB_HOST=localhost
   DB_PORT=3306
   DB_NAME=namaku_robscors
   DB_USER=namaku_agent
   DB_PASSWORD=password_db_cpanel_anda

   # LLM Provider Configuration
   GEMINI_API_KEY=your_gemini_api_key_here
   LLM_PROVIDER=gemini

   # WhatsApp Configuration
   WHATSAPP_PROVIDER=green-api
   GREEN_API_ID_INSTANCE=your_green_api_id_instance
   GREEN_API_TOKEN_INSTANCE=your_green_api_token_instance
   GREEN_API_HOST=https://7105.api.greenapi.com
   ```
4. Klik **Save Changes**.

---

### Langkah 5: Uji Coba URL Webhook di Browser

1. Buka browser dan buka alamat URL webhook baru Anda:
   ```text
   https://domain-anda.com/wa-agent/public/webhook.php
   ```
   *(Ganti `domain-anda.com` dengan nama domain hosting cPanel Anda)*.
2. Jika layar browser menampilkan pesan JSON berikut:
   ```json
   {"error":"Method Not Allowed. Use POST."}
   ```
   **BERARTI SERVER HOSTING CPANEL ANDA SUDAH 100% SIAP DAN AKTIF!** 🎉

---

### Langkah 6: Update Webhook URL di Dashboard Green-API

1. Buka browser dan login ke **[Green-API Console](https://console.green-api.com/)**.
2. Masuk ke tab **Settings** pada Instance Anda.
3. Ubah kolom **`Webhook Url`** menjadi URL domain cPanel Anda:
   ```text
   https://domain-anda.com/wa-agent/public/webhook.php
   ```
4. Pastikan saklar event **`incomingMessageReceived`** (dan `outgoingMessageReceived`) tetap bernilai **Yes / Green**.
5. Klik **Save Changes**.

---

### 🎉 Selesai!

AI WhatsApp Agent Anda sekarang **SUDAH LIVE 24/7 DI SERVER CLOUD**!
* **Laptop Anda sudah bisa dimatikan.**
* AI Agent akan tetap otomatis membalas setiap pesan WhatsApp yang masuk kapan saja secara nonstop.
