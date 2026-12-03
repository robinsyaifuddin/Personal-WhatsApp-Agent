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
$avatarResult = null;
$partnerResult = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'get_avatar') {
        $cId = trim($_POST['chat_id'] ?? '');
        if ($cId) {
            $res = $adapter->getAvatar($cId);
            if ($res['success'] && !empty($res['data']['urlAvatar'])) {
                $avatarResult = $res['data']['urlAvatar'];
                $alertMessage = "Berhasil mendapatkan URL Avatar foto profil!";
                $alertType = "success";
            } else {
                $alertMessage = "Gagal mengambil avatar / foto profil privat: " . htmlspecialchars($res['error'] ?? 'Avatar tidak ditemukan');
                $alertType = "warning";
            }
        }
    } elseif ($action === 'delete_message') {
        $cId = trim($_POST['chat_id'] ?? '');
        $mId = trim($_POST['message_id'] ?? '');
        if ($cId && $mId) {
            $res = $adapter->deleteMessage($cId, $mId);
            if ($res['success']) {
                $alertMessage = "Berhasil menghapus pesan ID: <strong class='font-mono'>" . htmlspecialchars($mId) . "</strong>";
                $alertType = "success";
            } else {
                $alertMessage = "Gagal menghapus pesan: " . htmlspecialchars($res['error'] ?? 'Unknown error');
                $alertType = "danger";
            }
        }
    } elseif ($action === 'archive_chat') {
        $cId = trim($_POST['chat_id'] ?? '');
        if ($cId) {
            $res = $adapter->archiveChat($cId);
            if ($res['success']) {
                $alertMessage = "Berhasil mengarsip obrolan " . htmlspecialchars($cId);
                $alertType = "success";
            } else {
                $alertMessage = "Gagal mengarsip chat: " . htmlspecialchars($res['error'] ?? 'Unknown error');
                $alertType = "danger";
            }
        }
    } elseif ($action === 'create_product') {
        $name = trim($_POST['name'] ?? '');
        $price = (float)($_POST['price'] ?? 0);
        $desc = trim($_POST['description'] ?? '');
        $imageUrl = trim($_POST['image_url'] ?? '');

        if ($name && $price) {
            $payload = [
                'name' => $name,
                'price' => $price,
                'currency' => 'IDR',
                'description' => $desc,
                'media' => !empty($imageUrl) ? ['images' => [['url' => $imageUrl]]] : null
            ];
            $res = $adapter->createProduct($payload);
            if ($res['success']) {
                $alertMessage = "Berhasil membuat produk di katalog WhatsApp Bisnis!";
                $alertType = "success";
            } else {
                $alertMessage = "Gagal membuat produk: " . htmlspecialchars($res['error'] ?? 'Memerlukan akun WhatsApp Business');
                $alertType = "danger";
            }
        }
    } elseif ($action === 'get_partner_instances') {
        $pToken = trim($_POST['partner_token'] ?? '');
        if ($pToken) {
            $res = $adapter->getPartnerInstances($pToken);
            if ($res['success']) {
                $partnerResult = $res['data'];
                $alertMessage = "Berhasil mengambil daftar instance partner!";
                $alertType = "success";
            } else {
                $alertMessage = "Gagal mengambil instance partner: " . htmlspecialchars($res['error'] ?? 'Token Partner tidak valid');
                $alertType = "danger";
            }
        }
    }
}

// Fetch Active Products Catalogue
$productsRes = $adapter->getProducts();
$productsList = $productsRes['data']['products'] ?? [];
?>

<div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-3">
    <div>
        <h2 class="fw-bold mb-1" style="letter-spacing: -0.5px;">🛠️ Utilitas, Katalog & Partner API (Services & Catalogs)</h2>
        <p class="text-muted mb-0">Layanan obrolan utilitas (avatar, hapus pesan, arsip chat), katalog produk bisnis, dan manajemen partner API.</p>
    </div>
</div>

<?php if (!empty($alertMessage)): ?>
    <div class="alert alert-<?= $alertType ?> border-0 shadow-sm rounded-4 mb-4 alert-dismissible fade show" role="alert">
        <i class="fa-solid fa-circle-info me-2"></i> <?= $alertMessage ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
<?php endif; ?>

<div class="row g-4 mb-4">
    <!-- Service Tools Card -->
    <div class="col-lg-6">
        <div class="card-modern p-4 h-100">
            <h5 class="fw-bold mb-3"><i class="fa-solid fa-wrench text-primary me-2"></i> Utilitas Service Methods</h5>

            <!-- Get Avatar Form -->
            <form method="POST" action="" class="p-3 bg-light rounded-4 border mb-4">
                <input type="hidden" name="action" value="get_avatar">
                <label class="form-label small fw-bold"><i class="fa-solid fa-user-circle me-1"></i> Ambil Foto Avatar (GetAvatar)</label>
                <div class="input-group">
                    <input type="text" name="chat_id" class="form-control font-mono" placeholder="628123456789" required>
                    <button type="submit" class="btn btn-primary fw-bold">Ambil Avatar</button>
                </div>
                <?php if ($avatarResult): ?>
                    <div class="mt-3 text-center">
                        <img src="<?= htmlspecialchars($avatarResult) ?>" class="rounded-circle shadow-sm border p-1" style="width: 90px; height: 90px; object-fit: cover;">
                        <small class="d-block text-muted font-mono mt-1 text-truncate" style="max-width: 100%;"><?= htmlspecialchars($avatarResult) ?></small>
                    </div>
                <?php endif; ?>
            </form>

            <!-- Delete Message Form -->
            <form method="POST" action="" class="p-3 bg-light rounded-4 border mb-4" onsubmit="return confirm('Hapus pesan ini dari WhatsApp?');">
                <input type="hidden" name="action" value="delete_message">
                <label class="form-label small fw-bold text-danger"><i class="fa-solid fa-trash me-1"></i> Hapus Pesan Terkirim (DeleteMessage)</label>
                <div class="row g-2">
                    <div class="col-md-6">
                        <input type="text" name="chat_id" class="form-control font-mono small" placeholder="Nomor Chat ID" required>
                    </div>
                    <div class="col-md-6">
                        <input type="text" name="message_id" class="form-control font-mono small" placeholder="ID Pesan (BAE5...)" required>
                    </div>
                    <div class="col-12">
                        <button type="submit" class="btn btn-outline-danger w-100 fw-bold rounded-3 btn-sm py-2">
                            Hapus Pesan untuk Semua Orang
                        </button>
                    </div>
                </div>
            </form>

            <!-- Archive Chat Form -->
            <form method="POST" action="" class="row g-2">
                <input type="hidden" name="action" value="archive_chat">
                <div class="col-sm-8">
                    <input type="text" name="chat_id" class="form-control font-mono rounded-3" placeholder="628123456789" required>
                </div>
                <div class="col-sm-4">
                    <button type="submit" class="btn btn-secondary fw-bold w-100 rounded-3">
                        Archive Chat
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Catalogue Products Card -->
    <div class="col-lg-6">
        <div class="card-modern p-4 h-100">
            <h5 class="fw-bold mb-3"><i class="fa-solid fa-store text-success me-2"></i> Katalog Produk WhatsApp Bisnis</h5>

            <!-- Add Product Form -->
            <form method="POST" action="" class="mb-4">
                <input type="hidden" name="action" value="create_product">
                <div class="row g-2">
                    <div class="col-md-7">
                        <input type="text" name="name" class="form-control rounded-3" placeholder="Nama Produk" required>
                    </div>
                    <div class="col-md-5">
                        <input type="number" name="price" class="form-control font-mono rounded-3" placeholder="Harga (IDR)" required>
                    </div>
                    <div class="col-12">
                        <input type="url" name="image_url" class="form-control font-mono rounded-3" placeholder="URL Foto Produk (https://...)">
                    </div>
                    <div class="col-12">
                        <textarea name="description" class="form-control rounded-3" rows="2" placeholder="Deskripsi singkat produk..."></textarea>
                    </div>
                    <div class="col-12">
                        <button type="submit" class="btn btn-success fw-bold w-100 rounded-3 shadow-sm">
                            <i class="fa-solid fa-plus me-1"></i> Tambahkan ke Katalog Produk
                        </button>
                    </div>
                </div>
            </form>

            <!-- Products List Preview -->
            <h6 class="fw-bold mb-2">Daftar Produk Terpasang</h6>
            <div class="table-responsive" style="max-height: 200px; overflow-y: auto;">
                <table class="table table-sm table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Nama Produk</th>
                            <th>Harga</th>
                            <th>ID Produk</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($productsList)): ?>
                            <tr>
                                <td colspan="3" class="text-center py-3 text-muted small">Belum ada produk di katalog akun ini.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($productsList as $p): ?>
                                <tr>
                                    <td class="fw-bold small"><?= htmlspecialchars($p['name'] ?? '-') ?></td>
                                    <td class="font-mono small text-success">Rp <?= number_format($p['price'] ?? 0) ?></td>
                                    <td class="font-mono small text-muted"><?= htmlspecialchars($p['id'] ?? '-') ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- Partner API Card Row -->
<div class="card-modern p-4 mb-4">
    <h5 class="fw-bold mb-3"><i class="fa-solid fa-handshake text-purple me-2" style="color: var(--accent-purple);"></i> Partners API (Manajemen Instance Partner)</h5>
    <p class="small text-muted mb-3">Kelola dan inspeksi seluruh instance yang terdaftar pada Kunci Partner (Partner Key) GREEN-API Anda.</p>

    <form method="POST" action="" class="row g-2 mb-3">
        <input type="hidden" name="action" value="get_partner_instances">
        <div class="col-md-9">
            <input type="text" name="partner_token" class="form-control font-mono rounded-3" placeholder="Masukkan Partner Token Key" required>
        </div>
        <div class="col-md-3">
            <button type="submit" class="btn btn-dark fw-bold w-100 rounded-3">
                <i class="fa-solid fa-key me-1"></i> Tarik Instances Partner
            </button>
        </div>
    </form>

    <?php if (!empty($partnerResult)): ?>
        <div class="p-3 bg-light rounded-4 border">
            <pre class="font-mono small mb-0" style="max-height: 250px; overflow-y: auto;"><?= htmlspecialchars(json_encode($partnerResult, JSON_PRETTY_PRINT)) ?></pre>
        </div>
    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/footer.php'; ?>
