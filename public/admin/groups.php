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
$groupDetail = null;
$contactDetail = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'create_group') {
        $gName = trim($_POST['group_name'] ?? '');
        $rawPhones = explode(',', $_POST['participants'] ?? '');
        $phones = array_filter(array_map('trim', $rawPhones));

        if ($gName && !empty($phones)) {
            $res = $adapter->createGroup($gName, $phones);
            if ($res['success']) {
                $chatId = $res['data']['chatId'] ?? '';
                $alertMessage = "Berhasil membuat grup WhatsApp! Group ID: <strong class='font-mono'>" . htmlspecialchars($chatId) . "</strong>";
                $alertType = "success";
            } else {
                $alertMessage = "Gagal membuat grup: " . htmlspecialchars($res['error'] ?? 'Unknown error');
                $alertType = "danger";
            }
        }
    } elseif ($action === 'get_group_data') {
        $gId = trim($_POST['group_id'] ?? '');
        if ($gId) {
            $res = $adapter->getGroupData($gId);
            if ($res['success']) {
                $groupDetail = $res['data'];
                $alertMessage = "Berhasil mengambil data grup untuk ID: <strong class='font-mono'>" . htmlspecialchars($gId) . "</strong>";
                $alertType = "success";
            } else {
                $alertMessage = "Gagal mengambil data grup: " . htmlspecialchars($res['error'] ?? 'Grup tidak ditemukan');
                $alertType = "danger";
            }
        }
    } elseif ($action === 'get_contact_info') {
        $cId = trim($_POST['chat_id'] ?? '');
        if ($cId) {
            $res = $adapter->getContactInfo($cId);
            if ($res['success']) {
                $contactDetail = $res['data'];
                $alertMessage = "Berhasil mengambil data kontak real (GetContactInfo) untuk: <strong class='font-mono'>" . htmlspecialchars($cId) . "</strong>";
                $alertType = "success";
            } else {
                $alertMessage = "Gagal mengambil info kontak: " . htmlspecialchars($res['error'] ?? 'Kontak tidak ditemukan');
                $alertType = "danger";
            }
        }
    } elseif ($action === 'add_participant') {
        $gId = trim($_POST['group_id'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        if ($gId && $phone) {
            $res = $adapter->addGroupParticipant($gId, $phone);
            if ($res['success']) {
                $alertMessage = "Berhasil menambahkan anggota +" . htmlspecialchars($phone) . " ke grup!";
                $alertType = "success";
            } else {
                $alertMessage = "Gagal menambah anggota: " . htmlspecialchars($res['error'] ?? 'Unknown error');
                $alertType = "danger";
            }
        }
    } elseif ($action === 'remove_participant') {
        $gId = trim($_POST['group_id'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        if ($gId && $phone) {
            $res = $adapter->removeGroupParticipant($gId, $phone);
            if ($res['success']) {
                $alertMessage = "Berhasil mengeluarkan anggota +" . htmlspecialchars($phone) . " dari grup!";
                $alertType = "warning";
            } else {
                $alertMessage = "Gagal mengeluarkan anggota: " . htmlspecialchars($res['error'] ?? 'Unknown error');
                $alertType = "danger";
            }
        }
    } elseif ($action === 'set_admin') {
        $gId = trim($_POST['group_id'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        if ($gId && $phone) {
            $res = $adapter->setGroupAdmin($gId, $phone);
            if ($res['success']) {
                $alertMessage = "Berhasil mengangkat +" . htmlspecialchars($phone) . " menjadi Admin Grup!";
                $alertType = "success";
            } else {
                $alertMessage = "Gagal mengangkat admin: " . htmlspecialchars($res['error'] ?? 'Unknown error');
                $alertType = "danger";
            }
        }
    } elseif ($action === 'leave_group') {
        $gId = trim($_POST['group_id'] ?? '');
        if ($gId) {
            $res = $adapter->leaveGroup($gId);
            if ($res['success']) {
                $alertMessage = "Berhasil keluar dari grup " . htmlspecialchars($gId);
                $alertType = "warning";
            } else {
                $alertMessage = "Gagal keluar grup: " . htmlspecialchars($res['error'] ?? 'Unknown error');
                $alertType = "danger";
            }
        }
    } elseif ($action === 'check_whatsapp') {
        $phone = trim($_POST['phone'] ?? '');
        if ($phone) {
            $res = $adapter->checkWhatsapp($phone);
            if ($res['success'] && isset($res['data']['existsWhatsapp'])) {
                $exists = $res['data']['existsWhatsapp'] ? 'TERDAFTAR' : 'TIDAK TERDAFTAR';
                $badge = $res['data']['existsWhatsapp'] ? 'success' : 'danger';
                $alertMessage = "Status Nomor +" . htmlspecialchars($phone) . ": <span class='badge bg-{$badge} fs-6'>" . $exists . "</span>";
                $alertType = $res['data']['existsWhatsapp'] ? 'success' : 'warning';
            } else {
                $alertMessage = "Gagal mengecek WhatsApp: " . htmlspecialchars($res['error'] ?? 'Nomor tidak valid');
                $alertType = "danger";
            }
        }
    } elseif ($action === 'add_contact') {
        $phone = trim($_POST['phone'] ?? '');
        $name = trim($_POST['name'] ?? '');
        if ($phone) {
            $res = $adapter->addContact($phone, $name);
            if ($res['success']) {
                $alertMessage = "Berhasil menyimpan kontak baru +" . htmlspecialchars($phone);
                $alertType = "success";
            } else {
                $alertMessage = "Gagal menyimpan kontak: " . htmlspecialchars($res['error'] ?? 'Unknown error');
                $alertType = "danger";
            }
        }
    }
}

// Fetch Real Contacts List via GREEN-API getContacts()
$contactsRes = $adapter->getContacts();
$contactsList = $contactsRes['data'] ?? [];
?>

<div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-3">
    <div>
        <h2 class="fw-bold mb-1" style="letter-spacing: -0.5px;">👥 Grup & Real Contacts (Groups & Contacts API)</h2>
        <p class="text-muted mb-0">Inspeksi kontak terdaftar real di GREEN-API, foto avatar, bio WA, serta kelola grup obrolan & admin.</p>
    </div>
</div>

<?php if (!empty($alertMessage)): ?>
    <div class="alert alert-<?= $alertType ?> border-0 shadow-sm rounded-4 mb-4 alert-dismissible fade show" role="alert">
        <i class="fa-solid fa-circle-info me-2"></i> <?= $alertMessage ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
<?php endif; ?>

<!-- Contact Inspector Modal / Preview Result -->
<?php if (!empty($contactDetail)): ?>
    <div class="card-modern p-4 mb-4" style="background: linear-gradient(135deg, #ffffff 0%, #ecfdf5 100%); border-color: #10b981;">
        <div class="d-flex align-items-center justify-content-between mb-3">
            <h5 class="fw-bold text-success mb-0"><i class="fa-solid fa-id-card me-2"></i> Real Contact Inspector Result (getContactInfo)</h5>
            <button type="button" class="btn-close" onclick="this.parentElement.parentElement.remove();"></button>
        </div>
        <div class="row align-items-center g-3">
            <div class="col-auto text-center">
                <?php if (!empty($contactDetail['avatar'])): ?>
                    <img src="<?= htmlspecialchars($contactDetail['avatar']) ?>" class="rounded-circle shadow border p-1" style="width: 84px; height: 84px; object-fit: cover;">
                <?php else: ?>
                    <div class="rounded-circle bg-success bg-opacity-10 text-success d-flex align-items-center justify-content-center fw-bold fs-2 shadow" style="width: 84px; height: 84px;">
                        <i class="fa-solid fa-user"></i>
                    </div>
                <?php endif; ?>
            </div>
            <div class="col">
                <h4 class="fw-extrabold text-dark mb-1"><?= htmlspecialchars($contactDetail['name'] ?? $contactDetail['contactName'] ?? 'No Name') ?></h4>
                <div class="font-mono text-primary fw-bold mb-1"><i class="fa-solid fa-phone me-1"></i> <?= htmlspecialchars($contactDetail['chatId'] ?? '-') ?></div>
                <p class="text-muted small mb-0"><i class="fa-solid fa-quote-left text-success me-1"></i> Bio/Status: "<?= htmlspecialchars($contactDetail['status'] ?? 'Tidak ada bio') ?>"</p>
            </div>
            <div class="col-md-auto d-flex gap-2">
                <a href="sending.php?to=<?= urlencode(explode('@', $contactDetail['chatId'] ?? '')[0]) ?>" class="btn btn-success fw-bold rounded-3">
                    <i class="fa-solid fa-paper-plane me-1"></i> Kirim WA
                </a>
                <a href="journals.php?chat_id=<?= urlencode(explode('@', $contactDetail['chatId'] ?? '')[0]) ?>" class="btn btn-outline-primary fw-bold rounded-3">
                    <i class="fa-solid fa-comments me-1"></i> Lihat Chat
                </a>
            </div>
        </div>
    </div>
<?php endif; ?>

<div class="row g-4 mb-4">
    <!-- Left Column: Group Actions -->
    <div class="col-lg-7">
        <!-- Create Group Card -->
        <div class="card-modern p-4 mb-4">
            <h5 class="fw-bold mb-3"><i class="fa-solid fa-people-group text-success me-2"></i> CreateGroup (Buat Grup Baru)</h5>
            <form method="POST" action="">
                <input type="hidden" name="action" value="create_group">
                <div class="mb-3">
                    <label class="form-label small fw-bold">Nama Grup WhatsApp</label>
                    <input type="text" name="group_name" class="form-control rounded-3" placeholder="Grup Diskusi AI" required>
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-bold">Nomor Anggota (pisahkan dengan koma)</label>
                    <input type="text" name="participants" class="form-control font-mono rounded-3" placeholder="628123456789, 628987654321" required>
                </div>
                <button type="submit" class="btn btn-success fw-bold px-4 py-2 rounded-3 shadow-sm">
                    <i class="fa-solid fa-plus me-2"></i> Buat Grup WhatsApp
                </button>
            </form>
        </div>

        <!-- Manage Group Card -->
        <div class="card-modern p-4">
            <h5 class="fw-bold mb-3"><i class="fa-solid fa-sliders text-success me-2"></i> Kelola & Inspect Grup</h5>
            
            <form method="POST" action="" class="row g-2 mb-4">
                <input type="hidden" name="action" value="get_group_data">
                <div class="col-sm-8">
                    <input type="text" name="group_id" class="form-control font-mono rounded-3" placeholder="ID Grup (misal: 120363049123456789@g.us)" required>
                </div>
                <div class="col-sm-4">
                    <button type="submit" class="btn btn-success text-white fw-bold w-100 rounded-3">
                        <i class="fa-solid fa-magnifying-glass me-1"></i> Inspect Group
                    </button>
                </div>
            </form>

            <?php if (!empty($groupDetail)): ?>
                <div class="p-3 bg-light rounded-4 border mb-4">
                    <h6 class="fw-bold text-dark mb-1"><?= htmlspecialchars($groupDetail['subject'] ?? 'Detail Grup') ?></h6>
                    <small class="text-muted font-mono d-block mb-2">ID: <?= htmlspecialchars($groupDetail['groupId'] ?? '-') ?></small>
                    <div class="d-flex gap-3 small">
                        <span><i class="fa-solid fa-users text-primary me-1"></i> <?= count($groupDetail['participants'] ?? []) ?> Anggota</span>
                        <span><i class="fa-solid fa-user-shield text-success me-1"></i> Owner: <?= htmlspecialchars($groupDetail['owner'] ?? '-') ?></span>
                    </div>
                </div>
            <?php endif; ?>

            <!-- Action Forms -->
            <div class="accordion" id="groupActionsAccordion">
                <div class="accordion-item border rounded-3 mb-2">
                    <h2 class="accordion-header">
                        <button class="accordion-button collapsed fw-bold" type="button" data-bs-toggle="collapse" data-bs-target="#acc-add">
                            <i class="fa-solid fa-user-plus text-success me-2"></i> Tambah / Keluarkan Peserta
                        </button>
                    </h2>
                    <div id="acc-add" class="accordion-collapse collapse">
                        <div class="accordion-body">
                            <form method="POST" action="" class="row g-2 mb-2">
                                <input type="hidden" name="action" value="add_participant">
                                <div class="col-md-6">
                                    <input type="text" name="group_id" class="form-control font-mono small" placeholder="ID Grup (xxxx@g.us)" required>
                                </div>
                                <div class="col-md-4">
                                    <input type="text" name="phone" class="form-control font-mono small" placeholder="No HP (628...)" required>
                                </div>
                                <div class="col-md-2">
                                    <button type="submit" class="btn btn-success btn-sm w-100 fw-bold py-2">Tambah</button>
                                </div>
                            </form>
                            <form method="POST" action="" class="row g-2">
                                <input type="hidden" name="action" value="remove_participant">
                                <div class="col-md-6">
                                    <input type="text" name="group_id" class="form-control font-mono small" placeholder="ID Grup (xxxx@g.us)" required>
                                </div>
                                <div class="col-md-4">
                                    <input type="text" name="phone" class="form-control font-mono small" placeholder="No HP (628...)" required>
                                </div>
                                <div class="col-md-2">
                                    <button type="submit" class="btn btn-danger btn-sm w-100 fw-bold py-2">Keluarkan</button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>

                <div class="accordion-item border rounded-3">
                    <h2 class="accordion-header">
                        <button class="accordion-button collapsed fw-bold" type="button" data-bs-toggle="collapse" data-bs-target="#acc-admin">
                            <i class="fa-solid fa-user-shield text-warning me-2"></i> Angkat Admin / Keluar Grup
                        </button>
                    </h2>
                    <div id="acc-admin" class="accordion-collapse collapse">
                        <div class="accordion-body">
                            <form method="POST" action="" class="row g-2 mb-2">
                                <input type="hidden" name="action" value="set_admin">
                                <div class="col-md-6">
                                    <input type="text" name="group_id" class="form-control font-mono small" placeholder="ID Grup" required>
                                </div>
                                <div class="col-md-4">
                                    <input type="text" name="phone" class="form-control font-mono small" placeholder="No HP Admin Baru" required>
                                </div>
                                <div class="col-md-2">
                                    <button type="submit" class="btn btn-warning text-dark btn-sm w-100 fw-bold py-2">Set Admin</button>
                                </div>
                            </form>
                            <form method="POST" action="" class="row g-2" onsubmit="return confirm('Keluar dari grup ini?');">
                                <input type="hidden" name="action" value="leave_group">
                                <div class="col-md-9">
                                    <input type="text" name="group_id" class="form-control font-mono small" placeholder="ID Grup yang ingin ditinggalkan" required>
                                </div>
                                <div class="col-md-3">
                                    <button type="submit" class="btn btn-outline-danger btn-sm w-100 fw-bold py-2">Leave Group</button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Right Column: Contacts & Real Contacts Directory -->
    <div class="col-lg-5">
        <!-- Check WhatsApp Validator Card -->
        <div class="card-modern p-4 mb-4">
            <h5 class="fw-bold mb-3"><i class="fa-solid fa-circle-check text-success me-2"></i> CheckWhatsapp (Validator Nomor)</h5>
            <form method="POST" action="" class="row g-2">
                <input type="hidden" name="action" value="check_whatsapp">
                <div class="col-sm-8">
                    <input type="text" name="phone" class="form-control font-mono rounded-3" placeholder="Contoh: 628123456789" required>
                </div>
                <div class="col-sm-4">
                    <button type="submit" class="btn btn-success fw-bold w-100 rounded-3">
                        Cek Nomor
                    </button>
                </div>
            </form>
        </div>

        <!-- Real Contacts Directory (getContacts & getContactInfo) -->
        <div class="card-modern p-4">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h5 class="fw-bold mb-0"><i class="fa-solid fa-address-book text-success me-2"></i> Real Contacts Directory</h5>
                <span class="badge bg-success font-mono"><?= count($contactsList) ?> Contacts</span>
            </div>
            
            <div class="mb-3">
                <input type="text" id="searchContactInput" class="form-control form-control-sm rounded-3 font-mono" placeholder="🔍 Cari nama atau nomor HP..." onkeyup="filterContactsTable()">
            </div>

            <div class="table-responsive" style="max-height: 380px; overflow-y: auto;">
                <table class="table table-sm table-hover align-middle mb-0" id="realContactsTable">
                    <thead class="table-light">
                        <tr>
                            <th>Nomor / ID</th>
                            <th>Nama</th>
                            <th class="text-end">Inspect</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($contactsList)): ?>
                            <tr>
                                <td colspan="3" class="text-center py-3 text-muted small">Belum ada kontak terdeteksi di instance.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($contactsList as $c): ?>
                                <tr>
                                    <td class="font-mono small text-dark">
                                        <?= htmlspecialchars($c['id'] ?? $c['phone'] ?? '-') ?>
                                    </td>
                                    <td class="fw-bold small text-dark">
                                        <?= htmlspecialchars($c['name'] ?? $c['contactName'] ?? 'No Name') ?>
                                    </td>
                                    <td class="text-end">
                                        <form method="POST" action="" class="d-inline">
                                            <input type="hidden" name="action" value="get_contact_info">
                                            <input type="hidden" name="chat_id" value="<?= htmlspecialchars($c['id'] ?? '') ?>">
                                            <button type="submit" class="btn btn-sm btn-outline-success py-0 px-2 font-mono" style="font-size: 0.75rem;" title="Inspect detail contact info">
                                                <i class="fa-solid fa-eye"></i> Detail
                                            </button>
                                        </form>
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

<script>
function filterContactsTable() {
    const input = document.getElementById("searchContactInput");
    const filter = input.value.toLowerCase();
    const table = document.getElementById("realContactsTable");
    const tr = table.getElementsByTagName("tr");

    for (let i = 1; i < tr.length; i++) {
        const tdId = tr[i].getElementsByTagName("td")[0];
        const tdName = tr[i].getElementsByTagName("td")[1];
        if (tdId || tdName) {
            const txtId = tdId ? (tdId.textContent || tdId.innerText) : "";
            const txtName = tdName ? (tdName.textContent || tdName.innerText) : "";
            if (txtId.toLowerCase().indexOf(filter) > -1 || txtName.toLowerCase().indexOf(filter) > -1) {
                tr[i].style.display = "";
            } else {
                tr[i].style.display = "none";
            }
        }
    }
}
</script>

<?php require_once __DIR__ . '/footer.php'; ?>
