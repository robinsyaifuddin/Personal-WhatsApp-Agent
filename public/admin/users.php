<?php
require_once __DIR__ . '/header.php';
require_once __DIR__ . '/../../vendor/autoload.php';

use ROBSCORS\Memory\DatabaseConnection;

$dbConfig = require __DIR__ . '/../../config/database.php';
$db = new DatabaseConnection($dbConfig);
$pdo = $db->getConnection();

$successMessage = '';
$errorMessage = '';

// Handle actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'add_user') {
        $phone = \ROBSCORS\Memory\UserRepository::normalizePhoneNumber(trim($_POST['phone_number'] ?? ''));
        $name = trim($_POST['name'] ?? '');
        if (empty($phone)) {
            $errorMessage = 'Nomor WhatsApp wajib diisi.';
        } else {
            try {
                $stmt = $pdo->prepare("INSERT INTO users (tenant_id, phone_number, name) VALUES (1, :phone, :name)");
                $stmt->execute(['phone' => $phone, 'name' => $name]);
                $successMessage = 'User baru berhasil ditambahkan!';
            } catch (\Exception $e) {
                $errorMessage = 'Gagal menambahkan user: ' . $e->getMessage();
            }
        }
    } elseif ($action === 'edit_user') {
        $userId = (int)($_POST['user_id'] ?? 0);
        $phone = \ROBSCORS\Memory\UserRepository::normalizePhoneNumber(trim($_POST['phone_number'] ?? ''));
        $name = trim($_POST['name'] ?? '');
        try {
            $stmt = $pdo->prepare("UPDATE users SET phone_number = :phone, name = :name WHERE id = :id AND tenant_id = 1");
            $stmt->execute(['phone' => $phone, 'name' => $name, 'id' => $userId]);
            $successMessage = 'Data user berhasil diperbarui!';
        } catch (\Exception $e) {
            $errorMessage = 'Gagal mengedit user: ' . $e->getMessage();
        }
    } elseif ($action === 'delete_user') {
        $userId = (int)($_POST['user_id'] ?? 0);
        try {
            $stmt = $pdo->prepare("DELETE FROM users WHERE id = :id AND tenant_id = 1");
            $stmt->execute(['id' => $userId]);
            $successMessage = 'User dan seluruh riwayat chat & memorinya berhasil dihapus!';
        } catch (\Exception $e) {
            $errorMessage = 'Gagal menghapus user: ' . $e->getMessage();
        }
    } elseif ($action === 'add_memory') {
        $userId = (int)($_POST['user_id'] ?? 0);
        $content = trim($_POST['content'] ?? '');
        $importance = $_POST['importance'] ?? 'medium';
        if (!empty($content)) {
            try {
                $stmt = $pdo->prepare("INSERT INTO memories (tenant_id, user_id, content, importance) VALUES (1, :user_id, :content, :importance)");
                $stmt->execute(['user_id' => $userId, 'content' => $content, 'importance' => $importance]);
                $successMessage = 'Memori pengguna berhasil ditambahkan!';
            } catch (\Exception $e) {
                $errorMessage = 'Gagal menambah memori: ' . $e->getMessage();
            }
        }
    } elseif ($action === 'delete_memory') {
        $memoryId = (int)($_POST['memory_id'] ?? 0);
        try {
            $stmt = $pdo->prepare("DELETE FROM memories WHERE id = :id AND tenant_id = 1");
            $stmt->execute(['id' => $memoryId]);
            $successMessage = 'Memori berhasil dihapus!';
        } catch (\Exception $e) {
            $errorMessage = 'Gagal menghapus memori: ' . $e->getMessage();
        }
    } elseif ($action === 'deduplicate_memories') {
        try {
            $memRepo = new \ROBSCORS\Memory\MemoryRepository($db);
            $deletedCount = $memRepo->deduplicateMemories();
            $successMessage = "Pembersihan memori ganda selesai! {$deletedCount} data memori duplikat berhasil dihapus.";
        } catch (\Exception $e) {
            $errorMessage = 'Gagal membersihkan memori ganda: ' . $e->getMessage();
        }
    } elseif ($action === 'toggle_whitelist') {
        try {
            $settingsRepo = new \ROBSCORS\Memory\SettingsRepository($db);
            $current = $settingsRepo->getAll(1)['enable_user_whitelist'] ?? '1';
            $newValue = ($current === '1' || $current === 'true') ? '0' : '1';
            $settingsRepo->set(1, 'enable_user_whitelist', $newValue);
            $successMessage = ($newValue === '1') 
                ? 'Mode Whitelist Pengguna (GREEN-API Shield) AKTIF! Hanya nomor di database ini yang bisa berinteraksi.' 
                : 'Mode Whitelist Pengguna NONAKTIF! Semua nomor baru akan otomatis diizinkan.';
        } catch (\Exception $e) {
            $errorMessage = 'Gagal mengubah status whitelist: ' . $e->getMessage();
        }
    } elseif ($action === 'save_test_phone') {
        try {
            $settingsRepo = new \ROBSCORS\Memory\SettingsRepository($db);
            $rawTest = trim($_POST['test_phone_number'] ?? '');
            $normalizedTest = \ROBSCORS\WhatsApp\QuotaGuard::normalize($rawTest);
            $settingsRepo->set(1, 'test_phone_number', $normalizedTest);
            $successMessage = $normalizedTest !== ''
                ? "Nomor Test (Slot #2) disimpan: {$normalizedTest}. Bot hanya melayani Owner + {$normalizedTest}."
                : 'Nomor Test dikosongkan. Bot kini hanya melayani nomor Owner utama saja.';
        } catch (\Exception $e) {
            $errorMessage = 'Gagal menyimpan nomor test: ' . $e->getMessage();
        }
    }
}

// Fetch current whitelist & QuotaGuard settings
$waConfig = require __DIR__ . '/../../config/whatsapp.php';
$settingsRepo = new \ROBSCORS\Memory\SettingsRepository($db);
$currentSettings = $settingsRepo->getAll(1);
$isWhitelistActive = ($currentSettings['enable_user_whitelist'] ?? '1') !== '0' && ($currentSettings['enable_user_whitelist'] ?? 'true') !== 'false';
$quotaGuard = \ROBSCORS\WhatsApp\QuotaGuard::fromConfigAndSettings($waConfig, $currentSettings);

// Search and filter
$search = trim($_GET['search'] ?? '');
$query = "
    SELECT u.*, 
           (SELECT COUNT(m.id) FROM messages m JOIN conversations c ON m.conversation_id = c.id WHERE c.user_id = u.id) as total_messages,
           (SELECT COUNT(mem.id) FROM memories mem WHERE mem.user_id = u.id) as total_memories
    FROM users u 
    WHERE u.tenant_id = 1
";
$params = [];

if (!empty($search)) {
    $query .= " AND (u.phone_number LIKE :search OR u.name LIKE :search)";
    $params['search'] = "%{$search}%";
}

$query .= " ORDER BY u.id DESC";
$stmt = $pdo->prepare($query);
$stmt->execute($params);
$users = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Handle viewing user transcripts or memories modal content
$viewUser = null;
$userMessages = [];
$userMemories = [];
if (isset($_GET['view_id'])) {
    $vId = (int)$_GET['view_id'];
    $stmt = $pdo->prepare("SELECT * FROM users WHERE id = :id AND tenant_id = 1");
    $stmt->execute(['id' => $vId]);
    $viewUser = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($viewUser) {
        // Fetch messages
        $stmtM = $pdo->prepare("
            SELECT m.* FROM messages m 
            JOIN conversations c ON m.conversation_id = c.id 
            WHERE c.user_id = :user_id 
            ORDER BY m.created_at ASC
        ");
        $stmtM->execute(['user_id' => $vId]);
        $userMessages = $stmtM->fetchAll(PDO::FETCH_ASSOC);

        // Fetch memories
        $stmtMem = $pdo->prepare("SELECT * FROM memories WHERE user_id = :user_id ORDER BY importance DESC, created_at DESC");
        $stmtMem->execute(['user_id' => $vId]);
        $userMemories = $stmtMem->fetchAll(PDO::FETCH_ASSOC);
    }
}
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h3 class="fw-bold mb-1"><i class="fa-solid fa-users text-success"></i> Kelola Pengguna WhatsApp</h3>
        <p class="text-muted mb-0">Daftar pengguna terdaftar di database agent, riwayat chat, dan memori AI.</p>
    </div>
    <div class="d-flex gap-2">
        <form method="POST" action="" class="d-inline">
            <input type="hidden" name="action" value="toggle_whitelist">
            <button type="submit" class="btn <?= $isWhitelistActive ? 'btn-success' : 'btn-outline-secondary' ?>" title="Klik untuk mengaktifkan/menonaktifkan filter nomor di database">
                <i class="fa-solid <?= $isWhitelistActive ? 'fa-shield-halved' : 'fa-shield' ?> me-1"></i> 
                Shield Kuota: <?= $isWhitelistActive ? 'AKTIF' : 'NONAKTIF' ?>
            </button>
        </form>
        <form method="POST" action="" class="d-inline" onsubmit="return confirm('Apakah Anda yakin ingin mendeteksi dan menghapus seluruh memori ganda di database?');">
            <input type="hidden" name="action" value="deduplicate_memories">
            <button type="submit" class="btn btn-outline-warning">
                <i class="fa-solid fa-broom me-1"></i> Bersihkan Memori
            </button>
        </form>
        <button type="button" class="btn btn-success" data-bs-toggle="modal" data-bs-target="#addUserModal">
            <i class="fa-solid fa-user-plus me-1"></i> Tambah Pengguna
        </button>
    </div>
</div>

<div class="alert <?= $isWhitelistActive ? 'alert-info border-info' : 'alert-warning border-warning' ?> rounded-4 shadow-sm mb-4" role="alert">
    <div class="d-flex align-items-center mb-3">
        <i class="fa-solid <?= $isWhitelistActive ? 'fa-shield-halved text-info' : 'fa-triangle-exclamation text-warning' ?> fs-3 me-3"></i>
        <div>
            <strong>GREEN-API Strict Quota Guard (<?= $quotaGuard->isStrict() ? 'Aktif — Maks 1 Owner + 1 Test' : 'Nonaktif' ?>):</strong>
            Bot hanya menerima &amp; mengirim ke Owner <code><?= htmlspecialchars($quotaGuard->getOwnerPhone()) ?></code>
            <?= $quotaGuard->getTestPhone() !== '' ? 'dan Nomor Test <code>' . htmlspecialchars($quotaGuard->getTestPhone()) . '</code>' : '(Nomor Test belum diisi)' ?>.
            Semua grup &amp; nomor lain otomatis diblokir agar kuota 3 chat/bulan Green-API aman.
        </div>
    </div>
    <form method="POST" action="" class="row g-2 align-items-center">
        <input type="hidden" name="action" value="save_test_phone">
        <div class="col-md-5">
            <input type="text" class="form-control form-control-sm font-monospace" name="test_phone_number"
                   placeholder="1 Nomor Test Opsional (misal: 6281234567890, kosongkan jika tidak perlu)"
                   value="<?= htmlspecialchars($quotaGuard->getTestPhone()) ?>">
        </div>
        <div class="col-md-auto">
            <button type="submit" class="btn btn-sm btn-dark fw-semibold">Simpan Slot Nomor Test</button>
        </div>
    </form>
</div>

<?php if ($successMessage): ?>
    <div class="alert alert-success alert-dismissible fade show mb-4" role="alert">
        <i class="fa-solid fa-circle-check me-2"></i> <?= htmlspecialchars($successMessage) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
<?php endif; ?>

<?php if ($errorMessage): ?>
    <div class="alert alert-danger alert-dismissible fade show mb-4" role="alert">
        <i class="fa-solid fa-triangle-exclamation me-2"></i> <?= htmlspecialchars($errorMessage) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
<?php endif; ?>

<!-- Search Card -->
<div class="card border-0 shadow-sm rounded-4 mb-4">
    <div class="card-body">
        <form method="GET" action="" class="row g-2 align-items-center">
            <div class="col-md-10">
                <input type="text" class="form-control" name="search" placeholder="Cari berdasarkan nomor WhatsApp atau nama..." value="<?= htmlspecialchars($search) ?>">
            </div>
            <div class="col-md-2">
                <button type="submit" class="btn btn-primary w-100"><i class="fa-solid fa-magnifying-glass me-1"></i> Cari</button>
            </div>
        </form>
    </div>
</div>

<!-- Table Card -->
<div class="card border-0 shadow-sm rounded-4">
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th class="ps-4">ID</th>
                        <th>Nomor WhatsApp</th>
                        <th>Nama Pengguna</th>
                        <th class="text-center">Total Pesan</th>
                        <th class="text-center">Memori Terimpan</th>
                        <th>Terdaftar</th>
                        <th class="text-end pe-4">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($users)): ?>
                        <tr>
                            <td colspan="7" class="text-center py-4 text-muted">Belum ada data pengguna yang ditemukan.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($users as $u): ?>
                            <tr>
                                <td class="ps-4 fw-semibold">#<?= $u['id'] ?></td>
                                <td>
                                    <span class="badge bg-light text-dark font-monospace border fs-6">
                                        <i class="fa-brands fa-whatsapp text-success me-1"></i><?= htmlspecialchars($u['phone_number']) ?>
                                    </span>
                                </td>
                                <td><?= htmlspecialchars($u['name'] ?: '-') ?></td>
                                <td class="text-center">
                                    <span class="badge bg-info text-dark rounded-pill"><?= $u['total_messages'] ?> pesan</span>
                                </td>
                                <td class="text-center">
                                    <span class="badge bg-secondary rounded-pill"><?= $u['total_memories'] ?> fakta</span>
                                </td>
                                <td><small class="text-muted"><?= date('d M Y, H:i', strtotime($u['created_at'])) ?></small></td>
                                <td class="text-end pe-4">
                                    <a href="users.php?view_id=<?= $u['id'] ?>" class="btn btn-sm btn-outline-primary me-1" title="Lihat Chat & Memori">
                                        <i class="fa-solid fa-eye"></i> Detail
                                    </a>
                                    <button class="btn btn-sm btn-outline-warning me-1" data-bs-toggle="modal" data-bs-target="#editModal<?= $u['id'] ?>" title="Edit User">
                                        <i class="fa-solid fa-pen"></i>
                                    </button>
                                    <form method="POST" action="" class="d-inline" onsubmit="return confirm('Apakah Anda yakin ingin menghapus user ini beserta seluruh histori chat dan memorinya?');">
                                        <input type="hidden" name="action" value="delete_user">
                                        <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
                                        <button type="submit" class="btn btn-sm btn-outline-danger" title="Hapus User">
                                            <i class="fa-solid fa-trash"></i>
                                        </button>
                                    </form>

                                    <!-- Modal Edit -->
                                    <div class="modal fade text-start" id="editModal<?= $u['id'] ?>" tabindex="-1">
                                        <div class="modal-dialog">
                                            <div class="modal-content">
                                                <form method="POST" action="">
                                                    <input type="hidden" name="action" value="edit_user">
                                                    <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
                                                    <div class="modal-header">
                                                        <h5 class="modal-title fw-bold">Edit User #<?= $u['id'] ?></h5>
                                                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                                    </div>
                                                    <div class="modal-body">
                                                        <div class="mb-3">
                                                            <label class="form-label">Nomor WhatsApp</label>
                                                            <input type="text" class="form-control" name="phone_number" value="<?= htmlspecialchars($u['phone_number']) ?>" required>
                                                        </div>
                                                        <div class="mb-3">
                                                            <label class="form-label">Nama Pengguna</label>
                                                            <input type="text" class="form-control" name="name" value="<?= htmlspecialchars($u['name'] ?: '') ?>">
                                                        </div>
                                                    </div>
                                                    <div class="modal-footer">
                                                        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button>
                                                        <button type="submit" class="btn btn-warning">Simpan Perubahan</button>
                                                    </div>
                                                </form>
                                            </div>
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
</div>

<!-- Modal Tambah User -->
<div class="modal fade" id="addUserModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST" action="">
                <input type="hidden" name="action" value="add_user">
                <div class="modal-header">
                    <h5 class="modal-title fw-bold">Tambah Pengguna Baru</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label">Nomor WhatsApp (Contoh: 62887437525303)</label>
                        <input type="text" class="form-control" name="phone_number" placeholder="628xxxxxxxxxx" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Nama Pengguna (Opsional)</label>
                        <input type="text" class="form-control" name="name" placeholder="Misal: Budi">
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-success">Tambah User</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Detail User View Section (if selected) -->
<?php if ($viewUser): ?>
<div class="mt-5">
    <div class="card border-0 shadow rounded-4">
        <div class="card-header bg-dark text-white p-3 rounded-top-4 d-flex justify-content-between align-items-center">
            <h5 class="mb-0">
                <i class="fa-brands fa-whatsapp text-success me-2"></i> 
                Detail User: <?= htmlspecialchars($viewUser['name'] ?: $viewUser['phone_number']) ?> (<?= htmlspecialchars($viewUser['phone_number']) ?>)
            </h5>
            <a href="users.php" class="btn btn-sm btn-outline-light"><i class="fa-solid fa-xmark"></i> Tutup</a>
        </div>
        <div class="card-body p-4">
            <ul class="nav nav-pills mb-4" id="userTab" role="tablist">
                <li class="nav-item" role="presentation">
                    <button class="nav-link active" id="chat-tab" data-bs-toggle="tab" data-bs-target="#chat-pane" type="button" role="tab">
                        <i class="fa-solid fa-comments me-2"></i> Riwayat Chat (<?= count($userMessages) ?>)
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link" id="memory-tab" data-bs-toggle="tab" data-bs-target="#memory-pane" type="button" role="tab">
                        <i class="fa-solid fa-brain me-2"></i> Memori AI (<?= count($userMemories) ?>)
                    </button>
                </li>
            </ul>

            <div class="tab-content" id="userTabContent">
                <!-- Chat Pane -->
                <div class="tab-pane fade show active" id="chat-pane" role="tabpanel">
                    <div class="bg-light p-3 rounded-3" style="max-height: 400px; overflow-y: auto;">
                        <?php if (empty($userMessages)): ?>
                            <p class="text-center text-muted py-4 mb-0">Belum ada riwayat pesan untuk pengguna ini.</p>
                        <?php else: ?>
                            <?php foreach ($userMessages as $msg): ?>
                                <div class="mb-3 d-flex <?= $msg['role'] === 'user' ? 'justify-content-start' : 'justify-content-end' ?>">
                                    <div class="p-3 rounded-3 shadow-sm <?= $msg['role'] === 'user' ? 'bg-white text-dark border' : 'bg-success text-white' ?>" style="max-width: 75%;">
                                        <div class="d-flex justify-content-between align-items-center mb-1 gap-3">
                                            <small class="fw-bold"><?= $msg['role'] === 'user' ? htmlspecialchars($viewUser['name'] ?: 'User') : 'AI Bot' ?></small>
                                            <small style="font-size: 0.75rem;" class="<?= $msg['role'] === 'user' ? 'text-muted' : 'text-white-50' ?>">
                                                <?= date('H:i, d M Y', strtotime($msg['created_at'])) ?>
                                            </small>
                                        </div>
                                        <p class="mb-0 text-break" style="white-space: pre-wrap;"><?= htmlspecialchars($msg['content']) ?></p>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Memory Pane -->
                <div class="tab-pane fade" id="memory-pane" role="tabpanel">
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <h6 class="fw-bold mb-0">Fakta / Catatan Memori Pengguna</h6>
                        <button class="btn btn-sm btn-outline-success" data-bs-toggle="modal" data-bs-target="#addMemoryModal">
                            <i class="fa-solid fa-plus me-1"></i> Tambah Memori Manual
                        </button>
                    </div>

                    <?php if (empty($userMemories)): ?>
                        <p class="text-muted text-center py-4">Belum ada fakta memori yang tersimpan untuk pengguna ini.</p>
                    <?php else: ?>
                        <div class="list-group">
                            <?php foreach ($userMemories as $mem): ?>
                                <div class="list-group-item d-flex justify-content-between align-items-center p-3">
                                    <div>
                                        <span class="badge bg-<?= $mem['importance'] === 'high' ? 'danger' : ($mem['importance'] === 'medium' ? 'warning text-dark' : 'info text-dark') ?> me-2">
                                            <?= strtoupper($mem['importance']) ?>
                                        </span>
                                        <span><?= htmlspecialchars($mem['content']) ?></span>
                                        <div class="text-muted mt-1" style="font-size: 0.8rem;">
                                            Disimpan pada: <?= date('d M Y, H:i', strtotime($mem['created_at'])) ?>
                                        </div>
                                    </div>
                                    <form method="POST" action="" onsubmit="return confirm('Hapus memori ini?');">
                                        <input type="hidden" name="action" value="delete_memory">
                                        <input type="hidden" name="memory_id" value="<?= $mem['id'] ?>">
                                        <button type="submit" class="btn btn-sm btn-outline-danger">
                                            <i class="fa-solid fa-trash"></i>
                                        </button>
                                    </form>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Modal Tambah Memori -->
<div class="modal fade" id="addMemoryModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST" action="">
                <input type="hidden" name="action" value="add_memory">
                <input type="hidden" name="user_id" value="<?= $viewUser['id'] ?>">
                <div class="modal-header">
                    <h5 class="modal-title fw-bold">Tambah Memori Manual</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label">Fakta / Informasi Memori</label>
                        <textarea class="form-control" name="content" rows="3" placeholder="Misal: Pengguna menyukai kopi hitam tanpa gula" required></textarea>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Tingkat Kepentingan (Importance)</label>
                        <select class="form-select" name="importance">
                            <option value="low">Low (Rendah)</option>
                            <option value="medium" selected>Medium (Sedang)</option>
                            <option value="high">High (Tinggi/Penting)</option>
                        </select>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-success">Simpan Memori</button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>

<?php require_once __DIR__ . '/footer.php'; ?>
