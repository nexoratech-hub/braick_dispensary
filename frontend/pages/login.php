<?php
// ================================================================
// FILE: frontend/pages/login.php
// BRAICK DISPENSARY - LOGIN (DUAL GENERAL MODES)
// ✅ Ribbon ya Merry Christmas & Happy New Year (juu-kulia, kubwa, bila X)
// ✅ Snowflakes background
// ✅ Dark mode + Blue/Green modes
// ================================================================

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../../backend/config/database.php';

$is_ajax = isset($_POST['ajax']) || isset($_SERVER['HTTP_X_REQUESTED_WITH']) && $_SERVER['HTTP_X_REQUESTED_WITH'] === 'XMLHttpRequest';

// ================================================================
// IF ALREADY LOGGED IN
// ================================================================
if (isset($_SESSION['user_id']) && isset($_SESSION['role'])) {
    if ($is_ajax) {
        header('Content-Type: application/json');
        $role = $_SESSION['role'];
        switch ($role) {
            case 'admin': $redirect = 'admin/dashboard.php'; break;
            case 'doctor': $redirect = 'doctor/dashboard.php'; break;
            case 'reception': $redirect = 'reception/dashboard.php'; break;
            case 'pharmacy': $redirect = 'pharmacy/dashboard.php'; break;
            case 'laboratory': $redirect = 'laboratory/dashboard.php'; break;
            case 'cashier': $redirect = 'cashier/dashboard.php'; break;
            case 'audit': $redirect = 'audit/dashboard.php'; break;
            default: $redirect = 'dashboard.php'; break;
        }
        echo json_encode(['success' => true, 'redirect' => $redirect, 'message' => 'Already logged in']);
        exit;
    }

    $role = $_SESSION['role'];
    switch ($role) {
        case 'admin': header('Location: admin/dashboard.php'); break;
        case 'doctor': header('Location: doctor/dashboard.php'); break;
        case 'reception': header('Location: reception/dashboard.php'); break;
        case 'pharmacy': header('Location: pharmacy/dashboard.php'); break;
        case 'laboratory': header('Location: laboratory/dashboard.php'); break;
        case 'cashier': header('Location: cashier/dashboard.php'); break;
        case 'audit': header('Location: audit/dashboard.php'); break;
        default: header('Location: login.php'); break;
    }
    exit;
}

$error = '';
$active_mode = isset($_GET['mode']) ? $_GET['mode'] : 'general_blue';
if (!in_array($active_mode, ['general_blue', 'general_green'])) {
    $active_mode = 'general_blue';
}

function sendJsonResponse($success, $message, $data = array()) {
    header('Content-Type: application/json');
    echo json_encode(array_merge(['success' => $success, 'message' => $message], $data));
    exit;
}

function getUserAdditionalRoles($db, $user_id) {
    $extra_roles = array();
    try {
        $stmt = $db->query("SHOW TABLES LIKE 'employee_roles'");
        if ($stmt->rowCount() > 0) {
            $stmt = $db->prepare("SELECT role_name FROM employee_roles WHERE user_id = ?");
            $stmt->execute([$user_id]);
            $extra_roles = $stmt->fetchAll(PDO::FETCH_COLUMN);
        }
    } catch (Exception $e) {}
    return $extra_roles;
}

function getAllUserRoles($db, $user_id, $primary_role) {
    $roles = array($primary_role);
    $extra = getUserAdditionalRoles($db, $user_id);
    foreach ($extra as $role) {
        if (!in_array($role, $roles)) {
            $roles[] = $role;
        }
    }
    return $roles;
}

function getPrimaryRoleFromRoles($roles) {
    if (count($roles) === 1) return $roles[0];
    $priority_roles = array('admin', 'doctor', 'pharmacy', 'laboratory', 'cashier', 'audit');
    foreach ($priority_roles as $priority) {
        if (in_array($priority, $roles)) return $priority;
    }
    return $roles[0];
}

function hasReceptionRoleInRoles($roles) {
    return in_array('reception', $roles);
}

function getDashboardUrlByRole($role) {
    switch ($role) {
        case 'admin': return 'admin/dashboard.php';
        case 'doctor': return 'doctor/dashboard.php';
        case 'reception': return 'reception/dashboard.php';
        case 'pharmacy': return 'pharmacy/dashboard.php';
        case 'laboratory': return 'laboratory/dashboard.php';
        case 'cashier': return 'cashier/dashboard.php';
        case 'audit': return 'audit/dashboard.php';
        default: return 'dashboard.php';
    }
}

// ================================================================
// HANDLE LOGIN
// ================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';
    $login_mode = $_POST['login_mode'] ?? 'general_blue';
    $is_ajax = isset($_POST['ajax']) ? true : $is_ajax;

    $active_mode = $login_mode;

    if (empty($username) || empty($password)) {
        if ($is_ajax) sendJsonResponse(false, 'Please enter both username/email and password.');
        $error = 'Please enter both username/email and password.';
    } else {
        try {
            $db = Database::getInstance()->getConnection();

            $stmt = $db->prepare("
                SELECT id, username, password, full_name, email, phone, role, branch_id,
                       specialty, is_online, profile_pic, status, created_at,
                       password_changed_at, is_default_password
                FROM users
                WHERE BINARY username = ? OR BINARY email = ?
                AND status = 'active'
            ");
            $stmt->execute([$username, $username]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$user) {
                $stmt_check = $db->prepare("SELECT username FROM users WHERE LOWER(username) = LOWER(?) OR LOWER(email) = LOWER(?)");
                $stmt_check->execute([$username, $username]);
                $exists = $stmt_check->fetch(PDO::FETCH_ASSOC);

                if ($exists) {
                    if ($is_ajax) sendJsonResponse(false, 'Username/Email case mismatch. Please check your spelling (case-sensitive).');
                    $error = 'Username/Email case mismatch. Please check your spelling (case-sensitive).';
                    goto end_login;
                }
            }

            if ($user) {
                $password_valid = false;
                $hash = $user['password'];

                if (substr($hash, 0, 4) === '$2y$' || substr($hash, 0, 4) === '$2a$' ||
                    substr($hash, 0, 4) === '$2x$' || substr($hash, 0, 4) === '$2b$') {
                    $password_valid = password_verify($password, $hash);
                } else {
                    $password_valid = ($password === $hash);
                }

                if ($password_valid) {
                    $all_roles = getAllUserRoles($db, $user['id'], $user['role']);
                    $primary_role = getPrimaryRoleFromRoles($all_roles);
                    $has_reception = hasReceptionRoleInRoles($all_roles);

                    $_SESSION['user_id'] = $user['id'];
                    $_SESSION['username'] = $user['username'];
                    $_SESSION['full_name'] = $user['full_name'];
                    $_SESSION['email'] = $user['email'];
                    $_SESSION['phone'] = $user['phone'];
                    $_SESSION['role'] = $primary_role;
                    $_SESSION['roles'] = $all_roles;
                    $_SESSION['has_reception'] = $has_reception;
                    $_SESSION['branch_id'] = $user['branch_id'];
                    $_SESSION['specialty'] = $user['specialty'];
                    $_SESSION['profile_pic'] = $user['profile_pic'];
                    $_SESSION['is_online'] = $user['is_online'] ?? 0;
                    $_SESSION['login_time'] = time();
                    $_SESSION['login_type'] = $login_mode;

                    if ($user['is_default_password'] == 1) {
                        $_SESSION['force_password_change'] = true;
                        $_SESSION['force_password_change_message'] = '⚠️ Please change your default password for security reasons.';
                    }

                    try {
                        $stmt2 = $db->prepare("SELECT name FROM branches WHERE id = ?");
                        $stmt2->execute([$user['branch_id']]);
                        $branch = $stmt2->fetch(PDO::FETCH_ASSOC);
                        $_SESSION['branch_name'] = $branch ? $branch['name'] : 'Dodoma';
                    } catch (Exception $e) {
                        $_SESSION['branch_name'] = 'Dodoma';
                    }

                    if ($user['role'] === 'doctor') {
                        $_SESSION['doctor_id'] = $user['id'];
                    }

                    $stmt = $db->prepare("UPDATE users SET last_online = NOW() WHERE id = ?");
                    $stmt->execute([$user['id']]);

                    if ($primary_role === 'doctor') {
                        $stmt = $db->prepare("UPDATE users SET is_online = 1 WHERE id = ?");
                        $stmt->execute([$user['id']]);
                        $_SESSION['is_online'] = 1;
                    }

                    try {
                        $stmt = $db->prepare("
                            INSERT INTO activity_logs (user_id, branch_id, action, details, created_at)
                            VALUES (?, ?, 'user_login', ?, NOW())
                        ");
                        $stmt->execute([
                            $user['id'], $user['branch_id'],
                            "User logged in: " . $user['full_name'] . " (Mode: " . $login_mode . ", Role: " . $primary_role . ")"
                        ]);
                    } catch (Exception $e) {}

                    $redirect_url = getDashboardUrlByRole($primary_role);

                    if ($is_ajax) sendJsonResponse(true, 'Login successful', ['redirect' => $redirect_url]);

                    header('Location: ' . $redirect_url);
                    exit;
                } else {
                    if ($is_ajax) sendJsonResponse(false, 'Invalid password. Please try again.');
                    $error = 'Invalid password. Please try again.';
                }
            } else {
                if ($is_ajax) sendJsonResponse(false, 'Invalid username/email. Please check your spelling (case-sensitive).');
                $error = 'Invalid username/email. Please check your spelling (case-sensitive).';
            }
        } catch (Exception $e) {
            error_log("Login error: " . $e->getMessage());
            if ($is_ajax) sendJsonResponse(false, 'Login error: ' . $e->getMessage());
            $error = 'Login error: ' . $e->getMessage();
        }
    }
    end_login:
}

// ================================================================
// LOGO PATH
// ================================================================
$logo_url = '/dispensary_system/frontend/assets/uploads/profiles/braick_logo.PNG';
$server_root = $_SERVER['DOCUMENT_ROOT'];
$possible_paths = array(
    $server_root . '/dispensary_system/frontend/assets/uploads/profiles/braick_logo.PNG',
    $server_root . '/dispensary_system/frontend/assets/uploads/profiles/braick_logo.png',
    $server_root . '/dispensary_system/frontend/assets/uploads/profiles/braick_logo.jpg',
);
foreach ($possible_paths as $path) {
    if (file_exists($path)) {
        $logo_url = str_replace($server_root, '', $path);
        break;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - Braick Dispensary</title>
    <link rel="icon" href="<?= $logo_url ?>" type="image/png">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800;900&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <style>
        :root {
            --primary: #0B5ED7;
            --primary-dark: #0A4CA8;
            --primary-light: #6EA8FE;
            --primary-bg-start: #E8F0FE;
            --primary-bg-mid: #D1E0F9;
            --primary-bg-end: #B8D0F5;

            --green: #059669;
            --green-dark: #047857;
            --green-light: #6EE7B7;
            --green-bg-start: #D1FAE5;
            --green-bg-mid: #A7F3D0;
            --green-bg-end: #6EE7B7;

            --success: #059669;
            --success-bg: #D1FAE5;
            --danger: #DC2626;
            --danger-bg: #FEE2E2;
            --gray-50: #F8FAFC;
            --gray-100: #F1F5F9;
            --gray-200: #E2E8F0;
            --gray-300: #CBD5E1;
            --gray-400: #94A3B8;
            --gray-500: #64748B;
            --gray-600: #475569;
            --gray-700: #334155;
            --gray-800: #1E293B;
            --gray-900: #0F172A;
            --radius: 16px;
            --radius-lg: 28px;
            --shadow-xl: 0 20px 60px rgba(0,0,0,0.2);
        }

        * { margin: 0; padding: 0; box-sizing: border-box; }

        body {
            font-family: 'Inter', 'Segoe UI', sans-serif;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 15px;
            position: relative;
            transition: all 0.4s ease;
            background: linear-gradient(135deg, var(--primary-bg-start) 0%, var(--primary-bg-mid) 50%, var(--primary-bg-end) 100%);
            overflow-x: hidden;
        }

        body.green-mode {
            background: linear-gradient(135deg, var(--green-bg-start) 0%, var(--green-bg-mid) 50%, var(--green-bg-end) 100%);
        }

        body.dark-mode {
            background: linear-gradient(135deg, #0F172A 0%, #1E293B 50%, #0F172A 100%);
        }

        /* ============================================================
           ❄️ SNOWFLAKES (background)
           ============================================================ */
        .xmas-snow-layer {
            position: fixed;
            inset: 0;
            pointer-events: none;
            z-index: 0;
            overflow: hidden;
        }
        .xmas-snowflake {
            position: absolute;
            top: -20px;
            color: #ffffff;
            opacity: 0.75;
            animation-name: xmasFall;
            animation-timing-function: linear;
            animation-iteration-count: infinite;
            text-shadow: 0 0 6px rgba(147, 197, 253, 0.65);
        }
        body.green-mode .xmas-snowflake {
            text-shadow: 0 0 6px rgba(110, 231, 183, 0.6);
        }
        @keyframes xmasFall {
            0%   { transform: translateY(-20px) translateX(0) rotate(0deg); }
            100% { transform: translateY(105vh) translateX(40px) rotate(360deg); }
        }

        /* ============================================================
           🎄 CHRISTMAS RIBBON (TOP-RIGHT, kubwa, bila X)
           ============================================================ */
        .xmas-ribbon {
            position: absolute;
            top: 12px;
            right: 12px;
            z-index: 20;
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 11px 18px 11px 13px;
            background: linear-gradient(135deg, #B91C1C 0%, #DC2626 45%, #15803D 100%);
            color: #fff;
            font-size: 0.9rem;
            font-weight: 800;
            letter-spacing: 0.03em;
            border-radius: 999px;
            box-shadow: 0 10px 28px rgba(185, 28, 28, 0.4), 0 3px 8px rgba(0,0,0,0.18);
            border: 2px solid #ffffff;
            text-shadow: 0 1px 2px rgba(0,0,0,0.25);
            transform: rotate(2deg);
            animation: ribbonFloat 3.5s ease-in-out infinite;
            white-space: nowrap;
            cursor: default;
            user-select: none;
            transition: transform 0.3s ease, box-shadow 0.3s ease;
        }

        .xmas-ribbon:hover {
            transform: rotate(0deg) translateY(-2px) scale(1.04);
            box-shadow: 0 14px 34px rgba(185, 28, 28, 0.5), 0 3px 10px rgba(0,0,0,0.2);
        }

        @keyframes ribbonFloat {
            0%, 100% { transform: rotate(2deg) translateY(0); }
            50%      { transform: rotate(0deg) translateY(-5px); }
        }

        .xmas-ribbon .ribbon-icon {
            font-size: 1.4rem;
            flex-shrink: 0;
            filter: drop-shadow(0 1px 1px rgba(0,0,0,0.25));
            animation: treeWiggle 2.4s ease-in-out infinite;
        }
        @keyframes treeWiggle {
            0%, 100% { transform: rotate(0deg) scale(1); }
            25%      { transform: rotate(-10deg) scale(1.12); }
            75%      { transform: rotate(10deg)  scale(1.12); }
        }

        .xmas-ribbon .ribbon-text {
            display: flex;
            flex-direction: column;
            line-height: 1.2;
            text-align: left;
        }
        .xmas-ribbon .ribbon-text .ribbon-title {
            font-size: 0.9rem;
            font-weight: 800;
            letter-spacing: 0.02em;
        }
        .xmas-ribbon .ribbon-text .ribbon-sub {
            font-size: 0.72rem;
            font-weight: 500;
            opacity: 0.95;
            letter-spacing: 0.03em;
        }

        .xmas-ribbon .spark {
            position: absolute;
            color: #FFE082;
            font-size: 0.75rem;
            animation: sparkTwinkle 1.8s ease-in-out infinite;
            pointer-events: none;
        }
        .xmas-ribbon .spark.s1 { top: -8px; left: 10px;  animation-delay: 0s;   }
        .xmas-ribbon .spark.s2 { top: -10px; right: 40px; animation-delay: 0.6s; }
        .xmas-ribbon .spark.s3 { bottom: -8px; right: 16px; animation-delay: 1.2s; }
        @keyframes sparkTwinkle {
            0%, 100% { opacity: 0.2; transform: scale(0.7) rotate(0deg); }
            50%      { opacity: 1;   transform: scale(1.2) rotate(180deg); }
        }

        /* ============================================================
           LOGIN WRAPPER / CARD
           ============================================================ */
        .login-wrapper {
            display: flex;
            justify-content: center;
            align-items: center;
            width: 100%;
            max-width: 95%;
            min-height: 90vh;
            position: relative;
            z-index: 1;
        }

        .login-container {
            width: 100%;
            max-width: 1100px;
            min-height: 520px;
            max-height: 92vh;
            background: #FFFFFF;
            border-radius: var(--radius-lg);
            box-shadow: var(--shadow-xl);
            overflow: hidden;
            display: flex;
            animation: fadeInUp 0.5s ease forwards;
            transition: all 0.4s ease;
            position: relative;
        }

        .login-container.green-mode {
            box-shadow: 0 20px 60px rgba(5, 150, 105, 0.25);
        }

        @keyframes fadeInUp {
            from { opacity: 0; transform: translateY(30px) scale(0.97); }
            to { opacity: 1; transform: translateY(0) scale(1); }
        }

        .login-left {
            width: 45%;
            min-width: 280px;
            background: var(--primary);
            padding: 40px 35px;
            display: flex;
            flex-direction: column;
            justify-content: center;
            align-items: center;
            color: white;
            text-align: center;
            position: relative;
            overflow: hidden;
            transition: all 0.4s ease;
        }
        .login-left.green-mode { background: var(--green); }

        .login-left::before {
            content: '';
            position: absolute;
            top: -50%; right: -30%;
            width: 500px; height: 500px;
            background: rgba(255,255,255,0.04);
            border-radius: 50%;
            pointer-events: none;
        }
        .login-left::after {
            content: '';
            position: absolute;
            bottom: -40%; left: -20%;
            width: 400px; height: 400px;
            background: rgba(255,255,255,0.03);
            border-radius: 50%;
            pointer-events: none;
        }

        .login-brand-wrapper {
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            position: relative;
            z-index: 1;
            margin-bottom: 6px;
        }

        .login-logo-image {
            width: 10rem; height: 10rem;
            display: flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
            margin-bottom: 8px;
        }
        .login-logo-image img {
            width: 100%; height: 100%;
            object-fit: contain;
            filter: drop-shadow(0 4px 12px rgba(0,0,0,0.15));
        }
        .login-logo-image .logo-placeholder {
            font-size: 6rem;
            font-weight: 900;
            color: white;
            letter-spacing: -2px;
        }

        .login-brand-text { text-align: center; }
        .login-brand-text .brand-name {
            font-size: 2.8rem;
            font-weight: 900;
            background: linear-gradient(135deg, #FFFFFF 0%, #93C5FD 100%);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
            margin: 0;
            line-height: 1.1;
        }
        .login-left.green-mode .login-brand-text .brand-name {
            background: linear-gradient(135deg, #FFFFFF 0%, #6EE7B7 100%);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
        }
        .login-brand-text .brand-tagline {
            font-size: 0.8rem;
            font-weight: 400;
            opacity: 0.8;
            letter-spacing: 3px;
            text-transform: uppercase;
            color: rgba(255,255,255,0.85);
            margin-top: 2px;
        }
        .login-brand-text .divider-line {
            width: 50px; height: 3px;
            background: linear-gradient(90deg, rgba(255,255,255,0.6), rgba(255,255,255,0.1));
            border-radius: 4px;
            margin: 4px auto;
        }

        .login-mode-label {
            font-size: 0.8rem;
            font-weight: 500;
            color: rgba(255,255,255,0.9);
            margin-top: 6px;
            letter-spacing: 0.5px;
        }
        .login-mode-label i { margin-right: 6px; }

        .mode-switch-container {
            display: flex;
            flex-direction: column;
            gap: 8px;
            width: 100%;
            max-width: 280px;
            margin-top: 14px;
            position: relative;
            z-index: 1;
            background: rgba(255,255,255,0.06);
            padding: 6px;
            border-radius: var(--radius);
            border: 1px solid rgba(255,255,255,0.08);
        }
        .mode-btn {
            width: 100%;
            padding: 12px 16px;
            border: none;
            border-radius: 12px;
            font-size: 0.85rem;
            font-weight: 600;
            font-family: 'Inter', sans-serif;
            cursor: pointer;
            transition: all 0.3s ease;
            background: transparent;
            color: rgba(255,255,255,0.5);
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
        }
        .mode-btn:hover:not(.active) {
            background: rgba(255,255,255,0.06);
            color: rgba(255,255,255,0.75);
        }
        .mode-btn.active {
            background: rgba(255,255,255,0.15);
            color: #FFFFFF;
            box-shadow: 0 2px 12px rgba(0,0,0,0.1);
        }
        .mode-btn i { font-size: 0.9rem; }
        .mode-btn .badge {
            font-size: 0.5rem;
            background: rgba(255,255,255,0.1);
            padding: 1px 10px;
            border-radius: 10px;
            color: rgba(255,255,255,0.5);
            font-weight: 700;
            letter-spacing: 0.5px;
        }
        .mode-btn.active .badge {
            background: rgba(255,255,255,0.15);
            color: rgba(255,255,255,0.8);
        }
        .mode-btn.blue-btn.active {
            background: rgba(59, 130, 246, 0.25);
            border-left: 3px solid #3B82F6;
        }
        .mode-btn.green-btn.active {
            background: rgba(5, 150, 105, 0.25);
            border-left: 3px solid #059669;
        }

        .login-right {
            width: 55%;
            min-width: 280px;
            padding: 40px 45px 42px 45px;
            display: flex;
            flex-direction: column;
            justify-content: center;
            background: #FFFFFF;
            transition: all 0.4s ease;
            position: relative;
        }

        .login-right .welcome-text {
            margin-bottom: 18px;
            margin-top: 60px;
        }
        .login-right .welcome-text h2 {
            font-size: 1.8rem;
            font-weight: 700;
            color: var(--gray-900);
            margin-bottom: 2px;
            transition: all 0.4s ease;
        }
        .login-right .welcome-text .subtitle {
            color: var(--gray-500);
            font-size: 0.95rem;
            transition: all 0.4s ease;
        }
        .login-right .welcome-text .subtitle strong { color: var(--primary); }
        .login-container.green-mode .login-right .welcome-text .subtitle strong { color: var(--green); }

        .login-right .form-group { margin-bottom: 18px; }
        .login-right .form-group label {
            display: block;
            font-size: 0.85rem;
            font-weight: 600;
            color: var(--gray-700);
            margin-bottom: 6px;
            transition: all 0.4s ease;
            letter-spacing: 0.01em;
        }
        .login-right .form-group .input-wrapper { position: relative; }
        .login-right .form-group .input-wrapper .input-icon {
            position: absolute;
            left: 16px;
            top: 50%;
            transform: translateY(-50%);
            color: var(--gray-400);
            font-size: 1.05rem;
            transition: color 0.3s ease;
            z-index: 2;
            pointer-events: none;
        }
        .login-right .form-group .input-wrapper input {
            width: 100%;
            padding: 15px 52px 15px 52px;
            border: 2px solid var(--gray-200);
            border-radius: 14px;
            font-size: 1rem;
            font-family: 'Inter', sans-serif;
            font-weight: 500;
            background: linear-gradient(135deg, #FFFFFF 0%, #F8FAFC 100%);
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            color: var(--gray-800);
            box-shadow: 0 1px 3px rgba(0,0,0,0.04), inset 0 1px 2px rgba(0,0,0,0.02);
            letter-spacing: 0.01em;
        }
        .login-right .form-group .input-wrapper input:hover:not(:focus) {
            border-color: var(--gray-300);
            box-shadow: 0 2px 8px rgba(0,0,0,0.06);
        }
        .login-right .form-group .input-wrapper input:focus {
            border-color: var(--primary);
            box-shadow: 0 0 0 4px rgba(11, 94, 215, 0.12), 0 4px 12px rgba(11, 94, 215, 0.15);
            background: #FFFFFF;
            outline: none;
            transform: translateY(-1px);
        }
        .login-right .form-group .input-wrapper input:focus + .input-icon,
        .login-right .form-group .input-wrapper input:hover + .input-icon {
            color: var(--primary);
        }
        .login-container.green-mode .login-right .form-group .input-wrapper input:focus {
            border-color: var(--green);
            box-shadow: 0 0 0 4px rgba(5, 150, 105, 0.12), 0 4px 12px rgba(5, 150, 105, 0.15);
        }
        .login-container.green-mode .login-right .form-group .input-wrapper input:focus + .input-icon {
            color: var(--green);
        }
        .login-right .form-group .input-wrapper input::placeholder {
            color: var(--gray-400);
            font-size: 0.95rem;
            font-weight: 400;
        }

        .password-toggle {
            position: absolute;
            right: 14px;
            top: 50%;
            transform: translateY(-50%);
            background: none;
            border: none;
            color: var(--gray-400);
            cursor: pointer;
            font-size: 1rem;
            padding: 4px;
            transition: all 0.3s ease;
            z-index: 2;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 10px;
            width: 38px;
            height: 38px;
        }
        .password-toggle:hover {
            color: var(--primary);
            background: var(--gray-100);
            transform: translateY(-50%) scale(1.05);
        }
        .login-container.green-mode .password-toggle:hover { color: var(--green); }
        .password-toggle:focus { outline: none; }
        .password-toggle i { font-size: 1rem; }

        .login-options {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin: 4px 0 20px 0;
        }
        .login-options .remember {
            display: flex;
            align-items: center;
            gap: 8px;
            font-size: 0.9rem;
            color: var(--gray-600);
            cursor: pointer;
            user-select: none;
            font-weight: 500;
        }
        .login-options .remember input[type="checkbox"] {
            width: 17px; height: 17px;
            accent-color: var(--primary);
            cursor: pointer;
            border-radius: 5px;
        }
        .login-container.green-mode .login-options .remember input[type="checkbox"] {
            accent-color: var(--green);
        }
        .login-options .forgot {
            font-size: 0.9rem;
            color: var(--primary);
            text-decoration: none;
            font-weight: 600;
            transition: all 0.3s;
        }
        .login-options .forgot:hover {
            color: var(--primary-dark);
            text-decoration: underline;
            transform: translateX(2px);
        }
        .login-container.green-mode .login-options .forgot { color: var(--green); }
        .login-container.green-mode .login-options .forgot:hover { color: var(--green-dark); }

        .btn-login {
            width: 100%;
            padding: 16px 20px;
            background: linear-gradient(135deg, #0B5ED7 0%, #0A4CA8 100%);
            color: white;
            border: none;
            border-radius: 14px;
            font-size: 1.05rem;
            font-weight: 700;
            font-family: 'Inter', sans-serif;
            cursor: pointer;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 12px;
            box-shadow: 0 4px 20px rgba(11, 94, 215, 0.35), 0 1px 3px rgba(0,0,0,0.1);
            position: relative;
            overflow: hidden;
            letter-spacing: 0.02em;
            text-shadow: 0 1px 2px rgba(0,0,0,0.15);
        }
        .btn-login::before {
            content: '';
            position: absolute;
            top: 0; left: -100%;
            width: 100%; height: 100%;
            background: linear-gradient(90deg, transparent, rgba(255,255,255,0.15), transparent);
            transition: left 0.5s ease;
        }
        .btn-login:hover::before { left: 100%; }
        .login-container.green-mode .btn-login {
            background: linear-gradient(135deg, #059669 0%, #047857 100%);
            box-shadow: 0 4px 20px rgba(5, 150, 105, 0.35), 0 1px 3px rgba(0,0,0,0.1);
        }
        .btn-login:hover:not(.loading):not(.success):not(.error) {
            transform: translateY(-3px);
            box-shadow: 0 12px 32px rgba(11, 94, 215, 0.45), 0 2px 6px rgba(0,0,0,0.1);
        }
        .login-container.green-mode .btn-login:hover:not(.loading):not(.success):not(.error) {
            box-shadow: 0 12px 32px rgba(5, 150, 105, 0.45), 0 2px 6px rgba(0,0,0,0.1);
        }
        .btn-login:active:not(.loading):not(.success):not(.error) {
            transform: translateY(-1px) scale(0.99);
            box-shadow: 0 6px 16px rgba(11, 94, 215, 0.4);
        }
        .btn-login:disabled { cursor: not-allowed; }
        .btn-login.loading {
            background: linear-gradient(135deg, #0B5ED7 0%, #1A73E8 100%);
            box-shadow: 0 4px 20px rgba(11, 94, 215, 0.4);
            animation: btnPulse 0.8s ease-in-out infinite;
        }
        .login-container.green-mode .btn-login.loading {
            background: linear-gradient(135deg, #059669 0%, #10B981 100%);
            box-shadow: 0 4px 20px rgba(5, 150, 105, 0.4);
        }
        .btn-login.success {
            background: linear-gradient(135deg, #059669 0%, #047857 100%) !important;
            box-shadow: 0 4px 30px rgba(5, 150, 105, 0.6) !important;
            animation: btnSuccessGlow 0.5s ease forwards;
        }
        .btn-login.error {
            background: linear-gradient(135deg, #DC2626 0%, #B91C1C 100%) !important;
            box-shadow: 0 4px 30px rgba(220, 38, 38, 0.6) !important;
            animation: btnErrorShake 0.5s ease forwards;
        }
        .btn-login .btn-icon {
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.1rem;
        }
        .btn-login .btn-text { display: inline-block; }
        @keyframes btnPulse {
            0% { transform: scale(1); }
            50% { transform: scale(1.02); }
            100% { transform: scale(1); }
        }
        @keyframes btnSuccessGlow {
            0% { box-shadow: 0 4px 20px rgba(5, 150, 105, 0.3); transform: scale(1); }
            50% { box-shadow: 0 4px 50px rgba(5, 150, 105, 0.8); transform: scale(1.03); }
            100% { box-shadow: 0 4px 30px rgba(5, 150, 105, 0.5); transform: scale(1); }
        }
        @keyframes btnErrorShake {
            0% { transform: translateX(0); }
            20% { transform: translateX(-10px); }
            40% { transform: translateX(10px); }
            60% { transform: translateX(-6px); }
            80% { transform: translateX(6px); }
            100% { transform: translateX(0); }
        }
        .btn-login .btn-icon i.fa-spinner { animation: spinIcon 0.8s linear infinite; }
        @keyframes spinIcon {
            from { transform: rotate(0deg); }
            to { transform: rotate(360deg); }
        }
        .btn-login .ripple {
            position: absolute;
            border-radius: 50%;
            background: rgba(255, 255, 255, 0.25);
            transform: scale(0);
            animation: rippleAnim 0.6s linear;
            pointer-events: none;
        }
        @keyframes rippleAnim { to { transform: scale(4); opacity: 0; } }

        .alert {
            padding: 14px 18px;
            border-radius: 12px;
            margin-bottom: 18px;
            font-size: 0.9rem;
            font-weight: 500;
            display: flex;
            align-items: center;
            gap: 10px;
            animation: slideDown 0.3s ease;
            border-left: 4px solid;
        }
        @keyframes slideDown {
            from { opacity: 0; transform: translateY(-10px); }
            to { opacity: 1; transform: translateY(0); }
        }
        .alert-error {
            background: var(--danger-bg);
            color: #DC2626;
            border: 1px solid #FCA5A5;
            border-left-color: #DC2626;
        }
        .alert-success {
            background: var(--success-bg);
            color: #059669;
            border: 1px solid #6EE7B7;
            border-left-color: #059669;
        }
        .alert-info {
            background: #DBEAFE;
            color: #1D4ED8;
            border: 1px solid #93C5FD;
            border-left-color: #1D4ED8;
        }

        .login-footer {
            margin-top: 20px;
            text-align: center;
            font-size: 0.8rem;
            color: var(--gray-400);
            transition: all 0.4s ease;
        }
        .login-footer .brand {
            color: var(--primary);
            font-weight: 700;
            transition: all 0.4s ease;
        }
        .login-container.green-mode .login-footer .brand { color: var(--green); }
        .login-footer .heart {
            color: #EF4444;
            animation: heartbeat 1.5s ease infinite;
        }
        @keyframes heartbeat {
            0%, 100% { transform: scale(1); }
            50% { transform: scale(1.2); }
        }

        .dark-mode-toggle {
            position: fixed;
            top: 20px; right: 20px;
            z-index: 1000;
            background: rgba(255,255,255,0.9);
            border: none;
            border-radius: 50%;
            width: 48px; height: 48px;
            font-size: 1.2rem;
            cursor: pointer;
            box-shadow: 0 2px 12px rgba(0,0,0,0.1);
            transition: all 0.3s ease;
            color: var(--gray-700);
            display: flex;
            align-items: center;
            justify-content: center;
        }
        .dark-mode-toggle:hover {
            transform: scale(1.08);
            box-shadow: 0 4px 20px rgba(0,0,0,0.15);
        }
        body.dark-mode .dark-mode-toggle {
            background: #1E293B;
            color: #F1F5F9;
            box-shadow: 0 2px 12px rgba(0,0,0,0.3);
        }
        body.dark-mode .dark-mode-toggle:hover { background: #334155; }

        /* Dark mode */
        body.dark-mode .login-container { background: #1E293B; box-shadow: 0 20px 60px rgba(0,0,0,0.5); }
        body.dark-mode .login-left { background: #0F172A; }
        body.dark-mode .login-left.green-mode { background: #064E3B; }
        body.dark-mode .login-right { background: #1E293B; }
        body.dark-mode .login-right .form-group .input-wrapper input {
            background: #0F172A;
            border-color: #334155;
            color: #F1F5F9;
        }
        body.dark-mode .login-right .form-group .input-wrapper input:focus {
            border-color: var(--primary);
            background: #1E293B;
        }
        body.dark-mode .login-right .form-group .input-wrapper .input-icon { color: #64748B; }
        body.dark-mode .login-right .welcome-text h2 { color: #F1F5F9; }
        body.dark-mode .login-right .welcome-text .subtitle { color: #94A3B8; }
        body.dark-mode .login-options .remember { color: #94A3B8; }
        body.dark-mode .login-footer { color: #64748B; }
        body.dark-mode .login-footer .brand { color: var(--primary-light); }
        body.dark-mode .mode-switch-container { background: #0F172A; border-color: #334155; }
        body.dark-mode .mode-btn { color: #94A3B8; }
        body.dark-mode .mode-btn:hover:not(.active) { background: rgba(255,255,255,0.05); color: #F1F5F9; }
        body.dark-mode .mode-btn.active { background: #1E293B; color: var(--primary-light); box-shadow: 0 2px 8px rgba(0,0,0,0.3); }
        body.dark-mode .password-toggle:hover { color: var(--primary-light); background: rgba(255,255,255,0.05); }
        body.dark-mode .login-container.green-mode .password-toggle:hover { color: var(--green-light); }
        body.dark-mode .alert-error { background: rgba(220, 38, 38, 0.15); color: #FCA5A5; border-color: rgba(220, 38, 38, 0.3); }
        body.dark-mode .alert-success { background: rgba(5, 150, 105, 0.15); color: #6EE7B7; border-color: rgba(5, 150, 105, 0.3); }

        /* Responsive */
        @media (max-width: 1024px) {
            .login-wrapper { max-width: 98%; }
            .login-container { max-width: 100%; min-height: 480px; max-height: 95vh; }
            .login-left { padding: 35px 30px; min-width: 250px; }
            .login-right { padding: 35px 35px 38px 35px; min-width: 250px; }
            .login-logo-image { width: 9rem; height: 9rem; }
            .login-brand-text .brand-name { font-size: 2.6rem; }
            .login-brand-text .brand-tagline { font-size: 0.75rem; }
            .login-right .welcome-text h2 { font-size: 1.6rem; }
            .login-right .form-group .input-wrapper input { padding: 14px 48px 14px 48px; font-size: 0.95rem; }
            .btn-login { padding: 15px; font-size: 1rem; }
            .mode-btn { font-size: 0.8rem; padding: 10px 14px; }
            .mode-switch-container { max-width: 240px; }
        }

        @media (max-width: 768px) {
            .login-wrapper { max-width: 100%; padding: 0 10px; min-height: auto; }
            .login-container { flex-direction: column; min-height: auto; max-height: none; }
            .login-left {
                width: 100%; padding: 30px 24px;
                border-radius: var(--radius-lg) var(--radius-lg) 0 0;
                min-width: auto;
            }
            .login-right { width: 100%; padding: 28px 28px 30px 28px; min-width: auto; }
            .login-logo-image { width: 8rem; height: 8rem; }
            .login-brand-text .brand-name { font-size: 2.4rem; }
            .login-brand-text .brand-tagline { font-size: 0.7rem; }
            .login-right .welcome-text { margin-top: 66px; }
            .login-right .welcome-text h2 { font-size: 1.4rem; }
            .login-right .welcome-text .subtitle { font-size: 0.85rem; }
            .login-right .form-group .input-wrapper input { padding: 13px 44px 13px 44px; font-size: 0.9rem; }
            .btn-login { padding: 14px; font-size: 0.95rem; }
            .mode-switch-container { flex-direction: row; max-width: 100%; gap: 6px; margin-top: 10px; }
            .mode-btn { font-size: 0.75rem; padding: 8px 12px; }
            .dark-mode-toggle { top: 14px; right: 14px; width: 42px; height: 42px; font-size: 1rem; }
            .xmas-ribbon {
                top: 10px;
                right: 10px;
                padding: 9px 14px 9px 11px;
                font-size: 0.78rem;
                gap: 8px;
                transform: rotate(0deg);
                animation: none;
            }
            .xmas-ribbon .ribbon-icon { font-size: 1.1rem; }
            .xmas-ribbon .ribbon-text .ribbon-title { font-size: 0.78rem; }
            .xmas-ribbon .ribbon-text .ribbon-sub { font-size: 0.62rem; }
        }

        @media (max-width: 480px) {
            .login-left { padding: 22px 16px; }
            .login-logo-image { width: 6.5rem; height: 6.5rem; }
            .login-brand-text .brand-name { font-size: 1.8rem; }
            .login-brand-text .brand-tagline { font-size: 0.6rem; letter-spacing: 2px; }
            .login-brand-text .divider-line { width: 40px; height: 2px; }
            .login-right { padding: 20px 16px 22px 16px; }
            .login-right .welcome-text { margin-top: 58px; }
            .login-right .welcome-text h2 { font-size: 1.2rem; }
            .login-right .welcome-text .subtitle { font-size: 0.75rem; }
            .login-right .form-group { margin-bottom: 14px; }
            .login-right .form-group label { font-size: 0.75rem; }
            .login-right .form-group .input-wrapper input { padding: 11px 40px 11px 40px; font-size: 0.85rem; }
            .login-right .form-group .input-wrapper .input-icon { font-size: 0.9rem; left: 14px; }
            .password-toggle { width: 34px; height: 34px; right: 10px; }
            .password-toggle i { font-size: 0.85rem; }
            .login-options { flex-direction: column; gap: 6px; align-items: flex-start; margin: 2px 0 16px 0; }
            .login-options .remember { font-size: 0.75rem; }
            .login-options .forgot { font-size: 0.75rem; }
            .btn-login { padding: 12px; font-size: 0.85rem; gap: 8px; }
            .login-footer { font-size: 0.65rem; margin-top: 14px; }
            .mode-btn { font-size: 0.6rem; padding: 6px 10px; }
            .mode-btn i { font-size: 0.7rem; }
            .mode-btn .badge { font-size: 0.4rem; padding: 1px 6px; }
            .mode-switch-container { flex-direction: column; gap: 4px; }
            .dark-mode-toggle { top: 10px; right: 10px; width: 36px; height: 36px; font-size: 0.85rem; }
            .xmas-ribbon {
                top: 8px;
                right: 8px;
                padding: 7px 11px 7px 9px;
                font-size: 0.68rem;
                gap: 6px;
                border-radius: 14px;
            }
            .xmas-ribbon .ribbon-icon { font-size: 0.95rem; }
            .xmas-ribbon .ribbon-text .ribbon-title { font-size: 0.68rem; }
            .xmas-ribbon .ribbon-text .ribbon-sub { font-size: 0.55rem; }
        }
    </style>
</head>
<body class="<?= $active_mode === 'general_green' ? 'green-mode' : '' ?>" id="bodyElement">

<!-- ❄️ SNOW LAYER -->
<div class="xmas-snow-layer" id="xmasSnowLayer" aria-hidden="true"></div>

<!-- DARK MODE TOGGLE -->
<button class="dark-mode-toggle" id="darkModeToggle" aria-label="Toggle Dark Mode" title="Toggle Dark Mode">
    <i class="fas fa-moon" id="darkModeIcon"></i>
</button>

<!-- LOGIN FORM -->
<div class="login-wrapper">
    <div class="login-container <?= $active_mode === 'general_green' ? 'green-mode' : '' ?>" id="loginContainer">
        <!-- LEFT PANEL -->
        <div class="login-left <?= $active_mode === 'general_green' ? 'green-mode' : '' ?>" id="leftPanel">
            <div class="login-brand-wrapper">
                <div class="login-logo-image">
                    <img src="<?= $logo_url ?>"
                         alt="Braick Dispensary"
                         onerror="this.style.display='none'; this.parentElement.innerHTML='<span class=\'logo-placeholder\'>B</span>';">
                </div>
                <div class="login-brand-text">
                    <h1 class="brand-name">Braick</h1>
                    <div class="divider-line"></div>
                    <p class="brand-tagline" id="brandTagline">Dispensary &amp; Healthcare</p>
                </div>
            </div>
            <div class="login-mode-label" id="modeLabel">
                <i class="fas fa-palette"></i> Choose Theme
            </div>

            <div class="mode-switch-container">
                <button type="button" class="mode-btn blue-btn <?= $active_mode === 'general_blue' ? 'active' : '' ?>"
                        id="blueToggle" data-mode="general_blue">
                    <i class="fas fa-circle" style="color:#3B82F6;"></i>
                    <span>General (Blue)</span>
                    <span class="badge">Default</span>
                </button>

                <button type="button" class="mode-btn green-btn <?= $active_mode === 'general_green' ? 'active' : '' ?>"
                        id="greenToggle" data-mode="general_green">
                    <i class="fas fa-circle" style="color:#059669;"></i>
                    <span>General (Green)</span>
                    <span class="badge">Alternative</span>
                </button>
            </div>
        </div>

        <!-- RIGHT PANEL -->
        <div class="login-right">

            <!-- 🎄 CHRISTMAS RIBBON (juu-kulia, bila X) -->
            <div class="xmas-ribbon" id="xmasRibbon" role="status" aria-live="polite" title="Merry Christmas & Happy New Year">
                <span class="spark s1">✨</span>
                <span class="spark s2">⭐</span>
                <span class="spark s3">✨</span>
                <span class="ribbon-icon" aria-hidden="true">🎄</span>
                <div class="ribbon-text">
                    <span class="ribbon-title">Merry Christmas</span>
                    <span class="ribbon-sub">&amp; Happy New Year 🎁</span>
                </div>
            </div>

            <div class="welcome-text">
                <h2 id="formTitle">Welcome Back</h2>
                <p class="subtitle" id="formSubtitle">Enter your credentials to access your account</p>
            </div>

            <div id="alertContainer"></div>

            <form method="POST" action="" id="loginForm" autocomplete="off">
                <input type="hidden" name="login_mode" id="loginMode" value="<?= $active_mode ?>">

                <div class="form-group">
                    <label for="username">Username or Email</label>
                    <div class="input-wrapper">
                        <i class="fas fa-user input-icon"></i>
                        <input type="text" id="username" name="username"
                               placeholder="Enter your username or email"
                               value="<?= htmlspecialchars($_POST['username'] ?? '') ?>"
                               required autofocus>
                    </div>
                </div>

                <div class="form-group">
                    <label for="password">Password</label>
                    <div class="input-wrapper">
                        <i class="fas fa-lock input-icon"></i>
                        <input type="password" id="password" name="password"
                               placeholder="Enter your password" required>
                        <button type="button" class="password-toggle" id="togglePassword" aria-label="Toggle password visibility" title="Show/Hide password">
                            <i class="fas fa-eye" id="toggleIcon"></i>
                        </button>
                    </div>
                </div>

                <div class="login-options">
                    <label class="remember">
                        <input type="checkbox" name="remember" <?= isset($_POST['remember']) ? 'checked' : '' ?>>
                        Remember me
                    </label>
                    <a href="forgot_password.php" class="forgot">Forgot password?</a>
                </div>

                <button type="submit" class="btn-login" id="loginBtn">
                    <span class="btn-icon"><i class="fas fa-sign-in-alt"></i></span>
                    <span class="btn-text" id="btnText">Sign In</span>
                </button>
            </form>

            <div class="login-footer">
                &copy; <?= date('Y') ?> <span class="brand">Braick Dispensary</span>
                <span style="margin:0 4px;">|</span>
                Made with <span class="heart">❤</span>
            </div>
        </div>
    </div>
</div>

<script>
// ================================================================
// 🎄 CHRISTMAS: Generate snowflakes
// ================================================================
document.addEventListener('DOMContentLoaded', function () {
    var snowLayer = document.getElementById('xmasSnowLayer');
    if (!snowLayer) return;

    var flakes = ['❄', '❅', '❆', '✻', '✼', '•'];
    var count = window.innerWidth < 600 ? 14 : 26;

    for (var i = 0; i < count; i++) {
        var flake = document.createElement('span');
        flake.className = 'xmas-snowflake';
        flake.textContent = flakes[Math.floor(Math.random() * flakes.length)];

        var size = (0.7 + Math.random() * 1.1).toFixed(2);
        var left = (Math.random() * 100).toFixed(2);
        var duration = (8 + Math.random() * 10).toFixed(2);
        var delay = (-Math.random() * 20).toFixed(2);
        var opacity = (0.4 + Math.random() * 0.5).toFixed(2);

        flake.style.left = left + 'vw';
        flake.style.fontSize = size + 'rem';
        flake.style.animationDuration = duration + 's';
        flake.style.animationDelay = delay + 's';
        flake.style.opacity = opacity;

        snowLayer.appendChild(flake);
    }
});

// ================================================================
// DARK MODE TOGGLE
// ================================================================
document.addEventListener('DOMContentLoaded', function () {
    var darkToggle = document.getElementById('darkModeToggle');
    var darkIcon = document.getElementById('darkModeIcon');

    if (localStorage.getItem('darkMode') === 'enabled') {
        document.body.classList.add('dark-mode');
        darkIcon.className = 'fas fa-sun';
    }

    darkToggle.addEventListener('click', function () {
        document.body.classList.toggle('dark-mode');
        var isDark = document.body.classList.contains('dark-mode');
        darkIcon.className = isDark ? 'fas fa-sun' : 'fas fa-moon';
        localStorage.setItem('darkMode', isDark ? 'enabled' : 'disabled');
    });
});

// ================================================================
// TOGGLE BLUE AND GREEN MODES
// ================================================================
document.addEventListener('DOMContentLoaded', function () {
    var blueToggle = document.getElementById('blueToggle');
    var greenToggle = document.getElementById('greenToggle');
    var loginContainer = document.getElementById('loginContainer');
    var leftPanel = document.getElementById('leftPanel');
    var bodyElement = document.getElementById('bodyElement');
    var loginMode = document.getElementById('loginMode');
    var alertContainer = document.getElementById('alertContainer');

    function setMode(mode) {
        bodyElement.classList.remove('green-mode');
        loginContainer.classList.remove('green-mode');
        leftPanel.classList.remove('green-mode');

        if (mode === 'general_green') {
            bodyElement.classList.add('green-mode');
            loginContainer.classList.add('green-mode');
            leftPanel.classList.add('green-mode');
        }

        blueToggle.classList.remove('active');
        greenToggle.classList.remove('active');

        if (mode === 'general_blue') {
            blueToggle.classList.add('active');
            loginMode.value = 'general_blue';
        } else {
            greenToggle.classList.add('active');
            loginMode.value = 'general_green';
        }

        alertContainer.querySelectorAll('.alert').forEach(function (el) { el.remove(); });
        document.getElementById('username').focus();
    }

    blueToggle.addEventListener('click', function () {
        if (!this.classList.contains('active')) setMode('general_blue');
    });
    greenToggle.addEventListener('click', function () {
        if (!this.classList.contains('active')) setMode('general_green');
    });
});

// ================================================================
// PASSWORD TOGGLE
// ================================================================
document.addEventListener('DOMContentLoaded', function () {
    var togglePassword = document.getElementById('togglePassword');
    var passwordInput = document.getElementById('password');
    var toggleIcon = document.getElementById('toggleIcon');

    if (togglePassword && passwordInput) {
        togglePassword.addEventListener('click', function (e) {
            e.preventDefault();
            var isPassword = passwordInput.getAttribute('type') === 'password';
            passwordInput.setAttribute('type', isPassword ? 'text' : 'password');
            if (isPassword) {
                toggleIcon.classList.remove('fa-eye');
                toggleIcon.classList.add('fa-eye-slash');
            } else {
                toggleIcon.classList.remove('fa-eye-slash');
                toggleIcon.classList.add('fa-eye');
            }
            passwordInput.focus();
        });
    }
});

// ================================================================
// LOGIN FORM HANDLER
// ================================================================
document.addEventListener('DOMContentLoaded', function () {
    var loginForm = document.getElementById('loginForm');
    var loginBtn = document.getElementById('loginBtn');
    var usernameInput = document.getElementById('username');
    var passwordInput = document.getElementById('password');
    var alertContainer = document.getElementById('alertContainer');

    function showError(message) {
        var alertDiv = document.createElement('div');
        alertDiv.className = 'alert alert-error';
        alertDiv.innerHTML = '<i class="fas fa-exclamation-circle"></i> ' + message;
        alertContainer.appendChild(alertDiv);
        setTimeout(function () {
            if (alertDiv.parentNode) {
                alertDiv.style.opacity = '0';
                alertDiv.style.transition = 'opacity 0.4s ease';
                setTimeout(function () { if (alertDiv.parentNode) alertDiv.remove(); }, 400);
            }
        }, 5000);
    }
    function clearAlerts() {
        alertContainer.querySelectorAll('.alert').forEach(function (el) { el.remove(); });
    }

    if (loginForm && loginBtn) {
        loginForm.addEventListener('submit', function (e) {
            e.preventDefault();
            loginBtn.disabled = true;

            var username = usernameInput.value.trim();
            var password = passwordInput.value;

            if (!username || !password) {
                showError('Please enter both username/email and password.');
                loginBtn.disabled = false;
                return;
            }

            loginBtn.className = 'btn-login loading';
            var btnIcon = loginBtn.querySelector('.btn-icon i');
            var btnText = loginBtn.querySelector('.btn-text');
            if (btnIcon) btnIcon.className = 'fas fa-spinner fa-spin';
            if (btnText) btnText.textContent = 'Signing in...';

            clearAlerts();

            var formData = new FormData(loginForm);
            formData.append('ajax', '1');

            fetch(window.location.href, {
                method: 'POST',
                body: formData,
                headers: { 'X-Requested-With': 'XMLHttpRequest' }
            })
            .then(function (response) {
                var ct = response.headers.get('content-type');
                if (ct && ct.includes('application/json')) return response.json();
                return response.text().then(function (text) {
                    console.error('Non-JSON response:', text.substring(0, 500));
                    throw new Error('Server returned non-JSON response.');
                });
            })
            .then(function (data) {
                if (data.success) {
                    loginBtn.className = 'btn-login success';
                    if (btnIcon) btnIcon.className = 'fas fa-check-circle';
                    if (btnText) btnText.textContent = '✅ Success!';
                    setTimeout(function () {
                        window.location.href = data.redirect || 'dashboard.php';
                    }, 1200);
                } else {
                    loginBtn.className = 'btn-login error';
                    if (btnIcon) btnIcon.className = 'fas fa-times-circle';
                    if (btnText) btnText.textContent = '❌ Failed';
                    showError(data.message || 'Invalid username/email or password.');
                    setTimeout(function () {
                        loginBtn.className = 'btn-login';
                        if (btnIcon) btnIcon.className = 'fas fa-sign-in-alt';
                        if (btnText) btnText.textContent = 'Sign In';
                        loginBtn.disabled = false;
                        passwordInput.focus();
                        passwordInput.select();
                    }, 2500);
                }
            })
            .catch(function (error) {
                console.error('Login error:', error);
                loginBtn.className = 'btn-login error';
                if (btnIcon) btnIcon.className = 'fas fa-times-circle';
                if (btnText) btnText.textContent = '❌ Error';
                showError('Network error: ' + error.message);
                setTimeout(function () {
                    loginBtn.className = 'btn-login';
                    if (btnIcon) btnIcon.className = 'fas fa-sign-in-alt';
                    if (btnText) btnText.textContent = 'Sign In';
                    loginBtn.disabled = false;
                }, 2500);
            });
        });
    }
});

// ENTER KEY SUPPORT
document.addEventListener('keydown', function (e) {
    if (e.key === 'Enter') {
        var active = document.activeElement;
        if (active && (active.id === 'username' || active.id === 'password')) {
            document.getElementById('loginForm').dispatchEvent(new Event('submit'));
        }
    }
});

// RIPPLE EFFECT
document.addEventListener('DOMContentLoaded', function () {
    var loginBtn = document.getElementById('loginBtn');
    if (loginBtn) {
        loginBtn.addEventListener('click', function (e) {
            if (this.classList.contains('loading') || this.classList.contains('success') || this.classList.contains('error')) return;
            var ripple = document.createElement('span');
            ripple.classList.add('ripple');
            var rect = this.getBoundingClientRect();
            var size = Math.max(rect.width, rect.height);
            ripple.style.width = ripple.style.height = size + 'px';
            ripple.style.left = (e.clientX - rect.left - size / 2) + 'px';
            ripple.style.top = (e.clientY - rect.top - size / 2) + 'px';
            this.appendChild(ripple);
            setTimeout(function () { ripple.remove(); }, 500);
        });
    }
});

// AUTO-FOCUS
document.addEventListener('DOMContentLoaded', function () {
    var username = document.getElementById('username');
    if (!username.value) username.focus();
});
</script>

</body>
</html>