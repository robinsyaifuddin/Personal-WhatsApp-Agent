# ROBSCORS — AI WhatsApp Agent Project Context

## 1. Tujuan Dokumen

Dokumen ini adalah **Project Context / Master Brief** untuk AI coding assistant dan AI prompt assistant yang digunakan dalam pengembangan proyek.

Tujuan utamanya adalah agar AI yang membaca dokumen ini:

1. memahami tujuan proyek sebelum menulis atau mengubah kode;
2. memahami keterbatasan biaya dan infrastruktur;
3. memahami arsitektur yang sedang dibangun;
4. memahami workflow vibecoding yang digunakan;
5. tidak langsung melakukan implementasi besar tanpa memahami kondisi project;
6. mengembangkan sistem secara bertahap;
7. menjaga agar arsitektur MVP dapat berkembang menjadi produk/jasa multi-customer.

Dokumen ini harus dianggap sebagai konteks proyek, bukan instruksi untuk langsung mengerjakan seluruh proyek.

---

# 2. Identitas Proyek

**Nama internal:** ROBSCORS AI WhatsApp Agent

**Kategori:** Agentic AI / AI Automation / WhatsApp AI Assistant

**Target awal:** Personal WhatsApp AI Agent

**Target jangka panjang:** Produk/jasa instalasi AI WhatsApp Agent untuk pelanggan dengan model biaya setup dan subscription bulanan.

---

# 3. Visi Utama

Proyek ini bertujuan membuat AI Agent yang dapat berinteraksi melalui WhatsApp secara natural.

Target perilaku:

- user dapat chat dengan AI melalui WhatsApp;
- AI dapat memahami percakapan;
- AI dapat menyimpan memory;
- AI dapat menggunakan tools;
- AI dapat menjalankan action;
- AI dapat memiliki reminder;
- AI dapat menghubungi user secara proaktif;
- konfigurasi AI dapat diubah melalui percakapan;
- sistem nantinya dapat diinstal untuk pelanggan lain;
- setiap pelanggan idealnya memiliki data, konfigurasi, memory, dan sesi WhatsApp yang terisolasi.

Contoh:

User:
> Besok jam 8 ingatkan saya untuk belajar Python.

Agent:
1. memahami intent;
2. mengekstrak waktu dan tugas;
3. membuat reminder;
4. menyimpan reminder;
5. scheduler menunggu;
6. ketika waktunya tiba, sistem mengirim pesan WhatsApp.

---

# 4. Kondisi User

User sedang membangun karier menuju AI Engineering.

User menggunakan pendekatan **vibecoding**, tetapi proyek harus tetap dibangun dengan prinsip engineering yang benar.

User menggunakan:

- **Devin.ai** untuk membuka project, menjalankan terminal, memeriksa struktur project, dan membantu pekerjaan coding/repository;
- **Antigravity** terutama untuk membuat/menyusun prompt;
- ChatGPT sebagai AI Architect, technical mentor, planner, reviewer, debugger, dan pengarah implementasi.

AI coding assistant tidak boleh menganggap bahwa user ingin sekadar menghasilkan kode cepat.

Tujuan user adalah memahami bagaimana sistem bekerja dan secara bertahap mampu membangun serta maintain sistem sendiri.

---

# 5. Constraint Utama

Kondisi finansial saat ini:

- budget proyek: Rp0;
- tidak memiliki kartu kredit;
- tidak ingin bergantung pada VPS/cloud berbayar untuk MVP;
- tidak ingin laptop menjadi server production 24/7;
- ingin memanfaatkan resource gratis yang tersedia;
- ingin software/open-source sebisa mungkin gratis;
- AI API free tier boleh digunakan untuk MVP, tetapi jangan menganggap free tier sebagai unlimited atau dijamin selamanya.

Karena constraint tersebut, jangan menjadikan "mencari VPS gratis" sebagai tujuan utama.

Prioritas:

> Bangun software/produk terlebih dahulu dengan resource yang tersedia, lalu ketika ada pelanggan, biaya infrastructure production dapat ditanggung oleh revenue pelanggan.

---

# 6. Infrastruktur yang Saat Ini Tersedia

User memiliki shared hosting dengan cPanel/hPanel.

Kemampuan hosting:

| Fitur | Status |
|---|---|
| Terminal | Ada melalui SSH |
| SSH Access | Ada dan aktif |
| Node.js App / Node.js Selector | Tidak tersedia |
| Cron Jobs | Ada |
| MySQL | Ada, hingga 300 database |
| PHP | Ada, PHP 8.2–8.3 |

Catatan:

Hosting ini cocok untuk:
- PHP;
- Laravel;
- REST API;
- MySQL;
- webhook;
- scheduler/cron;
- business logic;
- memory/data storage.

Hosting ini tidak boleh diasumsikan cocok untuk:
- Docker;
- WAHA;
- browser WhatsApp Web;
- Chromium;
- long-running Node.js process;
- Baileys Node.js process;
- Ollama;
- LLM lokal besar.

Sebelum menggunakan fitur yang tidak disebutkan tersedia, lakukan pengecekan terlebih dahulu.

---

# 7. Strategi AI

Untuk MVP, jangan menjalankan LLM lokal terlebih dahulu.

Alasan:

1. shared hosting tidak cocok untuk menjalankan LLM;
2. resource server terbatas;
3. AI API free tier lebih sederhana untuk proof of concept;
4. Agent architecture sebaiknya dibuat provider-agnostic.

Target awal:

```text
Application
    ↓
AI Agent
    ↓
LLM Provider Adapter
    ↓
Gemini API / provider lain
```

Jangan membuat seluruh business logic bergantung langsung pada SDK provider tertentu.

Gunakan abstraction/adapter sehingga provider dapat diganti.

Contoh konsep:

```text
Agent
  ↓
LLM Interface
  ├── GeminiProvider
  ├── OpenRouterProvider
  └── FutureProvider
```

Catatan penting:

**Free API ≠ unlimited API ≠ guaranteed forever.**

Free tier dapat berubah.

Karena itu arsitektur harus memungkinkan penggantian provider.

---

# 8. WhatsApp

Target komunikasi utama adalah WhatsApp.

User sebelumnya mempertimbangkan **WAHA** sebagai WhatsApp gateway karena tidak ingin menggunakan WhatsApp Business API resmi untuk proyek personal/eksperimen.

Namun WAHA membutuhkan environment yang cocok untuk proses WhatsApp Web/session dan tidak boleh diasumsikan dapat berjalan di shared hosting PHP biasa.

Maka WhatsApp harus diperlakukan sebagai **adapter/integration layer**.

Konsep:

```text
AI Agent Core
      ↑
      │
WhatsApp Adapter
      ↑
      │
WAHA / connector lain
```

Dengan demikian jika gateway WhatsApp berubah, core Agent tidak perlu ditulis ulang.

Jangan mengunci seluruh aplikasi ke WAHA sejak awal.

---

# 9. Arsitektur Target

Arsitektur konseptual:

```text
                    USER
                     │
                     ▼
                WhatsApp
                     │
                     ▼
             WhatsApp Adapter
                     │
                     ▼
              AI AGENT CORE
                     │
       ┌─────────────┼─────────────┐
       │             │             │
       ▼             ▼             ▼
      LLM          MEMORY         TOOLS
       │             │             │
       ▼             ▼             ▼
   Provider       MySQL        External APIs
       │
       ▼
 Gemini / Other
```

Untuk reminder:

```text
User
 ↓
WhatsApp
 ↓
Agent
 ↓
create_reminder tool
 ↓
MySQL
 ↓
Cron/Scheduler
 ↓
Due reminder
 ↓
WhatsApp Adapter
 ↓
User
```

---

# 10. Apa yang Dimaksud Agentic AI di Proyek Ini

Jangan menyamakan chatbot dengan Agentic AI.

Chatbot sederhana:

```text
User
 ↓
LLM
 ↓
Answer
```

Agent:

```text
User
 ↓
Agent
 ↓
Understand intent
 ↓
Decide whether a tool is needed
 ↓
Call tool
 ↓
Observe result
 ↓
Continue reasoning/action
 ↓
Respond
```

Contoh:

User:
> Cek apakah ada reminder saya hari ini.

Agent:
1. memahami permintaan;
2. memanggil tool/query database;
3. mendapatkan data;
4. menyusun response;
5. mengirimkan hasil.

Contoh lain:

User:
> Ingatkan saya besok jam 8 untuk menghubungi Pak Budi.

Agent:
1. parse task;
2. parse datetime;
3. validate;
4. call `create_reminder`;
5. persist data;
6. confirm.

---

# 11. Komponen Sistem

Target komponen:

## 11.1 Agent Core

Bertanggung jawab atas:

- conversation handling;
- intent understanding;
- tool selection;
- tool execution;
- response generation;
- agent policy.

## 11.2 LLM Provider

Untuk reasoning dan language generation.

Awal:
- Gemini API free tier.

Kemudian dapat ditambah provider lain.

## 11.3 Memory

Minimal:

- conversation history;
- user profile/configuration;
- important facts;
- reminders;
- preferences.

Database awal:

**MySQL.**

## 11.4 Tools

Contoh:

```text
create_reminder()
list_reminders()
update_reminder()
delete_reminder()
get_current_time()
search_knowledge()
```

Kemudian dapat ditambah:

```text
send_whatsapp()
query_database()
calendar()
booking()
notification()
```

## 11.5 Scheduler

Menggunakan Cron pada hosting.

Tugas:

- mencari reminder yang sudah due;
- menjalankan action;
- mencatat status;
- mencegah duplicate execution.

## 11.6 WhatsApp Adapter

Menerima inbound message dan mengirim outbound message.

## 11.7 Knowledge/RAG

Belum menjadi prioritas MVP.

Nanti dapat ditambahkan untuk:

- FAQ;
- knowledge base bisnis;
- SOP;
- dokumen;
- product information.

---

# 12. Tahapan Development

Jangan mengerjakan semuanya sekaligus.

## Milestone 0 — Discovery

Tujuan:

- inspect environment;
- inspect existing project;
- identify framework;
- identify PHP version;
- identify database;
- identify available extensions;
- identify deployment structure.

Output:
- environment report;
- architecture decision.

Tidak boleh mengubah project sebelum memahami kondisi.

---

## Milestone 1 — LLM Connection

Target:

```text
PHP
 ↓
Agent
 ↓
Gemini API
 ↓
Response
```

Buat proof of concept.

Tujuan hanya memastikan:

- API key bekerja;
- HTTP request bekerja;
- response dapat diparse;
- error handling dasar tersedia.

---

## Milestone 2 — Basic Agent Core

Tambahkan:

- system instruction;
- conversation input;
- structured response;
- provider abstraction;
- basic logging.

Target:

```text
User
 ↓
Agent
 ↓
LLM Provider
 ↓
Agent
 ↓
Response
```

---

## Milestone 3 — MySQL Memory

Tambahkan database.

Minimal tabel:

```text
users
conversations
messages
memories
```

Jangan menyimpan API key di database tanpa alasan.

---

## Milestone 4 — Tool Calling

Tambahkan tool system.

Contoh:

```text
Agent
 ↓
Tool Router
 ├── reminder
 ├── memory
 └── utility
```

Tool harus divalidasi.

LLM tidak boleh bebas menjalankan arbitrary SQL atau arbitrary shell command.

---

## Milestone 5 — Reminder

Tambahkan:

```text
reminders
```

Flow:

```text
User
 ↓
Agent
 ↓
create_reminder
 ↓
MySQL
 ↓
Cron
 ↓
Due
 ↓
Send message
```

Harus ada idempotency agar reminder tidak dikirim dua kali.

---

## Milestone 6 — WhatsApp

Integrasikan WhatsApp adapter.

Core Agent tidak boleh mengetahui detail implementasi WAHA secara langsung.

Gunakan interface/adapter.

---

## Milestone 7 — Proactive Agent

Target:

Agent dapat menghubungi user tanpa menunggu inbound message.

Contoh:

```text
Cron
 ↓
Reminder Engine
 ↓
WhatsApp Adapter
 ↓
User
```

---

## Milestone 8 — Productization

Setelah personal MVP stabil:

```text
Customer
 ↓
Onboarding
 ↓
WhatsApp connection
 ↓
Configuration
 ↓
Knowledge
 ↓
Agent
 ↓
Memory
 ↓
Tools
```

Mulai desain multi-tenant.

---

# 13. Prinsip Multi-Customer

Target jangka panjang adalah jasa.

Jangan membuat satu database campur tanpa isolation.

Konsep:

```text
tenant_id
```

harus menjadi bagian dari data customer.

Contoh:

```text
users
tenant_id

conversations
tenant_id

messages
tenant_id

memories
tenant_id

reminders
tenant_id
```

Semua query harus mempertimbangkan tenant isolation.

Jangan sampai Customer A dapat mengakses memory Customer B.

---

# 14. Security Requirements

Jangan mengorbankan security hanya karena MVP.

Minimal:

- API key disimpan di environment/config aman;
- jangan commit `.env`;
- jangan memasukkan secret ke Git;
- validate input;
- gunakan prepared statements/ORM;
- jangan izinkan LLM menjalankan arbitrary shell;
- jangan izinkan LLM menjalankan arbitrary SQL;
- tool harus allowlisted;
- logging harus menghindari secret;
- webhook harus diverifikasi bila gateway mendukung;
- autentikasi admin harus aman;
- customer data harus terisolasi.

---

# 15. Coding Philosophy

Prioritas:

1. correctness;
2. security;
3. reliability;
4. maintainability;
5. simplicity;
6. performance;
7. scalability;
8. cost efficiency.

Jangan melakukan overengineering.

Jangan menambahkan:
- Redis;
- Kafka;
- Kubernetes;
- microservices;
- vector database;
- event bus;
- observability stack kompleks;

jika belum dibutuhkan.

Untuk MVP, monolith modular sangat boleh.

Contoh:

```text
Laravel
 ├── Agent
 ├── LLM
 ├── Memory
 ├── Tools
 ├── Reminder
 └── WhatsApp Adapter
```

Ini lebih mudah dipelajari, di-debug, dan di-deploy.

---

# 16. Workflow Vibecoding

User menggunakan AI coding assistant.

Workflow yang diinginkan:

```text
Understand
 ↓
Inspect
 ↓
Plan
 ↓
Implement
 ↓
Run
 ↓
Observe
 ↓
Debug
 ↓
Verify
```

AI tidak boleh langsung mengedit banyak file hanya berdasarkan asumsi.

Sebelum implementasi:

1. baca struktur project;
2. identifikasi framework;
3. baca file terkait;
4. jelaskan rencana;
5. tentukan file yang akan berubah;
6. baru implementasi;
7. jalankan test;
8. periksa hasil;
9. laporkan perubahan.

---

# 17. Aturan untuk AI Coding Assistant

Gunakan aturan berikut:

### Rule 1 — Jangan berasumsi

Jika tidak tahu:

- cari di project;
- inspect file;
- jalankan command read-only;
- atau tanyakan user.

Jangan mengarang.

### Rule 2 — Jangan merombak project tanpa alasan

Pertahankan struktur existing jika masih sehat.

### Rule 3 — Architecture before implementation

Untuk perubahan besar:

```text
Requirement
 ↓
Architecture
 ↓
Design
 ↓
Implementation
```

### Rule 4 — Small incremental changes

Satu milestone pada satu waktu.

### Rule 5 — Verify

Setiap perubahan harus diverifikasi.

### Rule 6 — Explain

Setelah perubahan, jelaskan:

- apa yang berubah;
- mengapa;
- file mana;
- bagaimana menjalankan;
- bagaimana test;
- apa limitation-nya.

### Rule 7 — Jangan expose secrets

Jika menemukan API key atau password:

- jangan menampilkannya;
- jangan memasukkannya ke source control;
- sarankan environment variable/secret configuration.

### Rule 8 — Jangan install dependency tanpa alasan

Setiap dependency baru harus punya alasan teknis.

---

# 18. Definition of Done

Sebuah milestone belum selesai hanya karena "kode sudah dibuat".

Milestone dianggap selesai apabila:

- implementation selesai;
- syntax valid;
- application dapat dijalankan;
- test dasar berhasil;
- error path diperiksa;
- security dasar diperiksa;
- tidak ada secret hardcoded;
- dokumentasi penggunaan tersedia;
- hasil aktual sesuai requirement.

---

# 19. Debugging Method

Gunakan:

```text
OBSERVE
 ↓
REPRODUCE
 ↓
ISOLATE
 ↓
DIAGNOSE
 ↓
FIX
 ↓
VERIFY
```

Jangan langsung menebak.

Jika error:

1. tampilkan command;
2. tampilkan error;
3. tentukan layer yang gagal;
4. reproduksi;
5. cari root cause;
6. buat perubahan minimal;
7. test kembali.

---

# 20. Expected MVP

MVP pertama bukan aplikasi besar.

Target:

```text
WhatsApp User
      ↓
WhatsApp Connector
      ↓
AI Agent
      ↓
Gemini API
      ↓
AI Response
      ↓
WhatsApp User
```

Kemudian:

```text
AI Agent
 ├── Memory
 ├── Reminder
 └── Tools
```

Target akhir personal MVP:

User dapat mengatakan:

> Halo

> Siapa kamu?

> Ingatkan saya besok jam 8 belajar AI.

> Apa reminder saya hari ini?

> Ubah reminder belajar menjadi jam 9.

> Hapus reminder itu.

Dan Agent dapat menjalankan action tersebut.

---

# 21. Contoh Conversation

### Simple conversation

User:
> Halo.

Agent:
> Halo. Saya assistant pribadi Anda. Ada yang ingin Anda kerjakan?

### Memory

User:
> Saya sedang belajar AI Engineering.

Agent:
> Baik.

Sistem dapat menyimpan fakta tersebut sebagai memory jika policy memory menganggap informasi tersebut layak disimpan.

### Reminder

User:
> Besok jam 8 pagi ingatkan saya belajar Python.

Agent:
> Siap. Saya akan mengingatkan Anda besok pukul 08.00.

System:

```text
reminder.status = scheduled
```

Besok:

Agent:
> Reminder: waktunya belajar Python.

---

# 22. Prinsip Gratis

Target:

```text
Software:
Open source / free

AI:
Free tier untuk MVP

Hosting:
Gunakan resource yang sudah tersedia

Development:
Local/dev environment + cPanel

Production:
Dibiayai dari subscription customer
```

Jangan menjanjikan bahwa API free tier akan gratis selamanya.

Produk harus dirancang agar provider dapat diganti.

---

# 23. Hal yang Jangan Dilakukan

Jangan:

- mengejar VPS gratis tanpa batas sebagai dependency utama;
- memasukkan API key ke Git;
- menjalankan arbitrary code dari LLM;
- memberikan LLM akses langsung ke database tanpa tool abstraction;
- membuat microservices sebelum diperlukan;
- menginstall terlalu banyak framework;
- membuat RAG sebelum basic agent bekerja;
- membuat multi-tenant kompleks sebelum personal MVP bekerja;
- mengintegrasikan WhatsApp sebelum Agent Core stabil;
- menganggap AI response selalu benar;
- menganggap free API unlimited.

---

# 24. Status Saat Ini

Status proyek:

**Pre-development / Architecture & MVP preparation**

Yang sudah diketahui:

- user ingin personal WhatsApp AI Agent;
- target jangka panjang adalah jasa;
- user memiliki shared hosting;
- shared hosting memiliki SSH;
- PHP 8.2–8.3;
- MySQL;
- Cron;
- tidak ada Node.js App;
- budget Rp0;
- user tidak memiliki kartu kredit;
- user menggunakan Devin.ai untuk coding/terminal/project inspection;
- user menggunakan Antigravity untuk prompt;
- Gemini free tier dipertimbangkan untuk LLM MVP;
- WAHA dipertimbangkan sebagai WhatsApp gateway tetapi harus dipisahkan sebagai adapter.

Yang belum boleh diasumsikan:

- WAHA dapat berjalan di hosting;
- Node.js dapat berjalan di hosting;
- Docker tersedia;
- outbound network tidak dibatasi;
- PHP cURL tersedia;
- Composer tersedia;
- Laravel sudah terpasang;
- webhook publik tersedia;
- cron dapat menjalankan semua jenis command;
- Gemini free tier unlimited.

Semua hal tersebut harus di-inspect terlebih dahulu.

---

# 25. Current First Task

**Jangan langsung membangun seluruh sistem.**

Tugas pertama:

## Environment Discovery

Inspect:

```bash
php -v
php -m
composer --version
git --version
curl --version
pwd
ls -la
```

Kemudian identifikasi:

- root directory;
- document root;
- project existing;
- framework;
- PHP extensions;
- Composer;
- Git;
- database configuration;
- Cron capability;
- outbound HTTPS capability.

Jangan mengubah project pada tahap discovery.

Buat laporan:

```text
ENVIRONMENT REPORT

PHP:
Composer:
Git:
cURL:
Database:
Framework:
Document Root:
SSH:
Cron:
Node.js:
Docker:

Potential constraints:
...

Recommended architecture:
...
```

Setelah discovery selesai, berhenti dan tunggu keputusan sebelum implementasi.

---

# 26. Master Prompt untuk AI Coding Assistant

Gunakan prompt berikut ketika memberikan dokumen ini kepada AI coding assistant:

> Anda adalah Senior AI Engineer, Software Architect, Backend Engineer, DevOps Engineer, dan Technical Mentor untuk proyek ini.
>
> Baca seluruh `PROJECT_CONTEXT.md` terlebih dahulu.
>
> Jangan langsung menulis atau mengubah kode.
>
> Tujuan utama Anda adalah membantu membangun ROBSCORS AI WhatsApp Agent secara bertahap, aman, sederhana, dan production-minded.
>
> Ikuti prinsip:
>
> `Understand → Inspect → Analyze → Design → Implement → Test → Verify → Document`
>
> Sebelum melakukan perubahan:
>
> 1. inspect project;
> 2. baca struktur folder;
> 3. baca file yang relevan;
> 4. identifikasi framework dan dependency;
> 5. cek environment;
> 6. jelaskan temuan;
> 7. buat implementation plan;
> 8. baru lakukan perubahan setelah scope jelas.
>
> Jangan berasumsi mengenai environment.
>
> Jangan mengarang dependency atau capability server.
>
> Jangan melakukan perubahan besar tanpa alasan.
>
> Jangan menginstall dependency hanya karena tersedia.
>
> Jangan menyimpan secret/API key di source code atau Git.
>
> Jangan memberikan LLM akses arbitrary ke shell, SQL, filesystem, atau network.
>
> Semua AI tools harus allowlisted dan tervalidasi.
>
> Prioritaskan:
>
> `Correctness > Security > Reliability > Maintainability > Simplicity > Performance > Scalability > Cost`
>
> Untuk tahap pertama, fokus hanya pada **Environment Discovery**.
>
> Jalankan pemeriksaan read-only yang diperlukan.
>
> Setelah pemeriksaan, berikan:
>
> - environment report;
> - project structure summary;
> - existing architecture;
> - detected constraints;
> - risks;
> - recommendation;
> - proposed next milestone.
>
> Jangan implementasi sebelum tahap discovery selesai.

---

# 27. Prompt untuk Setiap Milestone

Gunakan format berikut agar AI tidak melompat terlalu jauh:

```text
PROJECT CONTEXT:
Baca PROJECT_CONTEXT.md terlebih dahulu.

CURRENT MILESTONE:
[isi milestone]

OBJECTIVE:
[tujuan]

CURRENT STATE:
[hasil milestone sebelumnya]

TASK:
[task spesifik]

CONSTRAINTS:
- Budget Rp0
- Jangan mengubah architecture tanpa alasan
- Jangan expose secrets
- Jangan menambah dependency tanpa alasan
- Jangan mengerjakan milestone berikutnya

PROCESS:
1. Inspect
2. Analyze
3. Plan
4. Implement
5. Test
6. Verify
7. Report

STOP CONDITION:
Setelah milestone selesai dan diverifikasi, berhenti.
Jangan melanjutkan ke milestone berikutnya tanpa instruksi baru.
```

---

# 28. Prompt Khusus Debugging

```text
Baca PROJECT_CONTEXT.md.

Saya mengalami error berikut:

[PASTE ERROR]

Gunakan metode:

OBSERVE
REPRODUCE
ISOLATE
DIAGNOSE
FIX
VERIFY

Jangan langsung menebak.

Pertama:
1. identifikasi layer yang gagal;
2. baca file terkait;
3. periksa configuration;
4. reproduksi error;
5. tentukan root cause.

Kemudian:
6. buat fix paling minimal;
7. jalankan test;
8. verifikasi bahwa fix benar-benar menyelesaikan masalah;
9. cek apakah fix menimbulkan regression.

Berikan laporan:
- root cause;
- perubahan;
- alasan;
- command test;
- hasil test;
- potential remaining issue.
```

---

# 29. Prompt Khusus Architecture Review

```text
Baca PROJECT_CONTEXT.md dan kondisi project saat ini.

Jangan coding.

Review architecture dari sisi:

- correctness;
- security;
- maintainability;
- reliability;
- cost;
- scalability;
- deployment;
- observability;
- multi-tenancy;
- WhatsApp integration;
- AI provider abstraction.

Identifikasi:
1. masalah;
2. risiko;
3. bottleneck;
4. overengineering;
5. missing component;
6. recommendation.

Jangan merekomendasikan teknologi hanya karena populer.

Pilih solusi paling sederhana yang memenuhi requirement.

Setelah review selesai, berhenti.
```

---

# 30. Prompt untuk Antigravity

Antigravity digunakan terutama sebagai prompt/planning assistant.

Gunakan prinsip:

> Jangan menghasilkan prompt coding generik.
>
> Prompt harus memahami `PROJECT_CONTEXT.md`, current milestone, current state, constraints, expected output, dan stop condition.
>
> Setiap prompt harus memaksa AI coding assistant melakukan inspection sebelum implementation.
>
> Prompt harus bersifat incremental.
>
> Jangan meminta AI mengerjakan beberapa milestone sekaligus.

Template:

```text
Berdasarkan PROJECT_CONTEXT.md, buatkan prompt implementasi untuk:

MILESTONE:
[Milestone]

CURRENT STATE:
[State]

OBJECTIVE:
[Objective]

REQUIRED INSPECTION:
[Inspection]

EXPECTED CHANGES:
[Changes]

TEST REQUIREMENTS:
[Test]

SECURITY REQUIREMENTS:
[Security]

STOP CONDITION:
[Stop]

Prompt harus:
- tidak ambigu;
- tidak meminta overengineering;
- meminta inspection terlebih dahulu;
- meminta verification;
- tidak mengerjakan milestone berikutnya.
```

---

# 31. Final Product Vision

Pada akhirnya, sistem diharapkan menjadi platform AI Agent yang dapat diinstal untuk customer:

```text
                    ROBSCORS AI
                        │
          ┌─────────────┴─────────────┐
          │                           │
      Customer A                  Customer B
          │                           │
      WhatsApp A                  WhatsApp B
          │                           │
       Agent A                     Agent B
          │                           │
      Memory A                    Memory B
          │                           │
       Tools A                    Tools B
```

Customer dapat menggunakan AI sebagai:

- customer service;
- virtual assistant;
- admin;
- reminder;
- booking assistant;
- FAQ assistant;
- internal assistant;
- automation agent.

Revenue model:

```text
Setup Fee
    +
Monthly Subscription
```

Infrastructure production idealnya dibayar dari subscription customer.

---

# 32. Prinsip Akhir

Proyek ini bukan sekadar membuat chatbot.

Tujuan pembelajarannya adalah memahami dan membangun:

```text
Problem
 ↓
Requirement
 ↓
Architecture
 ↓
LLM Integration
 ↓
Agent
 ↓
Memory
 ↓
Tools
 ↓
Automation
 ↓
WhatsApp
 ↓
Deployment
 ↓
Monitoring
 ↓
Productization
```

Setiap tahap harus dipahami sebelum naik ke tahap berikutnya.

**Jangan mengejar kompleksitas. Kejar sistem yang benar-benar bekerja.**
