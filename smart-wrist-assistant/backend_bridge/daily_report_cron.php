<?php
/**
 * Cronjob Laporan Harian (Daily Report Generator for WhatsApp)
 * Jalankan via cPanel Cronjob setiap jam 18:00 atau 20:00 WIB
 * Command cPanel Cron: php /home/user/public_html/smart-wrist-assistant/backend_bridge/daily_report_cron.php
 */

require_once __DIR__ . '/config.php';

$device_id = 'swrist_01';

// 1. Ambil data telemetri harian terbaru
$stmt = $pdo->prepare("
    SELECT battery_pct, step_count, last_seen 
    FROM iot_devices 
    WHERE device_id = :device_id
");
$stmt->execute([':device_id' => $device_id]);
$device = $stmt->fetch();

if (!$device) {
    echo "Device $device_id tidak ditemukan.\n";
    exit;
}

// 2. Ambil statistik langkah hari ini
$stmtStats = $pdo->prepare("
    SELECT MIN(step_count) as min_step, MAX(step_count) as max_step, AVG(battery_pct) as avg_bat
    FROM iot_telemetry_logs
    WHERE device_id = :device_id AND DATE(recorded_at) = CURDATE()
");
$stmtStats->execute([':device_id' => $device_id]);
$stats = $stmtStats->fetch();

$total_steps = ($stats['max_step'] ?? $device['step_count']) - ($stats['min_step'] ?? 0);
if ($total_steps < 0) $total_steps = $device['step_count'];

// 3. Susun teks Laporan Harian yang menarik untuk WhatsApp
$today_date = date('d M Y');
$report_text = "📊 *LAPORAN HARIAN ASISTEN SMART WRIST* ($today_date)\n\n";
$report_text .= "🔋 *Sisa Baterai Jam:* {$device['battery_pct']}%\n";
$report_text .= "👟 *Total Langkah Hari Ini:* " . number_format($total_steps) . " langkah\n";
$report_text .= "📡 *Status Perangkat:* Terkoneksi (Terakhir aktif: {$device['last_seen']})\n\n";

if ($total_steps >= 5000) {
    $report_text .= "🎉 *Catatan AI:* Hebat! Target langkah harian Anda tercapai hari ini. Pertahankan gaya hidup sehat Anda! 💪";
} else {
    $report_text .= "💡 *Catatan AI:* Aktivitas Anda hari ini masih di bawah 5.000 langkah. Jangan lupa luangkan waktu untuk jalan santai besok ya! 🏃‍♂️";
}

echo "Laporan Harian Dihasilkan:\n" . $report_text . "\n";

// Di sini skrip akan memanggil WhatsApp API (Green API / WA Agent) untuk mengirim pesan ke nomor pengguna
