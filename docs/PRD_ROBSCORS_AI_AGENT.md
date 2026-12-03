# PRODUCT REQUIREMENT DOCUMENT (PRD)
## ROBSCORS — AI WhatsApp Agent Platform

* **Document Version:** 1.0.0 (Living Document)
* **Status:** In Review / Working Draft
* **Author / Project Lead:** ROBSCORS Team
* **Target Audience:** Engineering, AI Architects, Product Designers, Technical Stakeholders

---

## 1. Executive Summary & Vision

### 1.1 Visi Produk
ROBSCORS AI WhatsApp Agent adalah platform agen kecerdasan buatan (Agentic AI) yang berinteraksi langsung melalui WhatsApp secara natural, memiliki memori kontekstual dua lapis (short-term & long-term), mampu mengeksekusi aksi proaktif (reminders & broadcast status), serta memiliki arsitektur alat (*function calling / tool router*) yang fleksibel.

### 1.2 Target Evolusi Produk
1. **Fase 1 (MVP - Personal Assistant):** Agen asisten pribadi untuk produktivitas harian yang berjalan di lingkungan shared hosting minim biaya (Rp0 infrastructure budget).
2. **Fase 2 (Productization & Multi-Tenant):** Layanan B2B / instalasi agen untuk bisnis (UKM/Enterprise) dengan model langganan bulanan (*subscription*), di mana setiap tenant memiliki isolasi data, memori, konfigurasi, dan sesi WhatsApp mandiri.

---

## 2. Problem Statement & Value Proposition

### 2.1 Problem Statement
* Chatbot WhatsApp tradisional berbasis rule-tree (*if-else*) sangat kaku, tidak memiliki ingatan konteks lintas percakapan, dan tidak bisa berinisiatif menghubungi pengguna.
* Solusi AI Agent modern seringkali membutuhkan VPS berbayar, Docker, Redis queue, atau GPU mandiri yang membutuhkan modal awal besar dan tidak ramah shared hosting.
* Ketergantungan pada satu provider AI (vendor lock-in) rentan terhadap masalah *rate-limit*, kuota habis, atau downtime.

### 2.2 Value Proposition
* **Zero-Cost Production Ready:** Didesain khusus berjalan stabil di arsitektur PHP 8.2+ & MySQL shared hosting standar cPanel/hPanel.
* **Resilient Multi-LLM Fallback:** Provider-agnostic dengan failover otomatis (Gemini -> Groq -> DeepSeek -> OpenAI).
* **Decoupled Gateway:** Mendukung berbagai pintu integrasi WhatsApp (Green API cloud gateway, WAHA self-hosted, maupun Mock adapter untuk testing).
* **True Proactive Behavior:** Agen tidak hanya pasif menunggu pesan, tetapi mampu memicu kontak mandiri berdasarkan jadwal dan pengingat via cron jobs.

---

## 3. User Personas & Use Cases

### 3.1 Personas
1. **Individual Power User (Personal Context):**
   * Membutuhkan asisten harian untuk mencatat agenda, menyimpan catatan/fakta penting, menanyakan info terkini via web, dan mengingatkan jadwal secara tepat waktu.
2. **Business Owner / Tenant Admin (Commercial Context):**
   * Ingin memasang asisten CS / admin otomatis di nomor WhatsApp bisnisnya dengan persona, tone, dan data terisolasi tanpa khawatir bocor ke tenant lain.

### 3.2 Key Use Cases
* **UC-01 (Natural Interaction & Contextual Chat):** Pengguna berdiskusi multi-turn dengan agent mengenai topik apa pun.
* **UC-02 (Long-Term Memory Retention):** Pengguna menyebut preferensi ("Saya alergi kacang", "Nama anak saya Budi"), dan agent otomatis menyimpannya ke memori untuk referensi di masa depan.
* **UC-03 (Automated Reminder & Proactive Ping):** Pengguna meminta pengingat via pesan santai ("Ingatkan saya rapat jam 3 sore nanti"), agent memproses waktu dan mengirim notifikasi WhatsApp ketika waktu tiba.
* **UC-04 (Persona & Behavior Dynamic Tuning):** Pengguna mengubah sifat bot secara langsung via chat ("Ganti panggilanmu jadi Jarvis dan bicaralah formal").
* **UC-05 (Multi-Tenant Onboarding):** Sistem mampu mendaftarkan tenant baru dan menghubungkan kredensial WhatsApp unik untuk masing-masing tenant.

---

## 4. System Architecture & High-Level Flow

### 4.1 Block Diagram

```text
                  +--------------------------------+
                  |         WhatsApp User          |
                  +--------------------------------+
                                  |
                                  v
                  +--------------------------------+
                  |  WhatsApp Gateway (Green API/  |
                  |         WAHA Container)        |
                  +--------------------------------+
                                  |
                       (HTTP POST Webhook)
                                  v
                  +--------------------------------+
                  |      index.php (Webhook)       |
                  |     - Tenant Identification    |
                  |     - Webhook Verification     |
                  +--------------------------------+
                                  |
                                  v
                  +--------------------------------+
                  |         AI AGENT CORE          |
                  |  (Prompt Builder & Orchestrator|
                  +--------------------------------+
                     /            |             \
                    /             |              \
                   v              v               v
        +-------------+   +---------------+   +--------------+
        | LLM Engine  |   | Memory Engine |   | Tool Router  |
        | - Gemini    |   | - Short-Term  |   | - Reminders  |
        | - Groq      |   | - Long-Term   |   | - Web Search |
        | - DeepSeek  |   | - Persona/Cfg |   | - WhatsApp   |
        | - Failover  |   |               |   |   Actions    |
        +-------------+   +---------------+   +--------------+
                                  |
                                  v
                  +--------------------------------+
                  |      MySQL (Shared Engine)     |
                  |  Tenants, Users, Conversations,|
                  |   Messages, Memories, Settings |
                  +--------------------------------+
```

### 4.2 Proactive Scheduled Flow (Cron Engine)

```text
       cPanel Cron (Every Minute)
                   |
                   v
          cron_reminder.php
                   |
                   v
         ReminderEngine::run()
                   |
     +-------------+-------------+
     |                           |
[Check due reminders]   [Evaluate proactive jobs]
     |                           |
     +-------------+-------------+
                   |
                   v
         WhatsApp Adapter (Send)
                   |
                   v
              Target User
```

---

## 5. Functional Requirements (FR)

### 5.1 Modul Webhook & WhatsApp Gateway (FR-WA)
* **FR-WA-01:** Sistem wajib mengekspos endpoint webhook publik (`/index.php`) yang mampu memvalidasi payload pesan masuk dari gateway WhatsApp.
* **FR-WA-02:** Sistem wajib mengimplementasikan antarmuka `WhatsAppAdapterInterface` agar gateway dapat ditukar tanpa mengubah core agent logic.
* **FR-WA-03:** Sistem harus memiliki deduplikasi pesan (*Deduplication Cache*) untuk mencegah loop pesan atau pemrosesan berulang dari retry webhook.
* **FR-WA-04:** Sistem mendukung pengiriman pesan teks, balasan kutipan, dan reaksi emoji (*Emoji Reactions*).

### 5.2 Modul LLM Engine & Resiliensi (FR-LLM)
* **FR-LLM-01:** Sistem mendukung abstraksi provider melalui `LLMProviderInterface`.
* **FR-LLM-02:** Sistem wajib menyertakan mekanisme `FallbackChainProvider`: jika provider tingkat pertama mengembalikan HTTP 429 (Rate Limit) atau error koneksi, sistem secara otomatis mencoba provider berikutnya pada rantai.
* **FR-LLM-03:** Sistem mendukung function calling / tool declaration dalam format skema standar (JSON Schema).

### 5.3 Modul Memori & Konteks (FR-MEM)
* **FR-MEM-01 (Short-Term):** Menyimpan N pertukaran pesan terakhir (default: 10-20 pesan) untuk menjaga alur percakapan instan.
* **FR-MEM-02 (Long-Term):** Menyediakan mekanisme ekstraksi fakta/informasi penting tentang user menggunakan tingkat bobot (*low, medium, high*).
* **FR-MEM-03:** Menyediakan tool eksplisit bagi LLM untuk menyimpan (`save_memory`), mencari (`search_memory`), dan menghapus fakta yang usang (`delete_memory`).

### 5.4 Modul Tooling & Function Calling (FR-TOOL)
* **FR-TOOL-01 (Reminder Tools):** Mampu membuat pengingat dengan parsing waktu relatif/absolut (`create_reminder`), melihat daftar (`list_reminders`), dan membatalkan pengingat (`delete_reminder`).
* **FR-TOOL-02 (Persona Tools):** Mengizinkan agen memperbarui konfigurasi nama dan sifatnya (`update_persona`).
* **FR-TOOL-03 (System/Utility Tools):** Menyediakan referensi waktu nyata server (`get_current_time`) dan pencarian web dasar jika diaktifkan (`web_search`).

### 5.5 Modul Multi-Tenant & Keamanan Data (FR-TEN)
* **FR-TEN-01:** Semua entitas database wajib memiliki referensi `tenant_id`.
* **FR-TEN-02:** `TenantContext` harus membatasi query memori, percakapan, dan reminder hanya pada tenant yang sedang aktif dalam sesi eksekusi.
* **FR-TEN-03:** Menyediakan modul onboarding (`OnboardingService`) untuk provisioning tenant baru.

---

## 6. Non-Functional Requirements (NFR)

* **NFR-PERF-01 (Response Latency):** Respons balasan percakapan normal ke WhatsApp diharapkan selesai dalam waktu < 4 detik (bergantung pada latensi provider LLM).
* **NFR-INFRA-01 (Resource Footprint):** Sistem dirancang stateless pada tingkat request PHP (Shared-Nothing Architecture) dengan batas memori maksimal 64MB per execution.
* **NFR-SEC-01 (Credential Isolation):** Kredensial sensitif (API keys, DB password) wajib diisolasi dalam environment variable (`.env`) dan tidak boleh terekspos ke log publik atau response API.
* **NFR-SEC-02 (SQL Injection Prevention):** Seluruh akses basis data wajib menggunakan PDO Prepared Statements dengan parameter binding ketat.
* **NFR-REL-01 (Cron Tolerance):** Scheduler pengingat dirancang idempoten; kegagalan eksekusi satu cron tidak boleh menduplikasi pesan pengingat ke pengguna.

---

## 7. Data Model & Entity Relationship Overview

Entitas utama dalam `database/schema.sql`:
1. `tenants`: Menyimpan identitas tenant/klien, status, dan custom JSON config.
2. `users`: Menyimpan mapping nomor telepon per tenant.
3. `conversations`: Header sesi percakapan user.
4. `messages`: Riwayat chat (user, assistant, system).
5. `memories`: Memori jangka panjang (fakta, preferensi pengguna).
6. `reminders`: Entitas jadwal pengingat, target waktu, dan status eksekusi (`pending`, `sent`, `cancelled`).
7. `settings`: Key-value konfigurasi dinamis bot per tenant.

---

## 8. Release Roadmap & Milestones

| Milestone | Deskripsi | Status |
|---|---|---|
| **M1 - Core Webhook & Mock Adapter** | Pondasi arsitektur PHP, interface, dan mock adapter testing. | Selesai |
| **M2 - LLM Integration & Multi-Provider** | Gemini, Groq, DeepSeek dengan Fallback Chain. | Selesai |
| **M3 - Memory Engine (Dual-Layer)** | MySQL short-term conversation & long-term facts. | Selesai |
| **M4 - Tool Router & Function Calling** | Reminder tools, memory tools, dan parser tool calls. | Selesai |
| **M5 - Live WhatsApp Gateway Integration** | Green API adapter & WAHA adapter integration. | Selesai / Terverifikasi |
| **M6 - Proactive Engine (Cron Scheduler)** | Cron worker pengingat otomatis tiap menit di cPanel. | Selesai |
| **M7 - Multi-Tenant Foundation** | Tenant context, schema isolation, dan multi-user capability. | Selesai di codebase |
| **M8 - Production Hardening & Admin UI** | Dashboard monitoring, analytics, dan UI setup tenant mandiri. | Direncanakan (Next) |

---

## 9. Living Document Change Management

Dokumen ini bersifat fleksibel (*living document*). Setiap perubahan fitur, arsitektur gateway, penambahan tools, atau perubahan model bisnis dapat disesuaikan pada dokumen ini dengan menaikkan sub-versi (misal: 1.1.0, 1.2.0) pada tabel riwayat perubahan.
