<?php

require_once __DIR__ . '/../vendor/autoload.php';

date_default_timezone_set('Asia/Jakarta');

$dbConfig = require __DIR__ . '/../config/database.php';
$db = new ROBSCORS\Memory\DatabaseConnection($dbConfig);
$mm = new ROBSCORS\Memory\MemoryManager($db);

$testPhone = '628999888777';
$uid = $mm->getUserRepository()->getOrCreateUser($testPhone, 'Test Scheduler');
$router = $mm->getToolRouter();

foreach (['create_reminder', 'list_reminders', 'update_reminder', 'manage_routine', 'get_schedule_overview'] as $tName) {
    $router->getTool($tName)->setCurrentPhoneNumber($testPhone);
}

$assertTrue = static function (bool $cond, string $msg): void {
    if (!$cond) {
        fwrite(STDERR, "ASSERTION FAILED: {$msg}\n");
        exit(1);
    }
};

// 1. Create routine via tool (2 hours ahead so it syncs today)
$futureHour = date('H:i', strtotime('+2 hours'));
$r1 = $router->validateAndExecute('manage_routine', [
    'operation' => 'create',
    'title' => 'Minum Air & Stretching',
    'trigger_time' => $futureHour,
    'schedule_type' => 'daily',
    'category' => 'health',
]);
$assertTrue(!empty($r1['success']), 'create routine failed: ' . ($r1['error'] ?? ''));
$routineId = (int) $r1['result']['routine_id'];

// 2. Create fixed reminder overlapping the routine (+10 mins from routine) -> should flag conflict
$overlapTime = date('Y-m-d H:i:s', strtotime('+2 hours 10 minutes'));
$rem1 = $router->validateAndExecute('create_reminder', [
    'task' => 'Call Klien Penting',
    'due_time' => $overlapTime,
    'schedule_mode' => 'fixed',
    'category' => 'work',
]);
$assertTrue(!empty($rem1['success']), 'create fixed reminder failed: ' . ($rem1['error'] ?? ''));
$assertTrue(!empty($rem1['result']['has_conflict']), 'conflict detection should return true');
$remId1 = (int) $rem1['result']['reminder_id'];

// 3. Create floating task without due_time
$rem2 = $router->validateAndExecute('create_reminder', [
    'task' => 'Baca dokumentasi arsitektur',
    'schedule_mode' => 'floating',
    'category' => 'personal',
]);
$assertTrue(!empty($rem2['success']), 'create floating failed: ' . ($rem2['error'] ?? ''));
$remId2 = (int) $rem2['result']['reminder_id'];

// 4. Snooze & Mark Done
$upd1 = $router->validateAndExecute('update_reminder', [
    'reminder_id' => $remId1,
    'activity_status' => 'snoozed',
    'snooze_minutes' => 45,
]);
$assertTrue(!empty($upd1['success']), 'snooze failed');

$upd2 = $router->validateAndExecute('update_reminder', [
    'reminder_id' => $remId2,
    'activity_status' => 'done',
]);
$assertTrue(!empty($upd2['success']), 'mark done failed');

// 5. Get schedule overview
$ov = $router->validateAndExecute('get_schedule_overview', ['date' => date('Y-m-d')]);
$assertTrue(!empty($ov['success']), 'overview failed');
$assertTrue(($ov['result']['total_agenda'] ?? 0) >= 3, 'overview count should be >= 3');

// 6. Pause routine
$p = $router->validateAndExecute('manage_routine', ['operation' => 'pause', 'routine_id' => $routineId]);
$assertTrue(!empty($p['success']) && $p['result']['is_active'] === false, 'pause failed');

// 7. Test ReminderEngine syncDailyRoutines idempotency
$engine = new ROBSCORS\Reminder\ReminderEngine($mm->getReminderRepository(), null, null, null, $db, $mm->getRoutineRepository());
$sync = $engine->syncDailyRoutines(date('Y-m-d'));
$assertTrue(isset($sync['generated'], $sync['skipped_past']), 'syncDailyRoutines structure invalid');

// Cleanup test user (cascades routines & reminders)
$pdo = $db->getConnection();
$pdo->prepare('DELETE FROM users WHERE id = ?')->execute([$uid]);

echo "ALL_TESTS_PASSED | overview_agenda=" . $ov['result']['total_agenda'] . " | conflict_detected=yes\n";
