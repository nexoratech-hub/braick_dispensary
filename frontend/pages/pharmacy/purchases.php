<?php
// ================================================================
// FILE: frontend/pages/pharmacy/purchases.php
// PHARMACY - PURCHASE MANAGEMENT V15
// ✅ V15: Autocomplete inaonyesha dawa ZOTE (hata out of stock)
// ✅ V15: Dawa out of stock inakuja na bei za zamani + category + unit + reorder
// ✅ V15: batch_count inahesabu batches zenye stock tu (kwa badge)
// ✅ V14: MONEY FORMAT AUTO (1,000,000) kwenye inputs ZOTE za money
// ✅ V13: AUTOCOMPLETE INAJAZA DATA ZOTE kutoka batch ya mwisho
// ✅ V12: REORDER LEVEL INAWEZA KUBADILISHWA na user
// ================================================================

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['user_id']) || !isset($_SESSION['role'])) {
    header('Location: ../login.php');
    exit;
}

$allowed_roles = ['pharmacy', 'admin'];
if (!in_array($_SESSION['role'], $allowed_roles)) {
    header('Location: ../dashboard.php');
    exit;
}

$user_id = $_SESSION['user_id'] ?? 0;
$user_full_name = $_SESSION['full_name'] ?? 'Pharmacist';
$user_role = $_SESSION['role'] ?? 'pharmacy';
$user_branch_id = $_SESSION['branch_id'] ?? 1;
$user_branch_name = $_SESSION['branch_name'] ?? 'Dodoma';
$profile_pic = $_SESSION['profile_pic'] ?? '';

require_once __DIR__ . '/../../../backend/config/database.php';

try {
    $db = Database::getInstance()->getConnection();
} catch (Exception $e) {
    die("Database connection failed: " . $e->getMessage());
}

// ================================================================
// AUTO-MIGRATION
// ================================================================
try {
    $stmt = $db->query("SHOW COLUMNS FROM medications_inventory LIKE 'added_by'");
    if ($stmt->rowCount() == 0) {
        $db->exec("ALTER TABLE `medications_inventory` ADD COLUMN `added_by` INT NULL AFTER `status`");
        $db->exec("ALTER TABLE `medications_inventory` ADD COLUMN `added_by_name` VARCHAR(100) NULL AFTER `added_by`");
    }
} catch (Exception $e) {}

try {
    $stmt = $db->query("SHOW COLUMNS FROM medical_equipment LIKE 'added_by'");
    if ($stmt->rowCount() == 0) {
        $db->exec("ALTER TABLE `medical_equipment` ADD COLUMN `added_by` INT NULL AFTER `status`");
        $db->exec("ALTER TABLE `medical_equipment` ADD COLUMN `added_by_name` VARCHAR(100) NULL AFTER `added_by`");
    }
} catch (Exception $e) {}

try {
    $stmt = $db->query("SHOW COLUMNS FROM purchase_items LIKE 'item_id'");
    $col = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($col && strtoupper($col['Null']) === 'NO') {
        $db->exec("ALTER TABLE `purchase_items` MODIFY COLUMN `item_id` INT NULL");
    }
} catch (Exception $e) {}

try {
    $stmt = $db->query("SHOW COLUMNS FROM purchase_items LIKE 'medicine_id'");
    $col = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($col && strtoupper($col['Null']) === 'NO') {
        $db->exec("ALTER TABLE `purchase_items` MODIFY COLUMN `medicine_id` INT NULL");
    }
} catch (Exception $e) {}

try {
    $stmt = $db->query("SHOW COLUMNS FROM purchase_items LIKE 'equipment_id'");
    $col = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($col && strtoupper($col['Null']) === 'NO') {
        $db->exec("ALTER TABLE `purchase_items` MODIFY COLUMN `equipment_id` INT NULL");
    }
} catch (Exception $e) {}

try {
    $stmt = $db->query("SHOW COLUMNS FROM purchase_items LIKE 'item_name'");
    if ($stmt->rowCount() == 0) {
        $db->exec("ALTER TABLE `purchase_items` 
            ADD COLUMN `item_name` VARCHAR(255) NULL AFTER `item_id`,
            ADD COLUMN `item_category` VARCHAR(100) NULL AFTER `item_name`,
            ADD COLUMN `item_unit` VARCHAR(50) NULL AFTER `item_category`,
            ADD COLUMN `item_supplier` VARCHAR(255) NULL AFTER `item_unit`,
            ADD COLUMN `item_expiry_date` DATE NULL AFTER `item_supplier`,
            ADD COLUMN `item_batch_number` VARCHAR(100) NULL AFTER `item_expiry_date`,
            ADD COLUMN `item_status` VARCHAR(20) DEFAULT 'active' AFTER `item_batch_number`,
            ADD COLUMN `item_reorder_level` INT DEFAULT 10 AFTER `item_status`
        ");
    }
} catch (Exception $e) {}

try {
    $stmt = $db->query("SHOW COLUMNS FROM purchases LIKE 'branch_id'");
    if ($stmt->rowCount() == 0) {
        $db->exec("ALTER TABLE `purchases` ADD COLUMN `branch_id` INT NULL AFTER `created_by_name`");
        $db->exec("UPDATE `purchases` SET `branch_id` = 1 WHERE `branch_id` IS NULL");
    }
} catch (Exception $e) {}

try {
    $stmt = $db->query("SHOW COLUMNS FROM purchases LIKE 'cancelled_reason'");
    if ($stmt->rowCount() == 0) {
        $db->exec("ALTER TABLE `purchases` ADD COLUMN `cancelled_reason` TEXT NULL AFTER `status`");
    }
} catch (Exception $e) {}

try {
    $stmt = $db->query("SHOW COLUMNS FROM purchases LIKE 'cancelled_by'");
    if ($stmt->rowCount() == 0) {
        $db->exec("ALTER TABLE `purchases` ADD COLUMN `cancelled_by` INT NULL AFTER `cancelled_reason`");
    }
} catch (Exception $e) {}

try {
    $stmt = $db->query("SHOW COLUMNS FROM purchases LIKE 'cancelled_by_name'");
    if ($stmt->rowCount() == 0) {
        $db->exec("ALTER TABLE `purchases` ADD COLUMN `cancelled_by_name` VARCHAR(100) NULL AFTER `cancelled_by`");
    }
} catch (Exception $e) {}

try {
    $stmt = $db->query("SHOW COLUMNS FROM purchases LIKE 'cancelled_at'");
    if ($stmt->rowCount() == 0) {
        $db->exec("ALTER TABLE `purchases` ADD COLUMN `cancelled_at` DATETIME NULL AFTER `cancelled_by_name`");
    }
} catch (Exception $e) {}

try {
    $stmt = $db->query("SHOW COLUMNS FROM purchases LIKE 'global_discount_type'");
    if ($stmt->rowCount() == 0) {
        $db->exec("ALTER TABLE `purchases` 
            ADD COLUMN `global_discount_type` VARCHAR(20) DEFAULT 'amount' AFTER `total_selling_value`,
            ADD COLUMN `global_discount_value` DECIMAL(12,2) DEFAULT 0 AFTER `global_discount_type`,
            ADD COLUMN `global_discount_amount` DECIMAL(12,2) DEFAULT 0 AFTER `global_discount_value`,
            ADD COLUMN `final_total_buying_cost` DECIMAL(12,2) DEFAULT 0 AFTER `global_discount_amount`,
            ADD COLUMN `final_total_selling_value` DECIMAL(12,2) DEFAULT 0 AFTER `final_total_buying_cost`
        ");
    }
} catch (Exception $e) {}

try {
    $stmt = $db->query("SHOW COLUMNS FROM purchases LIKE 'final_total_buying_cost'");
    if ($stmt->rowCount() == 0) {
        $db->exec("ALTER TABLE `purchases` ADD COLUMN `final_total_buying_cost` DECIMAL(12,2) DEFAULT 0 AFTER `global_discount_amount`");
    }
} catch (Exception $e) {}

try {
    $stmt = $db->query("SHOW INDEX FROM purchases WHERE Key_name = 'invoice_number' AND Non_unique = 0");
    if ($stmt->rowCount() > 0) {
        $db->exec("ALTER TABLE `purchases` DROP INDEX `invoice_number`");
        $db->exec("ALTER TABLE `purchases` ADD INDEX `idx_invoice_number` (`invoice_number`)");
    }
} catch (Exception $e) {}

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
    'unit' => 'Unit', 'dozen' => 'Dozen', 'litre' => 'Litre (L)',
    'bag' => 'Bag', 'carton' => 'Carton'
];

$purchase_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$purchase_type = isset($_GET['type']) ? $_GET['type'] : 'medicine';
$show_create_new = isset($_GET['create_new']) ? (int)$_GET['create_new'] : 0;

function formatMoney($amount) {
    if ($amount === null || $amount === '') return '0.00';
    return number_format((float)$amount, 2, '.', ',');
}

function formatMoneyNoDecimal($amount) {
    if ($amount === null || $amount === '') return '0';
    return number_format((float)$amount, 0, '.', ',');
}

function cleanMoney($value) { return str_replace(',', '', $value); }
function getMoney($value) { return floatval(cleanMoney($value)); }

function generateUniqueInvoiceNumber($db, $prefix, $date) {
    $max_attempts = 50;
    
    for ($attempt = 0; $attempt < $max_attempts; $attempt++) {
        $pattern = $prefix . '-' . $date . '-%';
        
        $stmt = $db->prepare("
            SELECT invoice_number 
            FROM purchases 
            WHERE invoice_number LIKE ? 
            ORDER BY invoice_number DESC 
            LIMIT 1
        ");
        $stmt->execute([$pattern]);
        $last_invoice = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($last_invoice) {
            $last_number = (int)substr($last_invoice['invoice_number'], -4);
            $new_number = $last_number + 1 + $attempt;
        } else {
            $new_number = 1 + $attempt;
        }
        
        if ($new_number > 9999) {
            $new_number = $new_number % 9999;
            if ($new_number == 0) $new_number = 1;
        }
        
        $candidate = $prefix . '-' . $date . '-' . str_pad($new_number, 4, '0', STR_PAD_LEFT);
        
        $stmt = $db->prepare("SELECT COUNT(*) as c FROM purchases WHERE invoice_number = ?");
        $stmt->execute([$candidate]);
        $exists = $stmt->fetch(PDO::FETCH_ASSOC)['c'] ?? 0;
        
        if ($exists == 0) {
            return $candidate;
        }
        
        usleep(50000);
    }
    
    return $prefix . '-' . $date . '-' . substr(time(), -4);
}

function getExistingReorderLevel($db, $item_name, $item_type, $branch_id) {
    if (empty($item_name)) return 0;
    
    $table = ($item_type === 'medicine') ? 'medications_inventory' : 'medical_equipment';
    $name_col = ($item_type === 'medicine') ? 'medication_name' : 'equipment_name';
    
    try {
        $stmt = $db->prepare("
            SELECT reorder_level 
            FROM {$table} 
            WHERE {$name_col} = ? 
              AND branch_id = ? 
              AND status != 'hidden'
            ORDER BY id ASC 
            LIMIT 1
        ");
        $stmt->execute([$item_name, $branch_id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($row && (int)$row['reorder_level'] > 0) {
            return (int)$row['reorder_level'];
        }
    } catch (Exception $e) {}
    
    return 0;
}

function updateAllBatchesReorderLevel($db, $item_name, $item_type, $branch_id, $new_reorder) {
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

function recalculatePurchaseTotals($db, $purchase_id) {
    $stmt = $db->prepare("
        SELECT COUNT(*) as total_items, SUM(quantity) as total_quantity,
               SUM(total_buying_cost) as total_buying_cost,
               SUM(total_selling_value) as total_selling_value
        FROM purchase_items WHERE purchase_id = ?
    ");
    $stmt->execute([$purchase_id]);
    $totals = $stmt->fetch(PDO::FETCH_ASSOC);
    
    $total_items = (int)($totals['total_items'] ?? 0);
    $total_quantity = (int)($totals['total_quantity'] ?? 0);
    $total_buying_cost = (float)($totals['total_buying_cost'] ?? 0);
    $total_selling_value = (float)($totals['total_selling_value'] ?? 0);
    
    $stmt = $db->prepare("SELECT global_discount_type, global_discount_value FROM purchases WHERE id = ?");
    $stmt->execute([$purchase_id]);
    $disc = $stmt->fetch(PDO::FETCH_ASSOC);
    
    $discount_type = $disc['global_discount_type'] ?? 'amount';
    $discount_value = (float)($disc['global_discount_value'] ?? 0);
    
    $global_discount_amount = 0;
    if ($discount_type === 'percent') {
        $pct = min(max($discount_value, 0), 100);
        $global_discount_amount = $total_buying_cost * ($pct / 100);
    } else {
        $global_discount_amount = min(max($discount_value, 0), $total_buying_cost);
    }
    
    $final_total_buying_cost = $total_buying_cost - $global_discount_amount;
    if ($final_total_buying_cost < 0) $final_total_buying_cost = 0;
    
    $final_total_selling_value = $total_selling_value;
    
    $stmt = $db->prepare("
        UPDATE purchases SET 
            total_items = ?, total_quantity = ?,
            total_buying_cost = ?, total_selling_value = ?,
            global_discount_amount = ?, final_total_buying_cost = ?,
            final_total_selling_value = ?,
            updated_at = NOW()
        WHERE id = ?
    ");
    $stmt->execute([
        $total_items, $total_quantity,
        $total_buying_cost, $total_selling_value,
        $global_discount_amount, $final_total_buying_cost,
        $final_total_selling_value,
        $purchase_id
    ]);
    
    return [
        'total_items' => $total_items,
        'total_quantity' => $total_quantity,
        'total_buying_cost' => $total_buying_cost,
        'total_selling_value' => $total_selling_value,
        'global_discount_amount' => $global_discount_amount,
        'final_total_buying_cost' => $final_total_buying_cost,
        'final_total_selling_value' => $final_total_selling_value
    ];
}

// ================================================================
// PROCESS POST REQUESTS
// ================================================================
$message = '';
$message_type = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    if ($action === 'join_purchase') {
        $purchase_id_join = (int)($_POST['purchase_id'] ?? 0);
        
        if ($purchase_id_join > 0) {
            $stmt = $db->prepare("SELECT id, status, invoice_number, purchase_type FROM purchases WHERE id = ? AND status = 'IN_PROGRESS' AND branch_id = ?");
            $stmt->execute([$purchase_id_join, $user_branch_id]);
            $purchase = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($purchase) {
                header('Location: purchases.php?id=' . $purchase_id_join . '&type=' . $purchase['purchase_type']);
                exit;
            } else {
                $message = "❌ This purchase is not available or belongs to a different branch.";
                $message_type = 'error';
            }
        }
    }
    
    if ($action === 'create_purchase') {
        $purchase_type_new = $_POST['purchase_type'] ?? 'medicine';
        $force_new = isset($_POST['force_new']) ? (int)$_POST['force_new'] : 0;
        
        if (!$force_new) {
            $stmt = $db->prepare("
                SELECT p.id, p.invoice_number 
                FROM purchases p 
                WHERE p.status = 'IN_PROGRESS' 
                AND p.purchase_type = ? 
                AND p.created_by = ? 
                AND p.branch_id = ? 
                LIMIT 1
            ");
            $stmt->execute([$purchase_type_new, $user_id, $user_branch_id]);
            $creator_purchase = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($creator_purchase) {
                $_SESSION['purchase_message'] = "You already have an IN_PROGRESS purchase: <strong>{$creator_purchase['invoice_number']}</strong>. Continue adding items or click 'Create New' to start fresh.";
                $_SESSION['purchase_message_type'] = 'info';
                header('Location: purchases.php?id=' . $creator_purchase['id'] . '&type=' . $purchase_type_new);
                exit;
            }
        }
        
        $date = date('Ymd');
        $prefix = $purchase_type_new === 'medicine' ? 'INV-MED' : 'INV-EQP';
        $invoice_number = generateUniqueInvoiceNumber($db, $prefix, $date);
        
        try {
            $stmt = $db->prepare("
                INSERT INTO purchases (invoice_number, purchase_type, created_by, created_by_name, branch_id, status, created_at) 
                VALUES (?, ?, ?, ?, ?, 'IN_PROGRESS', NOW())
            ");
            $stmt->execute([$invoice_number, $purchase_type_new, $user_id, $user_full_name, $user_branch_id]);
            $new_purchase_id = $db->lastInsertId();
            
            $_SESSION['purchase_message'] = "✅ New " . ucfirst($purchase_type_new) . " purchase created! Invoice: <strong>$invoice_number</strong>";
            $_SESSION['purchase_message_type'] = 'success';
            header('Location: purchases.php?id=' . $new_purchase_id . '&type=' . $purchase_type_new);
            exit;
            
        } catch (PDOException $e) {
            $message = "❌ Error: " . $e->getMessage();
            $message_type = 'error';
        }
    }
    
    // ADD MEDICINE
    if ($action === 'add_medicine') {
        $purchase_id_post = (int)($_POST['purchase_id'] ?? 0);
        $medication_name = trim($_POST['medication_name'] ?? '');
        $quantity = (int)($_POST['quantity'] ?? 0);
        $buying_price = (float)str_replace(',', '', $_POST['buying_price'] ?? 0);
        $selling_price = (float)str_replace(',', '', $_POST['selling_price'] ?? 0);
        $expiry_date = $_POST['expiry_date'] ?? '';
        $batch_number = trim($_POST['batch_number'] ?? '');
        $category = trim($_POST['category'] ?? '');
        
        if ($category === '__other__' && !empty($_POST['category_manual'])) $category = trim($_POST['category_manual']);
        if (empty($category)) $category = 'Other';
        
        $unit = trim($_POST['unit'] ?? 'pcs');
        if (empty($unit) && !empty($_POST['unit_manual'])) $unit = trim($_POST['unit_manual']);
        if (empty($unit) || $unit === '__other__') $unit = 'pcs';
        
        $posted_reorder = (int)($_POST['reorder_level'] ?? 10);
        $existing_reorder = getExistingReorderLevel($db, $medication_name, 'medicine', $user_branch_id);
        $reorder_changed = false;
        $batches_updated = 0;
        
        if ($existing_reorder > 0) {
            if ($posted_reorder > 0 && $posted_reorder !== $existing_reorder) {
                $batches_updated = updateAllBatchesReorderLevel($db, $medication_name, 'medicine', $user_branch_id, $posted_reorder);
                $final_reorder_level = $posted_reorder;
                $reorder_changed = true;
            } else {
                $final_reorder_level = $existing_reorder;
            }
        } else {
            $final_reorder_level = $posted_reorder > 0 ? $posted_reorder : 10;
        }
        
        $supplier = trim($_POST['supplier'] ?? '');
        $status = $_POST['status'] ?? 'active';
        
        if (empty($batch_number)) $batch_number = 'BATCH-' . date('Ymd') . '-' . strtoupper(substr(uniqid(), -6));
        
        $stmt = $db->prepare("SELECT status, created_by, purchase_type, branch_id FROM purchases WHERE id = ?");
        $stmt->execute([$purchase_id_post]);
        $purchase = $stmt->fetch(PDO::FETCH_ASSOC);
        
        $errors = [];
        if (!$purchase) $errors[] = 'Purchase not found';
        elseif ($purchase['status'] !== 'IN_PROGRESS') $errors[] = 'Purchase is completed';
        elseif ($purchase['branch_id'] != $user_branch_id) $errors[] = 'This purchase belongs to a different branch.';
        if ($quantity <= 0) $errors[] = 'Quantity must be > 0';
        if (empty($medication_name)) $errors[] = 'Medicine name is required';
        if (empty($expiry_date)) $errors[] = 'Expiry date is required';
        
        if (empty($errors)) {
            try {
                $stmt = $db->prepare("
                    INSERT INTO purchase_items 
                    (purchase_id, item_type, item_id, item_name, item_category, item_unit, 
                     item_supplier, item_expiry_date, item_batch_number, item_status, item_reorder_level,
                     quantity, buying_price, selling_price, 
                     total_buying_cost, total_selling_value, added_by, added_by_name, added_at)
                    VALUES (?, 'medicine', NULL, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
                ");
                $stmt->execute([
                    $purchase_id_post, $medication_name, $category, $unit,
                    $supplier, $expiry_date, $batch_number, $status, $final_reorder_level,
                    $quantity, $buying_price, $selling_price,
                    $quantity * $buying_price, $quantity * $selling_price,
                    $user_id, $user_full_name
                ]);
                
                recalculatePurchaseTotals($db, $purchase_id_post);
                
                $reorder_msg = '';
                if ($reorder_changed) {
                    $reorder_msg = " ⚠️ Reorder level imebadilishwa kuwa <strong>{$final_reorder_level}</strong> kwa batches ZOTE ({$batches_updated} batches updated).";
                } elseif ($existing_reorder > 0) {
                    $reorder_msg = " (Reorder: {$final_reorder_level} — shared by all)";
                } else {
                    $reorder_msg = " (Reorder: {$final_reorder_level} — new item)";
                }
                
                $_SESSION['purchase_message'] = "✅ Medicine <strong>" . htmlspecialchars($medication_name) . "</strong> x $quantity added (Batch: $batch_number)$reorder_msg";
                $_SESSION['purchase_message_type'] = 'success';
                header('Location: purchases.php?id=' . $purchase_id_post . '&type=medicine');
                exit;
            } catch (Exception $e) {
                $message = "❌ Error: " . $e->getMessage();
                $message_type = 'error';
            }
        }
        
        if (!empty($errors)) { $message = implode('<br>', $errors); $message_type = 'error'; }
    }
    
    // ADD EQUIPMENT
    if ($action === 'add_equipment') {
        $purchase_id_post = (int)($_POST['purchase_id'] ?? 0);
        $equipment_name = trim($_POST['equipment_name'] ?? '');
        $quantity = (int)($_POST['quantity'] ?? 0);
        $buying_price = (float)str_replace(',', '', $_POST['buying_price'] ?? 0);
        $selling_price = (float)str_replace(',', '', $_POST['selling_price'] ?? 0);
        $expiry_date = $_POST['expiry_date'] ?? '';
        $batch_number = trim($_POST['batch_number'] ?? '');
        $category = trim($_POST['category'] ?? '');
        
        if ($category === '__other__' && !empty($_POST['category_manual'])) $category = trim($_POST['category_manual']);
        if (empty($category)) $category = 'Other';
        
        $unit = trim($_POST['unit'] ?? 'pcs');
        if (empty($unit) && !empty($_POST['unit_manual'])) $unit = trim($_POST['unit_manual']);
        if (empty($unit) || $unit === '__other__') $unit = 'pcs';
        
        $posted_reorder = (int)($_POST['reorder_level'] ?? 5);
        $existing_reorder = getExistingReorderLevel($db, $equipment_name, 'equipment', $user_branch_id);
        $reorder_changed = false;
        $batches_updated = 0;
        
        if ($existing_reorder > 0) {
            if ($posted_reorder > 0 && $posted_reorder !== $existing_reorder) {
                $batches_updated = updateAllBatchesReorderLevel($db, $equipment_name, 'equipment', $user_branch_id, $posted_reorder);
                $final_reorder_level = $posted_reorder;
                $reorder_changed = true;
            } else {
                $final_reorder_level = $existing_reorder;
            }
        } else {
            $final_reorder_level = $posted_reorder > 0 ? $posted_reorder : 5;
        }
        
        $supplier = trim($_POST['supplier'] ?? '');
        $status = $_POST['status'] ?? 'active';
        
        if (empty($batch_number)) $batch_number = 'EQP-' . date('Ymd') . '-' . strtoupper(substr(uniqid(), -6));
        if (empty($expiry_date)) $expiry_date = null;
        
        $stmt = $db->prepare("SELECT status, created_by, purchase_type, branch_id FROM purchases WHERE id = ?");
        $stmt->execute([$purchase_id_post]);
        $purchase = $stmt->fetch(PDO::FETCH_ASSOC);
        
        $errors = [];
        if (!$purchase) $errors[] = 'Purchase not found';
        elseif ($purchase['status'] !== 'IN_PROGRESS') $errors[] = 'Purchase is completed';
        elseif ($purchase['branch_id'] != $user_branch_id) $errors[] = 'This purchase belongs to a different branch.';
        if ($quantity <= 0) $errors[] = 'Quantity must be > 0';
        if (empty($equipment_name)) $errors[] = 'Equipment name is required';
        
        if (empty($errors)) {
            try {
                $stmt = $db->prepare("
                    INSERT INTO purchase_items 
                    (purchase_id, item_type, item_id, item_name, item_category, item_unit, 
                     item_supplier, item_expiry_date, item_batch_number, item_status, item_reorder_level,
                     quantity, buying_price, selling_price, 
                     total_buying_cost, total_selling_value, added_by, added_by_name, added_at)
                    VALUES (?, 'equipment', NULL, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
                ");
                $stmt->execute([
                    $purchase_id_post, $equipment_name, $category, $unit,
                    $supplier, $expiry_date, $batch_number, $status, $final_reorder_level,
                    $quantity, $buying_price, $selling_price,
                    $quantity * $buying_price, $quantity * $selling_price,
                    $user_id, $user_full_name
                ]);
                
                recalculatePurchaseTotals($db, $purchase_id_post);
                
                $reorder_msg = '';
                if ($reorder_changed) {
                    $reorder_msg = " ⚠️ Reorder level imebadilishwa kuwa <strong>{$final_reorder_level}</strong> kwa batches ZOTE ({$batches_updated} batches updated).";
                } elseif ($existing_reorder > 0) {
                    $reorder_msg = " (Reorder: {$final_reorder_level} — shared by all)";
                } else {
                    $reorder_msg = " (Reorder: {$final_reorder_level} — new item)";
                }
                
                $_SESSION['purchase_message'] = "✅ Equipment <strong>" . htmlspecialchars($equipment_name) . "</strong> x $quantity added (Batch: $batch_number)$reorder_msg";
                $_SESSION['purchase_message_type'] = 'success';
                header('Location: purchases.php?id=' . $purchase_id_post . '&type=equipment');
                exit;
            } catch (Exception $e) {
                $message = "❌ Error: " . $e->getMessage();
                $message_type = 'error';
            }
        }
        
        if (!empty($errors)) { $message = implode('<br>', $errors); $message_type = 'error'; }
    }
    
    // UPDATE GLOBAL DISCOUNT
    if ($action === 'update_global_discount') {
        $purchase_id_post = (int)($_POST['purchase_id'] ?? 0);
        $discount_type = $_POST['global_discount_type'] ?? 'amount';
        $discount_value = (float)str_replace(',', '', $_POST['global_discount_value'] ?? 0);
        
        if (!in_array($discount_type, ['amount', 'percent'])) $discount_type = 'amount';
        
        if ($discount_type === 'percent') {
            $discount_value = min(max($discount_value, 0), 100);
        } else {
            $discount_value = max($discount_value, 0);
        }
        
        $stmt = $db->prepare("SELECT status, branch_id FROM purchases WHERE id = ?");
        $stmt->execute([$purchase_id_post]);
        $purchase = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($purchase && $purchase['status'] === 'IN_PROGRESS' && $purchase['branch_id'] == $user_branch_id) {
            try {
                $stmt = $db->prepare("
                    UPDATE purchases SET 
                        global_discount_type = ?,
                        global_discount_value = ?,
                        updated_at = NOW()
                    WHERE id = ?
                ");
                $stmt->execute([$discount_type, $discount_value, $purchase_id_post]);
                
                $result = recalculatePurchaseTotals($db, $purchase_id_post);
                
                $display = $discount_type === 'percent' 
                    ? number_format($discount_value, 2) . '%' 
                    : 'TSh ' . number_format($discount_value);
                
                $_SESSION['purchase_message'] = "✅ Discount updated: <strong>$display</strong> = TSh " . number_format($result['global_discount_amount']) . " (imepunguza buying cost)";
                $_SESSION['purchase_message_type'] = 'success';
                header('Location: purchases.php?id=' . $purchase_id_post . '&type=' . $purchase_type);
                exit;
            } catch (Exception $e) {
                $message = "❌ Error: " . $e->getMessage();
                $message_type = 'error';
            }
        } else {
            $message = "❌ Cannot update discount for this purchase.";
            $message_type = 'error';
        }
    }
    
    // COMPLETE PURCHASE
    if ($action === 'complete_purchase') {
        $purchase_id_post = (int)($_POST['purchase_id'] ?? 0);
        
        $stmt = $db->prepare("
            SELECT id, status, created_by, invoice_number, purchase_type, branch_id, total_items,
                   total_buying_cost, global_discount_amount, final_total_buying_cost
            FROM purchases WHERE id = ? AND branch_id = ?
        ");
        $stmt->execute([$purchase_id_post, $user_branch_id]);
        $purchase = $stmt->fetch(PDO::FETCH_ASSOC);
        
        $errors = [];
        if (!$purchase) $errors[] = 'Purchase not found or belongs to a different branch';
        elseif ($purchase['status'] !== 'IN_PROGRESS') $errors[] = 'This purchase is already completed';
        elseif ($purchase['created_by'] != $user_id) $errors[] = 'Only the creator of this purchase can complete it';
        elseif ($purchase['total_items'] <= 0) $errors[] = 'Cannot complete empty purchase';
        
        if (empty($errors)) {
            try {
                $db->beginTransaction();
                
                $stmt = $db->prepare("SELECT * FROM purchase_items WHERE purchase_id = ?");
                $stmt->execute([$purchase_id_post]);
                $items = $stmt->fetchAll(PDO::FETCH_ASSOC);
                
                $global_discount = (float)($purchase['global_discount_amount'] ?? 0);
                $total_buying = (float)($purchase['total_buying_cost'] ?? 0);
                $discount_ratio = ($total_buying > 0) ? ($global_discount / $total_buying) : 0;
                
                $batches_created = 0;
                $reorder_updates = 0;
                
                foreach ($items as $item) {
                    $final_unit_cost = $item['buying_price'] * (1 - $discount_ratio);
                    
                    $item_type = $item['item_type'];
                    $final_item_reorder = (int)($item['item_reorder_level'] ?: 10);
                    
                    $existing_reorder = getExistingReorderLevel($db, $item['item_name'], $item_type, $purchase['branch_id']);
                    if ($existing_reorder > 0 && $final_item_reorder !== $existing_reorder) {
                        $updated = updateAllBatchesReorderLevel($db, $item['item_name'], $item_type, $purchase['branch_id'], $final_item_reorder);
                        $reorder_updates += $updated;
                    }
                    
                    if ($item_type === 'medicine') {
                        $stmt = $db->prepare("
                            INSERT INTO medications_inventory 
                            (medication_name, category, unit, quantity, reorder_level, 
                             unit_cost, selling_price, supplier, expiry_date, batch_number, 
                             branch_id, status, added_by, added_by_name, created_at)
                            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
                        ");
                        $stmt->execute([
                            $item['item_name'], 
                            $item['item_category'] ?: 'Other', 
                            $item['item_unit'] ?: 'pcs',
                            $item['quantity'], 
                            $final_item_reorder,
                            $final_unit_cost,
                            $item['selling_price'],
                            $item['item_supplier'],
                            $item['item_expiry_date'], 
                            $item['item_batch_number'],
                            $purchase['branch_id'], 
                            $item['item_status'] ?: 'active',
                            $item['added_by'] ?: $user_id, 
                            $item['added_by_name'] ?: $user_full_name
                        ]);
                        $batches_created++;
                    } else {
                        $stmt = $db->prepare("
                            INSERT INTO medical_equipment 
                            (equipment_name, category, unit, quantity, reorder_level, 
                             unit_cost, selling_price, supplier, expiry_date, batch_number, 
                             branch_id, status, added_by, added_by_name, created_at)
                            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
                        ");
                        $stmt->execute([
                            $item['item_name'], 
                            $item['item_category'] ?: 'Other', 
                            $item['item_unit'] ?: 'pcs',
                            $item['quantity'], 
                            $final_item_reorder,
                            $final_unit_cost,
                            $item['selling_price'],
                            $item['item_supplier'],
                            $item['item_expiry_date'], 
                            $item['item_batch_number'],
                            $purchase['branch_id'], 
                            $item['item_status'] ?: 'active',
                            $item['added_by'] ?: $user_id, 
                            $item['added_by_name'] ?: $user_full_name
                        ]);
                        $batches_created++;
                    }
                }
                
                $stmt = $db->prepare("UPDATE purchases SET status = 'COMPLETED', completed_at = NOW(), updated_at = NOW() WHERE id = ? AND branch_id = ?");
                $stmt->execute([$purchase_id_post, $user_branch_id]);
                
                $db->commit();
                
                $discount_msg = '';
                if (($purchase['global_discount_amount'] ?? 0) > 0) {
                    $discount_msg = " (Discount: TSh " . number_format($purchase['global_discount_amount']) . " imepunguza buying cost)";
                }
                
                $reorder_msg = '';
                if ($reorder_updates > 0) {
                    $reorder_msg = " ⚠️ Reorder level ya batches {$reorder_updates} ilibadilishwa.";
                }
                
                $_SESSION['purchase_message'] = "✅ Purchase <strong>{$purchase['invoice_number']}</strong> completed! ($batches_created batches created)$discount_msg$reorder_msg";
                $_SESSION['purchase_message_type'] = 'success';
                header('Location: purchases.php?id=' . $purchase_id_post . '&type=' . $purchase['purchase_type']);
                exit;
                
            } catch (Exception $e) {
                $db->rollBack();
                $message = "❌ Error: " . $e->getMessage();
                $message_type = 'error';
            }
        } else {
            $message = implode('<br>', $errors);
            $message_type = 'error';
        }
    }
    
    if ($action === 'cancel_purchase') {
        $purchase_id_post = (int)($_POST['purchase_id'] ?? 0);
        $cancel_reason = trim($_POST['cancel_reason_final'] ?? $_POST['cancel_reason'] ?? 'Cancelled by creator');
        
        $stmt = $db->prepare("SELECT id, status, created_by, invoice_number FROM purchases WHERE id = ? AND branch_id = ?");
        $stmt->execute([$purchase_id_post, $user_branch_id]);
        $purchase = $stmt->fetch(PDO::FETCH_ASSOC);
        
        $errors = [];
        if (!$purchase) $errors[] = 'Purchase not found';
        elseif ($purchase['status'] !== 'IN_PROGRESS') $errors[] = 'Only IN_PROGRESS can be cancelled';
        elseif ($purchase['created_by'] != $user_id) $errors[] = 'Only creator can cancel';
        
        if (empty($errors)) {
            try {
                $db->beginTransaction();
                $stmt = $db->prepare("DELETE FROM purchase_items WHERE purchase_id = ?");
                $stmt->execute([$purchase_id_post]);
                
                $stmt = $db->prepare("
                    UPDATE purchases SET status = 'CANCELLED', cancelled_reason = ?, 
                        cancelled_by = ?, cancelled_by_name = ?, cancelled_at = NOW(), updated_at = NOW()
                    WHERE id = ? AND branch_id = ?
                ");
                $stmt->execute([$cancel_reason, $user_id, $user_full_name, $purchase_id_post, $user_branch_id]);
                
                $db->commit();
                
                $_SESSION['purchase_message'] = "🗑️ Purchase <strong>{$purchase['invoice_number']}</strong> cancelled!";
                $_SESSION['purchase_message_type'] = 'success';
                header('Location: purchases.php');
                exit;
                
            } catch (Exception $e) {
                $db->rollBack();
                $message = "❌ Error: " . $e->getMessage();
                $message_type = 'error';
            }
        } else {
            $message = implode('<br>', $errors);
            $message_type = 'error';
        }
    }
    
    if ($action === 'delete_item') {
        $item_id = (int)($_POST['item_id'] ?? 0);
        $purchase_id_post = (int)($_POST['purchase_id'] ?? 0);
        
        $stmt = $db->prepare("SELECT status FROM purchases WHERE id = ? AND branch_id = ?");
        $stmt->execute([$purchase_id_post, $user_branch_id]);
        $purchase = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($purchase && $purchase['status'] === 'IN_PROGRESS') {
            try {
                $stmt = $db->prepare("DELETE FROM purchase_items WHERE id = ? AND purchase_id = ?");
                $stmt->execute([$item_id, $purchase_id_post]);
                
                recalculatePurchaseTotals($db, $purchase_id_post);
                
                $_SESSION['purchase_message'] = "✅ Item removed!";
                $_SESSION['purchase_message_type'] = 'success';
                header('Location: purchases.php?id=' . $purchase_id_post . '&type=' . $purchase_type);
                exit;
                
            } catch (Exception $e) {
                $message = "❌ Error: " . $e->getMessage();
                $message_type = 'error';
            }
        }
    }
}

if (isset($_SESSION['purchase_message'])) {
    $message = $_SESSION['purchase_message'];
    $message_type = $_SESSION['purchase_message_type'] ?? 'success';
    unset($_SESSION['purchase_message']);
    unset($_SESSION['purchase_message_type']);
}

// ================================================================
// GET PURCHASE DATA
// ================================================================
$current_purchase = null;
$purchase_items = [];
$is_creator = false;
$can_edit = false;
$can_cancel = false;
$all_medicines = [];
$all_equipment = [];

if ($purchase_id > 0) {
    $stmt = $db->prepare("
        SELECT p.*, u.full_name as creator_name 
        FROM purchases p
        LEFT JOIN users u ON p.created_by = u.id
        WHERE p.id = ? AND p.branch_id = ?
    ");
    $stmt->execute([$purchase_id, $user_branch_id]);
    $current_purchase = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($current_purchase) {
        $is_creator = ($current_purchase['created_by'] == $user_id);
        $can_edit = ($current_purchase['status'] === 'IN_PROGRESS');
        $can_cancel = ($is_creator && $current_purchase['status'] === 'IN_PROGRESS');
        
        if (!isset($current_purchase['global_discount_type']) || empty($current_purchase['global_discount_type'])) {
            $current_purchase['global_discount_type'] = 'amount';
        }
        if (!isset($current_purchase['global_discount_value'])) {
            $current_purchase['global_discount_value'] = 0;
        }
        if (!isset($current_purchase['global_discount_amount'])) {
            $current_purchase['global_discount_amount'] = 0;
        }
        if (!isset($current_purchase['final_total_buying_cost']) || $current_purchase['final_total_buying_cost'] == 0) {
            $current_purchase['final_total_buying_cost'] = $current_purchase['total_buying_cost'] ?? 0;
        }
        if (!isset($current_purchase['final_total_selling_value']) || $current_purchase['final_total_selling_value'] == 0) {
            $current_purchase['final_total_selling_value'] = $current_purchase['total_selling_value'] ?? 0;
        }
        
        $stmt = $db->prepare("
            SELECT pi.*, u.full_name as added_by_full_name
            FROM purchase_items pi
            LEFT JOIN users u ON pi.added_by = u.id
            WHERE pi.purchase_id = ?
            ORDER BY pi.added_at DESC
        ");
        $stmt->execute([$purchase_id]);
        $purchase_items = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // ============================================================
        // ✅ V15: MEDICINES AUTOCOMPLETE — INCLUDE OUT OF STOCK
        // Tunachukua batches zote zenye status != 'hidden' (hata qty=0)
        // Kwa hiyo dawa out of stock inaonekana na bei za zamani
        // ============================================================
        $stmt = $db->prepare("
            SELECT 
                mi.medication_name, mi.id, mi.category, mi.unit, mi.reorder_level,
                mi.selling_price, mi.unit_cost AS buying_price, mi.supplier,
                mi.batch_number AS last_batch_number,
                COUNT(DISTINCT CASE WHEN mi2.quantity > 0 THEN mi2.id END) AS batch_count,
                SUM(COALESCE(mi2.quantity, 0)) AS total_quantity
            FROM medications_inventory mi
            INNER JOIN (
                SELECT medication_name, MAX(id) AS max_id
                FROM medications_inventory
                WHERE branch_id = ? AND status != 'hidden'
                GROUP BY medication_name
            ) latest ON mi.id = latest.max_id
            LEFT JOIN medications_inventory mi2
                ON mi2.medication_name = mi.medication_name
               AND mi2.branch_id = mi.branch_id
               AND mi2.status != 'hidden'
            WHERE mi.branch_id = ? AND mi.status != 'hidden'
            GROUP BY mi.medication_name, mi.id
            ORDER BY mi.medication_name
        ");
        $stmt->execute([$user_branch_id, $user_branch_id]);
        $all_medicines = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // ============================================================
        // ✅ V15: EQUIPMENT AUTOCOMPLETE — INCLUDE OUT OF STOCK
        // ============================================================
        $stmt = $db->prepare("
            SELECT 
                me.equipment_name, me.id, me.category, me.unit, me.reorder_level,
                me.selling_price, me.unit_cost AS buying_price, me.supplier,
                me.batch_number AS last_batch_number,
                COUNT(DISTINCT CASE WHEN me2.quantity > 0 THEN me2.id END) AS batch_count,
                SUM(COALESCE(me2.quantity, 0)) AS total_quantity
            FROM medical_equipment me
            INNER JOIN (
                SELECT equipment_name, MAX(id) AS max_id
                FROM medical_equipment
                WHERE branch_id = ? AND status != 'hidden'
                GROUP BY equipment_name
            ) latest ON me.id = latest.max_id
            LEFT JOIN medical_equipment me2
                ON me2.equipment_name = me.equipment_name
               AND me2.branch_id = me.branch_id
               AND me2.status != 'hidden'
            WHERE me.branch_id = ? AND me.status != 'hidden'
            GROUP BY me.equipment_name, me.id
            ORDER BY me.equipment_name
        ");
        $stmt->execute([$user_branch_id, $user_branch_id]);
        $all_equipment = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}

$in_progress_purchases = [];
$stmt = $db->prepare("
    SELECT p.*, u.full_name as creator_name 
    FROM purchases p
    LEFT JOIN users u ON p.created_by = u.id
    WHERE p.status = 'IN_PROGRESS' AND p.branch_id = ?
    ORDER BY p.created_at DESC
");
$stmt->execute([$user_branch_id]);
$in_progress_purchases = $stmt->fetchAll(PDO::FETCH_ASSOC);

$completed_purchases = [];
$stmt = $db->prepare("
    SELECT p.*, u.full_name as creator_name 
    FROM purchases p
    LEFT JOIN users u ON p.created_by = u.id
    WHERE p.status = 'COMPLETED' AND p.branch_id = ?
    ORDER BY p.completed_at DESC
    LIMIT 50
");
$stmt->execute([$user_branch_id]);
$completed_purchases = $stmt->fetchAll(PDO::FETCH_ASSOC);

$cancelled_purchases = [];
try {
    $stmt = $db->prepare("
        SELECT p.*, u.full_name as creator_name 
        FROM purchases p
        LEFT JOIN users u ON p.created_by = u.id
        WHERE p.status = 'CANCELLED' AND p.branch_id = ?
        ORDER BY COALESCE(p.cancelled_at, p.updated_at, p.created_at) DESC
        LIMIT 20
    ");
    $stmt->execute([$user_branch_id]);
    $cancelled_purchases = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $stmt = $db->prepare("
        SELECT p.*, u.full_name as creator_name 
        FROM purchases p
        LEFT JOIN users u ON p.created_by = u.id
        WHERE p.status = 'CANCELLED' AND p.branch_id = ?
        ORDER BY p.created_at DESC LIMIT 20
    ");
    $stmt->execute([$user_branch_id]);
    $cancelled_purchases = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

$has_own_med = false;
$has_own_equip = false;
foreach ($in_progress_purchases as $p) {
    if ($p['created_by'] == $user_id && $p['purchase_type'] === 'medicine') $has_own_med = true;
    if ($p['created_by'] == $user_id && $p['purchase_type'] === 'equipment') $has_own_equip = true;
}

$unread_notifications = 0;
try {
    $stmt = $db->prepare("SELECT COUNT(*) as total FROM notifications WHERE user_id = ? AND is_read = 0");
    $stmt->execute([$user_id]);
    $unread_notifications = $stmt->fetch(PDO::FETCH_ASSOC)['total'] ?? 0;
} catch (Exception $e) {}

$med_reorder_map = [];
foreach ($all_medicines as $med) {
    $med_reorder_map[strtolower(trim($med['medication_name']))] = [
        'reorder_level' => (int)$med['reorder_level'],
        'batch_count' => (int)$med['batch_count'],
        'total_quantity' => (int)$med['total_quantity'],
        'category' => $med['category'],
        'unit' => $med['unit'],
        'selling_price' => (float)$med['selling_price'],
        'buying_price' => (float)$med['buying_price'],
        'supplier' => $med['supplier'],
        'last_batch_number' => $med['last_batch_number']
    ];
}

$equip_reorder_map = [];
foreach ($all_equipment as $eq) {
    $equip_reorder_map[strtolower(trim($eq['equipment_name']))] = [
        'reorder_level' => (int)$eq['reorder_level'],
        'batch_count' => (int)$eq['batch_count'],
        'total_quantity' => (int)$eq['total_quantity'],
        'category' => $eq['category'],
        'unit' => $eq['unit'],
        'selling_price' => (float)$eq['selling_price'],
        'buying_price' => (float)$eq['buying_price'],
        'supplier' => $eq['supplier'],
        'last_batch_number' => $eq['last_batch_number']
    ];
}

$profile_pic_url = !empty($profile_pic) ? '/dispensary_system/frontend/assets/uploads/profiles/' . $profile_pic : '/dispensary_system/frontend/assets/uploads/profiles/default_avatar.png';
$logo_path = '/dispensary_system/frontend/assets/uploads/profiles/braick_logo.PNG';

include_once __DIR__ . '/../../components/pharmacy_header.php';
include_once __DIR__ . '/../../components/pharmacy_sidebar.php';
?>

<style>
    :root {
        --pp-primary: #0B5ED7;
        --pp-primary-dark: #0A4CA8;
        --pp-primary-light: #E8F0FE;
        --pp-success: #059669;
        --pp-success-dark: #047857;
        --pp-success-light: #D1FAE5;
        --pp-warning: #D97706;
        --pp-warning-light: #FEF3C7;
        --pp-danger: #DC2626;
        --pp-danger-light: #FEE2E2;
        --pp-purple: #7C3AED;
        --pp-purple-light: #EDE9FE;
        --pp-teal: #0D9488;
        --pp-teal-light: #CCFBF1;
        --pp-bg-body: #F1F5F9;
        --pp-bg-card: #FFFFFF;
        --pp-border-color: #E2E8F0;
        --pp-text-primary: #1E293B;
        --pp-text-secondary: #64748B;
        --pp-text-muted: #94A3B8;
    }
    
    [data-theme="dark"] {
        --pp-bg-body: #0F172A;
        --pp-bg-card: #1E293B;
        --pp-border-color: #334155;
        --pp-text-primary: #F1F5F9;
        --pp-text-secondary: #94A3B8;
        --pp-text-muted: #64748B;
    }
    
    .main-content-pp {
        margin-left: 270px;
        margin-top: 68px;
        padding: 28px 32px;
        min-height: calc(100vh - 68px);
        background: var(--pp-bg-body);
    }
    
    .page-header-box-pp {
        background: linear-gradient(135deg, #0B5ED7, #0A4CA8);
        border-radius: 16px;
        padding: 18px 24px;
        margin-bottom: 20px;
        display: flex;
        justify-content: space-between;
        align-items: center;
        flex-wrap: wrap;
        gap: 10px;
        box-shadow: 0 4px 20px rgba(11, 94, 215, 0.25);
        position: relative;
        overflow: hidden;
    }
    
    .page-header-box-pp::before {
        content: '';
        position: absolute;
        top: -60%; right: -10%;
        width: 400px; height: 400px;
        background: rgba(255,255,255,0.05);
        border-radius: 50%;
        pointer-events: none;
    }
    
    .page-header-box-pp.equipment-mode { background: linear-gradient(135deg, #7C3AED, #5B21B6); }
    
    .page-header-box-pp .page-title-pp {
        color: white; font-size: 1.4rem; font-weight: 700;
        display: flex; align-items: center; gap: 8px;
        flex-wrap: wrap; position: relative; z-index: 1; margin: 0;
    }
    
    .page-header-box-pp .role-badge-display {
        background: rgba(255,255,255,0.2); color: white;
        padding: 2px 10px; border-radius: 20px;
        font-size: 0.55rem; font-weight: 600; text-transform: uppercase;
    }
    
    .page-header-box-pp .branch-name-display {
        background: rgba(255,255,255,0.15); padding: 2px 12px;
        border-radius: 20px; font-size: 0.7rem; font-weight: 500;
        color: white;
    }
    
    .page-header-box-pp .page-subtitle-pp {
        color: rgba(255,255,255,0.85); font-size: 0.8rem;
        display: flex; align-items: center; gap: 6px;
        flex-wrap: wrap; position: relative; z-index: 1; margin-top: 4px;
    }
    
    .header-badge-pp {
        background: rgba(255,255,255,0.15); color: white;
        padding: 2px 10px; border-radius: 20px;
        font-size: 0.6rem; font-weight: 500;
        display: inline-flex; align-items: center; gap: 4px;
    }
    
    .header-actions-pp {
        display: flex; gap: 8px; flex-wrap: wrap; align-items: center;
        position: relative; z-index: 1;
    }
    
    .btn-pp {
        display: inline-flex; align-items: center; gap: 6px;
        padding: 8px 18px; border-radius: 10px;
        font-weight: 600; font-size: 0.82rem;
        transition: all 0.3s ease; cursor: pointer;
        text-decoration: none; border: none; font-family: inherit;
    }
    .btn-pp:hover { transform: translateY(-2px); }
    
    .btn-back-header-pp {
        background: rgba(255,255,255,0.2); color: white;
        border: 2px solid rgba(255,255,255,0.3);
        backdrop-filter: blur(4px);
    }
    .btn-back-header-pp:hover {
        background: rgba(255,255,255,0.3);
        border-color: rgba(255,255,255,0.5); color: white;
    }
    
    .btn-add-purchase-pp {
        background: #059669; color: white;
        padding: 10px 24px; font-weight: 700;
        font-size: 0.9rem; border-radius: 8px;
        box-shadow: 0 4px 12px rgba(5, 150, 105, 0.35);
    }
    .btn-add-purchase-pp:hover { background: #047857; color: white; }
    
    .btn-complete-pp {
        background: #059669; color: white;
        padding: 10px 24px; border-radius: 8px;
        font-weight: 700; font-size: 0.85rem;
        box-shadow: 0 4px 12px rgba(5, 150, 105, 0.3);
    }
    .btn-complete-pp:hover { background: #047857; color: white; }
    .btn-complete-pp:disabled { opacity: 0.5; cursor: not-allowed; transform: none; }
    
    .btn-cancel-purchase-pp {
        background: #DC2626; color: white;
        padding: 10px 24px; border-radius: 8px;
        font-weight: 700; font-size: 0.85rem;
        box-shadow: 0 4px 12px rgba(220, 38, 38, 0.3);
    }
    .btn-cancel-purchase-pp:hover { background: #991B1B; color: white; }
    
    .btn-delete-item-pp {
        background: #DC2626; color: white; border: none;
        padding: 3px 10px; border-radius: 4px;
        font-size: 0.65rem; cursor: pointer;
    }
    .btn-delete-item-pp:hover { background: #991B1B; }
    
    .btn-print-pp {
        background: #DC2626; color: white;
        padding: 8px 20px; border-radius: 8px;
        font-weight: 600; font-size: 0.85rem;
    }
    .btn-print-pp:hover { background: #991B1B; color: white; }
    
    .btn-save-pp {
        background: #059669; color: white;
        padding: 10px 28px; border-radius: 10px;
        font-weight: 600; font-size: 0.9rem;
    }
    .btn-save-pp:hover { background: #047857; color: white; }
    
    .btn-cancel-pp {
        background: transparent; color: var(--pp-text-secondary);
        border: 2px solid var(--pp-border-color);
        padding: 10px 24px; border-radius: 10px;
        font-weight: 600; font-size: 0.9rem;
    }
    .btn-cancel-pp:hover { border-color: #DC2626; color: #DC2626; }
    
    .btn-generate-pp, .btn-toggle-pp {
        background: #0B5ED7; color: white; border: none;
        border-radius: 10px; padding: 8px 14px;
        font-size: 0.75rem; font-weight: 600;
        cursor: pointer; white-space: nowrap; height: 42px;
        display: inline-flex; align-items: center; gap: 4px;
    }
    .btn-generate-pp:hover, .btn-toggle-pp:hover { background: #0A4CA8; }
    
    .message-box-pp {
        padding: 12px 18px; border-radius: 10px;
        margin-bottom: 16px; display: flex;
        align-items: center; gap: 10px;
        font-weight: 500; font-size: 0.9rem;
        border-left: 5px solid transparent;
        animation: slideDownPP 0.4s ease;
    }
    @keyframes slideDownPP {
        from { opacity: 0; transform: translateY(-10px); }
        to { opacity: 1; transform: translateY(0); }
    }
    .message-box-pp.success { background: #D1FAE5; color: #065F46; border-left-color: #059669; }
    .message-box-pp.error { background: #FEE2E2; color: #991B1B; border-left-color: #DC2626; }
    .message-box-pp.info { background: #E8F0FE; color: #0A4CA8; border-left-color: #0B5ED7; }
    
    [data-theme="dark"] .message-box-pp.success { background: #1A3A2A; color: #34D399; }
    [data-theme="dark"] .message-box-pp.error { background: #3A1A1A; color: #F87171; }
    [data-theme="dark"] .message-box-pp.info { background: #1E3A5F; color: #6EA8FE; }
    
    .message-box-pp .message-close {
        margin-left: auto; background: none;
        border: none; cursor: pointer;
        font-size: 1.1rem; color: inherit;
    }
    
    .card-pp {
        background: var(--pp-bg-card);
        border-radius: 12px;
        padding: 14px 18px;
        border: 2px solid var(--pp-border-color);
        margin-bottom: 20px;
    }
    
    .card-header-pp {
        display: flex; justify-content: space-between;
        align-items: center; margin-bottom: 10px;
        flex-wrap: wrap; gap: 6px;
    }
    
    .card-title-pp {
        font-size: 0.9rem; font-weight: 600;
        color: var(--pp-text-primary); margin: 0;
    }
    
    .card-title-pp i.blue { color: #0B5ED7; }
    .card-title-pp i.purple { color: #7C3AED; }
    .card-title-pp i.green { color: #059669; }
    
    .result-count-pp {
        font-size: 0.75rem; color: var(--pp-text-secondary);
    }
    .result-count-pp strong { color: #0B5ED7; }
    
    .grid-3-pp {
        display: grid;
        grid-template-columns: repeat(3, 1fr);
        gap: 16px;
    }
    
    .purchase-card-pp {
        background: var(--pp-bg-card);
        border: 2px solid var(--pp-border-color);
        border-radius: 10px;
        padding: 14px 16px;
        transition: all 0.3s ease;
    }
    
    .purchase-card-pp:hover {
        box-shadow: 0 4px 16px rgba(0,0,0,0.1);
        transform: translateY(-2px);
    }
    
    .purchase-card-pp .invoice-number-pp { font-size: 1rem; font-weight: 700; }
    
    .purchase-card-pp .status-badge-pp {
        padding: 2px 10px; border-radius: 12px;
        font-size: 0.6rem; font-weight: 600;
    }
    .status-badge-pp.in-progress { background: #FEF3C7; color: #D97706; }
    .status-badge-pp.completed { background: #D1FAE5; color: #059669; }
    .status-badge-pp.cancelled { background: #FEE2E2; color: #DC2626; }
    
    .purchase-card-pp .meta-text-pp {
        font-size: 0.7rem; color: var(--pp-text-secondary);
    }
    
    .purchase-details-header-pp {
        display: flex; justify-content: space-between;
        align-items: center; flex-wrap: wrap;
        gap: 10px; margin-bottom: 16px;
    }
    
    .purchase-details-header-pp .invoice-number-pp {
        font-size: 1.4rem; font-weight: 700; color: #0B5ED7;
    }
    
    .purchase-status-pp {
        padding: 4px 16px; border-radius: 20px;
        font-size: 0.7rem; font-weight: 600;
    }
    .purchase-status-pp.in_progress { background: #FEF3C7; color: #D97706; }
    .purchase-status-pp.completed { background: #D1FAE5; color: #059669; }
    .purchase-status-pp.cancelled { background: #FEE2E2; color: #DC2626; }
    
    .purchase-info-grid-pp {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
        gap: 10px; margin-bottom: 16px;
    }
    
    .purchase-info-item-pp {
        padding: 8px 12px;
        background: var(--pp-bg-body);
        border-radius: 6px;
    }
    
    .purchase-info-item-pp .label-pp {
        font-size: 0.55rem; text-transform: uppercase;
        color: var(--pp-text-secondary); font-weight: 600;
    }
    
    .purchase-info-item-pp .value-pp {
        font-size: 0.85rem; font-weight: 600; margin-top: 2px;
    }
    
    .form-grid-pp {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 14px;
    }
    .form-grid-pp .full-width { grid-column: 1 / -1; }
    
    .form-label-pp {
        font-size: 0.75rem; font-weight: 600;
        margin-bottom: 3px; display: block;
        color: var(--pp-text-primary);
    }
    .form-label-pp .required { color: #DC2626; }
    
    .form-control-pp {
        width: 100%; padding: 7px 12px;
        border: 2px solid var(--pp-border-color);
        border-radius: 8px; font-size: 0.8rem;
        outline: none;
        background: var(--pp-bg-card);
        color: var(--pp-text-primary);
        height: 42px; font-family: inherit;
    }
    
    .form-control-pp:focus {
        border-color: #0B5ED7;
        box-shadow: 0 0 0 3px rgba(11, 94, 215, 0.1);
    }
    
    .form-control-pp.auto-filled {
        background: #ECFDF5 !important;
        border-color: #059669 !important;
        color: #065F46 !important;
        font-weight: 600;
    }
    [data-theme="dark"] .form-control-pp.auto-filled {
        background: #1A3A2A !important;
        color: #34D399 !important;
        border-color: #059669 !important;
    }
    
    .form-control-pp.editable-reorder {
        background: #FFFBEB !important;
        border-color: #D97706 !important;
        color: #92400E !important;
        font-weight: 700;
    }
    [data-theme="dark"] .form-control-pp.editable-reorder {
        background: #78350F !important;
        color: #FCD34D !important;
        border-color: #D97706 !important;
    }
    
    .form-control-pp.money-input {
        font-family: 'JetBrains Mono', monospace;
        font-weight: 600;
        letter-spacing: 0.02em;
        text-align: right;
    }
    
    .reorder-info-note {
        font-size: 0.65rem;
        display: none;
        margin-top: 4px;
        font-weight: 600;
        align-items: center;
        gap: 4px;
        padding: 4px 8px;
        border-radius: 6px;
    }
    .reorder-info-note.show { display: flex; }
    
    .reorder-info-note.existing {
        background: #FFFBEB;
        color: #92400E;
        border: 1px dashed #D97706;
    }
    [data-theme="dark"] .reorder-info-note.existing {
        background: #78350F;
        color: #FCD34D;
        border-color: #D97706;
    }
    
    .reorder-info-note.new {
        background: #E8F0FE;
        color: #0A4CA8;
        border: 1px dashed #0B5ED7;
    }
    [data-theme="dark"] .reorder-info-note.new {
        background: #1E3A5F;
        color: #6EA8FE;
        border-color: #0B5ED7;
    }
    
    .form-actions-pp {
        display: flex; gap: 10px; margin-top: 18px;
        padding-top: 14px;
        border-top: 2px solid var(--pp-border-color);
        flex-wrap: wrap;
    }
    
    .category-input-group-pp,
    .unit-input-group-pp,
    .batch-input-group-pp {
        display: flex; gap: 6px; align-items: center;
    }
    
    .category-input-group-pp .form-control-pp,
    .unit-input-group-pp .form-control-pp,
    .batch-input-group-pp .form-control-pp { flex: 1; }
    
    .autocomplete-container-pp { position: relative; width: 100%; }
    
    .autocomplete-list-pp {
        position: absolute; top: 100%; left: 0; right: 0;
        background: var(--pp-bg-card);
        border: 2px solid var(--pp-border-color);
        border-top: none;
        border-radius: 0 0 8px 8px;
        z-index: 100; max-height: 300px; overflow-y: auto;
        display: none;
        box-shadow: 0 8px 30px rgba(0,0,0,0.12);
    }
    .autocomplete-list-pp.show { display: block; }
    
    .autocomplete-item-pp {
        padding: 10px 14px; cursor: pointer;
        border-bottom: 1px solid var(--pp-border-color);
        font-size: 0.82rem;
        color: var(--pp-text-primary);
    }
    .autocomplete-item-pp:hover { background: #E8F0FE; color: #0B5ED7; }
    [data-theme="dark"] .autocomplete-item-pp:hover { background: #1E3A5F; color: #6EA8FE; }
    
    .autocomplete-item-pp .item-detail-pp {
        font-size: 0.65rem; color: var(--pp-text-muted);
        display: block;
        margin-top: 2px;
    }
    
    .autocomplete-item-pp .existing-badge-pp {
        display: inline-block;
        background: #D1FAE5;
        color: #059669;
        padding: 1px 6px;
        border-radius: 8px;
        font-size: 0.55rem;
        font-weight: 700;
        margin-left: 4px;
    }
    
    .autocomplete-item-pp .out-of-stock-badge-pp {
        display: inline-block;
        background: #FEE2E2;
        color: #DC2626;
        padding: 1px 6px;
        border-radius: 8px;
        font-size: 0.55rem;
        font-weight: 700;
        margin-left: 4px;
    }
    
    .batch-info-pp {
        background: #E8F0FE; border: 1px solid #0B5ED7;
        border-radius: 6px; padding: 6px 10px;
        font-size: 0.7rem; color: #0A4CA8;
        margin-top: 4px;
    }
    .batch-info-pp strong { color: #0B5ED7; }
    
    .batch-info-pp.existing {
        background: #D1FAE5;
        border-color: #059669;
        color: #065F46;
    }
    .batch-info-pp.existing strong { color: #059669; }
    
    .table-wrapper-pp { overflow-x: auto; }
    
    .data-table-pp {
        width: 100%; border-collapse: separate;
        border-spacing: 0; font-size: 0.78rem;
    }
    
    .data-table-pp thead th {
        background: #0B5ED7; color: white;
        padding: 8px 10px; font-size: 0.6rem;
        text-transform: uppercase; font-weight: 700;
        white-space: nowrap; text-align: left;
    }
    
    .data-table-pp tbody tr:nth-child(even) { background: #E8F0FE; }
    [data-theme="dark"] .data-table-pp tbody tr:nth-child(even) { background: #1E3A5F; }
    
    .data-table-pp tbody tr:hover td { background: #D1FAE5; }
    [data-theme="dark"] .data-table-pp tbody tr:hover td { background: #1A3A2A; }
    
    .data-table-pp td {
        padding: 8px 10px;
        border-bottom: 1px solid var(--pp-border-color);
        vertical-align: middle;
        color: var(--pp-text-primary);
    }
    
    .added-by-tag-pp {
        display: inline-flex; align-items: center; gap: 3px;
        padding: 1px 8px; border-radius: 10px;
        font-size: 0.6rem; font-weight: 600;
        background: #EDE9FE; color: #7C3AED;
    }
    
    .unit-badge-pp {
        display: inline-flex; align-items: center; gap: 3px;
        padding: 1px 6px; border-radius: 6px;
        font-size: 0.6rem; font-weight: 600;
        background: #CCFBF1; color: #0D9488;
    }
    
    .empty-state-pp {
        text-align: center; padding: 40px 20px;
        color: var(--pp-text-secondary);
    }
    .empty-state-pp i {
        font-size: 3rem; color: var(--pp-text-muted);
        display: block; margin-bottom: 12px;
    }
    .empty-state-pp p { font-size: 0.95rem; margin-bottom: 6px; }
    .empty-state-pp .sub { font-size: 0.8rem; }
    
    .modal-overlay-pp {
        display: none; position: fixed;
        top: 0; left: 0; right: 0; bottom: 0;
        background: rgba(0,0,0,0.7); z-index: 999999;
        justify-content: center; align-items: center;
        padding: 20px; backdrop-filter: blur(4px);
    }
    .modal-overlay-pp.show { display: flex; }
    
    .modal-content-pp {
        background: var(--pp-bg-card);
        border-radius: 12px; max-width: 550px;
        width: 100%; max-height: 90vh; overflow-y: auto;
        padding: 24px 28px;
        border: 2px solid var(--pp-border-color);
        position: relative; z-index: 1000000;
    }
    
    .modal-header-pp {
        display: flex; justify-content: space-between;
        align-items: center; padding-bottom: 12px;
        border-bottom: 2px solid var(--pp-border-color);
        margin-bottom: 16px;
    }
    
    .modal-title-pp { font-size: 1.1rem; font-weight: 700; color: #DC2626; }
    
    .modal-close-pp {
        background: none; border: none;
        font-size: 1.5rem; cursor: pointer;
        color: var(--pp-text-secondary);
    }
    .modal-close-pp:hover { color: #DC2626; }
    
    .modal-actions-pp {
        display: flex; gap: 10px; padding-top: 14px;
        border-top: 2px solid var(--pp-border-color);
        margin-top: 16px; flex-wrap: wrap;
    }
    
    .btn-confirm-cancel-pp {
        background: #DC2626; color: white;
        padding: 10px 28px; border-radius: 8px;
        font-weight: 600; font-size: 0.9rem;
        border: none; cursor: pointer; flex: 1;
    }
    .btn-confirm-cancel-pp:hover { background: #991B1B; }
    
    .btn-close-modal-pp {
        background: transparent; color: var(--pp-text-secondary);
        border: 2px solid var(--pp-border-color);
        padding: 10px 24px; border-radius: 8px;
        font-weight: 600; font-size: 0.9rem; cursor: pointer;
    }
    .btn-close-modal-pp:hover { border-color: #DC2626; color: #DC2626; }
    
    .cancel-warning-icon-pp {
        text-align: center; font-size: 3rem;
        color: #DC2626; margin-bottom: 10px;
    }
    
    .cancel-reason-group-pp { margin-bottom: 12px; }
    .cancel-reason-group-pp label {
        display: block; font-size: 0.75rem;
        font-weight: 600; color: var(--pp-text-primary);
        margin-bottom: 4px;
    }
    
    .cancel-reason-group-pp select,
    .cancel-reason-group-pp textarea {
        width: 100%; padding: 8px 12px;
        border: 2px solid var(--pp-border-color);
        border-radius: 8px; font-size: 0.8rem;
        color: var(--pp-text-primary);
        outline: none; font-family: inherit;
        background: var(--pp-bg-card);
    }
    
    .cancel-reason-group-pp select:focus,
    .cancel-reason-group-pp textarea:focus {
        border-color: #DC2626;
        box-shadow: 0 0 0 3px rgba(220, 38, 38, 0.1);
    }
    
    .admin-badge-pp {
        background: linear-gradient(135deg, #7C3AED, #6D28D9);
        color: white; padding: 2px 10px; border-radius: 20px;
        font-size: 0.6rem; font-weight: 700;
        display: inline-flex; align-items: center; gap: 4px;
    }
    
    .action-bar-pp {
        background: linear-gradient(135deg, #FEF3C7, #FDE68A);
        border: 2px solid #D97706; border-radius: 12px;
        padding: 14px 20px; margin-top: 16px;
        display: flex; justify-content: space-between;
        align-items: center; flex-wrap: wrap; gap: 12px;
    }
    
    .action-bar-pp .action-info-pp {
        font-size: 0.85rem; color: #92400E; font-weight: 600;
        display: flex; align-items: center; gap: 8px; flex-wrap: wrap;
    }
    
    .action-bar-pp .action-buttons-pp {
        display: flex; gap: 10px; flex-wrap: wrap;
    }
    
    .footer-pp {
        padding: 10px 0;
        border-top: 1px solid var(--pp-border-color);
        margin-top: 16px; text-align: center;
        font-size: 0.6rem; color: var(--pp-text-secondary);
    }
    .footer-pp .footer-brand-pp { color: #0B5ED7; font-weight: 600; }
    
    input.numeric-only { text-align: left; letter-spacing: 0.5px; }
    
    .discount-section-pp {
        background: linear-gradient(135deg, #FEF3C7, #FDE68A);
        border: 3px solid #D97706;
        border-radius: 14px;
        padding: 16px 20px;
        margin: 16px 0;
        box-shadow: 0 4px 16px rgba(217, 119, 6, 0.15);
    }
    
    .discount-section-pp .discount-title {
        font-size: 0.95rem;
        font-weight: 800;
        color: #92400E;
        display: flex;
        align-items: center;
        gap: 8px;
        margin-bottom: 12px;
        text-transform: uppercase;
        letter-spacing: 0.03em;
        flex-wrap: wrap;
    }
    
    .discount-section-pp .discount-title i {
        font-size: 1.1rem;
        background: #D97706;
        color: white;
        width: 32px;
        height: 32px;
        border-radius: 8px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
    }
    
    .discount-section-pp .discount-title .discount-subtitle {
        font-size: 0.62rem;
        font-weight: 600;
        text-transform: none;
        color: #92400E;
        margin-left: auto;
        background: rgba(255,255,255,0.5);
        padding: 3px 10px;
        border-radius: 10px;
        border: 1px dashed #D97706;
    }
    
    .discount-mode-toggle {
        display: inline-flex;
        background: white;
        border-radius: 10px;
        padding: 4px;
        border: 2px solid #D97706;
        margin-bottom: 12px;
        box-shadow: 0 2px 8px rgba(217, 119, 6, 0.15);
    }
    
    .discount-mode-btn {
        padding: 8px 20px;
        border-radius: 6px;
        font-weight: 700;
        font-size: 0.8rem;
        border: none;
        cursor: pointer;
        background: transparent;
        color: #92400E;
        transition: all 0.25s ease;
        display: inline-flex;
        align-items: center;
        gap: 5px;
        white-space: nowrap;
    }
    
    .discount-mode-btn:hover { background: #FEF3C7; }
    
    .discount-mode-btn.active {
        background: #D97706;
        color: white;
        box-shadow: 0 3px 10px rgba(217, 119, 6, 0.4);
    }
    
    .discount-inputs-grid {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 12px;
        align-items: end;
    }
    
    .discount-input-group label {
        font-size: 0.7rem;
        font-weight: 700;
        color: #92400E;
        text-transform: uppercase;
        letter-spacing: 0.04em;
        display: block;
        margin-bottom: 4px;
    }
    
    .discount-input-group .input-wrapper { position: relative; }
    
    .discount-input-group .input-wrapper .currency-prefix,
    .discount-input-group .input-wrapper .percent-suffix {
        position: absolute;
        top: 50%;
        transform: translateY(-50%);
        font-weight: 800;
        color: #D97706;
        font-size: 0.85rem;
        pointer-events: none;
        z-index: 1;
    }
    
    .discount-input-group .input-wrapper .currency-prefix { left: 12px; }
    .discount-input-group .input-wrapper .percent-suffix { right: 12px; }
    
    .discount-input-group input {
        width: 100%;
        padding: 10px 16px;
        border: 2px solid #D97706;
        border-radius: 10px;
        font-size: 1rem;
        font-weight: 700;
        color: #92400E;
        background: white;
        outline: none;
        height: 46px;
        font-family: 'JetBrains Mono', monospace;
        transition: all 0.2s ease;
    }
    
    .discount-input-group input.amount-mode { padding-left: 38px; text-align: right; }
    .discount-input-group input.percent-mode { padding-right: 38px; text-align: right; }
    
    .discount-input-group input:focus {
        border-color: #92400E;
        box-shadow: 0 0 0 4px rgba(217, 119, 6, 0.2);
    }
    
    .discount-preview {
        background: white;
        border: 2px dashed #D97706;
        border-radius: 10px;
        padding: 10px 14px;
        display: flex;
        flex-direction: column;
        gap: 4px;
        height: 46px;
        justify-content: center;
    }
    
    .discount-preview .preview-label {
        font-size: 0.6rem;
        font-weight: 700;
        color: #92400E;
        text-transform: uppercase;
        letter-spacing: 0.04em;
    }
    
    .discount-preview .preview-value {
        font-size: 1.05rem;
        font-weight: 900;
        color: #DC2626;
        font-family: 'JetBrains Mono', monospace;
    }
    
    .discount-actions {
        display: flex;
        gap: 10px;
        margin-top: 14px;
        padding-top: 12px;
        border-top: 2px dashed rgba(217, 119, 6, 0.4);
        flex-wrap: wrap;
    }
    
    .discount-total-summary {
        display: grid;
        grid-template-columns: repeat(3, 1fr);
        gap: 10px;
        margin-top: 14px;
        padding-top: 14px;
        border-top: 2px solid #D97706;
    }
    
    .discount-total-summary .summary-box {
        background: white;
        border-radius: 10px;
        padding: 10px 14px;
        border: 2px solid #E2E8F0;
    }
    
    .discount-total-summary .summary-box.buying { border-color: #DC2626; background: #FEE2E2; }
    .discount-total-summary .summary-box.discount { border-color: #D97706; background: #FEF3C7; }
    .discount-total-summary .summary-box.final { border-color: #059669; background: #D1FAE5; }
    
    .discount-total-summary .summary-label {
        font-size: 0.6rem;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.04em;
    }
    
    .discount-total-summary .summary-value {
        font-size: 1.1rem;
        font-weight: 900;
        margin-top: 2px;
        font-family: 'JetBrains Mono', monospace;
    }
    
    .discount-total-summary .summary-box.buying .summary-label { color: #DC2626; }
    .discount-total-summary .summary-box.buying .summary-value { color: #DC2626; }
    .discount-total-summary .summary-box.discount .summary-label { color: #D97706; }
    .discount-total-summary .summary-box.discount .summary-value { color: #D97706; }
    .discount-total-summary .summary-box.final .summary-label { color: #059669; }
    .discount-total-summary .summary-box.final .summary-value { color: #059669; }
    
    .discount-badge-on-purchase {
        display: inline-flex;
        align-items: center;
        gap: 4px;
        padding: 3px 10px;
        background: linear-gradient(135deg, #FEF3C7, #FDE68A);
        color: #92400E;
        border: 1.5px solid #D97706;
        border-radius: 12px;
        font-size: 0.65rem;
        font-weight: 800;
        text-transform: uppercase;
        margin-left: 8px;
    }
    
    @media (max-width: 1024px) {
        .main-content-pp { margin-left: 0; padding: 16px; }
        .grid-3-pp { grid-template-columns: 1fr 1fr; }
        .discount-inputs-grid { grid-template-columns: 1fr; }
        .discount-total-summary { grid-template-columns: 1fr; }
    }
    
    @media (max-width: 768px) {
        .grid-3-pp { grid-template-columns: 1fr; }
        .form-grid-pp { grid-template-columns: 1fr; }
        .form-grid-pp .full-width { grid-column: 1; }
        .page-header-box-pp .page-title-pp { font-size: 1.1rem; }
        .header-actions-pp { width: 100%; }
        .data-table-pp { min-width: 900px; }
        .btn-back-header-pp { width: 100%; justify-content: center; }
        .action-bar-pp { flex-direction: column; align-items: stretch; }
        .action-bar-pp .action-buttons-pp { width: 100%; }
        .action-bar-pp .action-buttons-pp button { width: 100%; justify-content: center; }
        .purchase-info-grid-pp { grid-template-columns: 1fr; }
        .discount-mode-toggle { width: 100%; }
        .discount-mode-btn { flex: 1; justify-content: center; padding: 8px 10px; font-size: 0.7rem; }
    }
</style>

<main class="main-content-pp">

    <div class="page-header-box-pp <?= $purchase_type === 'equipment' ? 'equipment-mode' : '' ?>">
        <div>
            <h1 class="page-title-pp">
                <?php if ($purchase_id && $current_purchase): ?>
                    <i class="fas fa-shopping-cart"></i> <?= htmlspecialchars($current_purchase['invoice_number']) ?>
                <?php else: ?>
                    <i class="fas fa-shopping-cart"></i> Pharmacy Purchases
                <?php endif; ?>
                <span class="role-badge-display"><?= strtoupper($user_role) ?></span>
                <span class="branch-name-display">
                    <i class="fas fa-store-alt"></i> <?= htmlspecialchars($user_branch_name) ?>
                </span>
            </h1>
            <p class="page-subtitle-pp">
                <?php if ($purchase_id && $current_purchase): ?>
                    <strong><?= $current_purchase['total_items'] ?></strong> items · 
                    <strong><?= number_format($current_purchase['total_quantity']) ?></strong> units
                <?php else: ?>
                    <span class="header-badge-pp">
                        <i class="fas fa-spinner fa-spin"></i> 
                        <?= count($in_progress_purchases) ?> IN PROGRESS
                    </span>
                    <span class="header-badge-pp">
                        <i class="fas fa-check-circle"></i> 
                        <?= count($completed_purchases) ?> COMPLETED
                    </span>
                <?php endif; ?>
            </p>
        </div>
        <div class="header-actions-pp">
            <?php if ($purchase_id && $current_purchase): ?>
                <a href="purchases.php" class="btn-pp btn-back-header-pp">
                    <i class="fas fa-arrow-left"></i> Back to List
                </a>
            <?php else: ?>
                <a href="inventory.php" class="btn-pp btn-back-header-pp">
                    <i class="fas fa-arrow-left"></i> Back to Inventory
                </a>
            <?php endif; ?>
        </div>
    </div>

    <?php if ($message): ?>
        <div class="message-box-pp <?= $message_type ?>" id="messageBox">
            <i class="fas <?= $message_type === 'success' ? 'fa-check-circle' : ($message_type === 'info' ? 'fa-info-circle' : 'fa-exclamation-circle') ?>"></i>
            <span><?= $message ?></span>
            <button class="message-close" onclick="closeMessage()">&times;</button>
        </div>
    <?php endif; ?>

    <?php if ($purchase_id && $current_purchase): ?>
        <div class="card-pp">
            <div class="purchase-details-header-pp">
                <div>
                    <div class="invoice-number-pp">
                        <i class="fas fa-file-invoice"></i> <?= htmlspecialchars($current_purchase['invoice_number']) ?>
                        <span style="font-size:0.65rem;font-weight:400;color:var(--pp-text-secondary);margin-left:8px;">
                            <?= ucfirst($current_purchase['purchase_type']) ?>
                        </span>
                        <?php if (($current_purchase['global_discount_amount'] ?? 0) > 0): ?>
                            <span class="discount-badge-on-purchase">
                                <i class="fas fa-percent"></i>
                                Discount: 
                                <?php if (($current_purchase['global_discount_type'] ?? 'amount') === 'percent'): ?>
                                    <?= number_format($current_purchase['global_discount_value'], 2) ?>%
                                <?php else: ?>
                                    TSh <?= number_format($current_purchase['global_discount_value']) ?>
                                <?php endif; ?>
                            </span>
                        <?php endif; ?>
                    </div>
                    <div style="font-size:0.7rem;color:var(--pp-text-secondary);margin-top:2px;">
                        Created: <?= date('d/m/Y H:i', strtotime($current_purchase['created_at'])) ?>
                        <?php if ($current_purchase['completed_at']): ?>
                            | Completed: <?= date('d/m/Y H:i', strtotime($current_purchase['completed_at'])) ?>
                        <?php endif; ?>
                    </div>
                </div>
                <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
                    <span class="purchase-status-pp <?= strtolower($current_purchase['status']) ?>">
                        <i class="fas <?= $current_purchase['status'] === 'IN_PROGRESS' ? 'fa-spinner fa-spin' : ($current_purchase['status'] === 'COMPLETED' ? 'fa-check-circle' : 'fa-times-circle') ?>"></i>
                        <?= $current_purchase['status'] ?>
                    </span>
                    <?php if ($is_creator): ?>
                        <span style="font-size:0.6rem;color:#059669;background:#D1FAE5;padding:2px 10px;border-radius:12px;">
                            <i class="fas fa-crown"></i> Creator
                        </span>
                    <?php endif; ?>
                    <?php if ($current_purchase['status'] === 'COMPLETED'): ?>
                        <button onclick="openPDFView(<?= $purchase_id ?>)" class="btn-pp btn-print-pp">
                            <i class="fas fa-file-pdf"></i> PDF Invoice
                        </button>
                    <?php endif; ?>
                </div>
            </div>
            
            <?php 
                $total_buying = $current_purchase['total_buying_cost'] ?? 0;
                $final_buying = $current_purchase['final_total_buying_cost'] ?? $total_buying;
                $total_sell = $current_purchase['total_selling_value'] ?? 0;
                $discount_amt = $current_purchase['global_discount_amount'] ?? 0;
                $profit = $total_sell - $final_buying;
            ?>
            <div class="purchase-info-grid-pp">
                <div class="purchase-info-item-pp">
                    <div class="label-pp">Created By</div>
                    <div class="value-pp">
                        <i class="fas fa-user" style="color:#0B5ED7;"></i>
                        <?= htmlspecialchars($current_purchase['creator_name'] ?? 'Unknown') ?>
                    </div>
                </div>
                <div class="purchase-info-item-pp">
                    <div class="label-pp">Total Items</div>
                    <div class="value-pp">
                        <i class="fas fa-boxes" style="color:#D97706;"></i>
                        <?= number_format($current_purchase['total_items']) ?> items
                    </div>
                </div>
                <div class="purchase-info-item-pp">
                    <div class="label-pp">Total Quantity</div>
                    <div class="value-pp">
                        <i class="fas fa-cubes" style="color:#0D9488;"></i>
                        <?= number_format($current_purchase['total_quantity']) ?> units
                    </div>
                </div>
                
                <div class="purchase-info-item-pp" style="background:#FEE2E2;border:2px solid #DC2626;">
                    <div class="label-pp" style="color:#DC2626;">💰 Buying Cost (Before Disc)</div>
                    <div class="value-pp" style="color:#DC2626;">
                        TSh <?= number_format($total_buying) ?>
                    </div>
                </div>
                
                <?php if ($discount_amt > 0): ?>
                <div class="purchase-info-item-pp" style="background:#FEF3C7;border:2px solid #D97706;">
                    <div class="label-pp" style="color:#D97706;">🎁 Discount</div>
                    <div class="value-pp" style="color:#D97706;">
                        -TSh <?= number_format($discount_amt) ?>
                    </div>
                </div>
                <?php endif; ?>
                
                <div class="purchase-info-item-pp" style="background:#FECACA;border:2px solid #991B1B;">
                    <div class="label-pp" style="color:#991B1B;">💰 Final Buying Cost</div>
                    <div class="value-pp" style="color:#991B1B;">
                        TSh <?= number_format($final_buying) ?>
                    </div>
                </div>
                
                <div class="purchase-info-item-pp" style="background:#E8F0FE;border:2px solid #0B5ED7;">
                    <div class="label-pp" style="color:#0B5ED7;">💰 Selling Value</div>
                    <div class="value-pp" style="color:#0B5ED7;">
                        TSh <?= number_format($total_sell) ?>
                    </div>
                </div>
                
                <div class="purchase-info-item-pp" style="background:<?= $profit >= 0 ? '#D1FAE5' : '#FEE2E2' ?>;border:2px solid <?= $profit >= 0 ? '#059669' : '#DC2626' ?>;">
                    <div class="label-pp" style="color:<?= $profit >= 0 ? '#059669' : '#DC2626' ?>;">📈 Expected Profit</div>
                    <div class="value-pp" style="color:<?= $profit >= 0 ? '#059669' : '#DC2626' ?>;">
                        TSh <?= number_format($profit) ?>
                    </div>
                </div>
            </div>
            
            <?php if ($current_purchase['status'] === 'IN_PROGRESS'): ?>
            <div class="discount-section-pp">
                <div class="discount-title">
                    <i class="fas fa-percent"></i>
                    Global Discount
                    <span class="discount-subtitle">
                        <i class="fas fa-info-circle"></i> Inapunguza BUYING COST (sio selling)
                    </span>
                </div>
                
                <?php 
                    $disc_type = $current_purchase['global_discount_type'] ?? 'amount';
                    $disc_value = $current_purchase['global_discount_value'] ?? 0;
                    $disc_amount = $current_purchase['global_discount_amount'] ?? 0;
                    $subtotal_buying = $current_purchase['total_buying_cost'] ?? 0;
                    $final_buying_display = $current_purchase['final_total_buying_cost'] ?? $subtotal_buying;
                ?>
                
                <form method="POST" id="discountForm">
                    <input type="hidden" name="action" value="update_global_discount">
                    <input type="hidden" name="purchase_id" value="<?= $purchase_id ?>">
                    <input type="hidden" name="global_discount_type" id="discountTypeInput" value="<?= htmlspecialchars($disc_type) ?>">
                    
                    <div class="discount-mode-toggle">
                        <button type="button" class="discount-mode-btn <?= $disc_type === 'amount' ? 'active' : '' ?>" 
                                onclick="setDiscountMode('amount')" id="btnModeAmount">
                            <i class="fas fa-money-bill-wave"></i> Amount (TSh)
                        </button>
                        <button type="button" class="discount-mode-btn <?= $disc_type === 'percent' ? 'active' : '' ?>" 
                                onclick="setDiscountMode('percent')" id="btnModePercent">
                            <i class="fas fa-percent"></i> Percent (%)
                        </button>
                    </div>
                    
                    <div class="discount-inputs-grid">
                        <div class="discount-input-group">
                            <label id="discountInputLabel">
                                <?= $disc_type === 'percent' ? 'Discount Percent (%)' : 'Discount Amount (TSh)' ?>
                            </label>
                            <div class="input-wrapper">
                                <span class="currency-prefix" id="discountPrefix" style="<?= $disc_type === 'percent' ? 'display:none;' : '' ?>">TSh</span>
                                <input type="text" name="global_discount_value" id="discountValueInput" 
                                       class="money-input <?= $disc_type === 'percent' ? 'percent-mode' : 'amount-mode' ?>"
                                       value="<?= $disc_type === 'percent' ? number_format($disc_value, 2, '.', '') : number_format($disc_value, 0, '.', ',') ?>"
                                       placeholder="0" 
                                       autocomplete="off">
                                <span class="percent-suffix" id="discountSuffix" style="<?= $disc_type === 'amount' ? 'display:none;' : '' ?>">%</span>
                            </div>
                        </div>
                        
                        <div class="discount-input-group">
                            <label>Discount Amount (Auto)</label>
                            <div class="discount-preview">
                                <span class="preview-label">Itakayopunguza buying</span>
                                <span class="preview-value" id="discountPreviewAmount">-TSh <?= number_format($disc_amount) ?></span>
                            </div>
                        </div>
                    </div>
                    
                    <div class="discount-total-summary">
                        <div class="summary-box buying">
                            <div class="summary-label">Buying Cost (Before)</div>
                            <div class="summary-value">TSh <span id="summarySubtotal"><?= number_format($subtotal_buying) ?></span></div>
                        </div>
                        <div class="summary-box discount">
                            <div class="summary-label">Discount</div>
                            <div class="summary-value">-TSh <span id="summaryDiscount"><?= number_format($disc_amount) ?></span></div>
                        </div>
                        <div class="summary-box final">
                            <div class="summary-label">Final Buying Cost</div>
                            <div class="summary-value">TSh <span id="summaryFinal"><?= number_format($final_buying_display) ?></span></div>
                        </div>
                    </div>
                    
                    <div class="discount-actions">
                        <button type="submit" class="btn-pp btn-save-pp" style="background:#D97706;">
                            <i class="fas fa-save"></i> Apply Discount
                        </button>
                        <?php if ($disc_value > 0): ?>
                        <button type="button" class="btn-pp btn-cancel-pp" onclick="clearDiscount()">
                            <i class="fas fa-times"></i> Clear Discount
                        </button>
                        <?php endif; ?>
                    </div>
                </form>
            </div>
            <?php endif; ?>
            
            <?php if ($current_purchase['status'] === 'IN_PROGRESS'): ?>
                <div class="action-bar-pp">
                    <div class="action-info-pp">
                        <i class="fas fa-info-circle"></i>
                        This purchase has <strong><?= count($purchase_items) ?></strong> item(s). Click to complete or cancel.
                    </div>
                    <div class="action-buttons-pp">
                        <form method="POST" style="display:inline;" onsubmit="return confirm('Complete this purchase? Batches zote zitaundwa kwenye inventory. Reorder level ya mwisho itatumika kwa batches zote.');">
                            <input type="hidden" name="action" value="complete_purchase">
                            <input type="hidden" name="purchase_id" value="<?= $purchase_id ?>">
                            <button type="submit" class="btn-pp btn-complete-pp" <?= count($purchase_items) == 0 ? 'disabled' : '' ?>>
                                <i class="fas fa-check-circle"></i> Complete Purchase
                            </button>
                        </form>
                        
                        <button type="button" class="btn-pp btn-cancel-purchase-pp" onclick="openCancelModal()">
                            <i class="fas fa-times-circle"></i> Cancel Purchase
                        </button>
                    </div>
                </div>
            <?php endif; ?>
            
            <?php if ($current_purchase['purchase_type'] === 'medicine' && $current_purchase['status'] === 'IN_PROGRESS'): ?>
                <div class="card-pp" style="margin-top:12px;border-color:#059669;">
                    <div class="card-header-pp">
                        <h4 class="card-title-pp" style="font-size:0.85rem;">
                            <i class="fas fa-plus-circle green"></i> Add Medicine Batch
                            <span style="font-size:0.65rem;color:#059669;font-weight:500;margin-left:6px;">
                                (fields zina-auto-fill baada ya kuchagua dawa)
                            </span>
                        </h4>
                    </div>
                    
                    <form method="POST" id="addMedicineForm">
                        <input type="hidden" name="action" value="add_medicine">
                        <input type="hidden" name="purchase_id" value="<?= $purchase_id ?>">
                        
                        <div class="form-grid-pp">
                            <div class="full-width">
                                <label class="form-label-pp">Medicine Name <span class="required">*</span></label>
                                <div class="autocomplete-container-pp">
                                    <input type="text" name="medication_name" id="purchaseMedicineName" class="form-control-pp" 
                                           placeholder="Type medicine name..." required autocomplete="off">
                                    <input type="hidden" name="medicine_id" id="purchaseMedicineId" value="">
                                    <div class="autocomplete-list-pp" id="purchaseMedicineAutocomplete"></div>
                                </div>
                                <div class="batch-info-pp" id="medicineBatchInfo" style="display:none;">
                                    <i class="fas fa-info-circle"></i> 
                                    Dawa hii ina <strong id="existingBatchesCount">0</strong> batches tayari kwenye inventory. 
                                    Data zote zimejazwa kutoka batch ya mwisho.
                                </div>
                            </div>
                            
                            <div>
                                <label class="form-label-pp">Category <span class="required">*</span></label>
                                <div class="category-input-group-pp">
                                    <select name="category" id="purchaseCategorySelect" class="form-control-pp" required>
                                        <option value="">Select</option>
                                        <?php foreach ($predefined_med_categories as $cat): ?>
                                            <option value="<?= htmlspecialchars($cat) ?>"><?= htmlspecialchars($cat) ?></option>
                                        <?php endforeach; ?>
                                        <option value="__other__">+ Other</option>
                                    </select>
                                    <input type="text" name="category_manual" id="purchaseCategoryManual" class="form-control-pp" placeholder="Custom..." style="display:none;">
                                    <button type="button" class="btn-pp btn-toggle-pp" onclick="toggleCategory('med')">
                                        <i class="fas fa-edit"></i>
                                    </button>
                                </div>
                            </div>
                            
                            <div>
                                <label class="form-label-pp">Unit <span class="required">*</span></label>
                                <div class="unit-input-group-pp">
                                    <select name="unit" id="purchaseUnit" class="form-control-pp" required>
                                        <option value="">Select Unit</option>
                                        <?php foreach ($predefined_units as $unit_key => $unit_label): ?>
                                            <option value="<?= htmlspecialchars($unit_key) ?>"><?= htmlspecialchars($unit_label) ?></option>
                                        <?php endforeach; ?>
                                        <option value="__other__">+ Other (Manual)</option>
                                    </select>
                                    <input type="text" name="unit_manual" id="purchaseUnitManual" class="form-control-pp" placeholder="Custom unit..." style="display:none;">
                                    <button type="button" class="btn-pp btn-toggle-pp" onclick="toggleUnit('med')">
                                        <i class="fas fa-edit"></i>
                                    </button>
                                </div>
                            </div>
                            
                            <div>
                                <label class="form-label-pp">Quantity <span class="required">*</span></label>
                                <input type="text" name="quantity" id="purchaseQuantity" class="form-control-pp numeric-only" 
                                       placeholder="0" inputmode="numeric" pattern="[0-9]*" required autocomplete="off">
                            </div>
                            
                            <div>
                                <label class="form-label-pp">
                                    Reorder Level
                                    <span id="reorderIcon" style="display:none;color:#D97706;">
                                        <i class="fas fa-edit"></i>
                                    </span>
                                </label>
                                <input type="text" name="reorder_level" id="purchaseReorderLevel" class="form-control-pp numeric-only" 
                                       value="10" inputmode="numeric" pattern="[0-9]*" autocomplete="off">
                                <div class="reorder-info-note existing" id="reorderExistingNote">
                                    <i class="fas fa-info-circle"></i> 
                                    Reorder ya sasa ni <strong id="currentReorderVal">10</strong>. 
                                    Ukibadilisha, <strong>batches zote</strong> zitabadilika.
                                </div>
                                <div class="reorder-info-note new" id="reorderNewNote">
                                    <i class="fas fa-info-circle"></i> 
                                    Weka reorder level kwa mara ya kwanza.
                                </div>
                            </div>
                            
                            <div>
                                <label class="form-label-pp">Buying Price (TSh) <span class="required">*</span></label>
                                <input type="text" name="buying_price" id="purchaseBuyingPrice" class="form-control-pp money-input" value="0" required autocomplete="off">
                            </div>
                            
                            <div>
                                <label class="form-label-pp">Selling Price (TSh) <span class="required">*</span></label>
                                <input type="text" name="selling_price" id="purchaseUnitPrice" class="form-control-pp money-input" value="0" required autocomplete="off">
                            </div>
                            
                            <div>
                                <label class="form-label-pp">Supplier</label>
                                <input type="text" name="supplier" id="purchaseSupplier" class="form-control-pp" placeholder="Supplier">
                            </div>
                            
                            <div>
                                <label class="form-label-pp">Expiry Date <span class="required">*</span></label>
                                <input type="date" name="expiry_date" id="purchaseExpiryDate" class="form-control-pp" required>
                            </div>
                            
                            <div class="full-width">
                                <label class="form-label-pp">Batch Number (auto-generated)</label>
                                <div class="batch-input-group-pp">
                                    <input type="text" name="batch_number" id="purchaseBatchInput" class="form-control-pp" 
                                           value="<?= 'BATCH-' . date('Ymd') . '-' . strtoupper(substr(uniqid(), -6)) ?>">
                                    <button type="button" class="btn-pp btn-generate-pp" onclick="generateBatch('med')">
                                        <i class="fas fa-sync-alt"></i> Regenerate
                                    </button>
                                </div>
                            </div>
                            
                            <div>
                                <label class="form-label-pp">Status</label>
                                <select name="status" id="purchaseStatus" class="form-control-pp">
                                    <option value="active">Active</option>
                                    <option value="inactive">Inactive</option>
                                </select>
                            </div>
                        </div>
                        
                        <div class="form-actions-pp">
                            <button type="submit" class="btn-pp btn-save-pp">
                                <i class="fas fa-plus-circle"></i> Add Medicine Batch
                            </button>
                            <button type="reset" class="btn-pp btn-cancel-pp" onclick="resetMedicineForm()">
                                <i class="fas fa-times"></i> Clear
                            </button>
                        </div>
                    </form>
                </div>
            <?php endif; ?>
            
            <?php if ($current_purchase['purchase_type'] === 'equipment' && $current_purchase['status'] === 'IN_PROGRESS'): ?>
                <div class="card-pp" style="margin-top:12px;border-color:#7C3AED;">
                    <div class="card-header-pp">
                        <h4 class="card-title-pp" style="font-size:0.85rem;">
                            <i class="fas fa-plus-circle purple"></i> Add Equipment Batch
                            <span style="font-size:0.65rem;color:#7C3AED;font-weight:500;margin-left:6px;">
                                (fields zina-auto-fill baada ya kuchagua equipment)
                            </span>
                        </h4>
                    </div>
                    
                    <form method="POST" id="addEquipmentForm">
                        <input type="hidden" name="action" value="add_equipment">
                        <input type="hidden" name="purchase_id" value="<?= $purchase_id ?>">
                        
                        <div class="form-grid-pp">
                            <div class="full-width">
                                <label class="form-label-pp">Equipment Name <span class="required">*</span></label>
                                <div class="autocomplete-container-pp">
                                    <input type="text" name="equipment_name" id="purchaseEquipmentName" class="form-control-pp" 
                                           placeholder="Type equipment name..." required autocomplete="off">
                                    <input type="hidden" name="equipment_id" id="purchaseEquipmentId" value="">
                                    <div class="autocomplete-list-pp" id="purchaseEquipmentAutocomplete"></div>
                                </div>
                                <div class="batch-info-pp" id="equipmentBatchInfo" style="display:none;">
                                    <i class="fas fa-info-circle"></i> 
                                    Equipment hii ina <strong id="existingEquipBatchesCount">0</strong> batches tayari. 
                                    Data zote zimejazwa kutoka batch ya mwisho.
                                </div>
                            </div>
                            
                            <div>
                                <label class="form-label-pp">Category <span class="required">*</span></label>
                                <div class="category-input-group-pp">
                                    <select name="category" id="purchaseEquipCategorySelect" class="form-control-pp" required>
                                        <option value="">Select</option>
                                        <?php foreach ($predefined_equip_categories as $cat): ?>
                                            <option value="<?= htmlspecialchars($cat) ?>"><?= htmlspecialchars($cat) ?></option>
                                        <?php endforeach; ?>
                                        <option value="__other__">+ Other</option>
                                    </select>
                                    <input type="text" name="category_manual" id="purchaseEquipCategoryManual" class="form-control-pp" placeholder="Custom..." style="display:none;">
                                    <button type="button" class="btn-pp btn-toggle-pp" onclick="toggleCategory('equip')">
                                        <i class="fas fa-edit"></i>
                                    </button>
                                </div>
                            </div>
                            
                            <div>
                                <label class="form-label-pp">Unit <span class="required">*</span></label>
                                <div class="unit-input-group-pp">
                                    <select name="unit" id="purchaseEquipUnit" class="form-control-pp" required>
                                        <option value="">Select Unit</option>
                                        <option value="pcs">Pieces (pcs)</option>
                                        <option value="set">Set</option>
                                        <option value="box">Box</option>
                                        <option value="pack">Pack</option>
                                        <option value="pair">Pair</option>
                                        <option value="roll">Roll</option>
                                        <option value="kit">Kit</option>
                                        <option value="unit">Unit</option>
                                        <option value="dozen">Dozen</option>
                                        <option value="bag">Bag</option>
                                        <option value="carton">Carton</option>
                                        <option value="__other__">+ Other (Manual)</option>
                                    </select>
                                    <input type="text" name="unit_manual" id="purchaseEquipUnitManual" class="form-control-pp" placeholder="Custom unit..." style="display:none;">
                                    <button type="button" class="btn-pp btn-toggle-pp" onclick="toggleUnit('equip')">
                                        <i class="fas fa-edit"></i>
                                    </button>
                                </div>
                            </div>
                            
                            <div>
                                <label class="form-label-pp">Quantity <span class="required">*</span></label>
                                <input type="text" name="quantity" id="purchaseEquipQuantity" class="form-control-pp numeric-only" 
                                       placeholder="0" inputmode="numeric" pattern="[0-9]*" required autocomplete="off">
                            </div>
                            
                            <div>
                                <label class="form-label-pp">
                                    Reorder Level
                                    <span id="equipReorderIcon" style="display:none;color:#D97706;">
                                        <i class="fas fa-edit"></i>
                                    </span>
                                </label>
                                <input type="text" name="reorder_level" id="purchaseEquipReorderLevel" class="form-control-pp numeric-only" 
                                       value="5" inputmode="numeric" pattern="[0-9]*" autocomplete="off">
                                <div class="reorder-info-note existing" id="equipReorderExistingNote">
                                    <i class="fas fa-info-circle"></i> 
                                    Reorder ya sasa ni <strong id="currentEquipReorderVal">5</strong>. 
                                    Ukibadilisha, <strong>batches zote</strong> zitabadilika.
                                </div>
                                <div class="reorder-info-note new" id="equipReorderNewNote">
                                    <i class="fas fa-info-circle"></i> 
                                    Weka reorder level kwa mara ya kwanza.
                                </div>
                            </div>
                            
                            <div>
                                <label class="form-label-pp">Buying Price (TSh) <span class="required">*</span></label>
                                <input type="text" name="buying_price" id="purchaseEquipBuyingPrice" class="form-control-pp money-input" value="0" required autocomplete="off">
                            </div>
                            
                            <div>
                                <label class="form-label-pp">Selling Price (TSh) <span class="required">*</span></label>
                                <input type="text" name="selling_price" id="purchaseEquipSellingPrice" class="form-control-pp money-input" value="0" required autocomplete="off">
                            </div>
                            
                            <div>
                                <label class="form-label-pp">Supplier</label>
                                <input type="text" name="supplier" id="purchaseEquipSupplier" class="form-control-pp" placeholder="Supplier">
                            </div>
                            
                            <div>
                                <label class="form-label-pp">Expiry Date (Optional)</label>
                                <input type="date" name="expiry_date" id="purchaseEquipExpiryDate" class="form-control-pp">
                            </div>
                            
                            <div class="full-width">
                                <label class="form-label-pp">Batch Number (auto-generated)</label>
                                <div class="batch-input-group-pp">
                                    <input type="text" name="batch_number" id="purchaseEquipBatchInput" class="form-control-pp" 
                                           value="<?= 'EQP-' . date('Ymd') . '-' . strtoupper(substr(uniqid(), -6)) ?>">
                                    <button type="button" class="btn-pp btn-generate-pp" onclick="generateBatch('equip')">
                                        <i class="fas fa-sync-alt"></i> Regenerate
                                    </button>
                                </div>
                            </div>
                            
                            <div>
                                <label class="form-label-pp">Status</label>
                                <select name="status" id="purchaseEquipStatus" class="form-control-pp">
                                    <option value="active">Active</option>
                                    <option value="inactive">Inactive</option>
                                </select>
                            </div>
                        </div>
                        
                        <div class="form-actions-pp">
                            <button type="submit" class="btn-pp btn-save-pp purple" style="background:#7C3AED;">
                                <i class="fas fa-plus-circle"></i> Add Equipment Batch
                            </button>
                            <button type="reset" class="btn-pp btn-cancel-pp" onclick="resetEquipmentForm()">
                                <i class="fas fa-times"></i> Clear
                            </button>
                        </div>
                    </form>
                </div>
            <?php endif; ?>
            
            <!-- ITEMS TABLE -->
            <div style="margin-top:16px;">
                <div class="card-header-pp">
                    <h4 class="card-title-pp">
                        <i class="fas fa-list blue"></i> Items (Batches) 
                        <span class="result-count-pp">(<strong><?= count($purchase_items) ?></strong> items)</span>
                    </h4>
                </div>

                <?php if (count($purchase_items) > 0): ?>
                    <div class="table-wrapper-pp">
                        <table class="data-table-pp">
                            <thead>
                                <tr>
                                    <th style="width:30px;text-align:center;">#</th>
                                    <th style="min-width:160px;">Item</th>
                                    <th style="min-width:90px;">Category</th>
                                    <th style="text-align:center;">Qty</th>
                                    <th style="text-align:center;">Unit</th>
                                    <th>Buy Price</th>
                                    <th>Buy Total</th>
                                    <th>Sell Price</th>
                                    <th>Sell Total</th>
                                    <th style="text-align:center;">Reorder</th>
                                    <th>Batch #</th>
                                    <th>Expiry</th>
                                    <th>Added By</th>
                                    <?php if ($current_purchase['status'] === 'IN_PROGRESS'): ?>
                                        <th style="text-align:center;">Action</th>
                                    <?php endif; ?>
                                </tr>
                            </thead>
                            <tbody>
                                <?php $counter = 1; ?>
                                <?php foreach ($purchase_items as $item): ?>
                                    <tr>
                                        <td style="text-align:center;"><?= $counter++ ?></td>
                                        <td>
                                            <strong><?= htmlspecialchars($item['item_name'] ?? 'Unknown') ?></strong>
                                        </td>
                                        <td><?= htmlspecialchars($item['item_category'] ?? 'N/A') ?></td>
                                        <td style="text-align:center;"><?= number_format($item['quantity']) ?></td>
                                        <td style="text-align:center;">
                                            <span class="unit-badge-pp">
                                                <i class="fas fa-balance-scale"></i>
                                                <?= htmlspecialchars($item['item_unit'] ?? 'pcs') ?>
                                            </span>
                                        </td>
                                        <td style="color:#DC2626;font-weight:600;">TSh <?= number_format($item['buying_price'] ?? 0) ?></td>
                                        <td style="color:#DC2626;font-weight:600;">TSh <?= number_format($item['total_buying_cost'] ?? 0) ?></td>
                                        <td style="color:#059669;font-weight:600;">TSh <?= number_format($item['selling_price'] ?? 0) ?></td>
                                        <td style="color:#059669;font-weight:600;">TSh <?= number_format($item['total_selling_value'] ?? 0) ?></td>
                                        <td style="text-align:center;">
                                            <span style="font-size:0.7rem;background:#FEF3C7;color:#D97706;padding:2px 8px;border-radius:6px;font-weight:700;">
                                                <?= (int)($item['item_reorder_level'] ?? 0) ?>
                                            </span>
                                        </td>
                                        <td>
                                            <span style="font-size:0.65rem;background:#FEF3C7;color:#D97706;padding:2px 8px;border-radius:6px;font-weight:600;">
                                                <?= htmlspecialchars($item['item_batch_number'] ?? 'N/A') ?>
                                            </span>
                                        </td>
                                        <td>
                                            <span style="font-size:0.7rem;color:#DC2626;font-weight:600;">
                                                <?= $item['item_expiry_date'] ? date('d/m/Y', strtotime($item['item_expiry_date'])) : 'N/A' ?>
                                            </span>
                                        </td>
                                        <td>
                                            <span class="added-by-tag-pp">
                                                <i class="fas fa-user-circle"></i>
                                                <?= htmlspecialchars($item['added_by_full_name'] ?? 'Unknown') ?>
                                            </span>
                                        </td>
                                        <?php if ($current_purchase['status'] === 'IN_PROGRESS'): ?>
                                            <td style="text-align:center;">
                                                <form method="POST" style="display:inline;" onsubmit="return confirm('Remove this item?');">
                                                    <input type="hidden" name="action" value="delete_item">
                                                    <input type="hidden" name="item_id" value="<?= $item['id'] ?>">
                                                    <input type="hidden" name="purchase_id" value="<?= $purchase_id ?>">
                                                    <button type="submit" class="btn-delete-item-pp" title="Remove">
                                                        <i class="fas fa-trash"></i>
                                                    </button>
                                                </form>
                                            </td>
                                        <?php endif; ?>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else: ?>
                    <div class="empty-state-pp">
                        <i class="fas fa-box-open"></i>
                        <p>No items added yet</p>
                        <p class="sub">Use the form above to add items.</p>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>

</main>

<!-- CANCEL MODAL -->
<div class="modal-overlay-pp" id="cancelModal">
    <div class="modal-content-pp">
        <div class="modal-header-pp">
            <h3 class="modal-title-pp"><i class="fas fa-exclamation-triangle"></i> Cancel Purchase?</h3>
            <button class="modal-close-pp" onclick="closeCancelModal()">&times;</button>
        </div>
        <div class="cancel-warning-icon-pp"><i class="fas fa-exclamation-triangle"></i></div>
        <p style="text-align:center;font-size:0.9rem;margin-bottom:16px;color:var(--pp-text-primary);">
            Are you sure you want to cancel this purchase?
            <br><span style="color:#DC2626;font-weight:600;">This action cannot be undone.</span>
        </p>
        <form method="POST" id="cancelPurchaseForm">
            <input type="hidden" name="action" value="cancel_purchase">
            <input type="hidden" name="purchase_id" value="<?= $purchase_id ?>">
            <div class="cancel-reason-group-pp">
                <label>Cancel Reason <span style="color:var(--pp-text-muted);font-weight:400;">(Optional)</span></label>
                <textarea name="cancel_reason_final" rows="3" placeholder="Why are you cancelling this purchase?"></textarea>
            </div>
            <div class="modal-actions-pp">
                <button type="button" class="btn-close-modal-pp" onclick="closeCancelModal()">
                    <i class="fas fa-times"></i> No, Keep It
                </button>
                <button type="submit" class="btn-confirm-cancel-pp">
                    <i class="fas fa-check"></i> Yes, Cancel Purchase
                </button>
            </div>
        </form>
    </div>
</div>

<script>
    // ================================================================
    // ✅ V14: MONEY FORMAT AUTO (1,000,000)
    // ================================================================
    
    function formatMoneyInput(value, allowDecimal) {
        if (allowDecimal === undefined) allowDecimal = true;
        
        let clean = String(value).replace(/[^\d.]/g, '');
        
        if (!allowDecimal) {
            clean = clean.replace(/\./g, '');
        } else {
            const parts = clean.split('.');
            if (parts.length > 2) {
                clean = parts[0] + '.' + parts.slice(1).join('');
            }
        }
        
        const parts = clean.split('.');
        let intPart = parts[0];
        let decPart = parts.length > 1 ? parts[1].substring(0, 2) : null;
        
        if (intPart) {
            intPart = intPart.replace(/\B(?=(\d{3})+(?!\d))/g, ',');
        }
        
        if (decPart !== null) {
            return intPart + '.' + decPart;
        }
        return intPart;
    }
    
    function stripMoneyFormat(value) {
        return String(value).replace(/,/g, '');
    }
    
    function applyMoneyFormatToInput(input) {
        if (input.dataset.moneyFormatted === '1') return;
        input.dataset.moneyFormatted = '1';
        
        if (input.id === 'discountValueInput') {
            const mode = document.getElementById('discountTypeInput')?.value || 'amount';
            if (mode === 'percent') return;
        }
        
        if (input.value && input.value !== '0' && input.value !== '0.00') {
            input.value = formatMoneyInput(input.value);
        }
        
        input.addEventListener('input', function() {
            if (this.id === 'discountValueInput') {
                const mode = document.getElementById('discountTypeInput')?.value || 'amount';
                if (mode === 'percent') {
                    if (typeof updateDiscountPreview === 'function') updateDiscountPreview();
                    return;
                }
            }
            
            const cursorPos = this.selectionStart;
            const oldLength = this.value.length;
            
            this.value = formatMoneyInput(this.value);
            
            const newLength = this.value.length;
            const diff = newLength - oldLength;
            const newPos = Math.max(0, cursorPos + diff);
            this.setSelectionRange(newPos, newPos);
            
            if (typeof updateDiscountPreview === 'function') updateDiscountPreview();
        });
        
        input.addEventListener('blur', function() {
            if (this.value === '' || this.value === '.') {
                this.value = '0';
                return;
            }
            if (this.value.startsWith('.')) {
                this.value = '0' + this.value;
            }
        });
    }
    
    function initMoneyFormatting() {
        document.querySelectorAll('input.money-input').forEach(function(input) {
            if (input.type === 'number') {
                input.type = 'text';
                input.inputMode = 'decimal';
            }
            applyMoneyFormatToInput(input);
        });
    }
    
    function hookAllForms() {
        document.querySelectorAll('form').forEach(function(form) {
            if (form.dataset.moneyHooked === '1') return;
            form.dataset.moneyHooked = '1';
            
            form.addEventListener('submit', function() {
                form.querySelectorAll('input.money-input').forEach(function(input) {
                    if (input.id === 'discountValueInput') {
                        const mode = document.getElementById('discountTypeInput')?.value || 'amount';
                        if (mode === 'percent') return;
                    }
                    if (input.value) {
                        input.value = stripMoneyFormat(input.value);
                    }
                });
            });
        });
    }
    
    function observeNewInputs() {
        const observer = new MutationObserver(function(mutations) {
            let needsInit = false;
            mutations.forEach(function(m) {
                m.addedNodes.forEach(function(node) {
                    if (node.nodeType === 1) {
                        if (node.matches && node.matches('input.money-input')) needsInit = true;
                        if (node.querySelectorAll && node.querySelectorAll('input.money-input').length > 0) needsInit = true;
                    }
                });
            });
            if (needsInit) { initMoneyFormatting(); hookAllForms(); }
        });
        observer.observe(document.body, { childList: true, subtree: true });
    }
    
    // ================================================================
    // ✅ V15: JSON DATA
    // ================================================================
    const MED_REORDER_MAP = <?= json_encode($med_reorder_map, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    const EQUIP_REORDER_MAP = <?= json_encode($equip_reorder_map, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    const ALL_MEDICINES = <?= json_encode(array_map(function($m) {
        return [
            'name' => $m['medication_name'], 'category' => $m['category'], 'unit' => $m['unit'],
            'selling_price' => (float)$m['selling_price'], 'buying_price' => (float)$m['buying_price'],
            'supplier' => $m['supplier'], 'batch_count' => (int)$m['batch_count'],
            'total_quantity' => (int)$m['total_quantity'], 'reorder_level' => (int)$m['reorder_level']
        ];
    }, $all_medicines), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    const ALL_EQUIPMENT = <?= json_encode(array_map(function($e) {
        return [
            'name' => $e['equipment_name'], 'category' => $e['category'], 'unit' => $e['unit'],
            'selling_price' => (float)$e['selling_price'], 'buying_price' => (float)$e['buying_price'],
            'supplier' => $e['supplier'], 'batch_count' => (int)$e['batch_count'],
            'total_quantity' => (int)$e['total_quantity'], 'reorder_level' => (int)$e['reorder_level']
        ];
    }, $all_equipment), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;

    // ================================================================
    // ✅ V13: Update reorder info
    // ================================================================
    function updateReorderInfo(type, itemName) {
        const map = (type === 'medicine') ? MED_REORDER_MAP : EQUIP_REORDER_MAP;
        const inputId = (type === 'medicine') ? 'purchaseReorderLevel' : 'purchaseEquipReorderLevel';
        const existingNoteId = (type === 'medicine') ? 'reorderExistingNote' : 'equipReorderExistingNote';
        const newNoteId = (type === 'medicine') ? 'reorderNewNote' : 'equipReorderNewNote';
        const iconId = (type === 'medicine') ? 'reorderIcon' : 'equipReorderIcon';
        const currentValId = (type === 'medicine') ? 'currentReorderVal' : 'currentEquipReorderVal';
        const batchInfoId = (type === 'medicine') ? 'medicineBatchInfo' : 'equipmentBatchInfo';
        const batchCountId = (type === 'medicine') ? 'existingBatchesCount' : 'existingEquipBatchesCount';
        
        const input = document.getElementById(inputId);
        const existingNote = document.getElementById(existingNoteId);
        const newNote = document.getElementById(newNoteId);
        const icon = document.getElementById(iconId);
        const currentValEl = document.getElementById(currentValId);
        const batchInfo = document.getElementById(batchInfoId);
        const batchCountEl = document.getElementById(batchCountId);
        
        if (!input) return;
        
        const key = (itemName || '').toLowerCase().trim();
        const existing = map[key];
        
        if (existing && existing.reorder_level > 0) {
            input.value = existing.reorder_level;
            input.readOnly = false;
            input.classList.remove('locked');
            input.classList.add('editable-reorder');
            if (existingNote) existingNote.classList.add('show');
            if (newNote) newNote.classList.remove('show');
            if (icon) icon.style.display = 'inline';
            if (currentValEl) currentValEl.textContent = existing.reorder_level;
            if (batchInfo && batchCountEl) {
                batchCountEl.textContent = existing.batch_count;
                batchInfo.style.display = 'block';
                batchInfo.classList.add('existing');
            }
        } else {
            input.readOnly = false;
            input.classList.remove('locked', 'editable-reorder');
            input.value = (type === 'medicine') ? 10 : 5;
            if (existingNote) existingNote.classList.remove('show');
            if (newNote) newNote.classList.add('show');
            if (icon) icon.style.display = 'none';
            if (batchInfo) batchInfo.style.display = 'none';
        }
    }

    // ================================================================
    // MEDICINE AUTOCOMPLETE
    // ================================================================
    const medNameInput = document.getElementById('purchaseMedicineName');
    const medAutocomplete = document.getElementById('purchaseMedicineAutocomplete');
    
    if (medNameInput && medAutocomplete) {
        medNameInput.addEventListener('input', function() {
            const q = this.value.toLowerCase().trim();
            updateReorderInfo('medicine', this.value);
            if (q.length < 1) { medAutocomplete.classList.remove('show'); return; }
            const matches = ALL_MEDICINES.filter(m => m.name.toLowerCase().includes(q)).slice(0, 10);
            if (matches.length === 0) { medAutocomplete.classList.remove('show'); return; }
            medAutocomplete.innerHTML = matches.map(m => {
                const isOutOfStock = m.batch_count === 0 || m.total_quantity <= 0;
                return `
                <div class="autocomplete-item-pp" onclick="selectMedicine('${m.name.replace(/'/g, "\\'")}')">
                    <strong>${m.name}</strong>
                    ${m.batch_count > 0 ? `<span class="existing-badge-pp"><i class="fas fa-layer-group"></i> ${m.batch_count} batch${m.batch_count > 1 ? 'es' : ''}</span>` : ''}
                    ${isOutOfStock ? `<span class="out-of-stock-badge-pp"><i class="fas fa-exclamation-triangle"></i> OUT OF STOCK</span>` : ''}
                    <span class="item-detail-pp">
                        ${m.category || 'N/A'} · ${m.batch_count > 0 
                            ? `Buy: TSh ${Math.round(m.buying_price).toLocaleString()} · Sell: TSh ${Math.round(m.selling_price).toLocaleString()}`
                            : 'New item'}
                    </span>
                </div>
                `;
            }).join('');
            medAutocomplete.classList.add('show');
        });
        medNameInput.addEventListener('blur', function() {
            setTimeout(() => medAutocomplete.classList.remove('show'), 200);
        });
    }
    
    function selectMedicine(name) {
        if (medNameInput) {
            medNameInput.value = name;
            medNameInput.dispatchEvent(new Event('input'));
        }
        if (medAutocomplete) medAutocomplete.classList.remove('show');
        
        const info = MED_REORDER_MAP[name.toLowerCase().trim()];
        if (!info) return;
        
        if (info.category) {
            const catSel = document.getElementById('purchaseCategorySelect');
            if (catSel) {
                const opt = Array.from(catSel.options).find(o => o.value === info.category);
                if (opt) { catSel.value = info.category; }
                else {
                    const newOpt = new Option(info.category, info.category, true, true);
                    catSel.add(newOpt);
                    catSel.value = info.category;
                }
                catSel.classList.add('auto-filled');
            }
        }
        if (info.unit) {
            const unitSel = document.getElementById('purchaseUnit');
            if (unitSel) {
                const opt = Array.from(unitSel.options).find(o => o.value === info.unit);
                if (opt) { unitSel.value = info.unit; }
                else {
                    const newOpt = new Option(info.unit, info.unit, true, true);
                    unitSel.add(newOpt);
                    unitSel.value = info.unit;
                }
                unitSel.classList.add('auto-filled');
            }
        }
        if (info.buying_price > 0) {
            const bp = document.getElementById('purchaseBuyingPrice');
            if (bp) { bp.value = formatMoneyInput(Math.round(info.buying_price)); bp.classList.add('auto-filled'); }
        }
        if (info.selling_price > 0) {
            const sp = document.getElementById('purchaseUnitPrice');
            if (sp) { sp.value = formatMoneyInput(Math.round(info.selling_price)); sp.classList.add('auto-filled'); }
        }
        if (info.supplier) {
            const sup = document.getElementById('purchaseSupplier');
            if (sup) { sup.value = info.supplier; sup.classList.add('auto-filled'); }
        }
        if (info.reorder_level > 0) {
            const rl = document.getElementById('purchaseReorderLevel');
            if (rl) rl.value = info.reorder_level;
        }
        
        generateBatch('med');
        
        const qtyInput = document.getElementById('purchaseQuantity');
        if (qtyInput) qtyInput.focus();
    }

    // ================================================================
    // EQUIPMENT AUTOCOMPLETE
    // ================================================================
    const equipNameInput = document.getElementById('purchaseEquipmentName');
    const equipAutocomplete = document.getElementById('purchaseEquipmentAutocomplete');
    
    if (equipNameInput && equipAutocomplete) {
        equipNameInput.addEventListener('input', function() {
            const q = this.value.toLowerCase().trim();
            updateReorderInfo('equipment', this.value);
            if (q.length < 1) { equipAutocomplete.classList.remove('show'); return; }
            const matches = ALL_EQUIPMENT.filter(e => e.name.toLowerCase().includes(q)).slice(0, 10);
            if (matches.length === 0) { equipAutocomplete.classList.remove('show'); return; }
            equipAutocomplete.innerHTML = matches.map(e => {
                const isOutOfStock = e.batch_count === 0 || e.total_quantity <= 0;
                return `
                <div class="autocomplete-item-pp" onclick="selectEquipment('${e.name.replace(/'/g, "\\'")}')">
                    <strong>${e.name}</strong>
                    ${e.batch_count > 0 ? `<span class="existing-badge-pp"><i class="fas fa-layer-group"></i> ${e.batch_count} batch${e.batch_count > 1 ? 'es' : ''}</span>` : ''}
                    ${isOutOfStock ? `<span class="out-of-stock-badge-pp"><i class="fas fa-exclamation-triangle"></i> OUT OF STOCK</span>` : ''}
                    <span class="item-detail-pp">
                        ${e.category || 'N/A'} · ${e.batch_count > 0 
                            ? `Buy: TSh ${Math.round(e.buying_price).toLocaleString()} · Sell: TSh ${Math.round(e.selling_price).toLocaleString()}`
                            : 'New item'}
                    </span>
                </div>
                `;
            }).join('');
            equipAutocomplete.classList.add('show');
        });
        equipNameInput.addEventListener('blur', function() {
            setTimeout(() => equipAutocomplete.classList.remove('show'), 200);
        });
    }
    
    function selectEquipment(name) {
        if (equipNameInput) {
            equipNameInput.value = name;
            equipNameInput.dispatchEvent(new Event('input'));
        }
        if (equipAutocomplete) equipAutocomplete.classList.remove('show');
        
        const info = EQUIP_REORDER_MAP[name.toLowerCase().trim()];
        if (!info) return;
        
        if (info.category) {
            const catSel = document.getElementById('purchaseEquipCategorySelect');
            if (catSel) {
                const opt = Array.from(catSel.options).find(o => o.value === info.category);
                if (opt) { catSel.value = info.category; }
                else {
                    const newOpt = new Option(info.category, info.category, true, true);
                    catSel.add(newOpt);
                    catSel.value = info.category;
                }
                catSel.classList.add('auto-filled');
            }
        }
        if (info.unit) {
            const unitSel = document.getElementById('purchaseEquipUnit');
            if (unitSel) {
                const opt = Array.from(unitSel.options).find(o => o.value === info.unit);
                if (opt) { unitSel.value = info.unit; }
                else {
                    const newOpt = new Option(info.unit, info.unit, true, true);
                    unitSel.add(newOpt);
                    unitSel.value = info.unit;
                }
                unitSel.classList.add('auto-filled');
            }
        }
        if (info.buying_price > 0) {
            const bp = document.getElementById('purchaseEquipBuyingPrice');
            if (bp) { bp.value = formatMoneyInput(Math.round(info.buying_price)); bp.classList.add('auto-filled'); }
        }
        if (info.selling_price > 0) {
            const sp = document.getElementById('purchaseEquipSellingPrice');
            if (sp) { sp.value = formatMoneyInput(Math.round(info.selling_price)); sp.classList.add('auto-filled'); }
        }
        if (info.supplier) {
            const sup = document.getElementById('purchaseEquipSupplier');
            if (sup) { sup.value = info.supplier; sup.classList.add('auto-filled'); }
        }
        if (info.reorder_level > 0) {
            const rl = document.getElementById('purchaseEquipReorderLevel');
            if (rl) rl.value = info.reorder_level;
        }
        
        generateBatch('equip');
        
        const qtyInput = document.getElementById('purchaseEquipQuantity');
        if (qtyInput) qtyInput.focus();
    }

    // ================================================================
    // RESET FORMS
    // ================================================================
    function resetMedicineForm() {
        document.querySelectorAll('#addMedicineForm .auto-filled').forEach(el => {
            el.classList.remove('auto-filled');
        });
        
        const reorderExisting = document.getElementById('reorderExistingNote');
        const reorderNew = document.getElementById('reorderNewNote');
        const reorderIcon = document.getElementById('reorderIcon');
        const batchInfo = document.getElementById('medicineBatchInfo');
        
        if (reorderExisting) reorderExisting.classList.remove('show');
        if (reorderNew) reorderNew.classList.add('show');
        if (reorderIcon) reorderIcon.style.display = 'none';
        if (batchInfo) batchInfo.style.display = 'none';
        
        const rl = document.getElementById('purchaseReorderLevel');
        if (rl) {
            rl.value = 10;
            rl.classList.remove('editable-reorder');
        }
        
        generateBatch('med');
    }
    
    function resetEquipmentForm() {
        document.querySelectorAll('#addEquipmentForm .auto-filled').forEach(el => {
            el.classList.remove('auto-filled');
        });
        
        const reorderExisting = document.getElementById('equipReorderExistingNote');
        const reorderNew = document.getElementById('equipReorderNewNote');
        const reorderIcon = document.getElementById('equipReorderIcon');
        const batchInfo = document.getElementById('equipmentBatchInfo');
        
        if (reorderExisting) reorderExisting.classList.remove('show');
        if (reorderNew) reorderNew.classList.add('show');
        if (reorderIcon) reorderIcon.style.display = 'none';
        if (batchInfo) batchInfo.style.display = 'none';
        
        const rl = document.getElementById('purchaseEquipReorderLevel');
        if (rl) {
            rl.value = 5;
            rl.classList.remove('editable-reorder');
        }
        
        generateBatch('equip');
    }

    // ================================================================
    // HELPERS
    // ================================================================
    function closeMessage() {
        const box = document.getElementById('messageBox');
        if (box) box.style.display = 'none';
    }
    
    function openCancelModal() {
        document.getElementById('cancelModal').classList.add('show');
    }
    
    function closeCancelModal() {
        document.getElementById('cancelModal').classList.remove('show');
    }
    
    function openPDFView(purchaseId) {
        window.open('purchase_pdf.php?id=' + purchaseId, '_blank');
    }
    
    function generateBatch(type) {
        const prefix = type === 'medicine' ? 'BATCH' : 'EQP';
        const date = new Date().toISOString().slice(0, 10).replace(/-/g, '');
        const random = Math.random().toString(36).substring(2, 8).toUpperCase();
        const batch = `${prefix}-${date}-${random}`;
        
        const inputId = type === 'medicine' ? 'purchaseBatchInput' : 'purchaseEquipBatchInput';
        const input = document.getElementById(inputId);
        if (input) input.value = batch;
    }
    
    function toggleCategory(type) {
        if (type === 'med') {
            const sel = document.getElementById('purchaseCategorySelect');
            const manual = document.getElementById('purchaseCategoryManual');
            if (sel && manual) {
                if (manual.style.display === 'none') {
                    manual.style.display = 'block';
                    sel.required = false;
                    manual.required = true;
                    manual.focus();
                } else {
                    manual.style.display = 'none';
                    sel.required = true;
                    manual.required = false;
                }
            }
        } else {
            const sel = document.getElementById('purchaseEquipCategorySelect');
            const manual = document.getElementById('purchaseEquipCategoryManual');
            if (sel && manual) {
                if (manual.style.display === 'none') {
                    manual.style.display = 'block';
                    sel.required = false;
                    manual.required = true;
                    manual.focus();
                } else {
                    manual.style.display = 'none';
                    sel.required = true;
                    manual.required = false;
                }
            }
        }
    }
    
    function toggleUnit(type) {
        if (type === 'med') {
            const sel = document.getElementById('purchaseUnit');
            const manual = document.getElementById('purchaseUnitManual');
            if (sel && manual) {
                if (manual.style.display === 'none') {
                    manual.style.display = 'block';
                    sel.required = false;
                    manual.required = true;
                    manual.focus();
                } else {
                    manual.style.display = 'none';
                    sel.required = true;
                    manual.required = false;
                }
            }
        } else {
            const sel = document.getElementById('purchaseEquipUnit');
            const manual = document.getElementById('purchaseEquipUnitManual');
            if (sel && manual) {
                if (manual.style.display === 'none') {
                    manual.style.display = 'block';
                    sel.required = false;
                    manual.required = true;
                    manual.focus();
                } else {
                    manual.style.display = 'none';
                    sel.required = true;
                    manual.required = false;
                }
            }
        }
    }
    
    // ================================================================
    // DISCOUNT FUNCTIONS
    // ================================================================
    function setDiscountMode(mode) {
        document.getElementById('discountTypeInput').value = mode;
        
        const btnAmount = document.getElementById('btnModeAmount');
        const btnPercent = document.getElementById('btnModePercent');
        const prefix = document.getElementById('discountPrefix');
        const suffix = document.getElementById('discountSuffix');
        const input = document.getElementById('discountValueInput');
        const label = document.getElementById('discountInputLabel');
        
        if (mode === 'amount') {
            btnAmount?.classList.add('active');
            btnPercent?.classList.remove('active');
            if (prefix) prefix.style.display = 'inline';
            if (suffix) suffix.style.display = 'none';
            if (input) {
                input.classList.remove('percent-mode');
                input.classList.add('amount-mode');
                input.value = '0';
            }
            if (label) label.textContent = 'Discount Amount (TSh)';
        } else {
            btnPercent?.classList.add('active');
            btnAmount?.classList.remove('active');
            if (prefix) prefix.style.display = 'none';
            if (suffix) suffix.style.display = 'inline';
            if (input) {
                input.classList.add('percent-mode');
                input.classList.remove('amount-mode');
                input.value = '0';
            }
            if (label) label.textContent = 'Discount Percent (%)';
        }
        
        updateDiscountPreview();
    }
    
    function updateDiscountPreview() {
        const mode = document.getElementById('discountTypeInput')?.value || 'amount';
        const input = document.getElementById('discountValueInput');
        const subtotal = parseFloat(<?= json_encode((float)($current_purchase['total_buying_cost'] ?? 0)) ?>) || 0;
        
        if (!input) return;
        
        const val = parseFloat(stripMoneyFormat(input.value)) || 0;
        let discountAmount = 0;
        
        if (mode === 'percent') {
            discountAmount = subtotal * (Math.min(Math.max(val, 0), 100) / 100);
        } else {
            discountAmount = Math.min(Math.max(val, 0), subtotal);
        }
        
        const finalBuying = Math.max(subtotal - discountAmount, 0);
        
        const preview = document.getElementById('discountPreviewAmount');
        const summaryDisc = document.getElementById('summaryDiscount');
        const summaryFinal = document.getElementById('summaryFinal');
        
        if (preview) preview.textContent = '-TSh ' + Math.round(discountAmount).toLocaleString();
        if (summaryDisc) summaryDisc.textContent = Math.round(discountAmount).toLocaleString();
        if (summaryFinal) summaryFinal.textContent = Math.round(finalBuying).toLocaleString();
    }
    
    function clearDiscount() {
        const input = document.getElementById('discountValueInput');
        if (input) {
            input.value = '0';
            updateDiscountPreview();
        }
    }
    
    // ================================================================
    // INIT on DOM ready
    // ================================================================
    document.addEventListener('DOMContentLoaded', function() {
        initMoneyFormatting();
        hookAllForms();
        observeNewInputs();
        
        const medIn = document.getElementById('purchaseMedicineName');
        if (medIn && medIn.value) {
            updateReorderInfo('medicine', medIn.value);
        }
        
        const equipIn = document.getElementById('purchaseEquipmentName');
        if (equipIn && equipIn.value) {
            updateReorderInfo('equipment', equipIn.value);
        }
        
        if (document.getElementById('discountValueInput')) {
            updateDiscountPreview();
        }
    });
</script>

</body>
</html>