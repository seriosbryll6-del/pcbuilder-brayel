<?php
include('db_connect.php');
session_start();

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit();
}

// Fetch statistics for dashboard
// ... rest of your existing dashboard code

// Helper: safe table existence and count
function table_exists($conn, $table)
{
    $table_esc = mysqli_real_escape_string($conn, $table);
    $res = mysqli_query($conn, "SHOW TABLES LIKE '" . $table_esc . "'");
    return ($res && mysqli_num_rows($res) > 0);
}

function safe_count($conn, $table)
{
    if (!table_exists($conn, $table))
        return 0;
    $res = mysqli_query($conn, "SELECT COUNT(*) as count FROM `" . mysqli_real_escape_string($conn, $table) . "`");
    if (!$res)
        return 0;
    $row = mysqli_fetch_assoc($res);
    return isset($row['count']) ? intval($row['count']) : 0;
}

// Fetch statistics for dashboard (use safe_count to avoid fatal errors if a table is missing)
$total_users = safe_count($conn, 'users');
$total_components = safe_count($conn, 'components');
$total_reviews = safe_count($conn, 'reviews');
$recent_users = table_exists($conn, 'users') ? mysqli_query($conn, "SELECT * FROM users ORDER BY created_at DESC LIMIT 5") : false;

// Prepare data for printable PDF report (components list)
// helper: check for column existence
function column_exists($conn, $table, $column)
{
    $t = mysqli_real_escape_string($conn, $table);
    $c = mysqli_real_escape_string($conn, $column);
    $res = mysqli_query($conn, "SHOW COLUMNS FROM `" . $t . "` LIKE '" . $c . "'");
    return ($res && mysqli_num_rows($res) > 0);
}
// Use the more robust stats query (same logic as manage_components.php) to capture category variants
$stats_query = "SELECT 
    COUNT(*) as total_components,
    SUM(CASE WHEN LOWER(category) = 'cpu' OR LOWER(category) = 'processor' THEN 1 ELSE 0 END) as cpu_count,
    SUM(CASE WHEN LOWER(category) = 'gpu' OR LOWER(category) = 'graphics_card' THEN 1 ELSE 0 END) as gpu_count,
    SUM(CASE WHEN LOWER(category) = 'ram' OR LOWER(category) = 'memory' THEN 1 ELSE 0 END) as ram_count,
    SUM(CASE WHEN LOWER(category) = 'storage' OR LOWER(category) = 'hdd' OR LOWER(category) = 'ssd' THEN 1 ELSE 0 END) as storage_count,
    SUM(CASE WHEN LOWER(category) = 'motherboard' THEN 1 ELSE 0 END) as motherboard_count,
    SUM(CASE WHEN LOWER(category) IN ('psu', 'power_supply', 'power supply') THEN 1 ELSE 0 END) as psu_count,
    SUM(CASE WHEN LOWER(category) IN ('case', 'pc_case', 'computer case') THEN 1 ELSE 0 END) as case_count
FROM components";

$stats_result = table_exists($conn, 'components') ? mysqli_query($conn, $stats_query) : false;
$stats = $stats_result ? mysqli_fetch_assoc($stats_result) : null;

$cat_counts = [
    'cpu' => $stats ? intval($stats['cpu_count']) : 0,
    'gpu' => $stats ? intval($stats['gpu_count']) : 0,
    'motherboard' => $stats ? intval($stats['motherboard_count']) : 0,
    'case' => $stats ? intval($stats['case_count']) : 0,
    'powersupply' => $stats ? intval($stats['psu_count']) : 0,
    'storage' => $stats ? intval($stats['storage_count']) : 0,
    'ram' => $stats ? intval($stats['ram_count']) : 0
];

// store owner verification counts
$verified_stores = 0;
$pending_stores = 0;
$rejected_stores = 0;
if (table_exists($conn, 'users')) {
    $res = mysqli_query($conn, "SELECT COUNT(*) as cnt FROM users WHERE role = 'store_owner' AND government_id_verified = 'verified'");
    if ($res) {
        $verified_stores = intval(mysqli_fetch_assoc($res)['cnt']);
    }
    $res = mysqli_query($conn, "SELECT COUNT(*) as cnt FROM users WHERE role = 'store_owner' AND government_id_verified = 'rejected'");
    if ($res) {
        $rejected_stores = intval(mysqli_fetch_assoc($res)['cnt']);
    }
    $res = mysqli_query($conn, "SELECT COUNT(*) as cnt FROM users WHERE role = 'store_owner' AND (government_id_verified IS NULL OR government_id_verified = '' OR government_id_verified = 'pending' OR government_id_verified NOT IN ('verified','rejected'))");
    if ($res) {
        $pending_stores = intval(mysqli_fetch_assoc($res)['cnt']);
    }
}

// active/inactive users: prefer explicit columns if they exist
$active_users = 0;
$inactive_users = 0;
if (table_exists($conn, 'users')) {
    $res = mysqli_query($conn, "SELECT COUNT(*) as cnt FROM users WHERE status = 'active'");
    if ($res)
        $active_users = intval(mysqli_fetch_assoc($res)['cnt']);
    $res = mysqli_query($conn, "SELECT COUNT(*) as cnt FROM users WHERE status = 'inactive'");
    if ($res)
        $inactive_users = intval(mysqli_fetch_assoc($res)['cnt']);
    if ($active_users === 0 && $inactive_users === 0) {
        $res = mysqli_query($conn, "SELECT COUNT(*) as cnt FROM users WHERE is_active = 1");
        if ($res)
            $active_users = intval(mysqli_fetch_assoc($res)['cnt']);
        $res = mysqli_query($conn, "SELECT COUNT(*) as cnt FROM users WHERE is_active = 0");
        if ($res)
            $inactive_users = intval(mysqli_fetch_assoc($res)['cnt']);
    }
    if ($active_users === 0 && $inactive_users === 0) {
        $active_users = $total_users;
        $inactive_users = 0;
    }
}

// reviews: pull from build_feedbacks (reviews.php uses build_feedbacks)
$total_reviews_count = 0;
$avg_review_rating = null;
if (table_exists($conn, 'build_feedbacks')) {
    $res = mysqli_query($conn, "SELECT COUNT(*) as cnt, AVG(rating) as avg_rating FROM build_feedbacks");
    if ($res) {
        $r = mysqli_fetch_assoc($res);
        $total_reviews_count = intval($r['cnt']);
        $avg_review_rating = $r['avg_rating'] !== null ? round(floatval($r['avg_rating']), 2) : null;
    }
} else {
    if (table_exists($conn, 'reviews')) {
        $res = mysqli_query($conn, "SELECT COUNT(*) as cnt FROM reviews");
        if ($res)
            $total_reviews_count = intval(mysqli_fetch_assoc($res)['cnt']);
    }
}

// Handle admin report generation (CSV)
if (isset($_GET['action']) && $_GET['action'] === 'generate_report') {
    // only allow admins
    if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'admin') {
        http_response_code(403);
        echo 'Unauthorized';
        exit();
    }

    $filename = 'pc_builder_report_' . date('Ymd_His') . '.csv';
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Pragma: no-cache');

    $out = fopen('php://output', 'w');
    // Summary
    fputcsv($out, ['PC Builder Admin Report']);
    fputcsv($out, ['Generated At', date('c')]);
    fputcsv($out, ['Total Users', $total_users]);
    fputcsv($out, ['Total Components', $total_components]);
    fputcsv($out, ['Total Reviews', $total_reviews]);
    fputcsv($out, []);

    // Components detail header
    fputcsv($out, ['Component ID', 'Name', 'Category', 'Brand', 'Price', 'Stock', 'Owner Name', 'Owner Email', 'Created At']);

    if (table_exists($conn, 'components')) {
        $q = "SELECT c.*, u.name as owner_name, u.email as owner_email FROM components c LEFT JOIN users u ON c.user_id = u.id ORDER BY c.id";
        $r = mysqli_query($conn, $q);
        if ($r) {
            while ($row = mysqli_fetch_assoc($r)) {
                fputcsv($out, [
                    $row['id'],
                    $row['name'],
                    $row['category'],
                    $row['brand'],
                    isset($row['price']) ? $row['price'] : '',
                    isset($row['stock']) ? $row['stock'] : '',
                    isset($row['owner_name']) ? $row['owner_name'] : '',
                    isset($row['owner_email']) ? $row['owner_email'] : '',
                    isset($row['created_at']) ? $row['created_at'] : ''
                ]);
            }
        }
    } else {
        fputcsv($out, ['(components table missing)']);
    }

    fclose($out);
    exit();
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <link rel="icon" href="assets/images/logo.png" type="image/png">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard | PC Builder Admin</title>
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

        .stat-card .stat-icon {
            font-size: 2.5rem;
            margin-bottom: 1rem;
            opacity: 0.9;
        }

        .stat-card .stat-number {
            font-size: 2rem;
            font-weight: 700;
            margin-bottom: 0.5rem;
        }

        .stat-card .stat-label {
            font-size: 0.9rem;
            opacity: 0.9;
        }

        /* Make dashboard statistics cards aligned and symmetrical */
        .dashboard-stats>[class*="col-"] {
            display: flex;
            align-items: stretch;
        }

        .dashboard-stats .stat-card {
            display: flex;
            flex-direction: column;
            justify-content: center;
            align-items: center;
            text-align: center;
            width: 100%;
            min-height: 160px;
            /* ensure visual parity */
            padding: 1.5rem;
        }

        .dashboard-stats .stat-icon {
            font-size: 2.2rem;
            margin-bottom: 0.6rem;
        }

        .dashboard-stats .stat-number {
            font-size: 2rem;
            font-weight: 700;
        }

        .stat-card.users {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
        }

        .stat-card.components {
            background: linear-gradient(135deg, #f093fb 0%, #f5576c 100%);
        }

        .stat-card.reviews {
            background: linear-gradient(135deg, #4facfe 0%, #00f2fe 100%);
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
    <!-- Sidebar -->
    <div class="sidebar d-flex flex-column">
        <div class="sidebar-header">
            <h4>PC Builder </h4>
            <p class="subtitle">Admin Dashboard</p>
        </div>

        <ul class="nav flex-column flex-grow-1">
            <li class="nav-item">
                <a class="nav-link active" href="dashboard.php">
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
                <h6>Admin User</h6>
                <p>System Administrator</p>
            </div>
            <!-- Logout moved to Settings page -->
        </div>
    </div>

    <!-- Main Content -->
    <main class="main-content">
        <div class="container-fluid">
            <!-- Welcome Header -->
            <div class="d-flex justify-content-between align-items-center mb-4">
                <div>
                    <h2 class="fw-bold text-dark">Dashboard Overview</h2>
                    <p class="text-muted mb-0">Welcome back, Admin! Here's what's happening with your PC Builder
                        platform.</p>
                </div>
                <div class="text-end">
                    <p class="text-muted mb-1"><?php echo date('l, F j, Y'); ?></p>
                    <p class="text-muted mb-0"><?php echo date('h:i A'); ?></p>
                    <div class="mt-2">
                        <button id="generatePdfBtn" class="btn btn-sm btn-outline-primary">
                            <i class="fas fa-file-pdf me-1"></i> Generate Report
                        </button>
                    </div>
                </div>
            </div>

            <!-- Hidden report content (rendered off-screen for html2canvas) -->
            <div id="reportContent"
                style="position:absolute; left:-9999px; top:0; width:900px; padding:20px; background:white; color:#000;">
                <h2>PC Builder Report</h2>
                <div>Generated: <?php echo date('c'); ?></div>
                <hr />
                <h4>Summary</h4>
                <div style="font-size:14px; line-height:1.6;">
                    <div><strong>Total Users:</strong> <?php echo $total_users; ?></div>
                    <div><strong>Active Users:</strong> <?php echo $active_users; ?> &nbsp; <strong>Inactive
                            Users:</strong> <?php echo $inactive_users; ?></div>
                    <div><strong>Total Components:</strong> <?php echo $total_components; ?></div>
                    <div style="margin-top:8px;"><strong>Components by category:</strong></div>
                    <ul>
                        <li>CPU: <?php echo $cat_counts['cpu']; ?></li>
                        <li>GPU: <?php echo $cat_counts['gpu']; ?></li>
                        <li>Motherboard: <?php echo $cat_counts['motherboard']; ?></li>
                        <li>Case: <?php echo $cat_counts['case']; ?></li>
                        <li>Power Supply: <?php echo $cat_counts['powersupply']; ?></li>
                        <li>Storage: <?php echo $cat_counts['storage']; ?></li>
                        <li>RAM: <?php echo $cat_counts['ram']; ?></li>
                    </ul>

                    <div style="margin-top:8px;"><strong>Store verification</strong></div>
                    <div>Verified Stores: <?php echo $verified_stores; ?> &nbsp; Pending: <?php echo $pending_stores; ?>
                        &nbsp; Rejected: <?php echo $rejected_stores; ?></div>

                    <div style="margin-top:8px;"><strong>Customer Reviews</strong></div>
                    <div>Total Reviews: <?php echo $total_reviews_count; ?> &nbsp; Average Rating:
                        <?php echo ($avg_review_rating !== null) ? $avg_review_rating . ' / 5' : 'N/A'; ?>
                    </div>
                </div>
                <div style="margin-top:30px;">
                    <div>Signature:</div>
                    <img id="reportSignature" src="assets/images/signature.png" alt="Signature"
                        style="width:200px; height:auto;" />
                </div>
            </div>

            <!-- Statistics Cards -->
            <div class="row mb-4 dashboard-stats">
                <div class="col-xl-4 col-md-6">
                    <div class="stat-card users">
                        <div class="stat-icon">
                            <i class="fas fa-users"></i>
                        </div>
                        <div class="stat-number"><?php echo $total_users; ?></div>
                        <div class="stat-label">Total Users</div>
                    </div>
                </div>
                <div class="col-xl-4 col-md-6">
                    <div class="stat-card components">
                        <div class="stat-icon">
                            <i class="fas fa-microchip"></i>
                        </div>
                        <div class="stat-number"><?php echo $total_components; ?></div>
                        <div class="stat-label">PC Components</div>
                    </div>
                </div>
                <div class="col-xl-4 col-md-6">
                    <div id="reviewsStat" class="stat-card reviews">
                        <div class="stat-icon">
                            <i class="fas fa-comments"></i>
                        </div>
                        <div class="stat-number"><?php echo $total_reviews; ?></div>
                        <div class="stat-label">Customer Reviews</div>
                        <div class="small text-white-50 mt-1" id="reviewsAvg">Avg: &mdash;</div>
                    </div>
                </div>
                <!-- Total Sales card removed -->
            </div>

            <!-- Recent Activity and Quick Stats -->
            <div class="row">
                <!-- Recent Users -->
                <div class="col-lg-8 mb-4">
                    <div class="card table-card">
                        <div class="card-header">
                            <h5 class="card-title mb-0">Recent Users</h5>
                        </div>
                        <div class="card-body">
                            <div class="table-responsive">
                                <table class="table table-hover">
                                    <thead class="table-light">
                                        <tr>
                                            <th>Name</th>
                                            <th>Email</th>
                                            <th>Role</th>
                                            <th>Joined</th>
                                            <th>Status</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php if ($recent_users && mysqli_num_rows($recent_users) > 0): ?>
                                            <?php while ($user = mysqli_fetch_assoc($recent_users)): ?>
                                                <tr>
                                                    <td>
                                                        <div class="d-flex align-items-center">
                                                            <div class="avatar-sm bg-primary rounded-circle d-flex align-items-center justify-content-center me-2"
                                                                style="width: 32px; height: 32px;">
                                                                <span
                                                                    class="text-white fw-bold"><?php echo strtoupper(substr($user['name'], 0, 1)); ?></span>
                                                            </div>
                                                            <?php echo $user['name']; ?>
                                                        </div>
                                                    </td>
                                                    <td><?php echo $user['email']; ?></td>
                                                    <td>
                                                        <span
                                                            class="badge bg-<?php echo $user['role'] == 'admin' ? 'danger' : 'success'; ?>">
                                                            <?php echo ucfirst($user['role']); ?>
                                                        </span>
                                                    </td>
                                                    <td><?php echo date('M d, Y', strtotime($user['created_at'])); ?></td>
                                                    <td>
                                                        <span class="badge bg-success">Active</span>
                                                    </td>
                                                </tr>
                                            <?php endwhile; ?>
                                        <?php else: ?>
                                            <tr>
                                                <td colspan="5" class="text-center text-muted">No users found</td>
                                            </tr>
                                        <?php endif; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Right column: Recent Activity (Quick Stats removed for cleaner layout) -->
                <div class="col-lg-4 mb-4">
                    <div class="card table-card">
                        <div class="card-header">
                            <h5 class="card-title mb-0">Recent Activity</h5>
                        </div>
                        <div class="card-body">
                            <ul class="recent-activity">
                                <li>
                                    <div class="activity-icon">
                                        <i class="fas fa-user-plus text-success"></i>
                                    </div>
                                    <div class="activity-content">
                                        <div class="activity-title">New user registered</div>
                                        <div class="activity-time">2 minutes ago</div>
                                    </div>
                                </li>
                                <li>
                                    <div class="activity-icon">
                                        <i class="fas fa-shopping-cart text-primary"></i>
                                    </div>
                                    <div class="activity-content">
                                        <div class="activity-title">New order placed</div>
                                        <div class="activity-time">15 minutes ago</div>
                                    </div>
                                </li>
                                <li>
                                    <div class="activity-icon">
                                        <i class="fas fa-comment text-info"></i>
                                    </div>
                                    <div class="activity-content">
                                        <div class="activity-title">New review submitted</div>
                                        <div class="activity-time">1 hour ago</div>
                                    </div>
                                </li>
                                <li>
                                    <div class="activity-icon">
                                        <i class="fas fa-cog text-warning"></i>
                                    </div>
                                    <div class="activity-content">
                                        <div class="activity-title">System updated</div>
                                        <div class="activity-time">2 hours ago</div>
                                    </div>
                                </li>
                            </ul>
                        </div>
                    </div>
                </div>
            </div>


        </div>
    </main>

    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.datatables.net/1.11.5/js/jquery.dataTables.min.js"></script>
    <script src="https://cdn.datatables.net/1.11.5/js/dataTables.bootstrap5.min.js"></script>

    <script>
        $(document).ready(function () {
            // Initialize DataTable if needed
            $('table').DataTable({
                pageLength: 5,
                language: {
                    search: "Search: ",
                    lengthMenu: "Show _MENU_ entries",
                    info: "Showing _START_ to _END_ of _TOTAL_ entries",
                    paginate: {
                        previous: "← Previous",
                        next: "Next →"
                    }
                }
            });

            // Update time every minute
            function updateTime() {
                const now = new Date();
                const timeString = now.toLocaleTimeString('en-US', {
                    hour: 'numeric',
                    minute: '2-digit',
                    hour12: true
                });
                $('.text-end p:last-child').text(timeString);
            }

            setInterval(updateTime, 60000);

            // Reviews stat is non-clickable; fetch extra stats (avg rating) from reviews.php and display
            $.getJSON('reviews.php', { ajax: 1, act: 'stats' })
                .done(function (resp) {
                    if (resp && resp.success) {
                        if (typeof resp.total_reviews !== 'undefined') {
                            $('#reviewsStat .stat-number').text(resp.total_reviews);
                        }
                        if (typeof resp.avg_rating !== 'undefined' && resp.avg_rating !== null) {
                            // display to 2 decimals but trim trailing zeros
                            var avg = parseFloat(resp.avg_rating).toFixed(2).replace(/\.00$/, '');
                            $('#reviewsAvg').text('Avg: ' + avg + ' / 5');
                        } else {
                            $('#reviewsAvg').text('Avg: -');
                        }
                    }
                })
                .fail(function () {
                    $('#reviewsAvg').text('Avg: -');
                });

            // Logout action moved to Settings page. No inline logout button on this page.
        });
    </script>
    <!-- html2canvas + jsPDF for PDF generation -->
    <script src="https://cdnjs.cloudflare.com/ajax/libs/html2canvas/1.4.1/html2canvas.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js"></script>

    <script>
        (function () {
            const { jsPDF } = window.jspdf;
            document.getElementById('generatePdfBtn').addEventListener('click', function () {
                // use the hidden #reportContent
                const el = document.getElementById('reportContent');
                if (!el) return alert('Report content not found');

                // render at higher scale for better quality
                html2canvas(el, { scale: 2, useCORS: true }).then(function (canvas) {
                    const imgData = canvas.toDataURL('image/png');
                    const pdf = new jsPDF('p', 'mm', 'a4');
                    const pageWidth = pdf.internal.pageSize.getWidth();
                    const pageHeight = pdf.internal.pageSize.getHeight();
                    const margin = 10; // mm
                    // compute image dimensions in mm
                    const imgProps = pdf.getImageProperties(imgData);
                    const imgWidth = pageWidth - margin * 2;
                    const imgHeight = (imgProps.height * imgWidth) / imgProps.width;

                    let y = margin;
                    pdf.addImage(imgData, 'PNG', margin, y, imgWidth, imgHeight);

                    // add signature image at bottom-right if space allows
                    // load signature as dataURL
                    fetch('assets/images/signature.png').then(res => res.blob()).then(function (blob) {
                        const reader = new FileReader();
                        reader.onloadend = function () {
                            const sigData = reader.result; // data URL
                            const sigWidthMm = 50; // desired width in mm
                            const sigHeightMm = 25; // approx height
                            const sigX = pageWidth - margin - sigWidthMm;
                            const sigY = pageHeight - margin - sigHeightMm;
                            try {
                                pdf.addImage(sigData, 'PNG', sigX, sigY, sigWidthMm, sigHeightMm);
                            } catch (e) {
                                // ignore signature add if it fails
                                console.error('signature add failed', e);
                            }

                            const filename = 'pc_builder_report_' + new Date().toISOString().replace(/[:\.]/g, '') + '.pdf';
                            // trigger download
                            pdf.save(filename);

                            // also send to server to save and record
                            const dataUri = pdf.output('datauristring');
                            const fd = new FormData();
                            fd.append('pdf', dataUri);
                            fd.append('filename', filename);
                            fetch('save_generate_report.php', { method: 'POST', body: fd, credentials: 'same-origin' })
                                .then(r => r.json()).then(function (resp) {
                                    if (resp && resp.success) {
                                        // simple feedback
                                        alert('Report saved on server as ' + resp.filename);
                                    } else {
                                        console.warn('report save failed', resp);
                                    }
                                }).catch(function (err) {
                                    console.error('save error', err);
                                });
                        };
                        reader.readAsDataURL(blob);
                    }).catch(function () {
                        // if signature fetch fails, still save/download
                        const filename = 'pc_builder_report_' + new Date().toISOString().replace(/[:\.]/g, '') + '.pdf';
                        pdf.save(filename);
                        const dataUri = pdf.output('datauristring');
                        const fd = new FormData();
                        fd.append('pdf', dataUri);
                        fd.append('filename', filename);
                        fetch('save_generate_report.php', { method: 'POST', body: fd, credentials: 'same-origin' });
                    });
                }).catch(function (err) {
                    console.error('html2canvas error', err);
                    alert('Failed to generate PDF');
                });
            });
        })();
    </script>

    <!-- SweetAlert2 -->
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
</body>

</html>