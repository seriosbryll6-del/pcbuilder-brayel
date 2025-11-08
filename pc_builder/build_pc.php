<?php
// build_pc.php
session_start();
include('db_connect.php');

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

// Handle loading a saved build
if (isset($_GET['load_build'])) {
    $build_id = intval($_GET['load_build']);
    $user_id = intval($_SESSION['user_id']);

    // Only load if the build belongs to the current user
    $load_sql = "SELECT * FROM user_builds WHERE id = ? AND user_id = ? LIMIT 1";
    $stmt = mysqli_prepare($conn, $load_sql);
    mysqli_stmt_bind_param($stmt, "ii", $build_id, $user_id);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    if ($row = mysqli_fetch_assoc($result)) {
        $_SESSION['pc_build'] = json_decode($row['components'], true);
        $_SESSION['message'] = "Build loaded successfully!";
    }
}

// Initialize empty build if none exists
if (!isset($_SESSION['pc_build'])) {
    $_SESSION['pc_build'] = array(
        'cpu' => null,
        'gpu' => null,
        'ram' => null,
        'motherboard' => null,
        'storage' => null,
        'psu' => null,
        'case' => null
    );
}

// Allowed component keys
$allowed_components = array('cpu', 'gpu', 'ram', 'motherboard', 'storage', 'psu', 'case');

// Simple in-file component metadata (for compatibility & performance estimation)
$component_catalog = array(
    // CPUs
    'cpu1' => array('name' => 'Intel Core i5-13600K', 'brand' => 'Intel', 'socket' => 'LGA1700', 'score' => 70),
    'cpu2' => array('name' => 'AMD Ryzen 7 7800X3D', 'brand' => 'AMD', 'socket' => 'AM5', 'score' => 90),
    'cpu3' => array('name' => 'Intel Core i9-14900K', 'brand' => 'Intel', 'socket' => 'LGA1851', 'score' => 98),
    'cpu4' => array('name' => 'AMD Ryzen 5 7600X', 'brand' => 'AMD', 'socket' => 'AM5', 'score' => 65),
    // GPUs
    'gpu1' => array('name' => 'NVIDIA GeForce RTX 4070', 'brand' => 'NVIDIA', 'tdp' => 200, 'score' => 80),
    'gpu2' => array('name' => 'AMD Radeon RX 7800 XT', 'brand' => 'AMD', 'tdp' => 300, 'score' => 85),
    'gpu3' => array('name' => 'NVIDIA GeForce RTX 4090', 'brand' => 'NVIDIA', 'tdp' => 450, 'score' => 99),
    'gpu4' => array('name' => 'AMD Radeon RX 7600', 'brand' => 'AMD', 'tdp' => 120, 'score' => 55),
    // RAM
    'ram1' => array('name' => 'Corsair Vengeance 16GB DDR5', 'type' => 'DDR5', 'size_gb' => 16, 'score' => 60),
    'ram2' => array('name' => 'G.Skill Trident Z 32GB DDR5', 'type' => 'DDR5', 'size_gb' => 32, 'score' => 80),
    'ram3' => array('name' => 'Kingston Fury 64GB DDR5', 'type' => 'DDR5', 'size_gb' => 64, 'score' => 95),
    'ram4' => array('name' => 'TeamGroup T-Force 16GB DDR5', 'type' => 'DDR5', 'size_gb' => 16, 'score' => 55),
    // Motherboards
    'mb1' => array('name' => 'ASUS ROG Strix B760-F', 'brand' => 'ASUS', 'socket' => 'LGA1700', 'ram_type' => 'DDR5'),
    'mb2' => array('name' => 'MSI MAG B650 Tomahawk', 'brand' => 'MSI', 'socket' => 'AM5', 'ram_type' => 'DDR5'),
    'mb3' => array('name' => 'Gigabyte Z790 AORUS Elite', 'brand' => 'Gigabyte', 'socket' => 'LGA1700', 'ram_type' => 'DDR5'),
    'mb4' => array('name' => 'ASRock B650M-HDV/M.2', 'brand' => 'ASRock', 'socket' => 'AM5', 'ram_type' => 'DDR5'),
    // Storage
    'storage1' => array('name' => 'Samsung 980 Pro 1TB NVMe', 'type' => 'NVMe', 'score' => 80),
    'storage2' => array('name' => 'WD Black SN850X 2TB NVMe', 'type' => 'NVMe', 'score' => 85),
    'storage3' => array('name' => 'Crucial P5 Plus 1TB NVMe', 'type' => 'NVMe', 'score' => 75),
    'storage4' => array('name' => 'Seagate Barracuda 2TB HDD', 'type' => 'HDD', 'score' => 40),
    // PSUs
    'psu1' => array('name' => 'Corsair RM750x 750W 80+ Gold', 'watt' => 750),
    'psu2' => array('name' => 'Seasonic Focus GX-850 850W 80+ Gold', 'watt' => 850),
    'psu3' => array('name' => 'EVGA SuperNOVA 1000 G6 1000W 80+ Gold', 'watt' => 1000),
    'psu4' => array('name' => 'be quiet! Straight Power 11 650W 80+ Platinum', 'watt' => 650),
    // Cases
    'case1' => array('name' => 'NZXT H510', 'size' => 'ATX'),
    'case2' => array('name' => 'Fractal Design Meshify C', 'size' => 'ATX'),
    'case3' => array('name' => 'Corsair 4000D', 'size' => 'ATX'),
    'case4' => array('name' => 'Cooler Master NR200', 'size' => 'Mini-ITX')
);

// Fetch components uploaded by store owners (marketplace) and merge into catalog
$mapDBToBuild = [
    'processor' => 'cpu',
    'graphics_card' => 'gpu',
    'memory' => 'ram',
    'motherboard' => 'motherboard',
    'storage' => 'storage',
    'power_supply' => 'psu',
    'case' => 'case'
];

$db_components = array_fill_keys(array_values($mapDBToBuild), []);

// Fixed SQL query - using only existing columns from users table
$res = mysqli_query($conn, "
    SELECT c.*, 
           u.name as owner_name,
           u.email as owner_email
    FROM components c 
    LEFT JOIN users u ON c.user_id = u.id 
    WHERE c.status = 'active'
");
if ($res) {
    while ($row = mysqli_fetch_assoc($res)) {
        // Normalize DB category to a canonical key: lowercase, replace non-alphanum with underscore
        $rawCat = trim($row['category']);
        $dbCat = strtolower(preg_replace('/[^a-z0-9]+/i', '_', $rawCat));
        $dbCat = trim($dbCat, '_');
        if (!isset($mapDBToBuild[$dbCat]))
            continue;
        $buildKey = $mapDBToBuild[$dbCat];
        $db_components[$buildKey][] = $row;

        // Normalize specifications and merge into component_catalog using key 'db{id}'
        $specs = json_decode($row['specifications'], true) ?: array();
        $entry = array('name' => $row['name'], 'brand' => $row['brand']);

        // Normalize common keys to match the internal catalog
        if (isset($specs['socket_type']))
            $entry['socket'] = $specs['socket_type'];
        if (isset($specs['socket']))
            $entry['socket'] = $specs['socket'];
        if (isset($specs['type']))
            $entry['type'] = $specs['type'];
        if (isset($specs['ram_type']))
            $entry['ram_type'] = $specs['ram_type'];
        if (isset($specs['wattage']))
            $entry['tdp'] = $specs['wattage'];
        if (isset($specs['tdp']))
            $entry['tdp'] = $specs['tdp'];
        if (isset($specs['size_gb']))
            $entry['size_gb'] = $specs['size_gb'];
        if (isset($specs['vram']))
            $entry['vram'] = $specs['vram'];

        // Determine a simple score based on performance field or fallback
        $perf = strtolower($row['performance'] ?? '');
        if ($perf === 'high')
            $score = 90;
        elseif ($perf === 'midrange' || $perf === 'mid')
            $score = 65;
        elseif ($perf === 'low')
            $score = 35;
        else
            $score = intval($specs['score'] ?? 50);
        $entry['score'] = $score;

        // Price, description, store, image (if present in DB)
        if (isset($row['price'])) {
            // try to normalize numeric price
            $entry['price'] = floatval(preg_replace('/[^0-9\.\-]/', '', $row['price']));
        }
        if (isset($row['description'])) {
            $entry['description'] = $row['description'];
        }
        // Store information
        if (isset($row['owner_name'])) {
            $entry['owner_name'] = $row['owner_name'];
        }
        if (isset($row['owner_email'])) {
            $entry['owner_email'] = $row['owner_email'];
        }
        if (isset($row['image']) && !empty($row['image'])) {
            $entry['image'] = $row['image'];
        }

        $component_catalog['db' . $row['id']] = $entry;
    }
}

// AJAX endpoint: return component + owner details as JSON when requested
if (isset($_GET['component_info'])) {
    $key = $_GET['component_info'];
    header('Content-Type: application/json; charset=utf-8');
    $out = ['found' => false];

    if (isset($component_catalog[$key])) {
        $entry = $component_catalog[$key];
        $out = [
            'found' => true,
            'key' => $key,
            'name' => isset($entry['name']) ? $entry['name'] : null,
            'brand' => isset($entry['brand']) ? $entry['brand'] : null,
            'price' => isset($entry['price']) ? $entry['price'] : null,
            'description' => isset($entry['description']) ? $entry['description'] : null,
            'score' => isset($entry['score']) ? $entry['score'] : null,
            'image' => isset($entry['image']) ? $entry['image'] : null,
            'specs' => isset($entry['specs']) ? $entry['specs'] : (isset($entry['vram']) || isset($entry['socket']) ? $entry : null),
            'stock' => isset($entry['stock']) ? $entry['stock'] : null,
            // prefer explicit store fields when present (store_name, store_email, store_location, contact_info)
            'store_name' => isset($entry['store_name']) ? $entry['store_name'] : null,
            'store_email' => isset($entry['store_email']) ? $entry['store_email'] : null,
            'store_location' => isset($entry['store_location']) ? $entry['store_location'] : null,
            'contact_info' => isset($entry['contact_info']) ? $entry['contact_info'] : null,
            // legacy owner_* fallbacks
            'owner_name' => isset($entry['owner_name']) ? $entry['owner_name'] : null,
            'owner_email' => isset($entry['owner_email']) ? $entry['owner_email'] : null,
            'owner_phone' => isset($entry['owner_phone']) ? $entry['owner_phone'] : null,
            'owner_address' => isset($entry['owner_address']) ? $entry['owner_address'] : null,
        ];

        // If this is a DB item (db{id}), try fetching latest owner info from DB (address/phone)
        if (strpos($key, 'db') === 0) {
            $id = intval(substr($key, 2));
            $q = "SELECT c.*, u.name as owner_name, u.email as owner_email, u.phone as owner_phone, u.address as owner_address FROM components c LEFT JOIN users u ON c.user_id = u.id WHERE c.id = " . $id . " LIMIT 1";
            $r = mysqli_query($conn, $q);
                if ($r && ($rowc = mysqli_fetch_assoc($r))) {
                    // overwrite with freshest DB values
                    $out['name'] = $rowc['name'];
                    $out['brand'] = $rowc['brand'];
                    $out['price'] = isset($rowc['price']) ? $rowc['price'] : $out['price'];
                    $out['description'] = $rowc['description'] ?: $out['description'];
                    $out['image'] = !empty($rowc['image']) ? $rowc['image'] : $out['image'];
                    // If users table has store_name or related fields, prefer them
                    if (!empty($rowc['store_name'])) $out['store_name'] = $rowc['store_name'];
                    if (!empty($rowc['store_email'])) $out['store_email'] = $rowc['store_email'];
                    if (!empty($rowc['store_location'])) $out['store_location'] = $rowc['store_location'];
                    if (!empty($rowc['contact_info'])) $out['contact_info'] = $rowc['contact_info'];

                    $out['owner_name'] = $rowc['owner_name'] ?: $out['owner_name'];
                    $out['owner_email'] = $rowc['owner_email'] ?: $out['owner_email'];
                    $out['owner_phone'] = $rowc['owner_phone'] ?: $out['owner_phone'];
                    $out['owner_address'] = $rowc['owner_address'] ?: $out['owner_address'];
                    // attempt to decode specifications
                    $specs = json_decode($rowc['specifications'], true);
                    if ($specs && is_array($specs))
                        $out['specs'] = $specs;
                }
            $out['stock'] = isset($rowc['stock']) ? intval($rowc['stock']) : $out['stock'];
        }
    }

    echo json_encode($out);
    exit();
}

// Remove any session-selected components that are not from the database (non-db keys)
// Handle copying a public/other user's saved build into the current session (assemble into builder)
if (isset($_GET['copy_build'])) {
    $copy_id = intval($_GET['copy_build']);
    $stmtc = mysqli_prepare($conn, "SELECT components FROM user_builds WHERE id = ? LIMIT 1");
    if ($stmtc) {
        mysqli_stmt_bind_param($stmtc, 'i', $copy_id);
        mysqli_stmt_execute($stmtc);
        $resC = mysqli_stmt_get_result($stmtc);
        if ($rowC = mysqli_fetch_assoc($resC)) {
            $comps = json_decode($rowC['components'], true);
            if (is_array($comps)) {
                // initialize if not set
                if (!isset($_SESSION['pc_build'])) {
                    $_SESSION['pc_build'] = array_fill_keys($allowed_components, null);
                }
                foreach ($allowed_components as $ck) {
                    if (!empty($comps[$ck]) && is_string($comps[$ck])) {
                        // copy the db key (e.g. 'db123') into session; validation/cleanup runs later
                        $_SESSION['pc_build'][$ck] = $comps[$ck];
                    }
                }
                $_SESSION['message'] = 'Build assembled into your builder.';
                header('Location: build_pc.php');
                exit();
            }
        }
        mysqli_stmt_close($stmtc);
    }
    // fallback
    $_SESSION['message'] = 'Could not copy the requested build.';
    header('Location: browse_components.php');
    exit();
}
$removed = 0;
foreach (array_keys($_SESSION['pc_build']) as $ck) {
    $val = $_SESSION['pc_build'][$ck];
    if (empty($val))
        continue;
    // keep only keys that exist in the merged catalog and originate from DB (db{id})
    if (!isset($component_catalog[$val]) || strpos($val, 'db') !== 0) {
        $_SESSION['pc_build'][$ck] = null;
        $removed++;
    }
}
if ($removed > 0) {
    $_SESSION['message'] = "{$removed} local sample component(s) were removed — only marketplace components are shown.";
}

// Handle component selection and wizard navigation
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    // Budget setter
    if (isset($_POST['budget_action']) && $_POST['budget_action'] === 'set_budget') {
        $budget = isset($_POST['budget_amount']) ? floatval(preg_replace('/[^0-9\.\-]/', '', $_POST['budget_amount'])) : 0;
        $_SESSION['budget'] = $budget;
        $_SESSION['message'] = 'Budget updated.';
        // Preserve perf/step when redirecting back
        $redir = 'build_pc.php';
        if (isset($_POST['redir_step']))
            $redir .= '?step=' . intval($_POST['redir_step']);
        header("Location: {$redir}");
        exit();
    }
    // Step selection posts will include component_type and component_id
    if (isset($_POST['component_type']) && isset($_POST['component_id'])) {
        $component_type = $_POST['component_type'];
        $component_id = trim($_POST['component_id']);
        $next_step = isset($_POST['next_step']) ? intval($_POST['next_step']) : null;

        if (in_array($component_type, $allowed_components) && $component_id !== '') {
            $_SESSION['pc_build'][$component_type] = $component_id;
            $_SESSION['message'] = htmlspecialchars(ucfirst($component_type) . " added to your build!");
        } else {
            $_SESSION['message'] = "Invalid component selection.";
        }

        // Preserve performance filter when redirecting
        $redir_perf = '';
        if (isset($_POST['perf']) && in_array($_POST['perf'], ['all', 'high', 'mid', 'low'])) {
            $redir_perf = '&perf=' . urlencode($_POST['perf']);
        }
        // Redirect to specific step if provided
        if ($next_step) {
            header("Location: build_pc.php?step={$next_step}{$redir_perf}");
        } else {
            header("Location: build_pc.php?{$redir_perf}");
        }
        exit();
    }

    // Save build to profile
    if (isset($_POST['action']) && $_POST['action'] === 'save_build') {
        // create user_builds table if not exists
        $create_sql = "CREATE TABLE IF NOT EXISTS user_builds (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            components JSON NOT NULL,
            score INT DEFAULT 0,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
        mysqli_query($conn, $create_sql);

        $components_json = json_encode($_SESSION['pc_build']);
        $score = isset($_POST['estimated_score']) ? intval($_POST['estimated_score']) : 0;
        $user_id = intval($_SESSION['user_id']);

        // Begin transaction: decrement stock for DB components atomically then save build
        mysqli_begin_transaction($conn);
        $out_of_stock = [];
        $not_found = [];
        $updated_ids = [];

        foreach ($_SESSION['pc_build'] as $ctype => $val) {
            if (!$val)
                continue;
            // only DB marketplace items have keys like 'db{ID}'
            if (strpos($val, 'db') === 0) {
                $comp_id = intval(substr($val, 2));
                // lock the component row
                $stmt = mysqli_prepare($conn, "SELECT stock, name FROM components WHERE id = ? LIMIT 1 FOR UPDATE");
                if (!$stmt) {
                    continue;
                }
                mysqli_stmt_bind_param($stmt, 'i', $comp_id);
                mysqli_stmt_execute($stmt);
                $res = mysqli_stmt_get_result($stmt);
                $row = mysqli_fetch_assoc($res);
                mysqli_stmt_close($stmt);

                if (!$row) {
                    $not_found[] = $comp_id;
                    break;
                }

                $stock = isset($row['stock']) ? intval($row['stock']) : null;
                $comp_name = $row['name'] ?? ('#' . $comp_id);

                if ($stock === null) {
                    // treat null as unlimited stock; do nothing
                    continue;
                }
                if ($stock <= 0) {
                    $out_of_stock[] = $comp_name;
                    break;
                }

                // decrement stock by 1
                $upd = mysqli_prepare($conn, "UPDATE components SET stock = stock - 1 WHERE id = ?");
                mysqli_stmt_bind_param($upd, 'i', $comp_id);
                $ok = mysqli_stmt_execute($upd);
                mysqli_stmt_close($upd);
                if ($ok)
                    $updated_ids[] = $comp_id;
                else {
                    $out_of_stock[] = $comp_name;
                    break;
                }
            }
        }

        if (!empty($not_found) || !empty($out_of_stock)) {
            // rollback and report
            mysqli_rollback($conn);
            if (!empty($not_found)) {
                $_SESSION['message'] = 'Failed to save build: one or more components were removed by the seller.';
            } else {
                $_SESSION['message'] = 'Failed to save build: some components are out of stock: ' . implode(', ', $out_of_stock);
            }
            header("Location: build_pc.php");
            exit();
        }

        // All stock updates succeeded — insert the build
        $components_esc = mysqli_real_escape_string($conn, $components_json);
        $insert_sql = "INSERT INTO user_builds (user_id, components, score) VALUES ($user_id, '$components_esc', $score)";
        if (mysqli_query($conn, $insert_sql)) {
            $build_id = mysqli_insert_id($conn);
            mysqli_commit($conn);
            $_SESSION['message'] = "Build saved to your profile.";
            header("Location: build_pc.php?saved=1&build_id={$build_id}");
            exit();
        } else {
            // insert failed — rollback and try to restore stock where possible
            mysqli_rollback($conn);
            $_SESSION['message'] = "Failed to save build.";
            header("Location: build_pc.php");
            exit();
        }
    }

    // Feedback submission
    if (isset($_POST['feedback_action']) && $_POST['feedback_action'] === 'submit_feedback') {
        $rating = isset($_POST['rating']) ? intval($_POST['rating']) : 0;
        $comments = isset($_POST['comments']) ? mysqli_real_escape_string($conn, $_POST['comments']) : '';
        $build_id = isset($_POST['build_id']) ? intval($_POST['build_id']) : 0;

        $create_fb = "CREATE TABLE IF NOT EXISTS build_feedbacks (
            id INT AUTO_INCREMENT PRIMARY KEY,
            build_id INT,
            user_id INT,
            rating INT,
            comments TEXT,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
        mysqli_query($conn, $create_fb);

        $user_id = intval($_SESSION['user_id']);
        $insert_fb = "INSERT INTO build_feedbacks (build_id, user_id, rating, comments) VALUES ($build_id, $user_id, $rating, '$comments')";
        mysqli_query($conn, $insert_fb);
        $_SESSION['message'] = "Thank you for your feedback!";
        header("Location: build_pc.php");
        exit();
    }
}

// Handle clearing the build
if (isset($_GET['clear_build'])) {
    $_SESSION['pc_build'] = array(
        'cpu' => null,
        'gpu' => null,
        'ram' => null,
        'motherboard' => null,
        'storage' => null,
        'psu' => null,
        'case' => null
    );
    $_SESSION['message'] = "Your build has been cleared!";
    header("Location: build_pc.php");
    exit();
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <link rel="icon" href="assets/images/logo.png" type="image/png">
    <title>Build PC - PC Builder</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body {
            background: linear-gradient(135deg, #181c24 0%, #232837 100%);
            color: #f8f9fa;
            min-height: 100vh;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }

        /* Sidebar Styling - Matching Uploaded Design */
        .sidebar {
            width: 250px;
            height: 100vh;
            position: fixed;
            background: #232837;
            padding: 2rem 1rem 1rem 1rem;
            box-shadow: 2px 0 10px rgba(0, 0, 0, 0.3);
            z-index: 1000;
        }

        .sidebar .nav-link {
            color: #f8f9fa;
            border-radius: 8px;
            margin-bottom: 0.5rem;
            padding: 12px 15px;
            transition: all 0.3s ease;
            font-weight: 500;
        }

        .sidebar .nav-link.active,
        .sidebar .nav-link:focus {
            background: #007bff;
            color: #fff;
            box-shadow: 0 4px 8px rgba(0, 123, 255, 0.3);
        }

        .sidebar .nav-link:hover {
            background: #1a1d23;
            color: #00b4ff;
            transform: translateX(5px);
        }

        .sidebar .nav-link i {
            width: 20px;
            text-align: center;
            margin-right: 10px;
        }

        .sidebar .text-danger:hover {
            color: #ff6b6b !important;
        }

        .main-content {
            margin-left: 250px;
            padding: 2.5rem 3vw 2rem 3vw;
            min-height: 100vh;
        }

        /* Component Cards */
        .component-card {
            background: #2e3448;
            border-radius: 12px;
            padding: 1.5rem;
            margin-bottom: 1.5rem;
            border: none;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
            transition: transform 0.3s ease;
        }

        .component-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 12px rgba(0, 0, 0, 0.15);
        }

        /* Compatibility & Performance */
        .compatibility-badge {
            padding: 8px 18px;
            border-radius: 20px;
            font-weight: bold;
            font-size: 1rem;
            letter-spacing: 0.5px;
            display: inline-block;
        }

        .compatible {
            background: #28a745;
            color: #fff;
        }

        .incompatible {
            background: #dc3545;
            color: #fff;
        }

        .performance-meter {
            height: 12px;
            border-radius: 6px;
            background: #31374a;
            overflow: hidden;
            margin-top: 1rem;
        }

        .performance-fill {
            height: 100%;
            background: linear-gradient(90deg, #007bff, #00b4ff);
            transition: width 0.5s ease;
        }

        /* Side Panel - Improved contrast for readability */
        .side-panel {
            background: #0f1720;
            /* darker to increase contrast */
            color: #e9eef8;
            /* lighter text */
            border-radius: 14px;
            box-shadow: 0 4px 18px rgba(0, 0, 0, 0.35);
            padding: 1.5rem;
            margin-bottom: 1.5rem;
            border: 1px solid rgba(255, 255, 255, 0.03);
        }

        .analytics-card {
            background: transparent;
            /* let side-panel provide main background */
            border-radius: 12px;
            box-shadow: none;
            padding: 1rem 0.5rem;
            margin-bottom: 1rem;
        }

        .analytics-title {
            color: #00b4ff;
            font-size: 1.1rem;
            font-weight: 600;
            margin-bottom: 1rem;
        }

        .list-group-item.bg-transparent {
            background: transparent !important;
            border-color: rgba(255, 255, 255, 0.04) !important;
            color: #e9eef8 !important;
            /* lighter for better legibility */
            font-size: 0.95rem;
            padding: 0.65rem 0.75rem;
        }

        /* Muted text inside the side panel should still be readable */
        .side-panel .text-muted {
            color: #bfc9d9 !important;
            opacity: 1 !important;
        }

        .side-panel .text-truncate.small {
            color: #d6dee9;
        }

        /* Scroll container for the component list inside the side panel */
        .side-panel .build-scroll {
            max-height: calc(100vh - 380px);
            /* allow room for header, controls and budget box */
            overflow-y: auto;
            padding-right: 8px;
            /* space for scrollbar */
        }

        .side-panel .build-scroll::-webkit-scrollbar {
            width: 8px;
        }

        .side-panel .build-scroll::-webkit-scrollbar-thumb {
            background: rgba(255, 255, 255, 0.06);
            border-radius: 6px;
        }

        /* Step Progress */
        .step-progress {
            background: #2e3448;
            border-radius: 12px;
            padding: 1.5rem;
            margin-bottom: 1.5rem;
        }

        /* Performance filter specific styling (blue font) */
        .perf-filter label {
            color: #007bff !important;
            font-weight: 600;
        }

        .perf-filter select[name="perf"] {
            color: #007bff !important;
            border-color: rgba(0, 123, 255, 0.12) !important;
        }

        .step-indicator {
            display: flex;
            justify-content: space-between;
            margin-bottom: 1.5rem;
        }

        .step {
            text-align: center;
            flex: 1;
            position: relative;
        }

        .step-number {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background: #495057;
            color: #f8f9fa;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 0.5rem;
            font-weight: bold;
            border: 3px solid #495057;
            transition: all 0.3s ease;
        }

        .step.active .step-number {
            background: #007bff;
            border-color: #00b4ff;
            box-shadow: 0 0 10px rgba(0, 180, 255, 0.5);
        }

        .step.completed .step-number {
            background: #28a745;
            border-color: #34ce57;
        }

        .step-label {
            font-size: 0.85rem;
            color: #adb5bd;
        }

        .step.active .step-label {
            color: #00b4ff;
            font-weight: 600;
        }

        /* Form Elements */
        .form-select,
        .form-control {
            background: #1a1d23;
            border: 1px solid #495057;
            color: #f8f9fa;
            border-radius: 8px;
        }

        .form-select:focus,
        .form-control:focus {
            background: #1a1d23;
            border-color: #00b4ff;
            color: #f8f9fa;
            box-shadow: 0 0 0 0.2rem rgba(0, 180, 255, 0.25);
        }

        /* Buttons */
        .btn-primary {
            background: linear-gradient(135deg, #007bff, #0056b3);
            border: none;
            padding: 10px 20px;
            border-radius: 8px;
            font-weight: 600;
            transition: all 0.3s ease;
        }

        .btn-primary:hover {
            background: linear-gradient(135deg, #0056b3, #004085);
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(0, 123, 255, 0.3);
        }

        .btn-outline-danger:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(220, 53, 69, 0.3);
        }

        /* Responsive */
        @media (max-width: 768px) {
            .sidebar {
                width: 100%;
                height: auto;
                position: relative;
                margin-bottom: 1rem;
            }

            .main-content {
                margin-left: 0;
            }
        }

        /* Component Info Modal - light background for readability */
        #componentInfoModal .modal-content {
            background: #ffffff;
            color: #212529;
            border-radius: .5rem;
        }

        #componentInfoModal .modal-body .text-muted {
            color: #6c757d !important;
        }

        #componentInfoModal .modal-footer .btn-secondary {
            background: #f1f3f5;
            color: #212529;
            border: 1px solid rgba(0, 0, 0, 0.05);
        }

        /* Component Browser Modal - ensure readable font & card backgrounds */
        #componentBrowserModal .modal-content {
            background: #ffffff;
            color: #212529;
            border-radius: .5rem;
        }

        #componentBrowserModal .card {
            background: #f8f9fb;
            color: #212529;
            border: 1px solid #e9ecef;
        }

        #componentBrowserModal .card .text-muted {
            color: #495057 !important;
        }

        #componentBrowserModal .modal-header .text-muted {
            color: #6c757d !important;
        }
    </style>
</head>

<body>
    <!-- Sidebar -->
    <div class="sidebar">
        <div class="mb-4 text-center">
            <img src="images/cpu.png" alt="Logo"
                style="width:48px; height:48px; object-fit: contain; filter: brightness(0) invert(1);">
            <div class="fw-bold text-primary mt-2" style="font-size: 1.2rem;">PC BUILDER </div>
        </div>
        <nav class="nav flex-column">
            <a class="nav-link" href="browse_components.php">
                <i class="fas fa-home"></i> Homepage
            </a>

            <!-- Build PC with collapsible submenu -->
            <a class="nav-link d-flex justify-content-between align-items-center" data-bs-toggle="collapse"
                href="#buildSubmenu" role="button" aria-expanded="true" aria-controls="buildSubmenu">
                <span><i class="fas fa-tools"></i> Build PC</span>
                <i class="fas fa-chevron-down small"></i>
            </a>
            <div class="collapse show" id="buildSubmenu">
                <nav class="nav flex-column ms-3">
                    <a class="nav-link active" href="build_pc.php">
                        <i class="fas fa-wrench"></i> Start Build
                    </a>
                    <a class="nav-link" href="my_builds.php">
                        <i class="fas fa-save"></i> My Builds
                    </a>
                </nav>
            </div>

            <a class="nav-link" href="user_settings.php">
                <i class="fas fa-cog"></i> Settings
            </a>

        </nav>
    </div>

    <!-- Main Content -->
    <div class="main-content">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h1><i class="fas fa-tools me-2"></i>Build Your PC</h1>
            <div>
                <a href="build_pc.php?clear_build=true" class="btn btn-outline-danger me-2"
                    onclick="return confirm('Are you sure you want to clear your build?')">
                    <i class="fas fa-trash"></i> Clear Build
                </a>
                <a href="browse_components.php" class="btn btn-primary">
                    <i class="fas fa-shopping-cart"></i> Browse Components
                </a>
            </div>
        </div>

        <?php if (isset($_SESSION['message'])): ?>
            <div class="alert alert-success alert-dismissible fade show" role="alert">
                <?php echo $_SESSION['message']; ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
            <?php unset($_SESSION['message']); ?>
        <?php endif; ?>

        <div class="row">
            <div class="col-lg-8">
                <!-- Step Progress -->
                <div class="step-progress">
                    <?php
                    $step = isset($_GET['step']) ? intval($_GET['step']) : 1;
                    if ($step < 1)
                        $step = 1;
                    if ($step > 7)
                        $step = 7;

                    $steps = [
                        1 => ['label' => 'CPU', 'icon' => 'microchip'],
                        2 => ['label' => 'Motherboard', 'icon' => 'microchip'],
                        3 => ['label' => 'RAM', 'icon' => 'memory'],
                        4 => ['label' => 'GPU', 'icon' => 'gamepad'],
                        5 => ['label' => 'Storage', 'icon' => 'hdd'],
                        6 => ['label' => 'Power Supply', 'icon' => 'bolt'],
                        7 => ['label' => 'Case', 'icon' => 'desktop']
                    ];
                    ?>

                    <div class="step-indicator">
                        <?php foreach ($steps as $i => $stepInfo): ?>
                            <div
                                class="step <?php echo $i == $step ? 'active' : ''; ?> <?php echo $i < $step ? 'completed' : ''; ?>">
                                <div class="step-number">
                                    <?php if ($i < $step): ?>
                                        <i class="fas fa-check"></i>
                                    <?php else: ?>
                                        <?php echo $i; ?>
                                    <?php endif; ?>
                                </div>
                                <div class="step-label">
                                    <i class="fas fa-<?php echo $stepInfo['icon']; ?> me-1"></i>
                                    <?php echo $stepInfo['label']; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>

                    <div class="progress" style="height: 6px; background: #495057;">
                        <div class="progress-bar bg-primary" role="progressbar"
                            style="width: <?php echo (($step - 1) / 6) * 100; ?>%;"
                            aria-valuenow="<?php echo $step - 1; ?>" aria-valuemin="0" aria-valuemax="6">
                        </div>
                    </div>
                </div>

                <?php
                // Performance filter (all/high/mid/low) from query param
                $perf = isset($_GET['perf']) ? $_GET['perf'] : 'all';

                // Helper: return an image URL for a component key or DB row
                function component_image_url($key, $dbRow = null)
                {
                    // DB-provided row preferred
                    if ($dbRow && !empty($dbRow['image'])) {
                        return htmlspecialchars($dbRow['image']);
                    }
                    // Common location for uploaded component images
                    $uploadsPath = 'uploads/components/';
                    if (strpos($key, 'db') === 0) {
                        // no row image; fall back to uploads/<id>.jpg
                        $id = substr($key, 2);
                        return $uploadsPath . $id . '.jpg';
                    }
                    // Built-in catalog images (optional). e.g., images/gpu1.png
                    return 'images/' . $key . '.png';
                }

                function perf_allowed($entry, $perf)
                {
                    $score = isset($entry['score']) ? intval($entry['score']) : 50;
                    if ($perf === 'all')
                        return true;
                    if ($perf === 'high')
                        return $score >= 80;
                    if ($perf === 'mid')
                        return $score >= 50 && $score < 80;
                    if ($perf === 'low')
                        return $score < 50;
                    return true;
                }

                function compatible_with_session($entry, $type, $component_catalog)
                {
                    // CPU <-> Motherboard socket check
                    if ($type === 'motherboard' && !empty($_SESSION['pc_build']['cpu'])) {
                        $cpuKey = $_SESSION['pc_build']['cpu'];
                        if (isset($component_catalog[$cpuKey]['socket']) && isset($entry['socket']) && $component_catalog[$cpuKey]['socket'] !== $entry['socket']) {
                            return false;
                        }
                    }
                    if ($type === 'cpu' && !empty($_SESSION['pc_build']['motherboard'])) {
                        $mbKey = $_SESSION['pc_build']['motherboard'];
                        if (isset($component_catalog[$mbKey]['socket']) && isset($entry['socket']) && $component_catalog[$mbKey]['socket'] !== $entry['socket']) {
                            return false;
                        }
                    }

                    // RAM <-> Motherboard ram_type check
                    if ($type === 'ram' && !empty($_SESSION['pc_build']['motherboard'])) {
                        $mbKey = $_SESSION['pc_build']['motherboard'];
                        if (isset($component_catalog[$mbKey]['ram_type']) && isset($entry['type']) && $component_catalog[$mbKey]['ram_type'] !== $entry['type']) {
                            return false;
                        }
                    }
                    if ($type === 'motherboard' && !empty($_SESSION['pc_build']['ram'])) {
                        $ramKey = $_SESSION['pc_build']['ram'];
                        if (isset($component_catalog[$ramKey]['type']) && isset($entry['ram_type']) && $component_catalog[$ramKey]['type'] !== $entry['ram_type']) {
                            return false;
                        }
                    }

                    return true;
                }
                ?>

                <!-- Wizard Content -->
                <div class="component-card">
                    <!-- Performance Filter (moved inside the steps card) -->
                    <div class="mb-3 perf-filter">
                        <form method="get" class="d-flex align-items-center">
                            <input type="hidden" name="step" value="<?php echo $step; ?>">
                            <label for="perfSelect" class="me-2 mb-0">Performance Filter:</label>
                            <select id="perfSelect" name="perf" class="form-select form-select-sm w-auto"
                                onchange="this.form.submit()">
                                <option value="all" <?php echo ($perf === 'all') ? 'selected' : ''; ?>>All Performance
                                </option>
                                <option value="high" <?php echo ($perf === 'high') ? 'selected' : ''; ?>>High Performance
                                </option>
                                <option value="mid" <?php echo ($perf === 'mid') ? 'selected' : ''; ?>>Midrange
                                    Performance</option>
                                <option value="low" <?php echo ($perf === 'low') ? 'selected' : ''; ?>>Low / Budget
                                </option>
                            </select>
                        </form>
                    </div>
                    <?php if ($step === 1): // CPU ?>
                        <h4 class="mb-4"><i class="fas fa-microchip text-primary me-2"></i>Step 1: Select CPU</h4>
                        <form method="post">
                            <input type="hidden" name="perf" value="<?php echo htmlspecialchars($perf); ?>">
                            <input type="hidden" name="component_type" value="cpu">
                            <input type="hidden" name="next_step" value="2">
                            <div class="mb-4">
                                <label class="form-label fs-5">Choose Your Processor:</label>
                                <div class="d-flex align-items-center mb-2">
                                    <img id="cpuPreview" src="" alt="CPU Preview" class="img-thumbnail me-3"
                                        style="max-height:120px; display:none; width:auto;">
                                    <select id="cpuSelect" class="form-select form-select-lg component-image-select"
                                        name="component_id" data-preview="cpuPreview" data-type="cpu" required>
                                        <option value="">Select a CPU...</option>
                                        <?php
                                        // Marketplace CPUs (uploaded by store owners)
                                        if (!empty($db_components['cpu'])) {
                                            foreach ($db_components['cpu'] as $comp) {
                                                $val = 'db' . $comp['id'];
                                                $entry = isset($component_catalog[$val]) ? $component_catalog[$val] : null;
                                                if ($entry && !perf_allowed($entry, $perf))
                                                    continue;
                                                if ($entry && !compatible_with_session($entry, 'cpu', $component_catalog))
                                                    continue;
                                                $img = component_image_url($val, $comp);
                                                $img_esc = htmlspecialchars($img, ENT_QUOTES);
                                                $selected = (isset($_SESSION['pc_build']['cpu']) && $_SESSION['pc_build']['cpu'] === $val) ? 'selected' : '';
                                                echo "<option value=\"{$val}\" data-img=\"{$img_esc}\" {$selected}>" . htmlspecialchars($comp['name']) . "</option>\n";
                                            }
                                        }

                                        ?>
                                    </select>
                                    <button type="button" class="btn btn-outline-secondary btn-sm ms-2 browse-components"
                                        data-target-id="cpuSelect" data-type="cpu">
                                        Browse
                                    </button>
                                </div>
                            </div>
                            <div class="d-flex justify-content-between">
                                <a class="btn btn-outline-secondary"
                                    href="build_pc.php?step=1&perf=<?php echo urlencode($perf); ?>">
                                    <i class="fas fa-redo me-2"></i>Refresh
                                </a>
                                <button type="submit" class="btn btn-primary">
                                    Save & Continue <i class="fas fa-arrow-right ms-2"></i>
                                </button>
                            </div>
                        </form>

                    <?php elseif ($step === 2): // Motherboard ?>
                        <h4 class="mb-4"><i class="fas fa-microchip text-warning me-2"></i>Step 2: Select Motherboard</h4>
                        <form method="post">
                            <input type="hidden" name="perf" value="<?php echo htmlspecialchars($perf); ?>">
                            <input type="hidden" name="component_type" value="motherboard">
                            <input type="hidden" name="next_step" value="3">
                            <div class="mb-4">
                                <label class="form-label fs-5">Choose Your Motherboard:</label>
                                <div class="d-flex align-items-center mb-2">
                                    <img id="motherboardPreview" src="" alt="Motherboard Preview" class="img-thumbnail me-3"
                                        style="max-height:120px; display:none; width:auto;">
                                    <select id="motherboardSelect" class="form-select form-select-lg component-image-select"
                                        name="component_id" data-preview="motherboardPreview" data-type="motherboard"
                                        required>
                                        <option value="">Select a Motherboard...</option>
                                        <?php
                                        $mb_options_count = 0;
                                        if (!empty($db_components['motherboard'])) {
                                            foreach ($db_components['motherboard'] as $comp) {
                                                $val = 'db' . $comp['id'];
                                                $entry = isset($component_catalog[$val]) ? $component_catalog[$val] : null;
                                                if ($entry && !perf_allowed($entry, $perf))
                                                    continue;
                                                if ($entry && !compatible_with_session($entry, 'motherboard', $component_catalog))
                                                    continue;
                                                $img = component_image_url($val, $comp);
                                                $img_esc = htmlspecialchars($img, ENT_QUOTES);
                                                $selected = (isset($_SESSION['pc_build']['motherboard']) && $_SESSION['pc_build']['motherboard'] === $val) ? 'selected' : '';
                                                echo "<option value=\"{$val}\" data-img=\"{$img_esc}\" {$selected}>" . htmlspecialchars($comp['name']) . "</option>\n";
                                                $mb_options_count++;
                                            }
                                        }


                                        if ($mb_options_count === 0) {
                                            // Show a helpful disabled option explaining why the list is empty
                                            echo '<option disabled>No compatible motherboards found for the current filter/selection.</option>' . "\n";
                                            echo '<option disabled>Try: set Performance -> All, or change/remove selected CPU.</option>' . "\n";
                                        }
                                        ?>
                                    </select>
                                    <button type="button" class="btn btn-outline-secondary btn-sm ms-2 browse-components"
                                        data-target-id="motherboardSelect" data-type="motherboard">
                                        Browse
                                    </button>
                                </div>
                            </div>
                            <div class="d-flex justify-content-between">
                                <a class="btn btn-secondary"
                                    href="build_pc.php?step=1&perf=<?php echo urlencode($perf); ?>">
                                    <i class="fas fa-arrow-left me-2"></i>Previous
                                </a>
                                <button type="submit" class="btn btn-warning text-white">
                                    Save & Continue <i class="fas fa-arrow-right ms-2"></i>
                                </button>
                            </div>
                        </form>

                    <?php elseif ($step === 3): // RAM ?>
                        <h4 class="mb-4"><i class="fas fa-memory text-info me-2"></i>Step 3: Select RAM</h4>
                        <form method="post">
                            <input type="hidden" name="perf" value="<?php echo htmlspecialchars($perf); ?>">
                            <input type="hidden" name="component_type" value="ram">
                            <input type="hidden" name="next_step" value="4">
                            <div class="mb-4">
                                <label class="form-label fs-5">Choose Your Memory:</label>
                                <div class="d-flex align-items-center mb-2">
                                    <img id="ramPreview" src="" alt="RAM Preview" class="img-thumbnail me-3"
                                        style="max-height:120px; display:none; width:auto;">
                                    <select id="ramSelect" class="form-select form-select-lg component-image-select"
                                        name="component_id" data-preview="ramPreview" data-type="ram" required>
                                        <option value="">Select RAM...</option>
                                        <?php
                                        if (!empty($db_components['ram'])) {
                                            foreach ($db_components['ram'] as $comp) {
                                                $val = 'db' . $comp['id'];
                                                $entry = isset($component_catalog[$val]) ? $component_catalog[$val] : null;
                                                if ($entry && !perf_allowed($entry, $perf))
                                                    continue;
                                                if ($entry && !compatible_with_session($entry, 'ram', $component_catalog))
                                                    continue;
                                                $img = component_image_url($val, $comp);
                                                $img_esc = htmlspecialchars($img, ENT_QUOTES);
                                                $selected = (isset($_SESSION['pc_build']['ram']) && $_SESSION['pc_build']['ram'] === $val) ? 'selected' : '';
                                                echo "<option value=\"{$val}\" data-img=\"{$img_esc}\" {$selected}>" . htmlspecialchars($comp['name']) . "</option>\n";
                                            }
                                        }

                                        ?>
                                    </select>
                                    <button type="button" class="btn btn-outline-secondary btn-sm ms-2 browse-components"
                                        data-target-id="ramSelect" data-type="ram">
                                        Browse
                                    </button>
                                </div>
                            </div>
                            <div class="d-flex justify-content-between">
                                <a class="btn btn-secondary"
                                    href="build_pc.php?step=2&perf=<?php echo urlencode($perf); ?>">
                                    <i class="fas fa-arrow-left me-2"></i>Previous
                                </a>
                                <button type="submit" class="btn btn-info text-white">
                                    Save & Continue <i class="fas fa-arrow-right ms-2"></i>
                                </button>
                            </div>
                        </form>

                    <?php elseif ($step === 4): // GPU ?>
                        <h4 class="mb-4"><i class="fas fa-gamepad text-success me-2"></i>Step 4: Select GPU</h4>
                        <form method="post">
                            <input type="hidden" name="perf" value="<?php echo htmlspecialchars($perf); ?>">
                            <input type="hidden" name="component_type" value="gpu">
                            <input type="hidden" name="next_step" value="5">
                            <div class="mb-4">
                                <label class="form-label fs-5">Choose Your Graphics Card:</label>
                                <div class="d-flex align-items-center mb-2">
                                    <img id="gpuPreview" src="" alt="GPU Preview" class="img-thumbnail me-3"
                                        style="max-height:120px; display:none; width:auto;">
                                    <select id="gpuSelect" class="form-select form-select-lg component-image-select"
                                        name="component_id" data-preview="gpuPreview" data-type="gpu" required>
                                        <option value="">Select a GPU...</option>
                                        <?php
                                        if (!empty($db_components['gpu'])) {
                                            foreach ($db_components['gpu'] as $comp) {
                                                $val = 'db' . $comp['id'];
                                                $entry = isset($component_catalog[$val]) ? $component_catalog[$val] : null;
                                                if ($entry && !perf_allowed($entry, $perf))
                                                    continue;
                                                if ($entry && !compatible_with_session($entry, 'gpu', $component_catalog))
                                                    continue;
                                                $img = component_image_url($val, $comp);
                                                $img_esc = htmlspecialchars($img, ENT_QUOTES);
                                                $selected = (isset($_SESSION['pc_build']['gpu']) && $_SESSION['pc_build']['gpu'] === $val) ? 'selected' : '';
                                                echo "<option value=\"{$val}\" data-img=\"{$img_esc}\" {$selected}>" . htmlspecialchars($comp['name']) . "</option>\n";
                                            }
                                        }

                                        ?>
                                    </select>
                                    <button type="button" class="btn btn-outline-secondary btn-sm ms-2 browse-components"
                                        data-target-id="gpuSelect" data-type="gpu">
                                        Browse
                                    </button>
                                </div>
                            </div>
                            <div class="d-flex justify-content-between">
                                <a class="btn btn-secondary"
                                    href="build_pc.php?step=3&perf=<?php echo urlencode($perf); ?>">
                                    <i class="fas fa-arrow-left me-2"></i>Previous
                                </a>
                                <button type="submit" class="btn btn-success">
                                    Save & Continue <i class="fas fa-arrow-right ms-2"></i>
                                </button>
                            </div>
                        </form>

                    <?php elseif ($step === 5): // Storage ?>
                        <h4 class="mb-4"><i class="fas fa-hdd text-secondary me-2"></i>Step 5: Select Storage</h4>
                        <form method="post">
                            <input type="hidden" name="perf" value="<?php echo htmlspecialchars($perf); ?>">
                            <input type="hidden" name="component_type" value="storage">
                            <input type="hidden" name="next_step" value="6">
                            <div class="mb-4">
                                <label class="form-label fs-5">Choose Your Storage:</label>
                                <div class="d-flex align-items-center mb-2">
                                    <img id="storagePreview" src="" alt="Storage Preview" class="img-thumbnail me-3"
                                        style="max-height:120px; display:none; width:auto;">
                                    <select id="storageSelect" class="form-select form-select-lg component-image-select"
                                        name="component_id" data-preview="storagePreview" data-type="storage" required>
                                        <option value="">Select Storage...</option>
                                        <?php
                                        if (!empty($db_components['storage'])) {
                                            foreach ($db_components['storage'] as $comp) {
                                                $val = 'db' . $comp['id'];
                                                $entry = isset($component_catalog[$val]) ? $component_catalog[$val] : null;
                                                if ($entry && !perf_allowed($entry, $perf))
                                                    continue;
                                                if ($entry && !compatible_with_session($entry, 'storage', $component_catalog))
                                                    continue;
                                                $img = component_image_url($val, $comp);
                                                $img_esc = htmlspecialchars($img, ENT_QUOTES);
                                                $selected = (isset($_SESSION['pc_build']['storage']) && $_SESSION['pc_build']['storage'] === $val) ? 'selected' : '';
                                                echo "<option value=\"{$val}\" data-img=\"{$img_esc}\" {$selected}>" . htmlspecialchars($comp['name']) . "</option>\n";
                                            }
                                        }

                                        ?>
                                    </select>
                                    <button type="button" class="btn btn-outline-secondary btn-sm ms-2 browse-components"
                                        data-target-id="storageSelect" data-type="storage">
                                        Browse
                                    </button>
                                </div>
                            </div>
                            <div class="d-flex justify-content-between">
                                <a class="btn btn-secondary"
                                    href="build_pc.php?step=4&perf=<?php echo urlencode($perf); ?>">
                                    <i class="fas fa-arrow-left me-2"></i>Previous
                                </a>
                                <button type="submit" class="btn btn-secondary">
                                    Save & Continue <i class="fas fa-arrow-right ms-2"></i>
                                </button>
                            </div>
                        </form>

                    <?php elseif ($step === 6): // PSU ?>
                        <h4 class="mb-4"><i class="fas fa-bolt text-warning me-2"></i>Step 6: Select Power Supply</h4>
                        <form method="post">
                            <input type="hidden" name="perf" value="<?php echo htmlspecialchars($perf); ?>">
                            <input type="hidden" name="component_type" value="psu">
                            <input type="hidden" name="next_step" value="7">
                            <div class="mb-4">
                                <label class="form-label fs-5">Choose Your Power Supply:</label>
                                <div class="d-flex align-items-center mb-2">
                                    <img id="psuPreview" src="" alt="PSU Preview" class="img-thumbnail me-3"
                                        style="max-height:120px; display:none; width:auto;">
                                    <select id="psuSelect" class="form-select form-select-lg component-image-select"
                                        name="component_id" data-preview="psuPreview" data-type="psu" required>
                                        <option value="">Select a PSU...</option>
                                        <?php
                                        if (!empty($db_components['psu'])) {
                                            foreach ($db_components['psu'] as $comp) {
                                                $val = 'db' . $comp['id'];
                                                $entry = isset($component_catalog[$val]) ? $component_catalog[$val] : null;
                                                if ($entry && !perf_allowed($entry, $perf))
                                                    continue;
                                                if ($entry && !compatible_with_session($entry, 'psu', $component_catalog))
                                                    continue;
                                                $img = component_image_url($val, $comp);
                                                $img_esc = htmlspecialchars($img, ENT_QUOTES);
                                                $selected = (isset($_SESSION['pc_build']['psu']) && $_SESSION['pc_build']['psu'] === $val) ? 'selected' : '';
                                                echo "<option value=\"{$val}\" data-img=\"{$img_esc}\" {$selected}>" . htmlspecialchars($comp['name']) . "</option>\n";
                                            }
                                        }

                                        ?>
                                    </select>
                                    <button type="button" class="btn btn-outline-secondary btn-sm ms-2 browse-components"
                                        data-target-id="psuSelect" data-type="psu">
                                        Browse
                                    </button>
                                </div>
                            </div>
                            <div class="d-flex justify-content-between">
                                <a class="btn btn-secondary"
                                    href="build_pc.php?step=5&perf=<?php echo urlencode($perf); ?>">
                                    <i class="fas fa-arrow-left me-2"></i>Previous
                                </a>
                                <button type="submit" class="btn btn-warning text-white">
                                    Save & Continue <i class="fas fa-arrow-right ms-2"></i>
                                </button>
                            </div>
                        </form>

                    <?php else: // Step 7 - Case & Summary ?>
                        <h4 class="mb-4"><i class="fas fa-desktop text-info me-2"></i>Step 7: Select Case & Summary</h4>

                        <!-- Case Selection -->
                        <form method="post" class="mb-4">
                            <input type="hidden" name="perf" value="<?php echo htmlspecialchars($perf); ?>">
                            <input type="hidden" name="component_type" value="case">
                            <input type="hidden" name="next_step" value="7">
                            <div class="mb-4">
                                <label for="caseSelect" class="form-label fs-5">Choose Your Case:</label>
                                <div class="d-flex align-items-center mb-2">
                                    <img id="casePreview" src="" alt="Case Preview" class="img-thumbnail me-3"
                                        style="max-height:120px; display:none; width:auto;">
                                    <select id="caseSelect" class="form-select form-select-lg component-image-select"
                                        name="component_id" data-preview="casePreview" data-type="case" required>
                                        <option value="">Select a Case...</option>
                                        <?php
                                        if (!empty($db_components['case'])) {
                                            foreach ($db_components['case'] as $comp) {
                                                $val = 'db' . $comp['id'];
                                                $entry = isset($component_catalog[$val]) ? $component_catalog[$val] : null;
                                                if ($entry && !perf_allowed($entry, $perf))
                                                    continue;
                                                if ($entry && !compatible_with_session($entry, 'case', $component_catalog))
                                                    continue;
                                                $img = component_image_url($val, $comp);
                                                $img_esc = htmlspecialchars($img, ENT_QUOTES);
                                                $selected = (isset($_SESSION['pc_build']['case']) && $_SESSION['pc_build']['case'] === $val) ? 'selected' : '';
                                                echo "<option value=\"{$val}\" data-img=\"{$img_esc}\" {$selected}>" . htmlspecialchars($comp['name']) . "</option>\n";
                                            }
                                        }

                                        ?>
                                    </select>
                                    <button type="button" class="btn btn-outline-secondary btn-sm ms-2 browse-components"
                                        data-target-id="caseSelect" data-type="case" data-bs-toggle="modal"
                                        data-bs-target="#browseCaseModal">
                                        Browse
                                    </button data-bs-toggle="modal" data-bs-target="#browseCaseModal">
                                </div>
                            </div>
                            <div class="d-flex justify-content-between mb-4">
                                <a class="btn btn-secondary"
                                    href="build_pc.php?step=6&perf=<?php echo urlencode($perf); ?>">
                                    <i class="fas fa-arrow-left me-2"></i>Previous
                                </a>
                                <button type="submit" class="btn btn-info">
                                    Save Case <i class="fas fa-check ms-2"></i>
                                </button>
                            </div>
                        </form>

                        <hr class="my-4" style="border-color: #495057;">

                        <?php if (!empty($_SESSION['pc_build']['case'])): ?>
                            <!-- Build Summary & Analytics -->
                            <div class="row">
                                <div class="col-md-6">
                                    <div class="analytics-card">
                                        <div class="analytics-title"><i class="fas fa-check-circle me-2"></i>Compatibility Check
                                        </div>
                                        <?php
                                        function check_compatibility($build, $catalog)
                                        {
                                            $issues = [];
                                            if (!empty($build['cpu']) && !empty($build['motherboard'])) {
                                                $cpu = $catalog[$build['cpu']];
                                                $mb = $catalog[$build['motherboard']];
                                                if (isset($cpu['socket']) && isset($mb['socket']) && $cpu['socket'] !== $mb['socket']) {
                                                    $issues[] = "CPU socket mismatch";
                                                }
                                            }
                                            if (!empty($build['ram']) && !empty($build['motherboard'])) {
                                                $ram = $catalog[$build['ram']];
                                                $mb = $catalog[$build['motherboard']];
                                                if (isset($ram['type']) && isset($mb['ram_type']) && $ram['type'] !== $mb['ram_type']) {
                                                    $issues[] = "RAM type incompatible";
                                                }
                                            }
                                            return $issues;
                                        }

                                        function estimate_performance($build, $catalog)
                                        {
                                            $score = 0;
                                            $count = 0;
                                            foreach (array('cpu', 'gpu', 'ram', 'storage') as $k) {
                                                if (!empty($build[$k]) && isset($catalog[$build[$k]]['score'])) {
                                                    $score += intval($catalog[$build[$k]]['score']);
                                                    $count++;
                                                }
                                            }
                                            if ($count === 0)
                                                return ['score' => 0, 'label' => 'No components selected'];
                                            $avg = round($score / $count);
                                            $label = 'Balanced';
                                            if ($avg >= 90)
                                                $label = 'High-end / Enthusiast';
                                            else if ($avg >= 75)
                                                $label = 'High Performance';
                                            else if ($avg >= 50)
                                                $label = 'Mid-range';
                                            else
                                                $label = 'Entry-level';
                                            return ['score' => $avg, 'label' => $label];
                                        }

                                        $compat = check_compatibility($_SESSION['pc_build'], $component_catalog);
                                        $perf = estimate_performance($_SESSION['pc_build'], $component_catalog);

                                        if (empty($compat)) {
                                            echo '<span class="compatibility-badge compatible">Fully Compatible</span>';
                                        } else {
                                            echo '<span class="compatibility-badge incompatible">Compatibility Issues</span>';
                                            echo '<ul class="mt-2 text-danger">';
                                            foreach ($compat as $c)
                                                echo "<li>" . htmlspecialchars($c) . "</li>";
                                            echo '</ul>';
                                        }
                                        ?>
                                    </div>
                                </div>

                                <div class="col-md-6">
                                    <div class="analytics-card">
                                        <div class="analytics-title"><i class="fas fa-chart-bar me-2"></i>Performance Estimation
                                        </div>
                                        <strong>Estimated Performance:</strong>
                                        <div class="performance-meter mt-2">
                                            <div class="performance-fill" style="width: <?php echo $perf['score']; ?>%"></div>
                                        </div>
                                        <div class="mt-2">
                                            <strong>Score:</strong> <?php echo $perf['score']; ?> / 100<br>
                                            <strong>Profile:</strong> <span
                                                class="badge bg-success"><?php echo $perf['label']; ?></span>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- Save & Export Buttons -->
                            <div class="d-flex gap-2 mt-4">
                                <form method="post" class="me-2">
                                    <input type="hidden" name="action" value="save_build">
                                    <input type="hidden" name="estimated_score" value="<?php echo $perf['score']; ?>">
                                    <button type="submit" class="btn btn-success">
                                        <i class="fas fa-save me-2"></i>Save to Profile
                                    </button>
                                </form>

                                <button id="exportPdf" class="btn btn-outline-primary">
                                    <i class="fas fa-file-pdf me-2"></i>Export as PDF
                                </button>
                            </div>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Right Sidebar - Current Build -->
            <div class="col-lg-4">
                <div class="side-panel sticky-top" style="top: 20px;">
                    <div class="analytics-card">
                        <div class="analytics-title"><i class="fas fa-desktop me-2"></i>Current Build</div>
                        <?php
                        $total_cost = 0.0;
                        ?>
                        <div class="build-scroll">
                            <ul class="list-group mb-3">
                                <?php
                                foreach (array('cpu', 'motherboard', 'ram', 'gpu', 'storage', 'psu', 'case') as $k) {
                                    $val = !empty($_SESSION['pc_build'][$k]) ? $_SESSION['pc_build'][$k] : null;
                                    if ($val && isset($component_catalog[$val])) {
                                        $entry = $component_catalog[$val];
                                        $name = htmlspecialchars($entry['name']);
                                        $price = isset($entry['price']) ? floatval($entry['price']) : 0.0;
                                        $descr = isset($entry['description']) ? htmlspecialchars($entry['description']) : '';

                                        // Normalize store/owner info from various possible keys
                                        $store_name = '';
                                        if (!empty($entry['store_name'])) {
                                            $store_name = htmlspecialchars($entry['store_name']);
                                        } elseif (!empty($entry['owner_name'])) {
                                            $store_name = htmlspecialchars($entry['owner_name']);
                                        }

                                        $store_location = '';
                                        if (!empty($entry['store_location'])) {
                                            $store_location = htmlspecialchars($entry['store_location']);
                                        } elseif (!empty($entry['owner_address'])) {
                                            $store_location = htmlspecialchars($entry['owner_address']);
                                        }

                                        $store_contact = '';
                                        if (!empty($entry['contact_info'])) {
                                            $store_contact = htmlspecialchars($entry['contact_info']);
                                        } elseif (!empty($entry['owner_phone'])) {
                                            $store_contact = htmlspecialchars($entry['owner_phone']);
                                        }

                                        $store_email = '';
                                        if (!empty($entry['store_email'])) {
                                            $store_email = htmlspecialchars($entry['store_email']);
                                        } elseif (!empty($entry['owner_email'])) {
                                            $store_email = htmlspecialchars($entry['owner_email']);
                                        }

                                        if ($price)
                                            $total_cost += $price;

                                        $escapedName = htmlspecialchars($name, ENT_QUOTES);
                                        $escapedKey = htmlspecialchars($val, ENT_QUOTES);
                                        echo "<li class=\"list-group-item bg-transparent\">";
                                        echo "<div><strong>" . ucfirst($k) . ":</strong> <a href=\"#\" class=\"float-end component-link text-decoration-none\" data-key=\"" . $escapedKey . "\">" . $escapedName . "</a></div>";
                                        echo "<div class=\"text-muted small mt-1\">";
                                        if ($price)
                                            echo "Price: <strong>" . number_format($price, 2) . "</strong> &nbsp;";
                                        if ($store_name)
                                            echo "<br>Store: <strong>" . $store_name . "</strong> ";
                                        if ($store_location)
                                            echo "<br>Location: <strong>" . $store_location . "</strong> ";
                                        if ($store_contact)
                                            echo "<br>Contact: <strong>" . $store_contact . "</strong> ";
                                        if ($store_email)
                                            echo "<br>Email: <a href=\"mailto:" . $store_email . "\">" . $store_email . "</a> ";
                                        echo "</div>";
                                        if ($descr)
                                            echo "<div class=\"text-truncate small mt-1 text-light\">" . $descr . "</div>";
                                        echo "</li>";
                                    } else {
                                        echo "<li class=\"list-group-item bg-transparent\"><strong>" . ucfirst($k) . ":</strong><br><span class=\"text-muted\">Not selected</span></li>";
                                    }
                                }
                                ?>
                            </ul>
                        </div>

                        <div class="mb-3">
                            <div><strong>Total Cost:</strong> <span class="float-end">PHP
                                    <?php echo number_format($total_cost, 2); ?></span></div>
                            <?php $budget = isset($_SESSION['budget']) ? floatval($_SESSION['budget']) : 0; ?>
                            <div><strong>Budget:</strong> <span class="float-end">PHP
                                    <?php echo number_format($budget, 2); ?></span></div>
                            <div class="mt-2">
                                <?php if ($budget > 0): ?>
                                    <?php if ($total_cost > $budget): ?>
                                        <div class="text-danger small">Over budget by PHP
                                            <?php echo number_format($total_cost - $budget, 2); ?>
                                        </div>
                                    <?php else: ?>
                                        <div class="text-success small">Under budget by PHP
                                            <?php echo number_format($budget - $total_cost, 2); ?>
                                        </div>
                                    <?php endif; ?>
                                <?php endif; ?>
                            </div>
                        </div>

                        <form method="post" class="d-flex gap-2">
                            <input type="hidden" name="budget_action" value="set_budget">
                            <input type="hidden" name="redir_step" value="<?php echo $step; ?>">
                            <input type="text" name="budget_amount" class="form-control form-control-sm"
                                placeholder="Set total budget"
                                value="<?php echo ($budget > 0) ? number_format($budget, 2) : ''; ?>">
                            <button class="btn btn-sm btn-primary" type="submit">Set</button>
                        </form>
                    </div>

                    <?php if (isset($_GET['saved']) && $_GET['saved'] == 1 && isset($_GET['build_id'])): ?>
                        <div class="analytics-card">
                            <div class="analytics-title"><i class="fas fa-comment me-2"></i>Build Feedback</div>
                            <form method="post">
                                <input type="hidden" name="feedback_action" value="submit_feedback">
                                <input type="hidden" name="build_id" value="<?php echo intval($_GET['build_id']); ?>">
                                <div class="mb-2">
                                    <label class="form-label">Rating</label>
                                    <select name="rating" class="form-select">
                                        <option value="5">5 - Excellent</option>
                                        <option value="4">4 - Good</option>
                                        <option value="3">3 - Average</option>
                                        <option value="2">2 - Poor</option>
                                        <option value="1">1 - Terrible</option>
                                    </select>
                                </div>
                                <div class="mb-2">
                                    <label class="form-label">Comments</label>
                                    <textarea name="comments" class="form-control" rows=3
                                        placeholder="Share your experience..."></textarea>
                                </div>
                                <button class="btn btn-primary w-100" type="submit">Submit Feedback</button>
                            </form>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- html2canvas + jsPDF for client-side PDF export -->
    <script src="https://cdnjs.cloudflare.com/ajax/libs/html2canvas/1.4.1/html2canvas.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js"></script>
    <script>
        // Export detailed PDF: fetch component_info for each selected component and render a full summary
        document.addEventListener('DOMContentLoaded', function () {
            const exportBtn = document.getElementById('exportPdf');
            if (!exportBtn) return;

            exportBtn.addEventListener('click', async function () {
                try {
                    // Collect selected component keys from the sidebar (preserves order)
                    const links = Array.from(document.querySelectorAll('.side-panel .component-link'));
                    if (!links.length) return alert('No components selected to export');

                    const keys = links.map(l => l.getAttribute('data-key')).filter(Boolean);

                    // Fetch details for each key
                    const fetches = keys.map(k => fetch('build_pc.php?component_info=' + encodeURIComponent(k), { credentials: 'same-origin' }).then(r => r.json()).catch(() => null));
                    const results = await Promise.all(fetches);

                    // Build printable container
                    const container = document.createElement('div');
                    container.style.width = '800px';
                    container.style.margin = '0 auto';
                    container.style.padding = '24px';
                    container.style.background = '#ffffff';
                    container.style.color = '#212529';
                    container.style.fontFamily = "Segoe UI, Tahoma, Geneva, Verdana, sans-serif";

                    // Header
                    const header = document.createElement('div');
                    header.innerHTML = '<h1 style="margin:0 0 8px 0;">PC Build Summary</h1>' +
                        '<div style="color:#6c757d; margin-bottom:16px;">Generated: ' + new Date().toLocaleString() + '</div>';
                    container.appendChild(header);

                    let totalPrice = 0;

                    // Build a simple table with Image | Name | Price for each component
                    const table = document.createElement('table');
                    table.style.width = '100%';
                    table.style.borderCollapse = 'collapse';
                    table.style.marginTop = '8px';
                    table.innerHTML = '<thead><tr><th style="width:120px;text-align:left">Image</th><th style="text-align:left">Component</th><th style="text-align:right">Price</th></tr></thead>';
                    const tb = document.createElement('tbody');

                    results.forEach(function (data) {
                        if (!data || !data.found) return;
                        const tr = document.createElement('tr');
                        tr.style.borderTop = '1px solid #e9ecef';

                        // Image cell
                        const tdImg = document.createElement('td');
                        tdImg.style.padding = '8px';
                        if (data.image) {
                            const img = document.createElement('img');
                            img.src = data.image;
                            img.style.width = '100px';
                            img.style.height = '100px';
                            img.style.objectFit = 'cover';
                            img.style.borderRadius = '6px';
                            tdImg.appendChild(img);
                        } else {
                            tdImg.textContent = '-';
                            tdImg.style.color = '#6c757d';
                        }
                        tr.appendChild(tdImg);

                        // Name cell
                        const tdName = document.createElement('td');
                        tdName.style.padding = '8px';
                        tdName.textContent = ((data.brand) ? (data.brand + ' - ') : '') + (data.name || '');
                        tr.appendChild(tdName);

                        // Price cell
                        const tdPrice = document.createElement('td');
                        tdPrice.style.padding = '8px';
                        tdPrice.style.textAlign = 'right';
                        const priceText = (data.price !== undefined && data.price !== null && !isNaN(parseFloat(data.price))) ? new Intl.NumberFormat('en-PH', { style: 'currency', currency: 'PHP' }).format(parseFloat(data.price)) : '-';
                        tdPrice.textContent = priceText;
                        tr.appendChild(tdPrice);

                        tb.appendChild(tr);

                        if (data.price !== undefined && data.price !== null && !isNaN(parseFloat(data.price))) {
                            totalPrice += parseFloat(data.price);
                        }
                    });

                    table.appendChild(tb);
                    container.appendChild(table);

                    // Total price block
                    const totalDiv = document.createElement('div');
                    totalDiv.style.borderTop = '2px solid #e9ecef';
                    totalDiv.style.marginTop = '16px';
                    totalDiv.style.paddingTop = '12px';
                    totalDiv.innerHTML = '<h3 style="margin:0; text-align:right">Total Price: ' + new Intl.NumberFormat('en-PH', { style: 'currency', currency: 'PHP' }).format(totalPrice) + '</h3>';
                    container.appendChild(totalDiv);

                    // Append to body (hidden off-screen) so html2canvas can render it
                    container.style.position = 'fixed';
                    container.style.left = '-10000px';
                    document.body.appendChild(container);

                    // Render to PDF
                    html2canvas(container, { scale: 2, backgroundColor: '#ffffff' }).then(function (canvas) {
                        const imgData = canvas.toDataURL('image/png');
                        const { jsPDF } = window.jspdf;
                        const pdf = new jsPDF('p', 'mm', 'a4');
                        const imgProps = pdf.getImageProperties(imgData);
                        const pdfWidth = pdf.internal.pageSize.getWidth();
                        const pdfHeight = (imgProps.height * pdfWidth) / imgProps.width;
                        pdf.addImage(imgData, 'PNG', 0, 0, pdfWidth, pdfHeight);
                        pdf.save('pc-build-detailed.pdf');
                    }).catch(function (err) {
                        console.error(err);
                        alert('Failed to export PDF');
                    }).finally(function () {
                        // clean up
                        if (container && container.parentNode) container.parentNode.removeChild(container);
                    });

                } catch (err) {
                    console.error(err);
                    alert('Failed to export PDF');
                }
            });
        });
    </script>

    <?php
    // Prepare a JS-friendly list of components and brands for the browser modal
    $components_js = array();
    $brands_set = array();
    // Only include components that originate from the database (marketplace items)
    foreach ($component_catalog as $ck => $centry) {
        // skip built-in sample components (those that don't start with 'db')
        if (strpos($ck, 'db') !== 0)
            continue;
        $type = null;
        $name = isset($centry['name']) ? $centry['name'] : null;
        $brand = isset($centry['brand']) ? $centry['brand'] : null;
        $price = isset($centry['price']) ? $centry['price'] : null;
        $stock = isset($centry['stock']) ? $centry['stock'] : null;
        $image = isset($centry['image']) ? $centry['image'] : null;
        $description = isset($centry['description']) ? $centry['description'] : '';

        // For db items, enrich with latest DB fields
        $id = intval(substr($ck, 2));
        $r = mysqli_query($conn, "SELECT category, name, brand, price, stock, image, description FROM components WHERE id = " . $id . " LIMIT 1");
        if ($r && ($rowc = mysqli_fetch_assoc($r))) {
            // Normalize DB category same as when building component_catalog
            $rawCat = trim($rowc['category']);
            $cat = strtolower(preg_replace('/[^a-z0-9]+/i', '_', $rawCat));
            $cat = trim($cat, '_');
            if (isset($mapDBToBuild[$cat]))
                $type = $mapDBToBuild[$cat];
            $name = $rowc['name'] ?: $name;
            $brand = $rowc['brand'] ?: $brand;
            $price = isset($rowc['price']) ? $rowc['price'] : $price;
            $stock = isset($rowc['stock']) ? intval($rowc['stock']) : $stock;
            $image = !empty($rowc['image']) ? $rowc['image'] : $image;
            $description = $rowc['description'] ?: $description;
        }

        if (!$type)
            continue;

        $components_js[] = array(
            'key' => $ck,
            'type' => $type,
            'name' => $name,
            'brand' => $brand,
            'price' => $price,
            'stock' => $stock,
            'image' => $image,
            'description' => $description,
            'score' => isset($centry['score']) ? intval($centry['score']) : null
        );
        if (!empty($brand))
            $brands_set[$brand] = true;
    }
    // Clean up brand names: trim, collapse spaces, fix common typos, dedupe while preserving order
    $raw_brands = array_values(array_keys($brands_set));
    $brands_clean = array();
    $brand_fixes = array(
        'Western Digitsal' => 'Western Digital',
        'Gigabyte\\/NVIDIA' => 'Gigabyte / NVIDIA',
        'Gigabyte/NVIDIA' => 'Gigabyte / NVIDIA',
    );
    foreach ($raw_brands as $b) {
        if ($b === null)
            continue;
        // normalize whitespace
        $b = trim(preg_replace('/\s+/', ' ', $b));
        if ($b === '')
            continue;
        // apply simple typo fixes
        if (isset($brand_fixes[$b])) {
            $b = $brand_fixes[$b];
        }
        // final trim
        $b = trim($b);
        if (!in_array($b, $brands_clean, true)) {
            $brands_clean[] = $b;
        }
    }
    $brands_js = $brands_clean;

    // AJAX endpoint: return components filtered by build type (e.g., 'case') using the prepared components_js
    if (isset($_GET['ajax_get_components'])) {
        $reqType = strtolower(trim($_GET['ajax_get_components']));
        $allowed = array_values(array_unique(array_map(function ($c) {
            return isset($c['type']) ? $c['type'] : '';
        }, $components_js)));
        $out = array();
        if (in_array($reqType, $allowed, true)) {
            foreach ($components_js as $c) {
                if (isset($c['type']) && $c['type'] === $reqType) {
                    $out[] = $c;
                }
            }
        }
        header('Content-Type: application/json');
        echo json_encode(array('success' => true, 'items' => $out));
        exit;
    }
    ?>

    <script>
        var componentsList = <?php echo json_encode($components_js, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
        var brandsList = <?php echo json_encode($brands_js, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
        // Current performance filter from server (all/high/mid/low)
        var currentPerf = '<?php echo isset($perf) ? $perf : 'all'; ?>';
    </script>

    <!-- Component Browser Modal -->
    <div class="modal fade" id="componentBrowserModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-xl modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Browse Components <small id="browserTypeLabel" class="text-muted"></small>
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="row mb-3">
                        <div class="col-md-4">
                            <select id="browserBrandFilter" class="form-select">
                                <option value="">All Brands</option>
                            </select>
                        </div>
                        <div class="col-md-8">
                            <input id="browserSearch" type="search" class="form-control"
                                placeholder="Search components by name...">
                        </div>
                    </div>
                    <div id="browserResults" class="row g-3">
                        <!-- populated dynamically -->
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

    <script>
        (function () {
            document.addEventListener('DOMContentLoaded', function () {
                // populate brand filter
                var brandSel = document.getElementById('browserBrandFilter');
                if (brandSel && Array.isArray(brandsList)) {
                    brandsList.forEach(function (b) {
                        var opt = document.createElement('option');
                        opt.value = b;
                        opt.textContent = b;
                        brandSel.appendChild(opt);
                    });
                }

                var browserModalEl = document.getElementById('componentBrowserModal');
                var browserResults = document.getElementById('browserResults');
                var browserTypeLabel = document.getElementById('browserTypeLabel');
                var browserSearch = document.getElementById('browserSearch');
                var browserBrand = document.getElementById('browserBrandFilter');
                var bsModal = new bootstrap.Modal(browserModalEl);

                function formatPrice(p) {
                    if (p === null || p === undefined || p === '') return 'N/A';
                    try { return new Intl.NumberFormat('en-PH', { style: 'currency', currency: 'PHP' }).format(parseFloat(p)); } catch (e) { return p; }
                }

                function renderBrowser(type, q, brand, itemsOverride) {
                    browserResults.innerHTML = '';
                    var items = Array.isArray(itemsOverride) ? itemsOverride.slice() : componentsList.filter(function (c) { return c.type === type; });
                    // filter by brand
                    if (brand) items = items.filter(function (c) { return c.brand && c.brand.toLowerCase() === brand.toLowerCase(); });
                    // filter by search query
                    if (q) items = items.filter(function (c) { return (c.name || '').toLowerCase().includes(q.toLowerCase()); });
                    // filter by performance selection (currentPerf from server)
                    if (typeof currentPerf !== 'undefined' && currentPerf && currentPerf !== 'all') {
                        items = items.filter(function (c) {
                            var s = (typeof c.score !== 'undefined' && c.score !== null) ? parseInt(c.score) : null;
                            if (s === null) return true; // if no score, allow by default
                            if (currentPerf === 'high') return s >= 80;
                            if (currentPerf === 'mid') return s >= 50 && s < 80;
                            if (currentPerf === 'low') return s < 50;
                            return true;
                        });
                    }

                    if (items.length === 0) {
                        browserResults.innerHTML = '<div class="col-12 text-center text-muted">No components found</div>';
                        return;
                    }

                    items.forEach(function (c) {
                        var col = document.createElement('div');
                        col.className = 'col-md-6 col-lg-4';
                        var card = document.createElement('div');
                        card.className = 'card h-100';
                        var body = document.createElement('div');
                        body.className = 'card-body d-flex';

                        var imgWrap = document.createElement('div');
                        imgWrap.style.width = '96px';
                        imgWrap.style.flex = '0 0 96px';
                        imgWrap.style.marginRight = '12px';
                        if (c.image) {
                            var img = document.createElement('img');
                            img.src = c.image;
                            img.style.maxWidth = '100%';
                            img.style.maxHeight = '96px';
                            img.className = 'img-fluid';
                            imgWrap.appendChild(img);
                        }

                        var info = document.createElement('div');
                        info.style.flex = '1';
                        var title = document.createElement('h6');
                        title.textContent = (c.brand ? c.brand + ' - ' : '') + (c.name || '');
                        title.style.marginTop = '0';
                        title.style.marginBottom = '6px';
                        var price = document.createElement('div');
                        price.innerHTML = '<strong>' + formatPrice(c.price) + '</strong>';
                        var desc = document.createElement('div');
                        desc.className = 'text-muted small';
                        desc.textContent = c.description || '';

                        var actions = document.createElement('div');
                        actions.className = 'mt-2';
                        var selectBtn = document.createElement('button');
                        selectBtn.type = 'button';
                        selectBtn.className = 'btn btn-sm btn-primary select-component';
                        selectBtn.textContent = 'Select';
                        selectBtn.setAttribute('data-key', c.key);
                        selectBtn.setAttribute('data-type', c.type);
                        actions.appendChild(selectBtn);

                        info.appendChild(title);
                        info.appendChild(price);
                        info.appendChild(desc);
                        info.appendChild(actions);

                        body.appendChild(imgWrap);
                        body.appendChild(info);
                        card.appendChild(body);
                        col.appendChild(card);
                        browserResults.appendChild(col);
                    });
                }

                // open modal when browse clicked (uniform behavior for all component types)
                document.body.addEventListener('click', function (e) {
                    var b = e.target.closest('.browse-components');
                    if (!b) return;
                    var type = b.getAttribute('data-type') || '';
                    var targetId = b.getAttribute('data-target-id');

                    var typeLabel = type ? ('(' + type.charAt(0).toUpperCase() + type.slice(1) + ')') : '';
                    browserModalEl.setAttribute('data-target-id', targetId || '');
                    browserTypeLabel.textContent = typeLabel;
                    browserSearch.value = '';
                    browserBrand.value = '';
                    // For reliability, fetch fresh data from server for cases (and fall back to client cache)
                    if (type === 'case') {
                        fetch('build_pc.php?ajax_get_components=case', { credentials: 'same-origin' })
                            .then(function (r) { return r.json(); })
                            .then(function (data) {
                                if (data && Array.isArray(data.items) && data.items.length) {
                                    renderBrowser(type, '', '', data.items);
                                } else {
                                    renderBrowser(type, '', '');
                                }
                                bsModal.show();
                            }).catch(function () {
                                // on error, fall back to client-side list
                                renderBrowser(type, '', '');
                                bsModal.show();
                            });
                    } else {
                        renderBrowser(type, '', '');
                        bsModal.show();
                    }
                });

                // search and brand listeners
                browserSearch.addEventListener('input', function () {
                    var type = (browserModalEl.querySelector('#browserTypeLabel').textContent || '').replace(/[()]/g, '').toLowerCase();
                    renderBrowser(type, browserSearch.value, browserBrand.value);
                });
                browserBrand.addEventListener('change', function () {
                    var type = (browserModalEl.querySelector('#browserTypeLabel').textContent || '').replace(/[()]/g, '').toLowerCase();
                    renderBrowser(type, browserSearch.value, browserBrand.value);
                });

                // handle select inside modal
                browserResults.addEventListener('click', function (e) {
                    var s = e.target.closest('.select-component');
                    if (!s) return;
                    var key = s.getAttribute('data-key');
                    var type = s.getAttribute('data-type');
                    var targetId = browserModalEl.getAttribute('data-target-id');
                    if (targetId) {
                        var sel = document.getElementById(targetId);
                        if (sel) {
                            sel.value = key;
                            sel.dispatchEvent(new Event('change', { bubbles: true }));
                        }
                    }
                    bsModal.hide();
                });
            });
        })();
    </script>

    <script>
        // Generic preview logic: any select with class 'component-image-select' and data-preview attr
        (function () {
            function updatePreviewFor(select) {
                const previewId = select.getAttribute('data-preview');
                if (!previewId) return;
                const preview = document.getElementById(previewId);
                if (!preview) return;
                const opt = select.selectedOptions && select.selectedOptions[0];
                if (!opt) { preview.style.display = 'none'; return; }
                const img = opt.getAttribute('data-img');
                if (img && img.trim() !== '') {
                    preview.src = img;
                    preview.style.display = 'block';
                } else {
                    preview.style.display = 'none';
                }
            }

            const selects = document.querySelectorAll('select.component-image-select');
            selects.forEach(function (sel) {
                sel.addEventListener('change', function () { updatePreviewFor(sel); });
                // initialize
                updatePreviewFor(sel);
            });
        })();
    </script>

    <!-- Component Info Modal -->
    <div class="modal fade" id="componentInfoModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="componentInfoTitle">Component Details</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="row">
                        <div class="col-md-4 text-center">
                            <img id="componentInfoImage" src="" alt="" class="img-fluid mb-3" style="max-height:200px;">
                        </div>
                        <div class="col-md-8">
                            <h5 id="componentInfoName"></h5>
                            <div id="componentInfoPerf" class="small text-muted mb-2"></div>
                            <p id="componentInfoDesc" class="text-muted small"></p>
                            <table class="table table-sm table-borderless text-light">
                                <tbody id="componentInfoSpecs">
                                </tbody>
                            </table>
                            <hr>
                            <h6>Store Owner</h6>
                            <div id="componentOwnerInfo" class="small text-muted"></div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>

    <script>
        // Fetch and show component details (including owner address) in modal
        (function () {
            function renderSpecs(specs) {
                if (!specs || typeof specs !== 'object') return '<tr><td><em>No specs available</em></td></tr>';
                var out = '';
                for (var k in specs) {
                    if (!Object.prototype.hasOwnProperty.call(specs, k)) continue;
                    var v = specs[k];
                    if (typeof v === 'object') v = JSON.stringify(v);
                    out += '<tr><td class="text-capitalize" style="width:30%;">' + k.replace(/_/g, ' ') + '</td><td>' + v + '</td></tr>';
                }
                return out || '<tr><td><em>No specs available</em></td></tr>';
            }

            document.addEventListener('click', function (e) {
                var el = e.target.closest('.component-link');
                if (!el) return;
                e.preventDefault();
                var key = el.getAttribute('data-key');
                if (!key) return;
                var url = 'build_pc.php?component_info=' + encodeURIComponent(key);
                fetch(url, { credentials: 'same-origin' })
                    .then(function (res) { return res.json(); })
                    .then(function (data) {
                        if (!data || !data.found) {
                            alert('Component information not found');
                            return;
                        }
                        document.getElementById('componentInfoTitle').textContent = data.name || 'Component Details';
                        document.getElementById('componentInfoName').textContent = (data.brand ? (data.brand + ' - ') : '') + (data.name || '');
                        document.getElementById('componentInfoDesc').textContent = data.description || '';

                        // Show performance score and category if available
                        var perfEl = document.getElementById('componentInfoPerf');
                        if (perfEl) {
                            if (data.score !== undefined && data.score !== null) {
                                var sc = parseInt(data.score);
                                var label = 'Entry-level';
                                if (sc >= 90) label = 'High-end / Enthusiast';
                                else if (sc >= 75) label = 'High Performance';
                                else if (sc >= 50) label = 'Mid-range';
                                else label = 'Entry-level';
                                perfEl.innerHTML = '<strong>Performance:</strong> ' + sc + ' / 100 &nbsp; <span class="badge bg-secondary">' + label + '</span>';
                            } else {
                                perfEl.innerHTML = '';
                            }
                        }
                        var img = document.getElementById('componentInfoImage');
                        if (data.image) { img.src = data.image; img.style.display = 'block'; } else { img.style.display = 'none'; }
                        var specsHtml = '';
                        // Prepare primary fields (price, stock) to show first
                        var primary = {};
                        if (data.price !== undefined && data.price !== null) {
                            try {
                                primary.price = new Intl.NumberFormat('en-PH', { style: 'currency', currency: 'PHP' }).format(parseFloat(data.price));
                            } catch (e) {
                                primary.price = data.price;
                            }
                        }
                        if (data.stock !== undefined && data.stock !== null) {
                            primary.stock = data.stock;
                        }

                        if (data.specs && typeof data.specs === 'object') {
                            // Merge primary + specs so price/stock appear first
                            var merged = Object.assign({}, primary, data.specs);
                            specsHtml = renderSpecs(merged);
                        } else {
                            var small = Object.assign({}, primary);
                            if (data.score) small.score = data.score;
                            specsHtml = renderSpecs(small);
                        }
                        document.getElementById('componentInfoSpecs').innerHTML = specsHtml;

                        var ownerHtml = '';
                        // prefer explicit store fields (store_name, store_location, store_email, contact_info), fall back to legacy owner_* fields
                        var title = data.store_name || data.owner_name;
                        if (title) ownerHtml += '<strong>' + (title) + '</strong><br/>';
                        var location = data.store_location || data.owner_address;
                        if (location) ownerHtml += 'Address: ' + location + '<br/>';
                        var phone = data.contact_info || data.owner_phone;
                        if (phone) ownerHtml += 'Phone: ' + phone + '<br/>';
                        var email = data.store_email || data.owner_email;
                        if (email) ownerHtml += 'Email: <a class="text-decoration-none" href="mailto:' + email + '">' + email + '</a>';
                        document.getElementById('componentOwnerInfo').innerHTML = ownerHtml || '<em>No store owner information available</em>';

                        var modalEl = document.getElementById('componentInfoModal');
                        var modal = new bootstrap.Modal(modalEl);
                        modal.show();
                    }).catch(function (err) {
                        console.error(err);
                        alert('Failed to load component information');
                    });
            });
        })();
    </script>


</body>

</html>