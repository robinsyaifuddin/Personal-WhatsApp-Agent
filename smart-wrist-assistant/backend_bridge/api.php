<?php
/**
 * REST API Endpoint untuk Smart Wrist Assistant (ESP32 <-> Shared Hosting Backend)
 */

require_once __DIR__ . '/config.php';

$action = $_GET['action'] ?? $_POST['action'] ?? '';

switch ($action) {

    /**
     * 1. Telemetry: Terima data Baterai & Langkah dari ESP32
     */
    case 'telemetry':
        $raw_input = file_get_contents('php://input');
        $data = json_decode($raw_input, true) ?? $_POST;

        $device_id   = $data['device_id'] ?? 'swrist_01';
        $battery_pct = isset($data['battery_pct']) ? intval($data['battery_pct']) : 100;
        $step_count  = isset($data['step_count']) ? intval($data['step_count']) : 0;
        $status      = $data['status'] ?? 'ONLINE';

        // Update status perangkat di database
        $stmt = $pdo->prepare("
            INSERT INTO iot_devices (device_id, battery_pct, step_count, status, last_seen)
            VALUES (:device_id, :battery_pct, :step_count, :status, NOW())
            ON DUPLICATE KEY UPDATE 
                battery_pct = VALUES(battery_pct),
                step_count  = VALUES(step_count),
                status      = VALUES(status),
                last_seen   = NOW()
        ");
        $stmt->execute([
            ':device_id'   => $device_id,
            ':battery_pct' => $battery_pct,
            ':step_count'  => $step_count,
            ':status'      => $status
        ]);

        // Simpan Log Telemetri untuk Laporan Harian
        $stmtLog = $pdo->prepare("
            INSERT INTO iot_telemetry_logs (device_id, battery_pct, step_count, raw_payload)
            VALUES (:device_id, :battery_pct, :step_count, :raw_payload)
        ");
        $stmtLog->execute([
            ':device_id'   => $device_id,
            ':battery_pct' => $battery_pct,
            ':step_count'  => $step_count,
            ':raw_payload' => json_encode($data)
        ]);

        send_response('success', 'Data telemetri berhasil diperbarui', [
            'device_id' => $device_id,
            'battery_pct' => $battery_pct,
            'step_count' => $step_count
        ]);
        break;

    /**
     * 2. Poll Command: ESP32 Polling mengecek instruksi getar / pengingat jam
     */
    case 'poll_command':
        $device_id = $_GET['device_id'] ?? $_POST['device_id'] ?? 'swrist_01';

        // Cari instruksi berstatus PENDING
        $stmt = $pdo->prepare("
            SELECT id, command_type, title, message, vibrate_pattern, created_at 
            FROM iot_pending_commands 
            WHERE device_id = :device_id AND status = 'PENDING'
            ORDER BY id ASC LIMIT 1
        ");
        $stmt->execute([':device_id' => $device_id]);
        $command = $stmt->fetch();

        if ($command) {
            // Tandai status sebagai DELIVERED
            $stmtUpdate = $pdo->prepare("
                UPDATE iot_pending_commands 
                SET status = 'DELIVERED', delivered_at = NOW() 
                WHERE id = :id
            ");
            $stmtUpdate->execute([':id' => $command['id']]);

            send_response('success', 'Instruksi pending ditemukan', [
                'has_command'     => true,
                'command_id'      => $command['id'],
                'command_type'    => $command['command_type'],
                'title'           => $command['title'],
                'message'         => $command['message'],
                'vibrate_pattern' => $command['vibrate_pattern']
            ]);
        } else {
            send_response('success', 'Tidak ada instruksi baru', [
                'has_command' => false
            ]);
        }
        break;

    /**
     * 3. Trigger Action: Tombol Jam ditekan untuk kirim pesan/SOS ke WhatsApp
     */
    case 'trigger_action':
        $raw_input = file_get_contents('php://input');
        $data = json_decode($raw_input, true) ?? $_POST;

        $device_id    = $data['device_id'] ?? 'swrist_01';
        $button_event = $data['button_event'] ?? 'SINGLE_CLICK';

        // Buat log trigger atau pesan SOS
        $message_text = "";
        if ($button_event === 'SOS' || $button_event === 'LONG_PRESS') {
            $message_text = "🚨 *DARURAT!* Tombol SOS di Jam Pintar SWRIST telah ditekan!";
        } else {
            $message_text = "📌 Tombol Jam Pintar ditekan ($button_event). Sistem aktif!";
        }

        send_response('success', 'Trigger aksi dari jam berhasil diproses', [
            'device_id'    => $device_id,
            'button_event' => $button_event,
            'notification' => $message_text
        ]);
        break;

    /**
     * 4. Add Reminder: Tambah instruksi getar baru dari WA Agent
     */
    case 'add_reminder':
        $device_id       = $_POST['device_id'] ?? 'swrist_01';
        $title           = $_POST['title'] ?? 'Pengingat Tugas';
        $message         = $_POST['message'] ?? 'Saatnya belajar Python!';
        $vibrate_pattern = $_POST['vibrate_pattern'] ?? 'double_short';

        $stmt = $pdo->prepare("
            INSERT INTO iot_pending_commands (device_id, command_type, title, message, vibrate_pattern, status)
            VALUES (:device_id, 'VIBRATE_REMINDER', :title, :message, :vibrate_pattern, 'PENDING')
        ");
        $stmt->execute([
            ':device_id'       => $device_id,
            ':title'           => $title,
            ':message'         => $message,
            ':vibrate_pattern' => $vibrate_pattern
        ]);

        send_response('success', 'Pengingat baru berhasil ditambahkan ke antrean jam', [
            'command_id' => $pdo->lastInsertId()
        ]);
        break;

    default:
        send_response('error', 'Action tidak valid. Gunakan: telemetry, poll_command, trigger_action, atau add_reminder', [], 400);
        break;
}
