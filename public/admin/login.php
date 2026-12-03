<?php

require_once __DIR__ . '/../../vendor/autoload.php';

use ROBSCORS\Memory\DatabaseConnection;
use ROBSCORS\Memory\SettingsRepository;

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $password = $_POST['password'] ?? '';
    
    try {
        $dbConfig = require __DIR__ . '/../../config/database.php';
        $db = new DatabaseConnection($dbConfig);
        $settingsRepo = new SettingsRepository($db);
        $settings = $settingsRepo->getAll(1);
        
        $correctPassword = $settings['admin_password'] ?? 'admin123';
        
        if ($password === $correctPassword) {
            $_SESSION['admin_logged_in'] = true;
            header('Location: index.php');
            exit;
        } else {
            $error = 'Password yang Anda masukkan salah!';
        }
    } catch (\Throwable $e) {
        $error = 'Terjadi kesalahan sistem: ' . $e->getMessage();
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login Admin - ROBSCORS AI Agent</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <style>
        body {
            background: linear-gradient(135deg, #0f172a 0%, #1e293b 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }
        .login-card {
            background: #ffffff;
            border-radius: 16px;
            box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.3);
            width: 100%;
            max-width: 400px;
            overflow: hidden;
        }
        .login-header {
            background: linear-gradient(135deg, #10b981 0%, #059669 100%);
            padding: 30px 20px;
            text-align: center;
            color: white;
        }
    </style>
</head>
<body>

<div class="login-card">
    <div class="login-header">
        <i class="fa-solid fa-robot fa-3x mb-2"></i>
        <h4 class="fw-bold mb-0">ROBSCORS AI AGENT</h4>
        <small class="text-white-50">Web Admin Dashboard Control</small>
    </div>
    
    <div class="p-4">
        <?php if (!empty($error)): ?>
            <div class="alert alert-danger py-2 small mb-3">
                <i class="fa-solid fa-circle-exclamation me-1"></i> <?= htmlspecialchars($error) ?>
            </div>
        <?php endif; ?>

        <form method="POST">
            <div class="mb-3">
                <label class="form-label fw-semibold small text-secondary">Password Dashboard Admin</label>
                <div class="input-group">
                    <span class="input-group-text bg-light"><i class="fa-solid fa-lock text-muted"></i></span>
                    <input type="password" name="password" class="form-control" placeholder="Masukkan password" required autofocus>
                </div>
                <div class="form-text text-muted small mt-1">Default Password: <code>admin123</code></div>
            </div>

            <button type="submit" class="btn btn-emerald btn-success w-100 fw-semibold py-2 mt-2">
                <i class="fa-solid fa-right-to-bracket me-1"></i> Masuk ke Dashboard
            </button>
        </form>
    </div>
</div>

</body>
</html>
