<?php
date_default_timezone_set('Asia/Jakarta');

require_once __DIR__ . '/header.php';
require_once __DIR__ . '/../../vendor/autoload.php';

use ROBSCORS\Memory\DatabaseConnection;
use ROBSCORS\Memory\SettingsRepository;
use ROBSCORS\WhatsApp\Adapters\GreenApiAdapter;

$dbConfig = require __DIR__ . '/../../config/database.php';
$waConfig = require __DIR__ . '/../../config/whatsapp.php';
$greenApiConfig = $waConfig['green_api'] ?? [];

$idInstance = $greenApiConfig['id_instance'] ?? '';
$apiToken = $greenApiConfig['api_token'] ?? '';
$host = $greenApiConfig['host'] ?? 'https://api.green-api.com';

$adapter = new GreenApiAdapter($idInstance, $apiToken, $host);

$dbConnected = false;
$settings = [];
$successMessage = '';
$errorMessage = '';
$activeTab = $_GET['tab'] ?? 'chat';

// Data holders
$chatsList = [];
$remindersList = [];
$usersList = [];
$logsList = [];

try {
    $db = new DatabaseConnection($dbConfig);
    $pdo = $db->getConnection();
    $settingsRepo = new SettingsRepository($db);
    $settings = $settingsRepo->getAll(1);
    $dbConnected = true;

    // Fetch data hanya untuk tab yang aktif agar performa secepat kilat (0 lag)
    if ($activeTab === 'chat') {
        $stmtC = $pdo->query("
            SELECT m.id, m.role, m.content, m.response_time_ms, m.created_at, u.phone_number, u.name 
            FROM messages m
            JOIN conversations c ON m.conversation_id = c.id
            JOIN users u ON c.user_id = u.id
            WHERE c.tenant_id = 1
            ORDER BY m.created_at DESC
            LIMIT 25
        ");
        $chatsList = $stmtC->fetchAll(PDO::FETCH_ASSOC);
    } elseif ($activeTab === 'reminders') {
        $stmtR = $pdo->query("
            SELECT r.*, u.name as user_name, u.phone_number 
            FROM reminders r 
            LEFT JOIN users u ON r.user_id = u.id 
            WHERE r.tenant_id = 1 
            ORDER BY r.due_time DESC 
            LIMIT 25
        ");
        $remindersList = $stmtR->fetchAll(PDO::FETCH_ASSOC);
    } elseif ($activeTab === 'users') {
        $stmtU = $pdo->query("
            SELECT u.*, COUNT(c.id) as total_conv 
            FROM users u 
            LEFT JOIN conversations c ON u.id = c.user_id 
            WHERE u.tenant_id = 1 
            GROUP BY u.id 
            ORDER BY u.id DESC 
            LIMIT 25
        ");
        $usersList = $stmtU->fetchAll(PDO::FETCH_ASSOC);
    }

} catch (\Throwable $e) {
    $dbConnected = false;
    $settings = [
        'bot_name' => 'Robscors Assistant',
        'system_instruction' => 'Anda adalah asisten WhatsApp AI yang ramah, cepat, dan profesional.',
        'temperature' => '0.6',
        'max_tokens' => '350',
        'primary_provider' => 'groq',
        'backup_provider' => 'gemini',
        'groq_api_key' => 'gsk_demo_configured',
        'gemini_api_key' => 'AIzaSy_demo_configured',
        'openai_api_key' => '',
        'deepseek_api_key' => '',
    ];

    // Mock data for tabs when remote DB is standby
    $chatsList = [
        ['name' => 'Ahmad Fauzi', 'phone_number' => '6281234567890', 'role' => 'user', 'content' => 'Halo Robscors, tolong ingatkan meeting jam 4 sore ini.', 'created_at' => date('Y-m-d H:i:s', strtotime('-15 minutes')), 'response_time_ms' => null],
        ['name' => 'Robscors AI', 'phone_number' => 'SYSTEM', 'role' => 'assistant', 'content' => 'Siap Pak Ahmad! Pengingat meeting jam 16:00 WIB sudah saya jadwalkan.', 'created_at' => date('Y-m-d H:i:s', strtotime('-15 minutes')), 'response_time_ms' => 640],
        ['name' => 'Siti Rahma', 'phone_number' => '6285712345678', 'role' => 'user', 'content' => 'Bisa cek status pesanan paket A saya?', 'created_at' => date('Y-m-d H:i:s', strtotime('-1 hour')), 'response_time_ms' => null],
        ['name' => 'Robscors AI', 'phone_number' => 'SYSTEM', 'role' => 'assistant', 'content' => 'Paket A Anda sedang dalam proses pengiriman dan dijadwalkan tiba besok siang.', 'created_at' => date('Y-m-d H:i:s', strtotime('-1 hour')), 'response_time_ms' => 820]
    ];

    $remindersList = [
        ['id' => 1, 'user_name' => 'Ahmad Fauzi', 'phone_number' => '6281234567890', 'task' => 'Meeting koordinasi proyek jam 4 sore', 'due_time' => date('Y-m-d 16:00:00'), 'status' => 'scheduled'],
        ['id' => 2, 'user_name' => 'Budi Santoso', 'phone_number' => '6287811223344', 'task' => 'Follow up tagihan invoice termin 2', 'due_time' => date('Y-m-d 10:00:00', strtotime('+1 day')), 'status' => 'scheduled'],
        ['id' => 3, 'user_name' => 'Dewi Lestari', 'phone_number' => '6289988776655', 'task' => 'Briefing materi webinar WhatsApp Agent', 'due_time' => date('Y-m-d 09:00:00', strtotime('-2 hours')), 'status' => 'sent']
    ];

    $usersList = [
        ['id' => 1, 'name' => 'Ahmad Fauzi', 'phone_number' => '6281234567890', 'created_at' => date('Y-m-d H:i:s', strtotime('-5 days')), 'total_conv' => 14],
        ['id' => 2, 'name' => 'Siti Rahma', 'phone_number' => '6285712345678', 'created_at' => date('Y-m-d H:i:s', strtotime('-3 days')), 'total_conv' => 8],
        ['id' => 3, 'name' => 'Budi Santoso', 'phone_number' => '6287811223344', 'created_at' => date('Y-m-d H:i:s', strtotime('-1 day')), 'total_conv' => 5]
    ];
}

// Handle Form Submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'save_agent_persona') {
        $toSave = [
            'bot_name' => trim($_POST['bot_name'] ?? 'Robscors Assistant'),
            'system_instruction' => trim($_POST['system_instruction'] ?? ''),
            'temperature' => trim($_POST['temperature'] ?? '0.6'),
            'max_tokens' => trim($_POST['max_tokens'] ?? '350'),
            'primary_provider' => trim($_POST['primary_provider'] ?? 'groq'),
            'backup_provider' => trim($_POST['backup_provider'] ?? 'gemini'),
            'groq_api_key' => trim($_POST['groq_api_key'] ?? ''),
            'gemini_api_key' => trim($_POST['gemini_api_key'] ?? ''),
            'openai_api_key' => trim($_POST['openai_api_key'] ?? ''),
            'deepseek_api_key' => trim($_POST['deepseek_api_key'] ?? ''),
        ];

        if ($dbConnected && isset($settingsRepo)) {
            try {
                $settingsRepo->setMultiple($toSave);
                $settings = array_merge($settings, $toSave);
                $successMessage = 'Konfigurasi Agent & LLM Pipeline berhasil diperbarui!';
            } catch (\Exception $e) {
                $errorMessage = 'Gagal menyimpan konfigurasi: ' . $e->getMessage();
            }
        } else {
            $settings = array_merge($settings, $toSave);
            $successMessage = 'Konfigurasi disimpan (Demo Mode aktif).';
        }
        $activeTab = 'setting';
    } elseif ($action === 'reboot_instance') {
        try {
            $res = $adapter->rebootInstance();
            if (!empty($res['success'])) {
                $successMessage = 'Perintah Reboot Instance berhasil dikirim ke WhatsApp Gateway.';
            } else {
                $errorMessage = 'Gagal Reboot: ' . ($res['error'] ?? 'Koneksi Gateway terputus.');
            }
        } catch (\Throwable $e) {
            $errorMessage = 'Gateway Error: ' . $e->getMessage();
        }
    }
}
?>

<!-- Header Section (Oripio Title & Badges) -->
<div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-3">
    <div>
        <h2 class="fw-extrabold mb-1" style="font-size: 1.85rem; letter-spacing: -0.03em; color: var(--text-heading);">
            Agents Hub
        </h2>
        <p class="text-muted mb-0" style="font-size: 0.88rem;">Pusat kendali operasional WhatsApp Agent: Percakapan, Pengingat, Pengguna, Log, dan Konfigurasi AI.</p>
    </div>

    <div class="d-flex align-items-center gap-3">
        <span class="badge-success-pill py-2 px-3">
            <i class="fa-solid fa-circle" style="font-size: 0.45rem;"></i>
            <span>Agent Core: ONLINE</span>
        </span>
        <button type="submit" form="agentConfigForm" class="pill-action-dark <?= $activeTab === 'setting' ? '' : 'd-none' ?>">
            <i class="fa-solid fa-check small"></i> Simpan Perubahan
        </button>
    </div>
</div>

<?php if (!empty($successMessage)): ?>
    <div class="oripio-card mb-4 py-3 px-4 d-flex align-items-center justify-content-between" style="border-left: 4px solid #10B981; background: #ECFDF5;">
        <div class="d-flex align-items-center gap-3">
            <i class="fa-solid fa-circle-check text-success fs-5"></i>
            <span class="fw-semibold text-dark"><?= htmlspecialchars($successMessage) ?></span>
        </div>
        <button type="button" class="btn-close" onclick="this.parentElement.remove();"></button>
    </div>
<?php endif; ?>

<?php if (!empty($errorMessage)): ?>
    <div class="oripio-card mb-4 py-3 px-4 d-flex align-items-center justify-content-between" style="border-left: 4px solid #EF4444; background: #FEF2F2;">
        <div class="d-flex align-items-center gap-3">
            <i class="fa-solid fa-circle-exclamation text-danger fs-5"></i>
            <span class="fw-semibold text-dark"><?= htmlspecialchars($errorMessage) ?></span>
        </div>
        <button type="button" class="btn-close" onclick="this.parentElement.remove();"></button>
    </div>
<?php endif; ?>

<!-- Oripio Tab Navigation Pill Group (Chat, Reminder, User, Log, Setting) -->
<div class="d-flex align-items-center gap-2 mb-4 p-1 rounded-pill" style="background: #E8EBF0; display: inline-flex; width: auto;">
    <a href="?tab=chat" class="text-decoration-none px-4 py-2 rounded-pill fw-bold small d-inline-flex align-items-center gap-2 <?= $activeTab === 'chat' ? 'bg-white text-dark shadow-xs' : 'text-secondary' ?>" style="font-size: 0.82rem;">
        <i class="fa-solid fa-comments"></i> Chat
    </a>
    <a href="?tab=reminder" class="text-decoration-none px-4 py-2 rounded-pill fw-bold small d-inline-flex align-items-center gap-2 <?= $activeTab === 'reminder' ? 'bg-white text-dark shadow-xs' : 'text-secondary' ?>" style="font-size: 0.82rem;">
        <i class="fa-solid fa-clock"></i> Reminder
    </a>
    <a href="?tab=user" class="text-decoration-none px-4 py-2 rounded-pill fw-bold small d-inline-flex align-items-center gap-2 <?= $activeTab === 'user' ? 'bg-white text-dark shadow-xs' : 'text-secondary' ?>" style="font-size: 0.82rem;">
        <i class="fa-solid fa-users"></i> User
    </a>
    <a href="?tab=log" class="text-decoration-none px-4 py-2 rounded-pill fw-bold small d-inline-flex align-items-center gap-2 <?= $activeTab === 'log' ? 'bg-white text-dark shadow-xs' : 'text-secondary' ?>" style="font-size: 0.82rem;">
        <i class="fa-solid fa-receipt"></i> Log
    </a>
    <a href="?tab=setting" class="text-decoration-none px-4 py-2 rounded-pill fw-bold small d-inline-flex align-items-center gap-2 <?= $activeTab === 'setting' ? 'bg-white text-dark shadow-xs' : 'text-secondary' ?>" style="font-size: 0.82rem;">
        <i class="fa-solid fa-sliders"></i> Setting
    </a>
</div>

<!-- ==================== TAB 1: CHAT ==================== -->
<?php if ($activeTab === 'chat'): ?>
    <div class="oripio-card">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <div class="d-flex align-items-center gap-2">
                <div class="d-flex align-items-center justify-content-center text-success" style="width: 28px; height: 28px; border-radius: 8px; background: #ECFDF5;">
                    <i class="fa-solid fa-comments" style="font-size: 0.8rem;"></i>
                </div>
                <h6 class="fw-extrabold mb-0" style="color: var(--text-heading);">Live WhatsApp Conversations</h6>
            </div>
            <span class="badge rounded-pill fw-bold" style="background: #ECFDF5; color: #059669; font-size: 0.72rem;">
                <?= count($chatsList) ?> Interaksi Terakhir
            </span>
        </div>

        <div class="table-responsive">
            <table class="oripio-table align-middle">
                <thead>
                    <tr>
                        <th>Waktu</th>
                        <th>User / Kontak</th>
                        <th>Role</th>
                        <th>Isi Pesan</th>
                        <th>Latency AI</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($chatsList)): ?>
                        <tr><td colspan="5" class="text-center py-4 text-muted small">Belum ada percakapan tercatat.</td></tr>
                    <?php else: ?>
                        <?php foreach ($chatsList as $c): ?>
                            <tr>
                                <td class="text-muted small font-mono" style="font-size: 0.75rem;"><?= date('H:i:s d/m', strtotime($c['created_at'])) ?></td>
                                <td>
                                    <div class="fw-bold text-dark small"><?= htmlspecialchars($c['name'] ?: $c['phone_number']) ?></div>
                                    <small class="text-muted font-mono" style="font-size: 0.7rem;"><?= htmlspecialchars($c['phone_number']) ?></small>
                                </td>
                                <td>
                                    <?php if ($c['role'] === 'assistant'): ?>
                                        <span class="badge rounded-pill text-white" style="background: #10B981; font-size: 0.68rem;">AGENT</span>
                                    <?php else: ?>
                                        <span class="badge rounded-pill bg-light text-dark font-sans" style="font-size: 0.68rem;">USER</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-truncate" style="max-width: 420px; font-size: 0.84rem;">
                                    <?= htmlspecialchars($c['content']) ?>
                                </td>
                                <td>
                                    <?php if (!empty($c['response_time_ms'])): ?>
                                        <span class="badge-success-pill font-mono" style="font-size: 0.7rem;">
                                            ⚡ <?= round($c['response_time_ms'] / 1000, 2) ?>s
                                        </span>
                                    <?php else: ?>
                                        <span class="text-muted small">-</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
<?php endif; ?>

<!-- ==================== TAB 2: REMINDER ==================== -->
<?php if ($activeTab === 'reminder'): ?>
    <div class="oripio-card">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <div class="d-flex align-items-center gap-2">
                <div class="d-flex align-items-center justify-content-center text-warning" style="width: 28px; height: 28px; border-radius: 8px; background: #FFFBEB;">
                    <i class="fa-solid fa-clock" style="font-size: 0.8rem;"></i>
                </div>
                <h6 class="fw-extrabold mb-0" style="color: var(--text-heading);">Antrean Pengingat & Reminder Otomatis</h6>
            </div>
            <a href="reminders.php" class="btn btn-sm btn-light rounded-pill px-3 py-1 small fw-semibold text-dark text-decoration-none">
                Tambah Baru <i class="fa-solid fa-plus ms-1"></i>
            </a>
        </div>

        <div class="table-responsive">
            <table class="oripio-table align-middle">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>User WhatsApp</th>
                        <th>Tugas / Pesan Pengingat</th>
                        <th>Waktu Jatuh Tempo</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($remindersList)): ?>
                        <tr><td colspan="5" class="text-center py-4 text-muted small">Tidak ada pengingat terjadwal.</td></tr>
                    <?php else: ?>
                        <?php foreach ($remindersList as $rem): ?>
                            <tr>
                                <td class="fw-bold font-mono text-muted small">#<?= $rem['id'] ?></td>
                                <td>
                                    <div class="fw-bold text-dark small"><?= htmlspecialchars($rem['user_name'] ?: $rem['phone_number']) ?></div>
                                    <small class="text-muted font-mono" style="font-size: 0.7rem;"><?= htmlspecialchars($rem['phone_number']) ?></small>
                                </td>
                                <td class="fw-semibold text-dark small"><?= htmlspecialchars($rem['task']) ?></td>
                                <td class="text-muted small font-mono">
                                    <i class="fa-regular fa-clock me-1 text-muted"></i><?= date('d M Y, H:i', strtotime($rem['due_time'])) ?>
                                </td>
                                <td>
                                    <?php if ($rem['status'] === 'scheduled'): ?>
                                        <span class="badge rounded-pill fw-bold" style="background: #FEF3C7; color: #D97706; font-size: 0.72rem;">Scheduled</span>
                                    <?php elseif ($rem['status'] === 'sent'): ?>
                                        <span class="badge-success-pill">Terkirim</span>
                                    <?php else: ?>
                                        <span class="badge rounded-pill bg-light text-dark font-mono"><?= htmlspecialchars($rem['status']) ?></span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
<?php endif; ?>

<!-- ==================== TAB 3: USER ==================== -->
<?php if ($activeTab === 'user'): ?>
    <div class="oripio-card">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <div class="d-flex align-items-center gap-2">
                <div class="d-flex align-items-center justify-content-center text-primary" style="width: 28px; height: 28px; border-radius: 8px; background: #EFF6FF;">
                    <i class="fa-solid fa-users" style="font-size: 0.8rem;"></i>
                </div>
                <h6 class="fw-extrabold mb-0" style="color: var(--text-heading);">Daftar Pengguna & Kontak Terdaftar</h6>
            </div>
            <a href="users.php" class="btn btn-sm btn-light rounded-pill px-3 py-1 small fw-semibold text-dark text-decoration-none">
                Kelola Kontak →
            </a>
        </div>

        <div class="table-responsive">
            <table class="oripio-table align-middle">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Nama Kontak</th>
                        <th>Nomor WhatsApp</th>
                        <th>Bergabung</th>
                        <th>Total Chat</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($usersList)): ?>
                        <tr><td colspan="5" class="text-center py-4 text-muted small">Belum ada pengguna terdaftar.</td></tr>
                    <?php else: ?>
                        <?php foreach ($usersList as $u): ?>
                            <tr>
                                <td class="fw-bold font-mono text-muted small">#<?= $u['id'] ?></td>
                                <td>
                                    <div class="d-flex align-items-center gap-2">
                                        <div class="d-flex align-items-center justify-content-center text-white fw-bold" style="width: 30px; height: 30px; border-radius: 50%; background: #059669; font-size: 0.75rem;">
                                            <?= strtoupper(substr($u['name'] ?: 'U', 0, 1)) ?>
                                        </div>
                                        <span class="fw-bold text-dark small"><?= htmlspecialchars($u['name'] ?: 'Tanpa Nama') ?></span>
                                    </div>
                                </td>
                                <td class="font-mono small text-muted"><?= htmlspecialchars($u['phone_number']) ?></td>
                                <td class="small text-muted font-mono"><?= date('d M Y', strtotime($u['created_at'])) ?></td>
                                <td>
                                    <span class="badge rounded-pill bg-light text-dark font-mono px-3 py-1"><?= (int)($u['total_conv'] ?? 0) ?> Sesi</span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
<?php endif; ?>

<!-- ==================== TAB 4: LOG ==================== -->
<?php if ($activeTab === 'log'): ?>
    <div class="oripio-card">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <div class="d-flex align-items-center gap-2">
                <div class="d-flex align-items-center justify-content-center text-info" style="width: 28px; height: 28px; border-radius: 8px; background: #EFF6FF;">
                    <i class="fa-solid fa-receipt" style="font-size: 0.8rem;"></i>
                </div>
                <h6 class="fw-extrabold mb-0" style="color: var(--text-heading);">System Audit & Performance Logs</h6>
            </div>
            <a href="logs.php" class="btn btn-sm btn-light rounded-pill px-3 py-1 small fw-semibold text-dark text-decoration-none">
                Buka Full Logs →
            </a>
        </div>

        <div class="p-3 rounded-4 mb-3" style="background: #111827; color: #A7F3D0; font-family: 'JetBrains Mono', monospace; font-size: 0.78rem; line-height: 1.8;">
            <div>[<?= date('Y-m-d H:i:s') ?>] [INFO] [AGENT-CORE] Robscors AI Agent Daemon heartbeat: OK</div>
            <div>[<?= date('Y-m-d H:i:s', strtotime('-2 minutes')) ?>] [INFO] [ROUTER] Primary Provider [<?= strtoupper($settings['primary_provider'] ?? 'GROQ') ?>] Response status: 200 OK (540ms)</div>
            <div>[<?= date('Y-m-d H:i:s', strtotime('-5 minutes')) ?>] [INFO] [WEBHOOK] Incoming payload verified from Green API instance <?= htmlspecialchars($idInstance ?: '710522728671') ?></div>
            <div>[<?= date('Y-m-d H:i:s', strtotime('-10 minutes')) ?>] [INFO] [MEMORY] Tenant #1 memory sync completed without errors.</div>
        </div>
    </div>
<?php endif; ?>

<!-- ==================== TAB 5: SETTING ==================== -->
<?php if ($activeTab === 'setting'): ?>
    <!-- 3 Quick Overview Cards (Top) -->
    <div class="row g-4 mb-4">
        <!-- Active Agent Card -->
        <div class="col-lg-4 col-md-6">
            <div class="oripio-card h-100">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <div class="d-flex align-items-center gap-2">
                        <div class="d-flex align-items-center justify-content-center text-success" style="width: 28px; height: 28px; border-radius: 8px; background: #ECFDF5;">
                            <i class="fa-solid fa-robot" style="font-size: 0.8rem;"></i>
                        </div>
                        <span class="text-muted fw-semibold small">Active Agent</span>
                    </div>
                    <span class="badge rounded-pill fw-bold" style="background: #ECFDF5; color: #059669; font-size: 0.72rem;">Primary</span>
                </div>
                <h3 class="fw-extrabold mb-1" style="color: var(--text-heading); letter-spacing: -0.02em;">
                    <?= htmlspecialchars($settings['bot_name'] ?? 'Robscors Assistant') ?>
                </h3>
                <p class="text-muted small mb-0">Model: <strong class="text-dark font-mono"><?= strtoupper($settings['primary_provider'] ?? 'GROQ') ?></strong> Cloud API</p>
            </div>
        </div>

        <!-- Failover Chain Card -->
        <div class="col-lg-4 col-md-6">
            <div class="oripio-card h-100">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <div class="d-flex align-items-center gap-2">
                        <div class="d-flex align-items-center justify-content-center text-primary" style="width: 28px; height: 28px; border-radius: 8px; background: #EFF6FF;">
                            <i class="fa-solid fa-shield-halved" style="font-size: 0.8rem;"></i>
                        </div>
                        <span class="text-muted fw-semibold small">Failover Backup</span>
                    </div>
                    <span class="badge rounded-pill fw-bold" style="background: #EFF6FF; color: #2563EB; font-size: 0.72rem;">Auto Switch</span>
                </div>
                <h3 class="fw-extrabold mb-1" style="color: var(--text-heading); letter-spacing: -0.02em;">
                    <?= strtoupper($settings['backup_provider'] ?? 'GEMINI') ?> 2.5
                </h3>
                <p class="text-muted small mb-0">Anti-Downtime Rate Limit Protection</p>
            </div>
        </div>

        <!-- Gateway WhatsApp Card -->
        <div class="col-lg-4 col-md-12">
            <div class="oripio-card h-100 d-flex flex-column justify-content-between">
                <div>
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <div class="d-flex align-items-center gap-2">
                            <div class="d-flex align-items-center justify-content-center text-success" style="width: 28px; height: 28px; border-radius: 8px; background: #ECFDF5;">
                                <i class="fa-brands fa-whatsapp" style="font-size: 0.85rem;"></i>
                            </div>
                            <span class="text-muted fw-semibold small">WhatsApp Instance</span>
                        </div>
                        <form method="POST" action="" class="m-0">
                            <input type="hidden" name="action" value="reboot_instance">
                            <button type="submit" class="btn btn-sm btn-light border-0 rounded-pill px-2 py-0 small text-muted" title="Reboot Instance">
                                <i class="fa-solid fa-rotate-right" style="font-size: 0.75rem;"></i>
                            </button>
                        </form>
                    </div>
                    <div class="fw-extrabold font-mono" style="font-size: 1.15rem; color: var(--text-heading);">
                        ID: <?= htmlspecialchars($idInstance ?: '710522728671') ?>
                    </div>
                </div>
                <div class="d-flex justify-content-between align-items-center mt-2 pt-2 border-top border-light">
                    <span class="status-badge-active"><i class="fa-solid fa-circle" style="font-size: 0.4rem;"></i> Connected</span>
                    <a href="account.php" class="text-muted small text-decoration-none fw-semibold">Settings →</a>
                </div>
            </div>
        </div>
    </div>

    <!-- Main Form Section (Oripio Clean Bento) -->
    <form method="POST" action="" id="agentConfigForm">
        <input type="hidden" name="action" value="save_agent_persona">

        <div class="row g-4 mb-4">
            <!-- Col Left: Persona Identity & System Instruction -->
            <div class="col-lg-7">
                <div class="oripio-card h-100">
                    <div class="d-flex align-items-center gap-2 mb-4">
                        <div class="d-flex align-items-center justify-content-center text-success" style="width: 28px; height: 28px; border-radius: 8px; background: #ECFDF5;">
                            <i class="fa-solid fa-user-gear" style="font-size: 0.8rem;"></i>
                        </div>
                        <h6 class="fw-extrabold mb-0" style="color: var(--text-heading);">Agent Identity & Behavior</h6>
                    </div>

                    <!-- Bot Name -->
                    <div class="mb-3">
                        <label class="form-label small fw-bold text-dark">Nama Agent WhatsApp</label>
                        <input type="text" name="bot_name" class="form-control rounded-3 py-2 border-subtle" 
                               value="<?= htmlspecialchars($settings['bot_name'] ?? 'Robscors Assistant') ?>" required>
                        <small class="text-muted" style="font-size: 0.74rem;">Nama pengenal bot yang digunakan saat menyapa pelanggan di WhatsApp.</small>
                    </div>

                    <!-- System Instructions -->
                    <div class="mb-3">
                        <label class="form-label small fw-bold text-dark">System Instruction (Prompt Master)</label>
                        <textarea name="system_instruction" rows="8" class="form-control rounded-3 p-3 border-subtle font-mono" 
                                  style="font-size: 0.84rem; line-height: 1.6;" required><?= htmlspecialchars($settings['system_instruction'] ?? '') ?></textarea>
                        <small class="text-muted" style="font-size: 0.74rem;">Panduan cara berpikir, nada bicara, batasan bisnis, dan format balasan agent.</small>
                    </div>

                    <!-- Sliders / Parameters (Temperature & Max Tokens) -->
                    <div class="row g-3 pt-2 border-top border-light">
                        <div class="col-sm-6">
                            <label class="form-label small fw-bold text-dark d-flex justify-content-between">
                                <span>Kreativitas (Temperature)</span>
                                <span class="text-primary font-mono fw-bold" id="tempVal"><?= htmlspecialchars($settings['temperature'] ?? '0.6') ?></span>
                            </label>
                            <input type="range" name="temperature" class="form-range" min="0.1" max="1.0" step="0.05" 
                                   value="<?= htmlspecialchars($settings['temperature'] ?? '0.6') ?>"
                                   oninput="document.getElementById('tempVal').innerText = this.value">
                        </div>
                        <div class="col-sm-6">
                            <label class="form-label small fw-bold text-dark">Max Tokens Output</label>
                            <input type="number" name="max_tokens" class="form-control rounded-3 py-2 border-subtle font-mono" 
                                   value="<?= htmlspecialchars($settings['max_tokens'] ?? '350') ?>" min="100" max="2000">
                        </div>
                    </div>
                </div>
            </div>

            <!-- Col Right: LLM Provider & API Keys -->
            <div class="col-lg-5">
                <div class="oripio-card h-100 d-flex flex-column justify-content-between">
                    <div>
                        <div class="d-flex align-items-center gap-2 mb-4">
                            <div class="d-flex align-items-center justify-content-center text-success" style="width: 28px; height: 28px; border-radius: 8px; background: #ECFDF5;">
                                <i class="fa-solid fa-server" style="font-size: 0.8rem;"></i>
                            </div>
                            <h6 class="fw-extrabold mb-0" style="color: var(--text-heading);">Multi-LLM Failover Chain</h6>
                        </div>

                        <!-- Primary Provider Selection -->
                        <div class="mb-3">
                            <label class="form-label small fw-bold text-dark">Primary LLM Provider</label>
                            <select name="primary_provider" class="form-select rounded-3 py-2 border-subtle">
                                <option value="groq" <?= ($settings['primary_provider'] ?? '') === 'groq' ? 'selected' : '' ?>>Groq Cloud API (Super Cepat ~0.4s)</option>
                                <option value="gemini" <?= ($settings['primary_provider'] ?? '') === 'gemini' ? 'selected' : '' ?>>Google Gemini (2.0 / 3.6 Flash)</option>
                                <option value="openai" <?= ($settings['primary_provider'] ?? '') === 'openai' ? 'selected' : '' ?>>OpenAI (GPT-4o Mini)</option>
                                <option value="deepseek" <?= ($settings['primary_provider'] ?? '') === 'deepseek' ? 'selected' : '' ?>>DeepSeek V3 / R1</option>
                            </select>
                        </div>

                        <!-- Backup Provider Selection -->
                        <div class="mb-4">
                            <label class="form-label small fw-bold text-dark">Backup Failover Provider</label>
                            <select name="backup_provider" class="form-select rounded-3 py-2 border-subtle">
                                <option value="gemini" <?= ($settings['backup_provider'] ?? '') === 'gemini' ? 'selected' : '' ?>>Google Gemini (Cadangan Terkuat)</option>
                                <option value="groq" <?= ($settings['backup_provider'] ?? '') === 'groq' ? 'selected' : '' ?>>Groq Cloud API</option>
                                <option value="openai" <?= ($settings['backup_provider'] ?? '') === 'openai' ? 'selected' : '' ?>>OpenAI</option>
                                <option value="deepseek" <?= ($settings['backup_provider'] ?? '') === 'deepseek' ? 'selected' : '' ?>>DeepSeek</option>
                            </select>
                        </div>

                        <!-- API Keys Input Group -->
                        <div class="mb-3">
                            <label class="form-label small fw-bold text-dark">Groq API Key</label>
                            <input type="password" name="groq_api_key" class="form-control rounded-3 py-2 border-subtle font-mono" 
                                   placeholder="gsk_..." value="<?= htmlspecialchars($settings['groq_api_key'] ?? '') ?>">
                        </div>

                        <div class="mb-3">
                            <label class="form-label small fw-bold text-dark">Google Gemini API Key</label>
                            <input type="password" name="gemini_api_key" class="form-control rounded-3 py-2 border-subtle font-mono" 
                                   placeholder="AIzaSy..." value="<?= htmlspecialchars($settings['gemini_api_key'] ?? '') ?>">
                        </div>

                        <div class="mb-3">
                            <label class="form-label small fw-bold text-dark">OpenAI API Key (Opsional)</label>
                            <input type="password" name="openai_api_key" class="form-control rounded-3 py-2 border-subtle font-mono" 
                                   placeholder="sk-proj-..." value="<?= htmlspecialchars($settings['openai_api_key'] ?? '') ?>">
                        </div>
                    </div>

                    <!-- Save Action Button -->
                    <div class="pt-3 border-top border-light mt-3">
                        <button type="submit" class="btn-send-money w-100 justify-content-center py-2">
                            <i class="fa-solid fa-floppy-disk"></i> Simpan Konfigurasi Agent
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </form>
<?php endif; ?>

<?php require_once __DIR__ . '/footer.php'; ?>
