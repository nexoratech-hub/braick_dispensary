<?php
// ================================================================
// FILE: frontend/components/pharmacy_sidebar.php
// PHARMACY - SHARED SIDEBAR V13
// ✅ V13: LOW STOCK BADGE imerekebishwa - inatumia logic SAWA na low_stock.php
// ✅ V13: Low stock = COUNT(medication_name) yenye total_qty ≤ reorder_level MOJA
// ✅ V13: Total low stock = low + out (sawa na card ya kwanza kwenye low_stock.php)
// ✅ V12: HEARTBEAT - Update last_online kila page load
// ✅ V12: Catch block HAIBADILISHE status kwa network error
// ✅ V11: Daily Activities menu (below Expired Stock)
// ✅ V10: Toggle button (hamburger) - mobile only
// BRAICK DISPENSARY
// ================================================================

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['user_id']) || !isset($_SESSION['role'])) {
    header('Location: /dispensary_system/frontend/pages/login.php');
    exit;
}

$allowed_roles = ['pharmacy', 'admin'];
if (!in_array($_SESSION['role'], $allowed_roles)) {
    $role = $_SESSION['role'];
    switch ($role) {
        case 'doctor': header('Location: /dispensary_system/frontend/pages/doctor/dashboard.php'); break;
        case 'laboratory': header('Location: /dispensary_system/frontend/pages/laboratory/dashboard.php'); break;
        case 'cashier': header('Location: /dispensary_system/frontend/pages/cashier/dashboard.php'); break;
        case 'reception': header('Location: /dispensary_system/frontend/pages/reception/dashboard.php'); break;
        default: header('Location: /dispensary_system/frontend/pages/login.php'); break;
    }
    exit;
}

$user_id = $_SESSION['user_id'] ?? 0;
$user_full_name = $_SESSION['full_name'] ?? 'Pharmacy';
$user_role = $_SESSION['role'] ?? 'pharmacy';
$user_branch_id = $_SESSION['branch_id'] ?? 1;
$user_branch_name = $_SESSION['branch_name'] ?? 'Dodoma';
$username = $_SESSION['username'] ?? '';
$profile_pic = $_SESSION['profile_pic'] ?? '';

require_once __DIR__ . '/../../backend/config/database.php';

try {
    $db = Database::getInstance()->getConnection();
} catch (Exception $e) {
    $db = null;
}

// ================================================================
// HEARTBEAT
// ================================================================
if ($db !== null && $user_id > 0) {
    try {
        $stmt = $db->prepare("UPDATE users SET is_online = 1, last_online = NOW() WHERE id = ?");
        $stmt->execute([$user_id]);
        $_SESSION['is_online'] = 1;
    } catch (Exception $e) {
        error_log("Heartbeat error: " . $e->getMessage());
    }
}

// ================================================================
// GET USER ONLINE STATUS
// ================================================================
$user_is_online = 0;
if ($db !== null && $user_id > 0) {
    try {
        $stmt = $db->prepare("SELECT is_online, last_online FROM users WHERE id = ?");
        $stmt->execute([$user_id]);
        $user_status = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($user_status) {
            $is_online_db = (int)($user_status['is_online'] ?? 0);
            $last_online = $user_status['last_online'] ?? null;
            
            if ($is_online_db === 1) {
                $user_is_online = 1;
                $_SESSION['is_online'] = 1;
            } elseif ($last_online && (time() - strtotime($last_online)) < 300) {
                $user_is_online = 1;
                $_SESSION['is_online'] = 1;
            } else {
                $user_is_online = 0;
                $_SESSION['is_online'] = 0;
            }
        }
    } catch (Exception $e) {
        $user_is_online = $_SESSION['is_online'] ?? 0;
    }
} else {
    $user_is_online = $_SESSION['is_online'] ?? 0;
}

// ================================================================
// GET SITE NAME
// ================================================================
$site_name = 'Braick Dispensary';
$site_logo = '';

if ($db !== null) {
    try {
        $stmt = $db->prepare("SELECT setting_value FROM system_settings WHERE setting_key = 'site_name'");
        $stmt->execute();
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($result && !empty($result['setting_value'])) {
            $site_name = $result['setting_value'];
        }
        
        $stmt = $db->prepare("SELECT setting_value FROM system_settings WHERE setting_key = 'site_logo'");
        $stmt->execute();
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($result && !empty($result['setting_value'])) {
            $site_logo = $result['setting_value'];
        }
    } catch (Exception $e) {}
}

if (!empty($site_logo)) {
    $site_logo_path = '/dispensary_system/frontend/assets/uploads/settings/' . $site_logo;
} else {
    $site_logo_path = '/dispensary_system/frontend/assets/uploads/profiles/braick_logo.png';
}

// ================================================================
// GET STATISTICS FOR BADGES
// ================================================================
$pending_prescriptions = 0;
$low_stock_count = 0;
$low_stock_only = 0;
$out_of_stock_sidebar = 0;
$expired_count = 0;
$today_sales = 0;
$today_otc = 0;
$total_prescriptions = 0;
$total_dispensed = 0;
$total_otc = 0;
$daily_activities_count = 0;
$today_daily_activities = 0;

if ($db !== null && isset($_SESSION['user_id'])) {
    try {
        // 1. Pending Prescriptions
        $stmt = $db->prepare("
            SELECT COUNT(*) as count 
            FROM prescriptions 
            WHERE branch_id = ? 
            AND status IN ('pending', 'confirmed')
        ");
        $stmt->execute([$user_branch_id]);
        $pending_prescriptions = (int)($stmt->fetch(PDO::FETCH_ASSOC)['count'] ?? 0);
        
        // 2. Total Prescriptions
        $stmt = $db->prepare("SELECT COUNT(*) as count FROM prescriptions WHERE branch_id = ?");
        $stmt->execute([$user_branch_id]);
        $total_prescriptions = (int)($stmt->fetch(PDO::FETCH_ASSOC)['count'] ?? 0);
        
        // 3. Total Dispensed
        $stmt = $db->prepare("SELECT COUNT(*) as count FROM prescriptions WHERE branch_id = ? AND status = 'dispensed'");
        $stmt->execute([$user_branch_id]);
        $total_dispensed = (int)($stmt->fetch(PDO::FETCH_ASSOC)['count'] ?? 0);
        
        // ============================================================
        // ✅ V13 FIX: LOW STOCK - Tumia logic SAWA na low_stock.php
        // Low stock = total_qty ≤ reorder_level MOJA (batch ya kwanza yenye qty > 0)
        // Total = low + out (sawa na card ya kwanza kwenye low_stock.php)
        // ============================================================
        $stmt = $db->prepare("
            SELECT 
                m.medication_name,
                m.branch_id,
                SUM(CASE WHEN m.status = 'active' AND (m.expiry_date IS NULL OR m.expiry_date >= CURDATE() OR m.expiry_date = '0000-00-00') THEN m.quantity ELSE 0 END) as total_qty,
                (
                    SELECT COALESCE(m2.reorder_level, 0)
                    FROM medications_inventory m2 
                    WHERE m2.medication_name = m.medication_name 
                      AND m2.branch_id = m.branch_id
                      AND m2.quantity > 0 
                      AND m2.status = 'active'
                      AND (m2.expiry_date IS NULL OR m2.expiry_date >= CURDATE() OR m2.expiry_date = '0000-00-00')
                    ORDER BY m2.id ASC 
                    LIMIT 1
                ) as reorder_single
            FROM medications_inventory m
            WHERE m.branch_id = ? AND m.status = 'active'
            GROUP BY m.medication_name, m.branch_id
        ");
        $stmt->execute([$user_branch_id]);
        $low_stock_groups = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        foreach ($low_stock_groups as $g) {
            $total_q = (int)($g['total_qty'] ?? 0);
            $reorder_single = (int)($g['reorder_single'] ?? 0);
            
            if ($total_q <= 0) {
                $out_of_stock_sidebar++;
                continue;
            }
            
            if ($reorder_single > 0 && $total_q <= $reorder_single) {
                $low_stock_only++;
            }
        }
        
        // ✅ Total low stock = low + out
        $low_stock_count = $low_stock_only + $out_of_stock_sidebar;
        
        // 5. Expired Stock
        $stmt = $db->prepare("
            SELECT COUNT(*) as count 
            FROM medications_inventory 
            WHERE branch_id = ? 
            AND expiry_date IS NOT NULL 
            AND expiry_date < CURDATE()
            AND status = 'active'
        ");
        $stmt->execute([$user_branch_id]);
        $expired_count = (int)($stmt->fetch(PDO::FETCH_ASSOC)['count'] ?? 0);
        
        // 6. Today Prescriptions Dispensed
        $stmt = $db->prepare("
            SELECT COUNT(*) as count 
            FROM prescriptions 
            WHERE branch_id = ? 
            AND status = 'dispensed' 
            AND DATE(dispensed_at) = CURDATE()
        ");
        $stmt->execute([$user_branch_id]);
        $today_sales = (int)($stmt->fetch(PDO::FETCH_ASSOC)['count'] ?? 0);
        
        // 7. Today OTC Sales
        $stmt = $db->prepare("SELECT COUNT(*) as count FROM otc_sales WHERE branch_id = ? AND DATE(created_at) = CURDATE()");
        $stmt->execute([$user_branch_id]);
        $today_otc = (int)($stmt->fetch(PDO::FETCH_ASSOC)['count'] ?? 0);
        
        // 8. Total OTC
        $stmt = $db->prepare("SELECT COUNT(*) as count FROM otc_sales WHERE branch_id = ?");
        $stmt->execute([$user_branch_id]);
        $total_otc = (int)($stmt->fetch(PDO::FETCH_ASSOC)['count'] ?? 0);
        
        // 9. Daily Activities
        try {
            $stmt = $db->prepare("SELECT COUNT(*) as count FROM daily_activities WHERE user_id = ?");
            $stmt->execute([$user_id]);
            $daily_activities_count = (int)($stmt->fetch(PDO::FETCH_ASSOC)['count'] ?? 0);
            
            $stmt = $db->prepare("SELECT COUNT(*) as count FROM daily_activities WHERE user_id = ? AND activity_date = CURDATE()");
            $stmt->execute([$user_id]);
            $today_daily_activities = (int)($stmt->fetch(PDO::FETCH_ASSOC)['count'] ?? 0);
        } catch (Exception $e) {
            $daily_activities_count = 0;
            $today_daily_activities = 0;
        }
        
    } catch (Exception $e) {
        error_log("Pharmacy sidebar stats error: " . $e->getMessage());
    }
}

// ================================================================
// GENERATE INITIAL HASH
// ================================================================
$initial_hash = md5(json_encode([
    'pending_prescriptions' => $pending_prescriptions,
    'low_stock' => $low_stock_count,
    'low_stock_only' => $low_stock_only,
    'out_of_stock' => $out_of_stock_sidebar,
    'expired' => $expired_count,
    'today_prescriptions' => $today_sales,
    'today_otc' => $today_otc,
    'total_prescriptions' => $total_prescriptions,
    'total_dispensed' => $total_dispensed,
    'total_otc' => $total_otc,
    'daily_activities' => $daily_activities_count,
    'today_daily_activities' => $today_daily_activities,
    'is_online' => $user_is_online
]));

// ================================================================
// DETECT CURRENT PAGE
// ================================================================
$current_page = basename($_SERVER['PHP_SELF']);

function isActive($page) {
    global $current_page;
    if ($page === $current_page) {
        return 'active';
    }
    return '';
}

// ================================================================
// PASS DATA TO JAVASCRIPT
// ================================================================
$initial_data = [
    'pending_prescriptions' => $pending_prescriptions,
    'low_stock' => $low_stock_count,
    'low_stock_only' => $low_stock_only,
    'out_of_stock' => $out_of_stock_sidebar,
    'expired' => $expired_count,
    'today_prescriptions' => $today_sales,
    'today_otc' => $today_otc,
    'total_prescriptions' => $total_prescriptions,
    'total_dispensed' => $total_dispensed,
    'total_otc' => $total_otc,
    'daily_activities' => $daily_activities_count,
    'today_daily_activities' => $today_daily_activities,
    'is_online' => $user_is_online,
    'branch_id' => $user_branch_id,
    'branch_name' => $user_branch_name,
    'user_name' => $user_full_name
];
?>

<style>
    .sidebar {
        position: fixed;
        top: 0;
        left: 0;
        bottom: 0;
        width: 260px;
        background: linear-gradient(180deg, #0B4EA8 0%, #0A3D7A 100%);
        color: white;
        z-index: 9999;
        overflow-y: auto;
        overflow-x: hidden;
        transition: transform 0.6s cubic-bezier(0.4, 0, 0.2, 1);
        transform: translateX(0);
        box-shadow: 4px 0 30px rgba(0,0,0,0.3);
        padding-bottom: 20px;
        scroll-behavior: smooth;
        font-family: 'Inter', 'Segoe UI', -apple-system, sans-serif;
    }
    
    [data-theme="dark"] .sidebar {
        background: linear-gradient(180deg, #0A3D7A 0%, #082F5E 100%);
        box-shadow: 4px 0 30px rgba(0,0,0,0.5);
    }
    
    .sidebar.hidden { transform: translateX(-100%) !important; }
    .sidebar.visible { transform: translateX(0) !important; }
    
    .sidebar::-webkit-scrollbar { width: 4px; }
    .sidebar::-webkit-scrollbar-track { background: rgba(255,255,255,0.05); }
    .sidebar::-webkit-scrollbar-thumb { background: #6EA8FE; border-radius: 10px; }
    .sidebar::-webkit-scrollbar-thumb:hover { background: #9EC5FE; }
    
    .sidebar-toggle-float {
        position: fixed;
        top: 14px;
        left: 14px;
        z-index: 10000;
        width: 40px;
        height: 40px;
        border-radius: 10px;
        background: #0B5ED7;
        color: white;
        border: none;
        font-size: 0.95rem;
        cursor: pointer;
        transition: all 0.3s ease;
        box-shadow: 0 4px 16px rgba(11, 94, 215, 0.35);
        display: flex;
        align-items: center;
        justify-content: center;
        display: none;
        opacity: 0;
        pointer-events: none;
    }
    
    .sidebar-toggle-float.show {
        display: flex !important;
        opacity: 1;
        pointer-events: auto;
    }
    
    .sidebar-toggle-float:hover {
        transform: scale(1.08);
        box-shadow: 0 6px 24px rgba(11, 94, 215, 0.5);
    }
    
    .sidebar-toggle-float .toggle-icon { transition: transform 0.3s ease; font-size: 0.95rem; }
    
    [data-theme="dark"] .sidebar-toggle-float { background: #1E3A5F; box-shadow: 0 4px 16px rgba(30, 58, 95, 0.4); }
    [data-theme="dark"] .sidebar-toggle-float:hover { box-shadow: 0 6px 24px rgba(30, 58, 95, 0.6); }
    
    @media (max-width: 1024px) {
        .sidebar-toggle-float { display: none !important; }
        .sidebar-toggle-float.show { display: flex !important; }
        .sidebar { transform: translateX(-100%); border-radius: 0 12px 12px 0; }
        .sidebar.visible { transform: translateX(0) !important; }
        .sidebar.hidden { transform: translateX(-100%) !important; }
    }
    
    @media (min-width: 1025px) {
        .sidebar-toggle-float { display: none !important; }
        .sidebar { transform: translateX(0) !important; }
        .sidebar.hidden { transform: translateX(-100%) !important; }
    }
    
    #sidebarOverlay {
        position: fixed;
        top: 0;
        left: 0;
        right: 0;
        bottom: 0;
        background: rgba(0,0,0,0.6);
        z-index: 9998;
        display: none;
        backdrop-filter: blur(4px);
        -webkit-backdrop-filter: blur(4px);
        transition: opacity 0.3s ease;
    }
    #sidebarOverlay.active { display: block !important; }
    
    .sidebar-brand {
        padding: 16px 14px 12px;
        border-bottom: 2px solid rgba(255,255,255,0.08);
        background: rgba(0,0,0,0.1);
        position: sticky;
        top: 0;
        z-index: 5;
        backdrop-filter: blur(10px);
    }
    .sidebar-brand .logo {
        width: 38px;
        height: 38px;
        border-radius: 10px;
        object-fit: cover;
        background: white;
        padding: 4px;
        border: 2px solid rgba(255,255,255,0.15);
        transition: transform 0.3s ease;
    }
    .sidebar-brand .logo:hover { transform: rotate(-5deg) scale(1.05); }
    .sidebar-brand .brand-text {
        color: white;
        font-weight: 700;
        font-size: 0.95rem;
        line-height: 1.2;
        letter-spacing: 0.5px;
    }
    .sidebar-brand .brand-sub {
        color: #9EC5FE;
        font-size: 0.65rem;
        font-weight: 500;
        letter-spacing: 0.3px;
    }
    
    .sidebar-close-btn {
        display: none;
        background: rgba(255,255,255,0.1);
        border: none;
        color: white;
        font-size: 1.2rem;
        cursor: pointer;
        padding: 3px 8px;
        border-radius: 6px;
        transition: all 0.3s ease;
        margin-left: auto;
    }
    .sidebar-close-btn:hover {
        background: rgba(255,255,255,0.2);
        transform: scale(1.05);
        color: white;
    }
    @media (max-width: 1024px) { .sidebar-close-btn { display: block; } }
    
    .sidebar-nav { padding: 6px 8px 12px; }
    .sidebar-nav .nav-label {
        font-size: 0.55rem;
        text-transform: uppercase;
        letter-spacing: 0.08em;
        color: #6EA8FE;
        padding: 8px 10px 4px;
        margin: 8px 0 2px;
        font-weight: 700;
        opacity: 0.8;
    }
    .sidebar-nav .nav-label:first-of-type { margin-top: 0; }
    .sidebar-nav .nav-label .label-icon { margin-right: 4px; }
    
    .sidebar-link {
        display: flex;
        align-items: center;
        gap: 10px;
        padding: 8px 12px;
        border-radius: 8px;
        color: #D2E3FC;
        text-decoration: none;
        transition: all 0.25s cubic-bezier(0.4, 0, 0.2, 1);
        font-size: 0.85rem;
        font-weight: 500;
        margin: 2px 0;
        background: transparent;
        cursor: pointer;
        border: none;
        width: 100%;
        text-align: left;
        position: relative;
    }
    .sidebar-link:hover {
        background: rgba(10, 168, 79, 0.4);
        color: white;
        transform: translateX(4px);
        box-shadow: 0 4px 12px rgba(10, 168, 79, 0.2);
    }
    .sidebar-link.active {
        background: rgba(10, 168, 79, 0.5);
        color: white;
        box-shadow: 0 4px 12px rgba(10, 168, 79, 0.3);
    }
    .sidebar-link.active::before {
        content: '';
        position: absolute;
        left: 0;
        top: 15%;
        bottom: 15%;
        width: 4px;
        background: #0AA84F;
        border-radius: 0 4px 4px 0;
        box-shadow: 0 0 12px rgba(10, 168, 79, 0.5);
    }
    .sidebar-link i { width: 20px; text-align: center; font-size: 0.9rem; flex-shrink: 0; opacity: 0.8; }
    .sidebar-link:hover i, .sidebar-link.active i { opacity: 1; }
    .sidebar-link .link-text {
        flex: 1;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
        font-size: 0.85rem;
    }
    
    .sidebar-link .badge {
        margin-left: auto;
        background: rgba(255,255,255,0.12);
        padding: 2px 10px;
        border-radius: 20px;
        font-size: 0.65rem;
        font-weight: 600;
        color: white;
        transition: all 0.3s ease;
        flex-shrink: 0;
        min-width: 20px;
        text-align: center;
        border: 1px solid rgba(255,255,255,0.05);
    }
    .sidebar-link .badge.danger { background: #EF4444; animation: pulse-badge 2s infinite; border-color: #EF4444; }
    .sidebar-link .badge.warning { background: #D97706; border-color: #D97706; }
    .sidebar-link .badge.success { background: #059669; border-color: #059669; }
    .sidebar-link .badge.blue { background: #0B5ED7; border-color: #0B5ED7; }
    .sidebar-link .badge.purple { background: #7C3AED; border-color: #7C3AED; }
    .sidebar-link .badge.orange { background: #EA580C; border-color: #EA580C; }
    .sidebar-link .badge.teal { background: #0D9488; border-color: #0D9488; }
    .sidebar-link .badge.green { background: #059669; border-color: #059669; }
    .sidebar-link .badge.red { background: #DC2626; border-color: #DC2626; animation: pulse-badge 2s infinite; }
    .sidebar-link:hover .badge { background: rgba(255,255,255,0.2); transform: scale(1.05); }
    .sidebar-link.active .badge { background: rgba(255,255,255,0.2); color: white; }
    
    @keyframes pulse-badge {
        0%, 100% { transform: scale(1); }
        50% { transform: scale(1.08); }
    }
    
    .badge-update { animation: badgePop 0.4s cubic-bezier(0.34, 1.56, 0.64, 1); }
    @keyframes badgePop {
        0% { transform: scale(0.3); opacity: 0; }
        60% { transform: scale(1.3); }
        100% { transform: scale(1); opacity: 1; }
    }
    
    .sidebar-data-flash { animation: flashGreen 0.6s ease; }
    @keyframes flashGreen {
        0% { background: rgba(52, 211, 153, 0.2); }
        50% { background: rgba(52, 211, 153, 0.05); }
        100% { background: transparent; }
    }
    
    .sidebar-link.logout-link {
        border-top: 2px solid rgba(255,255,255,0.06);
        padding-top: 10px;
        margin-top: 4px;
        color: #FCA5A5;
    }
    .sidebar-link.logout-link:hover {
        background: #DC2626;
        color: white;
        box-shadow: 0 4px 12px rgba(220, 38, 38, 0.4);
        transform: translateX(4px);
    }
    .sidebar-link.logout-link i { opacity: 1; }
    
    .sidebar-live-indicator {
        display: inline-flex;
        align-items: center;
        gap: 4px;
        font-size: 0.5rem;
        color: #34D399;
        margin-left: auto;
        font-weight: 500;
    }
    .sidebar-live-indicator .dot {
        width: 5px;
        height: 5px;
        border-radius: 50%;
        background: #34D399;
        animation: pulse-dot 1.5s infinite;
        display: inline-block;
    }
    
    .sidebar-status {
        padding: 8px 14px;
        border-top: 2px solid rgba(255,255,255,0.06);
        display: flex;
        align-items: center;
        gap: 8px;
        background: rgba(0,0,0,0.1);
        position: sticky;
        bottom: 0;
        backdrop-filter: blur(10px);
    }
    .sidebar-status .status-dot {
        width: 8px;
        height: 8px;
        border-radius: 50%;
        display: inline-block;
        transition: all 0.3s ease;
        flex-shrink: 0;
    }
    .sidebar-status .status-dot.online {
        background: #34D399;
        box-shadow: 0 0 8px rgba(52, 211, 153, 0.6);
        animation: pulse-dot 1.5s infinite;
    }
    .sidebar-status .status-dot.offline { background: #94A3B8; box-shadow: none; animation: none; }
    .sidebar-status .status-text {
        font-size: 0.7rem;
        color: #D2E3FC;
        font-weight: 600;
        letter-spacing: 0.3px;
        transition: color 0.3s ease;
    }
    .sidebar-status .status-text.online { color: #34D399; }
    .sidebar-status .status-text.offline { color: #94A3B8; }
    .sidebar-status .update-time {
        font-size: 0.5rem;
        color: #6EA8FE;
        margin-left: auto;
        display: flex;
        align-items: center;
        gap: 4px;
    }
    
    @keyframes pulse-dot {
        0%, 100% { opacity: 1; transform: scale(1); }
        50% { opacity: 0.3; transform: scale(0.8); }
    }
    
    @media (max-width: 1024px) {
        .sidebar { width: 260px; border-radius: 0 12px 12px 0; }
        .sidebar.visible { transform: translateX(0) !important; }
        .sidebar.hidden { transform: translateX(-100%) !important; }
        #sidebarOverlay { display: none; z-index: 9998; }
        #sidebarOverlay.active { display: block !important; }
        .sidebar-brand { padding: 12px 12px 10px; }
        .sidebar-brand .logo { width: 34px; height: 34px; }
        .sidebar-brand .brand-text { font-size: 0.85rem; }
        .sidebar-link { padding: 6px 10px; font-size: 0.8rem; gap: 8px; }
        .sidebar-link i { width: 18px; font-size: 0.85rem; }
        .sidebar-link .badge { font-size: 0.6rem; padding: 1px 8px; }
    }
    
    @media (max-width: 768px) {
        .sidebar { width: 280px; }
        .sidebar-toggle-float { width: 36px; height: 36px; font-size: 0.85rem; top: 12px; left: 12px; }
        .sidebar-toggle-float .toggle-icon { font-size: 0.85rem; }
        .sidebar-brand { padding: 10px 12px 8px; }
        .sidebar-brand .logo { width: 32px; height: 32px; }
        .sidebar-brand .brand-text { font-size: 0.8rem; }
        .sidebar-link { padding: 5px 8px; font-size: 0.75rem; }
        .sidebar-link i { width: 16px; font-size: 0.8rem; }
    }
    
    @media (max-width: 480px) {
        .sidebar { width: 100%; max-width: 300px; }
        .sidebar-toggle-float { width: 32px; height: 32px; font-size: 0.75rem; top: 10px; left: 10px; }
        .sidebar-toggle-float .toggle-icon { font-size: 0.75rem; }
        .sidebar-brand { padding: 8px 10px 8px; }
        .sidebar-brand .logo { width: 28px; height: 28px; }
        .sidebar-brand .brand-text { font-size: 0.75rem; }
        .sidebar-link { padding: 4px 8px; font-size: 0.7rem; gap: 6px; }
        .sidebar-link i { width: 14px; font-size: 0.75rem; }
        .sidebar-link .badge { font-size: 0.55rem; padding: 1px 6px; min-width: 16px; }
        .sidebar-nav .nav-label { font-size: 0.45rem; }
        .sidebar-status .status-text { font-size: 0.55rem; }
    }
    
    @media print {
        .sidebar { display: none !important; }
        #sidebarOverlay { display: none !important; }
        .sidebar-toggle-float { display: none !important; }
    }
    
    .flex { display: flex; }
    .items-center { align-items: center; }
    .gap-2 { gap: 6px; }
    .gap-3 { gap: 10px; }
    .mt-2 { margin-top: 6px; }
    .mt-1 { margin-top: 4px; }
    .ml-auto { margin-left: auto; }
    .truncate { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
</style>

<button class="sidebar-toggle-float" id="sidebarToggleFloat" aria-label="Toggle Sidebar">
    <i class="fas fa-bars toggle-icon" id="toggleFloatIcon"></i>
</button>

<div id="sidebarOverlay"></div>

<aside class="sidebar hidden" id="sidebar" role="navigation" aria-label="Pharmacy Sidebar">
    
    <div class="sidebar-brand">
        <div class="flex items-center gap-3">
            <img src="<?= $site_logo_path ?>" 
                 alt="<?= htmlspecialchars($site_name) ?>" 
                 class="logo"
                 onerror="this.src='data:image/svg+xml,%3Csvg xmlns=%22http://www.w3.org/2000/svg%22 width=%2248%22 height=%2248%22%3E%3Crect width=%2248%22 height=%2248%22 fill=%22%230B4EA8%22 rx=%2212%22/%3E%3Ctext x=%2224%22 y=%2232%22 text-anchor=%22middle%22 fill=%22white%22 font-size=%2220%22 font-weight=%22bold%22%3EB%3C/text%3E%3C/svg%3E'">
            <div class="truncate">
                <p class="brand-text" id="sidebarSiteName"><?= htmlspecialchars($site_name) ?></p>
                <p class="brand-sub">💊 Pharmacy Panel</p>
            </div>
            <button class="sidebar-close-btn" id="sidebarCloseBtn" aria-label="Close Sidebar">
                <i class="fas fa-times"></i>
            </button>
        </div>
    </div>
    
    <nav class="sidebar-nav" id="sidebarNav">
        
        <div class="nav-label"><span class="label-icon">📋</span> Pharmacy</div>
        
        <a href="/dispensary_system/frontend/pages/pharmacy/dashboard.php" class="sidebar-link <?= isActive('dashboard.php') ?>">
            <i class="fas fa-home"></i>
            <span class="link-text">Dashboard</span>
        </a>
        
        <div class="nav-label"><span class="label-icon">💊</span> Prescriptions</div>
        
        <a href="/dispensary_system/frontend/pages/pharmacy/pending_prescriptions.php" class="sidebar-link <?= isActive('pending_prescriptions.php') ?>" id="sidebarPendingLink">
            <i class="fas fa-prescription"></i>
            <span class="link-text">Prescriptions</span>
            <span class="badge <?= $pending_prescriptions > 0 ? 'danger' : '' ?>" id="sidebarPendingBadge"><?= $pending_prescriptions ?></span>
        </a>
        
        <a href="/dispensary_system/frontend/pages/pharmacy/prescription_history.php" class="sidebar-link <?= isActive('prescription_history.php') ?>" id="sidebarTotalPrescriptionsLink">
            <i class="fas fa-history"></i>
            <span class="link-text">Prescription History</span>
            <span class="badge <?= $total_prescriptions > 0 ? 'green' : '' ?>" id="sidebarTotalPrescriptionsBadge"><?= $total_prescriptions ?></span>
        </a>
        
        <div class="nav-label"><span class="label-icon">🛒</span> OTC Sales</div>
        
        <a href="/dispensary_system/frontend/pages/pharmacy/new_otc_sale.php" class="sidebar-link <?= isActive('new_otc_sale.php') ?>">
            <i class="fas fa-plus-circle"></i>
            <span class="link-text">New OTC Sale</span>
        </a>
        
        <div class="nav-label"><span class="label-icon">📦</span> Medicines</div>
        
        <a href="/dispensary_system/frontend/pages/pharmacy/inventory.php" class="sidebar-link <?= isActive('inventory.php') ?>">
            <i class="fas fa-warehouse"></i>
            <span class="link-text">Inventory</span>
        </a>
        
        <a href="/dispensary_system/frontend/pages/pharmacy/low_stock.php" class="sidebar-link <?= isActive('low_stock.php') ?>" id="sidebarLowStockLink" title="Low Stock: <?= $low_stock_only ?> low + <?= $out_of_stock_sidebar ?> out = <?= $low_stock_count ?> total">
            <i class="fas fa-exclamation-triangle"></i>
            <span class="link-text">Low Stock</span>
            <span class="badge <?= $low_stock_count > 0 ? 'danger' : '' ?>" id="sidebarLowStockBadge"><?= $low_stock_count ?></span>
        </a>
        
        <a href="/dispensary_system/frontend/pages/pharmacy/expired.php" class="sidebar-link <?= isActive('expired.php') ?>" id="sidebarExpiredLink">
            <i class="fas fa-skull"></i>
            <span class="link-text">Expired Stock</span>
            <span class="badge <?= $expired_count > 0 ? 'red' : '' ?>" id="sidebarExpiredBadge"><?= $expired_count ?></span>
        </a>
        
        <a href="/dispensary_system/frontend/pages/pharmacy/daily_activities.php" class="sidebar-link <?= isActive('daily_activities.php') ?>">
            <i class="fas fa-tasks"></i>
            <span class="link-text">Daily Activities</span>
            <?php if ($daily_activities_count > 0): ?>
                <span class="badge success" id="dailyActivitiesBadge"><?= $daily_activities_count ?></span>
            <?php else: ?>
                <span class="badge" id="dailyActivitiesBadge">0</span>
            <?php endif; ?>
            <?php if ($today_daily_activities > 0): ?>
                <span class="badge blue" id="dailyActivitiesTodayBadge" style="margin-left:2px;font-size:0.55rem;">+<?= $today_daily_activities ?></span>
            <?php else: ?>
                <span class="badge" id="dailyActivitiesTodayBadge" style="display:none;margin-left:2px;font-size:0.55rem;">+0</span>
            <?php endif; ?>
        </a>
        
        <div class="nav-label"><span class="label-icon">👤</span> Account</div>
        
        <a href="/dispensary_system/frontend/pages/pharmacy/profile.php" class="sidebar-link <?= isActive('profile.php') ?>">
            <i class="fas fa-user-circle"></i>
            <span class="link-text">Profile</span>
        </a>
        
        <a href="/dispensary_system/frontend/pages/logout.php" class="sidebar-link logout-link">
            <i class="fas fa-sign-out-alt"></i>
            <span class="link-text">Logout</span>
        </a>
        
    </nav>
    
    <div class="sidebar-status" id="sidebarStatusFooter">
        <span class="status-dot <?= $user_is_online ? 'online' : 'offline' ?>" id="sidebarFooterDot"></span>
        <span class="status-text <?= $user_is_online ? 'online' : 'offline' ?>" id="sidebarFooterText">
            <?= $user_is_online ? 'Online' : 'Offline' ?>
        </span>
        <span class="update-time" id="sidebarUpdateTime">
            <span class="sidebar-live-indicator">
                <span class="dot"></span> Live
            </span>
        </span>
    </div>
</aside>

<script>
    (function() {
        var sidebar = document.getElementById('sidebar');
        var toggleBtn = document.getElementById('sidebarToggleFloat');
        var toggleIcon = document.getElementById('toggleFloatIcon');
        var closeBtn = document.getElementById('sidebarCloseBtn');
        var overlay = document.getElementById('sidebarOverlay');
        
        if (!sidebar || !toggleBtn) {
            console.warn('⚠️ Sidebar or toggle button not found');
            return;
        }
        
        if (!overlay) {
            overlay = document.createElement('div');
            overlay.id = 'sidebarOverlay';
            overlay.style.cssText = 'position:fixed;top:0;left:0;right:0;bottom:0;background:rgba(0,0,0,0.6);z-index:9998;display:none;backdrop-filter:blur(4px);-webkit-backdrop-filter:blur(4px);';
            document.body.appendChild(overlay);
        }
        
        function updateToggleButton(show) {
            if (show) {
                toggleBtn.classList.add('show');
                toggleBtn.style.display = 'flex';
            } else {
                toggleBtn.classList.remove('show');
                toggleBtn.style.display = 'none';
            }
        }
        
        function openSidebar() {
            sidebar.classList.remove('hidden');
            sidebar.classList.add('visible');
            if (overlay) { overlay.style.display = 'block'; overlay.classList.add('active'); }
            document.body.style.overflow = 'hidden';
            if (toggleIcon) toggleIcon.className = 'fas fa-times toggle-icon';
            updateToggleButton(false);
            if (toggleBtn) {
                toggleBtn.style.background = '#DC2626';
                toggleBtn.style.boxShadow = '0 4px 16px rgba(220, 38, 38, 0.4)';
            }
        }
        
        function closeSidebar() {
            sidebar.classList.add('hidden');
            sidebar.classList.remove('visible');
            if (overlay) { overlay.style.display = 'none'; overlay.classList.remove('active'); }
            document.body.style.overflow = '';
            if (toggleIcon) toggleIcon.className = 'fas fa-bars toggle-icon';
            updateToggleButton(true);
            if (toggleBtn) {
                toggleBtn.style.background = '';
                toggleBtn.style.boxShadow = '';
            }
        }
        
        function toggleSidebar() {
            if (sidebar.classList.contains('hidden')) openSidebar();
            else closeSidebar();
        }
        
        toggleBtn.addEventListener('click', function(e) {
            e.preventDefault();
            e.stopPropagation();
            toggleSidebar();
        });
        
        if (closeBtn) {
            closeBtn.addEventListener('click', function(e) {
                e.preventDefault();
                e.stopPropagation();
                closeSidebar();
            });
        }
        
        if (overlay) {
            overlay.addEventListener('click', function(e) {
                if (e.target === overlay) closeSidebar();
            });
        }
        
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape' && !sidebar.classList.contains('hidden')) closeSidebar();
        });
        
        window.addEventListener('resize', function() {
            if (window.innerWidth > 1024) {
                sidebar.classList.remove('hidden');
                sidebar.classList.add('visible');
                if (overlay) { overlay.style.display = 'none'; overlay.classList.remove('active'); }
                if (toggleIcon) toggleIcon.className = 'fas fa-times toggle-icon';
                updateToggleButton(false);
            } else {
                if (!sidebar.classList.contains('hidden') && !sidebar.classList.contains('visible')) {
                    sidebar.classList.add('hidden');
                }
            }
        });
        
        if (window.innerWidth > 1024) {
            sidebar.classList.remove('hidden');
            sidebar.classList.add('visible');
            if (toggleIcon) toggleIcon.className = 'fas fa-times toggle-icon';
            updateToggleButton(false);
        } else {
            sidebar.classList.add('hidden');
            sidebar.classList.remove('visible');
            if (toggleIcon) toggleIcon.className = 'fas fa-bars toggle-icon';
            updateToggleButton(true);
        }
    })();

    var SIDEBAR_CONFIG = {
        AJAX_URL: '/dispensary_system/backend/api/pharmacy_sidebar_ajax.php',
        CHECK_INTERVAL: 2000,
        FORCE_INTERVAL: 5000,
        BRANCH_ID: <?= json_encode($user_branch_id) ?>,
        USER_ID: <?= json_encode($user_id) ?>,
        INITIAL_HASH: '<?= $initial_hash ?>'
    };
    
    var sidebarState = {
        dataHash: SIDEBAR_CONFIG.INITIAL_HASH,
        isUpdating: false,
        hasInitialData: false,
        updateInterval: null,
        forceInterval: null,
        lastUpdate: null,
        changeCount: 0
    };
    
    function updateUserStatus(data) {
        if (!data) return;
        var footerDot = document.getElementById('sidebarFooterDot');
        var footerText = document.getElementById('sidebarFooterText');
        var isOnline = false;
        if (data.is_online !== undefined) isOnline = (data.is_online == 1);
        else if (data.online_status !== undefined) isOnline = (data.online_status === 'online');
        
        if (footerDot) footerDot.className = 'status-dot ' + (isOnline ? 'online' : 'offline');
        if (footerText) {
            footerText.className = 'status-text ' + (isOnline ? 'online' : 'offline');
            footerText.textContent = isOnline ? 'Online' : 'Offline';
        }
    }
    
    function updateSidebarBadges(data) {
        if (!data) return false;
        var hasChanges = false;
        
        // Pending
        var pendingBadge = document.getElementById('sidebarPendingBadge');
        if (pendingBadge && data.pending_prescriptions !== undefined) {
            var oldVal = pendingBadge.textContent;
            var newVal = data.pending_prescriptions;
            if (oldVal !== String(newVal)) {
                hasChanges = true;
                pendingBadge.textContent = newVal;
                pendingBadge.className = parseInt(newVal) > 0 ? 'badge danger' : 'badge';
                pendingBadge.classList.remove('badge-update');
                void pendingBadge.offsetWidth;
                pendingBadge.classList.add('badge-update');
            }
        }
        
        // ✅ Low Stock
        var lowStockBadge = document.getElementById('sidebarLowStockBadge');
        if (lowStockBadge && data.low_stock !== undefined) {
            var oldVal = lowStockBadge.textContent;
            var newVal = data.low_stock;
            if (oldVal !== String(newVal)) {
                hasChanges = true;
                lowStockBadge.textContent = newVal;
                lowStockBadge.className = parseInt(newVal) > 0 ? 'badge danger' : 'badge';
                lowStockBadge.classList.remove('badge-update');
                void lowStockBadge.offsetWidth;
                lowStockBadge.classList.add('badge-update');
            }
        }
        
        // Expired
        var expiredBadge = document.getElementById('sidebarExpiredBadge');
        if (expiredBadge && data.expired !== undefined) {
            var oldVal = expiredBadge.textContent;
            var newVal = data.expired;
            if (oldVal !== String(newVal)) {
                hasChanges = true;
                expiredBadge.textContent = newVal;
                expiredBadge.className = parseInt(newVal) > 0 ? 'badge red' : 'badge';
                expiredBadge.classList.remove('badge-update');
                void expiredBadge.offsetWidth;
                expiredBadge.classList.add('badge-update');
            }
        }
        
        // Total Prescriptions
        var totalPrescBadge = document.getElementById('sidebarTotalPrescriptionsBadge');
        if (totalPrescBadge && data.total_prescriptions !== undefined) {
            var oldVal = totalPrescBadge.textContent;
            var newVal = data.total_prescriptions;
            if (oldVal !== String(newVal)) {
                hasChanges = true;
                totalPrescBadge.textContent = newVal;
                totalPrescBadge.className = parseInt(newVal) > 0 ? 'badge green' : 'badge';
                totalPrescBadge.classList.remove('badge-update');
                void totalPrescBadge.offsetWidth;
                totalPrescBadge.classList.add('badge-update');
            }
        }
        
        // Daily Activities
        var daBadge = document.getElementById('dailyActivitiesBadge');
        if (daBadge && data.daily_activities !== undefined) {
            var oldVal = daBadge.textContent;
            var newVal = data.daily_activities;
            if (oldVal !== String(newVal)) {
                hasChanges = true;
                daBadge.textContent = newVal;
                daBadge.className = parseInt(newVal) > 0 ? 'badge success badge-update' : 'badge badge-update';
                daBadge.classList.remove('badge-update');
                void daBadge.offsetWidth;
                daBadge.classList.add('badge-update');
            }
        }
        
        var daTodayBadge = document.getElementById('dailyActivitiesTodayBadge');
        if (daTodayBadge && data.today_daily_activities !== undefined) {
            var oldVal = daTodayBadge.textContent;
            var newVal = data.today_daily_activities;
            if (oldVal !== '+' + newVal) {
                hasChanges = true;
                daTodayBadge.textContent = '+' + newVal;
                daTodayBadge.style.display = newVal > 0 ? 'inline-block' : 'none';
                daTodayBadge.classList.remove('badge-update');
                void daTodayBadge.offsetWidth;
                daTodayBadge.classList.add('badge-update');
            }
        }
        
        updateUserStatus(data);
        
        var timeEl = document.getElementById('sidebarUpdateTime');
        if (timeEl) {
            var now = new Date();
            var timeStr = now.toLocaleTimeString('en-US', { hour: '2-digit', minute: '2-digit', second: '2-digit' });
            var newHtml = '<span class="sidebar-live-indicator"><span class="dot"></span> Live ' + timeStr;
            if (timeEl.innerHTML !== newHtml) timeEl.innerHTML = newHtml;
        }
        
        if (hasChanges) {
            var sidebarEl = document.getElementById('sidebar');
            if (sidebarEl) {
                sidebarEl.classList.remove('sidebar-data-flash');
                void sidebarEl.offsetWidth;
                sidebarEl.classList.add('sidebar-data-flash');
            }
            sidebarState.changeCount++;
        }
        
        return hasChanges;
    }

    function fetchSidebarData(forceUpdate) {
        if (sidebarState.isUpdating && !forceUpdate) return;
        if (!SIDEBAR_CONFIG.BRANCH_ID) return;
        
        sidebarState.isUpdating = true;
        
        var formData = new FormData();
        formData.append('branch_id', SIDEBAR_CONFIG.BRANCH_ID);
        formData.append('user_id', SIDEBAR_CONFIG.USER_ID);
        formData.append('hash', sidebarState.dataHash);
        if (forceUpdate) formData.append('force_update', '1');
        
        fetch(SIDEBAR_CONFIG.AJAX_URL, {
            method: 'POST',
            body: formData,
            credentials: 'same-origin'
        })
        .then(function(response) {
            if (!response.ok) throw new Error('Network response was not ok: ' + response.status);
            return response.json();
        })
        .then(function(data) {
            sidebarState.isUpdating = false;
            
            if (data.success) {
                if (data.has_changed && data.data) {
                    updateSidebarBadges(data.data);
                    sidebarState.dataHash = data.hash;
                    sidebarState.hasInitialData = true;
                    sidebarState.lastUpdate = new Date();
                    
                    var event = new CustomEvent('sidebarDataUpdated', {
                        detail: { data: data.data, summary: data.summary, timestamp: data.timestamp }
                    });
                    document.dispatchEvent(event);
                } else if (data.has_changed === false) {
                    var timeEl = document.getElementById('sidebarUpdateTime');
                    if (timeEl) {
                        var now = new Date();
                        var timeStr = now.toLocaleTimeString('en-US', { hour: '2-digit', minute: '2-digit', second: '2-digit' });
                        var newHtml = '<span class="sidebar-live-indicator"><span class="dot"></span> Live ' + timeStr;
                        if (timeEl.innerHTML !== newHtml) timeEl.innerHTML = newHtml;
                    }
                    sidebarState.hasInitialData = true;
                }
                
                if (data.data && data.data.is_online !== undefined) {
                    updateUserStatus(data.data);
                }
            } else {
                if (data.message && data.message.includes('Unauthorized')) {
                    window.location.href = '/dispensary_system/frontend/pages/login.php';
                }
                console.warn('⚠️ AJAX Error:', data.message);
            }
        })
        .catch(function(error) {
            sidebarState.isUpdating = false;
            console.warn('❌ Sidebar AJAX error (status unchanged):', error.message);
        });
    }

    function startSidebarAutoUpdate() {
        if (sidebarState.updateInterval) clearInterval(sidebarState.updateInterval);
        if (sidebarState.forceInterval) clearInterval(sidebarState.forceInterval);
        
        setTimeout(function() { fetchSidebarData(true); }, 500);
        
        sidebarState.updateInterval = setInterval(function() {
            if (!sidebarState.isUpdating) fetchSidebarData(false);
        }, SIDEBAR_CONFIG.CHECK_INTERVAL);
        
        sidebarState.forceInterval = setInterval(function() {
            if (!sidebarState.isUpdating && sidebarState.hasInitialData) fetchSidebarData(true);
        }, SIDEBAR_CONFIG.FORCE_INTERVAL);
    }

    function stopSidebarAutoUpdate() {
        if (sidebarState.updateInterval) { clearInterval(sidebarState.updateInterval); sidebarState.updateInterval = null; }
        if (sidebarState.forceInterval) { clearInterval(sidebarState.forceInterval); sidebarState.forceInterval = null; }
    }

    function refreshSidebarData() {
        fetchSidebarData(true);
        return true;
    }

    window.refreshSidebarData = refreshSidebarData;
    window.fetchSidebarData = fetchSidebarData;
    window.startSidebarAutoUpdate = startSidebarAutoUpdate;
    window.stopSidebarAutoUpdate = stopSidebarAutoUpdate;
    window.getSidebarState = function() { return sidebarState; };
    window.getSidebarHash = function() { return sidebarState.dataHash; };

    document.addEventListener('visibilitychange', function() {
        if (document.hidden) {
            stopSidebarAutoUpdate();
        } else {
            startSidebarAutoUpdate();
            setTimeout(function() { fetchSidebarData(true); }, 500);
        }
    });

    document.addEventListener('DOMContentLoaded', function() {
        setTimeout(function() { startSidebarAutoUpdate(); }, 1500);
    });

    console.log('%c💊 Braick - Pharmacy Sidebar V13 (Low Stock Fixed)', 
        'font-size:16px; font-weight:bold; color:#0B5ED7;');
    console.log('%c👤 User: <?= htmlspecialchars($user_full_name) ?>', 'font-size:13px; color:#059669;');
    console.log('%c🟢 Status: <?= $user_is_online ? "ONLINE" : "OFFLINE" ?>', 
        'font-size:13px; color:<?= $user_is_online ? "#34D399" : "#94A3B8" ?>; font-weight:bold;');
    console.log('%c🏢 Branch: <?= htmlspecialchars($user_branch_name) ?>', 'font-size:13px; color:#6EA8FE;');
    console.log('%c📊 Low Stock: <?= $low_stock_count ?> (low=<?= $low_stock_only ?>, out=<?= $out_of_stock_sidebar ?>) | Expired: <?= $expired_count ?>', 'font-size:13px; color:#F59E0B;');
    console.log('%c✅ V13: Low Stock Badge = Low + Out (sawa na low_stock.php card ya kwanza)', 'font-size:13px; color:#34D399; font-weight:bold;');
    console.log('%c✅ Auto-Update: Every 2s (only if data changed)', 'font-size:13px; color:#34D399;');
</script>