<?php
date_default_timezone_set('Asia/Jakarta');

require_once __DIR__ . '/header.php';
require_once __DIR__ . '/../../vendor/autoload.php';

use ROBSCORS\WhatsApp\Adapters\GreenApiAdapter;
use ROBSCORS\Memory\DatabaseConnection;

$waConfig = require __DIR__ . '/../../config/whatsapp.php';
$greenApiConfig = $waConfig['green_api'] ?? [];

$idInstance = $greenApiConfig['id_instance'] ?? '';
$apiToken = $greenApiConfig['api_token'] ?? '';
$host = $greenApiConfig['host'] ?? 'https://api.green-api.com';

$adapter = new GreenApiAdapter($idInstance, $apiToken, $host);

$dbConfig = require __DIR__ . '/../../config/database.php';
$db = new DatabaseConnection($dbConfig);
$pdo = $db->getConnection();
$settingsRepo = new \ROBSCORS\Memory\SettingsRepository($db);
$quotaGuard = \ROBSCORS\WhatsApp\QuotaGuard::fromConfigAndSettings($waConfig, $settingsRepo->getAll(1));
$adapter->setAllowedPhones($quotaGuard->getAllowedNumbers(), $quotaGuard->isStrict());

// Fetch users from database for quick contact picker UX
$usersList = $pdo->query("SELECT phone_number, name FROM users WHERE tenant_id = 1 ORDER BY id DESC LIMIT 50")->fetchAll(PDO::FETCH_ASSOC);

$alertMessage = '';
$alertType = 'info';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'send_text') {
        $to = trim($_POST['to'] ?? '');
        $message = trim($_POST['message'] ?? '');
        if ($to && $message) {
            $res = $adapter->sendMessage($to, $message);
            if ($res['success']) {
                $alertMessage = "Berhasil mengirim pesan teks! ID Pesan: <strong class='font-mono'>" . htmlspecialchars($res['message_id']) . "</strong>";
                $alertType = "success";
            } else {
                $alertMessage = "Gagal mengirim pesan: " . htmlspecialchars($res['error'] ?? 'Unknown error');
                $alertType = "danger";
            }
        }
    } elseif ($action === 'send_poll') {
        $to = trim($_POST['to'] ?? '');
        $message = trim($_POST['message'] ?? '');
        $rawOptions = explode("\n", $_POST['options'] ?? '');
        $options = array_filter(array_map('trim', $rawOptions));
        $multiple = isset($_POST['multiple']);

        if ($to && $message && count($options) >= 2) {
            $res = $adapter->sendPoll($to, $message, $options, $multiple);
            if ($res['success']) {
                $alertMessage = "Berhasil mengirim Poll! ID: <strong class='font-mono'>" . htmlspecialchars($res['data']['idMessage'] ?? 'ok') . "</strong>";
                $alertType = "success";
            } else {
                $alertMessage = "Gagal mengirim Poll: " . htmlspecialchars($res['error'] ?? 'Minimal 2 opsi poll.');
                $alertType = "danger";
            }
        } else {
            $alertMessage = "Harap masukkan nomor tujuan, pertanyaan, dan minimal 2 opsi jawaban.";
            $alertType = "warning";
        }
    } elseif ($action === 'send_file_url') {
        $to = trim($_POST['to'] ?? '');
        $urlFile = trim($_POST['url_file'] ?? '');
        $fileName = trim($_POST['file_name'] ?? 'file');
        $caption = trim($_POST['caption'] ?? '');

        if ($to && $urlFile) {
            $res = $adapter->sendFileByUrl($to, $urlFile, $fileName, $caption);
            if ($res['success']) {
                $alertMessage = "Berhasil mengirim file media via URL! ID: <strong class='font-mono'>" . htmlspecialchars($res['data']['idMessage'] ?? 'ok') . "</strong>";
                $alertType = "success";
            } else {
                $alertMessage = "Gagal mengirim file: " . htmlspecialchars($res['error'] ?? 'Periksa URL file.');
                $alertType = "danger";
            }
        }
    } elseif ($action === 'send_location') {
        $to = trim($_POST['to'] ?? '');
        $lat = (float)($_POST['latitude'] ?? 0);
        $lng = (float)($_POST['longitude'] ?? 0);
        $name = trim($_POST['location_name'] ?? '');
        $address = trim($_POST['address'] ?? '');

        if ($to && $lat && $lng) {
            $res = $adapter->sendLocation($to, $lat, $lng, $name, $address);
            if ($res['success']) {
                $alertMessage = "Berhasil mengirim Lokasi! ID: <strong class='font-mono'>" . htmlspecialchars($res['data']['idMessage'] ?? 'ok') . "</strong>";
                $alertType = "success";
            } else {
                $alertMessage = "Gagal mengirim lokasi: " . htmlspecialchars($res['error'] ?? 'Unknown error');
                $alertType = "danger";
            }
        }
    } elseif ($action === 'send_contact') {
        $to = trim($_POST['to'] ?? '');
        $cPhone = trim($_POST['contact_phone'] ?? '');
        $cName = trim($_POST['contact_name'] ?? '');

        if ($to && $cPhone) {
            $contactPayload = [
                'phoneIndex' => (int)preg_replace('/[^\d]/', '', $cPhone),
                'firstName' => $cName ?: 'Contact',
            ];
            $res = $adapter->sendContact($to, $contactPayload);
            if ($res['success']) {
                $alertMessage = "Berhasil mengirim Kontak! ID: <strong class='font-mono'>" . htmlspecialchars($res['data']['idMessage'] ?? 'ok') . "</strong>";
                $alertType = "success";
            } else {
                $alertMessage = "Gagal mengirim kontak: " . htmlspecialchars($res['error'] ?? 'Unknown error');
                $alertType = "danger";
            }
        }
    } elseif ($action === 'forward_messages') {
        $to = trim($_POST['to'] ?? '');
        $fromChat = trim($_POST['from_chat'] ?? '');
        $msgId = trim($_POST['message_id'] ?? '');

        if ($to && $fromChat && $msgId) {
            $res = $adapter->forwardMessages($to, $fromChat, [$msgId]);
            if ($res['success']) {
                $alertMessage = "Berhasil meneruskan pesan!";
                $alertType = "success";
            } else {
                $alertMessage = "Gagal meneruskan pesan: " . htmlspecialchars($res['error'] ?? 'Unknown error');
                $alertType = "danger";
            }
        }
    }
}
?>

<div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-3">
    <div>
        <h2 class="fw-bold mb-1" style="letter-spacing: -0.5px;">📤 Pengirim Pesan & Media (Sending API)</h2>
        <p class="text-muted mb-0">Kirim teks, jajak pendapat (poll), file media via URL, lokasi, kontak, dan terusan pesan ke WhatsApp.</p>
    </div>
</div>

<?php if (!empty($alertMessage)): ?>
    <div class="alert alert-<?= $alertType ?> border-0 shadow-sm rounded-4 mb-4 alert-dismissible fade show" role="alert">
        <i class="fa-solid fa-circle-info me-2"></i> <?= $alertMessage ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
<?php endif; ?>

<!-- Tabs Navigation for Sending Tools -->
<ul class="nav nav-pills mb-4 gap-2 bg-white p-2 rounded-4 shadow-sm border" id="sendingTabs" role="tablist">
    <li class="nav-item" role="presentation">
        <button class="nav-link active fw-bold rounded-3" id="text-tab" data-bs-toggle="tab" data-bs-target="#tab-text" type="button"><i class="fa-solid fa-paper-plane me-2"></i> Pesan Teks</button>
    </li>
    <li class="nav-item" role="presentation">
        <button class="nav-link fw-bold rounded-3" id="poll-tab" data-bs-toggle="tab" data-bs-target="#tab-poll" type="button"><i class="fa-solid fa-square-poll-vertical me-2"></i> Poll / Jajak Pendapat</button>
    </li>
    <li class="nav-item" role="presentation">
        <button class="nav-link fw-bold rounded-3" id="media-tab" data-bs-toggle="tab" data-bs-target="#tab-media" type="button"><i class="fa-solid fa-file-arrow-up me-2"></i> File & Media URL</button>
    </li>
    <li class="nav-item" role="presentation">
        <button class="nav-link fw-bold rounded-3" id="location-tab" data-bs-toggle="tab" data-bs-target="#tab-location" type="button"><i class="fa-solid fa-location-dot me-2"></i> Lokasi (GPS)</button>
    </li>
    <li class="nav-item" role="presentation">
        <button class="nav-link fw-bold rounded-3" id="contact-tab" data-bs-toggle="tab" data-bs-target="#tab-contact" type="button"><i class="fa-solid fa-address-card me-2"></i> Kartu Kontak</button>
    </li>
    <li class="nav-item" role="presentation">
        <button class="nav-link fw-bold rounded-3" id="forward-tab" data-bs-toggle="tab" data-bs-target="#tab-forward" type="button"><i class="fa-solid fa-share me-2"></i> Teruskan Pesan</button>
    </li>
</ul>

<div class="tab-content" id="sendingTabsContent">
    <!-- TAB 1: Send Message -->
    <div class="tab-pane fade show active" id="tab-text" role="tabpanel">
        <div class="card-modern p-4">
            <h5 class="fw-bold mb-3"><i class="fa-solid fa-message text-success me-2"></i> SendMessage (Kirim Pesan Teks)</h5>
            <form method="POST" action="">
                <input type="hidden" name="action" value="send_text">
                <div class="mb-3">
                    <div class="d-flex justify-content-between align-items-center mb-1">
                        <label class="form-label small fw-bold mb-0">Nomor Tujuan / Chat ID</label>
                        <?php if (!empty($usersList)): ?>
                            <select class="form-select form-select-sm w-auto font-mono py-0 small" onchange="document.getElementById('toTextPhone').value=this.value;">
                                <option value="">-- Pilih dari Contact User DB --</option>
                                <?php foreach ($usersList as $u): ?>
                                    <option value="<?= htmlspecialchars($u['phone_number']) ?>"><?= htmlspecialchars($u['name'] ?: $u['phone_number']) ?> (<?= htmlspecialchars($u['phone_number']) ?>)</option>
                                <?php endforeach; ?>
                            </select>
                        <?php endif; ?>
                    </div>
                    <input type="text" id="toTextPhone" name="to" class="form-control font-mono rounded-3" placeholder="Contoh: 628123456789 atau 628123456789@c.us" required>
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-bold">Isi Pesan Teks</label>
                    <textarea name="message" class="form-control rounded-3" rows="4" placeholder="Halo! Ini pesan teks otomatis dari ROBSCORS AI..." required></textarea>
                </div>
                <button type="submit" class="btn btn-success fw-bold px-4 py-2 rounded-3 shadow-sm">
                    <i class="fa-solid fa-paper-plane me-2"></i> Kirim Pesan Teks
                </button>
            </form>
        </div>
    </div>

    <!-- TAB 2: Send Poll -->
    <div class="tab-pane fade" id="tab-poll" role="tabpanel">
        <div class="card-modern p-4">
            <h5 class="fw-bold mb-3"><i class="fa-solid fa-list-check text-primary me-2"></i> SendPoll (Kirim Jajak Pendapat / Voting)</h5>
            <form method="POST" action="">
                <input type="hidden" name="action" value="send_poll">
                <div class="mb-3">
                    <label class="form-label small fw-bold">Nomor Tujuan / Chat ID</label>
                    <input type="text" name="to" class="form-control font-mono rounded-3" placeholder="628123456789" required>
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-bold">Pertanyaan Poll</label>
                    <input type="text" name="message" class="form-control rounded-3" placeholder="Apakah Anda puas dengan layanan kami?" required>
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-bold">Opsi Jawaban (1 opsi per baris)</label>
                    <textarea name="options" class="form-control rounded-3 font-mono" rows="4" placeholder="Sangat Puas&#10;Cukup Puas&#10;Perlu Perbaikan" required></textarea>
                </div>
                <div class="form-check mb-4">
                    <input class="form-check-input" type="checkbox" name="multiple" id="multiplePoll">
                    <label class="form-check-label small fw-bold" for="multiplePoll">Izinkan memilih lebih dari 1 opsi (Multiple Choice)</label>
                </div>
                <button type="submit" class="btn btn-primary fw-bold px-4 py-2 rounded-3 shadow-sm">
                    <i class="fa-solid fa-square-poll-vertical me-2"></i> Kirim Jajak Pendapat
                </button>
            </form>
        </div>
    </div>

    <!-- TAB 3: Send File By URL -->
    <div class="tab-pane fade" id="tab-media" role="tabpanel">
        <div class="card-modern p-4">
            <h5 class="fw-bold mb-3"><i class="fa-solid fa-file-image text-warning me-2"></i> SendFileByUrl (Kirim Foto, Video, Audio, Dokumen)</h5>
            <form method="POST" action="">
                <input type="hidden" name="action" value="send_file_url">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label small fw-bold">Nomor Tujuan / Chat ID</label>
                        <input type="text" name="to" class="form-control font-mono rounded-3" placeholder="628123456789" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-bold">Nama File (disertai ekstensi)</label>
                        <input type="text" name="file_name" class="form-control font-mono rounded-3" placeholder="brosur.pdf / gambar.jpg">
                    </div>
                    <div class="col-12">
                        <label class="form-label small fw-bold">URL Publik File Media</label>
                        <input type="url" name="url_file" class="form-control font-mono rounded-3" placeholder="https://example.com/files/brosur.pdf" required>
                    </div>
                    <div class="col-12">
                        <label class="form-label small fw-bold">Caption / Teks Keterangan (Opsional)</label>
                        <input type="text" name="caption" class="form-control rounded-3" placeholder="Silakan unduh dokumen berikut...">
                    </div>
                </div>
                <button type="submit" class="btn btn-warning text-dark fw-bold px-4 py-2 rounded-3 shadow-sm mt-3">
                    <i class="fa-solid fa-file-arrow-up me-2"></i> Kirim Media via URL
                </button>
            </form>
        </div>
    </div>

    <!-- TAB 4: Send Location -->
    <div class="tab-pane fade" id="tab-location" role="tabpanel">
        <div class="card-modern p-4">
            <h5 class="fw-bold mb-3"><i class="fa-solid fa-map-location-dot text-danger me-2"></i> SendLocation (Kirim Koordinat Lokasi)</h5>
            <form method="POST" action="">
                <input type="hidden" name="action" value="send_location">
                <div class="row g-3">
                    <div class="col-md-12">
                        <label class="form-label small fw-bold">Nomor Tujuan / Chat ID</label>
                        <input type="text" name="to" class="form-control font-mono rounded-3" placeholder="628123456789" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-bold">Latitude (Garis Lintang)</label>
                        <input type="text" name="latitude" class="form-control font-mono rounded-3" placeholder="-6.200000" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-bold">Longitude (Garis Bujur)</label>
                        <input type="text" name="longitude" class="form-control font-mono rounded-3" placeholder="106.816666" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-bold">Nama Tempat (Opsional)</label>
                        <input type="text" name="location_name" class="form-control rounded-3" placeholder="Kantor ROBSCORS AI">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-bold">Alamat Lengkap (Opsional)</label>
                        <input type="text" name="address" class="form-control rounded-3" placeholder="Jl. Jendral Sudirman No. 12, Jakarta">
                    </div>
                </div>
                <button type="submit" class="btn btn-danger fw-bold px-4 py-2 rounded-3 shadow-sm mt-3">
                    <i class="fa-solid fa-location-dot me-2"></i> Kirim Lokasi
                </button>
            </form>
        </div>
    </div>

    <!-- TAB 5: Send Contact -->
    <div class="tab-pane fade" id="tab-contact" role="tabpanel">
        <div class="card-modern p-4">
            <h5 class="fw-bold mb-3"><i class="fa-solid fa-id-badge text-info me-2"></i> SendContact (Kirim Kartu Kontak vCard)</h5>
            <form method="POST" action="">
                <input type="hidden" name="action" value="send_contact">
                <div class="row g-3">
                    <div class="col-md-12">
                        <label class="form-label small fw-bold">Nomor Penerima</label>
                        <input type="text" name="to" class="form-control font-mono rounded-3" placeholder="628123456789" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-bold">Nama Kontak yang Dikirim</label>
                        <input type="text" name="contact_name" class="form-control rounded-3" placeholder="Budi Santoso (Customer Service)" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-bold">Nomor HP Kontak</label>
                        <input type="text" name="contact_phone" class="form-control font-mono rounded-3" placeholder="628987654321" required>
                    </div>
                </div>
                <button type="submit" class="btn btn-info text-white fw-bold px-4 py-2 rounded-3 shadow-sm mt-3">
                    <i class="fa-solid fa-address-card me-2"></i> Kirim Kartu Kontak
                </button>
            </form>
        </div>
    </div>

    <!-- TAB 6: Forward Messages -->
    <div class="tab-pane fade" id="tab-forward" role="tabpanel">
        <div class="card-modern p-4">
            <h5 class="fw-bold mb-3"><i class="fa-solid fa-share-nodes text-purple me-2" style="color: var(--accent-purple);"></i> ForwardMessages (Terkaskan Pesan)</h5>
            <form method="POST" action="">
                <input type="hidden" name="action" value="forward_messages">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label small fw-bold">Chat ID Asal (Pesan Ditemukan)</label>
                        <input type="text" name="from_chat" class="form-control font-mono rounded-3" placeholder="62811111111@c.us" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-bold">Nomor Tujuan Terusan</label>
                        <input type="text" name="to" class="form-control font-mono rounded-3" placeholder="62822222222@c.us" required>
                    </div>
                    <div class="col-12">
                        <label class="form-label small fw-bold">ID Pesan (Message ID)</label>
                        <input type="text" name="message_id" class="form-control font-mono rounded-3" placeholder="BAE5F1234567890" required>
                    </div>
                </div>
                <button type="submit" class="btn btn-dark fw-bold px-4 py-2 rounded-3 shadow-sm mt-3">
                    <i class="fa-solid fa-share me-2"></i> Teruskan Pesan
                </button>
            </form>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/footer.php'; ?>
