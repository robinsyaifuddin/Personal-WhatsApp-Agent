<?php
date_default_timezone_set('Asia/Jakarta');

require_once __DIR__ . '/header.php';
require_once __DIR__ . '/../../vendor/autoload.php';

use ROBSCORS\Memory\DatabaseConnection;

$dbConfig = require __DIR__ . '/../../config/database.php';
$dbConnected = false;
$pdo = null;

try {
    $db = new DatabaseConnection($dbConfig);
    $pdo = $db->getConnection();
    $dbConnected = true;
} catch (\Throwable $e) {
    $dbConnected = false;
}

// Sample initial financial data (Oripio Dashboard Match)
$balance = 35340.89;
$totalExpenses = 5640.50;
$totalSavings = 14250.00;
$cashFlow = 29700.39;

$transactions = [
    [
        'id' => 'TXN-9081',
        'title' => 'Server Hosting & Cloud Run',
        'category' => 'Infrastruktur',
        'date' => date('d M Y, H:i', strtotime('-2 hours')),
        'amount' => -120.00,
        'status' => 'Berhasil',
        'badge' => 'success'
    ],
    [
        'id' => 'TXN-9080',
        'title' => 'WhatsApp Green API Credit Topup',
        'category' => 'API Service',
        'date' => date('d M Y, H:i', strtotime('-1 day')),
        'amount' => -45.00,
        'status' => 'Berhasil',
        'badge' => 'success'
    ],
    [
        'id' => 'TXN-9079',
        'title' => 'Pembayaran Langganan Client A',
        'category' => 'Pendapatan',
        'date' => date('d M Y, H:i', strtotime('-2 days')),
        'amount' => 850.00,
        'status' => 'Diterima',
        'badge' => 'primary'
    ],
    [
        'id' => 'TXN-9078',
        'title' => 'OpenAI & Groq Inference API',
        'category' => 'AI Tokens',
        'date' => date('d M Y, H:i', strtotime('-3 days')),
        'amount' => -89.50,
        'status' => 'Berhasil',
        'badge' => 'success'
    ],
    [
        'id' => 'TXN-9077',
        'title' => 'Retainer Project Otomasi Bot',
        'category' => 'Pendapatan',
        'date' => date('d M Y, H:i', strtotime('-4 days')),
        'amount' => 1250.00,
        'status' => 'Diterima',
        'badge' => 'primary'
    ]
];
?>

<div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-3">
    <div>
        <h2 class="fw-extrabold mb-1" style="font-size: 1.85rem; letter-spacing: -0.03em; color: var(--text-heading);">
            Manajemen Keuangan
        </h2>
        <p class="text-muted mb-0" style="font-size: 0.88rem;">Pantau arus kas, pengeluaran token API WhatsApp, dan rekap saldo keuangan.</p>
    </div>

    <div class="d-flex align-items-center gap-2">
        <div class="pill-date-btn">
            <i class="fa-regular fa-calendar text-muted"></i>
            <span><?= date('D, d M Y') ?></span>
        </div>
        <button class="pill-action-dark" onclick="window.print()">
            <i class="fa-solid fa-arrow-up-right-from-square small"></i> Unduh Laporan
        </button>
    </div>
</div>

<!-- 3 Ringkasan Kartu Metrik Keuangan -->
<div class="row g-4 mb-4">
    <div class="col-lg-4 col-md-6">
        <div class="oripio-card h-100">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <div class="d-flex align-items-center gap-2">
                    <i class="fa-solid fa-wallet fs-5"></i>
                    <span class="text-muted fw-semibold small">Total Saldo Aktif</span>
                </div>
                <span class="badge rounded-pill" style="background: #EFF6FF; color: #2563EB; font-size: 0.75rem; font-weight: 700;">USD & IDR</span>
            </div>
            <h2 class="fw-extrabold mb-2" style="font-size: 2.15rem; letter-spacing: -0.03em; color: var(--text-heading);">
                $<?= number_format($balance, 2) ?>
            </h2>
            <div class="d-flex align-items-center gap-2">
                <span class="badge rounded-pill fw-bold" style="background: #EFF6FF; color: #2563EB; font-size: 0.72rem;">+3.2% ↑</span>
                <small class="text-muted" style="font-size: 0.75rem;">dibandingkan bulan lalu</small>
            </div>
        </div>
    </div>

    <div class="col-lg-4 col-md-6">
        <div class="oripio-card h-100">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <div class="d-flex align-items-center gap-2">
                    <i class="fa-solid fa-arrow-trend-down fs-5 text-danger"></i>
                    <span class="text-muted fw-semibold small">Total Pengeluaran</span>
                </div>
                <span class="badge rounded-pill" style="background: #FEE2E2; color: #DC2626; font-size: 0.75rem; font-weight: 700;">Bulan Ini</span>
            </div>
            <h2 class="fw-extrabold mb-2" style="font-size: 2.15rem; letter-spacing: -0.03em; color: var(--text-heading);">
                $<?= number_format($totalExpenses, 2) ?>
            </h2>
            <div class="d-flex align-items-center gap-2">
                <span class="badge rounded-pill fw-bold" style="background: #ECFDF5; color: #059669; font-size: 0.72rem;">Efisien</span>
                <small class="text-muted" style="font-size: 0.75rem;">Dalam batas operasional wajar</small>
            </div>
        </div>
    </div>

    <div class="col-lg-4 col-md-12">
        <div class="oripio-card h-100">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <div class="d-flex align-items-center gap-2">
                    <i class="fa-solid fa-piggy-bank fs-5 text-success"></i>
                    <span class="text-muted fw-semibold small">Tabungan & Dana Cadangan</span>
                </div>
                <span class="badge rounded-pill" style="background: #ECFDF5; color: #059669; font-size: 0.75rem; font-weight: 700;">Aman</span>
            </div>
            <h2 class="fw-extrabold mb-2" style="font-size: 2.15rem; letter-spacing: -0.03em; color: var(--text-heading);">
                $<?= number_format($totalSavings, 2) ?>
            </h2>
            <div class="d-flex align-items-center gap-2">
                <span class="badge rounded-pill fw-bold" style="background: #EFF6FF; color: #2563EB; font-size: 0.72rem;">+8.4% ↑</span>
                <small class="text-muted" style="font-size: 0.75rem;">alokasi otomatis mingguan</small>
            </div>
        </div>
    </div>
</div>

<!-- Riwayat Transaksi Finansial -->
<div class="oripio-card">
    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
        <div>
            <h6 class="fw-extrabold mb-0" style="color: var(--text-heading); font-size: 1.05rem;">Riwayat Transaksi Terakhir</h6>
            <small class="text-muted">Aktivitas pengeluaran infrastruktur server, API, dan pembayaran masuk.</small>
        </div>
        <span class="text-muted small fw-semibold">Total: <?= count($transactions) ?> Catatan</span>
    </div>

    <div class="table-responsive">
        <table class="oripio-table">
            <thead>
                <tr>
                    <th>KODE TRANSAKSI</th>
                    <th>DESKRIPSI / KEPERLUAN</th>
                    <th>KATEGORI</th>
                    <th>WAKTU</th>
                    <th>NOMINAL</th>
                    <th class="text-end">STATUS</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($transactions as $tx): ?>
                    <tr>
                        <td>
                            <span class="font-monospace fw-semibold" style="color: #4B5563;"><?= htmlspecialchars($tx['id']) ?></span>
                        </td>
                        <td>
                            <span class="fw-bold text-dark"><?= htmlspecialchars($tx['title']) ?></span>
                        </td>
                        <td>
                            <span class="badge rounded-pill bg-light text-secondary border px-2 py-1" style="font-size: 0.75rem;">
                                <?= htmlspecialchars($tx['category']) ?>
                            </span>
                        </td>
                        <td>
                            <span class="text-muted" style="font-size: 0.8rem;"><?= htmlspecialchars($tx['date']) ?></span>
                        </td>
                        <td>
                            <?php if ($tx['amount'] > 0): ?>
                                <span class="fw-extrabold text-success">+$<?= number_format($tx['amount'], 2) ?></span>
                            <?php else: ?>
                                <span class="fw-extrabold text-danger">-$<?= number_format(abs($tx['amount']), 2) ?></span>
                            <?php endif; ?>
                        </td>
                        <td class="text-end">
                            <span class="badge-success-pill">
                                <i class="fa-solid fa-circle-check"></i> <?= htmlspecialchars($tx['status']) ?>
                            </span>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require_once __DIR__ . '/footer.php'; ?>
