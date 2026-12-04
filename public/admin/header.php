<?php
require_once __DIR__ . '/auth.php';
checkAdminAuth();

$currentPage = basename($_SERVER['PHP_SELF']);
?>
<!DOCTYPE html>
<html lang="id" data-bs-theme="light">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard Admin WhatsApp - ROBSCORS AI Agent</title>

    <!-- DNS Prefetch & Preconnect for Super Fast Asset Loading -->
    <link rel="dns-prefetch" href="//fonts.googleapis.com">
    <link rel="dns-prefetch" href="//fonts.gstatic.com">
    <link rel="dns-prefetch" href="//cdn.jsdelivr.net">
    <link rel="dns-prefetch" href="//cdnjs.cloudflare.com">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="preconnect" href="https://cdn.jsdelivr.net">
    
    <!-- Google Fonts & Font Awesome -->
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=JetBrains+Mono:wght@400;500&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" rel="stylesheet">
    <!-- Chart.js loaded with defer to not block rendering -->
    <script src="https://cdn.jsdelivr.net/npm/chart.js" defer></script>

    <style>
        :root {
            /* Clean Canvas & Surfaces */
            --bg-canvas: #F4F6F8;
            --surface-white: #FFFFFF;
            --surface-muted: #F8F9FA;
            
            /* Primary Blue Palette */
            --brand-blue: #2563EB;
            --brand-blue-hover: #1D4ED8;
            --brand-blue-light: #EFF6FF;
            --brand-blue-soft: #DBEAFE;
            --brand-blue-dark: #1E3A8A;

            /* Neutral Typography & Hairlines */
            --text-heading: #111827;
            --text-body: #4B5563;
            --text-muted: #9CA3AF;
            --border-subtle: #E5E7EB;
            --border-soft: #F3F4F6;
            
            /* Radius & Subtle Card Shadow */
            --radius-card: 20px;
            --radius-inner: 14px;
            --radius-pill: 9999px;
            --card-shadow: 0 1px 3px rgba(0, 0, 0, 0.04), 0 1px 2px rgba(0, 0, 0, 0.02);
            --sidebar-width: 250px;
            --sidebar-mini-width: 76px;
        }

        /* Enforce ALL icons to be pure consistent blue with NO background shape */
        i.fa-solid,
        i.fa-regular,
        i.fa-brands,
        .fa-solid,
        .fa-regular,
        .fa-brands,
        .sidebar-nav-icon {
            color: #2563EB !important;
        }

        body {
            background-color: var(--bg-canvas);
            font-family: 'Plus Jakarta Sans', sans-serif;
            color: var(--text-heading);
            letter-spacing: -0.012em;
            -webkit-font-smoothing: antialiased;
            margin: 0;
            padding: 0;
            overflow-x: hidden;
        }

        /* App Wrapper Layout */
        .app-layout {
            display: flex;
            min-height: 100vh;
            position: relative;
        }

        /* Sidebar Styling (Dynamic Smooth Rail Navigation) */
        .app-sidebar {
            width: var(--sidebar-width);
            background: var(--surface-white);
            border-right: 1px solid var(--border-subtle);
            display: flex;
            flex-direction: column;
            position: fixed;
            top: 0;
            bottom: 0;
            left: 0;
            z-index: 1040;
            padding: 24px 16px 20px;
            overflow-x: hidden;
            overflow-y: auto;
            transform: translateX(0);
            transition: width 0.3s cubic-bezier(0.16, 1, 0.3, 1), padding 0.3s cubic-bezier(0.16, 1, 0.3, 1), transform 0.3s cubic-bezier(0.16, 1, 0.3, 1), box-shadow 0.3s ease;
            box-shadow: 2px 0 12px rgba(0, 0, 0, 0.03);
            white-space: nowrap;
        }

        /* Main Content Wrapper */
        .app-main {
            margin-left: var(--sidebar-width);
            flex: 1;
            display: flex;
            flex-direction: column;
            min-width: 0;
            transition: margin-left 0.3s cubic-bezier(0.16, 1, 0.3, 1);
        }

        /* Default Closed / Mini Sidebar State: Icons remain visible */
        body.sidebar-closed .app-sidebar {
            width: var(--sidebar-mini-width);
            padding: 24px 10px 20px;
        }

        body.sidebar-closed .app-main {
            margin-left: var(--sidebar-mini-width);
        }

        /* Sidebar Toggle Buttons */
        .sidebar-toggle-btn {
            width: 38px;
            height: 38px;
            border-radius: 10px;
            border: 1px solid var(--border-subtle);
            background: #ffffff;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            transition: all 0.15s ease;
            flex-shrink: 0;
        }

        .sidebar-toggle-btn:hover {
            background: #EFF6FF;
            border-color: #BFDBFE;
        }

        .sidebar-close-btn {
            background: transparent;
            border: none;
            cursor: pointer;
            width: 36px;
            height: 36px;
            border-radius: 50%;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 1.15rem;
            transition: background 0.15s ease, transform 0.25s cubic-bezier(0.16, 1, 0.3, 1);
        }

        .sidebar-close-btn:hover {
            background: #EFF6FF;
        }

        /* Saat sidebar ditutup: tombol panah tetap tampil di tengah dan berputar 180deg (menghadap kanan) */
        body.sidebar-closed .sidebar-close-btn {
            display: inline-flex !important;
            margin: 0 auto;
        }

        body.sidebar-closed .sidebar-close-btn i {
            transform: rotate(180deg);
        }

        .sidebar-backdrop {
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: rgba(15, 23, 42, 0.35);
            backdrop-filter: blur(2px);
            z-index: 1035;
            display: none;
            opacity: 0;
            transition: opacity 0.2s ease;
        }

        .sidebar-brand {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 24px;
            padding: 0 4px;
            height: 38px;
            transition: all 0.25s ease;
        }

        body.sidebar-closed .sidebar-brand {
            justify-content: center;
            padding: 0;
        }

        .sidebar-brand-logo {
            display: flex;
            align-items: center;
            gap: 10px;
            font-weight: 800;
            font-size: 1.25rem;
            color: var(--text-heading);
            text-decoration: none;
            overflow: hidden;
            transition: all 0.2s ease;
        }

        .brand-name {
            transition: opacity 0.2s ease, max-width 0.25s ease;
            max-width: 150px;
            opacity: 1;
        }

        /* Saat sidebar ditutup: SEMBUNYIKAN LOGO TOTAL, TAMPILKAN HANYA TOMBOL TOGGLE PANAH */
        body.sidebar-closed .sidebar-brand-logo {
            display: none !important;
        }

        .sidebar-nav-section {
            font-size: 0.68rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.08em;
            color: var(--text-muted);
            margin: 18px 0 8px;
            padding: 0 10px;
            transition: all 0.2s ease;
        }

        body.sidebar-closed .sidebar-nav-section {
            font-size: 0;
            height: 1px;
            background: var(--border-soft);
            margin: 14px 6px;
            padding: 0;
        }

        .sidebar-nav-link {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 10px 14px;
            border-radius: 12px;
            font-size: 0.88rem;
            font-weight: 600;
            color: var(--text-body);
            text-decoration: none;
            margin-bottom: 5px;
            transition: all 0.2s cubic-bezier(0.16, 1, 0.3, 1);
            position: relative;
        }

        .sidebar-nav-link:hover {
            color: var(--text-heading);
            background: #F1F5F9;
        }

        .sidebar-nav-link.active {
            color: #1D4ED8;
            background: #EFF6FF;
            font-weight: 700;
        }

        .sidebar-nav-icon {
            font-size: 1.05rem;
            width: 22px;
            text-align: center;
            flex-shrink: 0;
            transition: all 0.2s ease;
        }

        .nav-label {
            font-size: 0.88rem;
            font-weight: 600;
            white-space: nowrap;
            letter-spacing: -0.01em;
        }

        .sidebar-badge {
            margin-left: auto;
            font-size: 0.72rem;
            font-weight: 700;
            padding: 2px 8px;
            border-radius: var(--radius-pill);
            background: #F3F4F6;
            color: var(--text-body);
        }

        /* In Mini Closed Mode: Icons remain perfectly centered in a circular pill */
        body.sidebar-closed .sidebar-nav-link {
            justify-content: center;
            width: 44px;
            height: 44px;
            margin: 0 auto 6px;
            padding: 0;
            gap: 0;
            border-radius: 50%;
        }

        body.sidebar-closed .sidebar-nav-link:hover {
            transform: scale(1.08);
            background: #EFF6FF;
        }

        body.sidebar-closed .sidebar-nav-link.active {
            border-radius: 50%;
            background: #EFF6FF;
        }

        body.sidebar-closed .sidebar-nav-icon {
            margin-right: 0 !important;
            font-size: 1.25rem;
        }

        body.sidebar-closed .nav-label,
        body.sidebar-closed .sidebar-badge {
            display: none !important;
        }

        /* Top Bar Header (Classy, Stripe/Linear Standard) */
        .app-topbar {
            background: rgba(255, 255, 255, 0.88);
            backdrop-filter: blur(12px);
            -webkit-backdrop-filter: blur(12px);
            border-bottom: 1px solid rgba(229, 231, 235, 0.85);
            padding: 12px 32px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            position: sticky;
            top: 0;
            z-index: 1020;
            transition: all 0.2s ease;
        }

        .search-pill-box {
            display: flex;
            align-items: center;
            background: #F8FAFC;
            border: 1px solid #E2E8F0;
            border-radius: var(--radius-pill);
            padding: 8px 18px;
            width: 480px;
            max-width: 100%;
            gap: 12px;
            transition: all 0.2s cubic-bezier(0.16, 1, 0.3, 1);
        }

        .search-pill-box:focus-within {
            background: #FFFFFF;
            border-color: #CBD5E1;
            box-shadow: none;
            width: 520px;
        }

        .search-pill-box input {
            border: none;
            background: transparent;
            outline: none;
            font-size: 0.86rem;
            color: var(--text-heading);
            width: 100%;
            font-weight: 500;
        }

        .search-pill-box input::placeholder {
            color: #94A3B8;
            font-weight: 400;
        }

        .search-shortcut {
            display: inline-flex;
            align-items: center;
            gap: 3px;
            font-size: 0.72rem;
            color: #64748B;
            border: 1px solid #E2E8F0;
            border-radius: 6px;
            padding: 2px 7px;
            background: #FFFFFF;
            font-weight: 600;
            letter-spacing: 0.02em;
            line-height: 1.2;
            flex-shrink: 0;
            box-shadow: 0 1px 2px rgba(0, 0, 0, 0.02);
        }

        .topbar-actions {
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .topbar-icon-btn {
            width: 38px;
            height: 38px;
            border-radius: 50%;
            border: 1px solid #E2E8F0;
            display: flex;
            align-items: center;
            justify-content: center;
            color: #2563EB;
            background: #FFFFFF;
            text-decoration: none;
            font-size: 0.95rem;
            transition: all 0.15s ease;
        }

        .topbar-icon-btn:hover {
            background: #F8FAFC;
            border-color: #CBD5E1;
            transform: translateY(-1px);
        }

        .topbar-user {
            display: flex;
            align-items: center;
            gap: 8px;
            padding: 3px 8px 3px 12px;
            border-left: 1px solid #E2E8F0;
            cursor: pointer;
            border-radius: var(--radius-pill);
            transition: background 0.15s ease;
        }

        .topbar-user:hover {
            background: #F8FAFC;
        }

        .user-avatar-circle {
            width: 34px;
            height: 34px;
            border-radius: 50%;
            object-fit: cover;
            border: 1.5px solid #FFFFFF;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.08);
        }

        /* Bento Grid & Card Styles (Oripio) */
        .content-body {
            padding: 28px 32px 48px;
        }

        .oripio-card {
            background: var(--surface-white);
            border-radius: var(--radius-card);
            border: 1px solid var(--border-subtle);
            box-shadow: var(--card-shadow);
            padding: 22px 24px;
            position: relative;
        }

        .pill-date-btn {
            background: #ffffff;
            border: 1px solid var(--border-subtle);
            border-radius: var(--radius-pill);
            padding: 8px 18px;
            font-size: 0.82rem;
            font-weight: 600;
            color: var(--text-heading);
            display: inline-flex;
            align-items: center;
            gap: 8px;
            text-decoration: none;
        }

        .pill-action-dark {
            background: #111827;
            color: #ffffff;
            border-radius: var(--radius-pill);
            padding: 8px 18px;
            font-size: 0.82rem;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            text-decoration: none;
            border: none;
        }

        .pill-action-dark:hover {
            background: #1F2937;
            color: #ffffff;
        }

        /* Specific Button Accents */
        .btn-send-money {
            background: #10B981;
            color: #ffffff;
            border-radius: var(--radius-pill);
            font-weight: 700;
            font-size: 0.84rem;
            padding: 10px 20px;
            border: none;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            transition: background 0.15s;
        }

        .btn-send-money:hover {
            background: #059669;
            color: #ffffff;
        }

        .btn-request-money {
            background: #ffffff;
            color: var(--text-heading);
            border: 1px solid var(--border-subtle);
            border-radius: var(--radius-pill);
            font-weight: 700;
            font-size: 0.84rem;
            padding: 10px 20px;
            display: inline-flex;
            align-items: center;
            gap: 8px;
        }

        .btn-request-money:hover {
            background: var(--surface-muted);
            color: var(--text-heading);
        }

        /* Wallet Currency Mini Cards */
        .currency-box {
            background: var(--surface-muted);
            border: 1px solid var(--border-soft);
            border-radius: 16px;
            padding: 14px 16px;
        }

        .status-badge-active {
            font-size: 0.7rem;
            color: #059669;
            font-weight: 600;
        }

        .status-badge-inactive {
            font-size: 0.7rem;
            color: var(--text-muted);
            font-weight: 600;
        }

        /* Table Styling */
        .oripio-table {
            width: 100%;
            border-collapse: separate;
            border-spacing: 0 10px;
        }

        .oripio-table th {
            color: var(--text-muted);
            font-size: 0.74rem;
            font-weight: 600;
            padding: 0 14px 6px;
            border: none;
        }

        .oripio-table td {
            background: #ffffff;
            padding: 14px;
            border-top: 1px solid var(--border-soft);
            border-bottom: 1px solid var(--border-soft);
            font-size: 0.84rem;
        }

        .oripio-table tr td:first-child {
            border-left: 1px solid var(--border-soft);
            border-top-left-radius: 14px;
            border-bottom-left-radius: 14px;
        }

        .oripio-table tr td:last-child {
            border-right: 1px solid var(--border-soft);
            border-top-right-radius: 14px;
            border-bottom-right-radius: 14px;
        }

        .badge-success-pill {
            background: #ECFDF5;
            color: #065F46;
            border-radius: var(--radius-pill);
            padding: 4px 10px;
            font-size: 0.75rem;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            gap: 5px;
        }

        /* Hardware Acceleration & Fast Render */
        .app-sidebar, .app-topbar, .oripio-card, .metric-glass-card {
            transform: translateZ(0);
            backface-visibility: hidden;
        }

        /* Top Progress Bar for Instant Transitions */
        #instant-progress-bar {
            position: fixed;
            top: 0;
            left: 0;
            height: 3px;
            background: linear-gradient(90deg, #2563EB, #3B82F6, #60A5FA);
            z-index: 99999;
            width: 0%;
            opacity: 0;
            transition: width 0.2s cubic-bezier(0.16, 1, 0.3, 1), opacity 0.2s ease;
            pointer-events: none;
            box-shadow: 0 0 10px rgba(37, 99, 235, 0.5);
        }

        /* Seamless instant content swap */
        .content-body {
            opacity: 1;
            transition: opacity 0.12s ease;
        }
        .content-body.page-transitioning {
            opacity: 0.6;
        }

        @media (max-width: 992px) {
            .content-body { padding: 18px 14px; }
        }

        @media (max-width: 768px) {
            .app-sidebar,
            .sidebar-backdrop {
                display: none !important;
            }
            .app-main {
                margin-left: 0 !important;
            }
            .app-topbar {
                padding: 0 14px;
                height: 60px;
                gap: 10px;
            }
            .search-pill-box {
                width: 100%;
                max-width: 210px;
                padding: 7px 12px;
            }
            .topbar-actions {
                gap: 8px;
                flex-shrink: 0;
            }
            .content-body {
                padding: 16px 14px 92px;
            }
            .oripio-card {
                padding: 16px;
                border-radius: 16px;
            }
            .stat-ring-card {
                padding: 10px 6px !important;
                border-radius: 14px !important;
                gap: 6px !important;
                height: 100%;
            }
            .stat-ring-circle {
                width: 36px !important;
                height: 36px !important;
                font-size: 0.72rem !important;
                border-width: 2px !important;
            }
            .stat-ring-label {
                font-size: 0.64rem !important;
                line-height: 1.2 !important;
                text-align: center;
            }
            .oripio-table td {
                padding: 10px 12px;
                font-size: 0.8rem;
            }
        }

        @media (max-width: 576px) {
            .search-pill-box {
                max-width: 155px;
            }
            .content-body h2 {
                font-size: 1.4rem !important;
            }
            .pill-date-btn, .pill-action-dark {
                padding: 7px 13px;
                font-size: 0.78rem;
            }
            .btn-send-money, .btn-request-money {
                padding: 9px 14px;
                font-size: 0.8rem;
                flex: 1;
                justify-content: center;
            }
        }

        /* Mobile Bottom Navigation (Downbar) */
        .mobile-bottom-nav {
            display: none;
            position: fixed;
            bottom: 0;
            left: 0;
            right: 0;
            z-index: 1050;
            background: var(--surface-white);
            border-top: 1px solid var(--border-subtle);
            box-shadow: 0 -4px 16px rgba(0, 0, 0, 0.04);
            padding: 8px 6px calc(8px + env(safe-area-inset-bottom));
            justify-content: space-around;
            align-items: center;
        }

        @media (max-width: 768px) {
            .mobile-bottom-nav {
                display: flex;
            }
        }

        .mobile-bottom-item {
            position: relative;
            flex: 1;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            gap: 4px;
            text-decoration: none;
            color: var(--text-muted);
            padding: 4px 2px;
            transition: color 0.15s ease, transform 0.15s ease;
            -webkit-tap-highlight-color: transparent;
        }

        .mobile-bottom-item:active {
            transform: scale(0.95);
        }

        .mobile-bottom-icon-wrap {
            position: relative;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            height: 24px;
        }

        .mobile-bottom-item .mobile-bottom-icon {
            font-size: 1.18rem;
            color: var(--text-muted) !important;
            transition: color 0.15s ease;
        }

        .mobile-bottom-label {
            font-size: 0.68rem;
            font-weight: 500;
            line-height: 1.1;
            letter-spacing: -0.01em;
            white-space: nowrap;
        }

        .mobile-bottom-item.active {
            color: var(--brand-blue);
        }

        .mobile-bottom-item.active .mobile-bottom-icon {
            color: var(--brand-blue) !important;
        }

        .mobile-bottom-item.active .mobile-bottom-label {
            font-weight: 700;
        }

        .mobile-bottom-badge {
            position: absolute;
            top: -5px;
            right: -11px;
            background: #EF4444;
            color: #FFFFFF;
            font-size: 0.6rem;
            font-weight: 700;
            line-height: 1;
            padding: 2px 5px;
            border-radius: 9999px;
            border: 1.5px solid #FFFFFF;
        }

        /* Global form focus: plain neutral border, no blue shadow/ring */
        input:focus,
        input:focus-visible,
        textarea:focus,
        textarea:focus-visible,
        select:focus,
        select:focus-visible,
        .form-control:focus,
        .form-select:focus {
            outline: none !important;
            box-shadow: none !important;
            border-color: #94A3B8 !important;
        }

        /* Ring Summary Cards */
        .stat-ring-card {
            background: #FFFFFF;
            border: 1px solid #E2E8F0;
            border-radius: 16px;
            padding: 22px 16px;
            text-align: center;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            gap: 10px;
            height: 100%;
            transition: border-color 0.2s ease;
        }
        .stat-ring-card:hover {
            border-color: #CBD5E1;
        }
        .stat-ring-circle {
            width: 52px;
            height: 52px;
            border-radius: 9999px;
            border: 2px solid #2563EB;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 800;
            font-size: 1.05rem;
            color: var(--text-heading);
            background: #FFFFFF;
            line-height: 1;
        }
        .stat-ring-circle.ring-blue { border-color: #2563EB; }
        .stat-ring-circle.ring-emerald { border-color: #10B981; }
        .stat-ring-circle.ring-slate { border-color: #64748B; }
        .stat-ring-circle.ring-amber { border-color: #F59E0B; }
        .stat-ring-circle.ring-red { border-color: #EF4444; }
        .stat-ring-label {
            font-size: 0.85rem;
            font-weight: 700;
            color: var(--text-heading);
        }
    </style>
</head>
<body class="sidebar-closed">

<!-- Instant Navigation Top Loader -->
<div id="instant-progress-bar"></div>

<!-- Backdrop for mobile/tablet overlay -->
<div class="sidebar-backdrop" id="sidebarBackdrop"></div>

<div class="app-layout">
    <!-- Sidebar Oripio (Collapsible) -->
    <aside class="app-sidebar" id="appSidebar">
        <!-- Logo -->
        <div class="sidebar-brand">
            <a href="index.php" class="sidebar-brand-logo" title="Robin.">
                <img src="../favicon-clean.png" alt="Logo" class="sidebar-brand-img" style="width: 28px; height: 28px; object-fit: contain; border-radius: 6px;">
                <span class="brand-name">Robin.</span>
            </a>
            <button type="button" class="sidebar-close-btn" id="sidebarCloseBtn" title="Tutup Sidebar">
                <i class="fa-solid fa-angles-left"></i>
            </button>
        </div>

        <a href="index.php" class="sidebar-nav-link <?= $currentPage === 'index.php' ? 'active' : '' ?>" title="Dashboard">
            <i class="fa-solid fa-shapes sidebar-nav-icon"></i>
            <span class="nav-label">Dashboard</span>
        </a>
        <a href="agents.php" class="sidebar-nav-link <?= ($currentPage === 'agents.php' || $currentPage === 'persona.php') ? 'active' : '' ?>" title="Agents">
            <i class="fa-solid fa-robot sidebar-nav-icon"></i>
            <span class="nav-label">Agents</span>
            <span class="sidebar-badge" style="background: #EFF6FF; color: #2563EB; font-weight: 700;">PRO</span>
        </a>
        <a href="reminders.php" class="sidebar-nav-link <?= $currentPage === 'reminders.php' ? 'active' : '' ?>" title="Jadwal">
            <i class="fa-regular fa-calendar-check sidebar-nav-icon"></i>
            <span class="nav-label">Jadwal</span>
            <span class="sidebar-badge">16</span>
        </a>
        <a href="journals.php" class="sidebar-nav-link <?= $currentPage === 'journals.php' ? 'active' : '' ?>" title="Tugas">
            <i class="fa-solid fa-list-check sidebar-nav-icon"></i>
            <span class="nav-label">Tugas</span>
        </a>
        <a href="finance.php" class="sidebar-nav-link <?= $currentPage === 'finance.php' ? 'active' : '' ?>" title="Keuangan">
            <i class="fa-solid fa-wallet sidebar-nav-icon"></i>
            <span class="nav-label">Keuangan</span>
        </a>
    </aside>

    <!-- Mobile Bottom Navigation (Downbar) -->
    <nav class="mobile-bottom-nav" aria-label="Navigasi Mobile">
        <a href="index.php" class="mobile-bottom-item <?= $currentPage === 'index.php' ? 'active' : '' ?>">
            <span class="mobile-bottom-icon-wrap">
                <i class="fa-solid fa-shapes mobile-bottom-icon"></i>
            </span>
            <span class="mobile-bottom-label">Beranda</span>
        </a>
        <a href="agents.php" class="mobile-bottom-item <?= ($currentPage === 'agents.php' || $currentPage === 'persona.php') ? 'active' : '' ?>">
            <span class="mobile-bottom-icon-wrap">
                <i class="fa-solid fa-robot mobile-bottom-icon"></i>
            </span>
            <span class="mobile-bottom-label">Agents</span>
        </a>
        <a href="reminders.php" class="mobile-bottom-item <?= $currentPage === 'reminders.php' ? 'active' : '' ?>">
            <span class="mobile-bottom-icon-wrap">
                <i class="fa-regular fa-calendar-check mobile-bottom-icon"></i>
                <span class="mobile-bottom-badge">16</span>
            </span>
            <span class="mobile-bottom-label">Jadwal</span>
        </a>
        <a href="journals.php" class="mobile-bottom-item <?= $currentPage === 'journals.php' ? 'active' : '' ?>">
            <span class="mobile-bottom-icon-wrap">
                <i class="fa-solid fa-list-check mobile-bottom-icon"></i>
            </span>
            <span class="mobile-bottom-label">Tugas</span>
        </a>
        <a href="finance.php" class="mobile-bottom-item <?= $currentPage === 'finance.php' ? 'active' : '' ?>">
            <span class="mobile-bottom-icon-wrap">
                <i class="fa-solid fa-wallet mobile-bottom-icon"></i>
            </span>
            <span class="mobile-bottom-label">Keuangan</span>
        </a>
    </nav>

    <!-- Main Container -->
    <div class="app-main" id="appMain">
        <!-- Top Navigation Bar -->
        <header class="app-topbar">
            <!-- Left Actions: Search Bar -->
            <div class="d-flex align-items-center">
                <div class="search-pill-box">
                    <i class="fa-solid fa-magnifying-glass text-muted small"></i>
                    <input type="text" placeholder="Search">
                </div>
            </div>

            <!-- Right Actions & Profile -->
            <div class="topbar-actions">
                <a href="#" class="topbar-icon-btn position-relative" title="Notifications">
                    <i class="fa-regular fa-bell"></i>
                </a>

                <div class="dropdown">
                    <a href="#" class="topbar-user text-decoration-none" data-bs-toggle="dropdown" aria-expanded="false">
                        <img src="../favicon-clean.png" class="user-avatar-circle" alt="Robin" style="object-fit: contain; background: #ffffff; padding: 3px;">
                        <i class="fa-solid fa-chevron-down text-muted" style="font-size: 0.7rem;"></i>
                    </a>
                    <ul class="dropdown-menu dropdown-menu-end shadow-sm border border-light-subtle rounded-3 p-2 mt-2" style="font-size: 0.85rem; min-width: 170px;">
                        <li><span class="dropdown-header small text-muted">Robin</span></li>
                        <li><hr class="dropdown-divider my-1"></li>
                        <li><a class="dropdown-item rounded-2 py-2 text-danger fw-semibold d-flex align-items-center gap-2" href="logout.php"><i class="fa-solid fa-arrow-right-from-bracket text-danger"></i> Log out</a></li>
                    </ul>
                </div>
            </div>
        </header>

        <div class="content-body">
