<?php
// store_settings.php - Store owner settings
session_start();
include('db_connect.php');

// Require store owner
if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] != 'store_owner') {
    header('Location: login.php');
    exit();
}

$user_id = intval($_SESSION['user_id']);
$msg = '';

// Detect optional columns (so page works if DB schema is missing store fields)
$has_store_name = false;
$has_store_location = false;
$colRes = mysqli_query($conn, "SHOW COLUMNS FROM `users` LIKE 'store_name'");
if ($colRes && mysqli_num_rows($colRes) > 0) $has_store_name = true;
$colRes = mysqli_query($conn, "SHOW COLUMNS FROM `users` LIKE 'store_location'");
if ($colRes && mysqli_num_rows($colRes) > 0) $has_store_location = true;

// Build select list dynamically
$selectCols = ['id', 'name', 'email', 'phone', 'address'];
if ($has_store_name) $selectCols[] = 'store_name';
if ($has_store_location) $selectCols[] = 'store_location';
$selectSql = implode(', ', $selectCols);

// Fetch current user data
$stmt = mysqli_prepare($conn, "SELECT $selectSql FROM users WHERE id = ? LIMIT 1");
mysqli_stmt_bind_param($stmt, 'i', $user_id);
mysqli_stmt_execute($stmt);
$res = mysqli_stmt_get_result($stmt);
$user = mysqli_fetch_assoc($res) ?: [];
mysqli_stmt_close($stmt);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_store'])) {
    $name = isset($_POST['name']) ? trim($_POST['name']) : '';
    $phone = isset($_POST['phone']) ? trim($_POST['phone']) : '';
    $address = isset($_POST['address']) ? trim($_POST['address']) : '';
    $store_name = isset($_POST['store_name']) ? trim($_POST['store_name']) : '';
    $store_location = isset($_POST['store_location']) ? trim($_POST['store_location']) : '';

    // Build UPDATE dynamically depending on which columns exist
    $updateCols = [];
    $params = [];
    $types = '';
    // always-updated fields
    $updateCols[] = 'name = ?'; $params[] = $name; $types .= 's';
    $updateCols[] = 'phone = ?'; $params[] = $phone; $types .= 's';
    $updateCols[] = 'address = ?'; $params[] = $address; $types .= 's';
    if ($has_store_name) { $updateCols[] = 'store_name = ?'; $params[] = $store_name; $types .= 's'; }
    if ($has_store_location) { $updateCols[] = 'store_location = ?'; $params[] = $store_location; $types .= 's'; }

    $updateSql = "UPDATE users SET " . implode(', ', $updateCols) . " WHERE id = ?";
    $params[] = $user_id; $types .= 'i';

    $upd = mysqli_prepare($conn, $updateSql);
    if ($upd) {
        // bind params dynamically
        $bind_names[] = $types;
        for ($i = 0; $i < count($params); $i++) {
            $bind_name = 'bind' . $i;
            $$bind_name = $params[$i];
            $bind_names[] = &$$bind_name;
        }
        call_user_func_array(array($upd, 'bind_param'), $bind_names);

        if (mysqli_stmt_execute($upd)) {
            $msg = 'Profile updated.';
        } else {
            $msg = 'Failed to update profile.';
        }
        mysqli_stmt_close($upd);
    } else {
        $msg = 'Failed to prepare update statement.';
    }

    // refresh user data
    $stmt2 = mysqli_prepare($conn, "SELECT $selectSql FROM users WHERE id = ? LIMIT 1");
    mysqli_stmt_bind_param($stmt2, 'i', $user_id);
    mysqli_stmt_execute($stmt2);
    $res2 = mysqli_stmt_get_result($stmt2);
    $user = mysqli_fetch_assoc($res2) ?: [];
    mysqli_stmt_close($stmt2);
}

// (Account deactivation removed) 

?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Store Settings | PC Builder</title>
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

        /* Main content styles */

        .component-image {
            width: 60px;
            height: 60px;
            object-fit: cover;
            border-radius: 5px;
        }

        .specs-badge {
            font-size: 0.75rem;
            margin-right: 5px;
            margin-bottom: 5px;
        }

        .form-section {
            background: white;
            border-radius: 10px;
            padding: 20px;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.1);
            margin-bottom: 20px;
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
        .main { padding: 1.5rem; }
    </style>
</head>
<body>
    <div class="container-fluid">
        <div class="row">
            <nav class="col-md-3 col-lg-2 d-md-block sidebar collapse p-3">
                <div class="position-sticky pt-3">
                    <div class="text-center mb-4">
                        <h4><i class="fas fa-store me-2"></i>My Store</h4>
                        <p class="text-muted">Store Owner Panel</p>
                    </div>
                    <ul class="nav flex-column mb-3">
                        <li class="nav-item"><a class="nav-link" href="store_owner_dashboard.php"><i class="fas fa-tachometer-alt me-2"></i>Dashboard</a></li>
                        <li class="nav-item"><a class="nav-link" href="my_products.php"><i class="fas fa-microchip me-2"></i>My Products</a></li>
                        <li class="nav-item"><a class="nav-link active" href="store_settings.php"><i class="fas fa-cog me-2"></i>Store Settings</a></li>
                    </ul>

                    <div class="mt-5 p-3 border-top">
                        <div class="d-flex align-items-center">
                            <div class="flex-shrink-0"><div class="avatar"><?php echo strtoupper(substr($user['name'] ?? '',0,1)); ?></div></div>
                            <div class="flex-grow-1 ms-3"><h6 class="mb-0"><?php echo htmlspecialchars($user['name'] ?? ''); ?></h6>
                            <small class="text-muted">Store Owner</small></div>
                        </div>
                        <a href="logout.php" id="logoutBtn" class="btn btn-outline-light btn-sm w-100 mt-3"><i class="fas fa-sign-out-alt me-1"></i>Logout</a>
                    </div>
                </div>
            </nav>

            <main class="col-md-9 ms-sm-auto col-lg-10 main">
                <div class="container-fluid">
                    <div class="d-flex justify-content-between align-items-center mb-4">
                        <h2>Store Settings</h2>
                        <div>
                            <a href="index.php" class="btn btn-outline-secondary">
                                <i class="fas fa-home me-1"></i> View Site Dashboard
                            </a>
                        </div>
                    </div>

                    <?php // server-side message will be shown via SweetAlert2 popup; removed inline bootstrap alert to avoid duplication. ?>

                    <div class="card mb-4"><div class="card-body">
                        <form method="post">
                            <div class="mb-3">
                                <label class="form-label">Name</label>
                                <input type="text" name="name" class="form-control" value="<?php echo htmlspecialchars($user['name'] ?? ''); ?>">
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Email (read-only)</label>
                                <input type="email" class="form-control" value="<?php echo htmlspecialchars($user['email'] ?? ''); ?>" readonly>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Phone</label>
                                <input type="text" name="phone" class="form-control" value="<?php echo htmlspecialchars($user['phone'] ?? ''); ?>">
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Address</label>
                                <textarea name="address" class="form-control"><?php echo htmlspecialchars($user['address'] ?? ''); ?></textarea>
                            </div>
                            <?php if ($has_store_name): ?>
                            <div class="mb-3">
                                <label class="form-label">Store Name</label>
                                <input type="text" name="store_name" class="form-control" value="<?php echo htmlspecialchars($user['store_name'] ?? ''); ?>">
                            </div>
                            <?php endif; ?>
                            <?php if ($has_store_location): ?>
                            <div class="mb-3">
                                <label class="form-label">Store Location</label>
                                <input type="text" name="store_location" class="form-control" value="<?php echo htmlspecialchars($user['store_location'] ?? ''); ?>">
                            </div>
                            <?php endif; ?>
                            <button type="submit" name="save_store" class="btn btn-primary">Save Changes</button>
                        </form>
                    </div></div>
                </div>
            </main>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script>
        // Expose server message to JS in a safe JSON-encoded form
        var serverMsg = <?php echo json_encode($msg ?? ''); ?>;
        // classify simple message types (you can extend mapping as needed)
        var serverMsgType = '';
        if (serverMsg) {
            serverMsgType = (serverMsg === 'Profile updated.' ? 'success' : 'info');
        }

        document.addEventListener('DOMContentLoaded', function () {
            var logoutBtn = document.getElementById('logoutBtn');
            if (logoutBtn) {
                logoutBtn.addEventListener('click', function (e) {
                    e.preventDefault();
                    var url = logoutBtn.getAttribute('href') || 'logout.php';
                    Swal.fire({
                        title: 'Logout',
                        text: 'Are you sure you want to logout?',
                        icon: 'warning',
                        showCancelButton: true,
                        confirmButtonText: 'Yes, logout',
                    }).then(function (res) { if (res.isConfirmed) window.location.href = url; });
                });
            }

            // If server returned a message after form submit, show SweetAlert popup
            if (serverMsg) {
                try {
                    Swal.fire({
                        icon: serverMsgType || 'info',
                        title: serverMsg,
                        timer: 2200,
                        showConfirmButton: false,
                        toast: false
                    });
                } catch (e) {
                    // if Swal fails for any reason, fall back to a standard alert
                    console.log('SweetAlert error', e);
                    alert(serverMsg);
                }
            }
        });
    </script>
</body>
</html>
