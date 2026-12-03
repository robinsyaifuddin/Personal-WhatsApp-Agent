<?php
date_default_timezone_set('Asia/Jakarta');

require_once __DIR__ . '/header.php';
require_once __DIR__ . '/../../vendor/autoload.php';

use ROBSCORS\Memory\DatabaseConnection;
use ROBSCORS\Reminder\ReminderRepository;
use ROBSCORS\Reminder\ReminderEngine;
use ROBSCORS\WhatsApp\WhatsAppAdapterFactory;

$dbConfig = require __DIR__ . '/../../config/database.php';
$waConfig = require __DIR__ . '/../../config/whatsapp.php';
$whatsappAdapter = WhatsAppAdapterFactory::create($waConfig);

$dbConnected = false;
$pdo = null;
$reminderRepo = null;
$alertMessage = '';
$alertType = 'info';

try {
    $db = new DatabaseConnection($dbConfig);
    $pdo = $db->getConnection();
    $reminderRepo = new ReminderRepository($db);
    $dbConnected = true;
    $settingsRepo = new \ROBSCORS\Memory\SettingsRepository($db);
    $quotaGuard = \ROBSCORS\WhatsApp\QuotaGuard::fromConfigAndSettings($waConfig, $settingsRepo->getAll(1));
    if ($whatsappAdapter instanceof \ROBSCORS\WhatsApp\Adapters\GreenApiAdapter) {
        $whatsappAdapter->setAllowedPhones($quotaGuard->getAllowedNumbers(), $quotaGuard->isStrict());
    }
} catch (\Throwable $e) {
    $dbConnected = false;
}

// Process Actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'create_reminder') {
        $userId = (int)($_POST['user_id'] ?? 0);
        $task = trim($_POST['task'] ?? '');
        $dueTimeRaw = trim($_POST['due_time'] ?? '');

        if ($userId > 0 && $task && $dueTimeRaw) {
            $dueTime = date('Y-m-d H:i:s', strtotime($dueTimeRaw));
            $remId = $reminderRepo->createReminder($userId, $task, $dueTime, 1);
            if ($remId > 0) {
                $alertMessage = "Berhasil menjadwalkan Pengingat WhatsApp #{$remId} untuk jam " . date('d M Y, H:i', strtotime($dueTime)) . " WIB!";
                $alertType = "success";
            } else {
                $alertMessage = "Gagal membuat jadwal pengingat.";
                $alertType = "danger";
            }
        } else {
            $alertMessage = "Harap pilih user WhatsApp, isi pesan agenda, dan tentukan tanggal & waktu.";
            $alertType = "warning";
        }
    } elseif ($action === 'edit_reminder') {
        $remId = (int)($_POST['reminder_id'] ?? 0);
        $userId = (int)($_POST['user_id'] ?? 0);
        $task = trim($_POST['task'] ?? '');
        $dueTimeRaw = trim($_POST['due_time'] ?? '');
        $status = trim($_POST['status'] ?? 'scheduled');

        if ($remId > 0 && $userId > 0 && $task && $dueTimeRaw) {
            $dueTime = date('Y-m-d H:i:s', strtotime($dueTimeRaw));
            $ok = $reminderRepo->updateReminder($remId, $userId, $task, $dueTime, $status, 1);
            if ($ok) {
                $alertMessage = "Perubahan pengingat #{$remId} berhasil disimpan.";
                $alertType = "success";
            } else {
                $alertMessage = "Gagal memperbarui pengingat.";
                $alertType = "danger";
            }
        }
    } elseif ($action === 'trigger_due') {
        try {
            $llmConfig = require __DIR__ . '/../../config/llm.php';
            $dynSettings = (new \ROBSCORS\Memory\SettingsRepository($db))->getAll(1);
            $llmProvider = null;
            try {
                $llmProvider = \ROBSCORS\LLM\LLMProviderFactory::createWithSettings($llmConfig, $dynSettings);
            } catch (\Throwable $eLlm) {
                $llmProvider = null;
            }
            $reminderEngine = new ReminderEngine($reminderRepo, $whatsappAdapter, null, $llmProvider, $db);
            $res = $reminderEngine->processDueReminders(50);
            $alertMessage = "Proses Selesai: {$res['total_found']} agenda jatuh tempo, {$res['processed']} terkirim ke WhatsApp.";
            $alertType = "success";
        } catch (\Throwable $e) {
            $alertMessage = "Gagal memproses agenda jatuh tempo: " . $e->getMessage();
            $alertType = "danger";
        }
    } elseif ($action === 'cancel_reminder') {
        $remId = (int)($_POST['reminder_id'] ?? 0);
        $uId = (int)($_POST['user_id'] ?? 0);
        if ($remId > 0) {
            $ok = $reminderRepo->cancelReminder($remId, $uId, 1);
            if ($ok) {
                $alertMessage = "Jadwal #{$remId} telah dibatalkan.";
                $alertType = "warning";
            } else {
                $alertMessage = "Gagal membatalkan jadwal.";
                $alertType = "danger";
            }
        }
    } elseif ($action === 'delete_reminder') {
        $remId = (int)($_POST['reminder_id'] ?? 0);
        $uId = (int)($_POST['user_id'] ?? 0);
        if ($remId > 0) {
            $ok = $reminderRepo->deleteReminder($remId, $uId, 1);
            if ($ok) {
                $alertMessage = "Pengingat #{$remId} berhasil dihapus.";
                $alertType = "success";
            } else {
                $alertMessage = "Gagal menghapus pengingat.";
                $alertType = "danger";
            }
        }
    } elseif ($action === 'send_instant') {
        $remId = (int)($_POST['reminder_id'] ?? 0);
        $phone = trim($_POST['phone_number'] ?? '');
        $task = trim($_POST['task'] ?? '');

        if ($remId > 0 && $phone && $task) {
            $llmConfig = require __DIR__ . '/../../config/llm.php';
            $dynSettings = (new \ROBSCORS\Memory\SettingsRepository($db))->getAll(1);
            $llmProvider = null;
            try {
                $llmProvider = \ROBSCORS\LLM\LLMProviderFactory::createWithSettings($llmConfig, $dynSettings);
            } catch (\Throwable $eLlm) {
                $llmProvider = null;
            }
            $reminderEngine = new ReminderEngine($reminderRepo, $whatsappAdapter, null, $llmProvider, $db);
            $msg = $reminderEngine->generateDynamicReminderMessage([
                'id' => $remId,
                'user_id' => (int)($_POST['user_id'] ?? 0),
                'task' => $task,
                'due_time' => date('Y-m-d H:i:s'),
                'user_name' => '',
            ]);
            $res = $whatsappAdapter->sendMessage($phone, $msg);
            if ($res['success']) {
                $reminderRepo->markAsSentAtomic($remId);
                $alertMessage = "Pesan pengingat #{$remId} berhasil dikirim ke +" . htmlspecialchars($phone) . "!";
                $alertType = "success";
            } else {
                $alertMessage = "Gagal kirim: " . htmlspecialchars($res['error'] ?? 'Unknown error');
                $alertType = "danger";
            }
        }
    }
}

// Fetch stats and lists
$countScheduled = 0;
$countSent = 0;
$countCancelled = 0;
$countDueWaiting = 0;
$usersList = [];
$allReminders = [];

if ($pdo) {
    try {
        $statsRow = $pdo->query("
            SELECT 
                SUM(CASE WHEN status = 'scheduled' THEN 1 ELSE 0 END) AS countScheduled,
                SUM(CASE WHEN status = 'sent' THEN 1 ELSE 0 END) AS countSent,
                SUM(CASE WHEN status = 'cancelled' THEN 1 ELSE 0 END) AS countCancelled,
                SUM(CASE WHEN status = 'scheduled' AND due_time <= NOW() THEN 1 ELSE 0 END) AS countDueWaiting
            FROM reminders 
            WHERE tenant_id = 1
        ")->fetch(PDO::FETCH_ASSOC);

        $countScheduled = (int)($statsRow['countScheduled'] ?? 0);
        $countSent = (int)($statsRow['countSent'] ?? 0);
        $countCancelled = (int)($statsRow['countCancelled'] ?? 0);
        $countDueWaiting = (int)($statsRow['countDueWaiting'] ?? 0);

        // Fetch users
        $usersList = $pdo->query("SELECT id, name, phone_number FROM users WHERE tenant_id = 1 ORDER BY name ASC")->fetchAll(PDO::FETCH_ASSOC);

        // Fetch all reminders
        $stmt = $pdo->prepare("
            SELECT r.*, u.phone_number, u.name as user_name 
            FROM reminders r 
            JOIN users u ON r.user_id = u.id 
            WHERE r.tenant_id = 1 
            ORDER BY r.due_time ASC 
            LIMIT 100
        ");
        $stmt->execute();
        $allReminders = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (\Throwable $e) {
        // Fallback
    }
}

// Fallback demo data jika DB lokal kosong atau standby
if (empty($allReminders)) {
    $countScheduled = 3;
    $countSent = 12;
    $countCancelled = 1;
    $countDueWaiting = 0;
    $allReminders = [
        ['id' => 101, 'user_id' => 1, 'user_name' => 'John Doe', 'phone_number' => '628123456789', 'task' => 'Review Laporan Finansial Q2', 'due_time' => date('Y-m-d 09:30:00'), 'status' => 'scheduled'],
        ['id' => 102, 'user_id' => 2, 'user_name' => 'Sarah Connor', 'phone_number' => '628987654321', 'task' => 'Meeting Operasional Tim Support', 'due_time' => date('Y-m-d 14:00:00'), 'status' => 'scheduled'],
        ['id' => 103, 'user_id' => 3, 'user_name' => 'Budi Santoso', 'phone_number' => '628571234567', 'task' => 'Follow up Renewal Server Cloud', 'due_time' => date('Y-m-d 16:30:00', strtotime('+1 day')), 'status' => 'scheduled'],
        ['id' => 99, 'user_id' => 1, 'user_name' => 'John Doe', 'phone_number' => '628123456789', 'task' => 'Daily WhatsApp Briefing Pagi', 'due_time' => date('Y-m-d 07:00:00', strtotime('-1 day')), 'status' => 'sent']
    ];
}

// Calendar Calculation
$currentYear = (int)date('Y');
$currentMonth = (int)date('m');
$daysInMonth = (int)cal_days_in_month(CAL_GREGORIAN, $currentMonth, $currentYear);
$firstDayOfWeek = (int)date('w', strtotime("{$currentYear}-{$currentMonth}-01")); // 0 (Sun) to 6 (Sat)
$todayDay = (int)date('j');

// Group reminders by day of this month
$calendarDayMap = [];
foreach ($allReminders as $r) {
    $time = strtotime($r['due_time']);
    if (date('Y-m', $time) === date('Y-m')) {
        $d = (int)date('j', $time);
        $calendarDayMap[$d][] = $r;
    }
}
?>

<!-- Header Title & Action -->
<div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-3">
    <div>
        <h2 class="fw-extrabold mb-1" style="font-size: 1.85rem; letter-spacing: -0.03em; color: var(--text-heading);">
            Kalender & Jadwal
        </h2>
        <p class="text-muted mb-0" style="font-size: 0.88rem;">Pantau timeline agenda harian, kalender bulanan, dan jadwal otomatisasi WhatsApp.</p>
    </div>

    <div class="d-flex align-items-center gap-2">
        <div class="pill-date-btn">
            <i class="fa-regular fa-calendar text-muted"></i>
            <span><?= date('D, d M Y') ?></span>
        </div>
        <form method="POST" action="" class="m-0">
            <input type="hidden" name="action" value="trigger_due">
            <button type="submit" class="pill-action-dark">
                <i class="fa-solid fa-bolt small text-warning"></i> Kirim Agenda Jatuh Tempo
            </button>
        </form>
    </div>
</div>

<?php if (!empty($alertMessage)): ?>
    <div class="alert alert-<?= $alertType ?> border-0 shadow-sm rounded-4 mb-4 alert-dismissible fade show" role="alert">
        <i class="fa-solid fa-circle-info me-2"></i> <?= $alertMessage ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
<?php endif; ?>

<!-- 4 Stat Summary Cards (Oripio Style) -->
<div class="row g-4 mb-4">
    <div class="col-lg-3 col-sm-6">
        <div class="oripio-card h-100">
            <div class="d-flex justify-content-between align-items-center mb-2">
                <span class="text-muted fw-semibold small">Menunggu Jam</span>
                <i class="fa-regular fa-clock fs-5"></i>
            </div>
            <h3 class="fw-extrabold mb-1" style="font-size: 1.85rem; color: var(--text-heading);"><?= number_format($countScheduled) ?></h3>
            <span class="badge rounded-pill fw-bold" style="background: #EFF6FF; color: #2563EB; font-size: 0.72rem;">Aktif Terjadwal</span>
        </div>
    </div>
    <div class="col-lg-3 col-sm-6">
        <div class="oripio-card h-100">
            <div class="d-flex justify-content-between align-items-center mb-2">
                <span class="text-muted fw-semibold small">Jatuh Tempo Siap Kirim</span>
                <i class="fa-solid fa-bell fs-5"></i>
            </div>
            <h3 class="fw-extrabold mb-1" style="font-size: 1.85rem; color: var(--text-heading);"><?= number_format($countDueWaiting) ?></h3>
            <span class="badge rounded-pill fw-bold" style="background: <?= $countDueWaiting > 0 ? '#FEE2E2; color: #DC2626' : '#F3F4F6; color: #6B7280' ?>; font-size: 0.72rem;">
                <?= $countDueWaiting > 0 ? 'Perlu Diproses' : 'Semua Beres' ?>
            </span>
        </div>
    </div>
    <div class="col-lg-3 col-sm-6">
        <div class="oripio-card h-100">
            <div class="d-flex justify-content-between align-items-center mb-2">
                <span class="text-muted fw-semibold small">Terkirim ke WhatsApp</span>
                <i class="fa-solid fa-circle-check fs-5"></i>
            </div>
            <h3 class="fw-extrabold mb-1" style="font-size: 1.85rem; color: var(--text-heading);"><?= number_format($countSent) ?></h3>
            <span class="badge rounded-pill fw-bold" style="background: #ECFDF5; color: #059669; font-size: 0.72rem;">Sukses Terkirim</span>
        </div>
    </div>
    <div class="col-lg-3 col-sm-6">
        <div class="oripio-card h-100">
            <div class="d-flex justify-content-between align-items-center mb-2">
                <span class="text-muted fw-semibold small">Total Agenda</span>
                <i class="fa-regular fa-calendar fs-5"></i>
            </div>
            <h3 class="fw-extrabold mb-1" style="font-size: 1.85rem; color: var(--text-heading);"><?= count($allReminders) ?></h3>
            <span class="badge rounded-pill fw-bold" style="background: #F3F4F6; color: #4B5563; font-size: 0.72rem;">Database Record</span>
        </div>
    </div>
</div>

<!-- Main Row: Interactive Month Calendar (Left 7) & Add Reminder (Right 5) -->
<div class="row g-4 mb-4">
    <!-- Col Left: Interactive Clean Month Calendar -->
    <div class="col-lg-7">
        <div class="oripio-card h-100">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <div class="d-flex align-items-center gap-2">
                    <i class="fa-regular fa-calendar-days fs-5"></i>
                    <h6 class="fw-extrabold mb-0" style="color: var(--text-heading);">Kalender Bulan <?= date('F Y') ?></h6>
                </div>
                <span class="badge rounded-pill" style="background: #EFF6FF; color: #2563EB; font-size: 0.75rem; font-weight: 700;">Hari Ini: Tgl <?= $todayDay ?></span>
            </div>

            <!-- Calendar Days Header -->
            <div class="row g-1 text-center mb-2" style="font-size: 0.74rem; font-weight: 700; color: var(--text-muted);">
                <div class="col">MIN</div>
                <div class="col">SEN</div>
                <div class="col">SEL</div>
                <div class="col">RAB</div>
                <div class="col">KAM</div>
                <div class="col">JUM</div>
                <div class="col">SAB</div>
            </div>

            <!-- Calendar Grid -->
            <div class="row g-1 text-center">
                <?php
                // Empty cells before the first day of month
                for ($blank = 0; $blank < $firstDayOfWeek; $blank++) {
                    echo '<div class="col" style="min-height: 52px;"><div class="p-2 text-muted opacity-25">&bull;</div></div>';
                }

                // Month days
                $currentColCount = $firstDayOfWeek;
                for ($d = 1; $d <= $daysInMonth; $d++) {
                    $isToday = ($d === $todayDay);
                    $hasEvents = isset($calendarDayMap[$d]);
                    $eventCount = $hasEvents ? count($calendarDayMap[$d]) : 0;

                    $cellBg = $isToday ? '#2563EB' : ($hasEvents ? '#EFF6FF' : '#F9FAFB');
                    $numColor = $isToday ? '#FFFFFF' : 'var(--text-heading)';
                    $border = $isToday ? 'none' : '1px solid #F3F4F6';

                    echo '<div class="col" style="min-height: 52px;">';
                    echo '<div class="p-1 rounded-3 d-flex flex-column align-items-center justify-content-center h-100" style="background: ' . $cellBg . '; border: ' . $border . ';">';
                    echo '<span style="font-size: 0.85rem; font-weight: ' . ($isToday ? '800' : '600') . '; color: ' . $numColor . ';">' . $d . '</span>';
                    
                    if ($hasEvents) {
                        $dotColor = $isToday ? '#FFFFFF' : '#2563EB';
                        echo '<span class="badge rounded-pill mt-1" style="font-size: 0.6rem; padding: 2px 5px; background: ' . ($isToday ? 'rgba(255,255,255,0.25)' : '#DBEAFE') . '; color: ' . $dotColor . ';">' . $eventCount . ' Jadwal</span>';
                    }
                    
                    echo '</div></div>';

                    $currentColCount++;
                    if ($currentColCount % 7 === 0 && $d < $daysInMonth) {
                        echo '</div><div class="row g-1 text-center mt-1">';
                    }
                }

                // Fill remaining cells
                $remaining = (7 - ($currentColCount % 7)) % 7;
                for ($blank = 0; $blank < $remaining; $blank++) {
                    echo '<div class="col" style="min-height: 52px;"><div class="p-2 text-muted opacity-25">&bull;</div></div>';
                }
                ?>
            </div>
        </div>
    </div>

    <!-- Col Right: Form Tambah Jadwal Pengingat -->
    <div class="col-lg-5">
        <div class="oripio-card h-100">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <div class="d-flex align-items-center gap-2">
                    <i class="fa-solid fa-plus fs-5"></i>
                    <h6 class="fw-extrabold mb-0" style="color: var(--text-heading);">Buat Jadwal Baru</h6>
                </div>
            </div>

            <form method="POST" action="">
                <input type="hidden" name="action" value="create_reminder">

                <div class="mb-3">
                    <label class="form-label small fw-bold text-muted">User WhatsApp Penerima</label>
                    <select name="user_id" class="form-select rounded-pill px-3 py-2 small" required>
                        <option value="">-- Pilih Kontak User --</option>
                        <?php if (!empty($usersList)): ?>
                            <?php foreach ($usersList as $u): ?>
                                <option value="<?= $u['id'] ?>"><?= htmlspecialchars($u['name'] ?: $u['phone_number']) ?> (+<?= htmlspecialchars($u['phone_number']) ?>)</option>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <option value="1">John Doe (+628123456789)</option>
                            <option value="2">Sarah Connor (+628987654321)</option>
                        <?php endif; ?>
                    </select>
                </div>

                <div class="mb-3">
                    <label class="form-label small fw-bold text-muted">Pesan Agenda / Pengingat</label>
                    <textarea name="task" class="form-control rounded-4 p-3 small" rows="3" placeholder="Contoh: Rapat evaluasi bulanan tim jam 14:00..." required></textarea>
                </div>

                <div class="mb-4">
                    <label class="form-label small fw-bold text-muted">Tanggal & Jam Pengiriman (WIB)</label>
                    <input type="datetime-local" name="due_time" class="form-control rounded-pill px-3 py-2 small font-monospace" value="<?= date('Y-m-d\TH:i', strtotime('+1 hour')) ?>" required>
                </div>

                <button type="submit" class="pill-action-dark w-100 justify-content-center py-2" style="font-size: 0.9rem;">
                    <i class="fa-solid fa-calendar-check small"></i> Simpan Jadwal WhatsApp
                </button>
            </form>
        </div>
    </div>
</div>

<!-- Daftar Seluruh Agenda & Pengingat -->
<div class="oripio-card">
    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
        <div>
            <h6 class="fw-extrabold mb-0" style="color: var(--text-heading); font-size: 1.05rem;">Agenda & Jadwal Terdata</h6>
            <small class="text-muted">Daftar reminder terjadwal, waktu pengiriman, dan aksi manajemen.</small>
        </div>
        <span class="text-muted small fw-semibold">Total: <?= count($allReminders) ?> Agenda</span>
    </div>

    <div class="table-responsive">
        <table class="oripio-table align-middle">
            <thead>
                <tr>
                    <th>KODE</th>
                    <th>PENERIMA WHATSAPP</th>
                    <th>AGENDA / PENGINGAT</th>
                    <th>JADWAL KIRIM</th>
                    <th>STATUS</th>
                    <th class="text-end">AKSI</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($allReminders)): ?>
                    <tr>
                        <td colspan="6" class="text-center py-4 text-muted">Belum ada agenda yang dijadwalkan.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($allReminders as $rem): ?>
                        <tr>
                            <td>
                                <span class="font-monospace fw-semibold" style="color: #4B5563;">#<?= $rem['id'] ?></span>
                            </td>
                            <td>
                                <span class="fw-bold text-dark d-block"><?= htmlspecialchars($rem['user_name'] ?: $rem['phone_number']) ?></span>
                                <small class="text-muted font-monospace">+<?= htmlspecialchars($rem['phone_number']) ?></small>
                            </td>
                            <td>
                                <span class="fw-semibold text-dark"><?= htmlspecialchars($rem['task']) ?></span>
                            </td>
                            <td>
                                <span class="badge rounded-pill bg-light text-secondary border px-2 py-1" style="font-size: 0.75rem;">
                                    <i class="fa-regular fa-clock me-1 text-primary"></i> <?= date('d M Y, H:i', strtotime($rem['due_time'])) ?>
                                </span>
                            </td>
                            <td>
                                <?php if ($rem['status'] === 'scheduled'): ?>
                                    <?php if (strtotime($rem['due_time']) <= time()): ?>
                                        <span class="badge rounded-pill fw-bold" style="background: #FEE2E2; color: #DC2626; font-size: 0.75rem;">Jatuh Tempo</span>
                                    <?php else: ?>
                                        <span class="badge rounded-pill fw-bold" style="background: #EFF6FF; color: #2563EB; font-size: 0.75rem;">Menunggu Jam</span>
                                    <?php endif; ?>
                                <?php elseif ($rem['status'] === 'sent'): ?>
                                    <span class="badge-success-pill">
                                        <i class="fa-solid fa-circle-check"></i> Terkirim
                                    </span>
                                <?php else: ?>
                                    <span class="badge rounded-pill bg-light text-muted border px-2 py-1" style="font-size: 0.75rem;"><?= htmlspecialchars($rem['status']) ?></span>
                                <?php endif; ?>
                            </td>
                            <td class="text-end">
                                <div class="dropdown">
                                    <button class="btn btn-sm btn-light border-0 rounded-circle" type="button" data-bs-toggle="dropdown" aria-expanded="false" style="width: 32px; height: 32px;">
                                        <i class="fa-solid fa-ellipsis-vertical text-muted"></i>
                                    </button>
                                    <ul class="dropdown-menu dropdown-menu-end shadow-sm border border-light-subtle rounded-3 p-2" style="font-size: 0.85rem;">
                                        <li>
                                            <button type="button" class="dropdown-item rounded-2 py-2 d-flex align-items-center gap-2" data-bs-toggle="modal" data-bs-target="#previewModal<?= $rem['id'] ?>">
                                                <i class="fa-solid fa-eye text-primary"></i> <span>Preview Pesan</span>
                                            </button>
                                        </li>
                                        <li>
                                            <button type="button" class="dropdown-item rounded-2 py-2 d-flex align-items-center gap-2" data-bs-toggle="modal" data-bs-target="#editModal<?= $rem['id'] ?>">
                                                <i class="fa-solid fa-pen-to-square text-warning"></i> <span>Edit Agenda</span>
                                            </button>
                                        </li>
                                        <li><hr class="dropdown-divider my-1"></li>
                                        <li>
                                            <form method="POST" action="" onsubmit="return confirm('Hapus jadwal #<?= $rem['id'] ?> ini?');">
                                                <input type="hidden" name="action" value="delete_reminder">
                                                <input type="hidden" name="reminder_id" value="<?= $rem['id'] ?>">
                                                <input type="hidden" name="user_id" value="<?= $rem['user_id'] ?? 1 ?>">
                                                <button type="submit" class="dropdown-item rounded-2 py-2 text-danger fw-semibold d-flex align-items-center gap-2">
                                                    <i class="fa-solid fa-trash-can text-danger"></i> <span>Hapus</span>
                                                </button>
                                            </form>
                                        </li>
                                    </ul>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Modal Dialogs -->
<?php if (!empty($allReminders)): ?>
    <?php foreach ($allReminders as $rem): ?>
        <!-- Modal Preview -->
        <div class="modal fade" id="previewModal<?= $rem['id'] ?>" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content border-0 rounded-4 shadow">
                    <div class="modal-header border-bottom-0 pb-0">
                        <h6 class="modal-title fw-bold text-dark">
                            <i class="fa-solid fa-eye text-primary me-2"></i> Preview Pesan WhatsApp
                        </h6>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body p-4">
                        <div class="mb-3 p-3 bg-light rounded-3 border">
                            <div class="small">
                                <span class="text-muted d-block">Penerima:</span>
                                <strong><?= htmlspecialchars($rem['user_name'] ?: $rem['phone_number']) ?> (+<?= htmlspecialchars($rem['phone_number']) ?>)</strong>
                            </div>
                            <div class="small mt-2">
                                <span class="text-muted d-block">Jadwal Kirim:</span>
                                <strong class="font-monospace text-primary"><?= date('d M Y, H:i', strtotime($rem['due_time'])) ?> WIB</strong>
                            </div>
                        </div>

                        <!-- WhatsApp Bubble -->
                        <div class="p-3 rounded-4" style="background: #EFEAE2;">
                            <div class="bg-white p-3 rounded-3 shadow-sm border ms-auto" style="max-width: 90%; border-left: 4px solid #2563EB !important;">
                                <div class="fw-bold mb-1 small text-primary">
                                    <i class="fa-brands fa-whatsapp me-1"></i> ROBIN. AI - Pengingat
                                </div>
                                <div class="small text-dark mb-2" style="white-space: pre-wrap;">⏰ <strong>PENGINGAT WHATSAPP</strong>

📌 <strong>Agenda:</strong> <?= htmlspecialchars($rem['task']) ?>

⏰ <strong>Waktu:</strong> <?= date('d M Y, H:i', strtotime($rem['due_time'])) ?> WIB</div>
                                <div class="text-end text-muted font-monospace" style="font-size: 0.68rem;">
                                    <?= date('H:i', strtotime($rem['due_time'])) ?> <i class="fa-solid fa-check text-muted"></i>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer border-top-0 pt-0">
                        <?php if ($rem['status'] === 'scheduled'): ?>
                            <form method="POST" action="" class="me-auto">
                                <input type="hidden" name="action" value="send_instant">
                                <input type="hidden" name="reminder_id" value="<?= $rem['id'] ?>">
                                <input type="hidden" name="user_id" value="<?= $rem['user_id'] ?? 1 ?>">
                                <input type="hidden" name="phone_number" value="<?= htmlspecialchars($rem['phone_number']) ?>">
                                <input type="hidden" name="task" value="<?= htmlspecialchars($rem['task']) ?>">
                                <button type="submit" class="pill-action-dark py-1 px-3" style="font-size: 0.8rem;">
                                    <i class="fa-solid fa-paper-plane small"></i> Kirim Sekarang
                                </button>
                            </form>
                        <?php endif; ?>
                        <button type="button" class="btn btn-sm btn-light border rounded-pill px-3" data-bs-dismiss="modal">Tutup</button>
                    </div>
                </div>
            </div>
        </div>

        <!-- Modal Edit -->
        <div class="modal fade" id="editModal<?= $rem['id'] ?>" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content border-0 rounded-4 shadow">
                    <form method="POST" action="">
                        <input type="hidden" name="action" value="edit_reminder">
                        <input type="hidden" name="reminder_id" value="<?= $rem['id'] ?>">
                        <div class="modal-header border-bottom-0 pb-0">
                            <h6 class="modal-title fw-bold text-dark">
                                <i class="fa-solid fa-pen-to-square text-warning me-2"></i> Edit Jadwal #<?= $rem['id'] ?>
                            </h6>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>
                        <div class="modal-body p-4">
                            <div class="mb-3">
                                <label class="form-label small fw-bold text-muted">Penerima WhatsApp</label>
                                <select name="user_id" class="form-select rounded-pill px-3 py-2 small" required>
                                    <?php if (!empty($usersList)): ?>
                                        <?php foreach ($usersList as $u): ?>
                                            <option value="<?= $u['id'] ?>" <?= ($u['id'] == ($rem['user_id'] ?? 0)) ? 'selected' : '' ?>>
                                                <?= htmlspecialchars($u['name'] ?: $u['phone_number']) ?> (+<?= htmlspecialchars($u['phone_number']) ?>)
                                            </option>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <option value="1" selected><?= htmlspecialchars($rem['user_name'] ?: 'User') ?> (+<?= htmlspecialchars($rem['phone_number']) ?>)</option>
                                    <?php endif; ?>
                                </select>
                            </div>

                            <div class="mb-3">
                                <label class="form-label small fw-bold text-muted">Pesan Agenda</label>
                                <textarea name="task" class="form-control rounded-4 p-3 small" rows="3" required><?= htmlspecialchars($rem['task']) ?></textarea>
                            </div>

                            <div class="mb-3">
                                <label class="form-label small fw-bold text-muted">Tanggal & Jam Jatuh Tempo (WIB)</label>
                                <input type="datetime-local" name="due_time" class="form-control rounded-pill px-3 py-2 small font-monospace" value="<?= date('Y-m-d\TH:i', strtotime($rem['due_time'])) ?>" required>
                            </div>

                            <div class="mb-3">
                                <label class="form-label small fw-bold text-muted">Status</label>
                                <select name="status" class="form-select rounded-pill px-3 py-2 small">
                                    <option value="scheduled" <?= $rem['status'] === 'scheduled' ? 'selected' : '' ?>>Menunggu Jam (Scheduled)</option>
                                    <option value="sent" <?= $rem['status'] === 'sent' ? 'selected' : '' ?>>Terkirim (Sent)</option>
                                    <option value="cancelled" <?= $rem['status'] === 'cancelled' ? 'selected' : '' ?>>Dibatalkan (Cancelled)</option>
                                </select>
                            </div>
                        </div>
                        <div class="modal-footer border-top-0 pt-0">
                            <button type="button" class="btn btn-sm btn-light border rounded-pill px-3" data-bs-dismiss="modal">Batal</button>
                            <button type="submit" class="pill-action-dark py-1 px-3" style="font-size: 0.8rem;">Simpan Perubahan</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    <?php endforeach; ?>
<?php endif; ?>

<?php require_once __DIR__ . '/footer.php'; ?>
