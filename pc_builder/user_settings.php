<?php
// user_settings.php - Regular user profile settings
session_start();
include('db_connect.php');

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit();
}

$user_id = intval($_SESSION['user_id']);
$msg = '';

// Fetch user data
$stmt = mysqli_prepare($conn, "SELECT id, name, email, phone, address FROM users WHERE id = ? LIMIT 1");
mysqli_stmt_bind_param($stmt, 'i', $user_id);
mysqli_stmt_execute($stmt);
$res = mysqli_stmt_get_result($stmt);
$user = mysqli_fetch_assoc($res) ?: [];
mysqli_stmt_close($stmt);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_user'])) {
    $name = isset($_POST['name']) ? trim($_POST['name']) : '';
    $phone = isset($_POST['phone']) ? trim($_POST['phone']) : '';
    $address = isset($_POST['address']) ? trim($_POST['address']) : '';

    $upd = mysqli_prepare($conn, "UPDATE users SET name = ?, phone = ?, address = ? WHERE id = ?");
    mysqli_stmt_bind_param($upd, 'sssi', $name, $phone, $address, $user_id);
    if (mysqli_stmt_execute($upd)) {
        $msg = 'Profile updated.';
    } else {
        $msg = 'Failed to update profile.';
    }
    mysqli_stmt_close($upd);

    // refresh
    $stmt2 = mysqli_prepare($conn, "SELECT id, name, email, phone, address FROM users WHERE id = ? LIMIT 1");
    mysqli_stmt_bind_param($stmt2, 'i', $user_id);
    mysqli_stmt_execute($stmt2);
    $res2 = mysqli_stmt_get_result($stmt2);
    $user = mysqli_fetch_assoc($res2) ?: [];
    mysqli_stmt_close($stmt2);
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>My Settings | PC Builder</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body {
            background: linear-gradient(135deg, #181c24 0%, #232837 100%);
            color: #f8f9fa;
            min-height: 100vh;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }

        /* Sidebar Styling - Matching Browse Components */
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

        .main-content {
            margin-left: 250px;
            padding: 2.5rem 3vw 2rem 3vw;
            min-height: 100vh;
        }

        .card.settings-card {
            background: rgba(255,255,255,0.06);
            border: none;
            color: #f8f9fa;
            box-shadow: 0 6px 18px rgba(0,0,0,0.4);
        }

        .btn-primary {
            background: linear-gradient(135deg, #007bff, #0056b3);
            border: none;
            padding: 10px 20px;
            border-radius: 8px;
            font-weight: 600;
            transition: all 0.3s ease;
        }

        .btn-primary:hover { transform: translateY(-2px); }

        @media (max-width: 768px) {
            .sidebar { position: relative; width:100%; height:auto; }
            .main-content { margin-left: 0; }
        }
    </style>
</head>
<body>
    <!-- Sidebar -->
    <div class="sidebar">
        <div class="mb-4 text-center">
            <img src="images/cpu.png" alt="Logo" style="width:48px; height:48px; object-fit: contain; filter: brightness(0) invert(1);">
            <div class="fw-bold text-primary mt-2" style="font-size: 1.1rem;">PC BUILDER</div>
        </div>
        <nav class="nav flex-column">
            <a class="nav-link" href="browse_components.php"><i class="fas fa-home"></i> Homepage</a>
            <a class="nav-link" href="build_pc.php"><i class="fas fa-tools"></i> Build PC</a>
            <a class="nav-link active" href="user_settings.php"><i class="fas fa-cog"></i> Settings</a>
            <!-- Logout available in Settings -->
        </nav>

        <div class="mt-4 pt-3 border-top text-center">
            <div class="fw-semibold mb-1"><?php echo htmlspecialchars($user['name'] ?? $_SESSION['user_name'] ?? ''); ?></div>
            <div class="text-muted small mb-2">User</div>
            <a href="logout.php" id="logoutBtn" class="btn btn-outline-light btn-sm w-100"><i class="fas fa-sign-out-alt me-1"></i> Logout</a>
        </div>
    </div>

    <!-- Main Content -->
    <div class="main-content">
        <div class="row mb-4">
            <div class="col-12">
                <h2 class="mb-3">My Settings</h2>
            </div>
        </div>

    <?php if ($msg): ?><div class="alert alert-success text-white bg-success bg-opacity-10 border-0"><?php echo htmlspecialchars($msg); ?></div><?php endif; ?>

        <div class="row">
            <div class="col-lg-8">
                <div class="card settings-card mb-4"><div class="card-body">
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
                        <button type="submit" name="save_user" class="btn btn-primary">Save Changes</button>
                    </form>
                </div></div>
            </div>
            <div class="col-lg-4">
                <div class="card settings-card mb-4"><div class="card-body text-center">
                    <div class="mb-3">
                        <div style="width:80px;height:80px;border-radius:50%;margin:0 auto;background:#007bff;display:flex;align-items:center;justify-content:center;font-size:28px;color:#fff;">
                            <?php echo strtoupper(substr($user['name'] ?? ($_SESSION['user_name'] ?? ''),0,1)); ?>
                        </div>
                    </div>
                    <h5 class="mb-1"><?php echo htmlspecialchars($user['name'] ?? ''); ?></h5>
                    <p class="text-muted small mb-3"><?php echo htmlspecialchars($user['email'] ?? ''); ?></p>
                    <?php if (!empty($_SESSION['user_role']) && $_SESSION['user_role'] === 'store_owner'): ?>
                        <a href="store_owner_dashboard.php" class="btn btn-primary w-100 mb-2"><i class="fas fa-store me-1"></i> Go to my store</a>
                    <?php endif; ?>
                    <a href="build_pc.php" class="btn btn-outline-primary w-100 mb-2"><i class="fas fa-tools me-1"></i>Start Build</a>
                    <a href="browse_components.php" class="btn btn-outline-primary w-100"><i class="fas fa-home me-1"></i>Browse Components</a>
                </div></div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            var logoutBtn = document.getElementById('logoutBtn');
            if (!logoutBtn) return;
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
        });
        // Show SweetAlert for server messages (e.g., profile updated)
        <?php if (!empty($msg)): ?>
        document.addEventListener('DOMContentLoaded', function () {
            Swal.fire({
                title: 'Success',
                text: <?php echo json_encode($msg); ?>,
                icon: 'success',
                confirmButtonText: 'OK'
            });
        });
        <?php endif; ?>
    </script>
</body>
</html>
