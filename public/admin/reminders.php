<?php
date_default_timezone_set('Asia/Jakarta');

require_once __DIR__ . '/header.php';
require_once __DIR__ . '/../../vendor/autoload.php';

use ROBSCORS\Memory\DatabaseConnection;
use ROBSCORS\Reminder\ReminderEngine;
use ROBSCORS\Reminder\ReminderRepository;
use ROBSCORS\Reminder\RoutineRepository;
use ROBSCORS\WhatsApp\WhatsAppAdapterFactory;

$dbConfig = require __DIR__ . '/../../config/database.php';
$waConfig = require __DIR__ . '/../../config/whatsapp.php';
$whatsappAdapter = WhatsAppAdapterFactory::create($waConfig);

$dbConnected = false;
$pdo = null;
$reminderRepo = null;
$routineRepo = null;
$alertMessage = '';
$alertType = 'info';

try {
    $db = new DatabaseConnection($dbConfig);
    $pdo = $db->getConnection();
    $reminderRepo = new ReminderRepository($db);
    $routineRepo = new RoutineRepository($db);
    $dbConnected = true;
    $settingsRepo = new \ROBSCORS\Memory\SettingsRepository($db);
    $quotaGuard = \ROBSCORS\WhatsApp\QuotaGuard::fromConfigAndSettings($waConfig, $settingsRepo->getAll(1));
    if ($whatsappAdapter instanceof \ROBSCORS\WhatsApp\Adapters\GreenApiAdapter) {
        $whatsappAdapter->setAllowedPhones($quotaGuard->getAllowedNumbers(), $quotaGuard->isStrict());
    }
} catch (\Throwable $e) {
    $dbConnected = false;
}

// Helper labels
function getCategoryLabel(string $cat): string
{
    return match ($cat) {
        'work' => 'Kerja',
        'health' => 'Kesehatan',
        'personal' => 'Pribadi',
        default => 'Lainnya',
    };
}

function getModeLabel(string $mode): string
{
    return match ($mode) {
        'routine' => 'Rutinitas',
        'floating' => 'Fleksibel (To-Do)',
        default => 'Request (Fixed)',
    };
}

// Process POST Actions
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $dbConnected) {
    $action = $_POST['action'] ?? '';

    if ($action === 'create_reminder') {
        $userId = (int) ($_POST['user_id'] ?? 0);
        $task = trim($_POST['task'] ?? '');
        $dueTimeRaw = trim($_POST['due_time'] ?? '');
        $scheduleMode = in_array($_POST['schedule_mode'] ?? 'fixed', ['fixed', 'floating'], true)
            ? $_POST['schedule_mode']
            : 'fixed';
        $category = $_POST['category'] ?? 'personal';

        if ($userId > 0 && $task !== '' && ($dueTimeRaw !== '' || $scheduleMode === 'floating')) {
            $dueTime = $dueTimeRaw !== ''
                ? date('Y-m-d H:i:s', strtotime($dueTimeRaw))
                : date('Y-m-d H:i:s', strtotime('+2 hours'));
            $conflicts = ($scheduleMode === 'fixed')
                ? $reminderRepo->findConflicts($userId, $dueTime, 30, 1)
                : [];
            $remId = $reminderRepo->createReminder($userId, $task, $dueTime, 1, [
                'schedule_mode' => $scheduleMode,
                'category' => $category,
            ]);
            if ($remId > 0) {
                $alertMessage = "Berhasil menjadwalkan agenda #{$remId} untuk " . date('d M Y, H:i', strtotime($dueTime)) . " WIB.";
                if (!empty($conflicts)) {
                    $alertMessage .= " Catatan: terdapat " . count($conflicts) . " jadwal berdekatan dalam rentang 30 menit.";
                    $alertType = "warning";
                } else {
                    $alertType = "success";
                }
            } else {
                $alertMessage = "Gagal membuat jadwal pengingat.";
                $alertType = "danger";
            }
        } else {
            $alertMessage = "Harap pilih user WhatsApp, isi pesan agenda, dan tentukan tanggal & waktu.";
            $alertType = "warning";
        }
    } elseif ($action === 'create_routine') {
        $userId = (int) ($_POST['user_id'] ?? 0);
        $title = trim($_POST['title'] ?? '');
        $triggerTime = trim($_POST['trigger_time'] ?? '');
        $scheduleType = $_POST['schedule_type'] ?? 'daily';
        $category = $_POST['category'] ?? 'personal';
        $daysArr = $_POST['days'] ?? [];
        $daysStr = is_array($daysArr) ? implode(',', array_map('intval', $daysArr)) : null;

        if ($userId > 0 && $title !== '' && $triggerTime !== '') {
            $routineId = $routineRepo->createRoutine($userId, $title, $triggerTime, $scheduleType, $daysStr, $category, 1);
            if ($routineId > 0) {
                $engine = new ReminderEngine($reminderRepo, $whatsappAdapter, null, null, $db, $routineRepo);
                $engine->syncDailyRoutines(date('Y-m-d'), 1);
                $alertMessage = "Rutinitas #{$routineId} ('" . htmlspecialchars($title) . "') berhasil disimpan & diaktifkan.";
                $alertType = "success";
            } else {
                $alertMessage = "Gagal menyimpan jadwal rutinitas.";
                $alertType = "danger";
            }
        } else {
            $alertMessage = "Harap pilih user, isi nama rutinitas, dan tentukan jam trigger.";
            $alertType = "warning";
        }
    } elseif ($action === 'toggle_routine') {
        $routineId = (int) ($_POST['routine_id'] ?? 0);
        $userId = (int) ($_POST['user_id'] ?? 0);
        $targetState = (int) ($_POST['target_state'] ?? 0) === 1;
        if ($routineId > 0 && $userId > 0) {
            $ok = $routineRepo->toggleRoutine($routineId, $userId, $targetState, 1);
            $alertMessage = $ok
                ? ("Rutinitas #{$routineId} berhasil " . ($targetState ? "diaktifkan." : "dijeda."))
                : "Gagal mengubah status rutinitas.";
            $alertType = $ok ? "success" : "danger";
        }
    } elseif ($action === 'edit_routine') {
        $routineId = (int) ($_POST['routine_id'] ?? 0);
        $userId = (int) ($_POST['user_id'] ?? 0);
        $daysArr = $_POST['days'] ?? [];
        $fields = [
            'title' => trim($_POST['title'] ?? ''),
            'trigger_time' => trim($_POST['trigger_time'] ?? ''),
            'schedule_type' => $_POST['schedule_type'] ?? 'daily',
            'days_of_week' => is_array($daysArr) ? implode(',', array_map('intval', $daysArr)) : null,
            'category' => $_POST['category'] ?? 'personal',
        ];
        if ($routineId > 0 && $userId > 0 && $fields['title'] !== '') {
            $ok = $routineRepo->updateRoutine($routineId, $userId, $fields, 1);
            $alertMessage = $ok ? "Rutinitas #{$routineId} berhasil diperbarui." : "Tidak ada perubahan pada rutinitas.";
            $alertType = $ok ? "success" : "info";
        }
    } elseif ($action === 'delete_routine') {
        $routineId = (int) ($_POST['routine_id'] ?? 0);
        $userId = (int) ($_POST['user_id'] ?? 0);
        if ($routineId > 0 && $userId > 0) {
            $ok = $routineRepo->deleteRoutine($routineId, $userId, 1);
            $alertMessage = $ok ? "Rutinitas #{$routineId} dihapus." : "Gagal menghapus rutinitas.";
            $alertType = $ok ? "success" : "danger";
        }
    } elseif ($action === 'mark_activity') {
        $remId = (int) ($_POST['reminder_id'] ?? 0);
        $userId = (int) ($_POST['user_id'] ?? 0);
        $activityAction = $_POST['activity_action'] ?? 'done';

        if ($remId > 0 && $userId > 0) {
            if ($activityAction === 'snooze_30') {
                $snoozeTo = date('Y-m-d H:i:s', strtotime('+30 minutes'));
                $ok = $reminderRepo->updateActivityStatus($remId, $userId, 'snoozed', $snoozeTo, 1);
                $alertMessage = $ok ? "Agenda #{$remId} ditunda 30 menit ke jam " . date('H:i', strtotime($snoozeTo)) . " WIB." : "Gagal menunda agenda.";
            } elseif ($activityAction === 'snooze_tomorrow') {
                $oldTime = trim($_POST['current_due_time'] ?? '');
                $clock = $oldTime !== '' ? date('H:i:s', strtotime($oldTime)) : '09:00:00';
                $snoozeTo = date('Y-m-d', strtotime('+1 day')) . ' ' . $clock;
                $ok = $reminderRepo->updateActivityStatus($remId, $userId, 'snoozed', $snoozeTo, 1);
                $alertMessage = $ok ? "Agenda #{$remId} digeser ke besok jam " . substr($clock, 0, 5) . " WIB." : "Gagal menggeser agenda.";
            } else {
                $statusVal = in_array($activityAction, ['done', 'skipped', 'pending'], true) ? $activityAction : 'done';
                $ok = $reminderRepo->updateActivityStatus($remId, $userId, $statusVal, null, 1);
                $alertMessage = $ok ? "Status aktivitas #{$remId} diperbarui menjadi '{$statusVal}'." : "Gagal memperbarui aktivitas.";
            }
            $alertType = $ok ? "success" : "danger";
        }
    } elseif ($action === 'edit_reminder') {
        $remId = (int) ($_POST['reminder_id'] ?? 0);
        $userId = (int) ($_POST['user_id'] ?? 0);
        $task = trim($_POST['task'] ?? '');
        $dueTimeRaw = trim($_POST['due_time'] ?? '');
        $status = trim($_POST['status'] ?? 'scheduled');
        $activityStatus = trim($_POST['activity_status'] ?? 'pending');
        $category = trim($_POST['category'] ?? 'personal');
        $scheduleMode = trim($_POST['schedule_mode'] ?? 'fixed');

        if ($remId > 0 && $userId > 0 && $task !== '' && $dueTimeRaw !== '') {
            $dueTime = date('Y-m-d H:i:s', strtotime($dueTimeRaw));
            $ok = $reminderRepo->updateReminder($remId, $userId, $task, $dueTime, $status, 1, $category, $scheduleMode, $activityStatus);
            $alertMessage = $ok ? "Perubahan agenda #{$remId} berhasil disimpan." : "Gagal memperbarui agenda.";
            $alertType = $ok ? "success" : "danger";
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
            $reminderEngine = new ReminderEngine($reminderRepo, $whatsappAdapter, null, $llmProvider, $db, $routineRepo);
            $res = $reminderEngine->processDueReminders(50);
            $genCount = (int) ($res['routine_sync']['generated'] ?? 0);
            $alertMessage = "Sinkron Rutinitas: +{$genCount} agenda hari ini | Jatuh tempo: {$res['total_found']}, terkirim: {$res['processed']} ke WhatsApp.";
            $alertType = "success";
        } catch (\Throwable $e) {
            $alertMessage = "Gagal memproses agenda jatuh tempo: " . $e->getMessage();
            $alertType = "danger";
        }
    } elseif ($action === 'cancel_reminder') {
        $remId = (int) ($_POST['reminder_id'] ?? 0);
        $uId = (int) ($_POST['user_id'] ?? 0);
        if ($remId > 0) {
            $ok = $reminderRepo->cancelReminder($remId, $uId, 1);
            $alertMessage = $ok ? "Jadwal #{$remId} telah dibatalkan." : "Gagal membatalkan jadwal.";
            $alertType = $ok ? "warning" : "danger";
        }
    } elseif ($action === 'delete_reminder') {
        $remId = (int) ($_POST['reminder_id'] ?? 0);
        $uId = (int) ($_POST['user_id'] ?? 0);
        if ($remId > 0) {
            $ok = $reminderRepo->deleteReminder($remId, $uId, 1);
            $alertMessage = $ok ? "Agenda #{$remId} berhasil dihapus." : "Gagal menghapus agenda.";
            $alertType = $ok ? "success" : "danger";
        }
    } elseif ($action === 'send_instant') {
        $remId = (int) ($_POST['reminder_id'] ?? 0);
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
            $reminderEngine = new ReminderEngine($reminderRepo, $whatsappAdapter, null, $llmProvider, $db, $routineRepo);
            $msg = $reminderEngine->generateDynamicReminderMessage([
                'id' => $remId,
                'user_id' => (int) ($_POST['user_id'] ?? 0),
                'task' => $task,
                'due_time' => date('Y-m-d H:i:s'),
                'schedule_mode' => $_POST['schedule_mode'] ?? 'fixed',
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

// Filters & Week Navigation
$selectedDate = isset($_GET['date']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['date'])
    ? $_GET['date']
    : '';
$weekAnchor = isset($_GET['week']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['week'])
    ? $_GET['week']
    : ($selectedDate !== '' ? $selectedDate : date('Y-m-d'));
$modeFilter = isset($_GET['mode']) && in_array($_GET['mode'], ['all', 'routine', 'fixed', 'floating'], true)
    ? $_GET['mode']
    : 'all';
$activeTab = isset($_GET['tab']) && $_GET['tab'] === 'routines' ? 'routines' : 'agenda';

// Fetch Stats, Users, Routines, and Reminders
$countScheduled = 0;
$countDueWaiting = 0;
$todayTotal = 0;
$todayDone = 0;
$activeRoutineCount = 0;
$totalRoutineCount = 0;
$usersList = [];
$allReminders = [];
$allRoutines = [];

if ($pdo) {
    try {
        // Auto-sync daily routines softly on page load so today's calendar is always accurate
        $syncEngine = new ReminderEngine($reminderRepo, null, null, null, $db, $routineRepo);
        $syncEngine->syncDailyRoutines(date('Y-m-d'), 1);

        $todayYmd = date('Y-m-d');
        $statsRow = $pdo->query("
            SELECT
                SUM(CASE WHEN status = 'scheduled' THEN 1 ELSE 0 END) AS countScheduled,
                SUM(CASE WHEN status = 'scheduled' AND due_time <= NOW() THEN 1 ELSE 0 END) AS countDueWaiting,
                SUM(CASE WHEN DATE(due_time) = '{$todayYmd}' AND status != 'cancelled' THEN 1 ELSE 0 END) AS todayTotal,
                SUM(CASE WHEN DATE(due_time) = '{$todayYmd}' AND activity_status = 'done' THEN 1 ELSE 0 END) AS todayDone
            FROM reminders
            WHERE tenant_id = 1
        ")->fetch(PDO::FETCH_ASSOC);

        $countScheduled = (int) ($statsRow['countScheduled'] ?? 0);
        $countDueWaiting = (int) ($statsRow['countDueWaiting'] ?? 0);
        $todayTotal = (int) ($statsRow['todayTotal'] ?? 0);
        $todayDone = (int) ($statsRow['todayDone'] ?? 0);

        $usersList = $pdo->query("SELECT id, name, phone_number FROM users WHERE tenant_id = 1 ORDER BY name ASC")->fetchAll(PDO::FETCH_ASSOC);
        $allRoutines = $routineRepo->getAllRoutines(1);
        $totalRoutineCount = count($allRoutines);
        foreach ($allRoutines as $rt) {
            if (!empty($rt['is_active'])) {
                $activeRoutineCount++;
            }
        }

        // Fetch reminders for calendar & table
        $stmt = $pdo->prepare("
            SELECT r.*, u.phone_number, u.name AS user_name
            FROM reminders r
            JOIN users u ON r.user_id = u.id
            WHERE r.tenant_id = 1
            ORDER BY r.due_time DESC, r.id DESC
            LIMIT 200
        ");
        $stmt->execute();
        $allReminders = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (\Throwable $e) {
        // Graceful fallback
    }
}

// Weekly Time-Grid Calendar Calculation (Sun..Sat)
$todayYmd = date('Y-m-d');
$anchorTs = strtotime($weekAnchor);
$anchorDow = (int) date('w', $anchorTs); // 0=Sun..6=Sat
$weekStartTs = strtotime("-{$anchorDow} days", $anchorTs);
$weekEndTs = strtotime('+6 days', $weekStartTs);
$prevWeekDate = date('Y-m-d', strtotime('-7 days', $weekStartTs));
$nextWeekDate = date('Y-m-d', strtotime('+7 days', $weekStartTs));

$dayShortMap = ['MIN', 'SEN', 'SEL', 'RAB', 'KAM', 'JUM', 'SAB'];
$weekDays = [];
for ($i = 0; $i < 7; $i++) {
    $dTs = strtotime("+{$i} days", $weekStartTs);
    $dYmd = date('Y-m-d', $dTs);
    $weekDays[] = [
        'date' => $dYmd,
        'dayShort' => $dayShortMap[$i],
        'dayNum' => date('j', $dTs),
        'isoDay' => (string) date('N', $dTs),
        'isToday' => ($dYmd === $todayYmd),
        'isSelected' => ($dYmd === $selectedDate),
    ];
}

$weekDatesSet = array_flip(array_column($weekDays, 'date'));
$weekGridEvents = [];
$routineScheduledKeys = [];
$minHour = 6;
$maxHour = 21;

foreach ($allReminders as $r) {
    if ($r['status'] === 'cancelled') {
        continue;
    }
    $ts = strtotime($r['due_time']);
    $dYmd = date('Y-m-d', $ts);
    if (!isset($weekDatesSet[$dYmd])) {
        continue;
    }
    $hr = (int) date('G', $ts);
    $minHour = min($minHour, $hr);
    $maxHour = max($maxHour, $hr);

    if (!empty($r['routine_id'])) {
        $routineScheduledKeys[$dYmd . '_' . (int) $r['routine_id']] = true;
    }

    $weekGridEvents[$dYmd][$hr][] = [
        'type' => 'reminder',
        'id' => (int) $r['id'],
        'title' => $r['task'],
        'time' => date('H:i', $ts),
        'schedule_mode' => $r['schedule_mode'] ?? 'fixed',
        'category' => $r['category'] ?? 'personal',
        'activity_status' => $r['activity_status'] ?? 'pending',
    ];
}

// Project active routines onto all days of the displayed week
foreach ($weekDays as $wd) {
    foreach ($allRoutines as $rt) {
        if (empty($rt['is_active'])) {
            continue;
        }
        $key = $wd['date'] . '_' . (int) $rt['id'];
        if (isset($routineScheduledKeys[$key])) {
            continue;
        }
        $days = array_filter(array_map('trim', explode(',', (string) $rt['days_of_week'])));
        if (!in_array($wd['isoDay'], $days, true)) {
            continue;
        }
        $hr = (int) substr((string) $rt['trigger_time'], 0, 2);
        $minHour = min($minHour, $hr);
        $maxHour = max($maxHour, $hr);
        $weekGridEvents[$wd['date']][$hr][] = [
            'type' => 'routine',
            'id' => (int) $rt['id'],
            'title' => $rt['title'],
            'time' => substr((string) $rt['trigger_time'], 0, 5),
            'schedule_mode' => 'routine',
            'category' => $rt['category'] ?? 'personal',
            'activity_status' => 'pending',
        ];
    }
}

// Sort events inside each hour slot by exact minute
foreach ($weekGridEvents as $dKey => $hoursArr) {
    foreach ($hoursArr as $hKey => $items) {
        usort($items, static fn(array $a, array $b) => strcmp($a['time'], $b['time']));
        $weekGridEvents[$dKey][$hKey] = $items;
    }
}

// Filtered list for Agenda table
$filteredReminders = array_values(array_filter($allReminders, static function (array $r) use ($selectedDate, $modeFilter): bool {
    if ($selectedDate !== '' && date('Y-m-d', strtotime($r['due_time'])) !== $selectedDate) {
        return false;
    }
    if ($modeFilter !== 'all' && ($r['schedule_mode'] ?? 'fixed') !== $modeFilter) {
        return false;
    }
    return true;
}));
?>

<style>
    .schedule-segment {
        display: inline-flex;
        background: #F3F4F6;
        padding: 4px;
        border-radius: 9999px;
        gap: 4px;
        width: 100%;
    }
    .schedule-segment-btn {
        flex: 1;
        border: none;
        background: transparent;
        border-radius: 9999px;
        padding: 7px 14px;
        font-size: 0.82rem;
        font-weight: 700;
        color: #4B5563;
        cursor: pointer;
        transition: all 0.16s cubic-bezier(0.16, 1, 0.3, 1);
    }
    .schedule-segment-btn.active {
        background: #FFFFFF;
        color: #111827;
        box-shadow: 0 1px 2px rgba(0, 0, 0, 0.08);
    }
    .day-pill-check {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 34px;
        height: 34px;
        border-radius: 9999px;
        border: 1px solid #E5E7EB;
        background: #FFFFFF;
        font-size: 0.74rem;
        font-weight: 700;
        color: #4B5563;
        cursor: pointer;
        user-select: none;
        transition: all 0.15s ease;
    }
    .day-check-input:checked + .day-pill-check {
        background: #2563EB;
        color: #FFFFFF;
        border-color: #2563EB;
    }
    .week-grid-scroll {
        overflow-x: auto;
        -webkit-overflow-scrolling: touch;
    }
    .week-grid-table {
        width: 100%;
        min-width: 780px;
        border-collapse: collapse;
        table-layout: fixed;
    }
    .week-grid-table th.time-col,
    .week-grid-table td.time-col {
        width: 58px;
        text-align: right;
        padding-right: 10px;
        vertical-align: top;
        font-size: 0.7rem;
        font-weight: 600;
        color: #9CA3AF;
        border-right: 1px solid #E5E7EB;
        background: #FFFFFF;
    }
    .week-grid-table th.day-col-head {
        text-align: center;
        padding: 8px 4px 10px;
        border-bottom: 1px solid #E5E7EB;
        border-right: 1px solid #F3F4F6;
        background: #FFFFFF;
    }
    .week-grid-table th.day-col-head:last-child,
    .week-grid-table td.slot-cell:last-child {
        border-right: none;
    }
    .week-day-link {
        text-decoration: none;
        display: inline-flex;
        flex-direction: column;
        align-items: center;
        gap: 3px;
        padding: 4px 10px;
        border-radius: 12px;
        transition: background 0.15s ease;
    }
    .week-day-link:hover {
        background: #F3F4F6;
    }
    .week-day-name {
        font-size: 0.68rem;
        font-weight: 700;
        color: #6B7280;
        letter-spacing: 0.04em;
    }
    .week-day-num {
        width: 30px;
        height: 30px;
        border-radius: 9999px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        font-size: 0.92rem;
        font-weight: 700;
        color: #111827;
    }
    .week-day-num.is-today {
        background: #2563EB;
        color: #FFFFFF;
        font-weight: 800;
    }
    .week-day-num.is-selected {
        background: #111827;
        color: #FFFFFF;
        font-weight: 800;
    }
    .week-grid-table td.slot-cell {
        height: 46px;
        vertical-align: top;
        padding: 3px 4px;
        border-bottom: 1px solid #F3F4F6;
        border-right: 1px solid #F3F4F6;
        cursor: pointer;
        transition: background 0.12s ease;
    }
    .week-grid-table td.slot-cell:hover {
        background: #F8FAFC;
    }
    .week-grid-table td.slot-cell.is-today-col {
        background: #FAFCFF;
    }
    .cal-event-pill {
        display: block;
        width: 100%;
        text-align: left;
        border: none;
        border-radius: 7px;
        padding: 4px 7px;
        margin-bottom: 3px;
        font-size: 0.72rem;
        line-height: 1.25;
        cursor: pointer;
        transition: transform 0.12s ease, opacity 0.12s ease;
        border-left: 3px solid transparent;
    }
    .cal-event-pill:last-child {
        margin-bottom: 0;
    }
    .cal-event-pill:hover {
        transform: translateY(-1px);
    }
    .cal-event-pill.cat-work {
        background: #EFF6FF;
        color: #1E3A8A;
        border-left-color: #2563EB;
    }
    .cal-event-pill.cat-health {
        background: #ECFDF5;
        color: #065F46;
        border-left-color: #10B981;
    }
    .cal-event-pill.cat-personal {
        background: #FEF3C7;
        color: #92400E;
        border-left-color: #F59E0B;
    }
    .cal-event-pill.cat-other {
        background: #F3E8FF;
        color: #581C87;
        border-left-color: #9333EA;
    }
    .cal-event-pill.is-done {
        opacity: 0.55;
        text-decoration: line-through;
    }
    .cal-event-title {
        font-weight: 700;
        display: block;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }
    .cal-event-time {
        font-size: 0.65rem;
        font-weight: 600;
        opacity: 0.85;
    }
    .quick-act-btn {
        border: 1px solid #E5E7EB;
        background: #FFFFFF;
        border-radius: 9999px;
        padding: 4px 10px;
        font-size: 0.74rem;
        font-weight: 600;
        color: #374151;
        transition: all 0.15s ease;
    }
    .quick-act-btn:hover {
        background: #EFF6FF;
        border-color: #BFDBFE;
        color: #1D4ED8;
    }
    .nav-tab-clean {
        border: 1px solid transparent;
        background: transparent;
        border-radius: 9999px;
        padding: 7px 16px;
        font-size: 0.84rem;
        font-weight: 700;
        color: #6B7280;
        text-decoration: none;
        transition: all 0.15s ease;
    }
    .nav-tab-clean.active {
        background: #111827;
        color: #FFFFFF;
    }
    .nav-tab-clean:not(.active):hover {
        background: #F3F4F6;
        color: #111827;
    }
</style>

<!-- Header Title & Action -->
<div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-3">
    <div>
        <h2 class="fw-extrabold mb-1" style="font-size: 1.85rem; letter-spacing: -0.03em; color: var(--text-heading);">
            Kalender, Rutinitas & Jadwal
        </h2>
        <p class="text-muted mb-0" style="font-size: 0.88rem;">Kelola rutinitas harian otomatis, jadwal fleksibel by request, dan progres aktivitas bersama Reta.</p>
    </div>

    <div class="d-flex align-items-center gap-2 flex-wrap">
        <a href="?week=<?= $todayYmd ?>&date=<?= $todayYmd ?>" class="pill-date-btn text-decoration-none">
            <i class="fa-regular fa-calendar"></i>
            <span>Hari Ini: <?= date('D, d M Y') ?></span>
        </a>
        <form method="POST" action="" class="m-0">
            <input type="hidden" name="action" value="trigger_due">
            <button type="submit" class="pill-action-dark">
                <i class="fa-solid fa-bolt small"></i> Sync & Kirim Jatuh Tempo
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

<!-- 4 Stat Summary Cards -->
<div class="row g-4 mb-4">
    <div class="col-lg-3 col-sm-6">
        <div class="oripio-card h-100">
            <div class="d-flex justify-content-between align-items-center mb-2">
                <span class="text-muted fw-semibold small">Agenda Hari Ini</span>
                <i class="fa-regular fa-calendar-check fs-5"></i>
            </div>
            <h3 class="fw-extrabold mb-1" style="font-size: 1.85rem; color: var(--text-heading);"><?= number_format($todayTotal) ?></h3>
            <span class="badge rounded-pill fw-bold" style="background: #EFF6FF; color: #2563EB; font-size: 0.72rem;">Rutinitas + Request</span>
        </div>
    </div>
    <div class="col-lg-3 col-sm-6">
        <div class="oripio-card h-100">
            <div class="d-flex justify-content-between align-items-center mb-2">
                <span class="text-muted fw-semibold small">Aktivitas Selesai</span>
                <i class="fa-solid fa-circle-check fs-5"></i>
            </div>
            <h3 class="fw-extrabold mb-1" style="font-size: 1.85rem; color: var(--text-heading);">
                <?= $todayDone ?><span class="text-muted fw-semibold" style="font-size: 1rem;">/<?= $todayTotal ?></span>
            </h3>
            <span class="badge rounded-pill fw-bold" style="background: #ECFDF5; color: #059669; font-size: 0.72rem;">
                <?= $todayTotal > 0 ? round(($todayDone / $todayTotal) * 100) . '% Selesai Hari Ini' : 'Belum Ada Agenda' ?>
            </span>
        </div>
    </div>
    <div class="col-lg-3 col-sm-6">
        <div class="oripio-card h-100">
            <div class="d-flex justify-content-between align-items-center mb-2">
                <span class="text-muted fw-semibold small">Rutinitas Aktif</span>
                <i class="fa-solid fa-repeat fs-5"></i>
            </div>
            <h3 class="fw-extrabold mb-1" style="font-size: 1.85rem; color: var(--text-heading);">
                <?= $activeRoutineCount ?><span class="text-muted fw-semibold" style="font-size: 1rem;">/<?= $totalRoutineCount ?></span>
            </h3>
            <span class="badge rounded-pill fw-bold" style="background: #F3F4F6; color: #374151; font-size: 0.72rem;">Auto-Trigger Harian</span>
        </div>
    </div>
    <div class="col-lg-3 col-sm-6">
        <div class="oripio-card h-100">
            <div class="d-flex justify-content-between align-items-center mb-2">
                <span class="text-muted fw-semibold small">Antrian WA</span>
                <i class="fa-regular fa-clock fs-5"></i>
            </div>
            <h3 class="fw-extrabold mb-1" style="font-size: 1.85rem; color: var(--text-heading);"><?= number_format($countScheduled) ?></h3>
            <span class="badge rounded-pill fw-bold" style="background: <?= $countDueWaiting > 0 ? '#FEE2E2; color: #DC2626' : '#F3F4F6; color: #6B7280' ?>; font-size: 0.72rem;">
                <?= $countDueWaiting > 0 ? "{$countDueWaiting} Siap Kirim" : 'Semua Terkendali' ?>
            </span>
        </div>
    </div>
</div>

<!-- Full-Width Weekly Time-Grid Calendar (Image 2 Layout) -->
<div class="oripio-card mb-4">
    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <a href="?week=<?= $todayYmd ?>&date=<?= $todayYmd ?>&mode=<?= htmlspecialchars($modeFilter) ?>" class="btn btn-sm btn-light border rounded-pill px-3 fw-bold" style="font-size: 0.8rem;">
                Today
            </a>
            <div class="d-inline-flex align-items-center gap-1">
                <a href="?week=<?= $prevWeekDate ?>&date=<?= urlencode($selectedDate) ?>&mode=<?= htmlspecialchars($modeFilter) ?>" class="btn btn-sm btn-light border rounded-pill px-2"><i class="fa-solid fa-chevron-left small"></i></a>
                <a href="?week=<?= $nextWeekDate ?>&date=<?= urlencode($selectedDate) ?>&mode=<?= htmlspecialchars($modeFilter) ?>" class="btn btn-sm btn-light border rounded-pill px-2"><i class="fa-solid fa-chevron-right small"></i></a>
            </div>
            <h6 class="fw-extrabold mb-0 ms-1" style="color: var(--text-heading);">
                <?= date('d M', $weekStartTs) ?> - <?= date('d M Y', $weekEndTs) ?>
            </h6>
        </div>

        <div class="d-flex align-items-center gap-3 flex-wrap" style="font-size: 0.74rem;">
            <span class="d-inline-flex align-items-center gap-1 text-muted"><span style="width:8px;height:8px;border-radius:2px;background:#2563EB;display:inline-block;"></span> Kerja</span>
            <span class="d-inline-flex align-items-center gap-1 text-muted"><span style="width:8px;height:8px;border-radius:2px;background:#10B981;display:inline-block;"></span> Kesehatan</span>
            <span class="d-inline-flex align-items-center gap-1 text-muted"><span style="width:8px;height:8px;border-radius:2px;background:#F59E0B;display:inline-block;"></span> Pribadi</span>
            <?php if ($selectedDate !== ''): ?>
                <a href="?week=<?= urlencode($weekAnchor) ?>&mode=<?= urlencode($modeFilter) ?>#agendaPanel" class="text-decoration-none fw-bold text-primary">
                    Reset Filter Tanggal
                </a>
            <?php else: ?>
                <span class="text-muted">Klik slot jam untuk isi jadwal / tanggal untuk filter</span>
            <?php endif; ?>
        </div>
    </div>

    <div class="week-grid-scroll">
        <table class="week-grid-table">
            <thead>
                <tr>
                    <th class="time-col" style="border-bottom: 1px solid #E5E7EB;">WIB</th>
                    <?php foreach ($weekDays as $wd): ?>
                        <th class="day-col-head">
                            <a href="?week=<?= urlencode($weekAnchor) ?>&date=<?= urlencode($wd['date']) ?>&mode=<?= urlencode($modeFilter) ?>#agendaPanel" class="week-day-link">
                                <span class="week-day-name"><?= $wd['dayShort'] ?></span>
                                <span class="week-day-num <?= $wd['isToday'] ? 'is-today' : ($wd['isSelected'] ? 'is-selected' : '') ?>">
                                    <?= $wd['dayNum'] ?>
                                </span>
                            </a>
                        </th>
                    <?php endforeach; ?>
                </tr>
            </thead>
            <tbody>
                <?php for ($hr = $minHour; $hr <= $maxHour; $hr++):
                    $hrLabel = sprintf('%02d:00', $hr);
                ?>
                    <tr>
                        <td class="time-col"><?= $hrLabel ?></td>
                        <?php foreach ($weekDays as $wd):
                            $events = $weekGridEvents[$wd['date']][$hr] ?? [];
                        ?>
                            <td class="slot-cell <?= $wd['isToday'] ? 'is-today-col' : '' ?>"
                                onclick="prefillSlot('<?= $wd['date'] ?>', '<?= $hrLabel ?>')">
                                <?php foreach ($events as $ev):
                                    $catClass = 'cat-' . ($ev['category'] ?? 'personal');
                                    $doneClass = ($ev['activity_status'] ?? 'pending') === 'done' ? 'is-done' : '';
                                    $clickJs = ($ev['type'] === 'reminder')
                                        ? "event.stopPropagation(); openModalIfExists('previewModal{$ev['id']}')"
                                        : "event.stopPropagation(); switchPanelTab('routines'); openModalIfExists('editRoutineModal{$ev['id']}')";
                                ?>
                                    <button type="button"
                                            class="cal-event-pill <?= $catClass ?> <?= $doneClass ?>"
                                            onclick="<?= $clickJs ?>"
                                            title="<?= htmlspecialchars($ev['title']) ?> (<?= $ev['time'] ?> WIB)">
                                        <span class="cal-event-title"><?= htmlspecialchars($ev['title']) ?></span>
                                        <span class="cal-event-time"><?= htmlspecialchars($ev['time']) ?> WIB<?= $ev['schedule_mode'] === 'routine' ? ' &middot; Rutin' : '' ?></span>
                                    </button>
                                <?php endforeach; ?>
                            </td>
                        <?php endforeach; ?>
                    </tr>
                <?php endfor; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Bottom 2-Column Row: Buat Jadwal Baru (Left) & Timeline/Rutinitas (Right) -->
<div class="row g-4">
    <!-- Left Column: Buat Jadwal Baru -->
    <div class="col-lg-5 col-xl-4">
        <div class="oripio-card h-100">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <div class="d-flex align-items-center gap-2">
                    <i class="fa-solid fa-plus fs-5"></i>
                    <h6 class="fw-extrabold mb-0" style="color: var(--text-heading);">Buat Jadwal Baru</h6>
                </div>
            </div>

            <div class="schedule-segment mb-3" role="tablist">
                <button type="button" class="schedule-segment-btn active" id="btnModeFlexible" onclick="switchCreatorMode('flexible')">
                    Fleksibel / Request
                </button>
                <button type="button" class="schedule-segment-btn" id="btnModeRoutine" onclick="switchCreatorMode('routine')">
                    Rutinitas Harian
                </button>
            </div>

            <!-- Form 1: Jadwal Fleksibel -->
            <form method="POST" action="" id="formFlexible">
                <input type="hidden" name="action" value="create_reminder">

                <div class="mb-3">
                    <label class="form-label small fw-bold text-muted">User WhatsApp Penerima</label>
                    <select name="user_id" class="form-select rounded-pill px-3 py-2 small" required>
                        <option value="">-- Pilih Kontak User --</option>
                        <?php foreach ($usersList as $u): ?>
                            <option value="<?= $u['id'] ?>"><?= htmlspecialchars($u['name'] ?: $u['phone_number']) ?> (+<?= htmlspecialchars($u['phone_number']) ?>)</option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="row g-2 mb-3">
                    <div class="col-6">
                        <label class="form-label small fw-bold text-muted">Sifat Jadwal</label>
                        <select name="schedule_mode" id="flexModeSelect" class="form-select rounded-pill px-3 py-2 small" onchange="toggleFlexTimeRequired()">
                            <option value="fixed">Jam Pasti (Fixed)</option>
                            <option value="floating">To-Do Fleksibel</option>
                        </select>
                    </div>
                    <div class="col-6">
                        <label class="form-label small fw-bold text-muted">Kategori</label>
                        <select name="category" class="form-select rounded-pill px-3 py-2 small">
                            <option value="personal">Pribadi</option>
                            <option value="work">Kerja</option>
                            <option value="health">Kesehatan</option>
                            <option value="other">Lainnya</option>
                        </select>
                    </div>
                </div>

                <div class="mb-3">
                    <label class="form-label small fw-bold text-muted">Pesan Agenda / Aktivitas</label>
                    <textarea name="task" id="flexTaskInput" class="form-control rounded-4 p-3 small" rows="2" placeholder="Contoh: Rapat evaluasi bulanan jam 14:00..." required></textarea>
                </div>

                <div class="mb-4">
                    <label class="form-label small fw-bold text-muted" id="flexDueLabel">Tanggal & Jam Pengiriman (WIB)</label>
                    <input type="datetime-local" name="due_time" id="flexDueInput" class="form-control rounded-pill px-3 py-2 small font-monospace" value="<?= date('Y-m-d\TH:i', strtotime('+1 hour')) ?>" required>
                </div>

                <button type="submit" class="pill-action-dark w-100 justify-content-center py-2" style="font-size: 0.9rem;">
                    <i class="fa-solid fa-calendar-check small"></i> Simpan Jadwal Fleksibel
                </button>
            </form>

            <!-- Form 2: Rutinitas Harian -->
            <form method="POST" action="" id="formRoutine" style="display: none;">
                <input type="hidden" name="action" value="create_routine">

                <div class="mb-3">
                    <label class="form-label small fw-bold text-muted">User WhatsApp Penerima</label>
                    <select name="user_id" class="form-select rounded-pill px-3 py-2 small" required>
                        <option value="">-- Pilih Kontak User --</option>
                        <?php foreach ($usersList as $u): ?>
                            <option value="<?= $u['id'] ?>"><?= htmlspecialchars($u['name'] ?: $u['phone_number']) ?> (+<?= htmlspecialchars($u['phone_number']) ?>)</option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="mb-3">
                    <label class="form-label small fw-bold text-muted">Nama Rutinitas</label>
                    <input type="text" name="title" class="form-control rounded-pill px-3 py-2 small" placeholder="Contoh: Olahraga pagi / Review target harian" required>
                </div>

                <div class="row g-2 mb-3">
                    <div class="col-6">
                        <label class="form-label small fw-bold text-muted">Jam Trigger (WIB)</label>
                        <input type="time" name="trigger_time" id="routineTimeInput" class="form-control rounded-pill px-3 py-2 small font-monospace" value="07:00" required>
                    </div>
                    <div class="col-6">
                        <label class="form-label small fw-bold text-muted">Kategori</label>
                        <select name="category" class="form-select rounded-pill px-3 py-2 small">
                            <option value="health">Kesehatan</option>
                            <option value="work">Kerja</option>
                            <option value="personal">Pribadi</option>
                            <option value="other">Lainnya</option>
                        </select>
                    </div>
                </div>

                <div class="mb-3">
                    <label class="form-label small fw-bold text-muted">Pola Pengulangan</label>
                    <select name="schedule_type" id="routineScheduleType" class="form-select rounded-pill px-3 py-2 small" onchange="toggleCustomDays()">
                        <option value="daily">Setiap Hari (Senin - Minggu)</option>
                        <option value="weekdays">Hari Kerja (Senin - Jumat)</option>
                        <option value="weekends">Akhir Pekan (Sabtu - Minggu)</option>
                        <option value="custom">Pilih Hari Tertentu</option>
                    </select>
                </div>

                <div class="mb-4" id="customDaysWrap" style="display: none;">
                    <label class="form-label small fw-bold text-muted d-block">Pilih Hari Aktif</label>
                    <div class="d-flex flex-wrap gap-1">
                        <?php
                        $dayOpts = [1 => 'Sn', 2 => 'Sl', 3 => 'Rb', 4 => 'Km', 5 => 'Jm', 6 => 'Sb', 7 => 'Mg'];
                        foreach ($dayOpts as $num => $lbl):
                        ?>
                            <div>
                                <input type="checkbox" class="d-none day-check-input" id="cday<?= $num ?>" name="days[]" value="<?= $num ?>" checked>
                                <label class="day-pill-check" for="cday<?= $num ?>"><?= $lbl ?></label>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <button type="submit" class="pill-action-dark w-100 justify-content-center py-2" style="font-size: 0.9rem;">
                    <i class="fa-solid fa-repeat small"></i> Aktifkan Rutinitas Harian
                </button>
            </form>
        </div>
    </div>

    <!-- Right Column: Timeline & Agenda + Master Rutinitas -->
    <div class="col-lg-7 col-xl-8">
        <div class="oripio-card h-100" id="agendaPanel">
            <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-3">
                <div class="d-flex align-items-center gap-2 flex-wrap">
                    <button type="button" class="nav-tab-clean <?= $activeTab === 'agenda' ? 'active' : '' ?>" id="tabBtnAgenda" onclick="switchPanelTab('agenda')">
                        Timeline & Agenda <?= $selectedDate !== '' ? '(' . date('d M', strtotime($selectedDate)) . ')' : '' ?>
                    </button>
                    <button type="button" class="nav-tab-clean <?= $activeTab === 'routines' ? 'active' : '' ?>" id="tabBtnRoutines" onclick="switchPanelTab('routines')">
                        Master Rutinitas (<?= count($allRoutines) ?>)
                    </button>
                </div>

                <div class="d-flex align-items-center gap-2 flex-wrap" id="agendaFilters">
                    <?php
                    $modes = ['all' => 'Semua', 'routine' => 'Rutinitas', 'fixed' => 'Request', 'floating' => 'To-Do'];
                    foreach ($modes as $mKey => $mLabel):
                        $isActiveMode = ($modeFilter === $mKey);
                    ?>
                        <a href="?week=<?= urlencode($weekAnchor) ?>&date=<?= urlencode($selectedDate) ?>&mode=<?= $mKey ?>#agendaPanel"
                           class="btn btn-sm rounded-pill px-3 fw-semibold <?= $isActiveMode ? 'btn-primary' : 'btn-light border text-muted' ?>"
                           style="font-size: 0.76rem;">
                            <?= $mLabel ?>
                        </a>
                    <?php endforeach; ?>
                </div>
            </div>

    <!-- Tab 1: Agenda & Activity Table -->
    <div id="panelAgenda" style="<?= $activeTab === 'agenda' ? '' : 'display:none;' ?>">
        <div class="table-responsive">
            <table class="oripio-table align-middle">
                <thead>
                    <tr>
                        <th>KODE</th>
                        <th>PENERIMA</th>
                        <th>AGENDA & TIPE</th>
                        <th>JADWAL KIRIM</th>
                        <th>PROGRES AKTIVITAS</th>
                        <th class="text-end">AKSI CEPAT</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($filteredReminders)): ?>
                        <tr>
                            <td colspan="6" class="text-center py-4 text-muted">Belum ada agenda yang cocok dengan filter ini.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($filteredReminders as $rem):
                            $mode = $rem['schedule_mode'] ?? 'fixed';
                            $cat = $rem['category'] ?? 'personal';
                            $actStatus = $rem['activity_status'] ?? 'pending';
                        ?>
                            <tr>
                                <td>
                                    <span class="font-monospace fw-semibold text-secondary">#<?= (int) $rem['id'] ?></span>
                                </td>
                                <td>
                                    <span class="fw-bold text-dark d-block"><?= htmlspecialchars($rem['user_name'] ?: $rem['phone_number']) ?></span>
                                    <small class="text-muted font-monospace">+<?= htmlspecialchars($rem['phone_number']) ?></small>
                                </td>
                                <td>
                                    <div class="fw-semibold text-dark <?= $actStatus === 'done' ? 'text-decoration-line-through text-muted' : '' ?>">
                                        <?= htmlspecialchars($rem['task']) ?>
                                    </div>
                                    <div class="d-flex align-items-center gap-1 mt-1 flex-wrap">
                                        <span class="badge rounded-pill border text-dark fw-semibold" style="background: <?= $mode === 'routine' ? '#ECFDF5; border-color:#A7F3D0 !important; color:#065F46 !important;' : '#EFF6FF; border-color:#BFDBFE !important; color:#1E40AF !important;' ?> font-size: 0.68rem;">
                                            <?= getModeLabel($mode) ?>
                                        </span>
                                        <span class="badge rounded-pill bg-light text-secondary border fw-normal" style="font-size: 0.68rem;">
                                            <?= getCategoryLabel($cat) ?>
                                        </span>
                                    </div>
                                </td>
                                <td>
                                    <span class="badge rounded-pill bg-light text-secondary border px-2 py-1" style="font-size: 0.74rem;">
                                        <i class="fa-regular fa-clock me-1"></i> <?= date('d M Y, H:i', strtotime($rem['due_time'])) ?>
                                    </span>
                                    <div class="mt-1" style="font-size: 0.7rem;">
                                        <?php if ($rem['status'] === 'sent'): ?>
                                            <span class="text-success fw-semibold">WA Terkirim</span>
                                        <?php elseif ($rem['status'] === 'cancelled'): ?>
                                            <span class="text-muted">Dibatalkan</span>
                                        <?php elseif (strtotime($rem['due_time']) <= time()): ?>
                                            <span class="text-danger fw-semibold">Jatuh Tempo</span>
                                        <?php else: ?>
                                            <span class="text-primary fw-semibold">Terjadwal</span>
                                        <?php endif; ?>
                                    </div>
                                </td>
                                <td>
                                    <?php if ($actStatus === 'done'): ?>
                                        <span class="badge-success-pill"><i class="fa-solid fa-check"></i> Selesai</span>
                                    <?php elseif ($actStatus === 'snoozed'): ?>
                                        <span class="badge rounded-pill fw-bold" style="background:#FEF3C7; color:#B45309; font-size:0.74rem;">Ditunda</span>
                                    <?php elseif ($actStatus === 'skipped'): ?>
                                        <span class="badge rounded-pill bg-light text-muted border fw-semibold" style="font-size:0.74rem;">Dilewati</span>
                                    <?php else: ?>
                                        <span class="badge rounded-pill fw-bold" style="background:#EFF6FF; color:#2563EB; font-size:0.74rem;">Pending</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end">
                                    <div class="d-inline-flex align-items-center gap-1">
                                        <?php if ($actStatus !== 'done' && $rem['status'] !== 'cancelled'): ?>
                                            <form method="POST" action="" class="d-inline">
                                                <input type="hidden" name="action" value="mark_activity">
                                                <input type="hidden" name="reminder_id" value="<?= (int) $rem['id'] ?>">
                                                <input type="hidden" name="user_id" value="<?= (int) $rem['user_id'] ?>">
                                                <input type="hidden" name="activity_action" value="done">
                                                <button type="submit" class="quick-act-btn" title="Tandai Selesai">
                                                    <i class="fa-solid fa-check"></i> Selesai
                                                </button>
                                            </form>
                                            <form method="POST" action="" class="d-inline">
                                                <input type="hidden" name="action" value="mark_activity">
                                                <input type="hidden" name="reminder_id" value="<?= (int) $rem['id'] ?>">
                                                <input type="hidden" name="user_id" value="<?= (int) $rem['user_id'] ?>">
                                                <input type="hidden" name="activity_action" value="snooze_30">
                                                <button type="submit" class="quick-act-btn" title="Tunda 30 menit">
                                                    +30m
                                                </button>
                                            </form>
                                        <?php endif; ?>

                                        <div class="dropdown d-inline-block">
                                            <button class="btn btn-sm btn-light border-0 rounded-circle" type="button" data-bs-toggle="dropdown" aria-expanded="false" style="width: 30px; height: 30px;">
                                                <i class="fa-solid fa-ellipsis-vertical text-muted"></i>
                                            </button>
                                            <ul class="dropdown-menu dropdown-menu-end shadow-sm border border-light-subtle rounded-3 p-2" style="font-size: 0.84rem;">
                                                <li>
                                                    <button type="button" class="dropdown-item rounded-2 py-2 d-flex align-items-center gap-2" data-bs-toggle="modal" data-bs-target="#previewModal<?= $rem['id'] ?>">
                                                        <i class="fa-solid fa-eye"></i> <span>Preview Pesan WA</span>
                                                    </button>
                                                </li>
                                                <li>
                                                    <button type="button" class="dropdown-item rounded-2 py-2 d-flex align-items-center gap-2" data-bs-toggle="modal" data-bs-target="#editModal<?= $rem['id'] ?>">
                                                        <i class="fa-solid fa-pen-to-square"></i> <span>Edit Agenda</span>
                                                    </button>
                                                </li>
                                                <li>
                                                    <form method="POST" action="">
                                                        <input type="hidden" name="action" value="mark_activity">
                                                        <input type="hidden" name="reminder_id" value="<?= (int) $rem['id'] ?>">
                                                        <input type="hidden" name="user_id" value="<?= (int) $rem['user_id'] ?>">
                                                        <input type="hidden" name="activity_action" value="snooze_tomorrow">
                                                        <input type="hidden" name="current_due_time" value="<?= htmlspecialchars($rem['due_time']) ?>">
                                                        <button type="submit" class="dropdown-item rounded-2 py-2 d-flex align-items-center gap-2">
                                                            <i class="fa-solid fa-forward-step"></i> <span>Geser ke Besok</span>
                                                        </button>
                                                    </form>
                                                </li>
                                                <li><hr class="dropdown-divider my-1"></li>
                                                <li>
                                                    <form method="POST" action="" onsubmit="return confirm('Hapus agenda #<?= $rem['id'] ?> ini?');">
                                                        <input type="hidden" name="action" value="delete_reminder">
                                                        <input type="hidden" name="reminder_id" value="<?= (int) $rem['id'] ?>">
                                                        <input type="hidden" name="user_id" value="<?= (int) $rem['user_id'] ?>">
                                                        <button type="submit" class="dropdown-item rounded-2 py-2 text-danger fw-semibold d-flex align-items-center gap-2">
                                                            <i class="fa-solid fa-trash-can"></i> <span>Hapus</span>
                                                        </button>
                                                    </form>
                                                </li>
                                            </ul>
                                        </div>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Tab 2: Master Routines Table -->
    <div id="panelRoutines" style="<?= $activeTab === 'routines' ? '' : 'display:none;' ?>">
        <div class="table-responsive">
            <table class="oripio-table align-middle">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>PEMILIK</th>
                        <th>RUTINITAS & KATEGORI</th>
                        <th>JAM TRIGGER</th>
                        <th>POLA HARI</th>
                        <th>STATUS</th>
                        <th class="text-end">AKSI</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($allRoutines)): ?>
                        <tr>
                            <td colspan="7" class="text-center py-4 text-muted">Belum ada rutinitas harian. Buat lewat tab "Rutinitas Harian" di kanan atas atau chat langsung ke Reta.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($allRoutines as $rt): ?>
                            <tr>
                                <td><span class="font-monospace fw-semibold text-secondary">#R<?= (int) $rt['id'] ?></span></td>
                                <td>
                                    <span class="fw-bold text-dark d-block"><?= htmlspecialchars($rt['user_name'] ?: $rt['phone_number']) ?></span>
                                    <small class="text-muted font-monospace">+<?= htmlspecialchars($rt['phone_number']) ?></small>
                                </td>
                                <td>
                                    <span class="fw-semibold text-dark d-block"><?= htmlspecialchars($rt['title']) ?></span>
                                    <span class="badge rounded-pill bg-light text-secondary border fw-normal mt-1" style="font-size: 0.68rem;">
                                        <?= getCategoryLabel($rt['category'] ?? 'personal') ?>
                                    </span>
                                </td>
                                <td>
                                    <span class="badge rounded-pill bg-light text-dark border px-2 py-1 font-monospace" style="font-size: 0.78rem;">
                                        <?= substr((string) $rt['trigger_time'], 0, 5) ?> WIB
                                    </span>
                                </td>
                                <td>
                                    <span class="small fw-semibold text-secondary">
                                        <?= htmlspecialchars(RoutineRepository::formatDaysLabel($rt['schedule_type'], $rt['days_of_week'])) ?>
                                    </span>
                                </td>
                                <td>
                                    <form method="POST" action="" class="d-inline">
                                        <input type="hidden" name="action" value="toggle_routine">
                                        <input type="hidden" name="routine_id" value="<?= (int) $rt['id'] ?>">
                                        <input type="hidden" name="user_id" value="<?= (int) $rt['user_id'] ?>">
                                        <input type="hidden" name="target_state" value="<?= !empty($rt['is_active']) ? '0' : '1' ?>">
                                        <button type="submit" class="btn btn-sm rounded-pill px-3 fw-bold border"
                                                style="font-size: 0.74rem; <?= !empty($rt['is_active']) ? 'background:#ECFDF5; color:#059669; border-color:#A7F3D0;' : 'background:#F3F4F6; color:#6B7280; border-color:#E5E7EB;' ?>">
                                            <?= !empty($rt['is_active']) ? 'Aktif' : 'Dijeda' ?>
                                        </button>
                                    </form>
                                </td>
                                <td class="text-end">
                                    <div class="d-inline-flex align-items-center gap-1">
                                        <button type="button" class="quick-act-btn" data-bs-toggle="modal" data-bs-target="#editRoutineModal<?= $rt['id'] ?>">
                                            Edit
                                        </button>
                                        <form method="POST" action="" class="d-inline" onsubmit="return confirm('Hapus rutinitas #R<?= $rt['id'] ?>?');">
                                            <input type="hidden" name="action" value="delete_routine">
                                            <input type="hidden" name="routine_id" value="<?= (int) $rt['id'] ?>">
                                            <input type="hidden" name="user_id" value="<?= (int) $rt['user_id'] ?>">
                                            <button type="submit" class="quick-act-btn text-danger">Hapus</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
    </div>
</div>

<!-- Modal Dialogs for Reminders -->
<?php foreach ($filteredReminders as $rem): ?>
    <div class="modal fade" id="previewModal<?= $rem['id'] ?>" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-0 rounded-4 shadow">
                <div class="modal-header border-bottom-0 pb-0">
                    <h6 class="modal-title fw-bold text-dark">
                        <i class="fa-solid fa-eye me-2"></i> Preview Pesan WhatsApp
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
                            <span class="text-muted d-block">Jadwal & Tipe:</span>
                            <strong class="font-monospace text-primary"><?= date('d M Y, H:i', strtotime($rem['due_time'])) ?> WIB</strong>
                            <span class="text-muted"> &middot; <?= getModeLabel($rem['schedule_mode'] ?? 'fixed') ?></span>
                        </div>
                    </div>

                    <div class="p-3 rounded-4" style="background: #EFEAE2;">
                        <div class="bg-white p-3 rounded-3 shadow-sm border ms-auto" style="max-width: 90%; border-left: 4px solid #2563EB !important;">
                            <div class="fw-bold mb-1 small text-primary">
                                <i class="fa-brands fa-whatsapp me-1"></i> Reta Asisten Jadwal
                            </div>
                            <div class="small text-dark mb-2">
                                eh <?= htmlspecialchars($rem['user_name'] ?: 'kamu') ?>, udah waktunya <?= htmlspecialchars($rem['task']) ?> nih, jangan sampe kelewat ya (nanti kabarin kalo udah beres)
                            </div>
                            <div class="text-end text-muted font-monospace" style="font-size: 0.68rem;">
                                <?= date('H:i', strtotime($rem['due_time'])) ?> <i class="fa-solid fa-check"></i>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer border-top-0 pt-0">
                    <?php if ($rem['status'] === 'scheduled'): ?>
                        <form method="POST" action="" class="me-auto">
                            <input type="hidden" name="action" value="send_instant">
                            <input type="hidden" name="reminder_id" value="<?= (int) $rem['id'] ?>">
                            <input type="hidden" name="user_id" value="<?= (int) $rem['user_id'] ?>">
                            <input type="hidden" name="phone_number" value="<?= htmlspecialchars($rem['phone_number']) ?>">
                            <input type="hidden" name="task" value="<?= htmlspecialchars($rem['task']) ?>">
                            <input type="hidden" name="schedule_mode" value="<?= htmlspecialchars($rem['schedule_mode'] ?? 'fixed') ?>">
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

    <div class="modal fade" id="editModal<?= $rem['id'] ?>" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-0 rounded-4 shadow">
                <form method="POST" action="">
                    <input type="hidden" name="action" value="edit_reminder">
                    <input type="hidden" name="reminder_id" value="<?= (int) $rem['id'] ?>">
                    <div class="modal-header border-bottom-0 pb-0">
                        <h6 class="modal-title fw-bold text-dark">
                            <i class="fa-solid fa-pen-to-square me-2"></i> Edit Agenda #<?= (int) $rem['id'] ?>
                        </h6>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body p-4">
                        <div class="mb-3">
                            <label class="form-label small fw-bold text-muted">Penerima WhatsApp</label>
                            <select name="user_id" class="form-select rounded-pill px-3 py-2 small" required>
                                <?php foreach ($usersList as $u): ?>
                                    <option value="<?= $u['id'] ?>" <?= ($u['id'] == ($rem['user_id'] ?? 0)) ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($u['name'] ?: $u['phone_number']) ?> (+<?= htmlspecialchars($u['phone_number']) ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="mb-3">
                            <label class="form-label small fw-bold text-muted">Pesan Agenda</label>
                            <textarea name="task" class="form-control rounded-4 p-3 small" rows="2" required><?= htmlspecialchars($rem['task']) ?></textarea>
                        </div>

                        <div class="row g-2 mb-3">
                            <div class="col-6">
                                <label class="form-label small fw-bold text-muted">Tipe</label>
                                <select name="schedule_mode" class="form-select rounded-pill px-3 py-2 small">
                                    <option value="fixed" <?= ($rem['schedule_mode'] ?? 'fixed') === 'fixed' ? 'selected' : '' ?>>Request (Fixed)</option>
                                    <option value="floating" <?= ($rem['schedule_mode'] ?? '') === 'floating' ? 'selected' : '' ?>>To-Do Fleksibel</option>
                                    <option value="routine" <?= ($rem['schedule_mode'] ?? '') === 'routine' ? 'selected' : '' ?>>Rutinitas</option>
                                </select>
                            </div>
                            <div class="col-6">
                                <label class="form-label small fw-bold text-muted">Kategori</label>
                                <select name="category" class="form-select rounded-pill px-3 py-2 small">
                                    <option value="personal" <?= ($rem['category'] ?? 'personal') === 'personal' ? 'selected' : '' ?>>Pribadi</option>
                                    <option value="work" <?= ($rem['category'] ?? '') === 'work' ? 'selected' : '' ?>>Kerja</option>
                                    <option value="health" <?= ($rem['category'] ?? '') === 'health' ? 'selected' : '' ?>>Kesehatan</option>
                                    <option value="other" <?= ($rem['category'] ?? '') === 'other' ? 'selected' : '' ?>>Lainnya</option>
                                </select>
                            </div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label small fw-bold text-muted">Tanggal & Jam Jatuh Tempo (WIB)</label>
                            <input type="datetime-local" name="due_time" class="form-control rounded-pill px-3 py-2 small font-monospace" value="<?= date('Y-m-d\TH:i', strtotime($rem['due_time'])) ?>" required>
                        </div>

                        <div class="row g-2">
                            <div class="col-6">
                                <label class="form-label small fw-bold text-muted">Status Kirim WA</label>
                                <select name="status" class="form-select rounded-pill px-3 py-2 small">
                                    <option value="scheduled" <?= $rem['status'] === 'scheduled' ? 'selected' : '' ?>>Terjadwal</option>
                                    <option value="sent" <?= $rem['status'] === 'sent' ? 'selected' : '' ?>>Terkirim</option>
                                    <option value="cancelled" <?= $rem['status'] === 'cancelled' ? 'selected' : '' ?>>Dibatalkan</option>
                                </select>
                            </div>
                            <div class="col-6">
                                <label class="form-label small fw-bold text-muted">Progres Aktivitas</label>
                                <select name="activity_status" class="form-select rounded-pill px-3 py-2 small">
                                    <option value="pending" <?= ($rem['activity_status'] ?? 'pending') === 'pending' ? 'selected' : '' ?>>Pending</option>
                                    <option value="done" <?= ($rem['activity_status'] ?? '') === 'done' ? 'selected' : '' ?>>Selesai</option>
                                    <option value="snoozed" <?= ($rem['activity_status'] ?? '') === 'snoozed' ? 'selected' : '' ?>>Ditunda</option>
                                    <option value="skipped" <?= ($rem['activity_status'] ?? '') === 'skipped' ? 'selected' : '' ?>>Dilewati</option>
                                </select>
                            </div>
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

<!-- Modal Dialogs for Routines -->
<?php foreach ($allRoutines as $rt):
    $rtDays = array_map('trim', explode(',', (string) $rt['days_of_week']));
?>
    <div class="modal fade" id="editRoutineModal<?= $rt['id'] ?>" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-0 rounded-4 shadow">
                <form method="POST" action="">
                    <input type="hidden" name="action" value="edit_routine">
                    <input type="hidden" name="routine_id" value="<?= (int) $rt['id'] ?>">
                    <input type="hidden" name="user_id" value="<?= (int) $rt['user_id'] ?>">
                    <div class="modal-header border-bottom-0 pb-0">
                        <h6 class="modal-title fw-bold text-dark">Edit Rutinitas #R<?= (int) $rt['id'] ?></h6>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body p-4">
                        <div class="mb-3">
                            <label class="form-label small fw-bold text-muted">Nama Rutinitas</label>
                            <input type="text" name="title" class="form-control rounded-pill px-3 py-2 small" value="<?= htmlspecialchars($rt['title']) ?>" required>
                        </div>
                        <div class="row g-2 mb-3">
                            <div class="col-6">
                                <label class="form-label small fw-bold text-muted">Jam Trigger (WIB)</label>
                                <input type="time" name="trigger_time" class="form-control rounded-pill px-3 py-2 small font-monospace" value="<?= substr((string) $rt['trigger_time'], 0, 5) ?>" required>
                            </div>
                            <div class="col-6">
                                <label class="form-label small fw-bold text-muted">Kategori</label>
                                <select name="category" class="form-select rounded-pill px-3 py-2 small">
                                    <option value="health" <?= $rt['category'] === 'health' ? 'selected' : '' ?>>Kesehatan</option>
                                    <option value="work" <?= $rt['category'] === 'work' ? 'selected' : '' ?>>Kerja</option>
                                    <option value="personal" <?= $rt['category'] === 'personal' ? 'selected' : '' ?>>Pribadi</option>
                                    <option value="other" <?= $rt['category'] === 'other' ? 'selected' : '' ?>>Lainnya</option>
                                </select>
                            </div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label small fw-bold text-muted">Pola Hari</label>
                            <select name="schedule_type" class="form-select rounded-pill px-3 py-2 small">
                                <option value="daily" <?= $rt['schedule_type'] === 'daily' ? 'selected' : '' ?>>Setiap Hari</option>
                                <option value="weekdays" <?= $rt['schedule_type'] === 'weekdays' ? 'selected' : '' ?>>Senin - Jumat</option>
                                <option value="weekends" <?= $rt['schedule_type'] === 'weekends' ? 'selected' : '' ?>>Sabtu - Minggu</option>
                                <option value="custom" <?= $rt['schedule_type'] === 'custom' ? 'selected' : '' ?>>Custom</option>
                            </select>
                        </div>
                        <div class="mb-2">
                            <label class="form-label small fw-bold text-muted d-block">Hari (Jika Custom)</label>
                            <div class="d-flex flex-wrap gap-1">
                                <?php
                                $dayOpts = [1 => 'Sn', 2 => 'Sl', 3 => 'Rb', 4 => 'Km', 5 => 'Jm', 6 => 'Sb', 7 => 'Mg'];
                                foreach ($dayOpts as $num => $lbl):
                                ?>
                                    <div>
                                        <input type="checkbox" class="d-none day-check-input" id="erday<?= $rt['id'] ?>_<?= $num ?>" name="days[]" value="<?= $num ?>" <?= in_array((string) $num, $rtDays, true) ? 'checked' : '' ?>>
                                        <label class="day-pill-check" for="erday<?= $rt['id'] ?>_<?= $num ?>"><?= $lbl ?></label>
                                    </div>
                                <?php endforeach; ?>
                            </div>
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

<script>
function switchCreatorMode(mode) {
    const formFlex = document.getElementById('formFlexible');
    const formRoutine = document.getElementById('formRoutine');
    const btnFlex = document.getElementById('btnModeFlexible');
    const btnRoutine = document.getElementById('btnModeRoutine');

    if (mode === 'routine') {
        formFlex.style.display = 'none';
        formRoutine.style.display = 'block';
        btnFlex.classList.remove('active');
        btnRoutine.classList.add('active');
    } else {
        formFlex.style.display = 'block';
        formRoutine.style.display = 'none';
        btnRoutine.classList.remove('active');
        btnFlex.classList.add('active');
    }
}

function toggleCustomDays() {
    const type = document.getElementById('routineScheduleType').value;
    document.getElementById('customDaysWrap').style.display = (type === 'custom') ? 'block' : 'none';
}

function toggleFlexTimeRequired() {
    const mode = document.getElementById('flexModeSelect').value;
    const dueInput = document.getElementById('flexDueInput');
    const dueLabel = document.getElementById('flexDueLabel');
    if (mode === 'floating') {
        dueInput.required = false;
        dueLabel.textContent = 'Target Perkiraan Waktu (Opsional)';
    } else {
        dueInput.required = true;
        dueLabel.textContent = 'Tanggal & Jam Pengiriman (WIB)';
    }
}

function switchPanelTab(tab) {
    const panelAgenda = document.getElementById('panelAgenda');
    const panelRoutines = document.getElementById('panelRoutines');
    const btnAgenda = document.getElementById('tabBtnAgenda');
    const btnRoutines = document.getElementById('tabBtnRoutines');
    const filters = document.getElementById('agendaFilters');

    if (tab === 'routines') {
        panelAgenda.style.display = 'none';
        panelRoutines.style.display = 'block';
        filters.style.display = 'none';
        btnAgenda.classList.remove('active');
        btnRoutines.classList.add('active');
    } else {
        panelAgenda.style.display = 'block';
        panelRoutines.style.display = 'none';
        filters.style.display = 'flex';
        btnRoutines.classList.remove('active');
        btnAgenda.classList.add('active');
    }
}

function prefillSlot(dateYmd, hourLabel) {
    const dueInput = document.getElementById('flexDueInput');
    const routineTime = document.getElementById('routineTimeInput');
    if (dueInput) {
        dueInput.value = dateYmd + 'T' + hourLabel;
    }
    if (routineTime) {
        routineTime.value = hourLabel;
    }
    const taskInput = document.getElementById('flexTaskInput');
    if (taskInput) {
        taskInput.focus();
    }
}

function openModalIfExists(modalId) {
    const el = document.getElementById(modalId);
    if (el && window.bootstrap) {
        const instance = bootstrap.Modal.getOrCreateInstance(el);
        instance.show();
    }
}
</script>

<?php require_once __DIR__ . '/footer.php'; ?>
