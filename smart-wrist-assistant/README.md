# Smart Wrist Assistant (SWRIST) - IoT WhatsApp Personal Assistant

Proyek Tugas Akhir: **Asisten Pintar Diri (Wearable IoT + Shared Hosting PHP Backend + AI WhatsApp Agent)**

## 📌 Deskripsi Proyek
`smart-wrist-assistant` adalah sistem wearable IoT berbentuk jam/gelang pintar berbasis **ESP32** yang terintegrasi secara dua arah dengan **Shared Hosting Backend (PHP/MySQL)** dan **WhatsApp AI Agent (Google Gemini API)**. Perangkat ini berfungsi sebagai asisten pribadi harian yang memantau aktivitas, memberikan pengingat haptik (getar), serta mengirimkan laporan harian otomatis ke WhatsApp pengguna.

---

## 🚀 Fitur Utama
1. **Smart Schedule & Task Reminders (HTTP Polling):**
   * ESP32 melakukan polling HTTP ringan tiap 5–10 detik ke backend hosting.
   * Jam bergetar & menampilkan pengingat ringkas di layar OLED.
   * WhatsApp menerima ringkasan konteks detail tugas/jadwal dari AI Agent.
2. **Daily Telemetry & Status Report:**
   * Jam memantau level baterai, status sensor aktivitas (MPU6050), dan uptime.
   * Setiap sore/malam, cPanel Cronjob memicu AI Gemini untuk menyusun laporan harian yang menarik dan mengirimkannya ke WhatsApp pengguna.
3. **Control & Quick Commands / SOS:**
   * Tombol pintar di jam untuk memicu perintah darurat / status cepat ke WhatsApp via REST API (`api.php?action=trigger_action`).

---

## 📁 Struktur Direktori Backend (Shared Hosting Ready)

```text
smart-wrist-assistant/
├── docs/                             # Dokumentasi Tugas Akhir & Spesifikasi API
│   └── architecture.md               # Arsitektur Hardware, Shared Hosting & Flow WhatsApp
├── firmware/                         # Kode Program Perangkat IoT ESP32 (Arduino / C++)
│   └── src/                          # Source code firmware ESP32 (HTTP Client)
└── backend_bridge/                   # Backend PHP untuk Shared Hosting (cPanel)
    ├── database_iot.sql              # Skema Tabel MySQL tambahan IoT
    ├── config.php                    # Koneksi Database & Helper API
    ├── api.php                       # REST API Utama (telemetry, poll_command, trigger_action)
    ├── daily_report_cron.php         # Cronjob cPanel Laporan Harian
    └── test_api.php                  # Web Tester & Simulator API Browser
```

---

## 🛠️ Persyaratan Deploy Shared Hosting (cPanel / Hostinger)
1. **PHP:** Versi 7.4 / 8.0 / 8.1 / 8.2 (Sudah didukung semua shared hosting).
2. **Database:** MySQL / MariaDB (Import file `database_iot.sql`).
3. **WhatsApp Gateway:** Green API / Fonnte (bebas kuota testing).
