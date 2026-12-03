<?php
date_default_timezone_set('Asia/Jakarta');

require_once __DIR__ . '/header.php';
require_once __DIR__ . '/../../vendor/autoload.php';

use ROBSCORS\Memory\DatabaseConnection;
use ROBSCORS\Memory\SettingsRepository;
use ROBSCORS\WhatsApp\Adapters\GreenApiAdapter;

$alertMessage = '';
$alertType = 'info';

// Handle update credentials ke Database terlebih dahulu sebelum adapter diinisialisasi
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'update_credentials') {
    $newId = trim($_POST['green_api_id_instance'] ?? '');
    $newToken = trim($_POST['green_api_token_instance'] ?? '');
    $newHost = rtrim(trim($_POST['green_api_host'] ?? 'https://api.green-api.com'), '/');

    if ($newId !== '' && $newToken !== '') {
        try {
            $dbConfig = require __DIR__ . '/../../config/database.php';
            $db = new DatabaseConnection($dbConfig);
            $settingsRepo = new SettingsRepository($db);
            $settingsRepo->setMultiple([
                'green_api_id_instance' => $newId,
                'green_api_token_instance' => $newToken,
                'green_api_host' => $newHost ?: 'https://api.green-api.com',
            ], 1);
            $alertMessage = "Berhasil: Kredensial GREEN-API diperbarui ke Instance {$newId} (tersimpan di database).";
            $alertType = "success";
        } catch (\Throwable $e) {
            $alertMessage = "Gagal menyimpan kredensial ke database: " . $e->getMessage();
            $alertType = "danger";
        }
    } else {
        $alertMessage = "Harap isi ID Instance dan API Token Instance.";
        $alertType = "warning";
    }
}

$waConfig = require __DIR__ . '/../../config/whatsapp.php';
$greenApiConfig = $waConfig['green_api'] ?? [];

$idInstance = $greenApiConfig['id_instance'] ?? '';
$apiToken = $greenApiConfig['api_token'] ?? '';
$host = $greenApiConfig['host'] ?? 'https://api.green-api.com';

$adapter = new GreenApiAdapter($idInstance, $apiToken, $host);

// Process Actions (POST)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'reboot') {
        $res = $adapter->rebootInstance();
        if ($res['success']) {
            $alertMessage = "Berhasil: Perintah Reboot/Restart instance dikirim ke GREEN-API.";
            $alertType = "success";
        } else {
            $alertMessage = "Gagal Reboot Instance: " . ($res['error'] ?? 'Unknown error');
            $alertType = "danger";
        }
    } elseif ($action === 'logout') {
        $res = $adapter->logoutInstance();
        if ($res['success']) {
            $alertMessage = "Berhasil: Session WhatsApp berhasil di-Logout dari instance.";
            $alertType = "warning";
        } else {
            $alertMessage = "Gagal Logout: " . ($res['error'] ?? 'Unknown error');
            $alertType = "danger";
        }
    } elseif ($action === 'update_settings') {
        $newSettings = [
            'webhookUrl' => trim($_POST['webhookUrl'] ?? ''),
            'delaySendMessagesMilliseconds' => (int)($_POST['delaySendMessagesMilliseconds'] ?? 1000),
            'incomingWebhook' => isset($_POST['incomingWebhook']) ? 'yes' : 'no',
            'outgoingWebhook' => isset($_POST['outgoingWebhook']) ? 'yes' : 'no',
            'outgoingAPIMessageWebhook' => isset($_POST['outgoingAPIMessageWebhook']) ? 'yes' : 'no',
        ];

        $res = $adapter->setSettings($newSettings);
        if ($res['success']) {
            $alertMessage = "Berhasil: Pengaturan Instance GREEN-API diperbarui di server!";
            $alertType = "success";
        } else {
            $alertMessage = "Gagal memperbarui pengaturan: " . ($res['error'] ?? 'Unknown error');
            $alertType = "danger";
        }
    } elseif ($action === 'get_auth_code') {
        $phone = trim($_POST['phone_number'] ?? '');
        if (!empty($phone)) {
            $res = $adapter->getAuthorizationCode($phone);
            if ($res['success'] && !empty($res['data']['code'])) {
                $code = $res['data']['code'];
                $alertMessage = "Kode Tautan Telepon: <strong class='font-mono fs-5 text-primary'>{$code}</strong> (Masukkan kode ini di aplikasi WhatsApp HP Anda pada menu Linked Devices -> Link with phone number)";
                $alertType = "success";
            } else {
                $alertMessage = "Gagal mendapatkan kode tautan: " . ($res['error'] ?? 'Nomor tidak terdaftar atau instance belum siap');
                $alertType = "danger";
            }
        }
    }
}

// Fetch Current Account Data from GREEN-API
$stateRes = $adapter->getStateInstance();
$stateInstance = $stateRes['data']['stateInstance'] ?? ($adapter->isReady() ? 'unknown' : 'notConfigured');

$waSettingsRes = $adapter->getWaSettings();
$waSettings = $waSettingsRes['data'] ?? [];

$settingsRes = $adapter->getSettings();
$settings = $settingsRes['data'] ?? [];

$qrRes = $adapter->getQrCode();
$qrData = $qrRes['data'] ?? [];
?>

<div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-3">
    <div>
        <h2 class="fw-bold mb-1" style="letter-spacing: -0.5px;">⚙️ Account & Instance WhatsApp (GREEN-API)</h2>
        <p class="text-muted mb-0">Kelola status otorisasi, QR Code, profil akun WhatsApp, dan konfigurasi webhook instance GREEN-API.</p>
    </div>
    <div class="d-flex gap-2">
        <a href="account.php" class="btn btn-outline-primary fw-bold px-3 py-2 rounded-3">
            <i class="fa-solid fa-rotate me-1"></i> Refresh Status
        </a>
    </div>
</div>

<?php if (!empty($alertMessage)): ?>
    <div class="alert alert-<?= $alertType ?> border-0 shadow-sm rounded-4 mb-4 alert-dismissible fade show" role="alert">
        <i class="fa-solid fa-circle-info me-2"></i> <?= $alertMessage ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
<?php endif; ?>

<!-- Instance State & Account Overview Card -->
<div class="row g-4 mb-4">
    <!-- Status Card -->
    <div class="col-lg-5">
        <div class="card-modern p-4 h-100 d-flex flex-column justify-content-between">
            <div>
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <span class="text-uppercase fw-bold text-muted" style="font-size: 0.75rem; letter-spacing: 0.5px;">Status Otorisasi Instance</span>
                    <span class="font-mono text-muted small">ID: <?= htmlspecialchars($idInstance ?: 'Belum diisi') ?></span>
                </div>

                <div class="p-3 bg-light rounded-4 mb-3 border text-center">
                    <?php if ($stateInstance === 'authorized'): ?>
                        <div class="badge bg-success bg-opacity-20 text-success fs-6 fw-bold px-3 py-2 rounded-3 mb-2">
                            <i class="fa-solid fa-circle-check me-2"></i> AUTHORIZED (TERHUBUNG)
                        </div>
                        <p class="small text-muted mb-0">Instance WhatsApp siap mengirim dan menerima pesan secara real-time.</p>
                    <?php elseif ($stateInstance === 'notAuthorized'): ?>
                        <div class="badge bg-warning bg-opacity-20 text-warning fs-6 fw-bold px-3 py-2 rounded-3 mb-2">
                            <i class="fa-solid fa-qrcode me-2"></i> NOT AUTHORIZED (PERLU SCAN QR)
                        </div>
                        <p class="small text-muted mb-0">Silakan scan QR Code atau tautkan nomor HP di bawah ini.</p>
                    <?php elseif ($stateInstance === 'blocked'): ?>
                        <div class="badge bg-danger bg-opacity-20 text-danger fs-6 fw-bold px-3 py-2 rounded-3 mb-2">
                            <i class="fa-solid fa-ban me-2"></i> BLOCKED
                        </div>
                        <p class="small text-muted mb-0">Instance diblokir oleh sistem atau batas kuota habis.</p>
                    <?php elseif ($stateInstance === 'sleepMode'): ?>
                        <div class="badge bg-secondary bg-opacity-20 text-secondary fs-6 fw-bold px-3 py-2 rounded-3 mb-2">
                            <i class="fa-solid fa-moon me-2"></i> SLEEP MODE
                        </div>
                        <p class="small text-muted mb-0">HP atau koneksi sedang dalam mode tidur/hibernasi.</p>
                    <?php elseif ($stateInstance === 'starting'): ?>
                        <div class="badge bg-info bg-opacity-20 text-info fs-6 fw-bold px-3 py-2 rounded-3 mb-2">
                            <i class="fa-solid fa-spinner fa-spin me-2"></i> STARTING
                        </div>
                        <p class="small text-muted mb-0">Instance sedang memuat ulang socket connection...</p>
                    <?php else: ?>
                        <div class="badge bg-dark bg-opacity-20 text-dark fs-6 fw-bold px-3 py-2 rounded-3 mb-2">
                            <i class="fa-solid fa-circle-question me-2"></i> UNKNOWN / NOT CONFIGURED
                        </div>
                        <p class="small text-muted mb-0">Harap periksa GREEN_API_ID_INSTANCE dan GREEN_API_TOKEN_INSTANCE di file .env.</p>
                    <?php endif; ?>
                </div>

                <!-- Credential Info & Quick Update -->
                <div class="mb-3">
                    <div class="d-flex justify-content-between py-2 border-bottom">
                        <span class="text-muted small">Host Gateway:</span>
                        <span class="font-mono small fw-semibold text-dark"><?= htmlspecialchars($host) ?></span>
                    </div>
                    <div class="d-flex justify-content-between py-2 border-bottom">
                        <span class="text-muted small">ID Instance:</span>
                        <span class="font-mono small fw-semibold text-dark"><?= htmlspecialchars($idInstance ?: '-') ?></span>
                    </div>
                    <div class="d-flex justify-content-between py-2 border-bottom">
                        <span class="text-muted small">API Token:</span>
                        <span class="font-mono small fw-semibold text-dark"><?= $apiToken ? substr($apiToken, 0, 6) . '...' . substr($apiToken, -4) : '-' ?></span>
                    </div>
                </div>

                <form method="POST" action="" class="p-3 bg-light rounded-4 border mb-3">
                    <input type="hidden" name="action" value="update_credentials">
                    <div class="fw-bold small text-dark mb-2">Ganti Instance / Token Green-API</div>
                    <div class="mb-2">
                        <input type="text" name="green_api_id_instance" class="form-control form-control-sm font-mono" placeholder="idInstance (misal: 710522822848)" value="<?= htmlspecialchars($idInstance) ?>" required>
                    </div>
                    <div class="mb-2">
                        <input type="text" name="green_api_token_instance" class="form-control form-control-sm font-mono" placeholder="apiTokenInstance baru" required>
                    </div>
                    <div class="mb-2">
                        <input type="url" name="green_api_host" class="form-control form-control-sm font-mono" placeholder="https://7105.api.greenapi.com" value="<?= htmlspecialchars($host) ?>" required>
                    </div>
                    <button type="submit" class="btn btn-sm btn-dark w-100 fw-semibold">Simpan Instance Baru</button>
                </form>
            </div>

            <!-- Action Buttons -->
            <div class="d-flex gap-2 pt-3 border-top">
                <form method="POST" action="" class="flex-fill" onsubmit="return confirm('Apakah Anda yakin ingin melakukan Reboot/Restart pada instance ini?');">
                    <input type="hidden" name="action" value="reboot">
                    <button type="submit" class="btn btn-outline-warning w-100 fw-bold rounded-3">
                        <i class="fa-solid fa-power-off me-1"></i> Reboot Instance
                    </button>
                </form>
                <form method="POST" action="" class="flex-fill" onsubmit="return confirm('Apakah Anda yakin ingin Logout sesi WhatsApp dari instance ini?');">
                    <input type="hidden" name="action" value="logout">
                    <button type="submit" class="btn btn-outline-danger w-100 fw-bold rounded-3">
                        <i class="fa-solid fa-right-from-bracket me-1"></i> Logout Session
                    </button>
                </form>
            </div>
        </div>
    </div>

    <!-- WhatsApp Profile Card -->
    <div class="col-lg-7">
        <div class="card-modern p-4 h-100 d-flex flex-column justify-content-between">
            <div>
                <h5 class="fw-bold mb-3"><i class="fa-brands fa-whatsapp text-success me-2"></i> Informasi Akun WhatsApp Terhubung</h5>
                
                <?php if (!empty($waSettings['phone']) || !empty($waSettings['wid'])): ?>
                    <div class="d-flex align-items-center gap-4 p-3 bg-light rounded-4 border mb-4">
                        <?php if (!empty($waSettings['avatar'])): ?>
                            <img src="<?= htmlspecialchars($waSettings['avatar']) ?>" alt="Avatar" class="rounded-circle shadow-sm" style="width: 72px; height: 72px; object-fit: cover;">
                        <?php else: ?>
                            <div class="rounded-circle bg-success bg-opacity-10 text-success d-flex align-items-center justify-content-center fw-bold fs-3 shadow-sm" style="width: 72px; height: 72px;">
                                <i class="fa-solid fa-user-tie"></i>
                            </div>
                        <?php endif; ?>

                        <div>
                            <h4 class="fw-extrabold mb-1 text-dark"><?= htmlspecialchars($waSettings['phoneName'] ?? 'WhatsApp Account') ?></h4>
                            <div class="font-mono text-primary fw-bold fs-6">
                                <i class="fa-solid fa-phone me-1"></i> +<?= htmlspecialchars($waSettings['phone'] ?? '') ?>
                            </div>
                            <small class="text-muted font-mono" style="font-size: 0.78rem;">WID: <?= htmlspecialchars($waSettings['wid'] ?? '-') ?></small>
                        </div>
                    </div>

                    <div class="row g-3">
                        <div class="col-md-6">
                            <div class="p-3 border rounded-3 bg-white">
                                <span class="text-muted small d-block mb-1">Tipe Akun GREEN-API</span>
                                <span class="fw-bold text-dark font-mono text-uppercase"><?= htmlspecialchars($settings['typeAccount'] ?? 'Developer / Business') ?></span>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="p-3 border rounded-3 bg-white">
                                <span class="text-muted small d-block mb-1">Negara Instance</span>
                                <span class="fw-bold text-dark font-mono text-uppercase"><?= htmlspecialchars($settings['countryInstance'] ?? 'id') ?></span>
                            </div>
                        </div>
                    </div>
                <?php else: ?>
                    <div class="p-4 text-center bg-light rounded-4 border">
                        <i class="fa-solid fa-plug-circle-exclamation text-muted fa-3x mb-3"></i>
                        <h6 class="fw-bold text-dark">Belum Terhubung ke Akun WhatsApp</h6>
                        <p class="small text-muted mb-0">Instance belum tertaut dengan perangkat WhatsApp. Gunakan QR Code di bawah untuk melakukan otentikasi.</p>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Quick Link via Phone Number -->
            <div class="mt-4 pt-3 border-top">
                <h6 class="fw-bold mb-2"><i class="fa-solid fa-mobile-screen-button text-primary me-2"></i> Tautkan via Nomor Telepon (Tanpa Scan QR)</h6>
                <form method="POST" action="" class="row g-2 align-items-center">
                    <input type="hidden" name="action" value="get_auth_code">
                    <div class="col-sm-8">
                        <input type="text" name="phone_number" class="form-control rounded-3 font-mono" placeholder="Contoh: 628123456789" required>
                    </div>
                    <div class="col-sm-4">
                        <button type="submit" class="btn btn-primary w-100 fw-bold rounded-3">
                            <i class="fa-solid fa-key me-1"></i> Minta Kode Pair
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- QR Code Widget & Settings Form Row -->
<div class="row g-4 mb-4">
    <!-- QR Code Widget -->
    <div class="col-lg-5">
        <div class="card-modern p-4 h-100">
            <h5 class="fw-bold mb-3"><i class="fa-solid fa-qrcode text-dark me-2"></i> QR Code Otorisasi WhatsApp</h5>
            <p class="text-muted small mb-3">Buka WhatsApp di HP Anda -> Perangkat Tertaut (Linked Devices) -> Tautkan Perangkat lalu scan QR Code di bawah.</p>

            <div class="text-center p-3 bg-light rounded-4 border">
                <?php if (!empty($qrData['message']) && str_starts_with($qrData['message'], 'data:image')): ?>
                    <img src="<?= htmlspecialchars($qrData['message']) ?>" alt="QR Code" class="img-fluid rounded-3 shadow-sm border p-2 bg-white" style="max-width: 240px;">
                    <small class="d-block text-success fw-bold mt-2"><i class="fa-solid fa-sync fa-spin me-1"></i> QR Code Live siap discan</small>
                <?php elseif ($stateInstance === 'authorized'): ?>
                    <div class="py-4">
                        <i class="fa-solid fa-circle-check text-success fa-4x mb-3"></i>
                        <h6 class="fw-bold text-success">WhatsApp Sudah Terhubung!</h6>
                        <p class="small text-muted mb-0">QR Code tidak diperlukan karena instance telah sukses diotorisasi.</p>
                    </div>
                <?php else: ?>
                    <div class="py-4">
                        <i class="fa-solid fa-triangle-exclamation text-warning fa-3x mb-3"></i>
                        <h6 class="fw-bold text-dark">QR Code Tidak Tersedia</h6>
                        <small class="text-muted"><?= htmlspecialchars($qrData['message'] ?? 'Pastikan credentials instance sudah benar atau klik Refresh Status.') ?></small>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Instance Settings Form -->
    <div class="col-lg-7">
        <div class="card-modern p-4 h-100">
            <h5 class="fw-bold mb-1"><i class="fa-solid fa-sliders text-info me-2"></i> Konfigurasi Instance & Webhook GREEN-API</h5>
            <p class="text-muted small mb-4">Atur endpoint Webhook untuk menerima pesan masuk dan atur delay pengiriman pesan secara langsung di server GREEN-API.</p>

            <form method="POST" action="">
                <input type="hidden" name="action" value="update_settings">

                <div class="mb-3">
                    <label class="form-label fw-bold text-dark small">Webhook URL (Target HTTP POST Notifikasi)</label>
                    <input type="url" name="webhookUrl" class="form-control rounded-3 font-mono" value="<?= htmlspecialchars($settings['webhookUrl'] ?? '') ?>" placeholder="https://domain-anda.com/webhook.php" required>
                    <small class="text-muted d-block mt-1">URL file `webhook.php` di hosting Anda yang menangani balasan bot AI.</small>
                </div>

                <div class="mb-3">
                    <label class="form-label fw-bold text-dark small">Delay Pengiriman Pesan (Milliseconds)</label>
                    <input type="number" name="delaySendMessagesMilliseconds" class="form-control rounded-3 font-mono" value="<?= (int)($settings['delaySendMessagesMilliseconds'] ?? 1000) ?>" min="0" max="60000" step="500">
                    <small class="text-muted">Jeda waktu antar pengiriman pesan untuk menghindari pembatasan limit (misal: 1000ms = 1 detik).</small>
                </div>

                <div class="mb-4">
                    <label class="form-label fw-bold text-dark small d-block">Tipe Webhook Aktif</label>

                    <div class="form-check form-switch mb-2">
                        <input class="form-check-input" type="checkbox" name="incomingWebhook" id="incomingWebhook" <?= ($settings['incomingWebhook'] ?? 'yes') === 'yes' ? 'checked' : '' ?>>
                        <label class="form-check-label fw-semibold" for="incomingWebhook">
                            Incoming Webhook <small class="text-muted">(Terima notifikasi pesan masuk dari user)</small>
                        </label>
                    </div>

                    <div class="form-check form-switch mb-2">
                        <input class="form-check-input" type="checkbox" name="outgoingWebhook" id="outgoingWebhook" <?= ($settings['outgoingWebhook'] ?? 'yes') === 'yes' ? 'checked' : '' ?>>
                        <label class="form-check-label fw-semibold" for="outgoingWebhook">
                            Outgoing Webhook <small class="text-muted">(Terima notifikasi pesan keluar dari HP sendiri)</small>
                        </label>
                    </div>

                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" name="outgoingAPIMessageWebhook" id="outgoingAPIMessageWebhook" <?= ($settings['outgoingAPIMessageWebhook'] ?? 'no') === 'yes' ? 'checked' : '' ?>>
                        <label class="form-check-label fw-semibold" for="outgoingAPIMessageWebhook">
                            Outgoing API Message Webhook <small class="text-muted">(Terima notifikasi balasan pesan dari API Bot)</small>
                        </label>
                    </div>
                </div>

                <div class="d-flex justify-content-end">
                    <button type="submit" class="btn btn-success fw-bold px-4 py-2 rounded-3 shadow-sm">
                        <i class="fa-solid fa-floppy-disk me-2"></i> Simpan & Sinkronkan ke GREEN-API
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/footer.php'; ?>
