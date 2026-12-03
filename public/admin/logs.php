<?php
require_once __DIR__ . '/header.php';
require_once __DIR__ . '/../../vendor/autoload.php';

use ROBSCORS\Memory\DatabaseConnection;

$dbConfig = require __DIR__ . '/../../config/database.php';
$db = new DatabaseConnection($dbConfig);
$pdo = $db->getConnection();

$logType = $_GET['type'] ?? 'messages';
$webhookLogFile = __DIR__ . '/../../logs/webhook_debug.log';
$agentLogFile = __DIR__ . '/../../logs/agent.log';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['clear_log'])) {
    if ($logType === 'webhook' && file_exists($webhookLogFile)) {
        file_put_contents($webhookLogFile, '');
    } elseif ($logType === 'agent' && file_exists($agentLogFile)) {
        file_put_contents($agentLogFile, '');
    }
    header("Location: logs.php?type=" . urlencode($logType));
    exit;
}

// Fetch DB latency logs
$dbLogs = [];
if ($logType === 'messages') {
    $stmt = $pdo->query("
        SELECT m.id, m.role, m.content, m.response_time_ms, m.created_at, u.phone_number, u.name
        FROM messages m
        JOIN conversations c ON m.conversation_id = c.id
        JOIN users u ON c.user_id = u.id
        ORDER BY m.created_at DESC
        LIMIT 50
    ");
    $dbLogs = $stmt->fetchAll(PDO::FETCH_ASSOC);
} else {
    $selectedLogFile = ($logType === 'agent') ? $agentLogFile : $webhookLogFile;
    $logContent = '';
    if (file_exists($selectedLogFile)) {
        $raw = file_get_contents($selectedLogFile);
        if (!empty($raw)) {
            if (strlen($raw) > 200000) {
                $raw = substr($raw, -200000);
                $raw = "[... Log dipotong untuk kecepatan loading ...]\n" . $raw;
            }
            $logContent = htmlspecialchars($raw);
        } else {
            $logContent = "[ Log file kosong ]";
        }
    } else {
        $logContent = "[ File log belum terbentuk ]";
    }
}
?>

<div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-3">
    <div>
        <h2 class="fw-bold mb-1"><i class="fa-solid fa-receipt text-warning me-2"></i> System Logs & Latency Debugger</h2>
        <p class="text-muted mb-0">Pantau log percakapan real-time, waktu respon AI (ms), dan traffic webhook internal.</p>
    </div>
    <div class="d-flex gap-2">
        <a href="logs.php?type=<?= urlencode($logType) ?>" class="btn btn-outline-secondary rounded-3 fw-bold">
            <i class="fa-solid fa-rotate me-1"></i> Refresh
        </a>
        <?php if ($logType !== 'messages'): ?>
            <form method="POST" action="" onsubmit="return confirm('Apakah Anda yakin ingin mengosongkan log file ini?');">
                <input type="hidden" name="clear_log" value="1">
                <button type="submit" class="btn btn-outline-danger rounded-3 fw-bold">
                    <i class="fa-solid fa-trash me-1"></i> Bersihkan Log
                </button>
            </form>
        <?php endif; ?>
    </div>
</div>

<ul class="nav nav-pills gap-2 mb-4 bg-white p-2 rounded-4 shadow-sm border" style="width: fit-content;">
    <li class="nav-item">
        <a class="nav-link rounded-3 <?= $logType === 'messages' ? 'active bg-primary' : '' ?>" href="logs.php?type=messages">
            <i class="fa-solid fa-bolt me-1"></i> Latency & Messages Log (Database)
        </a>
    </li>
    <li class="nav-item">
        <a class="nav-link rounded-3 <?= $logType === 'webhook' ? 'active bg-primary' : '' ?>" href="logs.php?type=webhook">
            <i class="fa-solid fa-network-wired me-1"></i> Webhook Traffic Log
        </a>
    </li>
    <li class="nav-item">
        <a class="nav-link rounded-3 <?= $logType === 'agent' ? 'active bg-primary' : '' ?>" href="logs.php?type=agent">
            <i class="fa-solid fa-robot me-1"></i> Agent System Log
        </a>
    </li>
</ul>

<?php if ($logType === 'messages'): ?>
    <div class="card-modern p-4">
        <h5 class="fw-bold mb-3"><i class="fa-solid fa-list-check text-primary me-2"></i> Log Respons & Waktu Tunggu 50 Pesan Terakhir</h5>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>ID</th>
                        <th>Waktu</th>
                        <th>User</th>
                        <th>Role</th>
                        <th>Pesan</th>
                        <th>Waktu Tunggu (Latency)</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($dbLogs)): ?>
                        <tr>
                            <td colspan="6" class="text-center py-4 text-muted">Belum ada catatan log pesan.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($dbLogs as $log): ?>
                            <tr>
                                <td class="fw-bold font-mono">#<?= $log['id'] ?></td>
                                <td><small class="text-muted font-mono"><?= date('d/m/Y H:i:s', strtotime($log['created_at'])) ?></small></td>
                                <td>
                                    <span class="fw-bold text-dark"><?= htmlspecialchars($log['name'] ?: $log['phone_number']) ?></span>
                                    <small class="text-muted d-block font-mono" style="font-size: 0.75rem;"><?= htmlspecialchars($log['phone_number']) ?></small>
                                </td>
                                <td>
                                    <span class="badge bg-<?= $log['role'] === 'user' ? 'secondary' : 'success' ?>">
                                        <?= strtoupper($log['role']) ?>
                                    </span>
                                </td>
                                <td class="text-truncate" style="max-width: 400px;">
                                    <?= htmlspecialchars($log['content']) ?>
                                </td>
                                <td>
                                    <?php if ($log['role'] === 'assistant' && !empty($log['response_time_ms'])): ?>
                                        <span class="badge bg-success bg-opacity-10 text-success font-mono border border-success border-opacity-25 px-2 py-1">
                                            ⚡ <?= round($log['response_time_ms'] / 1000, 2) ?>s (<?= $log['response_time_ms'] ?>ms)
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
<?php else: ?>
    <div class="card-modern overflow-hidden bg-dark text-white border-0 shadow-lg">
        <div class="card-header bg-dark border-bottom border-secondary d-flex justify-content-between align-items-center py-3">
            <small class="font-mono text-secondary">
                <i class="fa-solid fa-file-code me-1"></i> Path: <?= htmlspecialchars(realpath($selectedLogFile) ?: $selectedLogFile) ?>
            </small>
            <small class="badge bg-secondary font-mono">
                Ukuran: <?= file_exists($selectedLogFile) ? round(filesize($selectedLogFile) / 1024, 2) . ' KB' : '0 KB' ?>
            </small>
        </div>
        <div class="card-body p-4 bg-dark">
            <pre class="mb-0 font-mono text-light" style="max-height: 600px; overflow-y: auto; white-space: pre-wrap; font-size: 0.85rem; color: #a7f3d0 !important;"><?= $logContent ?></pre>
        </div>
    </div>
<?php endif; ?>

<?php require_once __DIR__ . '/footer.php'; ?>
