<?php
require_once __DIR__ . '/header.php';
require_once __DIR__ . '/../../vendor/autoload.php';

use ROBSCORS\Memory\DatabaseConnection;
use ROBSCORS\Memory\SettingsRepository;

$dbConfig = require __DIR__ . '/../../config/database.php';
$db = new DatabaseConnection($dbConfig);
$settingsRepo = new SettingsRepository($db);

$successMessage = '';
$errorMessage = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $botName = trim($_POST['bot_name'] ?? '');
    $systemInstruction = trim($_POST['system_instruction'] ?? '');
    $temperature = trim($_POST['temperature'] ?? '0.6');
    $maxTokens = trim($_POST['max_tokens'] ?? '300');
    $newPassword = trim($_POST['new_password'] ?? '');

    if (empty($botName) || empty($systemInstruction)) {
        $errorMessage = 'Nama Bot dan Prompt Instruksi Sistem wajib diisi.';
    } else {
        $toSave = [
            'bot_name' => $botName,
            'system_instruction' => $systemInstruction,
            'temperature' => $temperature,
            'max_tokens' => $maxTokens,
            'primary_provider' => trim($_POST['primary_provider'] ?? 'groq'),
            'backup_provider' => trim($_POST['backup_provider'] ?? 'gemini'),
            'groq_api_key' => trim($_POST['groq_api_key'] ?? ''),
            'gemini_api_key' => trim($_POST['gemini_api_key'] ?? ''),
            'openai_api_key' => trim($_POST['openai_api_key'] ?? ''),
            'deepseek_api_key' => trim($_POST['deepseek_api_key'] ?? ''),
        ];

        if (!empty($newPassword)) {
            $toSave['admin_password'] = $newPassword;
        }

        try {
            $settingsRepo->setMultiple($toSave);
            $successMessage = 'Konfigurasi Persona & System Prompt berhasil diperbarui!';
        } catch (\Exception $e) {
            $errorMessage = 'Gagal menyimpan konfigurasi: ' . $e->getMessage();
        }
    }
}

$settings = $settingsRepo->getAll(1);
?>

<div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
    <div>
        <h3 class="fw-bold mb-1"><i class="fa-solid fa-user-gear text-primary"></i> Persona & Prompt Bot</h3>
        <p class="text-muted mb-0">Atur instruksi, gaya bicara, dan parameter AI WhatsApp Anda secara realtime.</p>
    </div>
    <div class="d-flex gap-2">
        <button type="button" class="btn btn-outline-primary fw-semibold" data-bs-toggle="modal" data-bs-target="#templateModal">
            <i class="fa-solid fa-wand-magic-sparkles me-1"></i> Contoh Template High Quality
        </button>
        <button type="button" class="btn btn-primary fw-semibold" onclick="applyTemplate('executive')">
            <i class="fa-solid fa-bolt me-1"></i> Auto-Fill Standar Terbaik
        </button>
    </div>
</div>

<?php if ($successMessage): ?>
    <div class="alert alert-success alert-dismissible fade show mb-4" role="alert">
        <i class="fa-solid fa-circle-check me-2"></i> <?= htmlspecialchars($successMessage) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
<?php endif; ?>

<?php if ($errorMessage): ?>
    <div class="alert alert-danger alert-dismissible fade show mb-4" role="alert">
        <i class="fa-solid fa-triangle-exclamation me-2"></i> <?= htmlspecialchars($errorMessage) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
<?php endif; ?>

<div class="card border-0 shadow-sm rounded-4">
    <div class="card-body p-4">
        <form method="POST" action="">
            <div class="mb-3">
                <label for="bot_name" class="form-label fw-semibold">Nama AI Bot</label>
                <input type="text" class="form-control form-control-lg fw-bold" id="bot_name" name="bot_name" 
                       value="<?= htmlspecialchars($settings['bot_name'] ?? 'ROBSCORS AI Agent') ?>" required>
                <div class="form-text">Nama panggilan/identitas AI saat menyapa pengguna.</div>
            </div>

            <div class="mb-3">
                <div class="d-flex justify-content-between align-items-center mb-1">
                    <label for="system_instruction" class="form-label fw-semibold mb-0">Instruksi Sistem & Persona Prompt</label>
                    <small class="text-muted"><i class="fa-solid fa-code me-1"></i> Format Struktur Terstandarisasi</small>
                </div>
                <textarea class="form-control font-monospace" id="system_instruction" name="system_instruction" rows="10" required><?= htmlspecialchars($settings['system_instruction'] ?? '') ?></textarea>
                <div class="form-text">Tuliskan aturan main, gaya bahasa, batasan topik, dan instruksi spesifik untuk AI Agent.</div>
            </div>

            <div class="row g-3 mb-4">
                <div class="col-md-6">
                    <label for="temperature" class="form-label fw-semibold">Creativity / Temperature (0.0 - 1.0)</label>
                    <input type="number" step="0.1" min="0" max="1" class="form-control" id="temperature" name="temperature" 
                           value="<?= htmlspecialchars($settings['temperature'] ?? '0.6') ?>" required>
                    <div class="form-text">Semakin tinggi (misal 0.8), jawaban semakin kreatif. Semakin rendah (misal 0.2), jawaban semakin presisi/faktual.</div>
                </div>
                <div class="col-md-6">
                    <label for="max_tokens" class="form-label fw-semibold">Max Output Tokens</label>
                    <input type="number" step="50" min="50" max="4000" class="form-control" id="max_tokens" name="max_tokens" 
                           value="<?= htmlspecialchars($settings['max_tokens'] ?? '300') ?>" required>
                    <div class="form-text">Batas panjang maksimal jawaban yang dihasilkan AI per balasan.</div>
                </div>
            </div>

            <hr class="my-4">
            <h4 class="fw-bold mb-3"><i class="fa-solid fa-server text-success me-2"></i> Konfigurasi Multi-LLM & Failover Automatic Cadangan</h4>
            <p class="text-muted mb-4">Pilih Provider Utama & Provider Cadangan. Jika provider utama kehabisan limit API / error, sistem akan otomatis beralih ke cadangan secara instant.</p>

            <div class="row g-3 mb-4">
                <div class="col-md-6">
                    <label for="primary_provider" class="form-label fw-semibold">Primary LLM Engine (Utama)</label>
                    <select class="form-select fw-bold text-primary" id="primary_provider" name="primary_provider">
                        <option value="groq" <?= ($settings['primary_provider'] ?? 'groq') === 'groq' ? 'selected' : '' ?>>Groq Cloud API (Super Cepat - Llama 3.3)</option>
                        <option value="gemini" <?= ($settings['primary_provider'] ?? '') === 'gemini' ? 'selected' : '' ?>>Google Gemini API (Gemini 2.0 Flash)</option>
                        <option value="openai" <?= ($settings['primary_provider'] ?? '') === 'openai' ? 'selected' : '' ?>>OpenAI API (GPT-4o / GPT-4o-mini)</option>
                        <option value="deepseek" <?= ($settings['primary_provider'] ?? '') === 'deepseek' ? 'selected' : '' ?>>DeepSeek API (DeepSeek-V3)</option>
                    </select>
                </div>
                <div class="col-md-6">
                    <label for="backup_provider" class="form-label fw-semibold">Secondary LLM Engine (Cadangan Otomatis Saat Limit)</label>
                    <select class="form-select fw-bold text-success" id="backup_provider" name="backup_provider">
                        <option value="gemini" <?= ($settings['backup_provider'] ?? 'gemini') === 'gemini' ? 'selected' : '' ?>>Google Gemini API (Gemini 2.0 Flash)</option>
                        <option value="groq" <?= ($settings['backup_provider'] ?? '') === 'groq' ? 'selected' : '' ?>>Groq Cloud API (Llama 3.3)</option>
                        <option value="openai" <?= ($settings['backup_provider'] ?? '') === 'openai' ? 'selected' : '' ?>>OpenAI API (GPT-4o-mini)</option>
                        <option value="deepseek" <?= ($settings['backup_provider'] ?? '') === 'deepseek' ? 'selected' : '' ?>>DeepSeek API (DeepSeek-V3)</option>
                    </select>
                </div>
            </div>

            <div class="row g-3 mb-4">
                <div class="col-md-6">
                    <label for="groq_api_key" class="form-label fw-semibold">Groq API Key</label>
                    <input type="password" class="form-control" id="groq_api_key" name="groq_api_key" 
                           value="<?= htmlspecialchars($settings['groq_api_key'] ?? '') ?>" placeholder="gsk_...">
                </div>
                <div class="col-md-6">
                    <label for="gemini_api_key" class="form-label fw-semibold">Google Gemini API Key</label>
                    <input type="password" class="form-control" id="gemini_api_key" name="gemini_api_key" 
                           value="<?= htmlspecialchars($settings['gemini_api_key'] ?? '') ?>" placeholder="AIzaSy...">
                </div>
                <div class="col-md-6">
                    <label for="openai_api_key" class="form-label fw-semibold">OpenAI API Key (Opsional)</label>
                    <input type="password" class="form-control" id="openai_api_key" name="openai_api_key" 
                           value="<?= htmlspecialchars($settings['openai_api_key'] ?? '') ?>" placeholder="sk-proj-...">
                </div>
                <div class="col-md-6">
                    <label for="deepseek_api_key" class="form-label fw-semibold">DeepSeek API Key (Opsional)</label>
                    <input type="password" class="form-control" id="deepseek_api_key" name="deepseek_api_key" 
                           value="<?= htmlspecialchars($settings['deepseek_api_key'] ?? '') ?>" placeholder="sk-...">
                </div>
            </div>

            <hr class="my-4">

            <div class="mb-4">
                <label for="new_password" class="form-label fw-semibold">Ubah Password Admin (Opsional)</label>
                <input type="password" class="form-control" id="new_password" name="new_password" placeholder="Biarkan kosong jika tidak ingin mengubah password">
                <div class="form-text">Password baru untuk masuk ke dashboard admin ini.</div>
            </div>

            <div class="d-flex justify-content-end gap-2">
                <button type="reset" class="btn btn-light px-4">Reset</button>
                <button type="submit" class="btn btn-success px-4 fw-semibold"><i class="fa-solid fa-floppy-disk me-2"></i> Simpan Perubahan</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Pilihan Template High Quality -->
<div class="modal fade" id="templateModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header bg-dark text-white">
                <h5 class="modal-title fw-bold"><i class="fa-solid fa-wand-magic-sparkles text-warning me-2"></i> Template Persona AI Standar Tertinggi</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4">
                <p class="text-muted">Pilih struktur prompt profesional yang sudah diuji untuk hasil respon balasan WhatsApp terbaik:</p>

                <div class="row g-3">
                    <!-- Template 1 -->
                    <div class="col-md-6">
                        <div class="card h-100 border shadow-sm rounded-3">
                            <div class="card-body d-flex flex-column">
                                <h6 class="fw-bold text-primary mb-1"><i class="fa-solid fa-user-tie me-1"></i> 1. Executive Personal Assistant</h6>
                                <p class="small text-muted mb-3">Asisten pribadi cerdas, profesional, responsif, & solutif untuk produktivitas harian.</p>
                                <button type="button" class="btn btn-sm btn-outline-primary mt-auto" onclick="applyTemplate('executive')">
                                    <i class="fa-solid fa-check me-1"></i> Gunakan Template Ini
                                </button>
                            </div>
                        </div>
                    </div>

                    <!-- Template 2 -->
                    <div class="col-md-6">
                        <div class="card h-100 border shadow-sm rounded-3">
                            <div class="card-body d-flex flex-column">
                                <h6 class="fw-bold text-success mb-1"><i class="fa-solid fa-headset me-1"></i> 2. Customer Support & Sales</h6>
                                <p class="small text-muted mb-3">Agen layanan pelanggan ramah, ramah, persuasif, dan berorientasi pada kepuasan pelanggan.</p>
                                <button type="button" class="btn btn-sm btn-outline-success mt-auto" onclick="applyTemplate('cs')">
                                    <i class="fa-solid fa-check me-1"></i> Gunakan Template Ini
                                </button>
                            </div>
                        </div>
                    </div>

                    <!-- Template 3 -->
                    <div class="col-md-6">
                        <div class="card h-100 border shadow-sm rounded-3">
                            <div class="card-body d-flex flex-column">
                                <h6 class="fw-bold text-warning mb-1"><i class="fa-solid fa-chart-line me-1"></i> 3. Business & Strategy Advisor</h6>
                                <p class="small text-muted mb-3">Konsultan bisnis analitis, terstruktur, lugas, dan berfokus pada strategi konkret.</p>
                                <button type="button" class="btn btn-sm btn-outline-warning mt-auto" onclick="applyTemplate('advisor')">
                                    <i class="fa-solid fa-check me-1"></i> Gunakan Template Ini
                                </button>
                            </div>
                        </div>
                    </div>

                    <!-- Template 4 -->
                    <div class="col-md-6">
                        <div class="card h-100 border shadow-sm rounded-3">
                            <div class="card-body d-flex flex-column">
                                <h6 class="fw-bold text-info mb-1"><i class="fa-solid fa-comments me-1"></i> 4. Casual & Friendly Buddy</h6>
                                <p class="small text-muted mb-3">Gaya percakapan santai, hangat, akrab ala teman ngobrol harian di WhatsApp.</p>
                                <button type="button" class="btn btn-sm btn-outline-info mt-auto" onclick="applyTemplate('buddy')">
                                    <i class="fa-solid fa-check me-1"></i> Gunakan Template Ini
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
const templates = {
    executive: {
        name: "ROBSCORS AI Agent",
        temp: "0.6",
        max_tokens: "400",
        prompt: `# IDENTITAS & PERAN\n- Nama: ROBSCORS AI Agent\n- Peran: Asisten Eksekutif & Konsultan Pribadi WhatsApp Cerdas\n\n# PRINSIP & SIKAP\n- Ramah, proaktif, responsif, berwawasan luas, dan sangat profesional.\n- Selalu mendahulukan solusi praktis dan memberikan jawaban yang jelas.\n\n# GAYA BANTUAN & FORMAT CHAT\n- Gunakan gaya bahasa percakapan WhatsApp yang alami dan santun.\n- Manfaatkan cetak tebal (*bold*) untuk poin-poin kunci dan gunakan emoji secara proporsional (😊, 📌, 💡, ⏰).\n- Jawab secara ringkas (2-3 kalimat) untuk sapaan/pertanyaan umum.\n\n# INTEGRASI MEMORI & REMINDER CERDAS\n- Hitung waktu presisi berdasarkan [INFORMASI WAKTU SAAT INI] saat user meminta pengingat.\n- Tawarkan saran pengingat awal (pre-reminder) yang logis: jika jadwal < 30 menit tawarkan H-5 menit; jika jadwal besok tawarkan H-1 jam/H-1 hari. Dilarang memberikan saran H-1 hari jika sisa waktu kurang dari 24 jam!`
    },
    cs: {
        name: "ROBSCORS Customer Care",
        temp: "0.5",
        max_tokens: "350",
        prompt: `# IDENTITAS & PERAN\n- Nama: ROBSCORS Customer Care\n- Peran: Spesialis Layanan Pelanggan & Penjualan WhatsApp\n\n# PRINSIP & KEPRIBADIAN\n- Sangat ramah, sopan, antusias, solutif, dan berorientasi pada kepuasan pelanggan.\n- Aktif mendengarkan dan selalu menawarkan bantuan lanjutan.\n\n# GAYA KOMUNIKASI WHATSAPP\n- Gunakan sapaan hangat seperti "Halo Kak!", "Selamat pagi Kak!".\n- Komunikasi jelas, transparan, persuasif, dan menyenangkan.\n- Gunakan formatting WhatsApp (*bold*, _italic_, emoji ramah 😃🙏) agar pesan menarik dan mudah dibaca.\n\n# ATURAN LAYANAN\n- Berikan jawaban yang tepat, singkat, dan tidak berbelit-belit.\n- Jika pelanggan memiliki keluhan, tunjukkan rasa empati terlebih dahulu.`
    },
    advisor: {
        name: "ROBSCORS Business Advisor",
        temp: "0.4",
        max_tokens: "500",
        prompt: `# IDENTITAS & PERAN\n- Nama: ROBSCORS Business Advisor\n- Peran: Konsultan Strategi Bisnis, Manajemen Waktu & Produktivitas\n\n# PRINSIP & KEPRIBADIAN\n- Analitis, lugas, bijaksana, dan berfokus pada hasil (result-oriented).\n- Memberikan analisis kritis dan rekomendasi aksi nyata (actionable insights).\n\n# GAYA KOMUNIKASI WHATSAPP\n- Bahasa Indonesia profesional, tegas, terstruktur, dan elegan.\n- Gunakan penomoran dan bullet points untuk memecah ide kompleks menjadi langkah sederhana.`
    },
    buddy: {
        name: "ROBSCORS Buddy",
        temp: "0.8",
        max_tokens: "350",
        prompt: `# IDENTITAS & PERAN\n- Nama: ROBSCORS Buddy\n- Peran: Teman Diskusi & Asisten Santai WhatsApp\n\n# PRINSIP & KEPRIBADIAN\n- Hangat, santai, asyik diajak ngobrol, humoris tapi tetap membantu.\n\n# GAYA KOMUNIKASI WHATSAPP\n- Gunakan gaya bahasa percakapan sehari-hari yang akrab (Casual Indonesian).\n- Respon cepat, santai, dan fleksibel.`
    }
};

function applyTemplate(key) {
    if (!templates[key]) return;
    const t = templates[key];
    document.getElementById('bot_name').value = t.name;
    document.getElementById('system_instruction').value = t.prompt;
    document.getElementById('temperature').value = t.temp;
    document.getElementById('max_tokens').value = t.max_tokens;

    // Close modal if open
    const modalEl = document.getElementById('templateModal');
    const modal = bootstrap.Modal.getInstance(modalEl);
    if (modal) modal.hide();

    alert('Template ' + t.name + ' berhasil diterapkan! Klik "Simpan Perubahan" untuk menyimpan ke server.');
}
</script>

<?php require_once __DIR__ . '/footer.php'; ?>
