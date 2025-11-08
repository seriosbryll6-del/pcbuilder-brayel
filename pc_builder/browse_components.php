<?php
include('db_connect.php');
session_start();

// Redirect to login if user is not logged in
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

// If current user is a store owner, prepare notifications (unseen)
$notifications = array();
if (!empty($_SESSION['user_role']) && $_SESSION['user_role'] === 'store_owner') {
    $user_id = intval($_SESSION['user_id']);
    // ensure dismissal table exists (safe to run)
    $create_dismiss = "CREATE TABLE IF NOT EXISTS store_notification_dismissals (
        id INT AUTO_INCREMENT PRIMARY KEY,
        owner_id INT NOT NULL,
        build_id INT NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
    mysqli_query($conn, $create_dismiss);

    // fetch owner's components
    $owner_components = array();
    $comp_map = array();
    $comp_res = mysqli_query($conn, "SELECT id, name, image, stock FROM components WHERE user_id = " . $user_id);
    if ($comp_res) {
        while ($r = mysqli_fetch_assoc($comp_res)) {
            $owner_components[] = intval($r['id']);
            $comp_map[$r['id']] = $r;
        }
    }

    if (!empty($owner_components)) {
        $where_parts = array();
        foreach ($owner_components as $cid) {
            $where_parts[] = "user_builds.components LIKE '%db" . intval($cid) . "%'";
        }
        $where_sql = implode(' OR ', $where_parts);
        $notif_sql = "SELECT user_builds.id as build_id, user_builds.user_id as buyer_id, user_builds.components, user_builds.created_at, users.name as buyer_name FROM user_builds JOIN users ON user_builds.user_id = users.id WHERE (" . $where_sql . ") AND user_builds.user_id != " . $user_id . " ORDER BY user_builds.created_at DESC LIMIT 10";
        $notif_res = mysqli_query($conn, $notif_sql);
        if ($notif_res) {
            while ($nr = mysqli_fetch_assoc($notif_res)) {
                // skip if owner has dismissed this build notification
                $check_dismiss = mysqli_query($conn, "SELECT id FROM store_notification_dismissals WHERE owner_id = " . $user_id . " AND build_id = " . intval($nr['build_id']) . " LIMIT 1");
                if ($check_dismiss && mysqli_num_rows($check_dismiss) > 0) continue;
                $comps = json_decode($nr['components'], true);
                $matched = array();
                if (is_array($comps)) {
                    foreach ($comps as $k => $v) {
                        if (strpos($v, 'db') === 0) {
                            $cid = intval(substr($v, 2));
                            if (isset($comp_map[$cid])) {
                                $out_of_stock = false;
                                $stock_val = null;
                                if (isset($comp_map[$cid]['stock'])) {
                                    $stock_val = intval($comp_map[$cid]['stock']);
                                    $out_of_stock = ($stock_val <= 0);
                                }
                                $matched[] = array(
                                    'id' => $cid,
                                    'name' => $comp_map[$cid]['name'],
                                    'image' => $comp_map[$cid]['image'],
                                    'stock' => $stock_val,
                                    'out_of_stock' => $out_of_stock
                                );
                            }
                        }
                    }
                }
                if (!empty($matched)) {
                    $notifications[] = array(
                        'build_id' => intval($nr['build_id']),
                        'buyer_id' => intval($nr['buyer_id']),
                        'buyer_name' => $nr['buyer_name'],
                        'created_at' => $nr['created_at'],
                        'components' => $matched
                    );
                }
            }
        }
    }

    // fetch explicit store_notifications
    $sn_res = mysqli_query($conn, "SELECT sn.*, u.name as buyer_name, c.name as component_name, c.image as component_image FROM store_notifications sn LEFT JOIN users u ON sn.buyer_id = u.id LEFT JOIN components c ON sn.component_id = c.id WHERE sn.owner_id = " . $user_id . " AND sn.seen = 0 ORDER BY sn.created_at DESC LIMIT 10");
    if ($sn_res) {
        while ($sn = mysqli_fetch_assoc($sn_res)) {
            $compEntry = array('id' => intval($sn['component_id']), 'name' => $sn['component_name'] ?: 'Component', 'image' => $sn['component_image'] ?: null, 'out_of_stock' => ($sn['type'] === 'out_of_stock'));
            $notifications[] = array(
                'build_id' => null,
                'buyer_id' => intval($sn['buyer_id']),
                'buyer_name' => $sn['buyer_name'] ?: 'System',
                'created_at' => $sn['created_at'],
                'components' => array($compEntry),
                'system_notification' => true,
                'notif_type' => $sn['type'],
                'message' => $sn['message'],
                'notif_id' => intval($sn['id'])
            );
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <link rel="icon" href="assets/images/logo.png" type="image/png">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>PC Builder - Home</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Use Inter font to match modern UI design -->
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        :root{
            --bg-gradient-start: #181c24;
            --bg-gradient-end: #232837;
            --text-primary: #e9f7ff; /* light heading color */
            --text-muted: #bfc9d9;
            --accent: #00b4ff;
        }
        body {
            background: linear-gradient(135deg, var(--bg-gradient-start) 0%, var(--bg-gradient-end) 100%);
            color: var(--text-primary);
            min-height: 100vh;
            font-family: 'Inter', system-ui, -apple-system, 'Segoe UI', Roboto, 'Helvetica Neue', Arial;
            -webkit-font-smoothing: antialiased;
            -moz-osx-font-smoothing: grayscale;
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

        .welcome-card {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: var(--text-primary);
            border-radius: 15px;
            position: relative;
            overflow: hidden;
            min-height: 220px;
        }

        .welcome-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background-image: url('assets/images/background.jpg');
            background-size: cover;
            background-position: center;
            background-repeat: no-repeat;
            opacity: 0.7;
            z-index: 1;
        }

        .welcome-card .card-body {
            position: relative;
            z-index: 2;
            padding: 2rem;
        }

        .welcome-card .card-title {
            font-size: 2rem;
            font-weight: 700;
            margin-bottom: 0.5rem;
            color: #ffffff;
        }

        .welcome-card .card-text {
            font-size: 1.05rem;
            margin-bottom: 1rem;
            color: var(--text-muted);
        }

        .welcome-card .btn-light {
            background: rgba(255, 255, 255, 0.9);
            border: none;
            color: #333;
            font-weight: 600;
            padding: 10px 25px;
            border-radius: 8px;
            transition: all 0.3s ease;
        }

        .welcome-card .btn-light:hover {
            background: rgba(255, 255, 255, 1);
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(0, 0, 0, 0.2);
        }

        .component-card {
            background: #2e3448;
            color: var(--text-primary);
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

        .btn-outline-primary {
            border: 2px solid #007bff;
            color: #007bff;
            background: transparent;
            transition: all 0.3s ease;
        }

        .btn-outline-primary:hover {
            background: #007bff;
            color: white;
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(0, 123, 255, 0.3);
        }

        /* Headings */
        h1,h2,h3,h4,h5{
            color: var(--accent);
            font-weight: 700;
            letter-spacing: -0.2px;
        }

        /* Muted text */
        .text-muted, .card-text small {
            color: var(--text-muted) !important;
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
            <a class="nav-link active" href="browse_components.php">
                <i class="fas fa-home"></i> Homepage
            </a>
            <a class="nav-link" href="build_pc.php">
                <i class="fas fa-tools"></i> Build PC
            </a>
            <a class="nav-link" href="user_settings.php">
                <i class="fas fa-cog"></i> Settings
            </a>
            <!-- Logout moved to Settings page -->
        </nav>
    </div>

    <!-- Main Content -->
    <div class="main-content">
    <?php if (!empty($_SESSION['user_role']) && $_SESSION['user_role'] === 'store_owner'): ?>
            <div class="d-flex justify-content-end mb-3">
                <div class="btn-group">
                    <button id="browseNotifButton" type="button" class="btn btn-outline-light position-relative" data-bs-toggle="dropdown" aria-expanded="false">
                        <i class="fas fa-bell"></i>
                        <?php if (!empty($notifications)): ?>
                            <span id="browseNotifBadge" class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger"><?php echo count($notifications); ?></span>
                        <?php endif; ?>
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end p-2" style="min-width:320px;">
                        <?php if (!empty($notifications)): ?>
                            <div class="notif-list" style="max-height:240px; overflow-y:auto; padding-right:6px;">
                                <?php foreach ($notifications as $n): ?>
                                    <?php $comp = $n['components'][0]; ?>
                                    <li class="d-flex align-items-center mb-2" <?php if (!empty($n['build_id'])) echo 'data-build-id="'.intval($n['build_id']).'"'; ?>>
                                        <div style="width:48px;flex-shrink:0;">
                                            <?php
                                                $img = !empty($comp['image']) ? $comp['image'] : '';
                                                if ($img) {
                                                    $candidate = __DIR__ . '/uploads/components/' . $img;
                                                    if (file_exists($candidate)) {
                                                        $url = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? 'https' : 'http') . '://' . $_SERVER['HTTP_HOST'] . rtrim(dirname($_SERVER['SCRIPT_NAME']), '/\\') . '/uploads/components/' . $img;
                                                    } else {
                                                        $url = $img;
                                                    }
                                                    echo '<img src="' . htmlspecialchars($url) . '" style="width:48px;height:48px;object-fit:cover;border-radius:6px;margin-right:8px;">';
                                                } else {
                                                    echo '<div style="width:48px;height:48px;background:#eee;border-radius:6px;margin-right:8px;display:inline-block;"></div>';
                                                }
                                            ?>
                                        </div>
                                        <div style="flex:1;">
                                            <div style="font-size:0.95rem;">
                                                <?php if (!empty($n['system_notification']) && !empty($n['message'])): ?>
                                                    <?php echo htmlspecialchars($n['message']); ?>
                                                <?php else: ?>
                                                    <?php echo htmlspecialchars($n['buyer_name']); ?> selected <strong><?php echo htmlspecialchars($comp['name']); ?></strong>
                                                    <?php if (!empty($comp['out_of_stock'])): ?><span class="badge bg-danger ms-2">Out of stock</span><?php endif; ?>
                                                <?php endif; ?>
                                            </div>
                                            <div style="font-size:0.8rem;color:#bfc9d9;"><?php echo date('M j, Y g:ia', strtotime($n['created_at'])); ?></div>
                                        </div>
                                    </li>
                                    <li><hr class="dropdown-divider"></li>
                                <?php endforeach; ?>
                            </div>
                            <li class="d-flex justify-content-between align-items-center px-2">
                                <a class="dropdown-item small" href="notifications.php">View all selections</a>
                                <button id="clearAllNotifsBrowse" class="btn btn-sm btn-outline-secondary">Clear All</button>
                            </li>
                        <?php else: ?>
                            <li class="px-3 py-2 text-muted">No recent selections of your products</li>
                        <?php endif; ?>
                    </ul>
                </div>
            </div>
        <?php endif; ?>
        <!-- Welcome Section -->
        <div class="row mb-4">
            <div class="col-12">
                <div class="card welcome-card">
                    <div class="card-body">
                        <h2 class="card-title">Welcome back, <?php echo $_SESSION['user_name']; ?>!</h2>
                        <p class="card-text">Ready to build your dream PC? Browse components or start a new build.</p>
                        <a href="build_pc.php" class="btn btn-light">Start New Build</a>
                    </div>
                </div>
            </div>
        </div>

        <!-- Quick Actions -->
        <div class="row mb-4">
            <div class="col-12">
                <h3>Quick Actions</h3>
                <div class="d-flex gap-3 flex-wrap">
                    <a href="build_pc.php" class="btn btn-primary">
                        <i class="fas fa-plus-circle me-2"></i>New Build
                    </a>
                    <a href="my_builds.php" class="btn btn-outline-primary">
                        <i class="fas fa-save me-2"></i>Saved Builds
                    </a>
                </div>
            </div>
        </div>

        <!-- Recent PC Builds (show case images from previous user builds per performance tier) -->
        <div class="row">
            <div class="col-12">
                <h3>Recent PC Builds</h3>
                <div class="row">
                    <?php
                    // Helper: fetch case images from recent user_builds filtered by score range
                    function get_case_images_by_score($conn, $minScore, $maxScore, $limit = 3) {
                                        // return array of ['image'=>..., 'build_id'=>...] up to $limit unique images
                                        $images = [];
                                        $sql = "SELECT id, components FROM user_builds WHERE score BETWEEN ? AND ? ORDER BY created_at DESC LIMIT 50";
                        $stmt = mysqli_prepare($conn, $sql);
                        if (!$stmt) return $images;
                        mysqli_stmt_bind_param($stmt, 'ii', $minScore, $maxScore);
                        mysqli_stmt_execute($stmt);
                        $res = mysqli_stmt_get_result($stmt);
                                        while ($row = mysqli_fetch_assoc($res)) {
                                            if (count($images) >= $limit) break;
                                            $comps = json_decode($row['components'], true);
                            if (!is_array($comps)) continue;
                            if (empty($comps['case'])) continue;
                            $caseKey = $comps['case'];
                            if (strpos($caseKey, 'db') !== 0) continue;
                            $caseId = intval(substr($caseKey, 2));
                            if ($caseId <= 0) continue;
                            $q = "SELECT image FROM components WHERE id = ? LIMIT 1";
                            $s2 = mysqli_prepare($conn, $q);
                            if (!$s2) continue;
                            mysqli_stmt_bind_param($s2, 'i', $caseId);
                            mysqli_stmt_execute($s2);
                            $r2 = mysqli_stmt_get_result($s2);
                            if ($r2 && ($c = mysqli_fetch_assoc($r2))) {
                                                $img = trim($c['image']);
                                                if ($img !== '') {
                                                    // ensure uniqueness by image path
                                                    $already = false;
                                                    foreach ($images as $it) {
                                                        if ($it['image'] === $img) { $already = true; break; }
                                                    }
                                                    if (!$already) {
                                                        $images[] = ['image' => $img, 'build_id' => intval($row['id'])];
                                                    }
                                                }
                            }
                            mysqli_stmt_close($s2);
                        }
                        mysqli_stmt_close($stmt);
                        return $images;
                    }

                    // Define buckets: high (>=75), mid (50-74), low (<50)
                    $buckets = [
                        ['title' => 'High Performance PC', 'min' => 75, 'max' => 999, 'preset' => 'high'],
                        ['title' => 'Midrange Performance', 'min' => 50, 'max' => 74, 'preset' => 'mid'],
                        ['title' => 'Low / Budget Build', 'min' => 0, 'max' => 49, 'preset' => 'low'],
                    ];

                    foreach ($buckets as $bucket) {
                        // fetch only one recent case image per performance bucket
                        $imgs = get_case_images_by_score($conn, $bucket['min'], $bucket['max'], 1);
                        echo '<div class="col-md-4 mb-4">';
                        echo '<div class="card component-card h-100">';
                        echo '<div class="card-body text-center">';
                        echo '<h5 class="card-title">' . htmlspecialchars($bucket['title']) . '</h5>';
                        if (!empty($imgs)) {
                            echo '<div class="d-flex justify-content-center gap-2 flex-wrap">';
                            foreach ($imgs as $it) {
                                $img = $it['image'];
                                $buildId = intval($it['build_id']);
                                $src = htmlspecialchars($img, ENT_QUOTES, 'UTF-8');
                                // If stored path is relative, try uploads/components
                                if (!preg_match('#^https?://#i', $src)) {
                                    $candidate = 'uploads/components/' . $src;
                                    if (file_exists(__DIR__ . '/' . $candidate)) {
                                        $src = $candidate;
                                    }
                                }
                                // link image to copy_build so clicking assembles the build in the builder
                                echo '<a href="build_pc.php?copy_build=' . $buildId . '" title="Assemble this build">';
                                echo '<img src="' . $src . '" alt="case" style="width:160px;height:160px;object-fit:cover;border-radius:8px;">';
                                echo '</a>';

                                // compute total price for this saved build (sum of component prices)
                                $total_price = 0.0;
                                $stmtP = mysqli_prepare($conn, "SELECT components FROM user_builds WHERE id = ? LIMIT 1");
                                if ($stmtP) {
                                    mysqli_stmt_bind_param($stmtP, 'i', $buildId);
                                    mysqli_stmt_execute($stmtP);
                                    $resP = mysqli_stmt_get_result($stmtP);
                                    if ($resP && ($rowP = mysqli_fetch_assoc($resP))) {
                                        $savedComps = json_decode($rowP['components'], true);
                                        if (is_array($savedComps)) {
                                            foreach ($savedComps as $ctype => $cval) {
                                                if (empty($cval)) continue;
                                                if (strpos($cval, 'db') !== 0) continue;
                                                $cid = intval(substr($cval, 2));
                                                if ($cid <= 0) continue;
                                                $sPrice = mysqli_prepare($conn, "SELECT price FROM components WHERE id = ? LIMIT 1");
                                                if ($sPrice) {
                                                    mysqli_stmt_bind_param($sPrice, 'i', $cid);
                                                    mysqli_stmt_execute($sPrice);
                                                    $rPrice = mysqli_stmt_get_result($sPrice);
                                                    if ($rPrice && ($rp = mysqli_fetch_assoc($rPrice))) {
                                                        $p = floatval(preg_replace('/[^0-9\.\-]/', '', $rp['price']));
                                                        $total_price += $p;
                                                    }
                                                    mysqli_stmt_close($sPrice);
                                                }
                                            }
                                        }
                                    }
                                    mysqli_stmt_close($stmtP);
                                }
                                // display price under thumbnail
                                echo '<div class="mt-2"><small class="text-muted">Total: ₱' . number_format($total_price, 2) . '</small></div>';
                            }
                            echo '</div>';
                        } else {
                            // no images found - show placeholder and a link to the preset build
                            echo '<div class="mb-3 text-muted">No recent builds found for this tier</div>';
                        }
                        echo '<div class="mt-3">';
                        if (!empty($imgs)) {
                            // assemble the most recent build shown
                            $firstBuildId = intval($imgs[0]['build_id']);
                            echo '<a href="build_pc.php?copy_build=' . $firstBuildId . '" class="btn btn-primary">Assemble Build</a>';
                        } else {
                            echo '<a href="build_pc.php?preset=' . urlencode($bucket['preset']) . '" class="btn btn-primary">View Builds</a>';
                        }
                        echo '</div>';
                        echo '</div></div></div>';
                    }
                    ?>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        (function () {
            document.addEventListener('DOMContentLoaded', function () {
                var clearBtn = document.getElementById('clearAllNotifsBrowse');
                if (!clearBtn) return;

                clearBtn.addEventListener('click', function (e) {
                    e.preventDefault();
                    // collect build ids from the dropdown
                    var buildIds = [];
                    var items = document.querySelectorAll('.notif-list [data-build-id]');
                    items.forEach(function (el) {
                        var bid = parseInt(el.getAttribute('data-build-id'));
                        if (!isNaN(bid) && bid > 0) buildIds.push(bid);
                    });

                    var fd = new FormData();
                    buildIds.forEach(function (b) { fd.append('build_ids[]', b); });

                    fetch('store_owner_dashboard.php?ajax_action=clear_all', {
                        method: 'POST', credentials: 'same-origin', body: fd
                    }).then(function (r) { return r.json(); }).then(function (data) {
                        if (data && data.success) {
                            var badge = document.getElementById('browseNotifBadge'); if (badge) badge.remove();
                            var drop = document.querySelector('.dropdown-menu'); if (drop) drop.innerHTML = '<li class="px-3 py-2 text-muted">No recent selections of your products</li>';
                        } else {
                            alert('Failed to clear notifications');
                        }
                    }).catch(function () { alert('Failed to clear notifications'); });
                });
            });
        })();
    </script>
</body>

</html>