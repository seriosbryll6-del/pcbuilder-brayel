<?php
include('db_connect.php');
session_start();

// Check if user is admin
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] != 'admin') {
    header('Location: login.php');
    exit();
}

// Handle actions (delete)
if (isset($_GET['action']) && isset($_GET['id'])) {
    $component_id = (int) $_GET['id'];
    $action = $_GET['action'];

    if ($action === 'delete') {
        $stmt = mysqli_prepare($conn, "DELETE FROM components WHERE id = ?");
        mysqli_stmt_bind_param($stmt, "i", $component_id);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
        $_SESSION['success'] = "Component deleted successfully.";
    }

    header('Location: manage_components.php');
    exit();
}

// AJAX endpoints for component fetch/update used by Edit modal
if (isset($_REQUEST['ajax']) && $_REQUEST['ajax'] == '1') {
    header('Content-Type: application/json');
    $act = isset($_REQUEST['act']) ? $_REQUEST['act'] : '';
    if ($act === 'get_component' && isset($_GET['id'])) {
        $cid = intval($_GET['id']);
        $stmt = mysqli_prepare($conn, "SELECT id, name, category, brand, price, stock, performance, description, image FROM components WHERE id = ? LIMIT 1");
        mysqli_stmt_bind_param($stmt, 'i', $cid);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        $comp = mysqli_fetch_assoc($res);
        mysqli_stmt_close($stmt);
        if ($comp) echo json_encode(['success' => true, 'component' => $comp]);
        else echo json_encode(['success' => false, 'error' => 'Component not found']);
        exit();
    }

    if ($act === 'update_component' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $cid = isset($_POST['id']) ? intval($_POST['id']) : 0;
        if ($cid <= 0) { echo json_encode(['success' => false, 'error' => 'Invalid component id']); exit(); }

        $name = isset($_POST['name']) ? trim($_POST['name']) : '';
        $category = isset($_POST['category']) ? trim($_POST['category']) : '';
        $brand = isset($_POST['brand']) ? trim($_POST['brand']) : '';
        $price = isset($_POST['price']) ? trim($_POST['price']) : '';
        $stock = isset($_POST['stock']) ? trim($_POST['stock']) : '';
        $performance = isset($_POST['performance']) ? trim($_POST['performance']) : '';
        $description = isset($_POST['description']) ? trim($_POST['description']) : null;
        $image = isset($_POST['image']) ? trim($_POST['image']) : null;

        $fields = [];
        $types = '';
        $params = [];
        if ($name !== '') { $fields[] = 'name = ?'; $types .= 's'; $params[] = $name; }
        if ($category !== '') { $fields[] = 'category = ?'; $types .= 's'; $params[] = $category; }
        if ($brand !== '') { $fields[] = 'brand = ?'; $types .= 's'; $params[] = $brand; }
        if ($price !== '') { $fields[] = 'price = ?'; $types .= 'd'; $params[] = (float)$price; }
        if ($stock !== '') { $fields[] = 'stock = ?'; $types .= 'i'; $params[] = (int)$stock; }
        if ($performance !== '') { $fields[] = 'performance = ?'; $types .= 's'; $params[] = $performance; }
        if ($description !== null) { $fields[] = 'description = ?'; $types .= 's'; $params[] = $description; }
        if ($image !== null) { $fields[] = 'image = ?'; $types .= 's'; $params[] = $image; }

        if (empty($fields)) { echo json_encode(['success' => false, 'error' => 'No fields to update']); exit(); }

        $types .= 'i'; $params[] = $cid;
        $sql = "UPDATE components SET " . implode(', ', $fields) . " WHERE id = ?";
        $stmt = mysqli_prepare($conn, $sql);
        if ($stmt) {
            // dynamic bind
            $bind_names[] = $types;
            for ($i = 0; $i < count($params); $i++) { $bind_name = 'b'.$i; $$bind_name = $params[$i]; $bind_names[] = &$$bind_name; }
            call_user_func_array(array($stmt, 'bind_param'), $bind_names);
            $ok = mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);
            if ($ok) echo json_encode(['success' => true, 'message' => 'Component updated']);
            else echo json_encode(['success' => false, 'error' => 'Update failed']);
        } else {
            echo json_encode(['success' => false, 'error' => 'Failed to prepare statement']);
        }
        exit();
    }

    echo json_encode(['success' => false, 'error' => 'Invalid AJAX request']);
    exit();
}

// Search, sort and pagination
$search = isset($_GET['search']) ? mysqli_real_escape_string($conn, $_GET['search']) : '';
$category = isset($_GET['category']) ? mysqli_real_escape_string($conn, $_GET['category']) : '';
$brand = isset($_GET['brand']) ? mysqli_real_escape_string($conn, $_GET['brand']) : '';
$sort = isset($_GET['sort']) ? mysqli_real_escape_string($conn, $_GET['sort']) : 'created_at';
$order = isset($_GET['order']) ? mysqli_real_escape_string($conn, $_GET['order']) : 'DESC';

$allowed_sort_columns = ['id', 'name', 'price', 'stock', 'created_at', 'brand', 'category', 'performance'];
if (!in_array($sort, $allowed_sort_columns)) {
    $sort = 'created_at';
}
$order = strtoupper($order) === 'DESC' ? 'DESC' : 'ASC';

$allowed_per_page = [5, 10, 20];
$items_per_page = isset($_GET['per_page']) ? intval($_GET['per_page']) : 10;
if (!in_array($items_per_page, $allowed_per_page)) {
    $items_per_page = 10;
}

$page = isset($_GET['page']) ? max(1, (int) $_GET['page']) : 1;
$offset = ($page - 1) * $items_per_page;

// Count total
$count_sql = "SELECT COUNT(*) as total FROM components c JOIN users u ON c.user_id = u.id WHERE 1=1";
$sql = "SELECT c.*, u.name as owner_name FROM components c JOIN users u ON c.user_id = u.id WHERE 1=1";

if (!empty($search)) {
    $sql .= " AND (c.name LIKE '%$search%' OR c.brand LIKE '%$search%' OR c.category LIKE '%$search%' OR u.name LIKE '%$search%')";
    $count_sql .= " AND (c.name LIKE '%$search%' OR c.brand LIKE '%$search%' OR c.category LIKE '%$search%' OR u.name LIKE '%$search%')";
}

if (!empty($category)) {
    $cat = strtolower($category);
    // allow several variants (e.g., power_supply, PSU, psu)
    if ($cat === 'psu' || $cat === 'power supplies' || $cat === 'power_supply' || $cat === 'power supplies') {
        $sql .= " AND LOWER(c.category) IN ('psu','power_supply')";
        $count_sql .= " AND LOWER(c.category) IN ('psu','power_supply')";
    } else {
        $escaped_cat = mysqli_real_escape_string($conn, $cat);
        $sql .= " AND LOWER(c.category) = '$escaped_cat'";
        $count_sql .= " AND LOWER(c.category) = '$escaped_cat'";
    }
}

if (!empty($brand)) {
    $sql .= " AND c.brand = '$brand'";
    $count_sql .= " AND c.brand = '$brand'";
}

$total_result = mysqli_query($conn, $count_sql);
$total_records = mysqli_fetch_assoc($total_result)['total'];
$total_pages = ceil($total_records / $items_per_page);
$page = min(max(1, $page), max(1, $total_pages));
$offset = ($page - 1) * $items_per_page;

$sql .= " ORDER BY " . $sort . " " . $order . " LIMIT $items_per_page OFFSET $offset";
$result = mysqli_query($conn, $sql);

// Get all component statistics with a single query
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

$stats_result = mysqli_query($conn, $stats_query);
$stats = mysqli_fetch_assoc($stats_result);

// Assign counts to variables with proper type casting
$total_components = (int) $stats['total_components'];
$cpu_count = (int) $stats['cpu_count'];
$gpu_count = (int) $stats['gpu_count'];
$ram_count = (int) $stats['ram_count'];
$storage_count = (int) $stats['storage_count'];
$motherboard_count = (int) $stats['motherboard_count'];
$psu_count = (int) $stats['psu_count'];
$case_count = (int) $stats['case_count'];

// Get unique brands for filter dropdown
$brands_query = "SELECT DISTINCT brand FROM components WHERE brand IS NOT NULL AND brand != '' ORDER BY brand";
$brands_result = mysqli_query($conn, $brands_query);

// Get unique categories for filter dropdown
$categories_query = "SELECT DISTINCT category FROM components WHERE category IS NOT NULL AND category != '' ORDER BY category";
$categories_result = mysqli_query($conn, $categories_query);
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Components | PC Builder Admin</title>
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
            transition: all 0.3s ease;
            cursor: pointer;
        }

        .stats-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.1);
        }

        .stats-card.cpu {
            border-left-color: #dc3545;
        }

        .stats-card.gpu {
            border-left-color: #fd7e14;
        }

        .stats-card.ram {
            border-left-color: #198754;
        }

        .stats-card.storage {
            border-left-color: #6f42c1;
        }

        .stats-card.motherboard {
            border-left-color: #20c997;
        }

        .stats-card.psu {
            border-left-color: #e83e8c;
        }

        .stats-card.case {
            border-left-color: #17a2b8;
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

        .component-image {
            width: 80px;
            height: 60px;
            object-fit: cover;
            cursor: pointer;
            border: 1px solid #dee2e6;
            border-radius: 4px;
        }

        .badge-category {
            font-weight: 600;
            padding: 0.5em 0.85em;
            color: #212529;
            /* dark text by default for visibility on light backgrounds */
        }

        .badge-category-cpu {
            background-color: #dc3545;
            color: white;
        }

        .badge-category-gpu {
            background-color: #fd7e14;
            color: white;
        }

        .badge-category-ram {
            background-color: #198754;
            color: white;
        }

        .badge-category-storage {
            background-color: #6f42c1;
            color: white;
        }

        .badge-category-motherboard {
            background-color: #20c997;
            color: white;
        }

        .badge-category-psu {
            background-color: #e83e8c;
            color: white;
        }

        .badge-category-case {
            background-color: #17a2b8;
            color: white;
        }

        .badge-category-other {
            background-color: #6c757d;
            color: white;
        }

        .filter-section {
            background: #f8f9fa;
            border-radius: 8px;
            padding: 1rem;
            margin-bottom: 1.5rem;
            border: 1px solid #e9ecef;
        }

        .filter-row {
            display: flex;
            gap: 1rem;
            align-items: end;
            flex-wrap: wrap;
        }

        .filter-group {
            flex: 1;
            min-width: 200px;
        }

        .filter-actions {
            display: flex;
            gap: 0.5rem;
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

            .filter-row {
                flex-direction: column;
            }

            .filter-group {
                min-width: 100%;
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
    </style>
</head>

<body>
    <!-- Sidebar -->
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
                <a class="nav-link active" href="manage_components.php">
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
                <h2 class="fw-bold text-dark">Manage Components</h2>
                <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addComponentModal">
                    <i class="fas fa-plus me-2"></i> Add New Component
                </button>
            </div>

            <!-- Statistics Cards -->
            <div class="row mb-4 stats-row">
                <div class="col-xl-2 col-md-4 mb-3">
                    <div class="stats-card category-filter" data-category="">
                        <div class="d-flex justify-content-between align-items-center">
                            <div>
                                <h4 class="fw-bold"><?php echo $total_components; ?></h4>
                                <p class="text-muted mb-0">Total Components</p>
                            </div>
                            <div class="text-primary">
                                <i class="fas fa-microchip fa-2x"></i>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-xl-2 col-md-4 mb-3">
                    <div class="stats-card cpu category-filter" data-category="CPU">
                        <div class="d-flex justify-content-between align-items-center">
                            <div>
                                <h4 class="fw-bold"><?php echo $cpu_count; ?></h4>
                                <p class="text-muted mb-0">CPUs</p>
                            </div>
                            <div class="text-danger">
                                <i class="fas fa-microchip fa-2x"></i>
                            </div>
                        </div>
                    </div>

                            <!-- Edit Component Modal -->
                            <div class="modal fade" id="editComponentModal" tabindex="-1">
                                <div class="modal-dialog modal-lg">
                                    <div class="modal-content">
                                        <div class="modal-header">
                                            <h5 class="modal-title">Edit Component</h5>
                                            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                        </div>
                                        <div class="modal-body">
                                            <form id="editComponentForm">
                                                <input type="hidden" name="id" id="editCompId">
                                                <div class="row">
                                                    <div class="col-md-6 mb-3">
                                                        <label class="form-label">Component Name</label>
                                                        <input type="text" class="form-control" name="name" id="editCompName" required>
                                                    </div>
                                                    <div class="col-md-6 mb-3">
                                                        <label class="form-label">Category</label>
                                                        <select class="form-select" name="category" id="editCompCategory" required>
                                                            <option value="CPU">CPU</option>
                                                            <option value="GPU">GPU</option>
                                                            <option value="RAM">RAM</option>
                                                            <option value="Storage">Storage</option>
                                                            <option value="Motherboard">Motherboard</option>
                                                            <option value="PSU">PSU</option>
                                                            <option value="Case">Case</option>
                                                            <option value="Other">Other</option>
                                                        </select>
                                                    </div>
                                                </div>
                                                <div class="row">
                                                    <div class="col-md-6 mb-3">
                                                        <label class="form-label">Brand</label>
                                                        <input type="text" class="form-control" name="brand" id="editCompBrand" required>
                                                    </div>
                                                    <div class="col-md-6 mb-3">
                                                        <label class="form-label">Price</label>
                                                        <input type="number" step="0.01" class="form-control" name="price" id="editCompPrice" required>
                                                    </div>
                                                </div>
                                                <div class="row">
                                                    <div class="col-md-6 mb-3">
                                                        <label class="form-label">Stock</label>
                                                        <input type="number" class="form-control" name="stock" id="editCompStock" required>
                                                    </div>
                                                    <div class="col-md-6 mb-3">
                                                        <label class="form-label">Performance</label>
                                                        <select class="form-select" name="performance" id="editCompPerformance" required>
                                                            <option value="low">Low</option>
                                                            <option value="medium">Medium</option>
                                                            <option value="high">High</option>
                                                            <option value="extreme">Extreme</option>
                                                        </select>
                                                    </div>
                                                </div>
                                                <div class="mb-3">
                                                    <label class="form-label">Description</label>
                                                    <textarea class="form-control" name="description" id="editCompDescription" rows="3"></textarea>
                                                </div>
                                                <div class="mb-3">
                                                    <label class="form-label">Image URL</label>
                                                    <input type="url" class="form-control" name="image" id="editCompImage">
                                                </div>
                                            </form>
                                            <div id="editCompAlert" class="alert d-none mt-2" role="alert"></div>
                                        </div>
                                        <div class="modal-footer">
                                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                                            <button type="button" id="saveEditCompBtn" class="btn btn-primary">Save Changes</button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                </div>
                <div class="col-xl-2 col-md-4 mb-3">
                    <div class="stats-card gpu category-filter" data-category="GPU">
                        <div class="d-flex justify-content-between align-items-center">
                            <div>
                                <h4 class="fw-bold"><?php echo $gpu_count; ?></h4>
                                <p class="text-muted mb-0">GPUs</p>
                            </div>
                            <div class="text-warning">
                                <i class="fas fa-gamepad fa-2x"></i>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-xl-2 col-md-4 mb-3">
                    <div class="stats-card ram category-filter" data-category="RAM">
                        <div class="d-flex justify-content-between align-items-center">
                            <div>
                                <h4 class="fw-bold"><?php echo $ram_count; ?></h4>
                                <p class="text-muted mb-0">RAM</p>
                            </div>
                            <div class="text-success">
                                <i class="fas fa-memory fa-2x"></i>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-xl-2 col-md-4 mb-3">
                    <div class="stats-card storage category-filter" data-category="Storage">
                        <div class="d-flex justify-content-between align-items-center">
                            <div>
                                <h4 class="fw-bold"><?php echo $storage_count; ?></h4>
                                <p class="text-muted mb-0">Storage</p>
                            </div>
                            <div class="text-purple">
                                <i class="fas fa-hdd fa-2x"></i>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-xl-2 col-md-4 mb-3">
                    <div class="stats-card motherboard category-filter" data-category="Motherboard">
                        <div class="d-flex justify-content-between align-items-center">
                            <div>
                                <h4 class="fw-bold"><?php echo $motherboard_count; ?></h4>
                                <p class="text-muted mb-0">Motherboards</p>
                            </div>
                            <div class="text-teal">
                                <i class="fas fa-sitemap fa-2x"></i>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-xl-2 col-md-4 mb-3">
                    <div class="stats-card psu category-filter" data-category="PSU">
                        <div class="d-flex justify-content-between align-items-center">
                            <div>
                                <h4 class="fw-bold"><?php echo $psu_count; ?></h4>
                                <p class="text-muted mb-0">Power Supplies</p>
                            </div>
                            <div class="text-pink">
                                <i class="fas fa-bolt fa-2x"></i>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-xl-2 col-md-4 mb-3">
                    <div class="stats-card case category-filter" data-category="Case">
                        <div class="d-flex justify-content-between align-items-center">
                            <div>
                                <h4 class="fw-bold"><?php echo $case_count; ?></h4>
                                <p class="text-muted mb-0">Cases</p>
                            </div>
                            <div class="text-info">
                                <i class="fas fa-box-open fa-2x"></i>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Active Filter Indicator -->
            <?php if (!empty($category) || !empty($brand)): ?>
                <div class="alert alert-info d-flex justify-content-between align-items-center mb-4">
                    <div>
                        <i class="fas fa-filter me-2"></i>
                        Active filters: 
                        <?php if (!empty($category)): ?>
                            <span class="badge bg-primary me-2">Category: <?php echo htmlspecialchars($category); ?></span>
                        <?php endif; ?>
                        <?php if (!empty($brand)): ?>
                            <span class="badge bg-success">Brand: <?php echo htmlspecialchars($brand); ?></span>
                        <?php endif; ?>
                    </div>
                    <a href="#" id="clearAllFilters" class="btn btn-sm btn-outline-secondary">
                        <i class="fas fa-times me-1"></i> Clear All Filters
                    </a>
                </div>
            <?php endif; ?>

            <!-- Search and Filter Section -->
            <div class="card table-card mb-4">
                <div class="card-header">
                    <div class="row align-items-center">
                        <div class="col-md-6">
                            <h5 class="card-title mb-0">Component Management</h5>
                            <p class="text-muted mb-0">Manage PC components and inventory</p>
                        </div>
                        <div class="col-md-6">
                            <form method="GET" class="d-flex">
                                <div class="input-group search-box">
                                    <input type="text" class="form-control" name="search"
                                        placeholder="Search components..."
                                        value="<?php echo htmlspecialchars($search); ?>">
                                    <button class="btn btn-primary" type="submit">
                                        <i class="fas fa-search"></i>
                                    </button>
                                    <?php if (!empty($search)): ?>
                                        <a href="manage_components.php" class="btn btn-outline-secondary">
                                            <i class="fas fa-times"></i>
                                        </a>
                                    <?php endif; ?>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
                
                <!-- Filter Section -->
                <div class="filter-section">
                    <form method="GET" id="filterForm">
                        <input type="hidden" name="search" value="<?php echo htmlspecialchars($search); ?>">
                        <input type="hidden" name="sort" value="<?php echo htmlspecialchars($sort); ?>">
                        <input type="hidden" name="order" value="<?php echo htmlspecialchars($order); ?>">
                        
                        <div class="filter-row">
                            <div class="filter-group">
                                <label class="form-label fw-semibold">Category Filter</label>
                                <select class="form-select" name="category" id="categoryFilter">
                                    <option value="">All Categories</option>
                                    <?php while ($cat_row = mysqli_fetch_assoc($categories_result)): ?>
                                        <option value="<?php echo htmlspecialchars($cat_row['category']); ?>" 
                                            <?php echo ($category === $cat_row['category']) ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars($cat_row['category']); ?>
                                        </option>
                                    <?php endwhile; ?>
                                </select>
                            </div>
                            
                            <div class="filter-group">
                                <label class="form-label fw-semibold">Brand Filter</label>
                                <select class="form-select" name="brand" id="brandFilter">
                                    <option value="">All Brands</option>
                                    <?php while ($brand_row = mysqli_fetch_assoc($brands_result)): ?>
                                        <option value="<?php echo htmlspecialchars($brand_row['brand']); ?>" 
                                            <?php echo ($brand === $brand_row['brand']) ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars($brand_row['brand']); ?>
                                        </option>
                                    <?php endwhile; ?>
                                </select>
                            </div>
                            
                            <div class="filter-group" style="min-width:120px;">
                                <label class="form-label fw-semibold">Show</label>
                                <select class="form-select" name="per_page" id="perPageSelect" onchange="document.getElementById('filterForm').submit()" style="max-width:120px;">
                                    <option value="5" <?php echo ($items_per_page == 5) ? 'selected' : ''; ?>>5</option>
                                    <option value="10" <?php echo ($items_per_page == 10) ? 'selected' : ''; ?>>10</option>
                                    <option value="20" <?php echo ($items_per_page == 20) ? 'selected' : ''; ?>>20</option>
                                </select>
                            </div>
                            
                            <div class="filter-actions">
                                <button type="submit" class="btn btn-primary">
                                    <i class="fas fa-filter me-1"></i> Apply Filters
                                </button>
                                <a href="manage_components.php" class="btn btn-outline-secondary">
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
                                    <th>Image</th>
                                    <th class="sortable" onclick="sortTable('name')">
                                        Name
                                        <?php if ($sort == 'name'): ?>
                                            <i class="fas fa-sort-<?php echo strtolower($order); ?>"></i>
                                        <?php else: ?>
                                            <i class="fas fa-sort"></i>
                                        <?php endif; ?>
                                    </th>
                                    <th>Owner</th>
                                    <th class="sortable" onclick="sortTable('category')">
                                        Category
                                        <?php if ($sort == 'category'): ?>
                                            <i class="fas fa-sort-<?php echo strtolower($order); ?>"></i>
                                        <?php else: ?>
                                            <i class="fas fa-sort"></i>
                                        <?php endif; ?>
                                    </th>
                                    <th class="sortable" onclick="sortTable('brand')">
                                        Brand
                                        <?php if ($sort == 'brand'): ?>
                                            <i class="fas fa-sort-<?php echo strtolower($order); ?>"></i>
                                        <?php else: ?>
                                            <i class="fas fa-sort"></i>
                                        <?php endif; ?>
                                    </th>
                                    <th class="sortable" onclick="sortTable('price')">
                                        Price
                                        <?php if ($sort == 'price'): ?>
                                            <i class="fas fa-sort-<?php echo strtolower($order); ?>"></i>
                                        <?php else: ?>
                                            <i class="fas fa-sort"></i>
                                        <?php endif; ?>
                                    </th>
                                    <th class="sortable" onclick="sortTable('stock')">
                                        Stock
                                        <?php if ($sort == 'stock'): ?>
                                            <i class="fas fa-sort-<?php echo strtolower($order); ?>"></i>
                                        <?php else: ?>
                                            <i class="fas fa-sort"></i>
                                        <?php endif; ?>
                                    </th>
                                    <th class="sortable" onclick="sortTable('performance')">
                                        Performance
                                        <?php if ($sort == 'performance'): ?>
                                            <i class="fas fa-sort-<?php echo strtolower($order); ?>"></i>
                                        <?php else: ?>
                                            <i class="fas fa-sort"></i>
                                        <?php endif; ?>
                                    </th>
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
                                                <?php if (!empty($row['image'])): ?>
                                                    <img src="<?php echo htmlspecialchars($row['image']); ?>"
                                                        class="component-image" alt="<?php echo htmlspecialchars($row['name']); ?>">
                                                <?php else: ?>
                                                    <div
                                                        class="component-image bg-light d-flex align-items-center justify-content-center">
                                                        <i class="fas fa-microchip text-muted"></i>
                                                    </div>
                                                <?php endif; ?>
                                            </td>
                                            <td><?php echo htmlspecialchars($row['name']); ?></td>
                                            <td>
                                                <div class="d-flex align-items-center">
                                                    <div class="avatar-sm bg-primary rounded-circle d-flex align-items-center justify-content-center me-2"
                                                        style="width: 32px; height: 32px;">
                                                        <span
                                                            class="text-white fw-bold"><?php echo strtoupper(substr($row['owner_name'], 0, 1)); ?></span>
                                                    </div>
                                                    <?php echo htmlspecialchars($row['owner_name']); ?>
                                                </div>
                                            </td>
                                            <td>
                                                <span
                                                    class="badge badge-category badge-category-<?php echo strtolower($row['category']); ?>">
                                                    <?php echo htmlspecialchars($row['category']); ?>
                                                </span>
                                            </td>
                                            <td><?php echo htmlspecialchars($row['brand']); ?></td>
                                            <td>₱<?php echo number_format($row['price'], 2); ?></td>
                                            <td><?php echo (int) $row['stock']; ?></td>
                                            <td class="text-capitalize"><?php echo htmlspecialchars($row['performance']); ?>
                                            </td>
                                            <td><?php echo date('M d, Y', strtotime($row['created_at'])); ?></td>
                                            <td>
                                                <div class="dropdown">
                                                    <button class="btn btn-sm btn-outline-secondary dropdown-toggle"
                                                        type="button" id="actionsDropdown<?php echo $row['id']; ?>"
                                                        data-bs-toggle="dropdown" aria-expanded="false">
                                                        <i class="fas fa-ellipsis-v"></i>
                                                    </button>
                                                    <ul class="dropdown-menu dropdown-menu-end"
                                                        aria-labelledby="actionsDropdown<?php echo $row['id']; ?>">
                                                        <!-- View removed -->
                                                        <li><button class="dropdown-item" type="button" onclick="editComponent(<?php echo $row['id']; ?>)"><i class="fas fa-edit me-2"></i>Edit</button></li>
                                                        <li>
                                                            <hr class="dropdown-divider">
                                                        </li>
                                                        <li><a class="dropdown-item text-danger"
                                                                href="manage_components.php?action=delete&id=<?php echo $row['id']; ?>"
                                                                onclick="return confirm('Are you sure you want to delete this component?');"><i
                                                                    class="fas fa-trash me-2"></i>Delete</a></li>
                                                    </ul>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endwhile; ?>
                                <?php else: ?>
                                    <tr>
                                        <td colspan="11" class="text-center py-4">
                                            <i class="fas fa-microchip fa-3x text-muted mb-3"></i>
                                            <h5 class="text-muted">No components found</h5>
                                            <?php if (!empty($search) || !empty($category) || !empty($brand)): ?>
                                                <p class="text-muted">Try adjusting your search criteria or filters</p>
                                                <a href="manage_components.php" class="btn btn-primary">Clear All</a>
                                            <?php else: ?>
                                                <p class="text-muted">No components in the database yet</p>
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
                                        <a class="page-link"
                                            href="?page=<?php echo $page - 1; ?>&sort=<?php echo $sort; ?>&order=<?php echo $order; ?>&search=<?php echo urlencode($search); ?>&category=<?php echo urlencode($category); ?>&brand=<?php echo urlencode($brand); ?>&per_page=<?php echo $items_per_page; ?>"
                                            <?php echo ($page <= 1) ? 'tabindex="-1" aria-disabled="true"' : ''; ?>>Previous</a>
                                    </li>
                                    <?php for ($i = 1; $i <= $total_pages; $i++): ?>
                                        <li class="page-item <?php echo ($page == $i) ? 'active' : ''; ?>">
                                            <a class="page-link"
                                                href="?page=<?php echo $i; ?>&sort=<?php echo $sort; ?>&order=<?php echo $order; ?>&search=<?php echo urlencode($search); ?>&category=<?php echo urlencode($category); ?>&brand=<?php echo urlencode($brand); ?>&per_page=<?php echo $items_per_page; ?>"><?php echo $i; ?></a>
                                        </li>
                                    <?php endfor; ?>
                                    <li class="page-item <?php echo ($page >= $total_pages) ? 'disabled' : ''; ?>">
                                        <a class="page-link"
                                            href="?page=<?php echo $page + 1; ?>&sort=<?php echo $sort; ?>&order=<?php echo $order; ?>&search=<?php echo urlencode($search); ?>&category=<?php echo urlencode($category); ?>&brand=<?php echo urlencode($brand); ?>&per_page=<?php echo $items_per_page; ?>"
                                            <?php echo ($page >= $total_pages) ? 'tabindex="-1" aria-disabled="true"' : ''; ?>>Next</a>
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
                    <h5 class="modal-title" id="imageModalTitle">Component Image</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body text-center">
                    <img id="modalImage" src="" alt="Component Image" class="img-fluid">
                </div>
            </div>
        </div>
    </div>

    <!-- Add Component Modal -->
    <div class="modal fade" id="addComponentModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Add New Component</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <form id="addComponentForm" method="POST" action="add_component.php">
                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">Component Name</label>
                                    <input type="text" class="form-control" name="name" required>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">Category</label>
                                    <select class="form-select" name="category" required>
                                        <option value="CPU">CPU</option>
                                        <option value="GPU">GPU</option>
                                        <option value="RAM">RAM</option>
                                        <option value="Storage">Storage</option>
                                        <option value="Motherboard">Motherboard</option>
                                        <option value="PSU">PSU</option>
                                        <option value="Case">Case</option>
                                        <option value="Other">Other</option>
                                    </select>
                                </div>
                            </div>
                        </div>
                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">Brand</label>
                                    <input type="text" class="form-control" name="brand" required>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">Price</label>
                                    <input type="number" step="0.01" class="form-control" name="price" required>
                                </div>
                            </div>
                        </div>
                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">Stock</label>
                                    <input type="number" class="form-control" name="stock" required>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">Performance</label>
                                    <select class="form-select" name="performance" required>
                                        <option value="low">Low</option>
                                        <option value="medium">Medium</option>
                                        <option value="high">High</option>
                                        <option value="extreme">Extreme</option>
                                    </select>
                                </div>
                            </div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Description</label>
                            <textarea class="form-control" name="description" rows="3"></textarea>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Image URL</label>
                            <input type="url" class="form-control" name="image">
                        </div>
                    </form>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                    <button type="submit" form="addComponentForm" class="btn btn-primary">Add Component</button>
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

            window.location.href = 'manage_components.php?' + urlParams.toString();
        }

        function filterByCategory(category) {
            const urlParams = new URLSearchParams(window.location.search);

            // Remove page parameter when filtering to start from page 1
            urlParams.delete('page');

            if (category) {
                urlParams.set('category', category);
            } else {
                urlParams.delete('category');
            }

            window.location.href = 'manage_components.php?' + urlParams.toString();
        }

        function showImageModal(imageSrc, componentName) {
            document.getElementById('modalImage').src = imageSrc;
            document.getElementById('imageModalTitle').textContent = 'Component Image - ' + componentName;
        }

        // Auto-hide alerts after 5 seconds
        $(document).ready(function () {
            setTimeout(function () {
                $('.alert').fadeOut('slow');
            }, 5000);

            // Logout moved to Settings page; no logout button on this page.

            // Image preview functionality
            $('.component-image').on('click', function () {
                const imageSrc = $(this).attr('src');
                const componentName = $(this).closest('tr').find('td:nth-child(3)').text();
                showImageModal(imageSrc, componentName);
            });

                // Edit component: open modal and populate
                window.editComponent = function(id) {
                    $.getJSON('manage_components.php', { ajax: 1, act: 'get_component', id: id })
                        .done(function(resp) {
                            if (resp.success) {
                                var c = resp.component;
                                $('#editCompId').val(c.id);
                                $('#editCompName').val(c.name);
                                $('#editCompCategory').val(c.category);
                                $('#editCompBrand').val(c.brand);
                                $('#editCompPrice').val(c.price);
                                $('#editCompStock').val(c.stock);
                                $('#editCompPerformance').val(c.performance);
                                $('#editCompDescription').val(c.description);
                                $('#editCompImage').val(c.image);
                                $('#editCompAlert').removeClass('alert-success alert-danger').addClass('d-none').text('');
                                var modal = new bootstrap.Modal(document.getElementById('editComponentModal'));
                                modal.show();
                            } else {
                                alert(resp.error || 'Failed to load component');
                            }
                        })
                        .fail(function () { alert('Failed to fetch component data'); });
                };

                // Save edited component
                $('#saveEditCompBtn').on('click', function(e) {
                    e.preventDefault();
                    var $btn = $(this);
                    $btn.prop('disabled', true).text('Saving...');
                    var formData = $('#editComponentForm').serialize();
                    $.post('manage_components.php?ajax=1&act=update_component', formData, function(resp) {
                        if (resp && resp.success) {
                            var modalEl = document.getElementById('editComponentModal');
                            var modal = bootstrap.Modal.getInstance(modalEl);
                            if (modal) modal.hide();
                            alert(resp.message || 'Component updated');
                            location.reload();
                        } else {
                            $('#editCompAlert').removeClass('d-none alert-success').addClass('alert-danger').text(resp.error || 'Update failed');
                        }
                    }, 'json').fail(function() {
                        $('#editCompAlert').removeClass('d-none alert-success').addClass('alert-danger').text('Request failed');
                    }).always(function() { $btn.prop('disabled', false).text('Save Changes'); });
                });

            // Add click handlers for category filter boxes
            $('.category-filter').on('click', function (e) {
                e.preventDefault();
                const category = $(this).data('category');
                filterByCategory(category);
            });

            // Clear category filter
            $('#clearCategoryFilter').on('click', function (e) {
                e.preventDefault();
                filterByCategory('');
            });

            // Clear all filters
            $('#clearAllFilters').on('click', function (e) {
                e.preventDefault();
                window.location.href = 'manage_components.php';
            });

            // Auto-submit filter form when dropdowns change
            $('#categoryFilter, #brandFilter').on('change', function() {
                $('#filterForm').submit();
            });
        });
    </script>
</body>

</html>