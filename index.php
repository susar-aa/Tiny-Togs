<?php
/**
 * Tiny Togs - Internal Systems Portal
 * Secured by 5-Digit PIN System with User-Specific Tile Visibility
 */

require_once __DIR__ . '/portal_auth.php';

// Handle API / AJAX Actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? ($_GET['action'] ?? '');
    header('Content-Type: application/json; charset=utf-8');

    // 1. PIN Verification
    if ($action === 'verify_pin') {
        $pin = (string)($_POST['pin'] ?? '');
        $result = portal_verify_pin($pin);
        echo json_encode($result);
        exit;
    }

    // Following actions require active Admin authentication
    $currentUser = portal_current_user();
    if (!$currentUser || empty($currentUser['is_admin'])) {
        echo json_encode(['success' => false, 'message' => 'Unauthorized access.']);
        exit;
    }

    // 2. User Management Actions
    if ($action === 'get_users') {
        $users = portal_get_users();
        echo json_encode(['success' => true, 'users' => $users]);
        exit;
    }

    if ($action === 'create_user') {
        $name = (string)($_POST['name'] ?? '');
        $pin = (string)($_POST['pin'] ?? '');
        $isAdmin = (int)($_POST['is_admin'] ?? 0);
        $tiles = isset($_POST['tiles']) && is_array($_POST['tiles']) ? $_POST['tiles'] : [];

        $res = portal_create_user($name, $pin, $isAdmin, $tiles);
        echo json_encode($res);
        exit;
    }

    if ($action === 'update_user') {
        $id = (int)($_POST['id'] ?? 0);
        $name = (string)($_POST['name'] ?? '');
        $pin = isset($_POST['pin']) && trim($_POST['pin']) !== '' ? (string)$_POST['pin'] : null;
        $isAdmin = (int)($_POST['is_admin'] ?? 0);
        $tiles = isset($_POST['tiles']) && is_array($_POST['tiles']) ? $_POST['tiles'] : [];

        $res = portal_update_user($id, $name, $pin, $isAdmin, $tiles);
        echo json_encode($res);
        exit;
    }

    if ($action === 'delete_user') {
        $id = (int)($_POST['id'] ?? 0);
        $res = portal_delete_user($id);
        echo json_encode($res);
        exit;
    }

    echo json_encode(['success' => false, 'message' => 'Unknown action.']);
    exit;
}

// Handle Logout
if (isset($_GET['action']) && $_GET['action'] === 'logout') {
    portal_logout();
    header("Location: index.php");
    exit;
}

$isLoggedIn = portal_is_logged_in();
$currentUser = portal_current_user();
$catalog = portal_get_tiles_catalog();

// Filter tiles based on logged-in user permissions
$visibleTiles = [];
if ($isLoggedIn && $currentUser) {
    $allowedKeys = $currentUser['allowed_tiles'] ?? [];
    foreach ($allowedKeys as $k) {
        if (isset($catalog[$k])) {
            $visibleTiles[$k] = $catalog[$k];
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Curtiss Portal</title>
    <link rel="manifest" href="manifest.webmanifest">
    <meta name="theme-color" content="#2563eb">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="default">
    <meta name="apple-mobile-web-app-title" content="Curtiss Portal">
    <link rel="icon" type="image/png" href="icons/icon-192.png">
    <link rel="apple-touch-icon" href="icons/icon-192.png">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <style>
        *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }

        :root {
            --blue: #007aff;
            --blue-light: #e8f3ff;
            --green: #34c759;
            --green-light: #e6f9ed;
            --purple: #af52de;
            --purple-light: #f3eafb;
            --orange: #ff9500;
            --orange-light: #fff5e6;
            --rose: #ff2d55;
            --rose-light: #ffe6eb;
            --bg: #f2f2f7;
            --card: #ffffff;
            --label: #1c1c1e;
            --secondary: #6b6b70;
            --tertiary: #aeaeb2;
            --separator: #e5e5ea;
            --radius: 20px;
            --shadow: 0 4px 24px rgba(0,0,0,0.06);
            --shadow-hover: 0 12px 36px rgba(0,0,0,0.11);
            --font: -apple-system, BlinkMacSystemFont, "Inter", "SF Pro Display", "Segoe UI", sans-serif;
        }

        html, body {
            min-height: 100%;
            font-family: var(--font);
            background: var(--bg);
            color: var(--label);
            -webkit-font-smoothing: antialiased;
        }

        body {
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            min-height: 100vh;
            padding: 1rem 1.5rem;
            background:
                radial-gradient(800px 420px at 82% -5%, rgba(99, 102, 241, 0.12), transparent 60%),
                radial-gradient(650px 380px at 12% 105%, rgba(14, 165, 233, 0.09), transparent 60%),
                var(--bg);
        }

        .portal {
            width: 100%;
            max-width: 1220px;
            margin: auto;
        }

        /* Top Nav / Status Bar */
        .portal-topbar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 1.15rem;
            padding: 0.25rem 0;
            background: transparent;
            border: none;
            box-shadow: none;
        }

        .portal-user-badge {
            display: flex;
            align-items: center;
            gap: 0.6rem;
            font-size: 0.9rem;
            font-weight: 600;
            color: var(--label);
        }

        .user-avatar-circle {
            width: 32px;
            height: 32px;
            border-radius: 50%;
            background: linear-gradient(135deg, #007aff, #5ac8fa);
            color: #fff;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 0.85rem;
        }

        .admin-chip {
            background: #eef2ff;
            color: #4f46e5;
            font-size: 0.72rem;
            font-weight: 700;
            padding: 0.2rem 0.55rem;
            border-radius: 20px;
            text-transform: uppercase;
            letter-spacing: 0.04em;
        }

        .topbar-actions {
            display: flex;
            align-items: center;
            gap: 0.75rem;
        }

        .portal-btn {
            appearance: none;
            border: none;
            background: transparent;
            font-family: inherit;
            font-size: 0.85rem;
            font-weight: 600;
            padding: 0.5rem 0.9rem;
            border-radius: 10px;
            cursor: pointer;
            transition: all 0.2s ease;
            display: inline-flex;
            align-items: center;
            gap: 0.45rem;
            text-decoration: none;
        }

        .btn-glass {
            background: #fff;
            color: var(--label);
            border: 1px solid var(--separator);
        }
        .btn-glass:hover {
            background: #f8f8fa;
            border-color: #d1d1d6;
        }

        .btn-logout {
            background: #fff0f3;
            color: #e11d48;
            border: 1px solid #ffd1dc;
        }
        .btn-logout:hover {
            background: #ffe4e8;
        }
        .btn-install-pwa {
            display: none;
            background: linear-gradient(135deg, #2563eb 0%, #4f46e5 100%);
            color: #ffffff;
            border: 1px solid rgba(37, 99, 235, 0.3);
            box-shadow: 0 4px 12px rgba(37, 99, 235, 0.25);
        }
        .btn-install-pwa:hover {
            background: linear-gradient(135deg, #1d4ed8 0%, #4338ca 100%);
            transform: translateY(-1px);
            box-shadow: 0 6px 16px rgba(37, 99, 235, 0.35);
        }
        #pwa-install-btn-login {
            margin: 12px auto 0;
            padding: 8px 16px;
            font-size: 0.78rem;
        }

        /* Header */
        .portal-header {
            text-align: center;
            margin-bottom: 1.35rem;
        }

        .portal-logo {
            width: 56px;
            height: 56px;
            background: rgba(255, 255, 255, 0.96);
            border: 1px solid rgba(15, 23, 42, 0.08);
            border-radius: 16px;
            padding: 8px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            margin-bottom: 0.65rem;
            box-shadow: 0 8px 24px rgba(15, 23, 42, 0.1);
        }

        .portal-header h1 {
            font-size: 1.75rem;
            font-weight: 700;
            letter-spacing: -0.03em;
            color: var(--label);
            margin-bottom: 0.25rem;
        }

        .portal-header p {
            font-size: 1rem;
            color: var(--secondary);
            font-weight: 400;
        }

        /* Cards Grid */
        .cards-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(215px, 1fr));
            gap: 1.25rem;
        }

        @media (min-width: 1100px) {
            .cards-grid.has-5 {
                grid-template-columns: repeat(5, 1fr);
            }
        }

        .sys-card {
            background: var(--card);
            border-radius: var(--radius);
            padding: 1.35rem 1.35rem;
            text-decoration: none;
            color: var(--label);
            box-shadow: var(--shadow);
            border: 1.5px solid transparent;
            transition: transform 0.25s ease, box-shadow 0.25s ease, border-color 0.25s ease;
            display: flex;
            flex-direction: column;
            position: relative;
            overflow: hidden;
        }

        .sys-card:hover {
            transform: translateY(-5px);
            box-shadow: var(--shadow-hover);
        }

        /* Color variations */
        .sys-card.blue:hover { border-color: rgba(0,122,255,0.35); }
        .sys-card.blue .card-icon-wrap { background: var(--blue-light); color: var(--blue); }
        .sys-card.blue .card-arrow { color: var(--blue); }
        .sys-card.blue .card-label { color: var(--blue); }

        .sys-card.green:hover { border-color: rgba(52,199,89,0.35); }
        .sys-card.green .card-icon-wrap { background: var(--green-light); color: var(--green); }
        .sys-card.green .card-arrow { color: var(--green); }
        .sys-card.green .card-label { color: var(--green); }

        .sys-card.purple:hover { border-color: rgba(175,82,222,0.35); }
        .sys-card.purple .card-icon-wrap { background: var(--purple-light); color: var(--purple); }
        .sys-card.purple .card-arrow { color: var(--purple); }
        .sys-card.purple .card-label { color: var(--purple); }

        .sys-card.orange:hover { border-color: rgba(255,149,0,0.35); }
        .sys-card.orange .card-icon-wrap { background: var(--orange-light); color: var(--orange); }
        .sys-card.orange .card-arrow { color: var(--orange); }
        .sys-card.orange .card-label { color: var(--orange); }

        .sys-card.rose:hover { border-color: rgba(255,45,85,0.35); }
        .sys-card.rose .card-icon-wrap { background: var(--rose-light); color: var(--rose); }
        .sys-card.rose .card-arrow { color: var(--rose); }
        .sys-card.rose .card-label { color: var(--rose); }

        .card-icon-wrap {
            width: 44px;
            height: 44px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.15rem;
            margin-bottom: 0.9rem;
            transition: transform 0.25s ease;
        }

        .sys-card:hover .card-icon-wrap {
            transform: scale(1.08);
        }

        .sys-card h2 {
            font-size: 1.06rem;
            font-weight: 700;
            letter-spacing: -0.01em;
            margin-bottom: 0.4rem;
        }

        .sys-card p {
            font-size: 0.83rem;
            color: var(--secondary);
            line-height: 1.45;
            flex-grow: 1;
            margin-bottom: 1rem;
        }

        .card-footer {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding-top: 0.75rem;
            border-top: 1px solid var(--separator);
        }

        .card-label {
            font-size: 0.85rem;
            font-weight: 600;
        }

        .card-arrow {
            width: 30px;
            height: 30px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 0.8rem;
            background: rgba(0,0,0,0.04);
            transition: transform 0.2s ease, background 0.2s ease;
        }

        .sys-card:hover .card-arrow {
            transform: translateX(3px);
            background: rgba(0,0,0,0.07);
        }

        /* Empty state */
        .empty-tiles-box {
            background: #fff;
            border-radius: var(--radius);
            padding: 3rem 2rem;
            text-align: center;
            box-shadow: var(--shadow);
            max-width: 500px;
            margin: auto;
        }

        /* Footer */
        .portal-footer {
            text-align: center;
            margin-top: 1.35rem;
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 0.5rem;
        }

        /* Curtiss Developer Credit Badge (Exact Match to Design) */
        .curtiss-credit-pill {
            display: inline-flex;
            align-items: center;
            gap: 0.65rem;
            padding: 0.65rem 1.6rem;
            background: #ffffff;
            border-radius: 9999px;
            border: 1px solid rgba(0, 0, 0, 0.08);
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.04);
            text-decoration: none;
            color: #475569;
            font-size: 0.88rem;
            transition: all 0.25s cubic-bezier(0.16, 1, 0.3, 1);
        }

        .curtiss-credit-pill:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 28px rgba(0, 0, 0, 0.09);
            border-color: rgba(0, 0, 0, 0.15);
            color: #0f172a;
        }

        .curtiss-icon {
            color: #0f172a;
            flex-shrink: 0;
        }

        .curtiss-text {
            display: inline-flex;
            align-items: center;
            gap: 0.35rem;
            white-space: nowrap;
        }

        .curtiss-brand {
            font-weight: 800;
            color: #0f172a;
            letter-spacing: 0.04em;
        }

        .curtiss-dot {
            color: #94a3b8;
            margin: 0 0.2rem;
            font-size: 0.8rem;
        }

        .curtiss-url {
            color: #0f172a;
            font-weight: 600;
        }

        .curtiss-arrow {
            color: #64748b;
            margin-left: 0.1rem;
            transition: transform 0.2s ease;
        }

        .curtiss-credit-pill:hover .curtiss-arrow {
            transform: translate(2px, -2px);
            color: #0f172a;
        }

        .portal-version-tag {
            font-size: 0.8rem;
            color: var(--tertiary);
            font-weight: 400;
        }

        /* ========================================================
           PIN LOGIN CONTAINER (Modern Minimal Fit-to-Screen)
           ======================================================== */
        .pin-wrapper {
            width: 100%;
            max-width: 340px;
            margin: auto;
            text-align: center;
        }

        .pin-card {
            background: rgba(255, 255, 255, 0.92);
            backdrop-filter: blur(20px);
            -webkit-backdrop-filter: blur(20px);
            border-radius: 26px;
            padding: 1.65rem 1.75rem 1.35rem;
            box-shadow: 0 20px 50px -12px rgba(15, 23, 42, 0.12), 0 4px 12px rgba(15, 23, 42, 0.04);
            border: 1px solid rgba(255, 255, 255, 0.85);
        }

        .pin-brand-icon {
            width: 50px;
            height: 50px;
            background: rgba(255, 255, 255, 0.96);
            border: 1px solid rgba(15, 23, 42, 0.08);
            border-radius: 14px;
            padding: 7px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            margin-bottom: 0.75rem;
            box-shadow: 0 8px 20px -4px rgba(15, 23, 42, 0.12);
        }

        .pin-dots {
            display: flex;
            justify-content: center;
            gap: 12px;
            margin: 1.1rem 0 0.65rem;
        }

        .pin-dot {
            width: 14px;
            height: 14px;
            border-radius: 50%;
            border: 2px solid #cbd5e1;
            background: #f8fafc;
            transition: all 0.18s cubic-bezier(0.175, 0.885, 0.32, 1.275);
        }

        .pin-dot.filled {
            background: #2563eb;
            border-color: #2563eb;
            transform: scale(1.18);
            box-shadow: 0 0 0 4px rgba(37, 99, 235, 0.15);
        }

        .pin-keypad {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 10px 14px;
            max-width: 224px;
            margin: 0.45rem auto 0;
        }

        .pin-btn {
            width: 56px;
            height: 56px;
            margin: auto;
            border-radius: 50%;
            border: 1px solid #e2e8f0;
            background: #f8fafc;
            color: #0f172a;
            font-family: inherit;
            font-size: 1.35rem;
            font-weight: 600;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            box-shadow: 0 1px 2px rgba(15, 23, 42, 0.04);
            transition: all 0.14s ease;
            user-select: none;
            -webkit-user-select: none;
        }

        .pin-btn:hover {
            background: #eef2ff;
            border-color: #c7d2fe;
            transform: translateY(-1px);
            box-shadow: 0 4px 10px rgba(37, 99, 235, 0.1);
        }

        .pin-btn:active {
            background: #0f172a;
            border-color: #0f172a;
            color: #fff;
            transform: scale(0.93);
        }

        .pin-btn.btn-action {
            font-size: 1rem;
            background: transparent;
            border-color: transparent;
            box-shadow: none;
            color: #64748b;
        }
        .pin-btn.btn-action:hover {
            background: #f1f5f9;
            color: #0f172a;
            box-shadow: none;
            transform: none;
        }

        .pin-error-alert {
            min-height: 20px;
            font-size: 0.8rem;
            color: #ef4444;
            font-weight: 500;
            margin-top: 0.35rem;
            transition: opacity 0.2s ease;
        }

        .pin-hint {
            font-size: 0.72rem;
            color: #94a3b8;
            margin-top: 1rem;
        }

        /* Shake Animation */
        @keyframes pinShake {
            0%, 100% { transform: translateX(0); }
            20%, 60% { transform: translateX(-10px); }
            40%, 80% { transform: translateX(10px); }
        }
        .shake {
            animation: pinShake 0.45s ease;
        }

        /* ========================================================
           USER MANAGEMENT MODAL
           ======================================================== */
        .modal-overlay {
            position: fixed;
            inset: 0;
            background: rgba(0, 0, 0, 0.45);
            backdrop-filter: blur(8px);
            -webkit-backdrop-filter: blur(8px);
            display: none;
            align-items: center;
            justify-content: center;
            z-index: 1000;
            padding: 1rem;
            opacity: 0;
            transition: opacity 0.25s ease;
        }

        .modal-overlay.active {
            display: flex;
            opacity: 1;
        }

        .modal-card {
            background: #ffffff;
            border-radius: 24px;
            width: 100%;
            max-width: 680px;
            max-height: 90vh;
            overflow-y: auto;
            box-shadow: 0 20px 60px rgba(0,0,0,0.2);
            padding: 2rem;
            position: relative;
            transform: translateY(20px);
            transition: transform 0.25s ease;
        }

        .modal-overlay.active .modal-card {
            transform: translateY(0);
        }

        .modal-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 1.5rem;
            padding-bottom: 1rem;
            border-bottom: 1px solid var(--separator);
        }

        .modal-header h3 {
            font-size: 1.3rem;
            font-weight: 700;
            display: flex;
            align-items: center;
            gap: 0.6rem;
        }

        .close-btn {
            background: #f2f2f7;
            border: none;
            width: 32px;
            height: 32px;
            border-radius: 50%;
            font-size: 1rem;
            color: var(--secondary);
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: background 0.2s ease;
        }
        .close-btn:hover { background: #e5e5ea; }

        /* Form elements inside modal */
        .form-group {
            margin-bottom: 1.25rem;
        }

        .form-label {
            display: block;
            font-size: 0.85rem;
            font-weight: 600;
            color: var(--label);
            margin-bottom: 0.4rem;
        }

        .form-input {
            width: 100%;
            padding: 0.75rem 1rem;
            font-family: inherit;
            font-size: 0.95rem;
            border-radius: 12px;
            border: 1px solid var(--separator);
            background: #fafafa;
            color: var(--label);
            transition: border-color 0.2s, background 0.2s;
        }
        .form-input:focus {
            outline: none;
            border-color: var(--blue);
            background: #fff;
            box-shadow: 0 0 0 3px rgba(0, 122, 255, 0.15);
        }

        /* Tile Checkbox Selection Grid */
        .tiles-checklist {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
            gap: 0.75rem;
            margin-top: 0.5rem;
        }

        .tile-check-label {
            display: flex;
            align-items: center;
            gap: 0.65rem;
            padding: 0.75rem 0.9rem;
            border: 1.5px solid var(--separator);
            border-radius: 12px;
            cursor: pointer;
            font-size: 0.88rem;
            font-weight: 500;
            transition: all 0.2s ease;
            background: #fff;
            user-select: none;
        }

        .tile-check-label:hover {
            border-color: #c7c7cc;
            background: #f9f9fb;
        }

        .tile-check-label input[type="checkbox"] {
            width: 18px;
            height: 18px;
            accent-color: var(--blue);
            cursor: pointer;
        }

        .tile-check-label.checked {
            border-color: var(--blue);
            background: var(--blue-light);
            color: #004085;
        }

        /* User List Table */
        .users-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 1rem;
            font-size: 0.88rem;
        }

        .users-table th {
            text-align: left;
            padding: 0.6rem 0.8rem;
            border-bottom: 1px solid var(--separator);
            color: var(--secondary);
            font-weight: 600;
            font-size: 0.78rem;
            text-transform: uppercase;
            letter-spacing: 0.05em;
        }

        .users-table td {
            padding: 0.85rem 0.8rem;
            border-bottom: 1px solid var(--separator);
            vertical-align: middle;
        }

        .badge-chip {
            display: inline-block;
            font-size: 0.7rem;
            font-weight: 600;
            padding: 0.2rem 0.5rem;
            border-radius: 6px;
            margin: 2px;
        }
        .chip-blue   { background: var(--blue-light); color: var(--blue); }
        .chip-green  { background: var(--green-light); color: var(--green); }
        .chip-purple { background: var(--purple-light); color: var(--purple); }
        .chip-orange { background: var(--orange-light); color: var(--orange); }
        .chip-rose   { background: var(--rose-light); color: var(--rose); }

        .btn-sm-action {
            padding: 0.35rem 0.65rem;
            font-size: 0.78rem;
            border-radius: 8px;
            border: 1px solid var(--separator);
            background: #fff;
            cursor: pointer;
            font-weight: 600;
        }
        .btn-sm-action:hover { background: #f2f2f7; }
        .btn-sm-danger { color: #ff3b30; }
        .btn-sm-danger:hover { background: #ffe5e5; border-color: #ffb3b3; }

        /* Fade-in animation */
        .fade-up {
            opacity: 0;
            transform: translateY(16px);
            animation: fadeUp 0.45s ease forwards;
        }
        .d1 { animation-delay: 0.04s; }
        .d2 { animation-delay: 0.12s; }
        .d3 { animation-delay: 0.20s; }
        .d4 { animation-delay: 0.28s; }
        .d5 { animation-delay: 0.36s; }

        @keyframes fadeUp {
            to { opacity: 1; transform: translateY(0); }
        }

        @media (max-width: 700px) {
            .cards-grid { grid-template-columns: 1fr; }
            .portal-header h1 { font-size: 1.7rem; }
            .portal-topbar { flex-direction: column; gap: 0.75rem; text-align: center; }
            .modal-card { padding: 1.5rem; }
        }
    </style>
</head>
<body>

<?php if (!$isLoggedIn): ?>
<!-- ========================================================
     SCREEN 1: 5-DIGIT PIN AUTHENTICATION SCREEN
     ======================================================== -->
<div class="pin-wrapper fade-up d1">
    <div class="pin-card" id="pin-card">
        <div class="pin-brand-icon">
            <img src="icons/logo.png" alt="Curtiss Portal" style="width: 100%; height: 100%; object-fit: contain;">
        </div>
        <h2 style="font-size: 1.32rem; font-weight: 700; letter-spacing: -0.02em; margin-bottom: 0.2rem;">Tiny Togs Portal</h2>
        <p style="font-size: 0.82rem; color: var(--secondary); margin-bottom: 0;">Enter your 5-digit PIN to continue</p>

        <!-- 5 PIN Dots -->
        <div class="pin-dots" id="pin-dots">
            <div class="pin-dot" id="dot-0"></div>
            <div class="pin-dot" id="dot-1"></div>
            <div class="pin-dot" id="dot-2"></div>
            <div class="pin-dot" id="dot-3"></div>
            <div class="pin-dot" id="dot-4"></div>
        </div>

        <div class="pin-error-alert" id="pin-error"></div>

        <!-- Touch/Click Keypad -->
        <div class="pin-keypad">
            <button type="button" class="pin-btn" onclick="pressKey('1')">1</button>
            <button type="button" class="pin-btn" onclick="pressKey('2')">2</button>
            <button type="button" class="pin-btn" onclick="pressKey('3')">3</button>
            
            <button type="button" class="pin-btn" onclick="pressKey('4')">4</button>
            <button type="button" class="pin-btn" onclick="pressKey('5')">5</button>
            <button type="button" class="pin-btn" onclick="pressKey('6')">6</button>
            
            <button type="button" class="pin-btn" onclick="pressKey('7')">7</button>
            <button type="button" class="pin-btn" onclick="pressKey('8')">8</button>
            <button type="button" class="pin-btn" onclick="pressKey('9')">9</button>
            
            <button type="button" class="pin-btn btn-action" onclick="clearPin()" title="Clear">C</button>
            <button type="button" class="pin-btn" onclick="pressKey('0')">0</button>
            <button type="button" class="pin-btn btn-action" onclick="deleteDigit()" title="Backspace">
                <i class="fa-solid fa-delete-left"></i>
            </button>
        </div>

        <div class="pin-hint">
            <i class="fa-solid fa-shield-halved me-1"></i> Protected by Rate-Limited PIN Security
        </div>
        <button type="button" class="portal-btn btn-install-pwa" id="pwa-install-btn-login" onclick="installCurtissPwa()">
            <i class="fa-solid fa-download"></i> Install App
        </button>
    </div>

    <div class="portal-footer">
        <a href="https://www.trycurtiss.com" target="_blank" rel="noopener noreferrer" class="curtiss-credit-pill" title="Designed & Developed with CURTISS">
            <img src="icons/logo.png" alt="CURTISS" class="curtiss-icon" style="width: 18px; height: 18px; object-fit: contain;">
            <span class="curtiss-text">
                Designed &amp; Developed with <strong class="curtiss-brand">CURTISS</strong> <span class="curtiss-dot">&bull;</span> <span class="curtiss-url">www.trycurtiss.com</span>
            </span>
            <svg class="curtiss-arrow" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round">
                <line x1="7" y1="17" x2="17" y2="7"></line>
                <polyline points="7 7 17 7 17 17"></polyline>
            </svg>
        </a>
        <div class="portal-version-tag">
            Tiny Togs &mdash; Internal Systems Portal &bull; v2.5
        </div>
    </div>
</div>

<script>
    let currentPin = '';
    const maxDigits = 5;
    const pinDots = [
        document.getElementById('dot-0'),
        document.getElementById('dot-1'),
        document.getElementById('dot-2'),
        document.getElementById('dot-3'),
        document.getElementById('dot-4')
    ];
    const pinCard = document.getElementById('pin-card');
    const pinError = document.getElementById('pin-error');
    let isSubmitting = false;

    function updateDots() {
        for (let i = 0; i < maxDigits; i++) {
            if (i < currentPin.length) {
                pinDots[i].classList.add('filled');
            } else {
                pinDots[i].classList.remove('filled');
            }
        }
    }

    function pressKey(digit) {
        if (isSubmitting || currentPin.length >= maxDigits) return;
        currentPin += digit;
        pinError.textContent = '';
        updateDots();

        if (currentPin.length === maxDigits) {
            submitPin();
        }
    }

    function deleteDigit() {
        if (isSubmitting || currentPin.length === 0) return;
        currentPin = currentPin.slice(0, -1);
        pinError.textContent = '';
        updateDots();
    }

    function clearPin() {
        if (isSubmitting) return;
        currentPin = '';
        pinError.textContent = '';
        updateDots();
    }

    async function submitPin() {
        isSubmitting = true;
        try {
            const formData = new FormData();
            formData.append('action', 'verify_pin');
            formData.append('pin', currentPin);

            const res = await fetch('index.php', {
                method: 'POST',
                body: formData
            });
            const data = await res.json();

            if (data.success) {
                // Instantly reload to display dashboard
                window.location.reload();
            } else {
                pinError.textContent = data.message || 'Incorrect PIN';
                pinCard.classList.add('shake');
                setTimeout(() => {
                    pinCard.classList.remove('shake');
                    clearPin();
                    isSubmitting = false;
                }, 500);
            }
        } catch (err) {
            pinError.textContent = 'Connection error. Please try again.';
            isSubmitting = false;
            clearPin();
        }
    }

    // Physical Keyboard Listener
    window.addEventListener('keydown', (e) => {
        if (e.key >= '0' && e.key <= '9') {
            pressKey(e.key);
        } else if (e.key === 'Backspace') {
            deleteDigit();
        } else if (e.key === 'Escape' || e.key === 'c' || e.key === 'C') {
            clearPin();
        }
    });
</script>

<?php else: ?>
<!-- ========================================================
     SCREEN 2: PORTAL DASHBOARD (AUTHENTICATED)
     ======================================================== -->
<div class="portal">
    <!-- Top Bar with Signed-in user details and controls -->
    <div class="portal-topbar fade-up d1">
        <div class="portal-user-badge">
            <div class="user-avatar-circle">
                <i class="fa-solid fa-user"></i>
            </div>
            <span><?= htmlspecialchars($currentUser['name'] ?? 'User') ?></span>
            <?php if (!empty($currentUser['is_admin'])): ?>
                <span class="admin-chip"><i class="fa-solid fa-crown me-1"></i> Admin</span>
            <?php endif; ?>
        </div>

        <div class="topbar-actions">
            <button type="button" class="portal-btn btn-install-pwa" id="pwa-install-btn-dash" onclick="installCurtissPwa()">
                <i class="fa-solid fa-download"></i> Install App
            </button>
            <?php if (!empty($currentUser['is_admin'])): ?>
                <button type="button" class="portal-btn btn-glass" onclick="openUsersModal()">
                    <i class="fa-solid fa-users-gear text-primary"></i> Manage Users
                </button>
            <?php endif; ?>
            <a href="index.php?action=logout" class="portal-btn btn-logout" title="Lock Portal">
                <i class="fa-solid fa-arrow-right-from-bracket"></i> Lock
            </a>
        </div>
    </div>

    <!-- Main Header -->
    <header class="portal-header fade-up d2">
        <div class="portal-logo">
            <img src="icons/logo.png" alt="Curtiss Portal" style="width: 100%; height: 100%; object-fit: contain;">
        </div>
        <h1>Tiny Togs Portal</h1>
        <p>Choose a system to get started</p>
    </header>

    <!-- Cards Grid (Filtered strictly by user permission) -->
    <?php if (empty($visibleTiles)): ?>
        <div class="empty-tiles-box fade-up d3">
            <div style="font-size: 2.5rem; color: var(--tertiary); margin-bottom: 1rem;">
                <i class="fa-solid fa-lock"></i>
            </div>
            <h3 style="font-size: 1.25rem; font-weight: 700; margin-bottom: 0.5rem;">No Systems Assigned</h3>
            <p style="font-size: 0.9rem; color: var(--secondary);">You currently do not have access permissions assigned to any portal applications. Please contact the administrator.</p>
        </div>
    <?php else: ?>
        <div class="cards-grid <?= (count($visibleTiles) >= 5) ? 'has-5' : '' ?>">
            <?php foreach ($visibleTiles as $tile): ?>
                <a href="<?= htmlspecialchars($tile['url']) ?>" target="_blank" class="sys-card <?= htmlspecialchars($tile['color']) ?> fade-up <?= htmlspecialchars($tile['delay']) ?>">
                    <div class="card-icon-wrap">
                        <i class="<?= htmlspecialchars($tile['icon']) ?>"></i>
                    </div>
                    <h2><?= htmlspecialchars($tile['name']) ?></h2>
                    <p><?= htmlspecialchars($tile['description']) ?></p>
                    <div class="card-footer">
                        <span class="card-label">Open System</span>
                        <div class="card-arrow">
                            <i class="fa-solid fa-arrow-right"></i>
                        </div>
                    </div>
                </a>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <div class="portal-footer fade-up d4">
        <a href="https://www.trycurtiss.com" target="_blank" rel="noopener noreferrer" class="curtiss-credit-pill" title="Designed & Developed with CURTISS">
            <img src="icons/logo.png" alt="CURTISS" class="curtiss-icon" style="width: 18px; height: 18px; object-fit: contain;">
            <span class="curtiss-text">
                Designed &amp; Developed with <strong class="curtiss-brand">CURTISS</strong> <span class="curtiss-dot">&bull;</span> <span class="curtiss-url">www.trycurtiss.com</span>
            </span>
            <svg class="curtiss-arrow" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round">
                <line x1="7" y1="17" x2="17" y2="7"></line>
                <polyline points="7 7 17 7 17 17"></polyline>
            </svg>
        </a>
        <div class="portal-version-tag">
            Tiny Togs &mdash; Internal Systems Portal &bull; v2.5
        </div>
    </div>
</div>

<!-- ========================================================
     USER MANAGEMENT MODAL (ADMINISTRATOR ONLY)
     ======================================================== -->
<?php if (!empty($currentUser['is_admin'])): ?>
<div class="modal-overlay" id="users-modal">
    <div class="modal-card">
        <div class="modal-header">
            <h3><i class="fa-solid fa-users-gear text-primary"></i> Portal User Management</h3>
            <button type="button" class="close-btn" onclick="closeUsersModal()">&times;</button>
        </div>

        <!-- View 1: Users Directory -->
        <div id="users-list-view">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 1rem;">
                <p style="font-size: 0.88rem; color: var(--secondary); margin: 0;">Configure 5-digit PINs and dashboard tile visibility per user.</p>
                <button type="button" class="portal-btn btn-glass" style="background: #007aff; color: #fff; border: none;" onclick="showAddUserForm()">
                    <i class="fa-solid fa-plus"></i> Add User
                </button>
            </div>

            <div id="users-table-container">
                <div style="text-align: center; padding: 2rem; color: var(--secondary);">
                    <i class="fa-solid fa-spinner fa-spin me-2"></i> Loading users...
                </div>
            </div>
        </div>

        <!-- View 2: Add / Edit User Form -->
        <div id="user-form-view" style="display: none;">
            <div style="display: flex; align-items: center; gap: 0.5rem; margin-bottom: 1.25rem;">
                <button type="button" class="btn-sm-action" onclick="showUsersList()"><i class="fa-solid fa-arrow-left me-1"></i> Back</button>
                <h4 id="form-title" style="font-size: 1.15rem; font-weight: 700; margin: 0;">Create New User</h4>
            </div>

            <form id="user-crud-form" onsubmit="handleUserFormSubmit(event)">
                <input type="hidden" id="edit-user-id" value="">

                <div class="form-group">
                    <label class="form-label" for="user-name-input">User / Station Name <span style="color:#ff3b30;">*</span></label>
                    <input type="text" id="user-name-input" class="form-input" placeholder="e.g. Cashier - Shop / Roster Manager" required maxlength="100">
                </div>

                <div class="form-group">
                    <label class="form-label" for="user-pin-input">
                        5-Digit Security PIN <span style="color:#ff3b30;">*</span>
                        <span id="pin-optional-note" style="font-weight: 400; color: var(--secondary); font-size: 0.8rem; display: none;">(Leave blank to keep unchanged)</span>
                    </label>
                    <input type="password" id="user-pin-input" class="form-input" placeholder="5 digits (e.g. 54321)" maxlength="5" pattern="[0-9]{5}" inputmode="numeric">
                    <small style="color: var(--secondary); font-size: 0.78rem;">Must be exactly 5 numeric digits (0-9). Each user must have a unique PIN.</small>
                </div>

                <div class="form-group" style="margin-bottom: 1.5rem;">
                    <label class="tile-check-label" style="display: inline-flex; border-color: #c7c7cc; background: #fafafa;">
                        <input type="checkbox" id="user-is-admin-input">
                        <span><strong>Administrator Privileges</strong> (Can manage users and configure access)</span>
                    </label>
                </div>

                <div class="form-group">
                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 0.5rem;">
                        <label class="form-label" style="margin: 0;">Allowed Dashboard Tiles <span style="color:#ff3b30;">*</span></label>
                        <div>
                            <button type="button" class="btn-sm-action" onclick="toggleAllTiles(true)">Select All</button>
                            <button type="button" class="btn-sm-action" onclick="toggleAllTiles(false)">Clear</button>
                        </div>
                    </div>
                    <small style="display: block; color: var(--secondary); font-size: 0.8rem; margin-bottom: 0.6rem;">Only checked systems will be visible on this user's portal dashboard upon PIN sign-in.</small>

                    <div class="tiles-checklist">
                        <?php foreach ($catalog as $tileId => $tile): ?>
                            <label class="tile-check-label" id="check-wrap-<?= $tileId ?>">
                                <input type="checkbox" name="tile_choice" value="<?= $tileId ?>" onchange="updateTileCheckStyle(this)">
                                <i class="<?= $tile['icon'] ?>" style="color: <?= $tile['hex'] ?>;"></i>
                                <span><?= htmlspecialchars($tile['name']) ?></span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                </div>

                <div id="form-error-msg" style="color: #ff3b30; font-size: 0.88rem; font-weight: 500; margin-bottom: 1rem;"></div>

                <div style="display: flex; justify-content: flex-end; gap: 0.75rem; border-top: 1px solid var(--separator); padding-top: 1.25rem;">
                    <button type="button" class="portal-btn btn-glass" onclick="showUsersList()">Cancel</button>
                    <button type="submit" class="portal-btn" style="background: #007aff; color: #fff;" id="save-user-btn">
                        <i class="fa-solid fa-check me-1"></i> Save User
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
    const usersModal = document.getElementById('users-modal');
    const usersListView = document.getElementById('users-list-view');
    const userFormView = document.getElementById('user-form-view');
    const usersTableContainer = document.getElementById('users-table-container');

    const formTitle = document.getElementById('form-title');
    const editUserId = document.getElementById('edit-user-id');
    const userNameInput = document.getElementById('user-name-input');
    const userPinInput = document.getElementById('user-pin-input');
    const userIsAdminInput = document.getElementById('user-is-admin-input');
    const pinOptionalNote = document.getElementById('pin-optional-note');
    const formErrorMsg = document.getElementById('form-error-msg');

    let allCatalogTiles = <?= json_encode(array_keys($catalog)) ?>;

    function openUsersModal() {
        usersModal.classList.add('active');
        showUsersList();
        loadUsers();
    }

    function closeUsersModal() {
        usersModal.classList.remove('active');
    }

    function showUsersList() {
        usersListView.style.display = 'block';
        userFormView.style.display = 'none';
        formErrorMsg.textContent = '';
    }

    function showAddUserForm() {
        usersListView.style.display = 'none';
        userFormView.style.display = 'block';
        formTitle.textContent = 'Create New User';
        editUserId.value = '';
        userNameInput.value = '';
        userPinInput.value = '';
        userPinInput.required = true;
        pinOptionalNote.style.display = 'none';
        userIsAdminInput.checked = false;
        formErrorMsg.textContent = '';

        // Default all tiles checked
        toggleAllTiles(true);
    }

    function showEditUserForm(user) {
        usersListView.style.display = 'none';
        userFormView.style.display = 'block';
        formTitle.textContent = 'Edit User: ' + user.name;
        editUserId.value = user.id;
        userNameInput.value = user.name;
        userPinInput.value = '';
        userPinInput.required = false; // Optional when editing
        pinOptionalNote.style.display = 'inline';
        userIsAdminInput.checked = user.is_admin == 1;
        formErrorMsg.textContent = '';

        // Check assigned tiles
        const assigned = user.allowed_tiles_array || [];
        document.querySelectorAll('input[name="tile_choice"]').forEach(cb => {
            cb.checked = assigned.includes(cb.value);
            updateTileCheckStyle(cb);
        });
    }

    function toggleAllTiles(checked) {
        document.querySelectorAll('input[name="tile_choice"]').forEach(cb => {
            cb.checked = checked;
            updateTileCheckStyle(cb);
        });
    }

    function updateTileCheckStyle(cb) {
        const wrap = document.getElementById('check-wrap-' + cb.value);
        if (wrap) {
            if (cb.checked) {
                wrap.classList.add('checked');
            } else {
                wrap.classList.remove('checked');
            }
        }
    }

    async function loadUsers() {
        usersTableContainer.innerHTML = '<div style="text-align: center; padding: 2rem; color: var(--secondary);"><i class="fa-solid fa-spinner fa-spin me-2"></i> Loading users...</div>';
        try {
            const formData = new FormData();
            formData.append('action', 'get_users');
            const res = await fetch('index.php', { method: 'POST', body: formData });
            const data = await res.json();

            if (!data.success || !data.users) {
                usersTableContainer.innerHTML = '<div style="color: #ff3b30; padding: 1rem;">Failed to load users.</div>';
                return;
            }

            if (data.users.length === 0) {
                usersTableContainer.innerHTML = '<div style="text-align: center; padding: 2rem; color: var(--secondary);">No users found.</div>';
                return;
            }

            let html = `
                <table class="users-table">
                    <thead>
                        <tr>
                            <th>User Name</th>
                            <th>Role</th>
                            <th>Allowed Systems</th>
                            <th style="text-align: right;">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
            `;

            const tileMeta = <?= json_encode($catalog) ?>;

            data.users.forEach(u => {
                const isAdmin = u.is_admin == 1;
                const tiles = u.allowed_tiles_array || [];

                let tileBadges = '';
                tiles.forEach(t => {
                    const meta = tileMeta[t];
                    if (meta) {
                        tileBadges += `<span class="badge-chip chip-${meta.color}">${meta.name}</span>`;
                    }
                });
                if (!tileBadges) {
                    tileBadges = '<span style="color: var(--tertiary); font-style: italic;">None</span>';
                }

                html += `
                    <tr>
                        <td>
                            <strong>${escapeHtml(u.name)}</strong>
                        </td>
                        <td>
                            ${isAdmin ? '<span class="admin-chip"><i class="fa-solid fa-crown me-1"></i> Admin</span>' : '<span style="color: var(--secondary); font-size: 0.8rem;">Standard</span>'}
                        </td>
                        <td>
                            <div style="display: flex; flex-wrap: wrap;">${tileBadges}</div>
                        </td>
                        <td style="text-align: right; white-space: nowrap;">
                            <button type="button" class="btn-sm-action" onclick='showEditUserForm(${JSON.stringify(u)})'>
                                <i class="fa-solid fa-pen-to-square me-1"></i> Edit
                            </button>
                            <button type="button" class="btn-sm-action btn-sm-danger" onclick="deleteUser(${u.id}, '${escapeHtml(u.name)}')">
                                <i class="fa-solid fa-trash me-1"></i> Delete
                            </button>
                        </td>
                    </tr>
                `;
            });

            html += '</tbody></table>';
            usersTableContainer.innerHTML = html;
        } catch (err) {
            usersTableContainer.innerHTML = '<div style="color: #ff3b30; padding: 1rem;">Failed to load user directory.</div>';
        }
    }

    async function handleUserFormSubmit(e) {
        e.preventDefault();
        formErrorMsg.textContent = '';

        const name = userNameInput.value.trim();
        const pin = userPinInput.value.trim();
        const isEdit = editUserId.value !== '';
        const isAdmin = userIsAdminInput.checked ? 1 : 0;

        if (!name) {
            formErrorMsg.textContent = 'Please enter user name.';
            return;
        }

        if (!isEdit && (!pin || !/^[0-9]{5}$/.test(pin))) {
            formErrorMsg.textContent = 'PIN must be exactly 5 digits (0-9).';
            return;
        }

        if (isEdit && pin && !/^[0-9]{5}$/.test(pin)) {
            formErrorMsg.textContent = 'New PIN must be exactly 5 digits.';
            return;
        }

        const selectedTiles = [];
        document.querySelectorAll('input[name="tile_choice"]:checked').forEach(cb => {
            selectedTiles.push(cb.value);
        });

        const formData = new FormData();
        formData.append('action', isEdit ? 'update_user' : 'create_user');
        if (isEdit) formData.append('id', editUserId.value);
        formData.append('name', name);
        if (pin) formData.append('pin', pin);
        formData.append('is_admin', isAdmin);
        selectedTiles.forEach(t => formData.append('tiles[]', t));

        const saveBtn = document.getElementById('save-user-btn');
        saveBtn.disabled = true;

        try {
            const res = await fetch('index.php', { method: 'POST', body: formData });
            const data = await res.json();
            saveBtn.disabled = false;

            if (data.success) {
                showUsersList();
                loadUsers();
            } else {
                formErrorMsg.textContent = data.message || 'Operation failed.';
            }
        } catch (err) {
            saveBtn.disabled = false;
            formErrorMsg.textContent = 'Network error while saving user.';
        }
    }

    async function deleteUser(id, name) {
        if (!confirm(`Are you sure you want to delete user "${name}"?`)) return;

        const formData = new FormData();
        formData.append('action', 'delete_user');
        formData.append('id', id);

        try {
            const res = await fetch('index.php', { method: 'POST', body: formData });
            const data = await res.json();
            if (data.success) {
                loadUsers();
            } else {
                alert(data.message || 'Delete failed.');
            }
        } catch (err) {
            alert('Network error while deleting user.');
        }
    }

    function escapeHtml(str) {
        if (!str) return '';
        return String(str).replace(/[&<>"']/g, function(m) {
            return {
                '&': '&amp;',
                '<': '&lt;',
                '>': '&gt;',
                '"': '&quot;',
                "'": '&#039;'
            }[m];
        });
    }

    // Close modal on Escape or outside click
    window.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && usersModal.classList.contains('active')) {
            closeUsersModal();
        }
    });
    usersModal.addEventListener('click', (e) => {
        if (e.target === usersModal) {
            closeUsersModal();
        }
    });
</script>
<?php endif; ?>

<?php endif; ?>

<script>
(function () {
    let deferredPrompt = null;

    function isStandalone() {
        return window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone === true;
    }

    function isIosSafari() {
        const ua = window.navigator.userAgent;
        const iOS = /iPad|iPhone|iPod/.test(ua) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
        const webkit = /WebKit/.test(ua);
        return iOS && webkit && !/CriOS|FxiOS|EdgiOS/.test(ua);
    }

    function setInstallButtonsVisible(show) {
        ['pwa-install-btn-login', 'pwa-install-btn-dash'].forEach(function (id) {
            const btn = document.getElementById(id);
            if (btn) {
                btn.style.display = show ? 'inline-flex' : 'none';
            }
        });
    }

    if ('serviceWorker' in navigator) {
        window.addEventListener('load', function () {
            navigator.serviceWorker.register('sw.js').catch(function () {});
        });
    }

    window.addEventListener('beforeinstallprompt', function (e) {
        e.preventDefault();
        deferredPrompt = e;
        if (!isStandalone()) {
            setInstallButtonsVisible(true);
        }
    });

    window.addEventListener('appinstalled', function () {
        deferredPrompt = null;
        setInstallButtonsVisible(false);
    });

    if (!isStandalone() && isIosSafari()) {
        setInstallButtonsVisible(true);
    }

    window.installCurtissPwa = async function () {
        if (deferredPrompt) {
            deferredPrompt.prompt();
            const choice = await deferredPrompt.userChoice;
            deferredPrompt = null;
            if (choice && choice.outcome === 'accepted') {
                setInstallButtonsVisible(false);
            }
        } else if (isIosSafari()) {
            alert('To install Curtiss Portal on iOS: tap the Share button in Safari, then choose "Add to Home Screen".');
        }
    };
})();
</script>

</body>
</html>
