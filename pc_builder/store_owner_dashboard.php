<?php
include('db_connect.php');
session_start();

// Check if user is store owner and verified
if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] != 'store_owner') {
    header('Location: login.php');
    exit();
}

// Check if store owner is verified
$user_id = $_SESSION['user_id'];
$user_query = mysqli_query($conn, "SELECT * FROM users WHERE id = $user_id");
$user = mysqli_fetch_assoc($user_query);

if ($user['government_id_verified'] != 'verified') {
    header('Location: verification_pending.php');
    exit();
}

// ... rest of your store owner dashboard code
$user_id = $_SESSION['user_id'];

// Fetch store owner data
$user_query = mysqli_query($conn, "SELECT * FROM users WHERE id = $user_id");
$user = mysqli_fetch_assoc($user_query);

// Ensure dismissal table exists (used to remember when owners dismiss build notifications)
$create_dismiss = "CREATE TABLE IF NOT EXISTS store_notification_dismissals (
    id INT AUTO_INCREMENT PRIMARY KEY,
    owner_id INT NOT NULL,
    build_id INT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
mysqli_query($conn, $create_dismiss);

// AJAX handlers for dismissing/marking notifications
if (isset($_GET['ajax_action'])) {
    $action = $_GET['ajax_action'];
    header('Content-Type: application/json');
    if ($action === 'dismiss_build' && isset($_POST['build_id'])) {
        $build_id = intval($_POST['build_id']);
        // insert dismissal if not exists
        $check = mysqli_query($conn, "SELECT id FROM store_notification_dismissals WHERE owner_id = $user_id AND build_id = $build_id LIMIT 1");
        if (!($check && mysqli_num_rows($check) > 0)) {
            mysqli_query($conn, "INSERT INTO store_notification_dismissals (owner_id, build_id) VALUES ($user_id, $build_id)");
        }
        echo json_encode(['success' => true]);
        exit();
    }
    if ($action === 'mark_system_seen' && isset($_POST['notif_id'])) {
        $nid = intval($_POST['notif_id']);
        mysqli_query($conn, "UPDATE store_notifications SET seen = 1 WHERE id = $nid AND owner_id = $user_id");
        echo json_encode(['success' => true]);
        exit();
    }
    if ($action === 'clear_all') {
        // mark all explicit store notifications as seen
        mysqli_query($conn, "UPDATE store_notifications SET seen = 1 WHERE owner_id = $user_id");

        // Accept optional build_ids[] to persist dismissals for build-based notifications
        if (isset($_POST['build_ids']) && is_array($_POST['build_ids'])) {
            foreach ($_POST['build_ids'] as $bid) {
                $bid_i = intval($bid);
                if ($bid_i <= 0)
                    continue;
                $check = mysqli_query($conn, "SELECT id FROM store_notification_dismissals WHERE owner_id = $user_id AND build_id = $bid_i LIMIT 1");
                if (!($check && mysqli_num_rows($check) > 0)) {
                    mysqli_query($conn, "INSERT INTO store_notification_dismissals (owner_id, build_id) VALUES ($user_id, $bid_i)");
                }
            }
        }

        echo json_encode(['success' => true]);
        exit();
    }
    echo json_encode(['success' => false, 'error' => 'unknown_action']);
    exit();
}

// Fetch store statistics
$total_products = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) as count FROM components WHERE user_id = $user_id"))['count'];

// Fetch recent products
$recent_products_query = mysqli_query($conn, "
    SELECT * FROM components 
    WHERE user_id = $user_id 
    ORDER BY created_at DESC 
    LIMIT 5
");

// Fetch notifications: find recent user_builds that include any of this store owner's components
$owner_components = [];
$comp_map = [];
// fetch stock as well so we can detect out-of-stock notifications
$comp_res = mysqli_query($conn, "SELECT id, name, image, stock FROM components WHERE user_id = $user_id");
if ($comp_res) {
    while ($r = mysqli_fetch_assoc($comp_res)) {
        $owner_components[] = intval($r['id']);
        $comp_map[$r['id']] = $r; // keep name/image
    }
}

$notifications = [];
if (!empty($owner_components)) {
    $where_parts = [];
    foreach ($owner_components as $cid) {
        // look for db{ID} substring in components JSON
        $where_parts[] = "user_builds.components LIKE '%db" . intval($cid) . "%'";
    }
    $where_sql = implode(' OR ', $where_parts);
    $notif_sql = "SELECT user_builds.id as build_id, user_builds.user_id as buyer_id, user_builds.components, user_builds.created_at, users.name as buyer_name FROM user_builds JOIN users ON user_builds.user_id = users.id WHERE (" . $where_sql . ") AND user_builds.user_id != $user_id ORDER BY user_builds.created_at DESC LIMIT 10";
    $notif_res = mysqli_query($conn, $notif_sql);
    if ($notif_res) {
        while ($nr = mysqli_fetch_assoc($notif_res)) {
            // skip if owner has dismissed this build notification
            $check_dismiss = mysqli_query($conn, "SELECT id FROM store_notification_dismissals WHERE owner_id = $user_id AND build_id = " . intval($nr['build_id']) . " LIMIT 1");
            if ($check_dismiss && mysqli_num_rows($check_dismiss) > 0)
                continue;
            $comps = json_decode($nr['components'], true);
            $matched = [];
            if (is_array($comps)) {
                foreach ($comps as $k => $v) {
                    if (strpos($v, 'db') === 0) {
                        $cid = intval(substr($v, 2));
                        if (isset($comp_map[$cid])) {
                            $out_of_stock = false;
                            $stock_val = null;
                            if (isset($comp_map[$cid]) && isset($comp_map[$cid]['stock'])) {
                                $stock_val = intval($comp_map[$cid]['stock']);
                                $out_of_stock = ($stock_val <= 0);
                            }
                            $matched[] = [
                                'id' => $cid,
                                'name' => $comp_map[$cid]['name'],
                                'image' => $comp_map[$cid]['image'],
                                'stock' => $stock_val,
                                'out_of_stock' => $out_of_stock
                            ];
                        }
                    }
                }
            }
            if (!empty($matched)) {
                $notifications[] = [
                    'build_id' => intval($nr['build_id']),
                    'buyer_id' => intval($nr['buyer_id']),
                    'buyer_name' => $nr['buyer_name'],
                    'created_at' => $nr['created_at'],
                    'components' => $matched
                ];
            }
        }
    }
}

// Also fetch explicit store notifications (e.g., out_of_stock alerts)
$sn_res = mysqli_query($conn, "SELECT sn.*, u.name as buyer_name, c.name as component_name, c.image as component_image FROM store_notifications sn LEFT JOIN users u ON sn.buyer_id = u.id LEFT JOIN components c ON sn.component_id = c.id WHERE sn.owner_id = $user_id AND sn.seen = 0 ORDER BY sn.created_at DESC LIMIT 10");
if ($sn_res) {
    while ($sn = mysqli_fetch_assoc($sn_res)) {
        // normalize into the same notifications array structure used above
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
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <link rel="icon" href="assets/images/logo.png" type="image/png">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Store Owner Dashboard | PC Builder</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <style>
        body {
            background-color: #f8f9fa;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }

        .sidebar {
            background: linear-gradient(180deg, #2c3e50 0%, #34495e 100%);
            color: white;
            min-height: 100vh;
        }

        /* Improve contrast for sidebar header and muted text */
        .sidebar .text-center h4 {
            color: #ffffff;
        }

        .sidebar .text-center p {
            color: rgba(255, 255, 255, 0.90);
            font-weight: 600;
            margin-bottom: 0;
        }

        /* Make .text-muted inside sidebar readable */
        .sidebar .text-muted {
            color: rgba(255, 255, 255, 0.85) !important;
        }

        .sidebar .nav-link {
            color: rgba(255, 255, 255, 0.8);
            padding: 0.8rem 1rem;
            border-left: 3px solid transparent;
            transition: all 0.3s;
        }

        .sidebar .nav-link:hover,
        .sidebar .nav-link.active {
            color: white;
            background: rgba(255, 255, 255, 0.1);
            border-left-color: #3498db;
        }

        .stat-card {
            background: white;
            border-radius: 10px;
            padding: 1.5rem;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.1);
            border-left: 4px solid #3498db;
        }

        .stat-card.products {
            border-left-color: #e74c3c;
        }

        .stat-card.orders {
            border-left-color: #f39c12;
        }

        .stat-card.revenue {
            border-left-color: #27ae60;
        }

        .avatar {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background: #3498db;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-weight: bold;
        }
    </style>
</head>

<body>
    <div class="container-fluid">
        <div class="row">
            <!-- Sidebar -->
            <nav class="col-md-3 col-lg-2 d-md-block sidebar collapse">
                <div class="position-sticky pt-3">
                    <div class="text-center mb-4">
                        <h4><i class="fas fa-store me-2"></i>My Store</h4>
                        <p class="text-muted">Store Owner Panel</p>
                    </div>

                    <ul class="nav flex-column">
                        <li class="nav-item">
                            <a class="nav-link active" href="store_owner_dashboard.php">
                                <i class="fas fa-tachometer-alt me-2"></i>Dashboard
                            </a>
                        </li>
                        <script>
                            (function () {
                                document.addEventListener('DOMContentLoaded', function () {
                                    var clearBtn = document.getElementById('clearAllNotifs');
                                    if (!clearBtn) return;

                                    clearBtn.addEventListener('click', function (e) {
                                        e.preventDefault();
                                        // gather build ids from the rendered notifications (if any)
                                        var buildIds = [];
                                        var notifList = document.querySelectorAll('.notif-list [data-build-id]');
                                        notifList.forEach(function (el) {
                                            var bid = parseInt(el.getAttribute('data-build-id'));
                                            if (!isNaN(bid) && bid > 0) buildIds.push(bid);
                                        });

                                        // prepare form data
                                        var fd = new FormData();
                                        buildIds.forEach(function (b) { fd.append('build_ids[]', b); });

                                        fetch('store_owner_dashboard.php?ajax_action=clear_all', {
                                            method: 'POST',
                                            credentials: 'same-origin',
                                            body: fd
                                        }).then(function (r) { return r.json(); }).then(function (data) {
                                            if (data && data.success) {
                                                // remove badge and clear list
                                                var badge = document.getElementById('notifBadge');
                                                if (badge) badge.parentNode.removeChild(badge);
                                                var drop = document.querySelector('.dropdown-menu');
                                                if (drop) {
                                                    drop.innerHTML = '<li class="px-3 py-2 text-muted">No recent selections of your products</li>';
                                                }
                                            } else {
                                                alert('Failed to clear notifications');
                                            }
                                        }).catch(function () { alert('Failed to clear notifications'); });
                                    });
                                });
                            })();
                        </script>
                        <!-- Welcome Alert -->
                        <a class="nav-link" href="my_products.php">
                            <i class="fas fa-microchip me-2"></i>My Products
                        </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="store_settings.php">
                                <i class="fas fa-cog me-2"></i>Store Settings
                            </a>
                        </li>
                    </ul>

                    <div class="mt-5 p-3 border-top">
                        <div class="d-flex align-items-center">
                            <div class="flex-shrink-0">
                                <div class="avatar">
                                    <?php echo strtoupper(substr($user['name'], 0, 1)); ?>
                                </div>
                            </div>
                            <div class="flex-grow-1 ms-3">
                                <h6 class="mb-0"><?php echo $user['name']; ?></h6>
                                <small class="text-muted">Store Owner</small>
                            </div>
                        </div>
                        <!-- Logout moved to Store Settings -->
                    </div>
                </div>
            </nav>

            <!-- Main Content -->
            <main class="col-md-9 ms-sm-auto col-lg-10 px-md-4 py-4">
                <div class="d-flex justify-content-between align-items-center mb-4">
                    <h2>Store Dashboard</h2>
                    <div class="btn-group">
                        <button id="notifButton" type="button" class="btn btn-outline-secondary position-relative"
                            data-bs-toggle="dropdown" aria-expanded="false">
                            <i class="fas fa-bell"></i>
                            <?php if (!empty($notifications)): ?>
                                <span id="notifBadge"
                                    class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger">
                                    <?php echo count($notifications); ?>
                                </span>
                            <?php endif; ?>
                        </button>
                        <ul class="dropdown-menu dropdown-menu-end p-2" style="min-width:320px;">
                            <?php if (!empty($notifications)): ?>
                                <!-- show up to 3 items visible, scroll for the rest -->
                                <div class="notif-list" style="max-height:240px; overflow-y:auto; padding-right:6px;">
                                    <?php foreach ($notifications as $n): ?>
                                        <li class="d-flex align-items-center mb-2" <?php if (!empty($n['build_id']))
                                            echo 'data-build-id="' . intval($n['build_id']) . '"'; ?>>
                                            <?php
                                            $comp = $n['components'][0];
                                            $img = !empty($comp['image']) ? $comp['image'] : '';
                                            $img_tag = '';
                                            if ($img) {
                                                // prefer uploads path if exists
                                                $candidate = __DIR__ . '/uploads/components/' . $img;
                                                if (file_exists($candidate)) {
                                                    $url = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? 'https' : 'http') . '://' . $_SERVER['HTTP_HOST'] . rtrim(dirname($_SERVER['SCRIPT_NAME']), '/\\') . '/uploads/components/' . $img;
                                                } else {
                                                    $url = $img;
                                                }
                                                $img_tag = '<img src="' . htmlspecialchars($url) . '" style="width:48px;height:48px;object-fit:cover;border-radius:6px;margin-right:8px;">';
                                            } else {
                                                $img_tag = '<div style="width:48px;height:48px;background:#eee;border-radius:6px;margin-right:8px;display:inline-block;"></div>';
                                            }
                                            ?>
                                            <div style="width:48px;flex-shrink:0;">
                                                <?php echo $img_tag; ?>
                                            </div>
                                            <div style="flex:1;">
                                                <div style="font-size:0.95rem;">
                                                    <?php if (!empty($n['system_notification']) && !empty($n['message'])): ?>
                                                        <?php echo htmlspecialchars($n['message']); ?>
                                                    <?php else: ?>
                                                        <?php echo htmlspecialchars($n['buyer_name']); ?> selected
                                                        <strong><?php echo htmlspecialchars($comp['name']); ?></strong>
                                                        <?php if (!empty($comp['out_of_stock'])): ?>
                                                            <span class="badge bg-danger ms-2">Out of stock</span>
                                                        <?php endif; ?>
                                                    <?php endif; ?>
                                                </div>
                                                <div style="font-size:0.8rem;color:#6c757d;">
                                                    <?php echo date('M j, Y g:ia', strtotime($n['created_at'])); ?>
                                                </div>
                                            </div>
                                        </li>
                                        <li>
                                            <hr class="dropdown-divider">
                                        </li>
                                    <?php endforeach; ?>
                                </div>
                                <li class="d-flex justify-content-between align-items-center px-2">
                                    <a class="dropdown-item small" href="notifications.php">View all selections</a>
                                    <button id="clearAllNotifs" class="btn btn-sm btn-outline-secondary">Clear All</button>
                                </li>
                            <?php else: ?>
                                <li class="px-3 py-2 text-muted">No recent selections of your products</li>
                            <?php endif; ?>
                        </ul>
                    </div>
                </div>

                <!-- Welcome Alert -->
                <div class="alert alert-info">
                    <i class="fas fa-store me-2"></i>
                    Welcome to your store dashboard, <strong><?php echo $user['name']; ?></strong>!
                    Manage your products and track your components here.
                </div>

                <!-- Statistics -->
                <div class="row mb-4">
                    <div class="col-md-6 mb-3">
                        <div class="stat-card products">
                            <div class="d-flex justify-content-between align-items-center">
                                <div>
                                    <h4 class="fw-bold"><?php echo $total_products; ?></h4>
                                    <p class="text-muted mb-0">Total Products</p>
                                </div>
                                <div class="text-danger">
                                    <i class="fas fa-microchip fa-2x"></i>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-6 mb-3">
                        <div class="stat-card">
                            <div class="d-flex justify-content-between align-items-center">
                                <div>
                                    <h4 class="fw-bold"><?php echo date('M d, Y', strtotime($user['created_at'])); ?>
                                    </h4>
                                    <p class="text-muted mb-0">Member Since</p>
                                </div>
                                <div class="text-info">
                                    <i class="fas fa-calendar-alt fa-2x"></i>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Recent Activity -->
                <div class="row">
                    <div class="col-lg-8">
                        <div class="card">
                            <div class="card-header d-flex justify-content-between align-items-center">
                                <h5 class="card-title mb-0">Recent Products</h5>
                                <a href="my_products.php" class="btn btn-sm btn-outline-primary">View All</a>
                            </div>
                            <div class="card-body">
                                <div class="table-responsive">
                                    <table class="table table-hover align-middle">
                                        <thead>
                                            <tr>
                                                <th>Product Name</th>
                                                <th>Category</th>
                                                <th>Brand</th>
                                                <th>Price</th>
                                                <th>Stock</th>
                                                <th>Actions</th>
                                            </tr>
                                        </thead>
                                        </thead>
                                        <tbody>
                                            <?php if ($recent_products_query && mysqli_num_rows($recent_products_query) > 0): ?>
                                                <?php while ($product = mysqli_fetch_assoc($recent_products_query)): ?>
                                                    <tr>
                                                        <td>
                                                            <div class="d-flex align-items-center">
                                                                <?php if (!empty($product['image'])): ?>
                                                                    <img src="<?php echo htmlspecialchars($product['image']); ?>"
                                                                        alt="<?php echo htmlspecialchars($product['name']); ?>"
                                                                        class="me-2"
                                                                        style="width: 40px; height: 40px; object-fit: cover; border-radius: 4px;">
                                                                <?php else: ?>
                                                                    <div class="no-image-placeholder me-2"
                                                                        style="width: 40px; height: 40px; background: #eee; border-radius: 4px; display: flex; align-items: center; justify-content: center;">
                                                                        <i class="fas fa-image text-muted"></i>
                                                                    </div>
                                                                <?php endif; ?>
                                                                <div>
                                                                    <?php echo htmlspecialchars($product['name']); ?>
                                                                </div>
                                                            </div>
                                                        </td>
                                                        <td><?php echo htmlspecialchars($product['category']); ?></td>
                                                        <td><?php echo htmlspecialchars($product['brand']); ?></td>
                                                        <td>$<?php echo number_format($product['price'], 2); ?></td>
                                                        <td>
                                                            <span
                                                                class="badge bg-<?php echo ($product['stock'] > 0) ? 'success' : 'danger'; ?>">
                                                                <?php echo $product['stock']; ?> units
                                                            </span>
                                                        </td>
                                                        <td><?php echo date('M d, Y', strtotime($product['created_at'])); ?>
                                                        </td>
                                                    </tr>
                                                <?php endwhile; ?>
                                            <?php else: ?>
                                                <tr>
                                                    <td colspan="6" class="text-center text-muted py-4">
                                                        <i class="fas fa-box fa-2x mb-3 d-block"></i>
                                                        <p class="mb-1">No products added yet</p>
                                                        <small>Visit <a href="my_products.php">My Products</a> to add your
                                                            first product.</small>
                                                    </td>
                                                </tr>
                                            <?php endif; ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-lg-4">
                        <div class="card">
                            <div class="card-header bg-light">
                                <h5 class="card-title mb-0">
                                    <i class="fas fa-store me-2"></i>Store Information
                                </h5>
                            </div>
                            <div class="card-body">
                                <!-- Store Info -->
                                <div class="store-info">
                                    <div class="mb-3">
                                        <div class="d-flex align-items-center mb-2">
                                            <div class="avatar me-3"
                                                style="width: 64px; height: 64px; font-size: 24px;">
                                                <?php echo strtoupper(substr($user['store_name'], 0, 1)); ?>
                                            </div>
                                            <div>
                                                <h6 class="mb-1"><?php echo htmlspecialchars($user['store_name']); ?>
                                                </h6>
                                                <span class="badge bg-success">Verified Store Owner</span>
                                            </div>
                                        </div>
                                    </div>

                                    <div class="info-list">
                                        <div class="mb-2">
                                            <i class="fas fa-envelope me-2 text-muted"></i>
                                            <strong>Email:</strong><br>
                                            <span class="ms-4"><?php echo htmlspecialchars($user['email']); ?></span>
                                        </div>

                                        <?php if (!empty($user['phone'])): ?>
                                            <div class="mb-2">
                                                <i class="fas fa-phone me-2 text-muted"></i>
                                                <strong>Phone:</strong><br>
                                                <span class="ms-4"><?php echo htmlspecialchars($user['phone']); ?></span>
                                            </div>
                                        <?php endif; ?>

                                        <?php if (!empty($user['address'])): ?>
                                            <div class="mb-2">
                                                <i class="fas fa-map-marker-alt me-2 text-muted"></i>
                                                <strong>Address:</strong><br>
                                                <span
                                                    class="ms-4"><?php echo nl2br(htmlspecialchars($user['address'])); ?></span>
                                            </div>
                                        <?php endif; ?>

                                        <div class="mb-2">
                                            <i class="fas fa-calendar-alt me-2 text-muted"></i>
                                            <strong>Member since:</strong><br>
                                            <span
                                                class="ms-4"><?php echo date('F Y', strtotime($user['created_at'])); ?></span>
                                        </div>
                                    </div>

                                    <hr>

                                    <div class="text-center mt-3">
                                        <a href="store_settings.php" class="btn btn-outline-primary btn-sm">
                                            <i class="fas fa-edit me-1"></i>Edit Store Profile
                                        </a>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </main>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Hide the notification count badge when the bell is clicked
        document.addEventListener('DOMContentLoaded', function () {
            var btn = document.getElementById('notifButton');
            var badge = document.getElementById('notifBadge');
            if (btn && badge) {
                btn.addEventListener('click', function () {
                    // hide visually
                    badge.style.display = 'none';
                    // remove from accessibility tree
                    badge.setAttribute('aria-hidden', 'true');
                });
            }
        });
    </script>
</body>

</html>