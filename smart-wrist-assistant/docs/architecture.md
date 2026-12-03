# Spesifikasi Arsitektur & Data Flow: Smart Wrist Assistant (SWRIST)

## 1. Diagram Alur Data (Data Flow Diagram)

```text
+-----------------------+              +-------------------------+              +-----------------------+
|  ESP32 Smart Wrist    |  HTTP/MQTT   |  Backend Bridge Server  |  REST / Web    |  WhatsApp Agent Engine |
|  - OLED SSD1306       | -----------> |  (wa-agent PHP Backend) | -------------> |  (Gemini AI + WhatsApp |
|  - MPU6050 & Baterai  | <----------- |                         | <------------- |   Gateway API)        |
|  - Vibration Motor    |              +-------------------------+              +-----------------------+
+-----------------------+                                                                   ^
                                                                                            | User Chat /
                                                                                            v WhatsApp App
                                                                                +-----------------------+
                                                                                |    Smartphone User    |
                                                                                +-----------------------+
```

## 2. Spesifikasi Endpoint API Backend Bridge

### A. Telemetri & Status Perangkat (Dari ESP32 ke Server)
* **Endpoint:** `POST /smart-wrist-assistant/backend_bridge/api.php?action=telemetry`
* **Payload JSON:**
```json
{
  "device_id": "swrist_01",
  "battery_pct": 85,
  "step_count": 3420,
  "system_status": "OK",
  "uptime_seconds": 14200
}
```

### B. Polling / Check Reminders (Dari ESP32 ke Server)
* **Endpoint:** `GET /smart-wrist-assistant/backend_bridge/api.php?action=get_pending_reminders&device_id=swrist_01`
* **Response JSON:**
```json
{
  "has_reminder": true,
  "reminder_id": "rem_102",
  "title": "Minum Air & Istirahat",
  "vibrate_pattern": "double_short",
  "display_text": "Reminder: Minum Air"
}
```

### C. Trigger Perintah Cepat / Tombol Darurat (Dari ESP32 ke WhatsApp)
* **Endpoint:** `POST /smart-wrist-assistant/backend_bridge/api.php?action=trigger_action`
* **Payload JSON:**
```json
{
  "device_id": "swrist_01",
  "button_event": "long_press",
  "action_code": "SOS_EMERGENCY"
}
```
