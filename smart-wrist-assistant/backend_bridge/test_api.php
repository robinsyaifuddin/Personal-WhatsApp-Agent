<?php
/**
 * Simulator & Tester untuk API Smart Wrist Assistant
 * Buka di Browser: http://domain-anda.com/smart-wrist-assistant/backend_bridge/test_api.php
 */

require_once __DIR__ . '/config.php';

?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Tester API Smart Wrist Assistant (Shared Hosting)</title>
    <style>
        body { font-family: Arial, sans-serif; margin: 30px; background: #f4f6f9; }
        .card { background: white; padding: 20px; border-radius: 8px; box-shadow: 0 2px 5px rgba(0,0,0,0.1); margin-bottom: 20px; }
        h2 { color: #2c3e50; }
        button { background: #27ae60; color: white; border: none; padding: 10px 15px; border-radius: 4px; cursor: pointer; }
        button:hover { background: #219150; }
        pre { background: #2d3748; color: #a0aec0; padding: 15px; border-radius: 5px; overflow-x: auto; }
    </style>
</head>
<body>

    <div class="card">
        <h2>⌚ Simulator ESP32 - Kirim Telemetri Baterai & Langkah</h2>
        <form method="POST" action="api.php?action=telemetry">
            <label>Device ID: <input type="text" name="device_id" value="swrist_01"></label><br><br>
            <label>Baterai (%): <input type="number" name="battery_pct" value="88"></label><br><br>
            <label>Jumlah Langkah: <input type="number" name="step_count" value="4320"></label><br><br>
            <button type="submit">Kirim Telemetri (Simulasi ESP32)</button>
        </form>
    </div>

    <div class="card">
        <h2>🔔 Simulator WA Agent - Tambah Pengingat Getar ke Jam</h2>
        <form method="POST" action="api.php?action=add_reminder">
            <label>Device ID: <input type="text" name="device_id" value="swrist_01"></label><br><br>
            <label>Judul Pengingat: <input type="text" name="title" value="Minum Air Putih"></label><br><br>
            <label>Pesan: <input type="text" name="message" value="Saatnya minum 1 gelas air!"></label><br><br>
            <button type="submit">Tambah Pengingat Getar</button>
        </form>
    </div>

    <div class="card">
        <h2>🔍 Simulator ESP32 - Check Polling Pengingat</h2>
        <a href="api.php?action=poll_command&device_id=swrist_01" target="_blank">
            <button style="background: #2980b9;">Cek Command Pending (ESP32 Poll GET)</button>
        </a>
    </div>

</body>
</html>
