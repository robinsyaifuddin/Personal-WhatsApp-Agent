<?php
date_default_timezone_set('Asia/Jakarta');

require_once __DIR__ . '/header.php';
require_once __DIR__ . '/../../vendor/autoload.php';

use ROBSCORS\WhatsApp\Adapters\GreenApiAdapter;
use ROBSCORS\LLM\LLMProviderFactory;
use ROBSCORS\WhatsApp\StatusDeduplicator;

$waConfig = require __DIR__ . '/../../config/whatsapp.php';
$greenApiConfig = $waConfig['green_api'] ?? [];

$idInstance = $greenApiConfig['id_instance'] ?? '';
$apiToken = $greenApiConfig['api_token'] ?? '';
$host = $greenApiConfig['host'] ?? 'https://api.green-api.com';

$adapter = new GreenApiAdapter($idInstance, $apiToken, $host);

$alertMessage = '';
$alertType = 'info';

$aiGeneratedText = '';
$currentBgColor = '#059669';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'generate_ai_status' || $action === 'generate_and_publish_ai_status') {
        $topicPrompt = trim($_POST['ai_prompt'] ?? '');
        $tone = trim($_POST['ai_tone'] ?? 'friendly');
        $currentBgColor = trim($_POST['ai_bg_color'] ?? '#059669');

        if (!empty($topicPrompt)) {
            try {
                $llmConfig = require __DIR__ . '/../../config/llm.php';
                $llmProvider = LLMProviderFactory::create($llmConfig);

                $toneDescriptions = [
                    'friendly' => 'santai, ramah, dan bersahabat',
                    'motivational' => 'penuh semangat, menginspirasi, dan positif',
                    'business' => 'profesional, lugas, dan terpercaya',
                    'humorous' => 'lucu, menghibur, dan unik',
                    'sales' => 'persuasif, menarik minat, dan mendorong aksi (call to action)'
                ];
                $toneDesc = $toneDescriptions[$tone] ?? 'santai dan ramah';

                $systemPrompt = "Kamu adalah spesialis pembuat WhatsApp Status / Story yang sangat kreatif dan efektif.\n"
                    . "Tugasmu: Buat 1 teks WhatsApp Status (maksimal 200 karakter, 1-3 kalimat) berdasarkan topik dan nada bicara yang diminta.\n"
                    . "Aturan:\n"
                    . "- Gunakan emoji yang relevan dan menarik.\n"
                    . "- Langsung berikan teks status tanpa kata pengantar, pembuka, atau tanda petik di awal/akhir.\n"
                    . "- Nada bicara (Tone): {$toneDesc}.\n";

                $userPrompt = "Topik / Instruksi Story WhatsApp: {$topicPrompt}";

                $response = $llmProvider->generate($systemPrompt . "\n" . $userPrompt, [
                    'temperature' => 0.7,
                    'max_output_tokens' => 250
                ]);

                $aiGeneratedText = trim($response['content'] ?? '');
                // Strip leading/trailing quotes if LLM added them
                $aiGeneratedText = preg_replace('/^["\']|["\']$/u', '', $aiGeneratedText);

                if ($action === 'generate_and_publish_ai_status' && !empty($aiGeneratedText)) {
                    if (StatusDeduplicator::isDuplicate($aiGeneratedText)) {
                        $alertMessage = "⚠️ Status serupa telah dipublikasikan beberapa saat yang lalu. Pengiriman status duplikat dibatalkan.";
                        $alertType = "warning";
                    } else {
                        $res = $adapter->sendTextStatus($aiGeneratedText, $currentBgColor);
                        if ($res['success']) {
                            $statusId = $res['data']['idMessage'] ?? 'ok';
                            StatusDeduplicator::record($aiGeneratedText, $statusId);
                            $alertMessage = "✨ AI Berhasil membuat & mempublikasikan Status Story ke WhatsApp! Status ID: <strong class='font-mono'>" . htmlspecialchars($statusId) . "</strong>";
                            $alertType = "success";
                        } else {
                            $alertMessage = "Gagal mempublikasikan AI Status: " . htmlspecialchars($res['error'] ?? 'Unknown error');
                            $alertType = "danger";
                        }
                    }
                } else {
                    $alertMessage = "✨ Teks Story berhasil dibuat oleh AI! Anda dapat meninjau & mengeditnya di form di bawah sebelum mempublikasikannya.";
                    $alertType = "info";
                }
            } catch (\Exception $e) {
                $alertMessage = "Gagal membuat status AI: " . htmlspecialchars($e->getMessage());
                $alertType = "danger";
            }
        } else {
            $alertMessage = "Mohon isi topik atau instruksi untuk AI Story Generator.";
            $alertType = "warning";
        }
    } elseif ($action === 'send_text_status') {
        $text = trim($_POST['text'] ?? '');
        $currentBgColor = trim($_POST['bg_color'] ?? '#059669');

        if ($text) {
            if (StatusDeduplicator::isDuplicate($text)) {
                $alertMessage = "⚠️ Status serupa sudah dipublikasikan beberapa saat yang lalu. Pengiriman status duplikat dibatalkan.";
                $alertType = "warning";
            } else {
                $res = $adapter->sendTextStatus($text, $currentBgColor);
                if ($res['success']) {
                    $statusId = $res['data']['idMessage'] ?? 'ok';
                    StatusDeduplicator::record($text, $statusId);
                    $alertMessage = "Berhasil mempublikasikan Status Teks ke WhatsApp! Status ID: <strong class='font-mono'>" . htmlspecialchars($statusId) . "</strong>";
                    $alertType = "success";
                } else {
                    $alertMessage = "Gagal mengirim Status Teks: " . htmlspecialchars($res['error'] ?? 'Unknown error');
                    $alertType = "danger";
                }
            }
        }
    } elseif ($action === 'send_media_status') {
        $urlFile = trim($_POST['url_file'] ?? '');
        $caption = trim($_POST['caption'] ?? '');

        if ($urlFile) {
            $res = $adapter->sendMediaStatus($urlFile, $caption);
            if ($res['success']) {
                $statusId = $res['data']['idMessage'] ?? 'ok';
                $alertMessage = "Berhasil mempublikasikan Status Foto/Video ke WhatsApp! Status ID: <strong class='font-mono'>" . htmlspecialchars($statusId) . "</strong>";
                $alertType = "success";
            } else {
                $alertMessage = "Gagal mengirim Status Media: " . htmlspecialchars($res['error'] ?? 'Periksa URL media');
                $alertType = "danger";
            }
        }
    } elseif ($action === 'delete_status') {
        $statusId = trim($_POST['status_id'] ?? '');
        if ($statusId) {
            $res = $adapter->deleteStatus($statusId);
            if ($res['success']) {
                $alertMessage = "Berhasil menghapus status WhatsApp ID: <strong class='font-mono'>" . htmlspecialchars($statusId) . "</strong>";
                $alertType = "warning";
            } else {
                $alertMessage = "Gagal menghapus status: " . htmlspecialchars($res['error'] ?? 'Unknown error');
                $alertType = "danger";
            }
        }
    }
}

// Fetch Incoming & Outgoing Statuses Logs
$incomingStatusesRes = $adapter->getIncomingStatuses();
$incomingStatuses = $incomingStatusesRes['data'] ?? [];

$outgoingStatusesRes = $adapter->getOutgoingStatuses();
$outgoingStatuses = $outgoingStatusesRes['data'] ?? [];
?>

<div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-3">
    <div>
        <h2 class="fw-bold mb-1" style="letter-spacing: -0.5px;">📸 Status & Story WhatsApp (Statuses API Beta)</h2>
        <p class="text-muted mb-0">Buat status teks/media secara otomatis dengan AI, hapus status, dan lihat jurnal penonton status.</p>
    </div>
</div>

<?php if (!empty($alertMessage)): ?>
    <div class="alert alert-<?= $alertType ?> border-0 shadow-sm rounded-4 mb-4 alert-dismissible fade show" role="alert">
        <i class="fa-solid fa-circle-info me-2"></i> <?= $alertMessage ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
<?php endif; ?>

<!-- AI Story Generator Card (Full Width Prominent Top Section) -->
<div class="card-modern p-4 mb-4 border border-success border-opacity-25 bg-success bg-opacity-10">
    <div class="d-flex align-items-center justify-content-between mb-3 flex-wrap gap-2">
        <h5 class="fw-bold text-success mb-0"><i class="fa-solid fa-wand-magic-sparkles me-2"></i> AI Auto-Story Generator (ROBSCORS AI)</h5>
        <span class="badge bg-success bg-opacity-25 text-success rounded-pill px-3 py-2 fw-semibold">Anti-Duplicate Guard Active</span>
    </div>
    <form method="POST" action="" id="aiStoryForm" onsubmit="preventDoubleSubmit(this);">
        <div class="row g-3">
            <div class="col-lg-8">
                <label class="form-label small fw-bold text-dark">Instruksi / Topik Story untuk AI</label>
                <textarea name="ai_prompt" id="aiPromptInput" class="form-control rounded-3" rows="2" placeholder="Contoh: Buat kata motivasi semangat hari Senin, atau Promo potongan harga 20% produk kecantikan..."><?= htmlspecialchars($_POST['ai_prompt'] ?? '') ?></textarea>
                
                <!-- Quick Preset Chips -->
                <div class="d-flex gap-2 flex-wrap mt-2 align-items-center">
                    <span class="small text-muted fw-semibold me-1">⚡ Preset Cepat:</span>
                    <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill py-0 px-2" style="font-size: 0.8rem;" onclick="setAiPreset('Kata-kata motivasi singkat penuh energi untuk memulai hari dengan semangat positif.')">Motivasi Pagi</button>
                    <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill py-0 px-2" style="font-size: 0.8rem;" onclick="setAiPreset('Promo spesial diskon menarik untuk pelanggan hari ini, ajak mereka order sekarang.')">Promo Sales</button>
                    <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill py-0 px-2" style="font-size: 0.8rem;" onclick="setAiPreset('Tips singkat dan praktis meningkatkan produktivitas kerja harian.')">Tips Produktif</button>
                    <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill py-0 px-2" style="font-size: 0.8rem;" onclick="setAiPreset('Ucapan selamat malam hangat dan doa positif sebelum istirahat.')">Ucapan Malam</button>
                </div>
            </div>
            <div class="col-lg-4">
                <div class="mb-2">
                    <label class="form-label small fw-bold text-dark">Nada Bicara (Tone)</label>
                    <select name="ai_tone" class="form-select rounded-3">
                        <option value="friendly" <?= (($_POST['ai_tone'] ?? '') === 'friendly') ? 'selected' : '' ?>>😊 Santai & Friendly</option>
                        <option value="motivational" <?= (($_POST['ai_tone'] ?? '') === 'motivational') ? 'selected' : '' ?>>🔥 Motivasi & Semangat</option>
                        <option value="business" <?= (($_POST['ai_tone'] ?? '') === 'business') ? 'selected' : '' ?>>💼 Profesional & Bisnis</option>
                        <option value="humorous" <?= (($_POST['ai_tone'] ?? '') === 'humorous') ? 'selected' : '' ?>>😄 Humoris / Lucu</option>
                        <option value="sales" <?= (($_POST['ai_tone'] ?? '') === 'sales') ? 'selected' : '' ?>>📢 Persuasif (Promo / Sales)</option>
                    </select>
                </div>
                <div>
                    <label class="form-label small fw-bold text-dark">Warna Background Story</label>
                    <div class="d-flex align-items-center gap-2">
                        <input type="color" name="ai_bg_color" id="aiBgColorInput" class="form-control form-control-color rounded-3" value="<?= htmlspecialchars($currentBgColor) ?>" onchange="setStatusColor(this.value)">
                        <span class="small font-mono text-muted">Warna WhatsApp Status</span>
                    </div>
                </div>
            </div>
        </div>
        <div class="d-flex gap-2 mt-3 flex-wrap">
            <button type="submit" name="action" value="generate_ai_status" class="btn btn-outline-success fw-bold rounded-3 px-3 shadow-sm flex-fill">
                <i class="fa-solid fa-wand-magic-sparkles me-2"></i> Generasikan Teks (Review Dulu)
            </button>
            <button type="submit" name="action" value="generate_and_publish_ai_status" class="btn btn-success fw-bold rounded-3 px-3 shadow-sm flex-fill">
                <i class="fa-solid fa-paper-plane me-2"></i> Generasikan & Publish Langsung ke WA
            </button>
        </div>
    </form>
</div>

<div class="row g-4 mb-4">
    <!-- Form Send Status -->
    <div class="col-lg-7">
        <div class="card-modern p-4 mb-4">
            <h5 class="fw-bold mb-3"><i class="fa-solid fa-font text-success me-2"></i> Kirim Status Teks (Story Teks)</h5>
            <form method="POST" action="" onsubmit="preventDoubleSubmit(this);">
                <input type="hidden" name="action" value="send_text_status">
                <div class="mb-3">
                    <label class="form-label small fw-bold">Konten Teks Status</label>
                    <textarea id="statusInputText" name="text" class="form-control rounded-3" rows="3" placeholder="Halo teman-teman! ROBSCORS AI baru saja merilis pembaruan fitur..." oninput="document.getElementById('statusPreviewText').innerText = this.value || 'Preview Teks Status...';" required><?= htmlspecialchars($aiGeneratedText ?: ($_POST['text'] ?? '')) ?></textarea>
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-bold">Warna Latar Belakang Status</label>
                    <div class="d-flex align-items-center gap-2 mb-2">
                        <input type="color" id="statusColorInput" name="bg_color" class="form-control form-control-color rounded-3" value="<?= htmlspecialchars($currentBgColor) ?>" onchange="document.getElementById('statusPreviewCard').style.backgroundColor = this.value;">
                        <span class="small font-mono text-muted">Pilih warna custom atau preset di bawah:</span>
                    </div>
                    <div class="d-flex gap-2">
                        <button type="button" class="btn btn-sm rounded-circle p-3 shadow-sm border" style="background-color: #059669;" onclick="setStatusColor('#059669')"></button>
                        <button type="button" class="btn btn-sm rounded-circle p-3 shadow-sm border" style="background-color: #7c3aed;" onclick="setStatusColor('#7c3aed')"></button>
                        <button type="button" class="btn btn-sm rounded-circle p-3 shadow-sm border" style="background-color: #2563eb;" onclick="setStatusColor('#2563eb')"></button>
                        <button type="button" class="btn btn-sm rounded-circle p-3 shadow-sm border" style="background-color: #dc2626;" onclick="setStatusColor('#dc2626')"></button>
                        <button type="button" class="btn btn-sm rounded-circle p-3 shadow-sm border" style="background-color: #0f172a;" onclick="setStatusColor('#0f172a')"></button>
                    </div>
                </div>
                <button type="submit" class="btn btn-success fw-bold px-4 py-2 rounded-3 shadow-sm w-100 mt-2">
                    <i class="fa-solid fa-paper-plane me-2"></i> Publish Status Teks
                </button>
            </form>
        </div>

        <div class="card-modern p-4">
            <h5 class="fw-bold mb-3"><i class="fa-solid fa-photo-film text-primary me-2"></i> Kirim Status Media (Foto/Video)</h5>
            <form method="POST" action="" onsubmit="preventDoubleSubmit(this);">
                <input type="hidden" name="action" value="send_media_status">
                <div class="mb-3">
                    <label class="form-label small fw-bold">URL Publik Foto atau Video</label>
                    <input type="url" name="url_file" class="form-control font-mono rounded-3" placeholder="https://example.com/status-image.jpg" required>
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-bold">Caption / Teks Keterangan (Opsional)</label>
                    <input type="text" name="caption" class="form-control rounded-3" placeholder="Promo spesial hari ini!">
                </div>
                <button type="submit" class="btn btn-primary fw-bold px-4 py-2 rounded-3 shadow-sm w-100">
                    <i class="fa-solid fa-cloud-arrow-up me-2"></i> Publish Status Media
                </button>
            </form>
        </div>
    </div>

    <!-- Live Status Preview Phone Frame -->
    <div class="col-lg-5">
        <div class="card-modern p-4 h-100 d-flex flex-column align-items-center justify-content-center text-center">
            <h6 class="fw-bold mb-3"><i class="fa-solid fa-mobile-screen text-muted me-2"></i> Real-Time Live Status Preview</h6>
            
            <!-- Phone Frame -->
            <div id="statusPreviewCard" class="w-100 p-4 rounded-4 shadow-lg d-flex flex-column justify-content-between text-white" style="height: 380px; background-color: <?= htmlspecialchars($currentBgColor) ?>; transition: all 0.3s ease;">
                <div class="d-flex justify-content-between align-items-center opacity-75 small">
                    <span><i class="fa-brands fa-whatsapp me-1"></i> WhatsApp Story</span>
                    <span>Just Now</span>
                </div>
                <div id="statusPreviewText" class="fw-bold fs-5 my-auto px-2" style="white-space: pre-wrap; word-break: break-word;">
                    <?= htmlspecialchars($aiGeneratedText ?: 'Preview Teks Status...') ?>
                </div>
                <small class="opacity-75 font-mono" style="font-size: 0.75rem;">ROBSCORS AI Gateway</small>
            </div>
        </div>
    </div>
</div>

<!-- Delete Status & Logs Row -->
<div class="row g-4 mb-4">
    <!-- Delete Status Widget -->
    <div class="col-lg-4">
        <div class="card-modern p-4">
            <h5 class="fw-bold mb-3"><i class="fa-solid fa-trash-can text-danger me-2"></i> Hapus Status Terpasang</h5>
            <form method="POST" action="" onsubmit="return confirm('Hapus status ini?');">
                <input type="hidden" name="action" value="delete_status">
                <div class="mb-3">
                    <label class="form-label small fw-bold">Status ID (Message ID Status)</label>
                    <input type="text" name="status_id" class="form-control font-mono rounded-3" placeholder="BAE5F1234567890" required>
                </div>
                <button type="submit" class="btn btn-outline-danger fw-bold w-100 rounded-3">
                    <i class="fa-solid fa-trash me-1"></i> Hapus Status
                </button>
            </form>
        </div>
    </div>

    <!-- Status Logs Table -->
    <div class="col-lg-8">
        <div class="card-modern p-4">
            <h5 class="fw-bold mb-3"><i class="fa-solid fa-eye me-2"></i> Jurnal Status Masuk / Penonton</h5>
            <div class="table-responsive" style="max-height: 250px; overflow-y: auto;">
                <table class="table table-sm table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Waktu</th>
                            <th>Pengirim</th>
                            <th>Konten Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($incomingStatuses)): ?>
                            <tr>
                                <td colspan="3" class="text-center py-3 text-muted small">Belum ada aktivitas status masuk terdeteksi.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach (array_slice($incomingStatuses, 0, 8) as $st): ?>
                                <tr>
                                    <td class="font-mono small text-muted"><?= isset($st['timestamp']) ? date('H:i d/m', $st['timestamp']) : '-' ?></td>
                                    <td class="fw-bold small"><?= htmlspecialchars($st['senderData']['senderName'] ?? $st['senderData']['chatId'] ?? '-') ?></td>
                                    <td class="small text-truncate" style="max-width: 200px;"><?= htmlspecialchars($st['messageData']['textMessageData']['textMessage'] ?? '[Media Status]') ?></td>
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
function setStatusColor(hex) {
    document.getElementById('statusColorInput').value = hex;
    var aiBgInput = document.getElementById('aiBgColorInput');
    if (aiBgInput) aiBgInput.value = hex;
    document.getElementById('statusPreviewCard').style.backgroundColor = hex;
}

function setAiPreset(promptText) {
    document.getElementById('aiPromptInput').value = promptText;
}

function preventDoubleSubmit(form) {
    setTimeout(function() {
        var buttons = form.querySelectorAll('button[type="submit"]');
        buttons.forEach(function(btn) {
            btn.disabled = true;
            btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin me-2"></i> Memproses...';
        });
    }, 10);
}
</script>

<?php require_once __DIR__ . '/footer.php'; ?>
