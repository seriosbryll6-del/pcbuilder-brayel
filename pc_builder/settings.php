<?php
// settings.php - Admin settings page
session_start();
include('db_connect.php');

// Require admin
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'admin') {
    header('Location: login.php');
    exit();
}

// Create settings table if needed
$create = "CREATE TABLE IF NOT EXISTS site_settings (
    skey VARCHAR(64) NOT NULL PRIMARY KEY,
    svalue TEXT,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
mysqli_query($conn, $create);

$message = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_settings'])) {
    $maintenance = isset($_POST['maintenance_mode']) && $_POST['maintenance_mode'] === '1' ? '1' : '0';
    $mmsg = isset($_POST['maintenance_message']) ? mysqli_real_escape_string($conn, $_POST['maintenance_message']) : '';

    // upsert maintenance_mode
    $sql1 = "INSERT INTO site_settings (skey, svalue) VALUES ('maintenance_mode', '" . mysqli_real_escape_string($conn, $maintenance) . "') ON DUPLICATE KEY UPDATE svalue = VALUES(svalue)";
    mysqli_query($conn, $sql1);

    // upsert maintenance_message
    $sql2 = "INSERT INTO site_settings (skey, svalue) VALUES ('maintenance_message', '" . mysqli_real_escape_string($conn, $mmsg) . "') ON DUPLICATE KEY UPDATE svalue = VALUES(svalue)";
    mysqli_query($conn, $sql2);

    $message = 'Settings saved.';
}

// Read current settings
$maintenance_mode = '0';
$maintenance_message = '';
$r = mysqli_query($conn, "SELECT svalue FROM site_settings WHERE skey = 'maintenance_mode' LIMIT 1");
if ($r && ($row = mysqli_fetch_assoc($r))) $maintenance_mode = $row['svalue'];
$r2 = mysqli_query($conn, "SELECT svalue FROM site_settings WHERE skey = 'maintenance_message' LIMIT 1");
if ($r2 && ($row2 = mysqli_fetch_assoc($r2))) $maintenance_message = $row2['svalue'];

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Settings | PC Builder Admin</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <style>
        body {
            overflow-x: hidden;
            background-color: #f8f9fa;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }

        .sidebar {
            position: fixed;
            top: 0;
            bottom: 0;
            left: 0;
            width: 280px;
            background: linear-gradient(180deg, #212529 0%, #1a1e21 100%);
            padding-top: 30px;
            box-shadow: 3px 0 10px rgba(0, 0, 0, 0.1);
            z-index: 1000;
        }

        .sidebar-header {
            padding: 0 20px 20px;
            border-bottom: 1px solid rgba(255, 255, 255, 0.1);
            margin-bottom: 20px;
        }

        .sidebar h4 {
            color: #fff;
            text-align: center;
            font-weight: 700;
            margin-bottom: 5px;
        }

        .sidebar .subtitle {
            color: #00aaff;
            text-align: center;
            font-size: 0.85rem;
            margin-bottom: 0;
        }

        .sidebar .nav-link {
            color: rgba(255, 255, 255, 0.75);
            padding: 0.9rem 1.5rem;
            border-left: 4px solid transparent;
            transition: all 0.3s ease;
            margin: 5px 15px;
            border-radius: 8px;
            display: flex;
            align-items: center;
        }

        .sidebar .nav-link i {
            width: 25px;
            font-size: 1.1rem;
            margin-right: 12px;
            text-align: center;
        }

        .sidebar .nav-link:hover {
            background: linear-gradient(90deg, rgba(13, 110, 253, 0.2) 0%, transparent 100%);
            color: #fff;
            border-left: 4px solid #0d6efd;
            transform: translateX(5px);
        }

        .sidebar .nav-link.active {
            background: linear-gradient(90deg, rgba(13, 110, 253, 0.25) 0%, transparent 100%);
            color: #fff;
            border-left: 4px solid #0d6efd;
            box-shadow: 0 4px 12px rgba(13, 110, 253, 0.2);
        }

        .sidebar .nav-item {
            margin-bottom: 8px;
        }

        .user-profile {
            padding: 20px;
            text-align: center;
            border-top: 1px solid rgba(255, 255, 255, 0.1);
            margin-top: auto;
        }

        .user-avatar {
            width: 60px;
            height: 60px;
            border-radius: 50%;
            background: linear-gradient(135deg, #00aaff, #0d6efd);
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 15px;
            color: white;
            font-size: 1.5rem;
            box-shadow: 0 4px 10px rgba(0, 170, 255, 0.3);
        }

        .user-info h6 {
            color: white;
            margin-bottom: 5px;
            font-weight: 600;
        }

        .user-info p {
            color: rgba(255, 255, 255, 0.6);
            font-size: 0.8rem;
            margin-bottom: 15px;
        }

        .main-content {
            margin-left: 280px;
            padding: 2rem;
            min-height: 100vh;
        }

        .table-card {
            background: #fff;
            border-radius: 12px;
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.08);
            border: none;
            overflow: hidden;
        }

        .card-header {
            background: linear-gradient(135deg, #f8f9fa 0%, #e9ecef 100%);
            border-bottom: 1px solid rgba(0, 0, 0, 0.05);
            padding: 1.25rem 1.5rem;
        }

        .stat-card {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border-radius: 12px;
            padding: 1.5rem;
            margin-bottom: 1.5rem;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.1);
            transition: transform 0.3s ease;
        }

        .stat-card:hover {
            transform: translateY(-5px);
        }

        .recent-activity {
            list-style: none;
            padding: 0;
            margin: 0;
        }

        .recent-activity li {
            padding: 1rem 0;
            border-bottom: 1px solid rgba(0, 0, 0, 0.05);
            display: flex;
            align-items: center;
        }

        .recent-activity li:last-child {
            border-bottom: none;
        }

        .activity-icon {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background: #e9ecef;
            display: flex;
            align-items: center;
            justify-content: center;
            margin-right: 1rem;
            color: #495057;
        }

        .activity-content {
            flex: 1;
        }

        .activity-title {
            font-weight: 600;
            margin-bottom: 0.25rem;
        }

        .activity-time {
            font-size: 0.85rem;
            color: #6c757d;
        }

        @media (max-width: 768px) {
            .sidebar {
                width: 100%;
                height: auto;
                position: relative;
            }

            .main-content {
                margin-left: 0;
            }
        }
    </style>
</head>
<body>
    <div class="sidebar d-flex flex-column">
        <div class="sidebar-header">
            <h4>PC Builder</h4>
            <p class="subtitle">Admin Dashboard</p>
        </div>

        <ul class="nav flex-column flex-grow-1">
            <li class="nav-item">
                <a class="nav-link" href="dashboard.php">
                    <i class="fas fa-tachometer-alt"></i> Dashboard
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link" href="manage_users.php">
                    <i class="fas fa-users"></i> Manage Users
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link" href="manage_components.php">
                    <i class="fas fa-microchip"></i> PC Components
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link" href="reviews.php">
                    <i class="fas fa-comments"></i> Reviews
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link active" href="settings.php">
                    <i class="fas fa-cog"></i> Settings
                </a>
            </li>
        </ul>

        <!-- User Profile Section -->
        <div class="user-profile">
            <div class="user-avatar">
                <i class="fas fa-user-shield"></i>
            </div>
            <div class="user-info">
                <h6><?php echo htmlspecialchars($_SESSION['user_name'] ?? 'Admin User'); ?></h6>
                <p>System Administrator</p>
            </div>
            <a id="logoutBtn" class="nav-link text-danger" href="logout.php" style="justify-content: center; margin: 0;">
                <i class="fas fa-sign-out-alt"></i> Logout
            </a>
        </div>
    </div>

    <main class="main-content">
        <div class="container-fluid">
            <div class="d-flex justify-content-between align-items-center mb-4">
                <h2 class="fw-bold text-dark">Site Settings</h2>
                <div>
                    <a class="btn btn-secondary" href="dashboard.php"><i class="fas fa-arrow-left me-2"></i>Back</a>
                </div>
            </div>

            <?php if ($message): ?>
                <div class="alert alert-success"><?php echo htmlspecialchars($message); ?></div>
            <?php endif; ?>

            <div class="card mb-4">
                <div class="card-body">
                    <form method="post">
                        <div class="mb-3 form-check form-switch">
                            <input class="form-check-input" type="checkbox" id="maintenance_mode" name="maintenance_mode" value="1" <?php echo ($maintenance_mode === '1') ? 'checked' : ''; ?>>
                            <label class="form-check-label" for="maintenance_mode">Enable Maintenance Mode</label>
                        </div>

                        <div class="mb-3">
                            <label for="maintenance_message" class="form-label">Maintenance Message (shown to visitors)</label>
                            <textarea id="maintenance_message" name="maintenance_message" class="form-control" rows="4"><?php echo htmlspecialchars($maintenance_message); ?></textarea>
                        </div>

                        <button type="submit" name="save_settings" class="btn btn-primary">Save Settings</button>
                    </form>
                </div>
            </div>

            <div class="card">
                <div class="card-body">
                    <h5>Quick Actions</h5>
                    <p class="small text-muted">Use these to quickly navigate or perform common admin tasks.</p>
                    <div class="d-flex gap-2">
                        <a href="manage_users.php" class="btn btn-outline-primary"><i class="fas fa-users me-2"></i>Manage Users</a>
                        <a href="manage_components.php" class="btn btn-outline-primary"><i class="fas fa-microchip me-2"></i>Manage Components</a>
                        <a href="reviews.php" class="btn btn-outline-primary"><i class="fas fa-comments me-2"></i>Reviews</a>
                    </div>
                </div>
            </div>
        </div>
    </main>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <!-- SweetAlert2 for nicer confirmations -->
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            var logoutBtn = document.getElementById('logoutBtn');
            if (!logoutBtn) return;
            logoutBtn.addEventListener('click', function (e) {
                e.preventDefault();
                var logoutUrl = logoutBtn.getAttribute('href') || logoutBtn.getAttribute('data-logout-url') || 'logout.php';
                if (typeof Swal === 'undefined') {
                    if (confirm('Are you sure you want to logout?')) window.location.href = logoutUrl;
                    return;
                }
                Swal.fire({
                    title: 'Are you sure you want to logout?',
                    text: "You'll be returned to the login page.",
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonColor: '#3085d6',
                    cancelButtonColor: '#d33',
                    confirmButtonText: 'Yes, logout'
                }).then(function (result) {
                    if (result.isConfirmed) {
                        window.location.href = logoutUrl;
                    }
                });
            });
        });
    </script>
</body>
</html>
