<?php
date_default_timezone_set('Asia/Jakarta');

require_once __DIR__ . '/header.php';
require_once __DIR__ . '/../../vendor/autoload.php';

use ROBSCORS\WhatsApp\Adapters\GreenApiAdapter;

$waConfig = require __DIR__ . '/../../config/whatsapp.php';
$greenApiConfig = $waConfig['green_api'] ?? [];

$idInstance = $greenApiConfig['id_instance'] ?? '';
$apiToken = $greenApiConfig['api_token'] ?? '';
$host = $greenApiConfig['host'] ?? 'https://api.green-api.com';

$adapter = new GreenApiAdapter($idInstance, $apiToken, $host);

$alertMessage = '';
$alertType = 'info';

$chatHistoryList = [];
$searchedChatId = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'get_chat_history') {
        $searchedChatId = trim($_POST['chat_id'] ?? '');
        $count = (int)($_POST['count'] ?? 30);
        if ($searchedChatId) {
            $res = $adapter->getChatHistory($searchedChatId, $count);
            if ($res['success']) {
                $chatHistoryList = array_reverse($res['data'] ?? []); // Urutan kronologis
                $alertMessage = "Berhasil memuat " . count($chatHistoryList) . " riwayat pesan dari " . htmlspecialchars($searchedChatId);
                $alertType = "success";
            } else {
                $alertMessage = "Gagal memuat obrolan: " . htmlspecialchars($res['error'] ?? 'Unknown error');
                $alertType = "danger";
            }
        }
    } elseif ($action === 'read_chat') {
        $cId = trim($_POST['chat_id'] ?? '');
        if ($cId) {
            $res = $adapter->readChat($cId);
            if ($res['success']) {
                $alertMessage = "Chat " . htmlspecialchars($cId) . " berhasil ditandai telah dibaca (Read Mark)!";
                $alertType = "success";
            } else {
                $alertMessage = "Gagal menandai dibaca: " . htmlspecialchars($res['error'] ?? 'Unknown error');
                $alertType = "danger";
            }
        }
    } elseif ($action === 'clear_messages_queue') {
        $res = $adapter->clearMessagesQueue();
        if ($res['success']) {
            $alertMessage = "Antrean pesan keluar berhasil dikosongkan.";
            $alertType = "warning";
        } else {
            $alertMessage = "Gagal membersihkan antrean: " . htmlspecialchars($res['error'] ?? 'Unknown error');
            $alertType = "danger";
        }
    } elseif ($action === 'clear_webhooks_queue') {
        $res = $adapter->clearWebhooksQueue();
        if ($res['success']) {
            $alertMessage = "Antrean webhook masuk berhasil dibersihkan.";
            $alertType = "warning";
        } else {
            $alertMessage = "Gagal membersihkan antrean webhook: " . htmlspecialchars($res['error'] ?? 'Unknown error');
            $alertType = "danger";
        }
    }
}

// Fetch Queues & Journals overview dengan fast micro-cache
$cacheKey = 'journals_api_overview';
$cached = $_SESSION[$cacheKey] ?? null;

if ($_SERVER['REQUEST_METHOD'] !== 'POST' && $cached && (time() - ($cached['time'] ?? 0) < 45)) {
    $msgQueueList = $cached['msgQueueList'] ?? [];
    $wbCount = $cached['wbCount'] ?? 0;
    $incomingJournal = $cached['incomingJournal'] ?? [];
    $outgoingJournal = $cached['outgoingJournal'] ?? [];
} else {
    $msgQueueRes = $adapter->showMessagesQueue();
    $msgQueueList = $msgQueueRes['data'] ?? [];

    $wbCountRes = $adapter->getWebhooksCount();
    $wbCount = $wbCountRes['data']['count'] ?? 0;

    $incomingJournalRes = $adapter->lastIncomingMessages(1440);
    $incomingJournal = $incomingJournalRes['data'] ?? [];

    $outgoingJournalRes = $adapter->lastOutgoingMessages(1440);
    $outgoingJournal = $outgoingJournalRes['data'] ?? [];

    $_SESSION[$cacheKey] = [
        'time' => time(),
        'msgQueueList' => $msgQueueList,
        'wbCount' => $wbCount,
        'incomingJournal' => $incomingJournal,
        'outgoingJournal' => $outgoingJournal,
    ];
}
?>

<!-- Header Title & Action -->
<div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-3">
    <div>
        <h2 class="fw-extrabold mb-1" style="font-size: 1.85rem; letter-spacing: -0.03em; color: var(--text-heading);">
            Tugas & Antrean Sistem
        </h2>
        <p class="text-muted mb-0" style="font-size: 0.88rem;">Monitor antrean eksekusi pesan keluar, webhook masuk, dan inspeksi pesan WhatsApp real-time.</p>
    </div>

    <div class="d-flex align-items-center gap-2">
        <div class="pill-date-btn">
            <i class="fa-regular fa-clock text-muted"></i>
            <span><?= date('H:i') ?> WIB</span>
        </div>
        <a href="journals.php" class="pill-action-dark">
            <i class="fa-solid fa-rotate small"></i> Refresh Status
        </a>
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
                <span class="text-muted fw-semibold small">Antrean Pesan Keluar</span>
                <i class="fa-solid fa-paper-plane fs-5"></i>
            </div>
            <h3 class="fw-extrabold mb-1" style="font-size: 1.85rem; color: var(--text-heading);"><?= count($msgQueueList) ?></h3>
            <div class="d-flex justify-content-between align-items-center">
                <span class="badge rounded-pill fw-bold" style="background: <?= count($msgQueueList) > 0 ? '#FEF3C7; color: #D97706' : '#ECFDF5; color: #059669' ?>; font-size: 0.72rem;">
                    <?= count($msgQueueList) > 0 ? 'Dalam Antrean' : 'Antrean Bersih' ?>
                </span>
                <?php if (!empty($msgQueueList)): ?>
                    <form method="POST" action="" class="m-0" onsubmit="return confirm('Kosongkan antrean pesan keluar?');">
                        <input type="hidden" name="action" value="clear_messages_queue">
                        <button type="submit" class="btn btn-sm btn-link text-danger p-0 text-decoration-none small fw-bold">Clear</button>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="col-lg-3 col-sm-6">
        <div class="oripio-card h-100">
            <div class="d-flex justify-content-between align-items-center mb-2">
                <span class="text-muted fw-semibold small">Antrean Webhook Masuk</span>
                <i class="fa-solid fa-inbox fs-5"></i>
            </div>
            <h3 class="fw-extrabold mb-1" style="font-size: 1.85rem; color: var(--text-heading);"><?= (int)$wbCount ?></h3>
            <div class="d-flex justify-content-between align-items-center">
                <span class="badge rounded-pill fw-bold" style="background: <?= $wbCount > 0 ? '#EFF6FF; color: #2563EB' : '#F3F4F6; color: #6B7280' ?>; font-size: 0.72rem;">
                    <?= $wbCount > 0 ? 'Menunggu Proses' : 'Stabil' ?>
                </span>
                <?php if ($wbCount > 0): ?>
                    <form method="POST" action="" class="m-0" onsubmit="return confirm('Kosongkan antrean webhook?');">
                        <input type="hidden" name="action" value="clear_webhooks_queue">
                        <button type="submit" class="btn btn-sm btn-link text-warning p-0 text-decoration-none small fw-bold">Clear</button>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="col-lg-3 col-sm-6">
        <div class="oripio-card h-100">
            <div class="d-flex justify-content-between align-items-center mb-2">
                <span class="text-muted fw-semibold small">Pesan Masuk (24 Jam)</span>
                <i class="fa-solid fa-arrow-down-left fs-5"></i>
            </div>
            <h3 class="fw-extrabold mb-1" style="font-size: 1.85rem; color: var(--text-heading);"><?= count($incomingJournal) ?></h3>
            <span class="badge rounded-pill fw-bold" style="background: #ECFDF5; color: #059669; font-size: 0.72rem;">Tercatat Sistem</span>
        </div>
    </div>

    <div class="col-lg-3 col-sm-6">
        <div class="oripio-card h-100">
            <div class="d-flex justify-content-between align-items-center mb-2">
                <span class="text-muted fw-semibold small">Pesan Keluar (24 Jam)</span>
                <i class="fa-solid fa-arrow-up-right fs-5"></i>
            </div>
            <h3 class="fw-extrabold mb-1" style="font-size: 1.85rem; color: var(--text-heading);"><?= count($outgoingJournal) ?></h3>
            <span class="badge rounded-pill fw-bold" style="background: #EFF6FF; color: #2563EB; font-size: 0.72rem;">Terkirim Sukses</span>
        </div>
    </div>
</div>

<!-- Main Row: Live Chat & Message Inspection (Left 4 & Right 8) -->
<div class="row g-4 mb-4">
    <!-- Col Left: Form Cari & Filter Obrolan -->
    <div class="col-lg-4">
        <div class="oripio-card h-100 d-flex flex-column justify-content-between">
            <div>
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <div class="d-flex align-items-center gap-2">
                        <i class="fa-solid fa-magnifying-glass fs-5"></i>
                        <h6 class="fw-extrabold mb-0" style="color: var(--text-heading);">Cari Obrolan Target</h6>
                    </div>
                </div>

                <form method="POST" action="" class="mb-4">
                    <input type="hidden" name="action" value="get_chat_history">

                    <div class="mb-3">
                        <label class="form-label small fw-bold text-muted">Nomor WhatsApp / Chat ID</label>
                        <input type="text" name="chat_id" class="form-control rounded-pill px-3 py-2 small font-monospace" value="<?= htmlspecialchars($searchedChatId) ?>" placeholder="Contoh: 628123456789" required>
                    </div>

                    <div class="mb-3">
                        <label class="form-label small fw-bold text-muted">Jumlah Riwayat Pesan</label>
                        <input type="number" name="count" class="form-control rounded-pill px-3 py-2 small font-monospace" value="30" min="5" max="100">
                    </div>

                    <button type="submit" class="pill-action-dark w-100 justify-content-center py-2" style="font-size: 0.88rem;">
                        <i class="fa-solid fa-comments small"></i> Muat Obrolan Chat
                    </button>
                </form>

                <hr style="border-color: var(--border-soft);">

                <div class="d-flex justify-content-between align-items-center mb-2">
                    <div class="d-flex align-items-center gap-2">
                        <i class="fa-solid fa-check-double fs-5"></i>
                        <h6 class="fw-extrabold mb-0" style="color: var(--text-heading); font-size: 0.95rem;">Tandai Telah Dibaca</h6>
                    </div>
                </div>
                <form method="POST" action="" class="d-flex gap-2">
                    <input type="hidden" name="action" value="read_chat">
                    <input type="text" name="chat_id" class="form-control rounded-pill px-3 py-2 small font-monospace flex-grow-1" placeholder="628123456789" required>
                    <button type="submit" class="pill-action-dark py-2 px-3" style="font-size: 0.84rem;">
                        Tandai
                    </button>
                </form>
            </div>

            <div class="p-3 rounded-4 mt-3" style="background: #F9FAFB; border: 1px solid #F3F4F6;">
                <small class="text-muted d-block">
                    <i class="fa-solid fa-shield-halved text-primary me-1"></i> Terhubung langsung ke WhatsApp Green-API secara aman dan terenkripsi.
                </small>
            </div>
        </div>
    </div>

    <!-- Col Right: Live Chat WhatsApp View Bubble -->
    <div class="col-lg-8">
        <div class="oripio-card h-100 p-0 overflow-hidden d-flex flex-column" style="border: 1px solid var(--border-subtle);">
            <!-- Chat Header -->
            <div class="p-3 bg-white border-bottom d-flex justify-content-between align-items-center">
                <div class="d-flex align-items-center gap-2">
                    <div class="rounded-circle d-flex align-items-center justify-content-center" style="width: 36px; height: 36px; background: #EFF6FF;">
                        <i class="fa-solid fa-comment-dots text-primary"></i>
                    </div>
                    <div>
                        <h6 class="mb-0 fw-extrabold text-dark"><?= htmlspecialchars($searchedChatId ?: 'Pilih Obrolan untuk Diinspeksi') ?></h6>
                        <small class="text-muted font-monospace" style="font-size: 0.75rem;">Status: Live Message View</small>
                    </div>
                </div>
                <?php if ($searchedChatId): ?>
                    <form method="POST" action="" class="m-0">
                        <input type="hidden" name="action" value="read_chat">
                        <input type="hidden" name="chat_id" value="<?= htmlspecialchars($searchedChatId) ?>">
                        <button type="submit" class="btn btn-sm btn-light border rounded-pill px-3 py-1 small fw-semibold">
                            <i class="fa-solid fa-check-double text-primary me-1"></i> Read Mark
                        </button>
                    </form>
                <?php endif; ?>
            </div>

            <!-- Chat Bubble Area -->
            <div class="p-4 flex-grow-1" style="min-height: 380px; max-height: 480px; overflow-y: auto; background-color: #F8FAFC;">
                <?php if (empty($chatHistoryList)): ?>
                    <div class="text-center py-5">
                        <i class="fa-regular fa-comments fa-3x mb-3 text-muted opacity-50"></i>
                        <h6 class="fw-bold text-dark">Belum Ada Obrolan yang Dimuat</h6>
                        <p class="text-muted small mb-0">Ketik nomor tujuan di formulir sebelah kiri lalu klik "Muat Obrolan Chat".</p>
                    </div>
                <?php else: ?>
                    <?php foreach ($chatHistoryList as $msg): ?>
                        <?php 
                            $isOutgoing = ($msg['type'] ?? '') === 'outgoing';
                            $text = $msg['textMessage'] ?? $msg['caption'] ?? '[Pesan Media / Lampiran]';
                            $time = isset($msg['timestamp']) ? date('H:i', $msg['timestamp']) : '-';
                        ?>
                        <div class="d-flex mb-3 <?= $isOutgoing ? 'justify-content-end' : 'justify-content-start' ?>">
                            <div class="p-3 shadow-sm rounded-4" style="max-width: 75%; background: <?= $isOutgoing ? '#2563EB' : '#FFFFFF' ?>; color: <?= $isOutgoing ? '#FFFFFF' : '#111827' ?>; border: <?= $isOutgoing ? 'none' : '1px solid #E5E7EB' ?>;">
                                <div class="small mb-1" style="white-space: pre-wrap; word-break: break-word;"><?= htmlspecialchars($text) ?></div>
                                <div class="d-flex justify-content-end align-items-center gap-1">
                                    <span class="font-monospace" style="font-size: 0.68rem; opacity: 0.8;"><?= $time ?></span>
                                    <?php if ($isOutgoing): ?>
                                        <i class="fa-solid fa-check-double" style="font-size: 0.68rem; opacity: 0.8;"></i>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/footer.php'; ?>
