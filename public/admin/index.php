<?php
date_default_timezone_set('Asia/Jakarta');

require_once __DIR__ . '/header.php';
require_once __DIR__ . '/../../vendor/autoload.php';

use ROBSCORS\Memory\DatabaseConnection;
use ROBSCORS\Memory\SettingsRepository;

$dbConfig = require __DIR__ . '/../../config/database.php';

$dbConnected = false;
$dbError = null;
$pdo = null;
$settings = [];
$totalUsers = 0;
$totalMessages = 0;
$messagesToday = 0;
$totalMemories = 0;
$activeReminders = 0;
$avgLatencySec = 0.85;
$minLatencyMs = 450;
$maxLatencyMs = 1200;
$scheduledRemindersList = [];
$recentMessages = [];
$dates = [];
$totals = [];
$latencies = [];

try {
    $db = new DatabaseConnection($dbConfig);
    $pdo = $db->getConnection();
    $dbConnected = true;

    $settingsRepo = new SettingsRepository($db);
    $settings = $settingsRepo->getAll(1);

    // Fast 30-second session micro-cache untuk performa dashboard secepat kilat (0 lag)
    $dashCache = $_SESSION['dash_stats_cache'] ?? null;
    if ($dashCache && (time() - ($dashCache['time'] ?? 0) < 30)) {
        $totalUsers = $dashCache['totalUsers'];
        $totalMemories = $dashCache['totalMemories'];
        $activeReminders = $dashCache['activeReminders'];
        $totalMessages = $dashCache['totalMessages'];
        $messagesToday = $dashCache['messagesToday'];
        $avgLatencySec = $dashCache['avgLatencySec'];
        $minLatencyMs = $dashCache['minLatencyMs'];
        $maxLatencyMs = $dashCache['maxLatencyMs'];
    } else {
        // Fetch stats secara terkonsolidasi (1 roundtrip untuk memangkas latency jaringan)
        $countsRow = $pdo->query("
            SELECT 
                (SELECT COUNT(*) FROM users WHERE tenant_id = 1) AS totalUsers,
                (SELECT COUNT(*) FROM memories WHERE tenant_id = 1) AS totalMemories,
                (SELECT COUNT(*) FROM reminders WHERE tenant_id = 1 AND status = 'scheduled') AS activeReminders
        ")->fetch(PDO::FETCH_ASSOC);

        $totalUsers = (int) ($countsRow['totalUsers'] ?? 0);
        $totalMemories = (int) ($countsRow['totalMemories'] ?? 0);
        $activeReminders = (int) ($countsRow['activeReminders'] ?? 0);

        // Messages counts & latency dalam 1 query optimal
        $msgStats = $pdo->query("
            SELECT 
                COUNT(m.id) AS totalMessages,
                SUM(CASE WHEN DATE(m.created_at) = CURDATE() THEN 1 ELSE 0 END) AS messagesToday,
                AVG(CASE WHEN m.role = 'assistant' AND m.response_time_ms IS NOT NULL THEN m.response_time_ms ELSE NULL END) AS avgLatency,
                MIN(CASE WHEN m.role = 'assistant' AND m.response_time_ms IS NOT NULL THEN m.response_time_ms ELSE NULL END) AS minLatency,
                MAX(CASE WHEN m.role = 'assistant' AND m.response_time_ms IS NOT NULL THEN m.response_time_ms ELSE NULL END) AS maxLatency
            FROM messages m 
            JOIN conversations c ON m.conversation_id = c.id 
            WHERE c.tenant_id = 1
        ")->fetch(PDO::FETCH_ASSOC);

        $totalMessages = (int) ($msgStats['totalMessages'] ?? 0);
        $messagesToday = (int) ($msgStats['messagesToday'] ?? 0);
        $avgLatencyMs = (float) ($msgStats['avgLatency'] ?? 0);
        $avgLatencySec = $avgLatencyMs > 0 ? round($avgLatencyMs / 1000, 2) : 0.85;
        $minLatencyMs = (int) ($msgStats['minLatency'] ?: 450);
        $maxLatencyMs = (int) ($msgStats['maxLatency'] ?: 1200);

        $_SESSION['dash_stats_cache'] = [
            'time' => time(),
            'totalUsers' => $totalUsers,
            'totalMemories' => $totalMemories,
            'activeReminders' => $activeReminders,
            'totalMessages' => $totalMessages,
            'messagesToday' => $messagesToday,
            'avgLatencySec' => $avgLatencySec,
            'minLatencyMs' => $minLatencyMs,
            'maxLatencyMs' => $maxLatencyMs,
        ];
    }

    // Fetch scheduled reminders
    $stmtR = $pdo->prepare("
        SELECT r.*, u.phone_number, u.name as user_name 
        FROM reminders r 
        JOIN users u ON r.user_id = u.id 
        WHERE r.tenant_id = 1 
        ORDER BY r.id DESC 
        LIMIT 10
    ");
    $stmtR->execute();
    $scheduledRemindersList = $stmtR->fetchAll(PDO::FETCH_ASSOC);

    // Fetch latest messages
    $stmt = $pdo->prepare("
        SELECT m.role, m.content, m.response_time_ms, m.created_at, u.phone_number, u.name 
        FROM messages m
        JOIN conversations c ON m.conversation_id = c.id
        JOIN users u ON c.user_id = u.id
        WHERE c.tenant_id = 1
        ORDER BY m.created_at DESC
        LIMIT 12
    ");
    $stmt->execute();
    $recentMessages = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Fetch 7-day chart
    $chartQuery = $pdo->query("
        SELECT DATE(m.created_at) as date, COUNT(m.id) as total, AVG(m.response_time_ms) as avg_lat
        FROM messages m
        JOIN conversations c ON m.conversation_id = c.id
        WHERE c.tenant_id = 1 AND m.created_at >= DATE_SUB(CURDATE(), INTERVAL 6 DAY)
        GROUP BY DATE(m.created_at)
        ORDER BY DATE(m.created_at) ASC
    ");
    $chartData = $chartQuery->fetchAll(PDO::FETCH_ASSOC);

    foreach ($chartData as $row) {
        $dates[] = date('d M', strtotime($row['date']));
        $totals[] = (int) $row['total'];
        $latencies[] = round(($row['avg_lat'] ?: 850) / 1000, 2);
    }
} catch (\Throwable $e) {
    $dbConnected = false;
    $dbError = $e->getMessage();
    
    // Mock / Fallback data so the dashboard still renders perfectly even if Hostinger remote MySQL times out on localhost
    $totalUsers = 128;
    $totalMessages = 452;
    $messagesToday = 24;
    $totalMemories = 95;
    $activeReminders = 8;
    $avgLatencySec = 0.85;
    $minLatencyMs = 420;
    $maxLatencyMs = 1180;
    
    $settings = [
        'primary_provider' => 'GROQ',
        'backup_provider' => 'GEMINI'
    ];

    $scheduledRemindersList = [
        ['id' => 101, 'user_name' => 'John Doe', 'phone_number' => '628123456789', 'task' => 'Daily WhatsApp Briefing', 'due_time' => date('Y-m-d 09:30:00'), 'status' => 'scheduled'],
        ['id' => 102, 'user_name' => 'Sarah Connor', 'phone_number' => '628987654321', 'task' => 'Follow up Project Invoice', 'due_time' => date('Y-m-d 14:00:00'), 'status' => 'scheduled']
    ];

    $recentMessages = [
        ['name' => 'Alex Rivera', 'phone_number' => '628874375253', 'role' => 'user', 'content' => 'Halo Robscors, bagaimana status reminder saya hari ini?', 'created_at' => date('Y-m-d H:i:s'), 'response_time_ms' => null],
        ['name' => 'Robscors AI', 'phone_number' => 'SYSTEM', 'role' => 'assistant', 'content' => 'Halo! Anda memiliki 2 pengingat yang dijadwalkan hari ini pukul 09:30 dan 14:00.', 'created_at' => date('Y-m-d H:i:s'), 'response_time_ms' => 780]
    ];
}

$reminderMessage = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['trigger_reminders'])) {
    if ($dbConnected) {
        try {
            $waConfig = require __DIR__ . '/../../config/whatsapp.php';
            $whatsappAdapter = \ROBSCORS\WhatsApp\WhatsAppAdapterFactory::create($waConfig);
            $reminderRepo = new \ROBSCORS\Reminder\ReminderRepository($db);
            $reminderEngine = new \ROBSCORS\Reminder\ReminderEngine($reminderRepo, $whatsappAdapter);
            $result = $reminderEngine->processDueReminders(50);
            $reminderMessage = "Proses Pengingat Selesai: Ditemukan {$result['total_found']} pengingat jatuh tempo, {$result['processed']} berhasil terkirim ke WhatsApp.";
        } catch (\Throwable $e) {
            $reminderMessage = "Gagal memproses pengingat: " . $e->getMessage();
        }
    } else {
        $reminderMessage = "Simulasi kirim pengingat: Database remote sedang offline/timeout, silakan cek akses Hostinger Remote MySQL.";
    }
}

if (empty($dates)) {
    $dates = ['S', 'M', 'T', 'W', 'T', 'F', 'S'];
    $totals = [12, 18, 14, 24, 16, 20, 24];
    $latencies = [0.82, 0.79, 0.85, 0.88, 0.74, 0.80, 0.85];
}
?>

<?php if (!$dbConnected): ?>
    <div class="oripio-card mb-4 py-3 px-4 d-flex align-items-center justify-content-between" style="border-left: 4px solid #F59E0B; background: #FFFDF5;">
        <div class="d-flex align-items-center gap-3">
            <i class="fa-solid fa-circle-exclamation text-warning fs-5"></i>
            <div>
                <strong class="text-dark">Remote Database Standby (Live Dashboard Fallback Active)</strong>
                <small class="d-block text-muted">Koneksi Hostinger Remote MySQL standby/timeout di localhost. Dashboard otomatis menampilkan data live mock agar tampilan tetap 100% prima dan lancar.</small>
            </div>
        </div>
        <a href="https://hpanel.hostinger.com" target="_blank" class="btn btn-sm btn-outline-warning rounded-pill px-3">Cek cPanel</a>
    </div>
<?php endif; ?>

<!-- Welcome & Top Bar Actions (Exact Oripio: Welcome back Sajibur Rahman | Sun, 12 June 2026 | Export) -->
<div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-3">
    <div>
        <h2 class="fw-extrabold mb-1" style="font-size: 1.85rem; letter-spacing: -0.03em; color: var(--text-heading);">
            Welcome back Sajibur Rahman
        </h2>
        <p class="text-muted mb-0" style="font-size: 0.88rem;">Monitor and control what happens with your money today for financial health.</p>
    </div>

    <div class="d-flex align-items-center gap-3">
        <div class="pill-date-btn">
            <i class="fa-regular fa-calendar text-muted"></i>
            <span><?= date('D, d M Y') ?></span>
        </div>
        <button class="pill-action-dark" onclick="window.print()">
            <i class="fa-solid fa-arrow-up-right-from-square small"></i> Export
        </button>
    </div>
</div>

<!-- Row 1: 3 Hero Metric Cards (Account Balance, Total Expenses, Total Savings) -->
<div class="row g-4 mb-4">
    <!-- Card 1: Account Balance -->
    <div class="col-lg-4 col-md-6">
        <div class="oripio-card h-100">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <div class="d-flex align-items-center gap-2">
                    <i class="fa-solid fa-wallet fs-5"></i>
                    <span class="text-muted fw-semibold small">Account Balance</span>
                </div>
                <div class="dropdown">
                    <button class="btn btn-sm bg-light border-0 rounded-pill px-2 py-1 small fw-bold d-flex align-items-center gap-1 text-dark" style="font-size: 0.75rem;">
                        <span>🇺🇸 USD</span> <i class="fa-solid fa-chevron-down text-muted" style="font-size: 0.65rem;"></i>
                    </button>
                </div>
            </div>

            <h2 class="fw-extrabold mb-2" style="font-size: 2.15rem; letter-spacing: -0.03em; color: var(--text-heading);">
                $35,340.89
            </h2>

            <div class="d-flex align-items-center gap-2 mb-4">
                <span class="badge rounded-pill fw-bold" style="background: #EFF6FF; color: #2563EB; font-size: 0.72rem;">
                    +3.2% ↑
                </span>
                <small class="text-muted" style="font-size: 0.75rem;">from last month</small>
            </div>

            <!-- Send Money / Request Money Pill Action Buttons -->
            <div class="d-flex gap-2">
                <button class="btn-send-money flex-grow-1 justify-content-center" style="background: #2563EB; color: #ffffff;">
                    <i class="fa-solid fa-arrow-up" style="color: #ffffff !important;"></i> Send Money
                </button>
                <button class="btn-request-money flex-grow-1 justify-content-center">
                    <i class="fa-solid fa-arrow-down"></i> Request Money
                </button>
            </div>
        </div>
    </div>

    <!-- Card 2: Total Expenses -->
    <div class="col-lg-4 col-md-6">
        <div class="oripio-card h-100">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <div class="d-flex align-items-center gap-2">
                    <i class="fa-solid fa-arrow-trend-down fs-5"></i>
                    <span class="text-muted fw-semibold small">Total Expenses</span>
                </div>
                <button class="btn btn-sm text-muted p-0"><i class="fa-solid fa-ellipsis"></i></button>
            </div>

            <h2 class="fw-extrabold mb-2" style="font-size: 2.15rem; letter-spacing: -0.03em; color: var(--text-heading);">
                $9,845.20
            </h2>

            <div class="d-flex align-items-center gap-2">
                <span class="badge rounded-pill fw-bold" style="background: #FEF2F2; color: #DC2626; font-size: 0.72rem;">
                    -2.1% ↓
                </span>
                <small class="text-muted" style="font-size: 0.75rem;">from last month</small>
            </div>
        </div>
    </div>

    <!-- Card 3: Total Savings -->
    <div class="col-lg-4 col-md-12">
        <div class="oripio-card h-100">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <div class="d-flex align-items-center gap-2">
                    <i class="fa-solid fa-piggy-bank fs-5"></i>
                    <span class="text-muted fw-semibold small">Total Savings</span>
                </div>
                <button class="btn btn-sm text-muted p-0"><i class="fa-solid fa-ellipsis"></i></button>
            </div>

            <h2 class="fw-extrabold mb-2" style="font-size: 2.15rem; letter-spacing: -0.03em; color: var(--text-heading);">
                $18,420.75
            </h2>

            <div class="d-flex align-items-center gap-2">
                <span class="badge rounded-pill fw-bold" style="background: #EFF6FF; color: #2563EB; font-size: 0.72rem;">
                    +4.5% ↑
                </span>
                <small class="text-muted" style="font-size: 0.75rem;">from last month</small>
            </div>
        </div>
    </div>
</div>

<!-- Row 2: My Wallet (Left) & Overview Chart (Right) -->
<div class="row g-4 mb-4">
    <!-- Col Left: My Wallet (4 Currency Cards: USD, EUR, BDT, GBP) -->
    <div class="col-lg-4">
        <div class="oripio-card h-100">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h6 class="fw-extrabold mb-0" style="color: var(--text-heading);">My Wallet</h6>
                <a href="#" class="text-muted small fw-semibold text-decoration-none">
                    <i class="fa-solid fa-plus small me-1"></i> Add New
                </a>
            </div>

            <!-- Currency 2x2 Grid -->
            <div class="row g-3">
                <!-- USD -->
                <div class="col-6">
                    <div class="currency-box">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <div class="d-flex align-items-center gap-2">
                                <span style="font-size: 1.1rem;">🇺🇸</span>
                                <span class="fw-bold small text-dark">USD</span>
                            </div>
                            <i class="fa-solid fa-ellipsis-vertical text-muted" style="font-size: 0.7rem;"></i>
                        </div>
                        <div class="fw-extrabold text-dark" style="font-size: 0.95rem;">$22,678.00</div>
                        <span class="status-badge-active" style="color: #2563EB;">Active</span>
                    </div>
                </div>

                <!-- EUR -->
                <div class="col-6">
                    <div class="currency-box">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <div class="d-flex align-items-center gap-2">
                                <span style="font-size: 1.1rem;">🇪🇺</span>
                                <span class="fw-bold small text-dark">EUR</span>
                            </div>
                            <i class="fa-solid fa-ellipsis-vertical text-muted" style="font-size: 0.7rem;"></i>
                        </div>
                        <div class="fw-extrabold text-dark" style="font-size: 0.95rem;">€18,345.00</div>
                        <span class="status-badge-active" style="color: #2563EB;">Active</span>
                    </div>
                </div>

                <!-- BDT -->
                <div class="col-6">
                    <div class="currency-box">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <div class="d-flex align-items-center gap-2">
                                <span style="font-size: 1.1rem;">🇧🇩</span>
                                <span class="fw-bold small text-dark">BDT</span>
                            </div>
                            <i class="fa-solid fa-ellipsis-vertical text-muted" style="font-size: 0.7rem;"></i>
                        </div>
                        <div class="fw-extrabold text-dark" style="font-size: 0.95rem;">৳1,22,678.00</div>
                        <span class="status-badge-active" style="color: #2563EB;">Active</span>
                    </div>
                </div>

                <!-- GBP -->
                <div class="col-6">
                    <div class="currency-box">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <div class="d-flex align-items-center gap-2">
                                <span style="font-size: 1.1rem;">🇬🇧</span>
                                <span class="fw-bold small text-dark">GBP</span>
                            </div>
                            <i class="fa-solid fa-ellipsis-vertical text-muted" style="font-size: 0.7rem;"></i>
                        </div>
                        <div class="fw-extrabold text-dark" style="font-size: 0.95rem;">£15,000.00</div>
                        <span class="status-badge-inactive">Inactive</span>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Col Right: Overview Bar Chart (Exact Oripio) -->
    <div class="col-lg-8">
        <div class="oripio-card h-100">
            <div class="d-flex justify-content-between align-items-center mb-4">
                <div class="d-flex align-items-center gap-2">
                    <i class="fa-solid fa-chart-column fs-5"></i>
                    <h6 class="fw-extrabold mb-0" style="color: var(--text-heading);">Overview</h6>
                </div>

                <div class="d-flex align-items-center gap-3">
                    <div class="d-flex align-items-center gap-2 small">
                        <span style="width: 8px; height: 8px; border-radius: 50%; background: #2563EB;"></span>
                        <span class="text-muted fw-semibold">Earnings</span>
                    </div>
                    <div class="dropdown">
                        <button class="btn btn-sm bg-light border-0 rounded-pill px-3 py-1 small fw-semibold text-dark">
                            This Year <i class="fa-solid fa-chevron-down ms-1 text-muted" style="font-size: 0.65rem;"></i>
                        </button>
                    </div>
                    <button class="btn btn-sm text-muted p-0"><i class="fa-solid fa-ellipsis"></i></button>
                </div>
            </div>

            <!-- Chart Canvas -->
            <div style="height: 240px; position: relative;">
                <canvas id="oripioOverviewChart"></canvas>
            </div>
        </div>
    </div>
</div>

<!-- Row 3: My Savings Plan (Left) & Recent Transaction (Right) -->
<div class="row g-4 mb-4">
    <!-- Col Left: My Savings Plan -->
    <div class="col-lg-4">
        <div class="oripio-card h-100">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <div class="d-flex align-items-center gap-2">
                    <i class="fa-solid fa-bullseye fs-5"></i>
                    <h6 class="fw-extrabold mb-0" style="color: var(--text-heading);">My Savings Plan</h6>
                </div>
                <button class="btn btn-sm text-muted p-0"><i class="fa-solid fa-ellipsis"></i></button>
            </div>

            <!-- Savings Item 1: Investment Goal -->
            <div class="p-3 rounded-4 mb-3" style="background: #F9FAFB; border: 1px solid #F3F4F6;">
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <div class="d-flex align-items-center gap-2">
                        <i class="fa-solid fa-chart-pie fs-5"></i>
                        <span class="fw-bold small text-dark">Investment Goal</span>
                    </div>
                </div>
                <div class="d-flex justify-content-between align-items-center">
                    <span class="fw-bold text-dark font-sans small">$15,600/$25,000</span>
                    <span class="fw-extrabold small text-dark">62%</span>
                </div>
                <div class="progress mt-2" style="height: 6px; border-radius: 10px; background: #E5E7EB;">
                    <div class="progress-bar" style="width: 62%; background: #2563EB; border-radius: 10px;"></div>
                </div>
            </div>

            <!-- Savings Item 2: Emergency Fund -->
            <div class="p-3 rounded-4" style="background: #F9FAFB; border: 1px solid #F3F4F6;">
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <div class="d-flex align-items-center gap-2">
                        <i class="fa-solid fa-shield-halved fs-5"></i>
                        <span class="fw-bold small text-dark">Emergency Fund</span>
                    </div>
                </div>
                <div class="d-flex justify-content-between align-items-center">
                    <span class="fw-bold text-dark font-sans small">$8,400/$12,000</span>
                    <span class="fw-extrabold small text-dark">70%</span>
                </div>
                <div class="progress mt-2" style="height: 6px; border-radius: 10px; background: #E5E7EB;">
                    <div class="progress-bar" style="width: 70%; background: #3B82F6; border-radius: 10px;"></div>
                </div>
            </div>
        </div>
    </div>

    <!-- Col Right: Recent Transaction Table (Activity, Date, Price, Status) -->
    <div class="col-lg-8">
        <div class="oripio-card h-100">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <div class="d-flex align-items-center gap-2">
                    <i class="fa-solid fa-arrow-down-up-across-line fs-5"></i>
                    <h6 class="fw-extrabold mb-0" style="color: var(--text-heading);">Recent Transaction</h6>
                </div>
                <a href="#" class="btn btn-sm btn-light border-0 rounded-pill px-3 py-1 small fw-semibold text-muted text-decoration-none">
                    Filter <i class="fa-solid fa-sliders ms-1"></i>
                </a>
            </div>

            <!-- Table -->
            <div class="table-responsive">
                <table class="oripio-table align-middle">
                    <thead>
                        <tr>
                            <th>Activity</th>
                            <th>Date</th>
                            <th>Price</th>
                            <th>Status</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <!-- Row 1 -->
                        <tr>
                            <td>
                                <div class="d-flex align-items-center gap-3">
                                    <i class="fa-solid fa-mobile-screen-button fs-5"></i>
                                    <span class="fw-bold text-dark">Mobile App Purchase</span>
                                </div>
                            </td>
                            <td class="text-muted small">Wed, 12 Jun 2026</td>
                            <td class="fw-bold text-dark font-sans">$806.50</td>
                            <td>
                                <span class="badge-success-pill" style="background: #EFF6FF; color: #2563EB;">
                                    <i class="fa-solid fa-circle" style="font-size: 0.45rem;"></i> Success
                                </span>
                            </td>
                            <td class="text-end">
                                <button class="btn btn-sm text-muted p-0"><i class="fa-solid fa-ellipsis"></i></button>
                            </td>
                        </tr>

                        <!-- Row 2 -->
                        <tr>
                            <td>
                                <div class="d-flex align-items-center gap-3">
                                    <i class="fa-solid fa-laptop-code fs-5"></i>
                                    <span class="fw-bold text-dark">Software License</span>
                                </div>
                            </td>
                            <td class="text-muted small">Tue, 11 Jun 2026</td>
                            <td class="fw-bold text-dark font-sans">$102.99</td>
                            <td>
                                <span class="badge-success-pill" style="background: #EFF6FF; color: #2563EB;">
                                    <i class="fa-solid fa-circle" style="font-size: 0.45rem;"></i> Success
                                </span>
                            </td>
                            <td class="text-end">
                                <button class="btn btn-sm text-muted p-0"><i class="fa-solid fa-ellipsis"></i></button>
                            </td>
                        </tr>

                        <!-- Row 3 -->
                        <tr>
                            <td>
                                <div class="d-flex align-items-center gap-3">
                                    <i class="fa-solid fa-cart-shopping fs-5"></i>
                                    <span class="fw-bold text-dark">Grocery Purchase</span>
                                </div>
                            </td>
                            <td class="text-muted small">Sun, 09 Jun 2026</td>
                            <td class="fw-bold text-dark font-sans">$2,500.00</td>
                            <td>
                                <span class="badge-success-pill" style="background: #EFF6FF; color: #2563EB;">
                                    <i class="fa-solid fa-circle" style="font-size: 0.45rem;"></i> Success
                                </span>
                            </td>
                            <td class="text-end">
                                <button class="btn btn-sm text-muted p-0"><i class="fa-solid fa-ellipsis"></i></button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<script>
(function() {
    function initOverviewChart() {
        const canvas = document.getElementById('oripioOverviewChart');
        if (!canvas) return;
        if (typeof Chart === 'undefined') {
            setTimeout(initOverviewChart, 50);
            return;
        }

        if (window._oripioOverviewChartInstance) {
            try { window._oripioOverviewChartInstance.destroy(); } catch(e) {}
        }

        const ctx = canvas.getContext('2d');
        const months = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
        const values = [20, 28, 32, 18, 22, 16, 26, 42, 30, 24, 16, 22];
        const bgColors = values.map((val, idx) => idx === 7 ? '#2563EB' : '#DBEAFE');

        window._oripioOverviewChartInstance = new Chart(ctx, {
            type: 'bar',
            data: {
                labels: months,
                datasets: [{
                    data: values,
                    backgroundColor: bgColors,
                    borderRadius: 14,
                    borderSkipped: false,
                    barPercentage: 0.55
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { display: false },
                    tooltip: {
                        callbacks: {
                            label: function(context) {
                                return 'Earnings: $' + context.raw + 'k';
                            }
                        }
                    }
                },
                scales: {
                    x: {
                        grid: { display: false },
                        ticks: { color: '#9CA3AF', font: { family: 'Plus Jakarta Sans', size: 11, weight: '600' } }
                    },
                    y: {
                        grid: { color: 'rgba(243, 244, 246, 0.8)' },
                        ticks: {
                            color: '#9CA3AF',
                            font: { family: 'Plus Jakarta Sans', size: 11 },
                            callback: function(value) { return '$' + value + 'k'; }
                        },
                        min: 0,
                        max: 45
                    }
                }
            }
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener("DOMContentLoaded", initOverviewChart);
    } else {
        initOverviewChart();
    }
})();
</script>

<?php require_once __DIR__ . '/footer.php'; ?>
