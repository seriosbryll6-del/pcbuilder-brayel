<?php
include('db_connect.php');
session_start();

// Check if user is admin
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] != 'admin') {
    header('Location: login.php');
    exit();
}

// Handle verification actions
if (isset($_GET['action']) && isset($_GET['id'])) {
    $user_id = intval($_GET['id']);
    $action = $_GET['action'];

    if ($action == 'verify') {
        mysqli_query($conn, "UPDATE users SET government_id_verified = 'verified' WHERE id = $user_id");
        $_SESSION['success'] = "Store owner verified successfully!";
        // create store_notifications table if not exists and insert a verification notification for the owner
        $create_notif = "CREATE TABLE IF NOT EXISTS store_notifications (
            id INT AUTO_INCREMENT PRIMARY KEY,
            owner_id INT NOT NULL,
            component_id INT NOT NULL,
            buyer_id INT DEFAULT NULL,
            type VARCHAR(64) DEFAULT 'out_of_stock',
            message TEXT,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            seen TINYINT(1) DEFAULT 0
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
        mysqli_query($conn, $create_notif);

        $msg = mysqli_real_escape_string($conn, "Your store account has been verified by the admin.");
        // component_id is set to 0 for system notifications with no specific component
        $ins_sql = "INSERT INTO store_notifications (owner_id, component_id, buyer_id, type, message) VALUES (" . intval($user_id) . ", 0, NULL, 'verified', '" . $msg . "')";
        mysqli_query($conn, $ins_sql);
    } elseif ($action == 'reject') {
        mysqli_query($conn, "UPDATE users SET government_id_verified = 'rejected' WHERE id = $user_id");
        $_SESSION['success'] = "Store owner verification rejected!";
        // notify the owner that verification was rejected
        $create_notif = "CREATE TABLE IF NOT EXISTS store_notifications (
            id INT AUTO_INCREMENT PRIMARY KEY,
            owner_id INT NOT NULL,
            component_id INT NOT NULL,
            buyer_id INT DEFAULT NULL,
            type VARCHAR(64) DEFAULT 'out_of_stock',
            message TEXT,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            seen TINYINT(1) DEFAULT 0
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
        mysqli_query($conn, $create_notif);
        $msg = mysqli_real_escape_string($conn, "We're sorry — your store verification was rejected. Please review your submitted documents and try again.");
        $ins_sql = "INSERT INTO store_notifications (owner_id, component_id, buyer_id, type, message) VALUES (" . intval($user_id) . ", 0, NULL, 'rejected', '" . $msg . "')";
        mysqli_query($conn, $ins_sql);
    } elseif ($action == 'pending') {
        mysqli_query($conn, "UPDATE users SET government_id_verified = 'pending' WHERE id = $user_id");
        $_SESSION['success'] = "Store owner verification set to pending!";
    } elseif ($action == 'toggle_status') {
        // Get current status
        $stmt = mysqli_prepare($conn, "SELECT status FROM users WHERE id = ?");
        mysqli_stmt_bind_param($stmt, "i", $user_id);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        $user = mysqli_fetch_assoc($result);
        mysqli_stmt_close($stmt);

        // Determine new status
        $new_status = ($user['status'] == 'active' || !$user['status']) ? 'inactive' : 'active';

        // Update status with prepared statement
        $update_stmt = mysqli_prepare($conn, "UPDATE users SET status = ? WHERE id = ?");
        mysqli_stmt_bind_param($update_stmt, "si", $new_status, $user_id);
        mysqli_stmt_execute($update_stmt);
        mysqli_stmt_close($update_stmt);

        $_SESSION['success'] = "User status has been changed to " . ucfirst($new_status) . "!";
    }

    header('Location: manage_users.php');
    exit();
}

// AJAX endpoints for fetching and updating a user (used by Edit modal)
if (isset($_REQUEST['ajax']) && $_REQUEST['ajax'] == '1') {
    header('Content-Type: application/json');
    $act = isset($_REQUEST['act']) ? $_REQUEST['act'] : '';
    if ($act === 'get_user' && isset($_GET['id'])) {
        $uid = intval($_GET['id']);
        // include government_id and created_at for view modal
        $stmt = mysqli_prepare($conn, "SELECT id, name, email, role, status, government_id_verified, government_id, created_at FROM users WHERE id = ? LIMIT 1");
        mysqli_stmt_bind_param($stmt, 'i', $uid);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        $user = mysqli_fetch_assoc($res);
        mysqli_stmt_close($stmt);
        if ($user)
            echo json_encode(['success' => true, 'user' => $user]);
        else
            echo json_encode(['success' => false, 'error' => 'User not found']);
        exit();
    }
    if ($act === 'update_user' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        // expected POST: id, name, email, role, status, government_id_verified
        $uid = isset($_POST['id']) ? intval($_POST['id']) : 0;
        $name = isset($_POST['name']) ? trim($_POST['name']) : '';
        $email = isset($_POST['email']) ? trim($_POST['email']) : '';
        $role = isset($_POST['role']) ? trim($_POST['role']) : '';
        $status = isset($_POST['status']) ? trim($_POST['status']) : '';
        $gov = isset($_POST['government_id_verified']) ? trim($_POST['government_id_verified']) : null;

        if ($uid <= 0) {
            echo json_encode(['success' => false, 'error' => 'Invalid user id']);
            exit();
        }

        $fields = [];
        $types = '';
        $params = [];

        if ($name !== '') {
            $fields[] = 'name = ?';
            $types .= 's';
            $params[] = $name;
        }
        if ($email !== '') {
            $fields[] = 'email = ?';
            $types .= 's';
            $params[] = $email;
        }
        if ($role !== '') {
            $fields[] = 'role = ?';
            $types .= 's';
            $params[] = $role;
        }
        if ($status !== '') {
            $fields[] = 'status = ?';
            $types .= 's';
            $params[] = $status;
        }
        if ($gov !== null) {
            $fields[] = 'government_id_verified = ?';
            $types .= 's';
            $params[] = $gov;
        }

        if (empty($fields)) {
            echo json_encode(['success' => false, 'error' => 'No fields to update']);
            exit();
        }

        $types .= 'i';
        $params[] = $uid;
        $sql = "UPDATE users SET " . implode(', ', $fields) . " WHERE id = ?";
        $stmt = mysqli_prepare($conn, $sql);
        if ($stmt) {
            // bind dynamically
            $bind_names[] = $types;
            for ($i = 0; $i < count($params); $i++) {
                $bind_name = 'bind' . $i;
                $$bind_name = $params[$i];
                $bind_names[] = &$$bind_name;
            }
            call_user_func_array(array($stmt, 'bind_param'), $bind_names);
            $ok = mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);
            if ($ok) {
                echo json_encode(['success' => true, 'message' => 'User updated']);
            } else {
                echo json_encode(['success' => false, 'error' => 'Update failed']);
            }
        } else {
            echo json_encode(['success' => false, 'error' => 'Failed to prepare statement']);
        }
        exit();
    }
    echo json_encode(['success' => false, 'error' => 'Invalid AJAX request']);
    exit();
}

// Initialize search and sort variables
$search = isset($_GET['search']) ? mysqli_real_escape_string($conn, $_GET['search']) : '';
$sort = isset($_GET['sort']) ? mysqli_real_escape_string($conn, $_GET['sort']) : 'role';
$order = isset($_GET['order']) ? mysqli_real_escape_string($conn, $_GET['order']) : 'ASC';

// Filters
$role_filter = isset($_GET['role']) ? mysqli_real_escape_string($conn, $_GET['role']) : '';
$status_filter = isset($_GET['status']) ? mysqli_real_escape_string($conn, $_GET['status']) : '';
$verification_filter = isset($_GET['verification']) ? mysqli_real_escape_string($conn, $_GET['verification']) : '';

// Validate sort column to prevent SQL injection
$allowed_sort_columns = ['id', 'name', 'email', 'role', 'created_at', 'last_login', 'status', 'government_id_verified'];
if (!in_array($sort, $allowed_sort_columns)) {
    $sort = 'id';
}

// Validate order
$order = strtoupper($order) === 'DESC' ? 'DESC' : 'ASC';

// Pagination settings (allow admin to choose page size)
$allowed_per_page = [5, 10, 20];
$items_per_page = isset($_GET['per_page']) ? intval($_GET['per_page']) : 10;
if (!in_array($items_per_page, $allowed_per_page)) {
    $items_per_page = 10;
}

$page = isset($_GET['page']) ? (int) $_GET['page'] : 1;
$offset = ($page - 1) * $items_per_page;

// Build the query
$count_sql = "SELECT COUNT(*) as total FROM users WHERE 1=1";
$sql = "SELECT * FROM users WHERE 1=1";

if (!empty($search)) {
    $sql .= " AND (name LIKE '%$search%' OR 
                   email LIKE '%$search%' OR 
                   role LIKE '%$search%' OR 
                   status LIKE '%$search%' OR
                   government_id_verified LIKE '%$search%')";
}

// Apply role/status/verification filters
if (!empty($role_filter)) {
    $sql .= " AND role = '$role_filter'";
}
if (!empty($status_filter)) {
    $sql .= " AND status = '$status_filter'";
}
if (!empty($verification_filter)) {
    $sql .= " AND government_id_verified = '$verification_filter'";
}

// Add search conditions to count query if search is present
if (!empty($search)) {
    $count_sql .= " AND (name LIKE '%$search%' OR 
                        email LIKE '%$search%' OR 
                        role LIKE '%$search%' OR 
                        status LIKE '%$search%' OR
                        government_id_verified LIKE '%$search%')";
}

// Apply role/status/verification filters to count query
if (!empty($role_filter)) {
    $count_sql .= " AND role = '$role_filter'";
}
if (!empty($status_filter)) {
    $count_sql .= " AND status = '$status_filter'";
}
if (!empty($verification_filter)) {
    $count_sql .= " AND government_id_verified = '$verification_filter'";
}

// Get total records for pagination
$total_result = mysqli_query($conn, $count_sql);
$total_records = mysqli_fetch_assoc($total_result)['total'];
$total_pages = ceil($total_records / $items_per_page);
$page = min(max(1, $page), max(1, $total_pages)); // Ensure page is within valid range

// Add order by and pagination to the main query
if ($sort === 'role') {
    // Custom ordering for roles: admin first, then store_owner, then user
    $sql .= " ORDER BY FIELD(role, 'admin', 'store_owner', 'user') " . $order;
} else {
    $sql .= " ORDER BY $sort $order";
}
$sql .= " LIMIT $items_per_page OFFSET $offset";

$result = mysqli_query($conn, $sql);

// Get total users count for statistics (from total count query)
$total_users = $total_records;
$admin_count = mysqli_num_rows(mysqli_query($conn, "SELECT * FROM users WHERE role='admin'"));
$store_owner_count = mysqli_num_rows(mysqli_query($conn, "SELECT * FROM users WHERE role='store_owner'"));
$user_count = mysqli_num_rows(mysqli_query($conn, "SELECT * FROM users WHERE role='user'"));

// Get verification statistics
$pending_verification = mysqli_num_rows(mysqli_query($conn, "SELECT * FROM users WHERE role='store_owner' AND government_id_verified = 'pending'"));
$verified_store_owners = mysqli_num_rows(mysqli_query($conn, "SELECT * FROM users WHERE role='store_owner' AND government_id_verified = 'verified'"));
$rejected_store_owners = mysqli_num_rows(mysqli_query($conn, "SELECT * FROM users WHERE role='store_owner' AND government_id_verified = 'rejected'"));
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Users | PC Builder Admin</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link href="https://cdn.datatables.net/1.11.5/css/dataTables.bootstrap5.min.css" rel="stylesheet">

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

        .stats-card {
            background: white;
            border-radius: 12px;
            padding: 1.5rem;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.05);
            border-left: 4px solid #0d6efd;
        }

        .stats-card.admin {
            border-left-color: #dc3545;
        }

        .stats-card.store-owner {
            border-left-color: #fd7e14;
        }

        .stats-card.user {
            border-left-color: #198754;
        }

        .stats-card.pending {
            border-left-color: #ffc107;
        }

        .stats-card.verified {
            border-left-color: #198754;
        }

        .stats-card.rejected {
            border-left-color: #dc3545;
        }

        .search-box {
            max-width: 400px;
        }

        .sortable {
            cursor: pointer;
            user-select: none;
        }

        .sortable:hover {
            background-color: rgba(0, 0, 0, 0.03);
        }

        .badge-role-admin {
            background-color: #dc3545;
        }

        .badge-role-store_owner {
            background-color: #fd7e14;
        }

        .badge-role-user {
            background-color: #198754;
        }

        .badge-status-active {
            background-color: #198754;
            color: white;
            font-weight: 600;
            padding: 0.5em 0.85em;
        }

        .badge-status-inactive {
            background-color: #dc3545;
            color: white;
            font-weight: 600;
            padding: 0.5em 0.85em;
        }

        .badge-verified-pending {
            background-color: #ffc107;
            color: #000;
        }

        .badge-verified-verified {
            background-color: #198754;
        }

        .badge-verified-rejected {
            background-color: #dc3545;
        }

        .verification-actions {
            display: flex;
            gap: 5px;
            flex-wrap: wrap;
        }

        .government-id-preview {
            width: 80px;
            height: 60px;
            object-fit: cover;
            cursor: pointer;
            border: 1px solid #dee2e6;
            border-radius: 4px;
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

        /* Make the statistics cards align and be equal-height */
        .stats-row>[class*="col-"] {
            display: flex;
            align-items: stretch;
        }

        .stats-card {
            display: flex;
            align-items: center;
            justify-content: space-between;
            width: 100%;
            padding: 1.25rem;
            height: 100%;
        }

        .stats-card .stat-number {
            font-size: 1.75rem;
            line-height: 1;
        }

        /* Filter controls alignment */
        .filter-controls {
            gap: 8px;
            width: 100%;
            display: flex;
            align-items: center;
            flex-wrap: wrap;
        }

        .filter-controls .input-group,
        .filter-controls .form-select,
        .filter-controls .form-control,
        .filter-controls .btn {
            height: 38px;
            /* consistent control height */
        }

        .filter-controls .input-group .form-control {
            height: 38px;
        }

        /* Make selects a bit tighter */
        .filter-controls .form-select {
            padding-top: 4px;
            padding-bottom: 4px;
        }

        /* Keep filter section on one line and allow horizontal scroll on small screens */
        .filter-row {
            display: flex;
            gap: 0.75rem;
            align-items: flex-end;
            flex-wrap: nowrap;
            overflow-x: auto;
            padding-bottom: 0.25rem;
        }

        .filter-group {
            flex: 0 0 auto;
            min-width: 160px;
        }

        .filter-actions {
            flex: 0 0 auto;
            display: flex;
            gap: 0.5rem;
            align-items: center;
        }
    </style>
</head>

<body>
    <!-- Sidebar -->
    <div class="sidebar d-flex flex-column">
        <div class="sidebar-header">
            <h4>PC Builder </h4>
            <p class="subtitle">Admin Dashboard</p>
        </div>

        <ul class="nav flex-column flex-grow-1">
            <li class="nav-item">
                <a class="nav-link" href="dashboard.php">
                    <i class="fas fa-tachometer-alt"></i> Dashboard
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link active" href="manage_users.php">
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
                <a class="nav-link" href="settings.php">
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
                <h6><?php echo $_SESSION['user_name'] ?? 'Admin User'; ?></h6>
                <p>System Administrator</p>
            </div>
            <!-- Logout moved to Settings page -->
        </div>
    </div>

    <!-- Main Content -->
    <main class="main-content">
        <div class="container-fluid">
            <!-- Success Message -->
            <?php if (isset($_SESSION['success'])): ?>
                <div class="alert alert-success alert-dismissible fade show" role="alert">
                    <?php echo $_SESSION['success'];
                    unset($_SESSION['success']); ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>

            <div class="d-flex justify-content-between align-items-center mb-4">
                <h2 class="fw-bold text-dark">Manage Users</h2>
                <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addUserModal">
                    <i class="fas fa-plus me-2"></i> Add New User
                </button>
            </div>

            <!-- Statistics Cards -->
            <div class="row mb-4 stats-row">
                <div class="col-xl-2 col-md-4 mb-3">
                    <div class="stats-card">
                        <div class="d-flex justify-content-between align-items-center">
                            <div>
                                <h4 class="fw-bold"><?php echo $total_users; ?></h4>
                                <p class="text-muted mb-0">Total Users</p>
                            </div>
                            <div class="text-primary">
                                <i class="fas fa-users fa-2x"></i>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-xl-2 col-md-4 mb-3">
                    <div class="stats-card admin">
                        <div class="d-flex justify-content-between align-items-center">
                            <div>
                                <h4 class="fw-bold"><?php echo $admin_count; ?></h4>
                                <p class="text-muted mb-0">Administrators</p>
                            </div>
                            <div class="text-danger">
                                <i class="fas fa-user-shield fa-2x"></i>
                            </div>
                        </div>
                    </div>

                    <!-- Edit User Modal -->
                    <div class="modal fade" id="editUserModal" tabindex="-1">
                        <div class="modal-dialog modal-lg">
                            <div class="modal-content">
                                <div class="modal-header">
                                    <h5 class="modal-title">Edit User</h5>
                                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                </div>
                                <div class="modal-body">
                                    <form id="editUserForm">
                                        <input type="hidden" name="id" id="editUserId">
                                        <div class="row">
                                            <div class="col-md-6 mb-3">
                                                <label class="form-label">Full Name</label>
                                                <input type="text" class="form-control" name="name" id="editUserName"
                                                    required>
                                            </div>
                                            <div class="col-md-6 mb-3">
                                                <label class="form-label">Email</label>
                                                <input type="email" class="form-control" name="email" id="editUserEmail"
                                                    required>
                                            </div>
                                        </div>
                                        <div class="row">
                                            <div class="col-md-6 mb-3">
                                                <label class="form-label">Role</label>
                                                <select class="form-select" name="role" id="editUserRole" required>
                                                    <option value="user">User</option>
                                                    <option value="store_owner">Store Owner</option>
                                                    <option value="admin">Administrator</option>
                                                </select>
                                            </div>
                                            <div class="col-md-6 mb-3">
                                                <label class="form-label">Status</label>
                                                <select class="form-select" name="status" id="editUserStatus" required>
                                                    <option value="active">Active</option>
                                                    <option value="inactive">Inactive</option>
                                                    <option value="suspended">Suspended</option>
                                                </select>
                                            </div>
                                        </div>
                                        <div class="row">
                                            <div class="col-md-6 mb-3">
                                                <label class="form-label">Verification</label>
                                                <select class="form-select" name="government_id_verified"
                                                    id="editUserVerified">
                                                    <option value="pending">Pending</option>
                                                    <option value="verified">Verified</option>
                                                    <option value="rejected">Rejected</option>
                                                </select>
                                            </div>
                                        </div>
                                    </form>
                                    <div id="editUserAlert" class="alert d-none mt-2" role="alert"></div>
                                </div>
                                <div class="modal-footer">
                                    <button type="button" class="btn btn-secondary"
                                        data-bs-dismiss="modal">Close</button>
                                    <button type="button" id="saveEditUserBtn" class="btn btn-primary">Save
                                        Changes</button>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-xl-2 col-md-4 mb-3">
                    <div class="stats-card store-owner">
                        <div class="d-flex justify-content-between align-items-center">
                            <div>
                                <h4 class="fw-bold"><?php echo $store_owner_count; ?></h4>
                                <p class="text-muted mb-0">Store Owners</p>
                            </div>
                            <div class="text-warning">
                                <i class="fas fa-store fa-2x"></i>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-xl-2 col-md-4 mb-3">
                    <div class="stats-card user">
                        <div class="d-flex justify-content-between align-items-center">
                            <div>
                                <h4 class="fw-bold"><?php echo $user_count; ?></h4>
                                <p class="text-muted mb-0">Regular Users</p>
                            </div>
                            <div class="text-success">
                                <i class="fas fa-user fa-2x"></i>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-xl-2 col-md-4 mb-3">
                    <div class="stats-card pending">
                        <div class="d-flex justify-content-between align-items-center">
                            <div>
                                <h4 class="fw-bold"><?php echo $pending_verification; ?></h4>
                                <p class="text-muted mb-0">Pending Verification</p>
                            </div>
                            <div class="text-warning">
                                <i class="fas fa-clock fa-2x"></i>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-xl-2 col-md-4 mb-3">
                    <div class="stats-card verified">
                        <div class="d-flex justify-content-between align-items-center">
                            <div>
                                <h4 class="fw-bold"><?php echo $verified_store_owners; ?></h4>
                                <p class="text-muted mb-0">Verified Stores</p>
                            </div>
                            <div class="text-success">
                                <i class="fas fa-check-circle fa-2x"></i>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Search and Filter Section -->
            <div class="card table-card mb-4">
                <div class="card-header">
                    <div class="row align-items-center">
                        <div class="col-md-6">
                            <h5 class="card-title mb-0">User Management</h5>
                            <p class="text-muted mb-0">Manage users and verify store owners</p>
                        </div>
                        <div class="col-md-6">
                            <form method="GET" class="d-flex">
                                <div class="input-group search-box" style="max-width:420px;">
                                    <input type="text" class="form-control" name="search" placeholder="Search users..."
                                        value="<?php echo htmlspecialchars($search); ?>">
                                    <button class="btn btn-primary" type="submit">
                                        <i class="fas fa-search"></i>
                                    </button>
                                    <?php if (!empty($search) || !empty($role_filter) || !empty($status_filter) || !empty($verification_filter)): ?>
                                        <a href="manage_users.php" class="btn btn-outline-secondary">
                                            <i class="fas fa-times"></i>
                                        </a>
                                    <?php endif; ?>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Filter Section -->
            <div class="filter-section">
                <form method="GET" id="filterForm">


                    <div class="filter-row">
                        <div class="filter-group">
                            <label class="form-label fw-semibold">Role Filter</label>
                            <select class="form-select" name="role" id="roleFilter">
                                <option value="">All Roles</option>
                                <option value="admin" <?php echo ($role_filter == 'admin') ? 'selected' : ''; ?>>
                                    Administrator</option>
                                <option value="store_owner" <?php echo ($role_filter == 'store_owner') ? 'selected' : ''; ?>>Store Owner</option>
                                <option value="user" <?php echo ($role_filter == 'user') ? 'selected' : ''; ?>>User
                                </option>
                            </select>
                        </div>


                        <div class="filter-group">
                            <label class="form-label fw-semibold">Status Filter</label>
                            <select class="form-select" name="status" id="statusFilter">
                                <option value="">Any Status</option>
                                <option value="active" <?php echo ($status_filter == 'active') ? 'selected' : ''; ?>>
                                    Active</option>
                                <option value="inactive" <?php echo ($status_filter == 'inactive') ? 'selected' : ''; ?>>
                                    Inactive</option>
                                <option value="suspended" <?php echo ($status_filter == 'suspended') ? 'selected' : ''; ?>>Suspended</option>
                            </select>
                        </div>

                        <div class="filter-group">
                            <label class="form-label fw-semibold">Verification</label>
                            <select class="form-select" name="verification" id="verificationFilter">
                                <option value="">Any Verification</option>
                                <option value="pending" <?php echo ($verification_filter == 'pending') ? 'selected' : ''; ?>>Pending</option>
                                <option value="verified" <?php echo ($verification_filter == 'verified') ? 'selected' : ''; ?>>Verified</option>
                                <option value="rejected" <?php echo ($verification_filter == 'rejected') ? 'selected' : ''; ?>>Rejected</option>
                            </select>
                        </div>
                        <input type="hidden" name="search" value="<?php echo htmlspecialchars($search); ?>">
                        <input type="hidden" name="sort" value="<?php echo htmlspecialchars($sort); ?>">
                        <input type="hidden" name="order" value="<?php echo htmlspecialchars($order); ?>">
                        <div class="filter-group" style="min-width:120px;">
                            <label class="form-label fw-semibold">Show</label>
                            <select class="form-select" name="per_page" id="perPageSelectUsers"
                                onchange="document.getElementById('filterForm').submit()" style="max-width:120px;">
                                <option value="5" <?php echo ($items_per_page == 5) ? 'selected' : ''; ?>>5</option>
                                <option value="10" <?php echo ($items_per_page == 10) ? 'selected' : ''; ?>>10</option>
                                <option value="20" <?php echo ($items_per_page == 20) ? 'selected' : ''; ?>>20</option>
                            </select>
                        </div>

                        <div class="filter-actions">
                            <button type="submit" class="btn btn-primary">
                                <i class="fas fa-filter me-1"></i> Apply Filters
                            </button>
                            <a href="manage_users.php" class="btn btn-outline-secondary">
                                <i class="fas fa-redo me-1"></i> Reset
                            </a>
                        </div>

                    </div>
                </form>
            </div>

            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-hover">
                        <thead class="table-light">
                            <tr>
                                <th class="sortable" onclick="sortTable('id')">
                                    ID
                                    <?php if ($sort == 'id'): ?>
                                        <i class="fas fa-sort-<?php echo strtolower($order); ?>"></i>
                                    <?php else: ?>
                                        <i class="fas fa-sort"></i>
                                    <?php endif; ?>
                                </th>
                                <th class="sortable" onclick="sortTable('name')">
                                    Name
                                    <?php if ($sort == 'name'): ?>
                                        <i class="fas fa-sort-<?php echo strtolower($order); ?>"></i>
                                    <?php else: ?>
                                        <i class="fas fa-sort"></i>
                                    <?php endif; ?>
                                </th>
                                <th>Email</th>
                                <th class="sortable" onclick="sortTable('role')">
                                    Role
                                    <?php if ($sort == 'role'): ?>
                                        <i class="fas fa-sort-<?php echo strtolower($order); ?>"></i>
                                    <?php else: ?>
                                        <i class="fas fa-sort"></i>
                                    <?php endif; ?>
                                </th>
                                <th class="sortable" onclick="sortTable('status')">
                                    Status
                                    <?php if ($sort == 'status'): ?>
                                        <i class="fas fa-sort-<?php echo strtolower($order); ?>"></i>
                                    <?php else: ?>
                                        <i class="fas fa-sort"></i>
                                    <?php endif; ?>
                                </th>
                                <th>Verification</th>
                                <th>Government ID</th>
                                <th class="sortable" onclick="sortTable('created_at')">
                                    Created At
                                    <?php if ($sort == 'created_at'): ?>
                                        <i class="fas fa-sort-<?php echo strtolower($order); ?>"></i>
                                    <?php else: ?>
                                        <i class="fas fa-sort"></i>
                                    <?php endif; ?>
                                </th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (mysqli_num_rows($result) > 0): ?>
                                <?php while ($row = mysqli_fetch_assoc($result)): ?>
                                    <tr>
                                        <td><?php echo $row['id']; ?></td>
                                        <td>
                                            <div class="d-flex align-items-center">
                                                <div class="avatar-sm bg-primary rounded-circle d-flex align-items-center justify-content-center me-2"
                                                    style="width: 32px; height: 32px;">
                                                    <span
                                                        class="text-white fw-bold"><?php echo strtoupper(substr($row['name'], 0, 1)); ?></span>
                                                </div>
                                                <?php echo htmlspecialchars($row['name']); ?>
                                            </div>
                                        </td>
                                        <td><?php echo htmlspecialchars($row['email']); ?></td>
                                        <td>
                                            <span class="badge badge-role-<?php echo $row['role']; ?>">
                                                <?php
                                                $role_display = [
                                                    'admin' => 'Administrator',
                                                    'store_owner' => 'Store Owner',
                                                    'user' => 'User'
                                                ];
                                                echo $role_display[$row['role']] ?? ucfirst($row['role']);
                                                ?>
                                            </span>
                                        </td>
                                        <td>
                                            <span class="badge badge-status-<?php echo $row['status'] ?? 'active'; ?>">
                                                <?php echo ucfirst($row['status'] ?? 'active'); ?>
                                            </span>
                                        </td>
                                        <td>
                                            <?php if ($row['role'] == 'store_owner'): ?>
                                                <span
                                                    class="badge badge-verified-<?php echo $row['government_id_verified'] ?? 'pending'; ?>">
                                                    <?php echo ucfirst($row['government_id_verified'] ?? 'pending'); ?>
                                                </span>
                                            <?php else: ?>
                                                <span class="badge bg-secondary">N/A</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if ($row['role'] == 'store_owner' && !empty($row['government_id'])): ?>
                                                <?php
                                                $file_extension = pathinfo($row['government_id'], PATHINFO_EXTENSION);
                                                if (in_array($file_extension, ['jpg', 'jpeg', 'png'])): ?>
                                                    <img src="<?php echo $row['government_id']; ?>" alt="Government ID"
                                                        class="government-id-preview" data-bs-toggle="modal"
                                                        data-bs-target="#imageModal"
                                                        onclick="showImageModal('<?php echo $row['government_id']; ?>', '<?php echo $row['name']; ?>')">
                                                <?php elseif ($file_extension == 'pdf'): ?>
                                                    <a href="<?php echo $row['government_id']; ?>" target="_blank"
                                                        class="btn btn-sm btn-outline-primary">
                                                        <i class="fas fa-file-pdf me-1"></i>View PDF
                                                    </a>
                                                <?php else: ?>
                                                    <a href="<?php echo $row['government_id']; ?>" target="_blank"
                                                        class="btn btn-sm btn-outline-secondary">
                                                        <i class="fas fa-file me-1"></i>View File
                                                    </a>
                                                <?php endif; ?>
                                            <?php elseif ($row['role'] == 'store_owner'): ?>
                                                <span class="text-muted">No ID uploaded</span>
                                            <?php else: ?>
                                                <span class="text-muted">-</span>
                                            <?php endif; ?>
                                        </td>
                                        <td><?php echo date('M d, Y', strtotime($row['created_at'])); ?></td>
                                        <td>
                                            <div class="dropdown">
                                                <button class="btn btn-sm btn-outline-secondary dropdown-toggle" type="button"
                                                    id="actionsDropdown<?php echo $row['id']; ?>" data-bs-toggle="dropdown"
                                                    aria-expanded="false">
                                                    <i class="fas fa-ellipsis-v"></i>
                                                </button>
                                                <ul class="dropdown-menu dropdown-menu-end"
                                                    aria-labelledby="actionsDropdown<?php echo $row['id']; ?>">
                                                    <?php if ($row['role'] == 'store_owner'): ?>
                                                        <?php if (($row['government_id_verified'] ?? 'pending') != 'verified'): ?>
                                                            <li><button class="dropdown-item" type="button"
                                                                    onclick="verifyUser(<?php echo $row['id']; ?>)"><i
                                                                        class="fas fa-check me-2 text-success"></i>Verify</button>
                                                            </li>
                                                        <?php endif; ?>
                                                        <?php if (($row['government_id_verified'] ?? 'pending') != 'rejected'): ?>
                                                            <li><button class="dropdown-item" type="button"
                                                                    onclick="rejectUser(<?php echo $row['id']; ?>)"><i
                                                                        class="fas fa-times me-2 text-danger"></i>Reject</button>
                                                            </li>
                                                        <?php endif; ?>
                                                        <?php if (($row['government_id_verified'] ?? 'pending') != 'pending'): ?>
                                                            <li><button class="dropdown-item" type="button"
                                                                    onclick="setPendingUser(<?php echo $row['id']; ?>)"><i
                                                                        class="fas fa-clock me-2 text-warning"></i>Set
                                                                    Pending</button></li>
                                                        <?php endif; ?>
                                                        <li>
                                                            <hr class="dropdown-divider">
                                                        </li>
                                                    <?php endif; ?>
                                                    <li><button class="dropdown-item" type="button"
                                                            onclick="editUser(<?php echo $row['id']; ?>)"><i
                                                                class="fas fa-edit me-2"></i>Edit</button></li>
                                                    <!-- View action removed -->
                                                    <li><button
                                                            class="dropdown-item <?php echo $row['status'] == 'inactive' ? 'text-success' : 'text-danger'; ?>"
                                                            type="button"
                                                            onclick="toggleUserStatus(<?php echo $row['id']; ?>, '<?php echo $row['status'] ?? 'active'; ?>')">
                                                            <?php if ($row['status'] == 'inactive'): ?>
                                                                <i class="fas fa-toggle-on me-2"></i>Activate Account
                                                            <?php else: ?>
                                                                <i class="fas fa-toggle-off me-2"></i>Deactivate Account
                                                            <?php endif; ?>
                                                        </button></li>
                                                </ul>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endwhile; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="9" class="text-center py-4">
                                        <i class="fas fa-users fa-3x text-muted mb-3"></i>
                                        <h5 class="text-muted">No users found</h5>
                                        <?php if (!empty($search)): ?>
                                            <p class="text-muted">Try adjusting your search criteria</p>
                                            <a href="manage_users.php" class="btn btn-primary">Clear Search</a>
                                        <?php else: ?>
                                            <p class="text-muted">No users in the database yet</p>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>

                    <!-- Pagination -->
                    <?php if ($total_pages > 1): ?>
                        <nav aria-label="Page navigation" class="mt-4">
                            <ul class="pagination justify-content-center">
                                <li class="page-item <?php echo ($page <= 1) ? 'disabled' : ''; ?>">
                                    <?php
                                    $prevParams = [
                                        'page' => max(1, $page - 1),
                                        'sort' => $sort,
                                        'order' => $order,
                                        'search' => $search,
                                        'role' => $role_filter,
                                        'status' => $status_filter,
                                        'verification' => $verification_filter,
                                        'per_page' => $items_per_page
                                    ];
                                    $prevLink = 'manage_users.php?' . http_build_query($prevParams);
                                    ?>
                                    <a class="page-link" href="<?php echo $prevLink; ?>" <?php echo ($page <= 1) ? 'tabindex="-1" aria-disabled="true"' : ''; ?>>Previous</a>
                                </li>
                                <?php for ($i = 1; $i <= $total_pages; $i++): ?>
                                    <li class="page-item <?php echo ($page == $i) ? 'active' : ''; ?>">
                                        <?php
                                        $pageParams = [
                                            'page' => $i,
                                            'sort' => $sort,
                                            'order' => $order,
                                            'search' => $search,
                                            'role' => $role_filter,
                                            'status' => $status_filter,
                                            'verification' => $verification_filter,
                                            'per_page' => $items_per_page
                                        ];
                                        $pageLink = 'manage_users.php?' . http_build_query($pageParams);
                                        ?>
                                        <a class="page-link" href="<?php echo $pageLink; ?>"><?php echo $i; ?></a>
                                    </li>
                                <?php endfor; ?>
                                <li class="page-item <?php echo ($page >= $total_pages) ? 'disabled' : ''; ?>">
                                    <?php
                                    $nextParams = [
                                        'page' => min($total_pages, $page + 1),
                                        'sort' => $sort,
                                        'order' => $order,
                                        'search' => $search,
                                        'role' => $role_filter,
                                        'status' => $status_filter,
                                        'verification' => $verification_filter,
                                        'per_page' => $items_per_page
                                    ];
                                    $nextLink = 'manage_users.php?' . http_build_query($nextParams);
                                    ?>
                                    <a class="page-link" href="<?php echo $nextLink; ?>" <?php echo ($page >= $total_pages) ? 'tabindex="-1" aria-disabled="true"' : ''; ?>>Next</a>
                                </li>
                            </ul>
                        </nav>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        </div>
    </main>

    <!-- Image Preview Modal -->
    <div class="modal fade" id="imageModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="imageModalTitle">Government ID</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body text-center">
                    <img id="modalImage" src="" alt="Government ID" class="img-fluid">
                </div>
            </div>
        </div>
    </div>

    <!-- Add User Modal -->
    <div class="modal fade" id="addUserModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Add New User</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <form id="addUserForm" method="POST" action="add_user.php">
                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">Full Name</label>
                                    <input type="text" class="form-control" name="name" required>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">Email</label>
                                    <input type="email" class="form-control" name="email" required>
                                </div>
                            </div>
                        </div>


                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">Password</label>
                                    <input type="password" class="form-control" name="password" required>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">Confirm Password</label>
                                    <input type="password" class="form-control" name="confirm_password" required>
                                </div>
                            </div>
                        </div>
                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">Role</label>
                                    <select class="form-select" name="role" required>
                                        <option value="user">User</option>
                                        <option value="store_owner">Store Owner</option>
                                        <option value="admin">Administrator</option>
                                    </select>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">Status</label>
                                    <select class="form-select" name="status" required>
                                        <option value="active">Active</option>
                                        <option value="inactive">Inactive</option>
                                        <option value="suspended">Suspended</option>
                                    </select>
                                </div>
                            </div>
                        </div>
                    </form>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                    <button type="submit" form="addUserForm" class="btn btn-primary">Add User</button>
                </div>
            </div>
        </div>
    </div>

    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

    <script>
        function sortTable(column) {
            const urlParams = new URLSearchParams(window.location.search);
            let currentSort = urlParams.get('sort') || 'id';
            let currentOrder = urlParams.get('order') || 'ASC';

            let newOrder = 'ASC';
            if (currentSort === column && currentOrder === 'ASC') {
                newOrder = 'DESC';
            }

            urlParams.set('sort', column);
            urlParams.set('order', newOrder);

            window.location.href = 'manage_users.php?' + urlParams.toString();
        }

        function showImageModal(imageSrc, userName) {
            document.getElementById('modalImage').src = imageSrc;
            document.getElementById('imageModalTitle').textContent = 'Government ID - ' + userName;
        }

        function verifyUser(id) {
            if (confirm('Are you sure you want to verify this store owner?')) {
                window.location.href = 'manage_users.php?action=verify&id=' + id;
            }
        }

        function rejectUser(id) {
            if (confirm('Are you sure you want to reject this store owner verification?')) {
                window.location.href = 'manage_users.php?action=reject&id=' + id;
            }
        }

        function setPendingUser(id) {
            if (confirm('Are you sure you want to set this store owner verification to pending?')) {
                window.location.href = 'manage_users.php?action=pending&id=' + id;
            }
        }

        function editUser(id) {
            // fetch user data and populate modal
            $.getJSON('manage_users.php', { ajax: 1, act: 'get_user', id: id })
                .done(function (resp) {
                    if (resp.success) {
                        var u = resp.user;
                        $('#editUserId').val(u.id);
                        $('#editUserName').val(u.name);
                        $('#editUserEmail').val(u.email);
                        $('#editUserRole').val(u.role);
                        $('#editUserStatus').val(u.status || 'active');
                        $('#editUserVerified').val(u.government_id_verified || 'pending');
                        $('#editUserAlert').removeClass('alert-success alert-danger').addClass('d-none').text('');
                        var modal = new bootstrap.Modal(document.getElementById('editUserModal'));
                        modal.show();
                    } else {
                        alert(resp.error || 'Failed to load user');
                    }
                })
                .fail(function () { alert('Failed to fetch user data'); });
        }



        function toggleUserStatus(id, currentStatus) {
            const actionText = currentStatus === 'inactive' ? 'activate' : 'deactivate';
            if (confirm(`Are you sure you want to ${actionText} this account?`)) {
                window.location.href = `manage_users.php?action=toggle_status&id=${id}`;
            }
        }

        // Auto-hide alerts after 5 seconds
        $(document).ready(function () {
            setTimeout(function () {
                $('.alert').fadeOut('slow');
            }, 5000);

            // Logout moved to Settings page; no logout button on this page.
            // Save edit user via AJAX
            $('#saveEditUserBtn').on('click', function (e) {
                e.preventDefault();
                var $btn = $(this);
                $btn.prop('disabled', true).text('Saving...');
                var formData = $('#editUserForm').serialize();
                $.post('manage_users.php?ajax=1&act=update_user', formData, function (resp) {
                    if (resp && resp.success) {
                        // close modal and reload to show changes
                        var modalEl = document.getElementById('editUserModal');
                        var modal = bootstrap.Modal.getInstance(modalEl);
                        if (modal) modal.hide();
                        // show temporary success then reload
                        alert(resp.message || 'User updated');
                        location.reload();
                    } else {
                        $('#editUserAlert').removeClass('d-none alert-success').addClass('alert-danger').text(resp.error || 'Update failed');
                    }
                }, 'json').fail(function () {
                    $('#editUserAlert').removeClass('d-none alert-success').addClass('alert-danger').text('Request failed');
                }).always(function () { $btn.prop('disabled', false).text('Save Changes'); });
            });
        });
    </script>
</body>

</html>