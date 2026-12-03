# ROBSCORS AI WhatsApp Agent Skill

Skill ini menyediakan konteks dan panduan khusus untuk pengembangan proyek ROBSCORS AI WhatsApp Agent.

## Deskripsi Proyek

ROBSCORS adalah AI WhatsApp Agent yang dikembangkan dengan pendekatan vibecoding. Target awal adalah personal WhatsApp AI Agent, dengan tujuan jangka panjang menjadi produk/jasa instalasi AI WhatsApp Agent untuk pelanggan.

## Constraint Utama

- **Budget:** Rp0
- **Infrastruktur:** Shared hosting dengan PHP 8.2-8.3, MySQL, SSH, Cron
- **Tidak ada:** Node.js App, Docker, VPS berbayar
- **LLM:** Gemini API free tier untuk MVP (provider-agnostic architecture)
- **WhatsApp:** WAHA dipertimbangkan tetapi harus sebagai adapter layer

## Workflow Development

Ikuti proses ini secara ketat:

```
Understand → Inspect → Analyze → Design → Implement → Test → Verify → Document
```

## Prinsip Prioritas

```
Correctness > Security > Reliability > Maintainability > Simplicity > Performance > Scalability > Cost
```

## Aturan Penting

1. **JANGAN berasumsi** tentang environment tanpa inspeksi
2. **JANGAN merombak project** tanpa alasan teknis yang jelas
3. **JANGAN install dependency** tanpa alasan yang valid
4. **JANGAN expose secrets** (API key, password, token)
5. **JANGAN memberikan LLM akses arbitrary** ke shell, SQL, filesystem, atau network
6. **JANGAN mengintegrasikan WhatsApp** sebelum Agent Core stabil
7. **JANGAN membuat RAG** sebelum basic agent bekerja
8. **JANGAN membuat multi-tenant** sebelum personal MVP bekerja

## Milestone Development

### Milestone 0 — Discovery (SELESAI)
- ✅ Inspect environment (PHP 8.2.12, Composer 2.7.0, MariaDB 10.4.32)
- ✅ Identifikasi framework (Plain PHP)
- ✅ Identifikasi database (MySQL/MariaDB)
- ✅ Identifikasi PHP extensions (curl, openssl, json, mysqli, pdo_mysql)
- ✅ Environment report dibuat
- ✅ Git repository diinisialisasi
- ✅ Project structure dibuat (modular monolith)
- ✅ Composer setup dengan PSR-4 autoloading
- ✅ Database 'robscors' dibuat
- ✅ Database schema diimplementasikan (5 tabel: users, conversations, messages, memories, reminders)
- ✅ Environment configuration templates dibuat (.env.example, .gitignore)
- ✅ Git identity dikonfigurasi (local)
- ✅ Initial commit dibuat

### Milestone 1 — LLM Connection (SELESAI)
- ✅ Buat proof of concept PHP → Gemini API
- ✅ Verifikasi API key bekerja
- ✅ Verifikasi HTTP request bekerja
- ✅ Verifikasi response dapat diparse
- ✅ Implement error handling dasar
- ✅ Buat provider abstraction layer
- ✅ Implement Gemini Provider dengan model gemini-3.6-flash
- ✅ Buat LLM Provider Factory untuk easy switching
- ✅ Testing koneksi berhasil
- ✅ Configuration file dibuat

### Milestone 2 — Basic Agent Core (SELESAI)
- ✅ Tambahkan system instruction
- ✅ Tambahkan conversation input handling
- ✅ Tambahkan structured response
- ✅ Implement provider abstraction di Agent level
- ✅ Tambahkan basic logging
- ✅ Agent Core class dibuat dengan conversation handling
- ✅ Logger class dibuat untuk activity logging
- ✅ Configuration file untuk agent dibuat
- ✅ Testing agent core berhasil dengan 5 test scenarios
- ✅ Auto-trimming conversation history diimplementasikan

### Milestone 3 — MySQL Memory (SELESAI)
- ✅ Buat database schema (users, conversations, messages, memories, reminders)
- ✅ Implement database connection (`DatabaseConnection.php`)
- ✅ Implement user management (`UserRepository.php`)
- ✅ Implement conversation history storage (`ConversationRepository.php`)
- ✅ Implement long-term memory persistence & CRUD (`MemoryRepository.php`)
- ✅ Implement MemoryManager & auto-inject user facts into Agent system prompt context (`MemoryManager.php`)
- ✅ Testing end-to-end dengan `test_memory.php` (6 test scenarios passed)
- ✅ API key tetap disimpan di `.env` (tidak di database)

### Milestone 4 — Tool Calling (SELESAI)
- ✅ Implement tool system contract (`ToolInterface.php`)
- ✅ Buat tool router & registry terpusat (`ToolRouter.php`)
- ✅ Implement tool validation & allowlist system (mencegah arbitrary SQL/shell)
- ✅ Implement utility tools (`GetTimeTool.php`)
- ✅ Implement memory tools (`SaveMemoryTool.php`, `SearchMemoryTool.php`)
- ✅ Implement ReAct tool execution loop pada Agent Core (`AgentCore.php`)
- ✅ Testing end-to-end dengan `test_tools.php` (5/5 test scenarios passed)

### Milestone 5 — Reminder (SELESAI)
- ✅ Buat reminders table di database MySQL (`database/schema.sql`)
- ✅ Implement reminder CRUD repository (`ReminderRepository.php`)
- ✅ Implement `create_reminder` tool (`CreateReminderTool.php`)
- ✅ Implement `list_reminders` tool (`ListRemindersTool.php`)
- ✅ Implement `update_reminder` tool (`UpdateReminderTool.php`)
- ✅ Implement `delete_reminder` tool (`DeleteReminderTool.php`)
- ✅ Implement Cron scheduler engine & atomic idempotency (`ReminderEngine.php`)
- ✅ Buat CLI Cron script entrypoint (`cron_reminder.php`)
- ✅ Testing end-to-end dengan `test_reminder.php` (4/4 test scenarios passed)

### Milestone 6 — WhatsApp (SELESAI)
- ✅ Implement WhatsApp adapter contract interface (`WhatsAppAdapterInterface.php`)
- ✅ Implement `MockWhatsAppAdapter.php` untuk zero-dependency automated testing
- ✅ Implement `WAHAAdapter.php` untuk REST API (`POST /api/sendText`) & Webhook parsing WAHA
- ✅ Implement `WhatsAppAdapterFactory.php` & `config/whatsapp.php`
- ✅ Implement public inbound webhook endpoint (`public/webhook.php`)
- ✅ Update `.env.example` dengan konfigurasi WAHA & WhatsApp Gateway
- ✅ Testing end-to-end dengan `test_whatsapp.php` (3/3 test scenarios passed)

### Milestone 7 — Proactive Agent (SELESAI)
- ✅ Implement proactive messaging integration (`ReminderEngine.php` -> `WhatsAppAdapterInterface`)
- ✅ Implement Proactive Cron Scheduler (`cron_reminder.php`)
- ✅ Verifikasi idempotency proaktif (0 pesan duplikat ke WhatsApp)
- ✅ Testing end-to-end dengan `test_proactive.php` (2/2 test scenarios passed)

### Milestone 8 — Productization (SELESAI)
- ✅ Desain multi-tenant database architecture (`database/schema.sql`)
- ✅ Implement tenant management repository (`TenantRepository.php`)
- ✅ Implement active tenant context manager (`TenantContext.php`)
- ✅ Implement automated customer onboarding service (`OnboardingService.php`)
- ✅ Implement strict tenant data isolation pada `UserRepository`, `ConversationRepository`, `MemoryRepository`, dan `ReminderRepository`
- ✅ Implement multi-tenant context switching & system prompt customization pada `MemoryManager.php`
- ✅ Security audit cross-tenant data leak prevention (0 data leak antar pelanggan)
- ✅ Testing end-to-end dengan `test_productization.php` (4/4 test scenarios passed)

## Environment Configuration

### Local Development (Windows/XAMPP)
- PHP 8.2.12 (CLI)
- Composer 2.7.0 (gunakan `php composer.phar`)
- MariaDB 10.4.32 (via XAMPP)
- Apache (via XAMPP)

### Production (Shared Hosting)
- PHP 8.2-8.3
- MySQL
- SSH access
- Cron jobs
- Tidak ada Node.js App

## Security Requirements

- API key disimpan di environment/config aman
- Jangan commit `.env`
- Jangan memasukkan secret ke Git
- Validate semua input
- Gunakan prepared statements/ORM
- Jangan izinkan LLM menjalankan arbitrary shell
- Jangan izinkan LLM menjalankan arbitrary SQL
- Tool harus allowlisted
- Logging harus menghindari secret
- Webhook harus diverifikasi
- Customer data harus terisolasi

## Architecture Pattern

Gunakan **Modular Monolith** untuk MVP:

```
Laravel (opsional) atau Plain PHP
 ├── Agent Core
 ├── LLM Provider Interface
 │   ├── GeminiProvider
 │   └── FutureProvider
 ├── Memory Layer
 ├── Tool System
 ├── Reminder System
 └── WhatsApp Adapter Interface
```

## Debugging Method

Gunakan metode ini:
```
OBSERVE → REPRODUCE → ISOLATE → DIAGNOSE → FIX → VERIFY
```

## Definition of Done

Sebuah milestone selesai jika:
- Implementation selesai
- Syntax valid
- Application dapat dijalankan
- Test dasar berhasil
- Error path diperiksa
- Security dasar diperiksa
- Tidak ada secret hardcoded
- Dokumentasi penggunaan tersedia
- Hasil aktual sesuai requirement

## File Penting

- `ROBSCORS_PROJECT_CONTEXT.md` - Konteks lengkap proyek
- `.env.example` - Template environment variables
- `.gitignore` - File yang tidak di-commit

## Command Berguna

### Composer
```bash
php composer.phar --version
php composer.phar install
php composer.phar require [package]
```

### PHP
```bash
php -v
php -m
php script.php
```

### MySQL (via XAMPP)
```bash
C:\xampp\mysql\bin\mysql.exe -u root -p
```

### Git
```bash
git init
git add .
git commit -m "message"
```

## Konteks Conflict

Jika menemukan sesuatu yang bertentangan dengan `ROBSCORS_PROJECT_CONTEXT.md`:
1. Tandai sebagai "CONTEXT CONFLICT DETECTED"
2. Jelaskan apa yang dikatakan context
3. Jelaskan apa yang ditemukan environment
4. Berikan rekomendasi keputusan

## Catatan untuk AI Assistant

- Selalu baca `ROBSCORS_PROJECT_CONTEXT.md` sebelum mengubah kode
- Selalu inspect project structure sebelum implementasi
- Selalu jelaskan rencana sebelum membuat perubahan
- Selalu gunakan bahasa Indonesia dalam komunikasi
- Selalu berhenti setelah milestone selesai dan tunggu instruksi
- Selalu verifikasi perubahan sebelum menganggap selesai
