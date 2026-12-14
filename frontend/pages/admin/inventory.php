<?php
// ================================================================
// FILE: frontend/pages/admin/inventory.php
// ADMIN - COMPLETE INVENTORY V13
// ✅ V13: Soft-delete — Zero-qty batches → HIDDEN (NOT deleted)
// ✅ V13: View modal inaonyesha batches ZOTE (hata hidden) + badge
// ✅ V13: Dawa inaweza kurudishwa (restore) ikiwa itahitajika
// ✅ V12: View Modal inaonyesha BATCHES TABLE yenye Edit + Hide buttons
// ✅ V11: ONE reorder_level per medicine/equipment (from first batch)
// ✅ V11: Low stock = Total Qty <= single reorder_level
// ✅ V11: Admin edit reorder_level -> ina-update batches ZOTE
// ✅ GROUP BY name + unit + branch
// ================================================================

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['user_id']) || !isset($_SESSION['role'])) {
    header('Location: ../login.php');
    exit;
}

if ($_SESSION['role'] !== 'admin') {
    $role = $_SESSION['role'];
    switch ($role) {
        case 'doctor': header('Location: ../doctor/dashboard.php'); break;
        case 'pharmacy': header('Location: ../pharmacy/dashboard.php'); break;
        case 'laboratory': header('Location: ../laboratory/dashboard.php'); break;
        case 'cashier': header('Location: ../cashier/dashboard.php'); break;
        case 'reception': header('Location: ../reception/dashboard.php'); break;
        default: header('Location: ../login.php'); break;
    }
    exit;
}

$user_id = $_SESSION['user_id'] ?? 0;
$user_full_name = $_SESSION['full_name'] ?? 'Admin';
$user_role = $_SESSION['role'] ?? 'admin';
$user_branch_id = $_SESSION['branch_id'] ?? 1;
$user_branch_name = $_SESSION['branch_name'] ?? 'Dodoma';
$user_username = $_SESSION['username'] ?? 'admin';
$profile_pic = $_SESSION['profile_pic'] ?? '';
$user_is_online = $_SESSION['is_online'] ?? 1;

// ================================================================
// BRANCH FILTER
// ================================================================
$selected_branch_id = isset($_GET['branch']) ? trim($_GET['branch']) : 'all';

if ($selected_branch_id !== 'all') {
    if (!is_numeric($selected_branch_id)) {
        $selected_branch_id = 'all';
    } else {
        $selected_branch_id = (int)$selected_branch_id;
        try {
            require_once __DIR__ . '/../../../backend/config/database.php';
            $db_check = Database::getInstance()->getConnection();
            $stmt = $db_check->prepare("SELECT id FROM branches WHERE id = ? AND status = 'active'");
            $stmt->execute([$selected_branch_id]);
            if (!$stmt->fetch()) {
                $selected_branch_id = 'all';
            }
        } catch (Exception $e) {
            $selected_branch_id = 'all';
        }
    }
}

$filter_by_branch = false;
$filter_branch_id = 0;
if ($selected_branch_id !== 'all' && is_numeric($selected_branch_id)) {
    $filter_by_branch = true;
    $filter_branch_id = (int)$selected_branch_id;
}

$manage_branch = $filter_by_branch ? $filter_branch_id : $user_branch_id;

function formatMoney($amount) {
    if ($amount === null || $amount === '') return '0.00';
    return number_format((float)$amount, 2, '.', ',');
}
function formatMoneyShort($amount) {
    if ($amount === null || $amount === '') return '0';
    $amount = (float)$amount;
    if ($amount >= 1000000000) return number_format($amount / 1000000000, 1) . 'B';
    if ($amount >= 1000000) return number_format($amount / 1000000, 1) . 'M';
    if ($amount >= 1000) return number_format($amount / 1000, 1) . 'K';
    return number_format($amount, 0);
}
function cleanMoney($value) { return str_replace(',', '', $value); }
function getMoney($value) { return floatval(cleanMoney($value)); }

require_once __DIR__ . '/../../../backend/config/database.php';

try {
    $db = Database::getInstance()->getConnection();
} catch (Exception $e) {
    die("Database connection failed: " . $e->getMessage());
}

// ================================================================
// ✅ V13: SOFT-DELETE — Zero-qty batches → HIDDEN (NOT deleted)
// Dawa inabaki kwenye DB (inaweza ku-search wakati wa ku-add)
// Haionekani kwenye inventory list (hidden)
// ================================================================
try {
    if ($filter_by_branch && $filter_branch_id > 0) {
        $stmt = $db->prepare("
            UPDATE medications_inventory 
            SET status = 'hidden', quantity = 0 
            WHERE quantity <= 0 
              AND branch_id = ? 
              AND status NOT IN ('hidden', 'inactive')
        ");
        $stmt->execute([$filter_branch_id]);
        
        $stmt = $db->prepare("
            UPDATE medical_equipment 
            SET status = 'hidden', quantity = 0 
            WHERE quantity <= 0 
              AND branch_id = ? 
              AND status NOT IN ('hidden', 'inactive')
        ");
        $stmt->execute([$filter_branch_id]);
    } else {
        $db->exec("
            UPDATE medications_inventory 
            SET status = 'hidden', quantity = 0 
            WHERE quantity <= 0 
              AND status NOT IN ('hidden', 'inactive')
        ");
        $db->exec("
            UPDATE medical_equipment 
            SET status = 'hidden', quantity = 0 
            WHERE quantity <= 0 
              AND status NOT IN ('hidden', 'inactive')
        ");
    }
} catch (Exception $e) {}

// ================================================================
// ✅ V11: HELPER - Update reorder_level ya batches ZOTE za item
// ================================================================
function updateAllBatchesReorderLevelAdmin($db, $item_name, $item_type, $branch_id, $new_reorder) {
    if (empty($item_name) || $new_reorder <= 0) return 0;
    
    $table = ($item_type === 'medicine') ? 'medications_inventory' : 'medical_equipment';
    $name_col = ($item_type === 'medicine') ? 'medication_name' : 'equipment_name';
    
    try {
        $stmt = $db->prepare("
            UPDATE {$table} 
            SET reorder_level = ? 
            WHERE {$name_col} = ? 
              AND branch_id = ?
              AND status != 'hidden'
        ");
        $stmt->execute([$new_reorder, $item_name, $branch_id]);
        return $stmt->rowCount();
    } catch (Exception $e) {
        return 0;
    }
}

// ================================================================
// UNIQUE INVOICE GENERATOR
// ================================================================
function generateUniqueInvoiceNumber($db, $prefix, $date) {
    $pattern = $prefix . '-' . $date . '-%';
    $stmt = $db->prepare("SELECT invoice_number FROM purchases WHERE invoice_number LIKE ?");
    $stmt->execute([$pattern]);
    $existing_invoices = $stmt->fetchAll(PDO::FETCH_COLUMN);
    
    $used_numbers = [];
    foreach ($existing_invoices as $inv) {
        if (preg_match('/-(\d+)$/', $inv, $matches)) {
            $used_numbers[(int)$matches[1]] = true;
        }
    }
    
    for ($i = 1; $i <= 9999; $i++) {
        if (!isset($used_numbers[$i])) {
            $candidate = $prefix . '-' . $date . '-' . str_pad($i, 4, '0', STR_PAD_LEFT);
            $stmt = $db->prepare("SELECT COUNT(*) as c FROM purchases WHERE invoice_number = ?");
            $stmt->execute([$candidate]);
            if ($stmt->fetch(PDO::FETCH_ASSOC)['c'] == 0) {
                return $candidate;
            }
        }
    }
    
    return $prefix . '-' . $date . '-' . substr((string)microtime(true), -6);
}

$predefined_med_categories = [
    'Antibiotics', 'Painkillers', 'Antipyretics', 'Antihistamines',
    'Antacids', 'Antivirals', 'Antifungals', 'Antimalarials',
    'Vitamins', 'Supplements', 'Respiratory', 'Cardiovascular',
    'Diabetes', 'Hypertension', 'Dermatological', 'Eye Drops',
    'Ear Drops', 'Injectables', 'IV Fluids', 'Other'
];

$predefined_equip_categories = [
    'Surgical Instruments', 'Diagnostic Tools', 'Lab Equipment',
    'Monitoring Devices', 'Sterilization Equipment', 'Patient Care',
    'IV Equipment', 'Wound Care', 'Orthopedic', 'Emergency',
    'Respiratory', 'Other'
];

$predefined_units = [
    'pcs' => 'Pieces (pcs)', 'tablets' => 'Tablets', 'capsules' => 'Capsules',
    'ml' => 'Milliliters (ml)', 'mg' => 'Milligrams (mg)', 'g' => 'Grams (g)',
    'bottle' => 'Bottle', 'box' => 'Box', 'strip' => 'Strip', 'vial' => 'Vial',
    'ampoule' => 'Ampoule', 'sachet' => 'Sachet', 'tube' => 'Tube', 'pack' => 'Pack',
    'set' => 'Set', 'roll' => 'Roll', 'pair' => 'Pair', 'kit' => 'Kit',
    'unit' => 'Unit', 'dozen' => 'Dozen', 'litre' => 'Litre (L)', 'bag' => 'Bag', 'carton' => 'Carton'
];

$message = '';
$message_type = '';

// ================================================================
// HANDLE POST ACTIONS
// ================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    if ($action === 'create_new_purchase') {
        $purchase_type = $_POST['purchase_type'] ?? 'medicine';
        $target_branch = (int)($_POST['target_branch'] ?? $manage_branch);
        if ($target_branch <= 0) $target_branch = $user_branch_id;
        
        $date = date('Ymd');
        $prefix = $purchase_type === 'medicine' ? 'INV-MED' : 'INV-EQP';
        $invoice_number = generateUniqueInvoiceNumber($db, $prefix, $date);
        
        $max_attempts = 10;
        $inserted = false;
        $new_purchase_id = null;
        
        for ($attempt = 0; $attempt < $max_attempts && !$inserted; $attempt++) {
            try {
                $stmt = $db->prepare("INSERT INTO purchases (invoice_number, purchase_type, created_by, created_by_name, branch_id, status, created_at) VALUES (?, ?, ?, ?, ?, 'IN_PROGRESS', NOW())");
                $stmt->execute([$invoice_number, $purchase_type, $user_id, $user_full_name, $target_branch]);
                $new_purchase_id = $db->lastInsertId();
                $inserted = true;
            } catch (PDOException $e) {
                if ($e->getCode() == 23000) {
                    usleep(100000);
                    $invoice_number = generateUniqueInvoiceNumber($db, $prefix, $date);
                } else { break; }
            }
        }
        
        if ($inserted && $new_purchase_id) {
            $_SESSION['purchase_message'] = "✅ New " . ucfirst($purchase_type) . " purchase created! Invoice: <strong>$invoice_number</strong>";
            $_SESSION['purchase_message_type'] = 'success';
            header('Location: purchases.php?id=' . $new_purchase_id . '&type=' . $purchase_type);
            exit;
        } else {
            $_SESSION['inventory_message'] = "❌ Failed to create purchase. Please try again.";
            $_SESSION['inventory_message_type'] = 'error';
            header('Location: inventory.php?branch=' . $selected_branch_id);
            exit;
        }
    }
    
    // ✅ V11: EDIT MEDICINE
    if ($action === 'edit_medicine') {
        $id = (int)($_POST['id'] ?? 0);
        $medication_name = trim($_POST['medication_name'] ?? '');
        $category = trim($_POST['category'] ?? '');
        if ($category === '__other__' && !empty($_POST['category_manual'])) $category = trim($_POST['category_manual']);
        if (empty($category)) $category = 'Other';
        
        $unit = trim($_POST['unit'] ?? 'pcs');
        if (empty($unit) && !empty($_POST['unit_manual'])) $unit = trim($_POST['unit_manual']);
        if (empty($unit)) $unit = 'pcs';
        
        $quantity = (int)($_POST['quantity'] ?? 0);
        $reorder_level = (int)($_POST['reorder_level'] ?? 10);
        $unit_cost = getMoney($_POST['unit_cost'] ?? 0);
        $selling_price = getMoney($_POST['selling_price'] ?? 0);
        $supplier = trim($_POST['supplier'] ?? '');
        $expiry_date = $_POST['expiry_date'] ?? '';
        $batch_number = trim($_POST['batch_number'] ?? '');
        $status = $_POST['status'] ?? 'active';
        $return_to_view = isset($_POST['return_to_view']) ? (int)$_POST['return_to_view'] : 0;
        
        $errors = [];
        if (empty($medication_name)) $errors[] = 'Medicine name is required';
        if ($quantity < 0) $errors[] = 'Quantity cannot be negative';
        if ($selling_price < 0) $errors[] = 'Selling price cannot be negative';
        if (!empty($expiry_date) && strtotime($expiry_date) < strtotime(date('Y-m-d'))) $errors[] = 'Expiry date cannot be in the past';
        
        if (empty($errors) && $id > 0) {
            try {
                $stmt = $db->prepare("SELECT branch_id FROM medications_inventory WHERE id = ?");
                $stmt->execute([$id]);
                $batch_row = $stmt->fetch(PDO::FETCH_ASSOC);
                $batch_branch = $batch_row['branch_id'] ?? $user_branch_id;
                
                $stmt = $db->prepare("UPDATE medications_inventory SET medication_name = ?, category = ?, unit = ?, quantity = ?, reorder_level = ?, unit_cost = ?, selling_price = ?, supplier = ?, expiry_date = ?, batch_number = ?, status = ?, updated_at = NOW() WHERE id = ?");
                $stmt->execute([$medication_name, $category, $unit, $quantity, $reorder_level, $unit_cost, $selling_price, $supplier, $expiry_date, $batch_number, $status, $id]);
                
                $batches_updated = updateAllBatchesReorderLevelAdmin($db, $medication_name, 'medicine', $batch_branch, $reorder_level);
                
                $msg = "✅ Medicine batch updated successfully!";
                if ($batches_updated > 0) {
                    $msg .= " Reorder level ya batches {$batches_updated} imebadilishwa kuwa <strong>{$reorder_level}</strong>.";
                }
                
                $_SESSION['inventory_message'] = $msg;
                $_SESSION['inventory_message_type'] = 'success';
                
                if ($return_to_view) {
                    $stmt = $db->prepare("SELECT MIN(id) as first_id FROM medications_inventory WHERE medication_name = ? AND branch_id = ? AND status != 'hidden'");
                    $stmt->execute([$medication_name, $batch_branch]);
                    $first = $stmt->fetch(PDO::FETCH_ASSOC);
                    $view_id = ($first && $first['first_id']) ? $first['first_id'] : $id;
                    header('Location: inventory.php?tab=medicines&view=' . $view_id . '&branch=' . $selected_branch_id);
                } else {
                    header('Location: inventory.php?tab=medicines&updated=1&branch=' . $selected_branch_id);
                }
                exit;
            } catch (Exception $e) { $message = "❌ Error: " . $e->getMessage(); $message_type = 'error'; }
        } else { $message = implode('<br>', $errors); $message_type = 'error'; }
    }
    
    // ✅ V11: EDIT EQUIPMENT
    if ($action === 'edit_equipment') {
        $id = (int)($_POST['id'] ?? 0);
        $equipment_name = trim($_POST['equipment_name'] ?? '');
        $category = trim($_POST['category'] ?? '');
        if ($category === '__other__' && !empty($_POST['category_manual'])) $category = trim($_POST['category_manual']);
        if (empty($category)) $category = 'Other';
        
        $unit = trim($_POST['unit'] ?? 'pcs');
        if (empty($unit) && !empty($_POST['unit_manual'])) $unit = trim($_POST['unit_manual']);
        if (empty($unit)) $unit = 'pcs';
        
        $quantity = (int)($_POST['quantity'] ?? 0);
        $reorder_level = (int)($_POST['reorder_level'] ?? 5);
        $unit_cost = getMoney($_POST['unit_cost'] ?? 0);
        $selling_price = getMoney($_POST['selling_price'] ?? 0);
        $supplier = trim($_POST['supplier'] ?? '');
        $expiry_date = $_POST['expiry_date'] ?? '';
        $batch_number = trim($_POST['batch_number'] ?? '');
        $status = $_POST['status'] ?? 'active';
        $return_to_view = isset($_POST['return_to_view']) ? (int)$_POST['return_to_view'] : 0;
        
        $errors = [];
        if (empty($equipment_name)) $errors[] = 'Equipment name is required';
        if ($quantity < 0) $errors[] = 'Quantity cannot be negative';
        if ($selling_price < 0) $errors[] = 'Selling price cannot be negative';
        
        if (empty($errors) && $id > 0) {
            try {
                $stmt = $db->prepare("SELECT branch_id FROM medical_equipment WHERE id = ?");
                $stmt->execute([$id]);
                $batch_row = $stmt->fetch(PDO::FETCH_ASSOC);
                $batch_branch = $batch_row['branch_id'] ?? $user_branch_id;
                
                $stmt = $db->prepare("UPDATE medical_equipment SET equipment_name = ?, category = ?, unit = ?, quantity = ?, reorder_level = ?, unit_cost = ?, selling_price = ?, supplier = ?, expiry_date = ?, batch_number = ?, status = ?, updated_at = NOW() WHERE id = ?");
                $stmt->execute([$equipment_name, $category, $unit, $quantity, $reorder_level, $unit_cost, $selling_price, $supplier, $expiry_date, $batch_number, $status, $id]);
                
                $batches_updated = updateAllBatchesReorderLevelAdmin($db, $equipment_name, 'equipment', $batch_branch, $reorder_level);
                
                $msg = "✅ Equipment batch updated successfully!";
                if ($batches_updated > 0) {
                    $msg .= " Reorder level ya batches {$batches_updated} imebadilishwa kuwa <strong>{$reorder_level}</strong>.";
                }
                
                $_SESSION['inventory_message'] = $msg;
                $_SESSION['inventory_message_type'] = 'success';
                
                if ($return_to_view) {
                    $stmt = $db->prepare("SELECT MIN(id) as first_id FROM medical_equipment WHERE equipment_name = ? AND branch_id = ? AND status != 'hidden'");
                    $stmt->execute([$equipment_name, $batch_branch]);
                    $first = $stmt->fetch(PDO::FETCH_ASSOC);
                    $view_id = ($first && $first['first_id']) ? $first['first_id'] : $id;
                    header('Location: inventory.php?tab=equipment&view=' . $view_id . '&branch=' . $selected_branch_id);
                } else {
                    header('Location: inventory.php?tab=equipment&updated=1&branch=' . $selected_branch_id);
                }
                exit;
            } catch (Exception $e) { $message = "❌ Error: " . $e->getMessage(); $message_type = 'error'; }
        } else { $message = implode('<br>', $errors); $message_type = 'error'; }
    }
    
    // ✅ V13: HIDE MEDICINE (not delete)
    if ($action === 'delete_medicine') {
        $id = (int)($_POST['id'] ?? 0);
        $confirmed = isset($_POST['confirmed']) ? (int)$_POST['confirmed'] : 0;
        $return_to_view = isset($_POST['return_to_view']) ? (int)$_POST['return_to_view'] : 0;
        
        if ($confirmed == 1 && $id > 0) {
            try {
                $stmt = $db->prepare("SELECT medication_name, branch_id FROM medications_inventory WHERE id = ?");
                $stmt->execute([$id]);
                $row = $stmt->fetch(PDO::FETCH_ASSOC);
                $med_name = $row['medication_name'] ?? '';
                $batch_branch = $row['branch_id'] ?? $user_branch_id;
                
                $stmt = $db->prepare("UPDATE medications_inventory SET status = 'hidden', quantity = 0, updated_at = NOW() WHERE id = ?");
                $stmt->execute([$id]);
                
                $_SESSION['inventory_message'] = "✅ Medicine batch hidden (not deleted).";
                $_SESSION['inventory_message_type'] = 'success';
                
                if ($return_to_view && !empty($med_name)) {
                    $stmt = $db->prepare("SELECT MIN(id) as first_id FROM medications_inventory WHERE medication_name = ? AND branch_id = ? AND status != 'hidden'");
                    $stmt->execute([$med_name, $batch_branch]);
                    $first = $stmt->fetch(PDO::FETCH_ASSOC);
                    if ($first && $first['first_id']) {
                        header('Location: inventory.php?tab=medicines&view=' . $first['first_id'] . '&branch=' . $selected_branch_id);
                        exit;
                    }
                }
                
                header('Location: inventory.php?tab=medicines&deleted=1&branch=' . $selected_branch_id);
                exit;
            } catch (Exception $e) { $message = "❌ Error: " . $e->getMessage(); $message_type = 'error'; }
        }
    }
    
    // ✅ V13: HIDE EQUIPMENT (not delete)
    if ($action === 'delete_equipment') {
        $id = (int)($_POST['id'] ?? 0);
        $confirmed = isset($_POST['confirmed']) ? (int)$_POST['confirmed'] : 0;
        $return_to_view = isset($_POST['return_to_view']) ? (int)$_POST['return_to_view'] : 0;
        
        if ($confirmed == 1 && $id > 0) {
            try {
                $stmt = $db->prepare("SELECT equipment_name, branch_id FROM medical_equipment WHERE id = ?");
                $stmt->execute([$id]);
                $row = $stmt->fetch(PDO::FETCH_ASSOC);
                $equip_name = $row['equipment_name'] ?? '';
                $batch_branch = $row['branch_id'] ?? $user_branch_id;
                
                $stmt = $db->prepare("UPDATE medical_equipment SET status = 'hidden', quantity = 0, updated_at = NOW() WHERE id = ?");
                $stmt->execute([$id]);
                
                $_SESSION['inventory_message'] = "✅ Equipment batch hidden (not deleted).";
                $_SESSION['inventory_message_type'] = 'success';
                
                if ($return_to_view && !empty($equip_name)) {
                    $stmt = $db->prepare("SELECT MIN(id) as first_id FROM medical_equipment WHERE equipment_name = ? AND branch_id = ? AND status != 'hidden'");
                    $stmt->execute([$equip_name, $batch_branch]);
                    $first = $stmt->fetch(PDO::FETCH_ASSOC);
                    if ($first && $first['first_id']) {
                        header('Location: inventory.php?tab=equipment&view=' . $first['first_id'] . '&branch=' . $selected_branch_id);
                        exit;
                    }
                }
                
                header('Location: inventory.php?tab=equipment&deleted=1&branch=' . $selected_branch_id);
                exit;
            } catch (Exception $e) { $message = "❌ Error: " . $e->getMessage(); $message_type = 'error'; }
        }
    }
    
    // ✅ V13: GET VIEW BATCHES DATA — inaonyesha batches ZOTE (hata hidden)
    if ($action === 'get_view_batches_data') {
        $id = (int)($_POST['id'] ?? 0);
        $view_type = $_POST['type'] ?? 'medicine';
        
        if ($id > 0) {
            if ($view_type === 'medicine') {
                $stmt = $db->prepare("SELECT medication_name, branch_id FROM medications_inventory WHERE id = ?");
                $stmt->execute([$id]);
                $main_row = $stmt->fetch(PDO::FETCH_ASSOC);
                
                if ($main_row) {
                    $med_name = $main_row['medication_name'];
                    $branch_id = $main_row['branch_id'];
                    
                    $stmt = $db->prepare("
                        SELECT m.*, u.full_name as added_by_full_name
                        FROM medications_inventory m
                        LEFT JOIN users u ON m.added_by = u.id
                        WHERE m.medication_name = ? AND m.branch_id = ?
                        ORDER BY 
                            CASE WHEN m.status = 'hidden' THEN 1 ELSE 0 END ASC,
                            m.expiry_date ASC, m.id ASC
                    ");
                    $stmt->execute([$med_name, $branch_id]);
                    $batches = $stmt->fetchAll(PDO::FETCH_ASSOC);
                    
                    $single_reorder = 0;
                    foreach ($batches as $b) {
                        if ((int)$b['reorder_level'] > 0) {
                            $single_reorder = (int)$b['reorder_level'];
                            break;
                        }
                    }
                    
                    $total_qty = 0;
                    foreach ($batches as $b) {
                        $is_expired = (!empty($b['expiry_date']) && $b['expiry_date'] !== '0000-00-00' && strtotime($b['expiry_date']) < strtotime('today'));
                        if ($b['status'] === 'active' && !$is_expired) {
                            $total_qty += (int)$b['quantity'];
                        }
                    }
                    
                    ?>
                    <div style="padding:4px;">
                        <div style="background:#F0F9FF;border:2px solid #0B5ED7;border-radius:10px;padding:12px 16px;margin-bottom:16px;">
                            <div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:10px;">
                                <div>
                                    <div style="font-size:0.6rem;color:#64748B;text-transform:uppercase;font-weight:700;">Item Name</div>
                                    <div style="font-size:0.95rem;font-weight:700;color:#0F172A;margin-top:2px;"><?= htmlspecialchars($med_name) ?></div>
                                </div>
                                <div>
                                    <div style="font-size:0.6rem;color:#64748B;text-transform:uppercase;font-weight:700;">Total Active Qty</div>
                                    <div style="font-size:0.95rem;font-weight:700;color:#059669;margin-top:2px;"><?= number_format($total_qty) ?> units</div>
                                </div>
                                <div>
                                    <div style="font-size:0.6rem;color:#64748B;text-transform:uppercase;font-weight:700;">Reorder Level (Shared)</div>
                                    <div style="font-size:0.95rem;font-weight:700;color:#D97706;margin-top:2px;"><?= $single_reorder ?></div>
                                </div>
                            </div>
                        </div>
                        
                        <h4 style="font-size:0.9rem;font-weight:700;margin-bottom:10px;display:flex;align-items:center;gap:8px;">
                            <i class="fas fa-layer-group" style="color:#0B5ED7;"></i>
                            All Batches (<?= count($batches) ?>)
                            <span style="font-size:0.65rem;color:#64748B;font-weight:500;">(zero-qty batches marked as HIDDEN, not deleted)</span>
                        </h4>
                        
                        <div style="overflow-x:auto;border-radius:10px;border:2px solid #E2E8F0;">
                            <table style="width:100%;border-collapse:collapse;font-size:0.8rem;">
                                <thead>
                                    <tr style="background:linear-gradient(135deg,#0B5ED7,#0A4CA8);color:white;">
                                        <th style="padding:10px 8px;font-size:0.65rem;text-transform:uppercase;text-align:center;">#</th>
                                        <th style="padding:10px 8px;font-size:0.65rem;text-transform:uppercase;text-align:left;">Batch No</th>
                                        <th style="padding:10px 8px;font-size:0.65rem;text-transform:uppercase;text-align:center;">Qty</th>
                                        <th style="padding:10px 8px;font-size:0.65rem;text-transform:uppercase;text-align:center;">Expiry</th>
                                        <th style="padding:10px 8px;font-size:0.65rem;text-transform:uppercase;text-align:center;">Status</th>
                                        <th style="padding:10px 8px;font-size:0.65rem;text-transform:uppercase;text-align:center;">Buy Price</th>
                                        <th style="padding:10px 8px;font-size:0.65rem;text-transform:uppercase;text-align:center;">Sell Price</th>
                                        <th style="padding:10px 8px;font-size:0.65rem;text-transform:uppercase;text-align:left;">Supplier</th>
                                        <th style="padding:10px 8px;font-size:0.65rem;text-transform:uppercase;text-align:left;">Added By</th>
                                        <th style="padding:10px 8px;font-size:0.65rem;text-transform:uppercase;text-align:center;">Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php $bIdx = 1; ?>
                                    <?php foreach ($batches as $batch): ?>
                                        <?php
                                            $bqty = (int)$batch['quantity'];
                                            $bexpiry = $batch['expiry_date'] ?? '';
                                            $bstatus = $batch['status'] ?? 'inactive';
                                            $bis_expired = (!empty($bexpiry) && $bexpiry !== '0000-00-00' && strtotime($bexpiry) < strtotime('today'));
                                            $bvalid = ($bqty > 0 && $bstatus === 'active' && !$bis_expired);
                                            $bis_hidden = ($bstatus === 'hidden');
                                            $expiring = (!$bis_expired && !empty($bexpiry) && $bexpiry !== '0000-00-00' && strtotime($bexpiry) <= strtotime('+30 days'));
                                        ?>
                                        <tr style="border-bottom:1px solid #E2E8F0;<?= $bis_hidden ? 'background:#F9FAFB;opacity:0.75;' : '' ?>">
                                            <td style="padding:10px 8px;font-weight:700;color:#64748B;text-align:center;"><?= $bIdx++ ?></td>
                                            <td style="padding:10px 8px;">
                                                <span style="background:#E8F0FE;color:#0B5ED7;padding:3px 10px;border-radius:8px;font-weight:700;font-size:0.72rem;font-family:'JetBrains Mono',monospace;">
                                                    <?= htmlspecialchars($batch['batch_number'] ?? 'N/A') ?>
                                                </span>
                                            </td>
                                            <td style="padding:10px 8px;text-align:center;font-weight:700;color:#0B5ED7;"><?= number_format($bqty) ?></td>
                                            <td style="padding:10px 8px;text-align:center;">
                                                <?php if (!empty($bexpiry) && $bexpiry !== '0000-00-00'): ?>
                                                    <span style="padding:3px 10px;border-radius:12px;font-size:0.7rem;font-weight:700;<?= $bis_expired ? 'background:#FEE2E2;color:#DC2626;' : ($expiring ? 'background:#E8F0FE;color:#0B5ED7;' : 'background:#D1FAE5;color:#059669;') ?>">
                                                        <?= date('d/m/Y', strtotime($bexpiry)) ?>
                                                    </span>
                                                <?php else: ?>
                                                    <span style="background:#E2E8F0;color:#94A3B8;padding:3px 10px;border-radius:12px;font-size:0.7rem;font-weight:700;">
                                                        <i class="fas fa-infinity"></i> None
                                                    </span>
                                                <?php endif; ?>
                                            </td>
                                            <td style="padding:10px 8px;text-align:center;">
                                                <?php if ($bis_hidden): ?>
                                                    <span style="padding:3px 10px;border-radius:12px;font-size:0.65rem;font-weight:700;text-transform:uppercase;background:#F3F4F6;color:#6B7280;border:1px solid rgba(107,114,128,0.3);">
                                                        <i class="fas fa-eye-slash"></i> Hidden
                                                    </span>
                                                <?php else: ?>
                                                    <span style="padding:3px 10px;border-radius:12px;font-size:0.65rem;font-weight:700;text-transform:uppercase;<?= $bvalid ? 'background:#D1FAE5;color:#059669;' : 'background:#FEE2E2;color:#DC2626;' ?>">
                                                        <i class="fas <?= $bvalid ? 'fa-circle-check' : 'fa-circle-xmark' ?>"></i>
                                                        <?= $bvalid ? 'Valid' : ($bis_expired ? 'Expired' : 'Inactive') ?>
                                                    </span>
                                                <?php endif; ?>
                                            </td>
                                            <td style="padding:10px 8px;text-align:center;color:#DC2626;font-weight:700;">TSh <?= number_format($batch['unit_cost'] ?? 0) ?></td>
                                            <td style="padding:10px 8px;text-align:center;color:#059669;font-weight:700;">TSh <?= number_format($batch['selling_price'] ?? 0) ?></td>
                                            <td style="padding:10px 8px;font-size:0.75rem;color:#475569;"><?= htmlspecialchars($batch['supplier'] ?? '—') ?></td>
                                            <td style="padding:10px 8px;">
                                                <span style="background:#EDE9FE;color:#7C3AED;padding:2px 8px;border-radius:10px;font-size:0.65rem;font-weight:600;">
                                                    <i class="fas fa-user-circle"></i>
                                                    <?= htmlspecialchars($batch['added_by_full_name'] ?? $batch['added_by_name'] ?? 'System') ?>
                                                </span>
                                            </td>
                                            <td style="padding:10px 8px;text-align:center;">
                                                <div style="display:flex;gap:4px;justify-content:center;">
                                                    <?php if (!$bis_hidden): ?>
                                                        <button onclick="openEditFromView(<?= $batch['id'] ?>, 'medicine')" 
                                                                style="padding:5px 10px;border-radius:6px;font-size:0.65rem;font-weight:700;border:none;cursor:pointer;color:white;background:linear-gradient(135deg,#D97706,#B45309);display:inline-flex;align-items:center;gap:3px;height:26px;"
                                                                title="Edit batch">
                                                            <i class="fas fa-edit"></i> Edit
                                                        </button>
                                                        <button onclick="openDeleteFromView(<?= $batch['id'] ?>, '<?= htmlspecialchars(addslashes($med_name)) ?>', 'medicine')" 
                                                                style="padding:5px 10px;border-radius:6px;font-size:0.65rem;font-weight:700;border:none;cursor:pointer;color:white;background:linear-gradient(135deg,#6B7280,#4B5563);display:inline-flex;align-items:center;gap:3px;height:26px;"
                                                                title="Hide batch">
                                                            <i class="fas fa-eye-slash"></i> Hide
                                                        </button>
                                                    <?php else: ?>
                                                        <span style="font-size:0.65rem;color:#94A3B8;font-style:italic;">Hidden</span>
                                                    <?php endif; ?>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                    <?php
                }
            } else {
                $stmt = $db->prepare("SELECT equipment_name, branch_id FROM medical_equipment WHERE id = ?");
                $stmt->execute([$id]);
                $main_row = $stmt->fetch(PDO::FETCH_ASSOC);
                
                if ($main_row) {
                    $equip_name = $main_row['equipment_name'];
                    $branch_id = $main_row['branch_id'];
                    
                    $stmt = $db->prepare("
                        SELECT e.*, u.full_name as added_by_full_name
                        FROM medical_equipment e
                        LEFT JOIN users u ON e.added_by = u.id
                        WHERE e.equipment_name = ? AND e.branch_id = ?
                        ORDER BY 
                            CASE WHEN e.status = 'hidden' THEN 1 ELSE 0 END ASC,
                            e.expiry_date ASC, e.id ASC
                    ");
                    $stmt->execute([$equip_name, $branch_id]);
                    $batches = $stmt->fetchAll(PDO::FETCH_ASSOC);
                    
                    $single_reorder = 0;
                    foreach ($batches as $b) {
                        if ((int)$b['reorder_level'] > 0) {
                            $single_reorder = (int)$b['reorder_level'];
                            break;
                        }
                    }
                    
                    $total_qty = 0;
                    foreach ($batches as $b) {
                        $is_expired = (!empty($b['expiry_date']) && $b['expiry_date'] !== '0000-00-00' && strtotime($b['expiry_date']) < strtotime('today'));
                        if ($b['status'] === 'active' && !$is_expired) {
                            $total_qty += (int)$b['quantity'];
                        }
                    }
                    
                    ?>
                    <div style="padding:4px;">
                        <div style="background:#F5F3FF;border:2px solid #7C3AED;border-radius:10px;padding:12px 16px;margin-bottom:16px;">
                            <div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:10px;">
                                <div>
                                    <div style="font-size:0.6rem;color:#64748B;text-transform:uppercase;font-weight:700;">Item Name</div>
                                    <div style="font-size:0.95rem;font-weight:700;color:#0F172A;margin-top:2px;"><?= htmlspecialchars($equip_name) ?></div>
                                </div>
                                <div>
                                    <div style="font-size:0.6rem;color:#64748B;text-transform:uppercase;font-weight:700;">Total Active Qty</div>
                                    <div style="font-size:0.95rem;font-weight:700;color:#059669;margin-top:2px;"><?= number_format($total_qty) ?> units</div>
                                </div>
                                <div>
                                    <div style="font-size:0.6rem;color:#64748B;text-transform:uppercase;font-weight:700;">Reorder Level (Shared)</div>
                                    <div style="font-size:0.95rem;font-weight:700;color:#D97706;margin-top:2px;"><?= $single_reorder ?></div>
                                </div>
                            </div>
                        </div>
                        
                        <h4 style="font-size:0.9rem;font-weight:700;margin-bottom:10px;display:flex;align-items:center;gap:8px;">
                            <i class="fas fa-layer-group" style="color:#7C3AED;"></i>
                            All Batches (<?= count($batches) ?>)
                            <span style="font-size:0.65rem;color:#64748B;font-weight:500;">(zero-qty batches marked as HIDDEN, not deleted)</span>
                        </h4>
                        
                        <div style="overflow-x:auto;border-radius:10px;border:2px solid #E2E8F0;">
                            <table style="width:100%;border-collapse:collapse;font-size:0.8rem;">
                                <thead>
                                    <tr style="background:linear-gradient(135deg,#7C3AED,#5B21B6);color:white;">
                                        <th style="padding:10px 8px;font-size:0.65rem;text-transform:uppercase;text-align:center;">#</th>
                                        <th style="padding:10px 8px;font-size:0.65rem;text-transform:uppercase;text-align:left;">Batch No</th>
                                        <th style="padding:10px 8px;font-size:0.65rem;text-transform:uppercase;text-align:center;">Qty</th>
                                        <th style="padding:10px 8px;font-size:0.65rem;text-transform:uppercase;text-align:center;">Expiry</th>
                                        <th style="padding:10px 8px;font-size:0.65rem;text-transform:uppercase;text-align:center;">Status</th>
                                        <th style="padding:10px 8px;font-size:0.65rem;text-transform:uppercase;text-align:center;">Buy Price</th>
                                        <th style="padding:10px 8px;font-size:0.65rem;text-transform:uppercase;text-align:center;">Sell Price</th>
                                        <th style="padding:10px 8px;font-size:0.65rem;text-transform:uppercase;text-align:left;">Supplier</th>
                                        <th style="padding:10px 8px;font-size:0.65rem;text-transform:uppercase;text-align:left;">Added By</th>
                                        <th style="padding:10px 8px;font-size:0.65rem;text-transform:uppercase;text-align:center;">Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php $bIdx = 1; ?>
                                    <?php foreach ($batches as $batch): ?>
                                        <?php
                                            $bqty = (int)$batch['quantity'];
                                            $bexpiry = $batch['expiry_date'] ?? '';
                                            $bstatus = $batch['status'] ?? 'inactive';
                                            $bis_expired = (!empty($bexpiry) && $bexpiry !== '0000-00-00' && strtotime($bexpiry) < strtotime('today'));
                                            $bvalid = ($bqty > 0 && $bstatus === 'active' && !$bis_expired);
                                            $bis_hidden = ($bstatus === 'hidden');
                                            $expiring = (!$bis_expired && !empty($bexpiry) && $bexpiry !== '0000-00-00' && strtotime($bexpiry) <= strtotime('+30 days'));
                                        ?>
                                        <tr style="border-bottom:1px solid #E2E8F0;<?= $bis_hidden ? 'background:#F9FAFB;opacity:0.75;' : '' ?>">
                                            <td style="padding:10px 8px;font-weight:700;color:#64748B;text-align:center;"><?= $bIdx++ ?></td>
                                            <td style="padding:10px 8px;">
                                                <span style="background:#EDE9FE;color:#7C3AED;padding:3px 10px;border-radius:8px;font-weight:700;font-size:0.72rem;font-family:'JetBrains Mono',monospace;">
                                                    <?= htmlspecialchars($batch['batch_number'] ?? 'N/A') ?>
                                                </span>
                                            </td>
                                            <td style="padding:10px 8px;text-align:center;font-weight:700;color:#7C3AED;"><?= number_format($bqty) ?></td>
                                            <td style="padding:10px 8px;text-align:center;">
                                                <?php if (!empty($bexpiry) && $bexpiry !== '0000-00-00'): ?>
                                                    <span style="padding:3px 10px;border-radius:12px;font-size:0.7rem;font-weight:700;<?= $bis_expired ? 'background:#FEE2E2;color:#DC2626;' : ($expiring ? 'background:#E8F0FE;color:#0B5ED7;' : 'background:#D1FAE5;color:#059669;') ?>">
                                                        <?= date('d/m/Y', strtotime($bexpiry)) ?>
                                                    </span>
                                                <?php else: ?>
                                                    <span style="background:#E2E8F0;color:#94A3B8;padding:3px 10px;border-radius:12px;font-size:0.7rem;font-weight:700;">
                                                        <i class="fas fa-infinity"></i> None
                                                    </span>
                                                <?php endif; ?>
                                            </td>
                                            <td style="padding:10px 8px;text-align:center;">
                                                <?php if ($bis_hidden): ?>
                                                    <span style="padding:3px 10px;border-radius:12px;font-size:0.65rem;font-weight:700;text-transform:uppercase;background:#F3F4F6;color:#6B7280;border:1px solid rgba(107,114,128,0.3);">
                                                        <i class="fas fa-eye-slash"></i> Hidden
                                                    </span>
                                                <?php else: ?>
                                                    <span style="padding:3px 10px;border-radius:12px;font-size:0.65rem;font-weight:700;text-transform:uppercase;<?= $bvalid ? 'background:#D1FAE5;color:#059669;' : 'background:#FEE2E2;color:#DC2626;' ?>">
                                                        <i class="fas <?= $bvalid ? 'fa-circle-check' : 'fa-circle-xmark' ?>"></i>
                                                        <?= $bvalid ? 'Valid' : ($bis_expired ? 'Expired' : 'Inactive') ?>
                                                    </span>
                                                <?php endif; ?>
                                            </td>
                                            <td style="padding:10px 8px;text-align:center;color:#DC2626;font-weight:700;">TSh <?= number_format($batch['unit_cost'] ?? 0) ?></td>
                                            <td style="padding:10px 8px;text-align:center;color:#059669;font-weight:700;">TSh <?= number_format($batch['selling_price'] ?? 0) ?></td>
                                            <td style="padding:10px 8px;font-size:0.75rem;color:#475569;"><?= htmlspecialchars($batch['supplier'] ?? '—') ?></td>
                                            <td style="padding:10px 8px;">
                                                <span style="background:#EDE9FE;color:#7C3AED;padding:2px 8px;border-radius:10px;font-size:0.65rem;font-weight:600;">
                                                    <i class="fas fa-user-circle"></i>
                                                    <?= htmlspecialchars($batch['added_by_full_name'] ?? $batch['added_by_name'] ?? 'System') ?>
                                                </span>
                                            </td>
                                            <td style="padding:10px 8px;text-align:center;">
                                                <div style="display:flex;gap:4px;justify-content:center;">
                                                    <?php if (!$bis_hidden): ?>
                                                        <button onclick="openEditFromView(<?= $batch['id'] ?>, 'equipment')" 
                                                                style="padding:5px 10px;border-radius:6px;font-size:0.65rem;font-weight:700;border:none;cursor:pointer;color:white;background:linear-gradient(135deg,#D97706,#B45309);display:inline-flex;align-items:center;gap:3px;height:26px;"
                                                                title="Edit batch">
                                                            <i class="fas fa-edit"></i> Edit
                                                        </button>
                                                        <button onclick="openDeleteFromView(<?= $batch['id'] ?>, '<?= htmlspecialchars(addslashes($equip_name)) ?>', 'equipment')" 
                                                                style="padding:5px 10px;border-radius:6px;font-size:0.65rem;font-weight:700;border:none;cursor:pointer;color:white;background:linear-gradient(135deg,#6B7280,#4B5563);display:inline-flex;align-items:center;gap:3px;height:26px;"
                                                                title="Hide batch">
                                                            <i class="fas fa-eye-slash"></i> Hide
                                                        </button>
                                                    <?php else: ?>
                                                        <span style="font-size:0.65rem;color:#94A3B8;font-style:italic;">Hidden</span>
                                                    <?php endif; ?>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                    <?php
                }
            }
        }
        exit;
    }
    
    // GET EDIT DATA (kwa modal ya edit)
    if ($action === 'get_edit_medicine_data') {
        $id = (int)($_POST['id'] ?? 0);
        $from_view = isset($_POST['from_view']) ? (int)$_POST['from_view'] : 0;
        
        if ($id > 0) {
            $stmt = $db->prepare("SELECT * FROM medications_inventory WHERE id = ?");
            $stmt->execute([$id]);
            $edit_data = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($edit_data) {
                $category_val = $edit_data['category'] ?? '';
                $is_custom_category = !in_array($category_val, $predefined_med_categories) && !empty($category_val) && $category_val !== 'Other';
                $unit_val = $edit_data['unit'] ?? 'pcs';
                $is_custom_unit = !array_key_exists($unit_val, $predefined_units);
                ?>
                <form method="POST" action="" class="edit-form">
                    <input type="hidden" name="action" value="edit_medicine">
                    <input type="hidden" name="id" value="<?= $edit_data['id'] ?>">
                    <input type="hidden" name="return_to_view" value="<?= $from_view ?>">
                    <div class="form-grid">
                        <div class="full-width form-row">
                            <label class="form-label">Medicine Name <span class="required">*</span></label>
                            <input type="text" name="medication_name" class="form-control" value="<?= htmlspecialchars($edit_data['medication_name']) ?>" required>
                        </div>
                        <div class="form-row">
                            <label class="form-label">Category <span class="required">*</span></label>
                            <div class="category-input-group">
                                <select name="category" id="editCategorySelect" class="form-control" required>
                                    <option value="">Select</option>
                                    <?php foreach ($predefined_med_categories as $cat): ?>
                                        <option value="<?= htmlspecialchars($cat) ?>" <?= $category_val == $cat ? 'selected' : '' ?>><?= htmlspecialchars($cat) ?></option>
                                    <?php endforeach; ?>
                                    <option value="__other__" <?= $is_custom_category ? 'selected' : '' ?>>+ Other</option>
                                </select>
                                <input type="text" name="category_manual" id="editCategoryManual" class="form-control" placeholder="Custom..." style="display:<?= $is_custom_category ? 'block' : 'none' ?>;" value="<?= $is_custom_category ? htmlspecialchars($category_val) : '' ?>">
                                <button type="button" class="btn-toggle" onclick="toggleCategoryEdit()"><i class="fas fa-edit"></i> Manual</button>
                            </div>
                        </div>
                        <div class="form-row">
                            <label class="form-label">Unit <span class="required">*</span></label>
                            <div class="unit-input-group">
                                <select name="unit" id="editUnitSelect" class="form-control" required>
                                    <option value="">Select Unit</option>
                                    <?php foreach ($predefined_units as $unit_key => $unit_label): ?>
                                        <option value="<?= htmlspecialchars($unit_key) ?>" <?= $unit_val == $unit_key ? 'selected' : '' ?>><?= htmlspecialchars($unit_label) ?></option>
                                    <?php endforeach; ?>
                                    <option value="__other__" <?= $is_custom_unit ? 'selected' : '' ?>>+ Other (Manual)</option>
                                </select>
                                <input type="text" name="unit_manual" id="editUnitManual" class="form-control" placeholder="Custom unit..." style="display:<?= $is_custom_unit ? 'block' : 'none' ?>;" value="<?= $is_custom_unit ? htmlspecialchars($unit_val) : '' ?>">
                                <button type="button" class="btn-toggle" onclick="toggleUnitEdit()"><i class="fas fa-edit"></i> Manual</button>
                            </div>
                        </div>
                        <div class="form-row">
                            <label class="form-label">Quantity <span class="required">*</span></label>
                            <input type="text" name="quantity" class="form-control numeric-only" value="<?= $edit_data['quantity'] ?>" inputmode="numeric" pattern="[0-9]*" required autocomplete="off">
                        </div>
                        <div class="form-row">
                            <label class="form-label">
                                Reorder Level
                                <span style="color:#D97706;font-size:0.65rem;display:block;margin-top:2px;">
                                    <i class="fas fa-info-circle"></i> Ukibadilisha, batches ZOTE zitabadilika
                                </span>
                            </label>
                            <input type="text" name="reorder_level" class="form-control numeric-only" value="<?= $edit_data['reorder_level'] ?>" inputmode="numeric" pattern="[0-9]*" autocomplete="off" style="background:#FFFBEB;border-color:#D97706;color:#92400E;font-weight:700;">
                        </div>
                        <div class="form-row">
                            <label class="form-label">Buying Price</label>
                            <input type="text" name="unit_cost" class="form-control money-input" value="<?= number_format($edit_data['unit_cost'] ?? 0, 0) ?>">
                        </div>
                        <div class="form-row">
                            <label class="form-label">Selling Price <span class="required">*</span></label>
                            <input type="text" name="selling_price" class="form-control money-input" value="<?= number_format($edit_data['selling_price'] ?? 0, 0) ?>" required>
                        </div>
                        <div class="form-row">
                            <label class="form-label">Supplier</label>
                            <input type="text" name="supplier" class="form-control" value="<?= htmlspecialchars($edit_data['supplier'] ?? '') ?>">
                        </div>
                        <div class="form-row">
                            <label class="form-label">Expiry Date</label>
                            <input type="date" name="expiry_date" class="form-control" value="<?= $edit_data['expiry_date'] && $edit_data['expiry_date'] !== '0000-00-00' ? $edit_data['expiry_date'] : '' ?>">
                        </div>
                        <div class="full-width form-row">
                            <label class="form-label">Batch Number</label>
                            <input type="text" name="batch_number" class="form-control" value="<?= htmlspecialchars($edit_data['batch_number'] ?? '') ?>">
                        </div>
                        <div class="form-row">
                            <label class="form-label">Status</label>
                            <select name="status" class="form-control">
                                <option value="active" <?= $edit_data['status'] == 'active' ? 'selected' : '' ?>>Active</option>
                                <option value="inactive" <?= $edit_data['status'] == 'inactive' ? 'selected' : '' ?>>Inactive</option>
                                <option value="hidden" <?= $edit_data['status'] == 'hidden' ? 'selected' : '' ?>>Hidden</option>
                            </select>
                        </div>
                    </div>
                    <div class="form-actions">
                        <button type="submit" class="btn-save"><i class="fas fa-save"></i> Update Batch</button>
                        <button type="button" class="btn-cancel" onclick="closeModal('editModal')"><i class="fas fa-times"></i> Cancel</button>
                    </div>
                </form>
                <?php exit;
            }
        }
        exit;
    }
    
    if ($action === 'get_edit_equipment_data') {
        $id = (int)($_POST['id'] ?? 0);
        $from_view = isset($_POST['from_view']) ? (int)$_POST['from_view'] : 0;
        
        if ($id > 0) {
            $stmt = $db->prepare("SELECT * FROM medical_equipment WHERE id = ?");
            $stmt->execute([$id]);
            $edit_data = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($edit_data) {
                $category_val = $edit_data['category'] ?? '';
                $is_custom_category = !in_array($category_val, $predefined_equip_categories) && !empty($category_val) && $category_val !== 'Other';
                $unit_val = $edit_data['unit'] ?? 'pcs';
                $is_custom_unit = !array_key_exists($unit_val, $predefined_units);
                ?>
                <form method="POST" action="" class="edit-form">
                    <input type="hidden" name="action" value="edit_equipment">
                    <input type="hidden" name="id" value="<?= $edit_data['id'] ?>">
                    <input type="hidden" name="return_to_view" value="<?= $from_view ?>">
                    <div class="form-grid">
                        <div class="full-width form-row">
                            <label class="form-label">Equipment Name <span class="required">*</span></label>
                            <input type="text" name="equipment_name" class="form-control" value="<?= htmlspecialchars($edit_data['equipment_name']) ?>" required>
                        </div>
                        <div class="form-row">
                            <label class="form-label">Category <span class="required">*</span></label>
                            <div class="category-input-group">
                                <select name="category" id="editEquipCategorySelect" class="form-control" required>
                                    <option value="">Select</option>
                                    <?php foreach ($predefined_equip_categories as $cat): ?>
                                        <option value="<?= htmlspecialchars($cat) ?>" <?= $category_val == $cat ? 'selected' : '' ?>><?= htmlspecialchars($cat) ?></option>
                                    <?php endforeach; ?>
                                    <option value="__other__" <?= $is_custom_category ? 'selected' : '' ?>>+ Other</option>
                                </select>
                                <input type="text" name="category_manual" id="editEquipCategoryManual" class="form-control" placeholder="Custom..." style="display:<?= $is_custom_category ? 'block' : 'none' ?>;" value="<?= $is_custom_category ? htmlspecialchars($category_val) : '' ?>">
                                <button type="button" class="btn-toggle" onclick="toggleEquipCategoryEdit()"><i class="fas fa-edit"></i> Manual</button>
                            </div>
                        </div>
                        <div class="form-row">
                            <label class="form-label">Unit <span class="required">*</span></label>
                            <div class="unit-input-group">
                                <select name="unit" id="editEquipUnitSelect" class="form-control" required>
                                    <option value="">Select Unit</option>
                                    <?php foreach ($predefined_units as $unit_key => $unit_label): ?>
                                        <option value="<?= htmlspecialchars($unit_key) ?>" <?= $unit_val == $unit_key ? 'selected' : '' ?>><?= htmlspecialchars($unit_label) ?></option>
                                    <?php endforeach; ?>
                                    <option value="__other__" <?= $is_custom_unit ? 'selected' : '' ?>>+ Other (Manual)</option>
                                </select>
                                <input type="text" name="unit_manual" id="editEquipUnitManual" class="form-control" placeholder="Custom unit..." style="display:<?= $is_custom_unit ? 'block' : 'none' ?>;" value="<?= $is_custom_unit ? htmlspecialchars($unit_val) : '' ?>">
                                <button type="button" class="btn-toggle" onclick="toggleEquipUnitEdit()"><i class="fas fa-edit"></i> Manual</button>
                            </div>
                        </div>
                        <div class="form-row">
                            <label class="form-label">Quantity <span class="required">*</span></label>
                            <input type="text" name="quantity" class="form-control numeric-only" value="<?= $edit_data['quantity'] ?>" inputmode="numeric" pattern="[0-9]*" required autocomplete="off">
                        </div>
                        <div class="form-row">
                            <label class="form-label">
                                Reorder Level
                                <span style="color:#D97706;font-size:0.65rem;display:block;margin-top:2px;">
                                    <i class="fas fa-info-circle"></i> Ukibadilisha, batches ZOTE zitabadilika
                                </span>
                            </label>
                            <input type="text" name="reorder_level" class="form-control numeric-only" value="<?= $edit_data['reorder_level'] ?>" inputmode="numeric" pattern="[0-9]*" autocomplete="off" style="background:#FFFBEB;border-color:#D97706;color:#92400E;font-weight:700;">
                        </div>
                        <div class="form-row">
                            <label class="form-label">Buying Price</label>
                            <input type="text" name="unit_cost" class="form-control money-input" value="<?= number_format($edit_data['unit_cost'] ?? 0, 0) ?>">
                        </div>
                        <div class="form-row">
                            <label class="form-label">Selling Price <span class="required">*</span></label>
                            <input type="text" name="selling_price" class="form-control money-input" value="<?= number_format($edit_data['selling_price'] ?? 0, 0) ?>" required>
                        </div>
                        <div class="form-row">
                            <label class="form-label">Supplier</label>
                            <input type="text" name="supplier" class="form-control" value="<?= htmlspecialchars($edit_data['supplier'] ?? '') ?>">
                        </div>
                        <div class="form-row">
                            <label class="form-label">Expiry Date</label>
                            <input type="date" name="expiry_date" class="form-control" value="<?= $edit_data['expiry_date'] && $edit_data['expiry_date'] !== '0000-00-00' ? $edit_data['expiry_date'] : '' ?>">
                        </div>
                        <div class="full-width form-row">
                            <label class="form-label">Batch Number</label>
                            <input type="text" name="batch_number" class="form-control" value="<?= htmlspecialchars($edit_data['batch_number'] ?? '') ?>">
                        </div>
                        <div class="form-row">
                            <label class="form-label">Status</label>
                            <select name="status" class="form-control">
                                <option value="active" <?= $edit_data['status'] == 'active' ? 'selected' : '' ?>>Active</option>
                                <option value="inactive" <?= $edit_data['status'] == 'inactive' ? 'selected' : '' ?>>Inactive</option>
                                <option value="hidden" <?= $edit_data['status'] == 'hidden' ? 'selected' : '' ?>>Hidden</option>
                            </select>
                        </div>
                    </div>
                    <div class="form-actions">
                        <button type="submit" class="btn-save"><i class="fas fa-save"></i> Update Batch</button>
                        <button type="button" class="btn-cancel" onclick="closeModal('editModal')"><i class="fas fa-times"></i> Cancel</button>
                    </div>
                </form>
                <?php exit;
            }
        }
        exit;
    }
}

if (isset($_SESSION['inventory_message'])) {
    $message = $_SESSION['inventory_message'];
    $message_type = $_SESSION['inventory_message_type'] ?? 'success';
    unset($_SESSION['inventory_message']);
    unset($_SESSION['inventory_message_type']);
}

// ================================================================
// VIEW ID (kwa modal ya view kufunguka automatically)
// ================================================================
$auto_view_id = isset($_GET['view']) ? (int)$_GET['view'] : 0;
$auto_view_type = isset($_GET['view_type']) ? $_GET['view_type'] : 'medicine';

// ================================================================
// HANDLE "MANAGE" PAGE
// ================================================================
$show_manage_purchases = false;
$manage_type = 'medicine';
$manage_branch_name = 'Branch';
$manage_purchases = [];

if (isset($_GET['manage']) && in_array($_GET['manage'], ['medicine', 'equipment'])) {
    $show_manage_purchases = true;
    $manage_type = $_GET['manage'];
    
    if (isset($_GET['target_branch']) && is_numeric($_GET['target_branch'])) {
        $manage_branch = (int)$_GET['target_branch'];
    } else {
        $manage_branch = $filter_by_branch ? $filter_branch_id : $user_branch_id;
    }
    
    try {
        $stmt = $db->prepare("
            SELECT p.id, p.invoice_number, p.purchase_type, p.created_by, p.created_by_name,
                   p.total_items, p.total_quantity, p.total_buying_cost, p.total_selling_value,
                   p.created_at, u.full_name as creator_full_name, b.name as branch_name
            FROM purchases p
            LEFT JOIN users u ON p.created_by = u.id
            LEFT JOIN branches b ON p.branch_id = b.id
            WHERE p.status = 'IN_PROGRESS' 
            AND p.purchase_type = ? 
            AND p.branch_id = ?
            ORDER BY p.created_at DESC
        ");
        $stmt->execute([$manage_type, $manage_branch]);
        $manage_purchases = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (Exception $e) {}
    
    try {
        $stmt = $db->prepare("SELECT name FROM branches WHERE id = ?");
        $stmt->execute([$manage_branch]);
        $b_row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($b_row) $manage_branch_name = $b_row['name'];
    } catch (Exception $e) {}
}

$active_tab = isset($_GET['tab']) ? $_GET['tab'] : 'medicines';
$category_filter = isset($_GET['category']) ? trim($_GET['category']) : '';
$status_filter = isset($_GET['status']) ? trim($_GET['status']) : 'all';
$stock_filter = isset($_GET['stock']) ? trim($_GET['stock']) : '';
$expiry_filter = isset($_GET['expiry']) ? trim($_GET['expiry']) : '';

$branches = [];
try {
    $stmt = $db->query("SELECT id, name FROM branches WHERE status = 'active' ORDER BY name");
    $branches = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) { $branches = []; }

// ================================================================
// MEDICINES QUERY — EXCLUDE hidden
// ================================================================
$med_query = "
    SELECT 
        MIN(m.id) as id, 
        m.medication_name, 
        MIN(m.category) as category,
        m.unit, 
        m.branch_id, 
        MIN(m.added_by) as added_by,
        MIN(m.added_by_name) as added_by_name,
        MIN(u.full_name) as added_by_full_name,
        MIN(b.name) as branch_name,
        SUM(CASE WHEN m.status = 'active' AND (m.expiry_date IS NULL OR m.expiry_date >= CURDATE() OR m.expiry_date = '0000-00-00') THEN m.quantity ELSE 0 END) as total_quantity,
        MIN(m.reorder_level) as reorder_level,
        MIN(m.unit_cost) as unit_cost,
        MIN(m.selling_price) as selling_price,
        MIN(m.supplier) as supplier,
        MIN(CASE WHEN m.expiry_date IS NOT NULL AND m.expiry_date != '0000-00-00' THEN m.expiry_date ELSE NULL END) as expiry_date,
        GROUP_CONCAT(m.id ORDER BY m.expiry_date ASC, m.id ASC SEPARATOR ',') as batch_ids,
        GROUP_CONCAT(m.batch_number ORDER BY m.expiry_date ASC, m.id ASC SEPARATOR '|') as batch_numbers,
        GROUP_CONCAT(m.quantity ORDER BY m.expiry_date ASC, m.id ASC SEPARATOR '|') as batch_quantities,
        GROUP_CONCAT(m.expiry_date ORDER BY m.expiry_date ASC, m.id ASC SEPARATOR '|') as batch_expiries,
        GROUP_CONCAT(m.status ORDER BY m.expiry_date ASC, m.id ASC SEPARATOR '|') as batch_statuses,
        GROUP_CONCAT(m.reorder_level ORDER BY m.expiry_date ASC, m.id ASC SEPARATOR '|') as batch_reorder_levels,
        GROUP_CONCAT(m.category ORDER BY m.expiry_date ASC, m.id ASC SEPARATOR '|') as batch_categories,
        GROUP_CONCAT(m.supplier ORDER BY m.expiry_date ASC, m.id ASC SEPARATOR '|') as batch_suppliers,
        GROUP_CONCAT(m.added_by_name ORDER BY m.expiry_date ASC, m.id ASC SEPARATOR '|') as batch_added_bys,
        MIN(DATEDIFF(CASE WHEN m.expiry_date = '0000-00-00' THEN NULL ELSE m.expiry_date END, CURDATE())) as days_remaining,
        CASE 
            WHEN SUM(CASE WHEN m.status = 'active' AND (m.expiry_date IS NULL OR m.expiry_date >= CURDATE() OR m.expiry_date = '0000-00-00') THEN 1 ELSE 0 END) > 0 
            THEN 'active' 
            ELSE 'inactive' 
        END as computed_status
    FROM medications_inventory m
    LEFT JOIN users u ON m.added_by = u.id
    LEFT JOIN branches b ON m.branch_id = b.id
    WHERE m.status != 'hidden'
";

$med_params = [];
if ($filter_by_branch && $filter_branch_id > 0) { $med_query .= " AND m.branch_id = ?"; $med_params[] = $filter_branch_id; }
if (!empty($category_filter)) { $med_query .= " AND m.category = ?"; $med_params[] = $category_filter; }
if ($expiry_filter === 'expiring') { $med_query .= " AND m.expiry_date IS NOT NULL AND m.expiry_date != '0000-00-00' AND m.expiry_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 30 DAY)"; }
if ($expiry_filter === 'expired') { $med_query .= " AND m.expiry_date IS NOT NULL AND m.expiry_date != '0000-00-00' AND m.expiry_date < CURDATE()"; }

$med_query .= " GROUP BY m.medication_name, m.unit, m.branch_id";

if ($status_filter === 'active') { $med_query .= " HAVING computed_status = 'active'"; }
elseif ($status_filter === 'inactive') { $med_query .= " HAVING computed_status = 'inactive'"; }

$med_query .= " ORDER BY m.medication_name ASC";

$stmt = $db->prepare($med_query);
$stmt->execute($med_params);
$medicines = $stmt->fetchAll();

foreach ($medicines as &$med) {
    $med['total_reorder_level'] = (int)($med['reorder_level'] ?? 0);
    $med['active_batch_count'] = 0;
    $med['current_batch_id'] = null;
    $med['current_batch_qty'] = 0;
    $med['has_active_batch'] = false;
    
    $batch_ids = !empty($med['batch_ids']) ? explode(',', $med['batch_ids']) : [];
    $batch_quantities = !empty($med['batch_quantities']) ? explode('|', $med['batch_quantities']) : [];
    $batch_statuses = !empty($med['batch_statuses']) ? explode('|', $med['batch_statuses']) : [];
    $batch_expiries = !empty($med['batch_expiries']) ? explode('|', $med['batch_expiries']) : [];
    
    $found_current = false;
    foreach ($batch_ids as $idx => $bid) {
        $qty = (int)($batch_quantities[$idx] ?? 0);
        $status = $batch_statuses[$idx] ?? 'inactive';
        $expiry = $batch_expiries[$idx] ?? '';
        $is_expired = (!empty($expiry) && $expiry !== '0000-00-00' && strtotime($expiry) < strtotime('today'));
        $is_valid = ($qty > 0 && $status === 'active' && !$is_expired);
        
        if ($is_valid) {
            $med['active_batch_count']++;
            if (!$found_current) {
                $med['current_batch_id'] = (int)trim($bid);
                $med['current_batch_qty'] = $qty;
                $found_current = true;
            }
        }
    }
    $med['has_active_batch'] = $found_current;
}
unset($med);

if ($stock_filter === 'low' || $stock_filter === 'out') {
    $filtered_medicines = [];
    foreach ($medicines as $m) {
        $total_q = (int)($m['total_quantity'] ?? 0);
        $total_r = (int)($m['total_reorder_level'] ?? 0);
        $is_active = ($m['computed_status'] ?? 'active') === 'active';
        
        if ($stock_filter === 'low') {
            if ($total_q > 0 && $total_r > 0 && $total_q <= $total_r && $is_active) {
                $filtered_medicines[] = $m;
            }
        } elseif ($stock_filter === 'out') {
            if ($total_q == 0 && $is_active) {
                $filtered_medicines[] = $m;
            }
        }
    }
    $medicines = $filtered_medicines;
}

// ================================================================
// EQUIPMENT QUERY — EXCLUDE hidden
// ================================================================
$equip_query = "
    SELECT 
        MIN(e.id) as id, 
        e.equipment_name, 
        MIN(e.category) as category,
        e.unit, 
        e.branch_id, 
        MIN(e.added_by) as added_by,
        MIN(e.added_by_name) as added_by_name,
        MIN(u.full_name) as added_by_full_name,
        MIN(b.name) as branch_name,
        SUM(CASE WHEN e.status = 'active' AND (e.expiry_date IS NULL OR e.expiry_date >= CURDATE() OR e.expiry_date = '0000-00-00') THEN e.quantity ELSE 0 END) as total_quantity,
        MIN(e.reorder_level) as reorder_level,
        MIN(e.unit_cost) as unit_cost,
        MIN(e.selling_price) as selling_price,
        MIN(e.supplier) as supplier,
        MIN(CASE WHEN e.expiry_date IS NOT NULL AND e.expiry_date != '0000-00-00' THEN e.expiry_date ELSE NULL END) as expiry_date,
        GROUP_CONCAT(e.id ORDER BY e.expiry_date ASC, e.id ASC SEPARATOR ',') as batch_ids,
        GROUP_CONCAT(e.batch_number ORDER BY e.expiry_date ASC, e.id ASC SEPARATOR '|') as batch_numbers,
        GROUP_CONCAT(e.quantity ORDER BY e.expiry_date ASC, e.id ASC SEPARATOR '|') as batch_quantities,
        GROUP_CONCAT(e.expiry_date ORDER BY e.expiry_date ASC, e.id ASC SEPARATOR '|') as batch_expiries,
        GROUP_CONCAT(e.status ORDER BY e.expiry_date ASC, e.id ASC SEPARATOR '|') as batch_statuses,
        GROUP_CONCAT(e.reorder_level ORDER BY e.expiry_date ASC, e.id ASC SEPARATOR '|') as batch_reorder_levels,
        GROUP_CONCAT(e.category ORDER BY e.expiry_date ASC, e.id ASC SEPARATOR '|') as batch_categories,
        GROUP_CONCAT(e.supplier ORDER BY e.expiry_date ASC, e.id ASC SEPARATOR '|') as batch_suppliers,
        GROUP_CONCAT(e.added_by_name ORDER BY e.expiry_date ASC, e.id ASC SEPARATOR '|') as batch_added_bys,
        MIN(DATEDIFF(CASE WHEN e.expiry_date = '0000-00-00' THEN NULL ELSE e.expiry_date END, CURDATE())) as days_remaining,
        CASE 
            WHEN SUM(CASE WHEN e.status = 'active' AND (e.expiry_date IS NULL OR e.expiry_date >= CURDATE() OR e.expiry_date = '0000-00-00') THEN 1 ELSE 0 END) > 0 
            THEN 'active' 
            ELSE 'inactive' 
        END as computed_status
    FROM medical_equipment e
    LEFT JOIN users u ON e.added_by = u.id
    LEFT JOIN branches b ON e.branch_id = b.id
    WHERE e.status != 'hidden'
";

$equip_params = [];
if ($filter_by_branch && $filter_branch_id > 0) { $equip_query .= " AND e.branch_id = ?"; $equip_params[] = $filter_branch_id; }
if (!empty($category_filter)) { $equip_query .= " AND e.category = ?"; $equip_params[] = $category_filter; }
if ($expiry_filter === 'expiring') { $equip_query .= " AND e.expiry_date IS NOT NULL AND e.expiry_date != '0000-00-00' AND e.expiry_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 30 DAY)"; }
if ($expiry_filter === 'expired') { $equip_query .= " AND e.expiry_date IS NOT NULL AND e.expiry_date != '0000-00-00' AND e.expiry_date < CURDATE()"; }

$equip_query .= " GROUP BY e.equipment_name, e.unit, e.branch_id";

if ($status_filter === 'active') { $equip_query .= " HAVING computed_status = 'active'"; }
elseif ($status_filter === 'inactive') { $equip_query .= " HAVING computed_status = 'inactive'"; }

$equip_query .= " ORDER BY e.equipment_name ASC";

$stmt = $db->prepare($equip_query);
$stmt->execute($equip_params);
$equipment = $stmt->fetchAll();

foreach ($equipment as &$eq) {
    $eq['total_reorder_level'] = (int)($eq['reorder_level'] ?? 0);
    $eq['active_batch_count'] = 0;
    $eq['current_batch_id'] = null;
    $eq['current_batch_qty'] = 0;
    $eq['has_active_batch'] = false;
    
    $batch_ids = !empty($eq['batch_ids']) ? explode(',', $eq['batch_ids']) : [];
    $batch_quantities = !empty($eq['batch_quantities']) ? explode('|', $eq['batch_quantities']) : [];
    $batch_statuses = !empty($eq['batch_statuses']) ? explode('|', $eq['batch_statuses']) : [];
    $batch_expiries = !empty($eq['batch_expiries']) ? explode('|', $eq['batch_expiries']) : [];
    
    $found_current = false;
    foreach ($batch_ids as $idx => $bid) {
        $qty = (int)($batch_quantities[$idx] ?? 0);
        $status = $batch_statuses[$idx] ?? 'inactive';
        $expiry = $batch_expiries[$idx] ?? '';
        $is_expired = (!empty($expiry) && $expiry !== '0000-00-00' && strtotime($expiry) < strtotime('today'));
        $is_valid = ($qty > 0 && $status === 'active' && !$is_expired);
        
        if ($is_valid) {
            $eq['active_batch_count']++;
            if (!$found_current) {
                $eq['current_batch_id'] = (int)trim($bid);
                $eq['current_batch_qty'] = $qty;
                $found_current = true;
            }
        }
    }
    $eq['has_active_batch'] = $found_current;
}
unset($eq);

if ($stock_filter === 'low' || $stock_filter === 'out') {
    $filtered_equip = [];
    foreach ($equipment as $e) {
        $total_q = (int)($e['total_quantity'] ?? 0);
        $total_r = (int)($e['total_reorder_level'] ?? 0);
        $is_active = ($e['computed_status'] ?? 'active') === 'active';
        
        if ($stock_filter === 'low') {
            if ($total_q > 0 && $total_r > 0 && $total_q <= $total_r && $is_active) {
                $filtered_equip[] = $e;
            }
        } elseif ($stock_filter === 'out') {
            if ($total_q == 0 && $is_active) {
                $filtered_equip[] = $e;
            }
        }
    }
    $equipment = $filtered_equip;
}

// ================================================================
// STATISTICS — EXCLUDE hidden
// ================================================================
$stats_branch_condition = "";
$stats_params = [];
if ($filter_by_branch && $filter_branch_id > 0) {
    $stats_branch_condition = " AND branch_id = ?";
    $stats_params[] = $filter_branch_id;
}

$sql = "SELECT COUNT(DISTINCT medication_name) as count FROM medications_inventory WHERE status = 'active' AND (expiry_date IS NULL OR expiry_date >= CURDATE() OR expiry_date = '0000-00-00') $stats_branch_condition";
$stmt = $db->prepare($sql); $stmt->execute($stats_params); $total_medicines = $stmt->fetch()['count'] ?? 0;

$sql = "SELECT COUNT(DISTINCT medication_name) as count FROM medications_inventory WHERE status = 'active' AND (expiry_date IS NULL OR expiry_date >= CURDATE() OR expiry_date = '0000-00-00') AND quantity > 0 $stats_branch_condition";
$stmt = $db->prepare($sql); $stmt->execute($stats_params); $med_in_stock = $stmt->fetch()['count'] ?? 0;

$sql = "SELECT COUNT(DISTINCT medication_name) as count FROM medications_inventory WHERE status = 'active' AND (expiry_date IS NULL OR expiry_date >= CURDATE() OR expiry_date = '0000-00-00') AND quantity = 0 $stats_branch_condition";
$stmt = $db->prepare($sql); $stmt->execute($stats_params); $med_out_of_stock = $stmt->fetch()['count'] ?? 0;

$sql = "
    SELECT 
        m.medication_name,
        m.branch_id,
        SUM(CASE WHEN m.status = 'active' AND (m.expiry_date IS NULL OR m.expiry_date >= CURDATE() OR m.expiry_date = '0000-00-00') THEN m.quantity ELSE 0 END) as total_qty,
        MIN(m.reorder_level) as single_reorder_level
    FROM medications_inventory m
    WHERE m.status != 'hidden' $stats_branch_condition
    GROUP BY m.medication_name, m.branch_id
";
$stmt = $db->prepare($sql); $stmt->execute($stats_params); $all_med_groups = $stmt->fetchAll();

$med_low_stock = 0;
foreach ($all_med_groups as $g) {
    $total_q = (int)($g['total_qty'] ?? 0);
    $reorder_level = (int)($g['single_reorder_level'] ?? 0);
    if ($total_q > 0 && $reorder_level > 0 && $total_q <= $reorder_level) {
        $med_low_stock++;
    }
}

$sql = "SELECT COUNT(DISTINCT medication_name) as count FROM medications_inventory WHERE expiry_date IS NOT NULL AND expiry_date != '0000-00-00' AND expiry_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 30 DAY) AND status = 'active' $stats_branch_condition";
$stmt = $db->prepare($sql); $stmt->execute($stats_params); $med_expiring = $stmt->fetch()['count'] ?? 0;

$sql = "SELECT COUNT(DISTINCT medication_name) as count FROM medications_inventory WHERE expiry_date IS NOT NULL AND expiry_date != '0000-00-00' AND expiry_date < CURDATE() AND status != 'hidden' $stats_branch_condition";
$stmt = $db->prepare($sql); $stmt->execute($stats_params); $med_expired = $stmt->fetch()['count'] ?? 0;

$sql = "SELECT COUNT(DISTINCT medication_name) as count FROM medications_inventory WHERE status != 'hidden' AND (status = 'inactive' OR (expiry_date IS NOT NULL AND expiry_date != '0000-00-00' AND expiry_date < CURDATE())) $stats_branch_condition";
$stmt = $db->prepare($sql); $stmt->execute($stats_params); $med_inactive = $stmt->fetch()['count'] ?? 0;

$sql = "SELECT COALESCE(SUM(quantity * selling_price), 0) as total_value FROM medications_inventory WHERE status = 'active' AND (expiry_date IS NULL OR expiry_date >= CURDATE() OR expiry_date = '0000-00-00') $stats_branch_condition";
$stmt = $db->prepare($sql); $stmt->execute($stats_params); $med_value = $stmt->fetch(PDO::FETCH_ASSOC)['total_value'] ?? 0;

$sql = "SELECT COUNT(DISTINCT equipment_name) as count FROM medical_equipment WHERE status = 'active' AND (expiry_date IS NULL OR expiry_date >= CURDATE() OR expiry_date = '0000-00-00') $stats_branch_condition";
$stmt = $db->prepare($sql); $stmt->execute($stats_params); $total_equipment = $stmt->fetch()['count'] ?? 0;

$sql = "SELECT COUNT(DISTINCT equipment_name) as count FROM medical_equipment WHERE status = 'active' AND (expiry_date IS NULL OR expiry_date >= CURDATE() OR expiry_date = '0000-00-00') AND quantity > 0 $stats_branch_condition";
$stmt = $db->prepare($sql); $stmt->execute($stats_params); $equip_in_stock = $stmt->fetch()['count'] ?? 0;

$sql = "SELECT COUNT(DISTINCT equipment_name) as count FROM medical_equipment WHERE status = 'active' AND (expiry_date IS NULL OR expiry_date >= CURDATE() OR expiry_date = '0000-00-00') AND quantity = 0 $stats_branch_condition";
$stmt = $db->prepare($sql); $stmt->execute($stats_params); $equip_out_of_stock = $stmt->fetch()['count'] ?? 0;

$sql = "
    SELECT 
        e.equipment_name,
        e.branch_id,
        SUM(CASE WHEN e.status = 'active' AND (e.expiry_date IS NULL OR e.expiry_date >= CURDATE() OR e.expiry_date = '0000-00-00') THEN e.quantity ELSE 0 END) as total_qty,
        MIN(e.reorder_level) as single_reorder_level
    FROM medical_equipment e
    WHERE e.status != 'hidden' $stats_branch_condition
    GROUP BY e.equipment_name, e.branch_id
";
$stmt = $db->prepare($sql); $stmt->execute($stats_params); $all_equip_groups = $stmt->fetchAll();

$equip_low_stock = 0;
foreach ($all_equip_groups as $g) {
    $total_q = (int)($g['total_qty'] ?? 0);
    $reorder_level = (int)($g['single_reorder_level'] ?? 0);
    if ($total_q > 0 && $reorder_level > 0 && $total_q <= $reorder_level) {
        $equip_low_stock++;
    }
}

$sql = "SELECT COUNT(DISTINCT equipment_name) as count FROM medical_equipment WHERE expiry_date IS NOT NULL AND expiry_date != '0000-00-00' AND expiry_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 30 DAY) AND status = 'active' $stats_branch_condition";
$stmt = $db->prepare($sql); $stmt->execute($stats_params); $equip_expiring = $stmt->fetch()['count'] ?? 0;

$sql = "SELECT COUNT(DISTINCT equipment_name) as count FROM medical_equipment WHERE expiry_date IS NOT NULL AND expiry_date != '0000-00-00' AND expiry_date < CURDATE() AND status != 'hidden' $stats_branch_condition";
$stmt = $db->prepare($sql); $stmt->execute($stats_params); $equip_expired = $stmt->fetch()['count'] ?? 0;

$sql = "SELECT COUNT(DISTINCT equipment_name) as count FROM medical_equipment WHERE status != 'hidden' AND (status = 'inactive' OR (expiry_date IS NOT NULL AND expiry_date != '0000-00-00' AND expiry_date < CURDATE())) $stats_branch_condition";
$stmt = $db->prepare($sql); $stmt->execute($stats_params); $equip_inactive = $stmt->fetch()['count'] ?? 0;

$sql = "SELECT COALESCE(SUM(quantity * selling_price), 0) as total_value FROM medical_equipment WHERE status = 'active' AND (expiry_date IS NULL OR expiry_date >= CURDATE() OR expiry_date = '0000-00-00') $stats_branch_condition";
$stmt = $db->prepare($sql); $stmt->execute($stats_params); $equip_value = $stmt->fetch(PDO::FETCH_ASSOC)['total_value'] ?? 0;

$total_inventory_value = $med_value + $equip_value;

$display_branch_name = 'All Branches';
if ($filter_by_branch && $filter_branch_id > 0) {
    foreach ($branches as $b) {
        if ($b['id'] == $filter_branch_id) { $display_branch_name = $b['name']; break; }
    }
}

$profile_pic_url = !empty($profile_pic) ? '/dispensary_system/frontend/assets/uploads/profiles/' . $profile_pic : '/dispensary_system/frontend/assets/uploads/profiles/default_avatar.png';
$logo_path = '/dispensary_system/frontend/assets/uploads/profiles/braick_logo.PNG';

$unread_notifications = 0;
try {
    $stmt = $db->prepare("SELECT COUNT(*) as total FROM notifications WHERE user_id = ? AND is_read = 0");
    $stmt->execute([$user_id]);
    $unread_notifications = $stmt->fetch(PDO::FETCH_ASSOC)['total'] ?? 0;
} catch (Exception $e) { $unread_notifications = 0; }

include_once __DIR__ . '/../../components/admin_header.php';
include_once __DIR__ . '/../../components/admin_sidebar.php';
?>

<style>
    .inventory-stat-icon { position: absolute; top: 14px; right: 18px; font-size: 1.3rem; opacity: 0.7; }
    
    .branch-info-card {
        background: linear-gradient(135deg, var(--page-primary), var(--page-primary-dark));
        border-radius: 16px; padding: 14px 24px; margin-bottom: 20px;
        display: flex; justify-content: space-between; align-items: center;
        flex-wrap: wrap; gap: 10px; color: white;
    }
    .branch-info-card .branch-title { font-size: 0.95rem; font-weight: 600; display: flex; align-items: center; gap: 10px; flex-wrap: wrap; }
    .branch-info-card .filter-badge { background: rgba(255,255,255,0.25); padding: 2px 10px; border-radius: 12px; font-size: 0.65rem; font-weight: 700; display: inline-flex; align-items: center; gap: 4px; }
    .branch-info-card .branch-stats { display: flex; gap: 12px; flex-wrap: wrap; }
    .branch-info-card .stat-item { display: flex; align-items: center; gap: 5px; font-size: 0.7rem; background: rgba(255,255,255,0.1); padding: 3px 10px; border-radius: 20px; }
    
    .page-header-box {
        background: linear-gradient(135deg, var(--page-primary), var(--page-primary-dark));
        border-radius: 16px; padding: 18px 24px; margin-bottom: 20px;
        display: flex; justify-content: space-between; align-items: center;
        flex-wrap: wrap; gap: 10px;
    }
    .page-header-box .page-title { color: white; font-size: 1.4rem; font-weight: 700; display: flex; align-items: center; gap: 8px; flex-wrap: wrap; }
    .page-title .role-badge-display { background: rgba(255,255,255,0.2); color: white; padding: 2px 10px; border-radius: 20px; font-size: 0.55rem; font-weight: 600; text-transform: uppercase; }
    .page-title .branch-name-display { background: rgba(255,255,255,0.15); padding: 2px 12px; border-radius: 20px; font-size: 0.7rem; font-weight: 500; }
    .page-title .btn-back-green { background: var(--page-success); color: white; border: none; padding: 5px 16px; border-radius: 20px; font-size: 0.7rem; font-weight: 600; text-decoration: none; display: inline-flex; align-items: center; gap: 6px; }
    
    .page-subtitle { color: rgba(255,255,255,0.85); font-size: 0.8rem; display: flex; align-items: center; gap: 6px; flex-wrap: wrap; margin-top: 2px; }
    .header-badge { background: rgba(255,255,255,0.12); color: white; padding: 2px 10px; border-radius: 20px; font-size: 0.6rem; font-weight: 500; display: inline-flex; align-items: center; gap: 4px; }
    .header-actions { display: flex; gap: 10px; flex-wrap: nowrap; align-items: center; }
    
    .btn-action-inv { display: inline-flex; align-items: center; justify-content: center; gap: 8px; padding: 10px 24px; border-radius: 8px; font-weight: 600; font-size: 0.82rem; border: none; cursor: pointer; text-decoration: none; color: white; height: 48px; min-width: 180px; white-space: nowrap; }
    .btn-add-medicine { background: var(--page-success); }
    .btn-add-equipment { background: var(--page-purple); }
    .btn-purchase-history { background: var(--page-warning); }
    
    .message-box { padding: 12px 18px; border-radius: 10px; margin-bottom: 16px; display: flex; align-items: center; gap: 10px; font-weight: 500; font-size: 0.9rem; border-left: 5px solid transparent; }
    .message-box.success { background: var(--page-success-bg); color: var(--page-success); border-left-color: var(--page-success); }
    .message-box.error { background: var(--page-danger-bg); color: var(--page-danger); border-left-color: var(--page-danger); }
    
    .stats-grid { display: grid; grid-template-columns: repeat(4, 1fr); gap: 14px; margin-bottom: 20px; }
    .inv-stat-card { border-radius: 12px; padding: 16px 18px; text-decoration: none; display: block; color: white; min-height: 85px; position: relative; }
    .inv-stat-card .stat-number { font-size: 1.6rem; font-weight: 700; line-height: 1.2; }
    .inv-stat-card .stat-label { font-size: 0.6rem; color: rgba(255,255,255,0.9); font-weight: 500; text-transform: uppercase; margin-top: 2px; }
    .inv-stat-card .stat-icon { font-size: 1.3rem; opacity: 0.7; float: right; margin-top: -5px; }
    .inv-stat-card .stat-sub { font-size: 0.55rem; color: rgba(255,255,255,0.75); margin-top: 2px; }
    .inv-stat-card.blue { background: linear-gradient(135deg, #0B5ED7, #0A4CA8); }
    .inv-stat-card.green { background: linear-gradient(135deg, #059669, #047857); }
    .inv-stat-card.orange { background: linear-gradient(135deg, #D97706, #B45309); }
    .inv-stat-card.red { background: linear-gradient(135deg, #DC2626, #991B1B); }
    .inv-stat-card.purple { background: linear-gradient(135deg, #7C3AED, #6D28D9); }
    .inv-stat-card.teal { background: linear-gradient(135deg, #0D9488, #0F766E); }
    .inv-stat-card.indigo { background: linear-gradient(135deg, #4F46E5, #4338CA); }
    
    .card { background: var(--page-bg-card); border-radius: 12px; padding: 14px 18px; border: 2px solid var(--page-border); margin-bottom: 20px; }
    
    .filter-group { display: flex; flex-wrap: wrap; gap: 5px; margin-bottom: 10px; }
    .filter-btn { padding: 3px 12px; border-radius: 14px; font-size: 0.65rem; font-weight: 600; border: 2px solid var(--page-border); background: transparent; color: var(--page-text-secondary); cursor: pointer; text-decoration: none; }
    .filter-btn:hover { border-color: var(--page-primary); color: var(--page-primary); }
    .filter-btn.active { background: var(--page-primary); border-color: var(--page-primary); color: white; }
    
    .table-header-bar { display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px; margin-bottom: 14px; padding-bottom: 12px; border-bottom: 2px solid var(--page-border); }
    .table-header-left { display: flex; align-items: center; gap: 12px; flex-wrap: wrap; flex: 1; min-width: 0; }
    .table-header-right { display: flex; align-items: center; gap: 8px; flex-shrink: 0; }
    
    .table-search-box { position: relative; min-width: 280px; flex: 1; max-width: 400px; }
    .table-search-box i { position: absolute; left: 14px; top: 50%; transform: translateY(-50%); color: rgba(255,255,255,0.95); font-size: 0.9rem; pointer-events: none; z-index: 1; }
    .table-search-box input { width: 100%; padding: 11px 16px 11px 44px; border: 2px solid var(--page-primary); border-radius: 10px; font-size: 0.85rem; background: linear-gradient(135deg, var(--page-primary), var(--page-primary-dark)); color: white; outline: none; font-weight: 500; height: 44px; box-shadow: 0 4px 12px rgba(11, 94, 215, 0.25); transition: all 0.3s ease; }
    .table-search-box input::placeholder { color: rgba(255,255,255,0.85); font-weight: 400; }
    .table-search-box input:focus { box-shadow: 0 0 0 4px rgba(11, 94, 215, 0.25), 0 6px 20px rgba(11, 94, 215, 0.35); transform: translateY(-1px); }
    
    .scroll-btn-header { width: 40px; height: 40px; border-radius: 8px; border: 2px solid var(--page-border); background: var(--page-bg-card); color: var(--page-text-primary); cursor: pointer; display: inline-flex; align-items: center; justify-content: center; transition: all 0.3s ease; font-size: 0.85rem; }
    .scroll-btn-header:hover { background: var(--page-primary); border-color: var(--page-primary); color: white; transform: translateY(-2px); box-shadow: 0 4px 12px rgba(11, 94, 215, 0.3); }
    .scroll-btn-header:disabled { opacity: 0.35; cursor: not-allowed; transform: none; }
    
    .search-results-info { font-size: 0.72rem; color: var(--page-primary); padding: 6px 12px; background: var(--page-primary-bg); border-radius: 8px; display: none; font-weight: 600; border: 1px solid var(--page-primary); }
    
    .card-title { font-size: 0.9rem; font-weight: 600; color: var(--page-text-primary); display: flex; align-items: center; gap: 6px; }
    .result-count { font-size: 0.75rem; color: var(--page-text-secondary); font-weight: 500; }
    .result-count strong { color: var(--page-primary); font-weight: 700; }
    
    .table-scroll-container { overflow-x: auto; overflow-y: auto; max-height: 560px; border-radius: 12px; border: 2px solid var(--page-border); background: var(--page-bg-card); position: relative; }
    .table-scroll-container::-webkit-scrollbar { height: 10px; width: 10px; }
    .table-scroll-container::-webkit-scrollbar-track { background: var(--page-bg-body); border-radius: 6px; }
    .table-scroll-container::-webkit-scrollbar-thumb { background: var(--page-primary); border-radius: 6px; border: 2px solid var(--page-bg-body); }
    
    .data-table { width: 100%; min-width: 1550px; border-collapse: separate; border-spacing: 0; font-size: 0.8rem; font-family: 'Inter', 'Segoe UI', sans-serif; }
    .data-table thead th { position: sticky; top: 0; z-index: 10; background: linear-gradient(135deg, var(--page-primary), var(--page-primary-dark)); color: white; padding: 14px 14px; font-size: 0.68rem; text-transform: uppercase; letter-spacing: 0.06em; font-weight: 700; white-space: nowrap; text-align: left; border-right: 1px solid rgba(255, 255, 255, 0.12); box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1); }
    .data-table thead th:last-child { border-right: none; text-align: center; }
    .data-table thead th:first-child { border-radius: 10px 0 0 0; }
    .data-table thead th:last-child { border-radius: 0 10px 0 0; }
    .data-table tbody tr { transition: all 0.2s ease; background: var(--page-bg-card); }
    .data-table tbody tr:nth-child(even) { background: rgba(11, 94, 215, 0.03); }
    [data-theme="dark"] .data-table tbody tr:nth-child(even) { background: rgba(11, 94, 215, 0.08); }
    .data-table tbody tr:hover { background: linear-gradient(90deg, rgba(209, 250, 229, 0.5) 0%, rgba(209, 250, 229, 0.15) 100%) !important; box-shadow: inset 4px 0 0 var(--page-success); }
    [data-theme="dark"] .data-table tbody tr:hover { background: linear-gradient(90deg, rgba(26, 58, 42, 0.7) 0%, rgba(26, 58, 42, 0.3) 100%) !important; box-shadow: inset 4px 0 0 #34D399; }
    .data-table td { padding: 13px 14px; border-bottom: 1px solid var(--page-border); color: var(--page-text-primary); vertical-align: middle; white-space: nowrap; font-size: 0.8rem; line-height: 1.4; transition: all 0.2s ease; }
    .data-table tbody tr:last-child td { border-bottom: none; }
    
    .col-sno { width: 55px; min-width: 55px; text-align: center; font-weight: 700; color: var(--page-text-secondary); font-family: 'JetBrains Mono', monospace; font-size: 0.75rem; }
    .col-name { min-width: 220px; max-width: 280px; white-space: normal; }
    .col-name strong { display: block; font-size: 0.85rem; font-weight: 700; color: var(--page-text-primary); margin-bottom: 2px; line-height: 1.3; }
    .col-category { min-width: 140px; }
    .col-branch { min-width: 130px; }
    .col-qty { min-width: 90px; text-align: center; font-family: 'JetBrains Mono', monospace; }
    .col-qty strong { font-size: 0.95rem; font-weight: 800; color: var(--page-primary); display: inline-block; }
    .col-reorder { min-width: 100px; text-align: center; font-family: 'JetBrains Mono', monospace; color: var(--page-text-secondary); }
    .col-stock { min-width: 140px; text-align: center; }
    .col-price { min-width: 120px; text-align: right; font-family: 'JetBrains Mono', monospace; font-weight: 700; color: var(--page-success); font-size: 0.85rem; }
    .col-expiry { min-width: 120px; text-align: center; }
    .col-days { min-width: 85px; text-align: center; }
    .col-batch { min-width: 150px; text-align: center; }
    .col-status { min-width: 105px; text-align: center; }
    .col-added-by { min-width: 150px; max-width: 180px; }
    .col-actions { min-width: 240px; text-align: center; padding: 10px 8px; }
    
    .no-results-row td { text-align: center; padding: 50px 20px !important; color: var(--page-text-secondary); font-size: 0.9rem; }
    .no-results-row i { font-size: 2.5rem; color: var(--page-border); display: block; margin-bottom: 10px; }
    .no-results-row p { font-weight: 600; color: var(--page-text-primary); margin: 0; }
    
    .status-badge { padding: 5px 14px; border-radius: 20px; font-size: 0.68rem; font-weight: 700; display: inline-flex; align-items: center; gap: 4px; letter-spacing: 0.04em; text-transform: uppercase; white-space: nowrap; }
    .status-badge.active { background: var(--page-success-bg); color: var(--page-success); border: 1px solid rgba(5, 150, 105, 0.3); }
    .status-badge.inactive { background: var(--page-danger-bg); color: var(--page-danger); border: 1px solid rgba(220, 38, 38, 0.3); }
    .status-badge.hidden { background: #F3F4F6; color: #6B7280; border: 1px solid rgba(107, 114, 128, 0.3); }
    
    .stock-badge { padding: 6px 14px; border-radius: 20px; font-size: 0.7rem; font-weight: 700; display: inline-flex; align-items: center; gap: 5px; letter-spacing: 0.02em; white-space: nowrap; }
    .stock-badge.ok { background: var(--page-success-bg); color: var(--page-success); border: 1px solid rgba(5, 150, 105, 0.3); }
    .stock-badge.low { background: var(--page-primary-bg); color: var(--page-primary); border: 1px solid rgba(11, 94, 215, 0.3); animation: pulse 1.5s infinite; }
    .stock-badge.out { background: var(--page-danger-bg); color: var(--page-danger); border: 1px solid rgba(220, 38, 38, 0.3); animation: pulse 1s infinite; }
    
    @keyframes pulse { 0%, 100% { opacity: 1; } 50% { opacity: 0.65; } }
    
    .zero-qty-warning { font-size: 0.6rem; display: block; color: var(--page-warning); font-weight: 700; margin-top: 3px; }
    .current-batch-info { font-size: 0.58rem; display: block; color: var(--page-primary); font-weight: 600; margin-top: 3px; font-family: 'JetBrains Mono', monospace; }
    .shared-reorder-note { font-size: 0.55rem; color: var(--page-success); display: block; font-weight: 600; margin-top: 2px; letter-spacing: 0.02em; }
    
    .expiry-badge { padding: 5px 12px; border-radius: 20px; font-size: 0.7rem; font-weight: 700; display: inline-flex; align-items: center; gap: 4px; white-space: nowrap; font-family: 'JetBrains Mono', monospace; }
    .expiry-badge.valid { background: var(--page-success-bg); color: var(--page-success); border: 1px solid rgba(5, 150, 105, 0.3); }
    .expiry-badge.expiring { background: var(--page-primary-bg); color: var(--page-primary); border: 1px solid rgba(11, 94, 215, 0.3); animation: pulse 1.5s infinite; }
    .expiry-badge.expired { background: var(--page-danger-bg); color: var(--page-danger); border: 1px solid rgba(220, 38, 38, 0.3); animation: pulse 1s infinite; }
    .expiry-badge.no-expiry { background: var(--page-border); color: var(--page-text-muted); border: 1px solid rgba(148, 163, 184, 0.3); }
    
    .days-remaining { font-size: 0.72rem; font-weight: 700; padding: 5px 12px; border-radius: 20px; display: inline-flex; align-items: center; gap: 4px; font-family: 'JetBrains Mono', monospace; white-space: nowrap; }
    .days-remaining.good { background: var(--page-success-bg); color: var(--page-success); }
    .days-remaining.warning { background: var(--page-primary-bg); color: var(--page-primary); animation: pulse 1.5s infinite; }
    .days-remaining.danger { background: var(--page-danger-bg); color: var(--page-danger); animation: pulse 1s infinite; }
    .days-remaining.forever { background: var(--page-border); color: var(--page-text-muted); }
    
    .batch-number { font-family: 'JetBrains Mono', monospace; font-size: 0.72rem; font-weight: 700; padding: 5px 12px; border-radius: 8px; background: var(--page-primary-bg); color: var(--page-primary); display: inline-block; letter-spacing: 0.02em; border: 1px solid rgba(11, 94, 215, 0.2); }
    [data-theme="dark"] .batch-number { background: #1E3A5F; color: #6EA8FE; border-color: rgba(110, 168, 254, 0.3); }
    
    .batch-count-badge { font-size: 0.6rem; background: var(--page-primary-bg); color: var(--page-primary); padding: 2px 10px; border-radius: 10px; font-weight: 700; border: 1px solid rgba(11, 94, 215, 0.3); display: inline-flex; align-items: center; gap: 3px; box-shadow: 0 1px 3px rgba(11, 94, 215, 0.15); }
    [data-theme="dark"] .batch-count-badge { background: #1E3A5F; color: #6EA8FE; border-color: rgba(110, 168, 254, 0.3); }
    
    .added-by-tag { display: inline-flex; align-items: center; gap: 5px; padding: 5px 12px; border-radius: 20px; font-size: 0.7rem; font-weight: 600; background: var(--page-purple-bg); color: var(--page-purple); white-space: nowrap; max-width: 100%; overflow: hidden; text-overflow: ellipsis; border: 1px solid rgba(124, 58, 237, 0.2); }
    [data-theme="dark"] .added-by-tag { background: #2D1B4E; color: #C4B5FD; border-color: rgba(196, 181, 253, 0.2); }
    
    .action-group { display: flex; flex-direction: row; gap: 6px; align-items: center; justify-content: center; flex-wrap: nowrap; }
    .action-btn { padding: 8px 14px; border-radius: 8px; font-size: 0.72rem; font-weight: 700; border: none; cursor: pointer; display: inline-flex; align-items: center; justify-content: center; gap: 5px; color: white; min-width: 72px; height: 34px; transition: all 0.25s ease; letter-spacing: 0.02em; box-shadow: 0 2px 6px rgba(0, 0, 0, 0.1); white-space: nowrap; }
    .action-btn.view { background: linear-gradient(135deg, var(--page-purple), #6D28D9); }
    .action-btn.view:hover { background: linear-gradient(135deg, #6D28D9, #5B21B6); transform: translateY(-2px); box-shadow: 0 6px 18px rgba(124, 58, 237, 0.5); color: white; }
    .action-btn.edit { background: linear-gradient(135deg, var(--page-warning), #B45309); }
    .action-btn.edit:hover { background: linear-gradient(135deg, #B45309, #92400E); transform: translateY(-2px); box-shadow: 0 6px 18px rgba(217, 119, 6, 0.5); color: white; }
    .action-btn.delete { background: linear-gradient(135deg, #6B7280, #4B5563); }
    .action-btn.delete:hover { background: linear-gradient(135deg, #4B5563, #374151); transform: translateY(-2px); box-shadow: 0 6px 18px rgba(107, 114, 128, 0.5); color: white; }
    .action-btn:active { transform: translateY(0) scale(0.97); }
    .action-btn i { font-size: 0.78rem; }
    
    .tabs-container { display: flex; gap: 4px; background: var(--page-bg-card); border-radius: 12px; padding: 4px; border: 2px solid var(--page-border); margin-bottom: 20px; }
    .tab-btn { padding: 11px 26px; border-radius: 10px; font-weight: 600; font-size: 0.85rem; border: none; cursor: pointer; background: transparent; color: var(--page-text-secondary); display: inline-flex; align-items: center; gap: 8px; flex: 1; justify-content: center; transition: all 0.3s ease; }
    .tab-btn:hover { background: var(--page-primary-bg); color: var(--page-primary); }
    .tab-btn.active { background: var(--page-primary); color: white; box-shadow: 0 4px 12px rgba(11, 94, 215, 0.3); }
    .tab-btn .badge { background: rgba(255, 255, 255, 0.2); color: white; padding: 1px 9px; border-radius: 10px; font-size: 0.65rem; }
    .tab-btn:not(.active) .badge { background: var(--page-border); color: var(--page-text-secondary); }
    .tab-content { display: none; }
    .tab-content.active { display: block; }
    
    .modal-overlay { display: none; position: fixed; top: 0; left: 0; right: 0; bottom: 0; background: rgba(0, 0, 0, 0.6); z-index: 2000; justify-content: center; align-items: center; padding: 20px; backdrop-filter: blur(4px); }
    .modal-overlay.show { display: flex; }
    .modal-content { background: var(--page-bg-card); border-radius: 14px; padding: 22px 26px; max-width: 950px; width: 95%; max-height: 90vh; overflow-y: auto; border: 2px solid var(--page-border); box-shadow: 0 20px 60px rgba(0, 0, 0, 0.3); }
    .modal-header { display: flex; justify-content: space-between; align-items: center; padding-bottom: 12px; border-bottom: 2px solid var(--page-border); margin-bottom: 16px; }
    .modal-title { font-size: 1.05rem; font-weight: 700; color: var(--page-text-primary); display: flex; align-items: center; gap: 8px; flex-wrap: wrap; }
    .modal-close { background: none; border: none; font-size: 1.4rem; cursor: pointer; color: var(--page-text-secondary); transition: all 0.2s; }
    .modal-close:hover { color: var(--page-danger); transform: rotate(90deg); }
    
    .form-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 14px; }
    .form-grid .full-width { grid-column: 1 / -1; }
    .form-label { font-size: 0.78rem; font-weight: 600; color: var(--page-text-primary); margin-bottom: 5px; display: block; }
    .form-label .required { color: var(--page-danger); }
    .form-control { width: 100%; padding: 9px 14px; border: 2px solid var(--page-border); border-radius: 8px; font-size: 0.88rem; outline: none; background: var(--page-bg-card); color: var(--page-text-primary); height: 42px; transition: all 0.2s ease; }
    .form-control:focus { border-color: var(--page-primary); box-shadow: 0 0 0 3px rgba(11, 94, 215, 0.1); }
    .form-actions { display: flex; gap: 10px; margin-top: 18px; padding-top: 14px; border-top: 2px solid var(--page-border); }
    .btn-save { background: var(--page-primary); color: white; padding: 10px 28px; border-radius: 8px; font-weight: 600; font-size: 0.9rem; border: none; cursor: pointer; height: 44px; transition: all 0.25s; }
    .btn-save:hover { background: var(--page-primary-dark); transform: translateY(-2px); box-shadow: 0 4px 12px rgba(11, 94, 215, 0.3); }
    .btn-cancel { background: transparent; color: var(--page-text-secondary); border: 2px solid var(--page-border); padding: 10px 24px; border-radius: 8px; font-weight: 600; font-size: 0.9rem; cursor: pointer; height: 44px; display: inline-flex; align-items: center; gap: 6px; transition: all 0.25s; }
    .btn-cancel:hover { border-color: var(--page-danger); color: var(--page-danger); }
    
    .category-input-group, .unit-input-group, .batch-input-group { display: flex; gap: 6px; align-items: center; }
    .category-input-group .form-control, .unit-input-group .form-control { flex: 1; }
    .btn-toggle { background: var(--page-primary); color: white; border: none; border-radius: 8px; padding: 8px 14px; font-size: 0.72rem; font-weight: 600; cursor: pointer; white-space: nowrap; height: 42px; display: inline-flex; align-items: center; gap: 4px; transition: all 0.25s; }
    .btn-toggle:hover { background: var(--page-primary-dark); transform: translateY(-1px); }
    
    .manage-header { background: linear-gradient(135deg, var(--page-primary), var(--page-primary-dark)); border-radius: 16px; padding: 24px 28px; margin-bottom: 24px; color: white; }
    .manage-header .manage-title { font-size: 1.4rem; font-weight: 700; display: flex; align-items: center; gap: 10px; margin-bottom: 6px; flex-wrap: wrap; }
    .manage-header .manage-subtitle { font-size: 0.85rem; opacity: 0.9; }
    .btn-back-header { background: rgba(255,255,255,0.2); color: white; padding: 10px 22px; border-radius: 10px; font-weight: 600; font-size: 0.85rem; border: 2px solid rgba(255,255,255,0.3); cursor: pointer; text-decoration: none; display: inline-flex; align-items: center; gap: 8px; transition: all 0.3s ease; white-space: nowrap; height: 48px; backdrop-filter: blur(4px); }
    .btn-back-header:hover { background: rgba(255,255,255,0.3); border-color: rgba(255,255,255,0.5); transform: translateX(-3px); }
    
    .purchase-list-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(340px, 1fr)); gap: 16px; margin-bottom: 24px; }
    .purchase-item-card { background: var(--page-bg-card); border: 2px solid var(--page-border); border-radius: 12px; padding: 18px 20px; transition: all 0.3s ease; position: relative; }
    .purchase-item-card:hover { border-color: var(--page-primary); transform: translateY(-3px); box-shadow: 0 8px 24px rgba(11, 94, 215, 0.12); }
    .purchase-item-card .invoice-number { font-size: 1rem; font-weight: 700; color: var(--page-primary); display: flex; align-items: center; gap: 6px; margin-bottom: 8px; }
    .purchase-item-card .purchase-meta { font-size: 0.75rem; color: var(--page-text-secondary); display: flex; flex-direction: column; gap: 4px; margin-bottom: 14px; }
    .purchase-item-card .purchase-meta span { display: flex; align-items: center; gap: 6px; }
    .purchase-item-card .purchase-stats { display: flex; gap: 10px; margin-bottom: 14px; flex-wrap: wrap; }
    .purchase-item-card .stat-pill { background: var(--page-primary-bg); color: var(--page-primary); padding: 4px 12px; border-radius: 20px; font-size: 0.7rem; font-weight: 600; display: inline-flex; align-items: center; gap: 5px; }
    .btn-join-purchase { background: var(--page-primary); color: white; border: none; padding: 10px 20px; border-radius: 8px; font-weight: 600; font-size: 0.8rem; cursor: pointer; text-decoration: none; display: inline-flex; align-items: center; justify-content: center; gap: 8px; width: 100%; }
    
    .create-new-box { background: linear-gradient(135deg, #D1FAE5, #A7F3D0); border: 2px dashed var(--page-success); border-radius: 16px; padding: 24px 28px; text-align: center; margin-bottom: 24px; }
    .create-new-box .create-icon { width: 70px; height: 70px; border-radius: 50%; background: linear-gradient(135deg, var(--page-success), #047857); color: white; display: flex; align-items: center; justify-content: center; font-size: 2rem; margin: 0 auto 14px; }
    .create-new-box .create-title { font-size: 1.1rem; font-weight: 700; color: #065F46; margin-bottom: 6px; }
    .create-new-box .create-desc { font-size: 0.85rem; color: #047857; margin-bottom: 18px; }
    .btn-create-new { background: var(--page-success); color: white; border: none; padding: 12px 32px; border-radius: 10px; font-weight: 700; font-size: 0.9rem; cursor: pointer; display: inline-flex; align-items: center; justify-content: center; gap: 10px; min-width: 240px; }
    .btn-create-new:hover { background: #047857; transform: translateY(-2px); }
    
    .empty-purchases { text-align: center; padding: 40px 20px; color: var(--page-text-secondary); }
    .empty-purchases i { font-size: 3rem; color: var(--page-border); display: block; margin-bottom: 12px; }
    
    input[type="number"] { -moz-appearance: textfield; }
    input[type="number"]::-webkit-outer-spin-button, input[type="number"]::-webkit-inner-spin-button { -webkit-appearance: none; margin: 0; }
    input.numeric-only { text-align: left; letter-spacing: 0.5px; }
    
    @media (max-width: 1024px) { .stats-grid { grid-template-columns: repeat(2, 1fr); } }
    @media (max-width: 768px) {
        .stats-grid { grid-template-columns: 1fr 1fr; }
        .page-header-box { flex-direction: column; align-items: stretch; }
        .header-actions { flex-direction: column; width: 100%; }
        .btn-action-inv { width: 100%; min-width: unset; }
        .form-grid { grid-template-columns: 1fr; }
        .table-search-box { min-width: 100%; max-width: 100%; }
        .tabs-container { flex-direction: column; }
        .purchase-list-grid { grid-template-columns: 1fr; }
    }
</style>

<main class="main-content">

<?php if ($show_manage_purchases): ?>
    <div class="manage-header">
        <div style="display:flex;justify-content:space-between;align-items:flex-start;flex-wrap:wrap;gap:12px;">
            <div style="flex:1;min-width:0;">
                <div class="manage-title">
                    <i class="fas <?= $manage_type === 'medicine' ? 'fa-pills' : 'fa-tools' ?>"></i>
                    <?= $manage_type === 'medicine' ? 'Medicine' : 'Equipment' ?> Purchases
                    <span style="background:rgba(255,255,255,0.2);padding:3px 12px;border-radius:20px;font-size:0.7rem;">
                        🏥 <?= htmlspecialchars($manage_branch_name ?? $user_branch_name) ?>
                    </span>
                </div>
                <div class="manage-subtitle">
                    <?php if (count($manage_purchases) > 0): ?>
                        There are <strong><?= count($manage_purchases) ?></strong> purchase(s) in progress. You can JOIN one or CREATE NEW.
                    <?php else: ?>
                        No purchases in progress. Click "Create New" to start a fresh <?= $manage_type ?> purchase.
                    <?php endif; ?>
                </div>
            </div>
            
            <a href="inventory.php?tab=<?= $manage_type === 'medicine' ? 'medicines' : 'equipment' ?>&branch=<?= $selected_branch_id ?>" class="btn-back-header">
                <i class="fas fa-arrow-left"></i> Back to Inventory
            </a>
        </div>
    </div>
    
    <div class="create-new-box">
        <div class="create-icon"><i class="fas fa-plus-circle"></i></div>
        <div class="create-title">Start a New <?= ucfirst($manage_type) ?> Purchase</div>
        <div class="create-desc">
            <?php if (count($manage_purchases) > 0): ?>
                Want to start fresh instead of joining an existing purchase? Click below.
            <?php else: ?>
                No purchases in progress. Click below to start a new one.
            <?php endif; ?>
        </div>
        <form method="POST" action="inventory.php" style="display:inline;">
            <input type="hidden" name="action" value="create_new_purchase">
            <input type="hidden" name="purchase_type" value="<?= htmlspecialchars($manage_type) ?>">
            <input type="hidden" name="target_branch" value="<?= (int)$manage_branch ?>">
            <button type="submit" class="btn-create-new">
                <i class="fas fa-plus-circle"></i> Create New <?= ucfirst($manage_type) ?> Purchase
            </button>
        </form>
    </div>
    
    <?php if (count($manage_purchases) > 0): ?>
        <div class="card" style="padding:20px 24px;">
            <h3 style="font-size:1rem;font-weight:700;margin-bottom:16px;display:flex;align-items:center;gap:8px;">
                <i class="fas fa-list" style="color:var(--page-primary);"></i>
                Existing <?= ucfirst($manage_type) ?> Purchases In Progress
                <span style="background:var(--page-primary-bg);color:var(--page-primary);padding:2px 12px;border-radius:12px;font-size:0.7rem;">
                    <?= count($manage_purchases) ?>
                </span>
            </h3>
            
            <div class="purchase-list-grid">
                <?php foreach ($manage_purchases as $mp): ?>
                    <div class="purchase-item-card">
                        <div class="invoice-number">
                            <i class="fas fa-file-invoice"></i>
                            <?= htmlspecialchars($mp['invoice_number']) ?>
                        </div>
                        
                        <div class="purchase-meta">
                            <span><i class="fas fa-user"></i> <strong><?= htmlspecialchars($mp['creator_full_name'] ?? $mp['created_by_name'] ?? 'Unknown') ?></strong></span>
                            <span><i class="fas fa-clock"></i> Started: <?= date('d/m/Y H:i', strtotime($mp['created_at'])) ?></span>
                            <span><i class="fas fa-store-alt"></i> Branch: <strong><?= htmlspecialchars($mp['branch_name'] ?? 'N/A') ?></strong></span>
                        </div>
                        
                        <div class="purchase-stats">
                            <span class="stat-pill"><i class="fas fa-boxes"></i> <?= number_format($mp['total_items'] ?? 0) ?> items</span>
                            <span class="stat-pill"><i class="fas fa-cubes"></i> <?= number_format($mp['total_quantity'] ?? 0) ?> qty</span>
                        </div>
                        
                        <a href="purchases.php?id=<?= $mp['id'] ?>&type=<?= htmlspecialchars($manage_type) ?>&branch=<?= $selected_branch_id ?>" class="btn-join-purchase">
                            <i class="fas fa-sign-in-alt"></i> Join This Purchase
                        </a>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    <?php else: ?>
        <div class="card">
            <div class="empty-purchases">
                <i class="fas <?= $manage_type === 'medicine' ? 'fa-pills' : 'fa-tools' ?>"></i>
                <p style="font-size:0.95rem;font-weight:600;color:var(--page-text-primary);margin-bottom:6px;">
                    No <?= $manage_type ?> purchases in progress
                </p>
                <p style="font-size:0.8rem;">Click "Create New" above to start your first purchase.</p>
            </div>
        </div>
    <?php endif; ?>

<?php else: ?>
    
    <div class="branch-info-card">
        <div class="branch-title">
            <i class="fas fa-store-alt"></i>
            <?php if ($filter_by_branch): ?>
                🏥 <?= htmlspecialchars($display_branch_name) ?>
                <span class="filter-badge"><i class="fas fa-filter"></i> FILTERED</span>
            <?php else: ?>
                🌐 All Branches
            <?php endif; ?>
        </div>
        <div class="branch-stats">
            <span class="stat-item"><i class="fas fa-pills"></i> <strong><?= $total_medicines ?></strong> Medicines</span>
            <span class="stat-item"><i class="fas fa-tools"></i> <strong><?= $total_equipment ?></strong> Equipment</span>
            <span class="stat-item"><i class="fas fa-coins"></i> <strong>TSh <?= formatMoneyShort($total_inventory_value) ?></strong></span>
        </div>
    </div>

    <div class="page-header-box">
        <div>
            <h1 class="page-title">
                <i class="fas fa-warehouse"></i> Inventory
                <span class="role-badge-display">ADMIN</span>
                <span class="branch-name-display">
                    <i class="fas fa-store-alt"></i> 
                    <?= $filter_by_branch ? htmlspecialchars($display_branch_name) : 'All Branches' ?>
                </span>
                <a href="dashboard.php" class="btn-back-green"><i class="fas fa-arrow-left"></i> Back</a>
            </h1>
            <p class="page-subtitle">
                <strong><?= $total_medicines + $total_equipment ?></strong> total entries
                <span class="header-badge"><i class="fas fa-pills"></i> <?= $med_in_stock + $equip_in_stock ?> In Stock</span>
                <span class="header-badge"><i class="fas fa-coins"></i> TSh <?= formatMoneyShort($total_inventory_value) ?></span>
            </p>
        </div>
        <div class="header-actions">
            <a href="inventory.php?manage=medicine&target_branch=<?= $filter_by_branch ? $filter_branch_id : $user_branch_id ?>&branch=<?= $selected_branch_id ?>" class="btn-action-inv btn-add-medicine">
                <i class="fas fa-plus-circle"></i> Add Medicine
            </a>
            <a href="inventory.php?manage=equipment&target_branch=<?= $filter_by_branch ? $filter_branch_id : $user_branch_id ?>&branch=<?= $selected_branch_id ?>" class="btn-action-inv btn-add-equipment">
                <i class="fas fa-plus-circle"></i> Add Equipment
            </a>
            <a href="purchase_history.php?branch=<?= $selected_branch_id ?>" class="btn-action-inv btn-purchase-history">
                <i class="fas fa-history"></i> Purchase History
            </a>
        </div>
    </div>

    <?php if ($message): ?>
        <div class="message-box <?= $message_type ?>" id="messageBox">
            <i class="fas <?= $message_type === 'success' ? 'fa-check-circle' : 'fa-exclamation-circle' ?>"></i>
            <span><?= $message ?></span>
        </div>
    <?php endif; ?>

    <div class="tabs-container">
        <button class="tab-btn <?= $active_tab === 'medicines' ? 'active' : '' ?>" onclick="switchTab('medicines')">
            <i class="fas fa-pills"></i> Medicines <span class="badge"><?= $total_medicines ?></span>
        </button>
        <button class="tab-btn <?= $active_tab === 'equipment' ? 'active' : '' ?>" onclick="switchTab('equipment')">
            <i class="fas fa-tools"></i> Equipment <span class="badge"><?= $total_equipment ?></span>
        </button>
    </div>

    <!-- MEDICINES TAB -->
    <div id="tab-medicines" class="tab-content <?= $active_tab === 'medicines' ? 'active' : '' ?>">
        <div class="stats-grid">
            <a href="inventory.php?tab=medicines&branch=<?= $selected_branch_id ?>" class="inv-stat-card blue">
                <span class="stat-icon"><i class="fas fa-pills"></i></span>
                <div class="stat-number"><?= $total_medicines ?></div>
                <div class="stat-label">Total Medicines</div>
                <div class="stat-sub">💊 <?= formatMoneyShort($med_value) ?></div>
            </a>
            <a href="inventory.php?tab=medicines&stock=low&branch=<?= $selected_branch_id ?>" class="inv-stat-card orange">
                <span class="stat-icon"><i class="fas fa-exclamation-triangle"></i></span>
                <div class="stat-number"><?= $med_low_stock ?></div>
                <div class="stat-label">Low Stock</div>
                <div class="stat-sub">Total &le; Reorder Level</div>
            </a>
            <a href="inventory.php?tab=medicines&stock=out&branch=<?= $selected_branch_id ?>" class="inv-stat-card red">
                <span class="stat-icon"><i class="fas fa-times-circle"></i></span>
                <div class="stat-number"><?= $med_out_of_stock ?></div>
                <div class="stat-label">Out of Stock</div>
                <div class="stat-sub">Active but 0 Qty</div>
            </a>
            <a href="inventory.php?tab=medicines&expiry=expiring&branch=<?= $selected_branch_id ?>" class="inv-stat-card teal">
                <span class="stat-icon"><i class="fas fa-clock"></i></span>
                <div class="stat-number"><?= $med_expiring ?></div>
                <div class="stat-label">Expiring Soon</div>
                <div class="stat-sub">Within 30 days</div>
            </a>
            <a href="inventory.php?tab=medicines&expiry=expired&branch=<?= $selected_branch_id ?>" class="inv-stat-card red">
                <span class="stat-icon"><i class="fas fa-skull"></i></span>
                <div class="stat-number"><?= $med_expired ?></div>
                <div class="stat-label">Has Expired</div>
                <div class="stat-sub">Some batches</div>
            </a>
            <a href="inventory.php?tab=medicines&status=active&branch=<?= $selected_branch_id ?>" class="inv-stat-card green">
                <span class="stat-icon"><i class="fas fa-check-circle"></i></span>
                <div class="stat-number"><?= $med_in_stock ?></div>
                <div class="stat-label">In Stock</div>
                <div class="stat-sub">Available</div>
            </a>
            <a href="inventory.php?tab=medicines&status=inactive&branch=<?= $selected_branch_id ?>" class="inv-stat-card purple">
                <span class="stat-icon"><i class="fas fa-archive"></i></span>
                <div class="stat-number"><?= $med_inactive ?></div>
                <div class="stat-label">Inactive</div>
                <div class="stat-sub">Expired/Manual off</div>
            </a>
            <a href="inventory.php?tab=medicines&branch=<?= $selected_branch_id ?>" class="inv-stat-card indigo">
                <span class="stat-icon"><i class="fas fa-coins"></i></span>
                <div class="stat-number">TSh <?= formatMoneyShort($med_value) ?></div>
                <div class="stat-label">Total Value</div>
                <div class="stat-sub">Inventory worth</div>
            </a>
        </div>

        <div class="card">
            <div class="filter-group">
                <a href="inventory.php?tab=medicines&branch=<?= $selected_branch_id ?>" class="filter-btn <?= (empty($status_filter) || $status_filter === 'all') && empty($stock_filter) && empty($expiry_filter) ? 'active' : '' ?>">All</a>
                <a href="inventory.php?tab=medicines&status=active&branch=<?= $selected_branch_id ?>" class="filter-btn <?= $status_filter === 'active' ? 'active' : '' ?>">Active</a>
                <a href="inventory.php?tab=medicines&status=inactive&branch=<?= $selected_branch_id ?>" class="filter-btn <?= $status_filter === 'inactive' ? 'active' : '' ?>">Inactive</a>
                <a href="inventory.php?tab=medicines&stock=low&branch=<?= $selected_branch_id ?>" class="filter-btn <?= $stock_filter === 'low' ? 'active' : '' ?>">Low Stock</a>
                <a href="inventory.php?tab=medicines&stock=out&branch=<?= $selected_branch_id ?>" class="filter-btn <?= $stock_filter === 'out' ? 'active' : '' ?>">Out of Stock</a>
                <a href="inventory.php?tab=medicines&expiry=expiring&branch=<?= $selected_branch_id ?>" class="filter-btn <?= $expiry_filter === 'expiring' ? 'active' : '' ?>">Expiring Soon</a>
                <a href="inventory.php?tab=medicines&expiry=expired&branch=<?= $selected_branch_id ?>" class="filter-btn <?= $expiry_filter === 'expired' ? 'active' : '' ?>">Has Expired</a>
            </div>
        </div>

        <div class="card">
            <div class="table-header-bar">
                <div class="table-header-left">
                    <div class="table-search-box">
                        <i class="fas fa-search"></i>
                        <input type="text" id="medSearchInput" placeholder="🔍 Auto-search medicine..." autocomplete="off">
                    </div>
                    <h3 class="card-title" style="margin:0;">
                        <i class="fas fa-list" style="color:var(--page-primary);"></i> 
                        <span class="result-count" id="medCountDisplay">(<strong><?= count($medicines) ?></strong> entries)</span>
                    </h3>
                    <span class="search-results-info" id="medSearchInfo"><strong id="medSearchCount">0</strong> match</span>
                </div>
                <div class="table-header-right">
                    <button class="scroll-btn-header" id="medScrollBtnLeft" onclick="scrollMedTable('left')"><i class="fas fa-chevron-left"></i></button>
                    <button class="scroll-btn-header" id="medScrollBtnRight" onclick="scrollMedTable('right')"><i class="fas fa-chevron-right"></i></button>
                </div>
            </div>
            
            <?php if (count($medicines) > 0): ?>
                <div class="table-scroll-container" id="medTableWrap">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th class="col-sno">#</th>
                                <th class="col-name">Name</th>
                                <th class="col-category">Category</th>
                                <th class="col-branch">Branch</th>
                                <th class="col-qty">Qty</th>
                                <th class="col-reorder">Reorder Level</th>
                                <th class="col-stock">Stock</th>
                                <th class="col-price">Price</th>
                                <th class="col-expiry">Expiry</th>
                                <th class="col-days">Days</th>
                                <th class="col-batch">Batch</th>
                                <th class="col-status">Status</th>
                                <th class="col-added-by">Added By</th>
                                <th class="col-actions">Actions</th>
                            </tr>
                        </thead>
                        <tbody id="medTableBody">
                            <?php $counter = 1; ?>
                            <?php foreach ($medicines as $item): ?>
                                <?php
                                    $active_qty = (int)($item['total_quantity'] ?? 0);
                                    $total_reorder = (int)($item['total_reorder_level'] ?? 0);
                                    $branch_name = $item['branch_name'] ?? 'Unknown';
                                    $batch_ids = $item['batch_ids'] ?? '';
                                    $first_batch_id = $batch_ids ? explode(',', $batch_ids)[0] : 0;
                                    $category_display = !empty($item['category']) ? $item['category'] : 'N/A';
                                    
                                    $stock_status = 'ok'; $stock_label = 'In Stock';
                                    if ($active_qty <= 0) { 
                                        $stock_status = 'out'; $stock_label = 'Out of Stock'; 
                                    }
                                    elseif ($total_reorder > 0 && $active_qty <= $total_reorder) { 
                                        $stock_status = 'low'; $stock_label = 'Low Stock'; 
                                    }
                                    
                                    $batch_numbers = $item['batch_numbers'] ?? '';
                                    $batch_count = $batch_numbers ? count(explode('|', $batch_numbers)) : 0;
                                    $first_batch = $batch_numbers ? explode('|', $batch_numbers)[0] : '';
                                    
                                    $expiry_status = 'no-expiry'; $days = '-'; $days_class = 'forever';
                                    $expiry_date = $item['expiry_date'] ?? '';
                                    if (!empty($expiry_date) && $expiry_date !== '0000-00-00') {
                                        $days = $item['days_remaining'] ?? 0;
                                        if ($days < 0) { $expiry_status = 'expired'; $days_class = 'danger'; }
                                        elseif ($days <= 30) { $expiry_status = 'expiring'; $days_class = 'warning'; }
                                        else { $expiry_status = 'valid'; $days_class = 'good'; }
                                    }
                                    
                                    $display_status = $item['computed_status'] ?? 'active';
                                    $price_display = ($item['selling_price'] ?? 0) > 0 ? number_format($item['selling_price'], 0) : 'FREE';
                                    $added_by_display = !empty($item['added_by_full_name']) ? $item['added_by_full_name'] : ($item['added_by_name'] ?? 'System');
                                    
                                    $search_data = strtolower(($item['medication_name'] ?? '') . ' ' . $category_display . ' ' . $branch_name . ' ' . $added_by_display . ' ' . ($first_batch ?? '') . ' ' . $stock_label);
                                ?>
                                <tr class="med-row" data-search="<?= htmlspecialchars($search_data) ?>">
                                    <td class="col-sno"><?= $counter++ ?></td>
                                    <td class="col-name">
                                        <strong><?= htmlspecialchars($item['medication_name']) ?></strong>
                                        <?php if ($batch_count > 1): ?>
                                            <span class="batch-count-badge">
                                                <i class="fas fa-layer-group"></i> <?= $batch_count ?> batches
                                            </span>
                                        <?php endif; ?>
                                        <div style="font-size:0.65rem;color:var(--page-text-muted);margin-top:2px;">
                                            <i class="fas fa-cube"></i> <?= htmlspecialchars($item['unit'] ?? 'pcs') ?>
                                        </div>
                                    </td>
                                    <td class="col-category">
                                        <span style="background:var(--page-primary-bg);color:var(--page-primary);padding:4px 12px;border-radius:12px;font-size:0.7rem;font-weight:600;">
                                            <?= htmlspecialchars($category_display) ?>
                                        </span>
                                    </td>
                                    <td class="col-branch">
                                        <span style="background:var(--page-success-bg);color:var(--page-success);padding:4px 12px;border-radius:12px;font-size:0.7rem;font-weight:600;border:1px solid rgba(5,150,105,0.2);">
                                            <i class="fas fa-store-alt"></i> <?= htmlspecialchars($branch_name) ?>
                                        </span>
                                    </td>
                                    <td class="col-qty">
                                        <strong><?= number_format($active_qty) ?></strong>
                                        <?php if ($active_qty == 0 && $display_status === 'active'): ?>
                                            <span class="zero-qty-warning">
                                                <i class="fas fa-exclamation-triangle"></i> Cannot sell
                                            </span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="col-reorder">
                                        <?php if ($total_reorder > 0): ?>
                                            <span style="color:var(--page-primary);font-weight:700;font-size:0.95rem;"><?= $total_reorder ?></span>
                                            <span class="shared-reorder-note">
                                                <i class="fas fa-link"></i> shared by all
                                            </span>
                                        <?php else: ?>
                                            <span style="color:var(--page-text-muted);">—</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="col-stock">
                                        <span class="stock-badge <?= $stock_status ?>">
                                            <i class="fas <?= $stock_status === 'ok' ? 'fa-check-circle' : ($stock_status === 'low' ? 'fa-exclamation-triangle' : 'fa-times-circle') ?>"></i>
                                            <?= $stock_label ?>
                                        </span>
                                        <?php if ($item['current_batch_qty'] > 0): ?>
                                            <span class="current-batch-info">
                                                <i class="fas fa-tag"></i> Current batch: <?= $item['current_batch_qty'] ?> units
                                            </span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="col-price"><?= $price_display ?></td>
                                    <td class="col-expiry">
                                        <?php if (!empty($expiry_date) && $expiry_date !== '0000-00-00'): ?>
                                            <span class="expiry-badge <?= $expiry_status ?>"><?= date('d/m/Y', strtotime($expiry_date)) ?></span>
                                        <?php else: ?>
                                            <span class="expiry-badge no-expiry"><i class="fas fa-infinity"></i> No Expiry</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="col-days">
                                        <?php if (!empty($expiry_date) && $expiry_date !== '0000-00-00' && $days !== '-'): ?>
                                            <span class="days-remaining <?= $days_class ?>">
                                                <?php if ($days < 0): ?><i class="fas fa-skull"></i> EXP
                                                <?php elseif ($days <= 30): ?><i class="fas fa-clock"></i> <?= $days ?>d
                                                <?php else: ?><i class="fas fa-check"></i> <?= $days ?>d<?php endif; ?>
                                            </span>
                                        <?php else: ?>
                                            <span class="days-remaining forever"><i class="fas fa-infinity"></i> ∞</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="col-batch">
                                        <?php if (!empty($first_batch)): ?>
                                            <span class="batch-number"><?= htmlspecialchars($first_batch) ?></span>
                                            <?php if ($batch_count > 1): ?>
                                                <span style="font-size:0.65rem;color:var(--page-text-muted);margin-left:4px;font-weight:600;">+<?= $batch_count - 1 ?></span>
                                            <?php endif; ?>
                                        <?php else: ?>
                                            <span style="color:var(--page-text-muted);font-size:0.75rem;">N/A</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="col-status">
                                        <span class="status-badge <?= $display_status ?>">
                                            <i class="fas <?= $display_status === 'active' ? 'fa-circle-check' : 'fa-circle-xmark' ?>"></i>
                                            <?= ucfirst($display_status) ?>
                                        </span>
                                    </td>
                                    <td class="col-added-by">
                                        <span class="added-by-tag">
                                            <i class="fas fa-user-circle"></i> <?= htmlspecialchars($added_by_display) ?>
                                        </span>
                                    </td>
                                    <td class="col-actions">
                                        <div class="action-group">
                                            <?php if (!empty($first_batch_id)): ?>
                                                <button class="action-btn view" onclick="openViewModal(<?= (int)$first_batch_id ?>, 'medicine')"><i class="fas fa-eye"></i> View</button>
                                                <button class="action-btn edit" onclick="openEditModal(<?= (int)$first_batch_id ?>, 'medicine', 0)"><i class="fas fa-edit"></i> Edit</button>
                                                <button class="action-btn delete" onclick="openDeleteModal(<?= (int)$first_batch_id ?>, '<?= htmlspecialchars(addslashes($item['medication_name'])) ?>', 'medicine', 0)"><i class="fas fa-eye-slash"></i> Hide</button>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            
                            <tr class="no-results-row" id="medNoResults" style="display:none;">
                                <td colspan="14">
                                    <i class="fas fa-search-minus"></i>
                                    <p>No medicines match your search</p>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <div style="text-align:center;padding:40px 20px;">
                    <i class="fas fa-pills" style="font-size:3rem;color:var(--page-border);display:block;margin-bottom:12px;"></i>
                    <p style="font-size:0.95rem;font-weight:600;color:var(--page-text-primary);margin-bottom:6px;">No medicines found</p>
                    <p style="font-size:0.8rem;color:var(--page-text-secondary);">Click "Add Medicine" to create a new purchase.</p>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- EQUIPMENT TAB -->
    <div id="tab-equipment" class="tab-content <?= $active_tab === 'equipment' ? 'active' : '' ?>">
        <div class="stats-grid">
            <a href="inventory.php?tab=equipment&branch=<?= $selected_branch_id ?>" class="inv-stat-card blue">
                <span class="stat-icon"><i class="fas fa-tools"></i></span>
                <div class="stat-number"><?= $total_equipment ?></div>
                <div class="stat-label">Total Equipment</div>
                <div class="stat-sub">🔧 <?= formatMoneyShort($equip_value) ?></div>
            </a>
            <a href="inventory.php?tab=equipment&stock=low&branch=<?= $selected_branch_id ?>" class="inv-stat-card orange">
                <span class="stat-icon"><i class="fas fa-exclamation-triangle"></i></span>
                <div class="stat-number"><?= $equip_low_stock ?></div>
                <div class="stat-label">Low Stock</div>
                <div class="stat-sub">Total &le; Reorder Level</div>
            </a>
            <a href="inventory.php?tab=equipment&stock=out&branch=<?= $selected_branch_id ?>" class="inv-stat-card red">
                <span class="stat-icon"><i class="fas fa-times-circle"></i></span>
                <div class="stat-number"><?= $equip_out_of_stock ?></div>
                <div class="stat-label">Out of Stock</div>
                <div class="stat-sub">Active but 0 Qty</div>
            </a>
            <a href="inventory.php?tab=equipment&expiry=expiring&branch=<?= $selected_branch_id ?>" class="inv-stat-card teal">
                <span class="stat-icon"><i class="fas fa-clock"></i></span>
                <div class="stat-number"><?= $equip_expiring ?></div>
                <div class="stat-label">Expiring Soon</div>
                <div class="stat-sub">Within 30 days</div>
            </a>
            <a href="inventory.php?tab=equipment&expiry=expired&branch=<?= $selected_branch_id ?>" class="inv-stat-card red">
                <span class="stat-icon"><i class="fas fa-skull"></i></span>
                <div class="stat-number"><?= $equip_expired ?></div>
                <div class="stat-label">Has Expired</div>
                <div class="stat-sub">Some batches</div>
            </a>
            <a href="inventory.php?tab=equipment&status=active&branch=<?= $selected_branch_id ?>" class="inv-stat-card green">
                <span class="stat-icon"><i class="fas fa-check-circle"></i></span>
                <div class="stat-number"><?= $equip_in_stock ?></div>
                <div class="stat-label">In Stock</div>
                <div class="stat-sub">Available</div>
            </a>
            <a href="inventory.php?tab=equipment&status=inactive&branch=<?= $selected_branch_id ?>" class="inv-stat-card purple">
                <span class="stat-icon"><i class="fas fa-archive"></i></span>
                <div class="stat-number"><?= $equip_inactive ?></div>
                <div class="stat-label">Inactive</div>
                <div class="stat-sub">Expired/Manual off</div>
            </a>
            <a href="inventory.php?tab=equipment&branch=<?= $selected_branch_id ?>" class="inv-stat-card indigo">
                <span class="stat-icon"><i class="fas fa-coins"></i></span>
                <div class="stat-number">TSh <?= formatMoneyShort($equip_value) ?></div>
                <div class="stat-label">Total Value</div>
                <div class="stat-sub">Inventory worth</div>
            </a>
        </div>

        <div class="card">
            <div class="filter-group">
                <a href="inventory.php?tab=equipment&branch=<?= $selected_branch_id ?>" class="filter-btn <?= (empty($status_filter) || $status_filter === 'all') && empty($stock_filter) && empty($expiry_filter) ? 'active' : '' ?>">All</a>
                <a href="inventory.php?tab=equipment&status=active&branch=<?= $selected_branch_id ?>" class="filter-btn <?= $status_filter === 'active' ? 'active' : '' ?>">Active</a>
                <a href="inventory.php?tab=equipment&status=inactive&branch=<?= $selected_branch_id ?>" class="filter-btn <?= $status_filter === 'inactive' ? 'active' : '' ?>">Inactive</a>
                <a href="inventory.php?tab=equipment&stock=low&branch=<?= $selected_branch_id ?>" class="filter-btn <?= $stock_filter === 'low' ? 'active' : '' ?>">Low Stock</a>
                <a href="inventory.php?tab=equipment&stock=out&branch=<?= $selected_branch_id ?>" class="filter-btn <?= $stock_filter === 'out' ? 'active' : '' ?>">Out of Stock</a>
                <a href="inventory.php?tab=equipment&expiry=expiring&branch=<?= $selected_branch_id ?>" class="filter-btn <?= $expiry_filter === 'expiring' ? 'active' : '' ?>">Expiring Soon</a>
                <a href="inventory.php?tab=equipment&expiry=expired&branch=<?= $selected_branch_id ?>" class="filter-btn <?= $expiry_filter === 'expired' ? 'active' : '' ?>">Has Expired</a>
            </div>
        </div>

        <div class="card">
            <div class="table-header-bar">
                <div class="table-header-left">
                    <div class="table-search-box">
                        <i class="fas fa-search"></i>
                        <input type="text" id="equipSearchInput" placeholder="🔍 Auto-search equipment..." autocomplete="off">
                    </div>
                    <h3 class="card-title" style="margin:0;">
                        <i class="fas fa-list" style="color:var(--page-purple);"></i> 
                        <span class="result-count" id="equipCountDisplay">(<strong><?= count($equipment) ?></strong> entries)</span>
                    </h3>
                    <span class="search-results-info" id="equipSearchInfo"><strong id="equipSearchCount">0</strong> match</span>
                </div>
                <div class="table-header-right">
                    <button class="scroll-btn-header" id="equipScrollBtnLeft" onclick="scrollEquipTable('left')"><i class="fas fa-chevron-left"></i></button>
                    <button class="scroll-btn-header" id="equipScrollBtnRight" onclick="scrollEquipTable('right')"><i class="fas fa-chevron-right"></i></button>
                </div>
            </div>
            
            <?php if (count($equipment) > 0): ?>
                <div class="table-scroll-container" id="equipTableWrap">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th class="col-sno">#</th>
                                <th class="col-name">Name</th>
                                <th class="col-category">Category</th>
                                <th class="col-branch">Branch</th>
                                <th class="col-qty">Qty</th>
                                <th class="col-reorder">Reorder Level</th>
                                <th class="col-stock">Stock</th>
                                <th class="col-price">Price</th>
                                <th class="col-expiry">Expiry</th>
                                <th class="col-days">Days</th>
                                <th class="col-batch">Batch</th>
                                <th class="col-status">Status</th>
                                <th class="col-added-by">Added By</th>
                                <th class="col-actions">Actions</th>
                            </tr>
                        </thead>
                        <tbody id="equipTableBody">
                            <?php $counter = 1; ?>
                            <?php foreach ($equipment as $item): ?>
                                <?php
                                    $active_qty = (int)($item['total_quantity'] ?? 0);
                                    $total_reorder = (int)($item['total_reorder_level'] ?? 0);
                                    $branch_name = $item['branch_name'] ?? 'Unknown';
                                    $batch_ids = $item['batch_ids'] ?? '';
                                    $first_batch_id = $batch_ids ? explode(',', $batch_ids)[0] : 0;
                                    $category_display = !empty($item['category']) ? $item['category'] : 'N/A';
                                    
                                    $stock_status = 'ok'; $stock_label = 'In Stock';
                                    if ($active_qty <= 0) { 
                                        $stock_status = 'out'; $stock_label = 'Out of Stock'; 
                                    }
                                    elseif ($total_reorder > 0 && $active_qty <= $total_reorder) { 
                                        $stock_status = 'low'; $stock_label = 'Low Stock'; 
                                    }
                                    
                                    $batch_numbers = $item['batch_numbers'] ?? '';
                                    $batch_count = $batch_numbers ? count(explode('|', $batch_numbers)) : 0;
                                    $first_batch = $batch_numbers ? explode('|', $batch_numbers)[0] : '';
                                    
                                    $expiry_status = 'no-expiry'; $days = '-'; $days_class = 'forever';
                                    $expiry_date = $item['expiry_date'] ?? '';
                                    if (!empty($expiry_date) && $expiry_date !== '0000-00-00') {
                                        $days = $item['days_remaining'] ?? 0;
                                        if ($days < 0) { $expiry_status = 'expired'; $days_class = 'danger'; }
                                        elseif ($days <= 30) { $expiry_status = 'expiring'; $days_class = 'warning'; }
                                        else { $expiry_status = 'valid'; $days_class = 'good'; }
                                    }
                                    
                                    $display_status = $item['computed_status'] ?? 'active';
                                    $price_display = ($item['selling_price'] ?? 0) > 0 ? number_format($item['selling_price'], 0) : 'FREE';
                                    $added_by_display = !empty($item['added_by_full_name']) ? $item['added_by_full_name'] : ($item['added_by_name'] ?? 'System');
                                    
                                    $search_data = strtolower(($item['equipment_name'] ?? '') . ' ' . $category_display . ' ' . $branch_name . ' ' . $added_by_display . ' ' . ($first_batch ?? '') . ' ' . $stock_label);
                                ?>
                                <tr class="equip-row" data-search="<?= htmlspecialchars($search_data) ?>">
                                    <td class="col-sno"><?= $counter++ ?></td>
                                    <td class="col-name">
                                        <strong><?= htmlspecialchars($item['equipment_name']) ?></strong>
                                        <?php if ($batch_count > 1): ?>
                                            <span class="batch-count-badge">
                                                <i class="fas fa-layer-group"></i> <?= $batch_count ?> batches
                                            </span>
                                        <?php endif; ?>
                                        <div style="font-size:0.65rem;color:var(--page-text-muted);margin-top:2px;">
                                            <i class="fas fa-cube"></i> <?= htmlspecialchars($item['unit'] ?? 'pcs') ?>
                                        </div>
                                    </td>
                                    <td class="col-category">
                                        <span style="background:var(--page-purple-bg);color:var(--page-purple);padding:4px 12px;border-radius:12px;font-size:0.7rem;font-weight:600;">
                                            <?= htmlspecialchars($category_display) ?>
                                        </span>
                                    </td>
                                    <td class="col-branch">
                                        <span style="background:var(--page-success-bg);color:var(--page-success);padding:4px 12px;border-radius:12px;font-size:0.7rem;font-weight:600;border:1px solid rgba(5,150,105,0.2);">
                                            <i class="fas fa-store-alt"></i> <?= htmlspecialchars($branch_name) ?>
                                        </span>
                                    </td>
                                    <td class="col-qty">
                                        <strong><?= number_format($active_qty) ?></strong>
                                        <?php if ($active_qty == 0 && $display_status === 'active'): ?>
                                            <span class="zero-qty-warning">
                                                <i class="fas fa-exclamation-triangle"></i> Cannot sell
                                            </span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="col-reorder">
                                        <?php if ($total_reorder > 0): ?>
                                            <span style="color:var(--page-primary);font-weight:700;font-size:0.95rem;"><?= $total_reorder ?></span>
                                            <span class="shared-reorder-note">
                                                <i class="fas fa-link"></i> shared by all
                                            </span>
                                        <?php else: ?>
                                            <span style="color:var(--page-text-muted);">—</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="col-stock">
                                        <span class="stock-badge <?= $stock_status ?>">
                                            <i class="fas <?= $stock_status === 'ok' ? 'fa-check-circle' : ($stock_status === 'low' ? 'fa-exclamation-triangle' : 'fa-times-circle') ?>"></i>
                                            <?= $stock_label ?>
                                        </span>
                                        <?php if ($item['current_batch_qty'] > 0): ?>
                                            <span class="current-batch-info">
                                                <i class="fas fa-tag"></i> Current batch: <?= $item['current_batch_qty'] ?> units
                                            </span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="col-price"><?= $price_display ?></td>
                                    <td class="col-expiry">
                                        <?php if (!empty($expiry_date) && $expiry_date !== '0000-00-00'): ?>
                                            <span class="expiry-badge <?= $expiry_status ?>"><?= date('d/m/Y', strtotime($expiry_date)) ?></span>
                                        <?php else: ?>
                                            <span class="expiry-badge no-expiry"><i class="fas fa-infinity"></i> No Expiry</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="col-days">
                                        <?php if (!empty($expiry_date) && $expiry_date !== '0000-00-00' && $days !== '-'): ?>
                                            <span class="days-remaining <?= $days_class ?>">
                                                <?php if ($days < 0): ?><i class="fas fa-skull"></i> EXP
                                                <?php elseif ($days <= 30): ?><i class="fas fa-clock"></i> <?= $days ?>d
                                                <?php else: ?><i class="fas fa-check"></i> <?= $days ?>d<?php endif; ?>
                                            </span>
                                        <?php else: ?>
                                            <span class="days-remaining forever"><i class="fas fa-infinity"></i> ∞</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="col-batch">
                                        <?php if (!empty($first_batch)): ?>
                                            <span class="batch-number"><?= htmlspecialchars($first_batch) ?></span>
                                            <?php if ($batch_count > 1): ?>
                                                <span style="font-size:0.65rem;color:var(--page-text-muted);margin-left:4px;font-weight:600;">+<?= $batch_count - 1 ?></span>
                                            <?php endif; ?>
                                        <?php else: ?>
                                            <span style="color:var(--page-text-muted);font-size:0.75rem;">N/A</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="col-status">
                                        <span class="status-badge <?= $display_status ?>">
                                            <i class="fas <?= $display_status === 'active' ? 'fa-circle-check' : 'fa-circle-xmark' ?>"></i>
                                            <?= ucfirst($display_status) ?>
                                        </span>
                                    </td>
                                    <td class="col-added-by">
                                        <span class="added-by-tag">
                                            <i class="fas fa-user-circle"></i> <?= htmlspecialchars($added_by_display) ?>
                                        </span>
                                    </td>
                                    <td class="col-actions">
                                        <div class="action-group">
                                            <?php if (!empty($first_batch_id)): ?>
                                                <button class="action-btn view" onclick="openViewModal(<?= (int)$first_batch_id ?>, 'equipment')"><i class="fas fa-eye"></i> View</button>
                                                <button class="action-btn edit" onclick="openEditModal(<?= (int)$first_batch_id ?>, 'equipment', 0)"><i class="fas fa-edit"></i> Edit</button>
                                                <button class="action-btn delete" onclick="openDeleteModal(<?= (int)$first_batch_id ?>, '<?= htmlspecialchars(addslashes($item['equipment_name'])) ?>', 'equipment', 0)"><i class="fas fa-eye-slash"></i> Hide</button>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            
                            <tr class="no-results-row" id="equipNoResults" style="display:none;">
                                <td colspan="14">
                                    <i class="fas fa-search-minus"></i>
                                    <p>No equipment match your search</p>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <div style="text-align:center;padding:40px 20px;">
                    <i class="fas fa-tools" style="font-size:3rem;color:var(--page-border);display:block;margin-bottom:12px;"></i>
                    <p style="font-size:0.95rem;font-weight:600;color:var(--page-text-primary);margin-bottom:6px;">No equipment found</p>
                    <p style="font-size:0.8rem;color:var(--page-text-secondary);">Click "Add Equipment" to create a new purchase.</p>
                </div>
            <?php endif; ?>
        </div>
    </div>

<?php endif; ?>

</main>

<!-- MODALS -->
<div class="modal-overlay" id="editModal">
    <div class="modal-content">
        <div class="modal-header">
            <h3 class="modal-title" id="editModalTitle"><i class="fas fa-edit"></i> Edit Batch</h3>
            <button class="modal-close" onclick="closeModal('editModal')">&times;</button>
        </div>
        <div id="editModalContent">
            <p style="text-align:center;color:var(--page-text-secondary);padding:20px;">Loading...</p>
        </div>
    </div>
</div>

<div class="modal-overlay" id="deleteModal">
    <div class="modal-content" style="max-width:480px;">
        <div class="modal-header">
            <h3 class="modal-title" style="color:#6B7280;"><i class="fas fa-eye-slash"></i> Hide Batch?</h3>
            <button class="modal-close" onclick="closeModal('deleteModal')">&times;</button>
        </div>
        <div style="text-align:center;padding:10px 0;">
            <div style="font-size:3rem;color:#6B7280;margin-bottom:12px;"><i class="fas fa-eye-slash"></i></div>
            <p style="font-size:0.95rem;color:var(--page-text-primary);margin-bottom:6px;">
                Are you sure you want to hide this batch?
            </p>
            <p style="font-size:0.85rem;font-weight:700;color:#6B7280;" id="deleteItemName"></p>
            <p style="font-size:0.75rem;color:var(--page-text-secondary);margin-top:10px;">
                <i class="fas fa-info-circle" style="color:#0B5ED7;"></i>
                Batch haitafutwa — itawekwa <strong>HIDDEN</strong>. Dawa itaonekana kwenye search ya ku-add purchase.
            </p>
        </div>
        <form method="POST" id="deleteForm" style="margin-top:16px;">
            <input type="hidden" name="action" id="deleteActionInput" value="">
            <input type="hidden" name="id" id="deleteIdInput" value="">
            <input type="hidden" name="confirmed" value="1">
            <input type="hidden" name="return_to_view" id="deleteReturnToView" value="0">
            <div class="form-actions" style="justify-content:center;">
                <button type="button" class="btn-cancel" onclick="closeModal('deleteModal')"><i class="fas fa-times"></i> Cancel</button>
                <button type="submit" class="btn-save" style="background:#6B7280;"><i class="fas fa-eye-slash"></i> Hide</button>
            </div>
        </form>
    </div>
</div>

<div class="modal-overlay" id="viewModal">
    <div class="modal-content" style="max-width:1200px;">
        <div class="modal-header">
            <h3 class="modal-title" id="viewModalTitle"><i class="fas fa-eye"></i> Batch Details</h3>
            <button class="modal-close" onclick="closeModal('viewModal')">&times;</button>
        </div>
        <div id="viewModalContent">
            <p style="text-align:center;color:var(--page-text-secondary);padding:20px;">Loading...</p>
        </div>
    </div>
</div>

<!-- ✅ V13: JS -->
<script>
    function openViewModal(id, type) {
        const modal = document.getElementById('viewModal');
        const content = document.getElementById('viewModalContent');
        const title = document.getElementById('viewModalTitle');
        
        title.innerHTML = '<i class="fas fa-eye"></i> ' + (type === 'medicine' ? 'Medicine' : 'Equipment') + ' - All Batches';
        content.innerHTML = '<p style="text-align:center;color:var(--page-text-secondary);padding:20px;"><i class="fas fa-spinner fa-spin"></i> Loading batches...</p>';
        modal.classList.add('show');
        
        const formData = new FormData();
        formData.append('action', 'get_view_batches_data');
        formData.append('id', id);
        formData.append('type', type);
        
        fetch(window.location.href, { method: 'POST', body: formData })
            .then(res => res.text())
            .then(html => { content.innerHTML = html; })
            .catch(err => { content.innerHTML = '<p style="color:var(--page-danger);text-align:center;padding:20px;">Error loading batches</p>'; });
    }
    
    function openEditFromView(batchId, type) {
        closeModal('viewModal');
        setTimeout(() => { openEditModal(batchId, type, 1); }, 200);
    }
    
    function openDeleteFromView(batchId, itemName, type) {
        closeModal('viewModal');
        setTimeout(() => { openDeleteModal(batchId, itemName, type, 1); }, 200);
    }
    
    function openEditModal(id, type, fromView) {
        const modal = document.getElementById('editModal');
        const content = document.getElementById('editModalContent');
        const title = document.getElementById('editModalTitle');
        
        title.innerHTML = '<i class="fas fa-edit"></i> Edit ' + (type === 'medicine' ? 'Medicine' : 'Equipment') + ' Batch';
        content.innerHTML = '<p style="text-align:center;color:var(--page-text-secondary);padding:20px;"><i class="fas fa-spinner fa-spin"></i> Loading...</p>';
        modal.classList.add('show');
        
        const action = type === 'medicine' ? 'get_edit_medicine_data' : 'get_edit_equipment_data';
        const formData = new FormData();
        formData.append('action', action);
        formData.append('id', id);
        formData.append('from_view', fromView ? 1 : 0);
        
        fetch(window.location.href, { method: 'POST', body: formData })
            .then(res => res.text())
            .then(html => { content.innerHTML = html; })
            .catch(err => { content.innerHTML = '<p style="color:var(--page-danger);text-align:center;padding:20px;">Error loading data</p>'; });
    }
    
    function openDeleteModal(id, name, type, fromView) {
        document.getElementById('deleteItemName').textContent = name;
        document.getElementById('deleteActionInput').value = type === 'medicine' ? 'delete_medicine' : 'delete_equipment';
        document.getElementById('deleteIdInput').value = id;
        document.getElementById('deleteReturnToView').value = fromView ? 1 : 0;
        document.getElementById('deleteModal').classList.add('show');
    }
    
    function closeModal(id) {
        document.getElementById(id).classList.remove('show');
    }
    
    function switchTab(tab) {
        document.querySelectorAll('.tab-content').forEach(el => el.classList.remove('active'));
        document.querySelectorAll('.tab-btn').forEach(el => el.classList.remove('active'));
        document.getElementById('tab-' + tab).classList.add('active');
        event.target.closest('.tab-btn').classList.add('active');
        const url = new URL(window.location);
        url.searchParams.set('tab', tab);
        window.history.replaceState({}, '', url);
    }
    
    function scrollMedTable(dir) {
        const wrap = document.getElementById('medTableWrap');
        if (wrap) wrap.scrollBy({ left: dir === 'left' ? -300 : 300, behavior: 'smooth' });
    }
    
    function scrollEquipTable(dir) {
        const wrap = document.getElementById('equipTableWrap');
        if (wrap) wrap.scrollBy({ left: dir === 'left' ? -300 : 300, behavior: 'smooth' });
    }
    
    const medSearchInput = document.getElementById('medSearchInput');
    if (medSearchInput) {
        medSearchInput.addEventListener('input', function() {
            const q = this.value.toLowerCase().trim();
            const rows = document.querySelectorAll('#medTableBody .med-row');
            const info = document.getElementById('medSearchInfo');
            const countEl = document.getElementById('medSearchCount');
            const noResults = document.getElementById('medNoResults');
            let visible = 0;
            rows.forEach(row => {
                const match = row.dataset.search.includes(q);
                row.style.display = match ? '' : 'none';
                if (match) visible++;
            });
            if (q.length > 0) { info.style.display = 'inline-flex'; countEl.textContent = visible; }
            else { info.style.display = 'none'; }
            if (noResults) noResults.style.display = (visible === 0 && q.length > 0) ? '' : 'none';
        });
    }
    
    const equipSearchInput = document.getElementById('equipSearchInput');
    if (equipSearchInput) {
        equipSearchInput.addEventListener('input', function() {
            const q = this.value.toLowerCase().trim();
            const rows = document.querySelectorAll('#equipTableBody .equip-row');
            const info = document.getElementById('equipSearchInfo');
            const countEl = document.getElementById('equipSearchCount');
            const noResults = document.getElementById('equipNoResults');
            let visible = 0;
            rows.forEach(row => {
                const match = row.dataset.search.includes(q);
                row.style.display = match ? '' : 'none';
                if (match) visible++;
            });
            if (q.length > 0) { info.style.display = 'inline-flex'; countEl.textContent = visible; }
            else { info.style.display = 'none'; }
            if (noResults) noResults.style.display = (visible === 0 && q.length > 0) ? '' : 'none';
        });
    }
    
    function toggleCategoryEdit() {
        const sel = document.getElementById('editCategorySelect');
        const manual = document.getElementById('editCategoryManual');
        if (manual.style.display === 'none') {
            manual.style.display = 'block'; sel.required = false; manual.required = true; manual.focus();
        } else {
            manual.style.display = 'none'; sel.required = true; manual.required = false;
        }
    }
    
    function toggleUnitEdit() {
        const sel = document.getElementById('editUnitSelect');
        const manual = document.getElementById('editUnitManual');
        if (manual.style.display === 'none') {
            manual.style.display = 'block'; sel.required = false; manual.required = true; manual.focus();
        } else {
            manual.style.display = 'none'; sel.required = true; manual.required = false;
        }
    }
    
    function toggleEquipCategoryEdit() {
        const sel = document.getElementById('editEquipCategorySelect');
        const manual = document.getElementById('editEquipCategoryManual');
        if (manual.style.display === 'none') {
            manual.style.display = 'block'; sel.required = false; manual.required = true; manual.focus();
        } else {
            manual.style.display = 'none'; sel.required = true; manual.required = false;
        }
    }
    
    function toggleEquipUnitEdit() {
        const sel = document.getElementById('editEquipUnitSelect');
        const manual = document.getElementById('editEquipUnitManual');
        if (manual.style.display === 'none') {
            manual.style.display = 'block'; sel.required = false; manual.required = true; manual.focus();
        } else {
            manual.style.display = 'none'; sel.required = true; manual.required = false;
        }
    }
    
    document.addEventListener('DOMContentLoaded', function() {
        const urlParams = new URLSearchParams(window.location.search);
        const viewId = urlParams.get('view');
        if (viewId) {
            const tab = urlParams.get('tab') || 'medicines';
            const type = (tab === 'equipment') ? 'equipment' : 'medicine';
            openViewModal(parseInt(viewId), type);
        }
    });
</script>

</body>
</html>