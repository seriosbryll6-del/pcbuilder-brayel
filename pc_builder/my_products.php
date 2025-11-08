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

// Fetch store owner data
$user_query = mysqli_query($conn, "SELECT * FROM users WHERE id = $user_id");
$user = mysqli_fetch_assoc($user_query);

// Handle form submission for adding new component
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['add_component'])) {
    $name = mysqli_real_escape_string($conn, $_POST['name']);
    $category = mysqli_real_escape_string($conn, $_POST['category']);
    $brand = mysqli_real_escape_string($conn, $_POST['brand']);
    $price = mysqli_real_escape_string($conn, $_POST['price']);
    $stock = mysqli_real_escape_string($conn, $_POST['stock']);
    $description = mysqli_real_escape_string($conn, $_POST['description']);
    $performance = mysqli_real_escape_string($conn, $_POST['performance']);

    // Handle image upload
    $image = '';
    if (isset($_FILES['image']) && $_FILES['image']['error'] == 0) {
        $target_dir = "uploads/components/";
        if (!is_dir($target_dir)) {
            mkdir($target_dir, 0777, true);
        }
        $image_name = time() . '_' . basename($_FILES['image']['name']);
        $target_file = $target_dir . $image_name;
        if (move_uploaded_file($_FILES['image']['tmp_name'], $target_file)) {
            $image = $target_file;
        }
    }

    // Category-specific fields
    $specifications = [];

    switch ($category) {
        case 'processor':
            $specifications = [
                'cores' => $_POST['cores'],
                'base_clock' => $_POST['base_clock'],
                'socket_type' => $_POST['socket_type'],
                'wattage' => $_POST['wattage']
            ];
            break;

        case 'graphics_card':
            $specifications = [
                'vram' => $_POST['vram'],
                'memory_type' => $_POST['memory_type'],
                'clock_speed' => $_POST['clock_speed'],
                'power_connectors' => $_POST['power_connectors'],
                'wattage' => $_POST['wattage']
            ];
            break;

        case 'memory':
            $specifications = [
                'capacity' => $_POST['capacity'],
                'type' => $_POST['memory_type'],
                'speed' => $_POST['speed'],
                'modules' => $_POST['modules']
            ];
            break;

        case 'storage':
            $specifications = [
                'capacity' => $_POST['capacity'],
                'type' => $_POST['storage_type'],
                'form_factor' => $_POST['form_factor'],
                'interface' => $_POST['interface']
            ];
            break;

        case 'motherboard':
            $specifications = [
                'socket_type' => $_POST['socket_type'],
                'form_factor' => $_POST['form_factor'],
                'memory_slots' => $_POST['memory_slots'],
                'max_memory' => $_POST['max_memory']
            ];
            break;

        case 'power_supply':
            $specifications = [
                'wattage' => $_POST['wattage'],
                'efficiency_rating' => $_POST['efficiency_rating'],
                'modular' => $_POST['modular']
            ];
            break;

        case 'case':
            $specifications = [
                'form_factor' => $_POST['case_form_factor'],
                'dimensions' => $_POST['dimensions'],
                'expansion_slots' => $_POST['expansion_slots']
            ];
            break;
    }

    $specifications_json = json_encode($specifications);

    // Insert component into database
    $insert_query = "INSERT INTO components (user_id, name, category, brand, price, stock, description, image, specifications, performance) 
                    VALUES ('$user_id', '$name', '$category', '$brand', '$price', '$stock', '$description', '$image', '$specifications_json', '$performance')";

    if (mysqli_query($conn, $insert_query)) {
        $success_message = "Component added successfully!";
    } else {
        $error_message = "Error adding component: " . mysqli_error($conn);
    }
}

// Handle component update
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['update_component'])) {
    $component_id = intval($_POST['component_id']);
    $name = mysqli_real_escape_string($conn, $_POST['name']);
    $category = mysqli_real_escape_string($conn, $_POST['category']);
    $brand = mysqli_real_escape_string($conn, $_POST['brand']);
    $price = mysqli_real_escape_string($conn, $_POST['price']);
    $stock = mysqli_real_escape_string($conn, $_POST['stock']);
    $description = mysqli_real_escape_string($conn, $_POST['description']);
    $performance = mysqli_real_escape_string($conn, $_POST['performance']);

    // Handle image upload
    $image = '';
    if (isset($_FILES['image']) && $_FILES['image']['error'] == 0) {
        $target_dir = "uploads/components/";
        if (!is_dir($target_dir)) {
            mkdir($target_dir, 0777, true);
        }
        $image_name = time() . '_' . basename($_FILES['image']['name']);
        $target_file = $target_dir . $image_name;
        if (move_uploaded_file($_FILES['image']['tmp_name'], $target_file)) {
            $image = $target_file;
        }
    }

    // Category-specific fields
    $specifications = [];

    switch ($category) {
        case 'processor':
            $specifications = [
                'cores' => $_POST['cores'],
                'base_clock' => $_POST['base_clock'],
                'socket_type' => $_POST['socket_type'],
                'wattage' => $_POST['wattage']
            ];
            break;

        case 'graphics_card':
            $specifications = [
                'vram' => $_POST['vram'],
                'memory_type' => $_POST['memory_type'],
                'clock_speed' => $_POST['clock_speed'],
                'power_connectors' => $_POST['power_connectors'],
                'wattage' => $_POST['wattage']
            ];
            break;

        case 'memory':
            $specifications = [
                'capacity' => $_POST['capacity'],
                'type' => $_POST['memory_type'],
                'speed' => $_POST['speed'],
                'modules' => $_POST['modules']
            ];
            break;

        case 'storage':
            $specifications = [
                'capacity' => $_POST['capacity'],
                'type' => $_POST['storage_type'],
                'form_factor' => $_POST['form_factor'],
                'interface' => $_POST['interface']
            ];
            break;

        case 'motherboard':
            $specifications = [
                'socket_type' => $_POST['socket_type'],
                'form_factor' => $_POST['form_factor'],
                'memory_slots' => $_POST['memory_slots'],
                'max_memory' => $_POST['max_memory']
            ];
            break;

        case 'power_supply':
            $specifications = [
                'wattage' => $_POST['wattage'],
                'efficiency_rating' => $_POST['efficiency_rating'],
                'modular' => $_POST['modular']
            ];
            break;

        case 'case':
            $specifications = [
                'form_factor' => $_POST['case_form_factor'],
                'dimensions' => $_POST['dimensions'],
                'expansion_slots' => $_POST['expansion_slots']
            ];
            break;
    }

    $specifications_json = json_encode($specifications);

    // fetch previous stock for out-of-stock notification check
    $prev_stock = null;
    $prev_q = mysqli_query($conn, "SELECT stock, name FROM components WHERE id = $component_id AND user_id = $user_id LIMIT 1");
    if ($prev_q) {
        $prev_row = mysqli_fetch_assoc($prev_q);
        if ($prev_row) {
            $prev_stock = intval($prev_row['stock']);
            $prev_name = $prev_row['name'];
        }
    }

    // Build update query
    $update_query = "UPDATE components SET 
                    name = '$name', 
                    category = '$category', 
                    brand = '$brand', 
                    price = '$price', 
                    stock = '$stock', 
                    description = '$description', 
                    specifications = '$specifications_json', 
                    performance = '$performance'";

    if (!empty($image)) {
        $update_query .= ", image = '$image'";
    }

    $update_query .= " WHERE id = $component_id AND user_id = $user_id";

    if (mysqli_query($conn, $update_query)) {
        $_SESSION['success_message'] = "Component updated successfully!";

        // if stock transitioned from >0 to <=0, notify the owner (out of stock)
        $new_stock_int = intval($stock);
        if ($prev_stock !== null && $prev_stock > 0 && $new_stock_int <= 0) {
            // ensure notifications table exists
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

            $msg_text = "Your product '" . mysqli_real_escape_string($conn, $prev_name ?: $name) . "' is out of stock.";
            $ins_sql = "INSERT INTO store_notifications (owner_id, component_id, buyer_id, type, message) VALUES (" . intval($user_id) . ", " . intval($component_id) . ", NULL, 'out_of_stock', '" . mysqli_real_escape_string($conn, $msg_text) . "')";
            mysqli_query($conn, $ins_sql);
        }
        header("Location: my_products.php");
        exit();
    } else {
        $error_message = "Error updating component: " . mysqli_error($conn);
    }
}

// Handle component deletion
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['delete_component'])) {
    $delete_id = intval($_POST['delete_id']);
    // Verify the component belongs to the current store owner
    $delete_query = "DELETE FROM components WHERE id = $delete_id AND user_id = $user_id";
    if (mysqli_query($conn, $delete_query)) {
        $success_message = "Component deleted successfully!";
    } else {
        $error_message = "Error deleting component: " . mysqli_error($conn);
    }
}

// Handle search and filtering
$search = isset($_GET['search']) ? mysqli_real_escape_string($conn, $_GET['search']) : '';
$category_filter = isset($_GET['category']) ? mysqli_real_escape_string($conn, $_GET['category']) : '';
$performance_filter = isset($_GET['performance']) ? mysqli_real_escape_string($conn, $_GET['performance']) : '';

// Build query for components
$where_conditions = ["user_id = $user_id"];
if (!empty($search)) {
    $where_conditions[] = "(name LIKE '%$search%' OR brand LIKE '%$search%' OR description LIKE '%$search%')";
}
if (!empty($category_filter)) {
    $where_conditions[] = "category = '$category_filter'";
}
if (!empty($performance_filter)) {
    $where_conditions[] = "performance = '$performance_filter'";
}

$where_clause = implode(' AND ', $where_conditions);

// Entries per page and pagination
// Allow only specific per-page options to avoid abuse
$allowed_per_page = [5, 10, 20];
$per_page = isset($_GET['per_page']) ? intval($_GET['per_page']) : 5;
if (!in_array($per_page, $allowed_per_page)) {
    $per_page = 5;
}

$page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
$offset = ($page - 1) * $per_page;

// Get total matching items for pagination
$count_result = mysqli_query($conn, "SELECT COUNT(*) as total FROM components WHERE $where_clause");
$count_row = mysqli_fetch_assoc($count_result);
$total_items = intval($count_row['total']);
$total_pages = ($total_items > 0) ? ceil($total_items / $per_page) : 1;

$components_query = mysqli_query($conn, "SELECT * FROM components WHERE $where_clause ORDER BY created_at DESC LIMIT $per_page OFFSET $offset");

// Get component count by category for the menu
$category_counts_query = mysqli_query($conn, "
    SELECT category, COUNT(*) as count 
    FROM components 
    WHERE user_id = $user_id 
    GROUP BY category
");

$category_counts = [];
while ($row = mysqli_fetch_assoc($category_counts_query)) {
    $category_counts[$row['category']] = $row['count'];
}

// Fetch component data for editing
$edit_component = null;
if (isset($_GET['edit_id'])) {
    $edit_id = intval($_GET['edit_id']);
    $edit_query = mysqli_query($conn, "SELECT * FROM components WHERE id = $edit_id AND user_id = $user_id");
    $edit_component = mysqli_fetch_assoc($edit_query);
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Products | PC Builder</title>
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
            <!-- Sidebar -->
            <nav class="col-md-3 col-lg-2 d-md-block sidebar collapse p-3">
                <div class="position-sticky pt-3">
                    <div class="text-center mb-4">
                        <h4><i class="fas fa-store me-2"></i>My Store</h4>
                        <p class="text-muted">Store Owner Panel</p>
                    </div>

                    <ul class="nav flex-column mb-3">
                        <li class="nav-item">
                            <a class="nav-link" href="store_owner_dashboard.php">
                                <i class="fas fa-tachometer-alt me-2"></i>Dashboard
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link active" href="my_products.php">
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
            <main class="col-md-9 ms-sm-auto col-lg-10 main">
                <div class="d-flex justify-content-between align-items-center mb-4">
                    <h2><i class="fas fa-microchip me-2"></i>My Products</h2>
                    <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addComponentModal">
                        <i class="fas fa-plus me-2"></i>Add New Component
                    </button>
                </div>

                <!-- Success/Error Messages -->
                <?php if (isset($success_message)): ?>
                    <div class="alert alert-success alert-dismissible fade show" role="alert">
                        <i class="fas fa-check-circle me-2"></i><?php echo $success_message; ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                    </div>
                <?php endif; ?>

                <?php if (isset($error_message)): ?>
                    <div class="alert alert-danger alert-dismissible fade show" role="alert">
                        <i class="fas fa-exclamation-circle me-2"></i><?php echo $error_message; ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                    </div>
                <?php endif; ?>

                <!-- Search and Filters -->
                <div class="row mb-4">
                    <div class="col-12">
                        <form method="GET" class="d-flex align-items-center gap-2">
                            <input type="text" name="search" class="form-control" placeholder="Search products..."
                                value="<?php echo htmlspecialchars($search); ?>">

                            <select name="category" class="form-select" style="max-width:220px;">
                                <option value="">All Components</option>
                                <option value="processor" <?php echo ($category_filter == 'processor') ? 'selected' : ''; ?>>Processor (CPU)</option>
                                <option value="graphics_card" <?php echo ($category_filter == 'graphics_card') ? 'selected' : ''; ?>>Graphics Card (GPU)</option>
                                <option value="memory" <?php echo ($category_filter == 'memory') ? 'selected' : ''; ?>>
                                    Memory (RAM)</option>
                                <option value="storage" <?php echo ($category_filter == 'storage') ? 'selected' : ''; ?>>
                                    Storage</option>
                                <option value="motherboard" <?php echo ($category_filter == 'motherboard') ? 'selected' : ''; ?>>Motherboard</option>
                                <option value="power_supply" <?php echo ($category_filter == 'power_supply') ? 'selected' : ''; ?>>Power Supply (PSU)</option>
                                <option value="case" <?php echo ($category_filter == 'case') ? 'selected' : ''; ?>>Case
                                </option>
                            </select>

                            <select name="performance" class="form-select" style="max-width:180px;">
                                <option value="">Any Performance</option>
                                <option value="low" <?php echo ($performance_filter == 'low') ? 'selected' : ''; ?>>Low
                                </option>
                                <option value="midrange" <?php echo ($performance_filter == 'midrange') ? 'selected' : ''; ?>>Midrange</option>
                                <option value="high" <?php echo ($performance_filter == 'high') ? 'selected' : ''; ?>>High
                                </option>
                            </select>

                            <select name="per_page" class="form-select" style="max-width:120px;">
                                <option value="5" <?php echo ($per_page == 5) ? 'selected' : ''; ?>>5</option>
                                <option value="10" <?php echo ($per_page == 10) ? 'selected' : ''; ?>>10</option>
                                <option value="20" <?php echo ($per_page == 20) ? 'selected' : ''; ?>>20</option>
                            </select>

                            <div class="btn-group">
                                <button class="btn btn-outline-primary" type="submit">
                                    <i class="fas fa-search"></i>
                                </button>
                                <a href="my_products.php" class="btn btn-outline-secondary">Clear</a>
                            </div>
                        </form>
                    </div>
                </div>

                <!-- Components Table -->
                <div class="card">
                    <div class="card-header">
                        <h5 class="card-title mb-0">
                            <i class="fas fa-list me-2"></i>My Components
                            <span class="badge bg-primary ms-2"><?php echo $total_items; ?> items</span>
                        </h5>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-hover">
                                <thead>
                                    <tr>
                                        <th>Image</th>
                                        <th>Product Name</th>
                                        <th>Category</th>
                                        <th>Brand</th>
                                        <th>Price</th>
                                        <th>Stock</th>
                                        <th>Performance</th>
                                        <th>Specifications</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if ($components_query && mysqli_num_rows($components_query) > 0): ?>
                                        <?php while ($component = mysqli_fetch_assoc($components_query)):
                                            $specs = json_decode($component['specifications'], true);
                                            ?>
                                            <tr>
                                                <td>
                                                    <?php if (!empty($component['image'])): ?>
                                                        <img src="<?php echo htmlspecialchars($component['image']); ?>"
                                                            alt="<?php echo htmlspecialchars($component['name']); ?>"
                                                            class="component-image">
                                                    <?php else: ?>
                                                        <div
                                                            class="component-image bg-light d-flex align-items-center justify-content-center">
                                                            <i class="fas fa-microchip text-muted"></i>
                                                        </div>
                                                    <?php endif; ?>
                                                </td>
                                                <td>
                                                    <strong><?php echo htmlspecialchars($component['name']); ?></strong>
                                                    <?php if (!empty($component['description'])): ?>
                                                        <br><small
                                                            class="text-muted"><?php echo substr(htmlspecialchars($component['description']), 0, 50); ?>...</small>
                                                    <?php endif; ?>
                                                </td>
                                                <td>
                                                    <span class="badge bg-info text-capitalize">
                                                        <?php echo htmlspecialchars($component['category']); ?>
                                                    </span>
                                                </td>
                                                <td><?php echo htmlspecialchars($component['brand']); ?></td>
                                                <td><strong>₱<?php echo number_format($component['price'], 2); ?></strong></td>
                                                <td>
                                                    <span
                                                        class="badge bg-<?php echo ($component['stock'] > 0) ? 'success' : 'danger'; ?>">
                                                        <?php echo $component['stock']; ?> units
                                                    </span>
                                                </td>
                                                <td>
                                                    <span class="badge bg-<?php
                                                    switch ($component['performance']) {
                                                        case 'low':
                                                            echo 'secondary';
                                                            break;
                                                        case 'midrange':
                                                            echo 'warning';
                                                            break;
                                                        case 'high':
                                                            echo 'danger';
                                                            break;
                                                        default:
                                                            echo 'info';
                                                    }
                                                    ?> text-capitalize">
                                                        <?php echo htmlspecialchars($component['performance']); ?>
                                                    </span>
                                                </td>
                                                <td>
                                                    <?php if ($specs): ?>
                                                        <?php foreach ($specs as $key => $value): ?>
                                                            <span class="badge specs-badge bg-light text-dark">
                                                                <?php echo htmlspecialchars($key); ?>:
                                                                <?php echo htmlspecialchars($value); ?>
                                                            </span>
                                                        <?php endforeach; ?>
                                                    <?php endif; ?>
                                                </td>
                                                <td>
                                                    <div class="dropdown">
                                                        <button class="btn btn-sm btn-outline-secondary dropdown-toggle"
                                                            type="button" id="actionsDropdown<?php echo $component['id']; ?>"
                                                            data-bs-toggle="dropdown" aria-expanded="false">
                                                            <i class="fas fa-ellipsis-v"></i>
                                                        </button>
                                                        <ul class="dropdown-menu dropdown-menu-end"
                                                            aria-labelledby="actionsDropdown<?php echo $component['id']; ?>">
                                                            <li>
                                                                <button class="dropdown-item btn-edit" type="button"
                                                                    data-id="<?php echo $component['id']; ?>">
                                                                    <i class="fas fa-edit me-2"></i>Edit
                                                                </button>
                                                            </li>
                                                            <li>
                                                                <button class="dropdown-item text-danger btn-delete"
                                                                    type="button" data-id="<?php echo $component['id']; ?>"
                                                                    data-name="<?php echo htmlspecialchars($component['name']); ?>">
                                                                    <i class="fas fa-trash me-2"></i>Delete
                                                                </button>
                                                            </li>
                                                        </ul>
                                                    </div>
                                                </td>
                                            </tr>
                                        <?php endwhile; ?>
                                    <?php else: ?>
                                        <tr>
                                            <td colspan="9" class="text-center text-muted py-4">
                                                <i class="fas fa-box-open fa-3x mb-3"></i>
                                                <h5>No components found</h5>
                                                <p>Get started by adding your first component!</p>
                                                <button class="btn btn-primary" data-bs-toggle="modal"
                                                    data-bs-target="#addComponentModal">
                                                    <i class="fas fa-plus me-2"></i>Add New Component
                                                </button>
                                            </td>
                                        </tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                        <!-- Pagination -->
                        <?php if ($total_pages > 1): ?>
                            <nav aria-label="Page navigation">
                                <ul class="pagination justify-content-end mt-3">
                                    <?php
                                    // preserve existing GET params (search, category, performance)
                                    for ($i = 1; $i <= $total_pages; $i++):
                                        $params = $_GET;
                                        $params['page'] = $i;
                                        $link = 'my_products.php?' . http_build_query($params);
                                        ?>
                                        <li class="page-item <?php echo ($i == $page) ? 'active' : ''; ?>">
                                            <a class="page-link" href="<?php echo $link; ?>"><?php echo $i; ?></a>
                                        </li>
                                    <?php endfor; ?>
                                </ul>
                            </nav>
                        <?php endif; ?>
                    </div>
                </div>
            </main>
        </div>
    </div>

    <!-- Delete Confirmation Modal -->
    <div class="modal fade" id="deleteComponentModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Delete Component</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <p>Are you sure you want to delete <strong id="deleteComponentName"></strong>?</p>
                    <p class="text-danger"><i class="fas fa-exclamation-triangle me-2"></i>This action cannot be undone.
                    </p>
                </div>
                <div class="modal-footer">
                    <form method="POST">
                        <input type="hidden" name="delete_id" id="delete_id">
                        <input type="hidden" name="delete_component" value="1">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-danger">Delete Component</button>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <!-- Add/Edit Component Modal -->
    <div class="modal fade" id="addComponentModal" tabindex="-1" aria-labelledby="addComponentModalLabel"
        aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <form method="POST" enctype="multipart/form-data" id="componentForm">
                    <div class="modal-header">
                        <h5 class="modal-title" id="addComponentModalLabel">
                            <?php echo $edit_component ? 'Edit Component' : 'Add New Component'; ?>
                        </h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <?php if ($edit_component): ?>
                            <input type="hidden" name="component_id" value="<?php echo $edit_component['id']; ?>">
                            <input type="hidden" name="update_component" value="1">
                        <?php else: ?>
                            <input type="hidden" name="add_component" value="1">
                        <?php endif; ?>

                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">Component Type</label>
                                    <select name="category" class="form-select" id="componentCategory" required>
                                        <option value="">Select Component Type</option>
                                        <option value="processor" <?php echo ($edit_component && $edit_component['category'] == 'processor') ? 'selected' : ''; ?>>Processor
                                            (CPU)</option>
                                        <option value="graphics_card" <?php echo ($edit_component && $edit_component['category'] == 'graphics_card') ? 'selected' : ''; ?>>Graphics
                                            Card (GPU)</option>
                                        <option value="memory" <?php echo ($edit_component && $edit_component['category'] == 'memory') ? 'selected' : ''; ?>>Memory (RAM)
                                        </option>
                                        <option value="storage" <?php echo ($edit_component && $edit_component['category'] == 'storage') ? 'selected' : ''; ?>>Storage
                                        </option>
                                        <option value="motherboard" <?php echo ($edit_component && $edit_component['category'] == 'motherboard') ? 'selected' : ''; ?>>
                                            Motherboard</option>
                                        <option value="power_supply" <?php echo ($edit_component && $edit_component['category'] == 'power_supply') ? 'selected' : ''; ?>>Power
                                            Supply (PSU)</option>
                                        <option value="case" <?php echo ($edit_component && $edit_component['category'] == 'case') ? 'selected' : ''; ?>>Case</option>
                                    </select>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">Performance Level</label>
                                    <select name="performance" class="form-select" required>
                                        <option value="low" <?php echo ($edit_component && $edit_component['performance'] == 'low') ? 'selected' : ''; ?>>Low Performance
                                        </option>
                                        <option value="midrange" <?php echo ($edit_component && $edit_component['performance'] == 'midrange') ? 'selected' : 'selected'; ?>>
                                            Midrange Performance</option>
                                        <option value="high" <?php echo ($edit_component && $edit_component['performance'] == 'high') ? 'selected' : ''; ?>>High
                                            Performance</option>
                                    </select>
                                </div>
                            </div>
                        </div>

                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">Component Name</label>
                                    <input type="text" name="name" class="form-control"
                                        placeholder="e.g., Intel Core i7-13700K"
                                        value="<?php echo $edit_component ? htmlspecialchars($edit_component['name']) : ''; ?>"
                                        required>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">Brand</label>
                                    <input type="text" name="brand" class="form-control"
                                        placeholder="e.g., Intel, AMD, NVIDIA"
                                        value="<?php echo $edit_component ? htmlspecialchars($edit_component['brand']) : ''; ?>"
                                        required>
                                </div>
                            </div>
                        </div>

                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">Price (₱)</label>
                                    <input type="number" name="price" class="form-control" step="0.01" min="0"
                                        value="<?php echo $edit_component ? $edit_component['price'] : ''; ?>" required>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">Stock Quantity</label>
                                    <input type="number" name="stock" class="form-control" min="0"
                                        value="<?php echo $edit_component ? $edit_component['stock'] : ''; ?>" required>
                                </div>
                            </div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label">Description</label>
                            <textarea name="description" class="form-control" rows="3"
                                placeholder="Detailed description of the component..."><?php echo $edit_component ? htmlspecialchars($edit_component['description']) : ''; ?></textarea>
                        </div>

                        <div class="mb-3">
                            <label class="form-label">Component Image</label>
                            <input type="file" name="image" class="form-control" accept="image/*">
                            <?php if ($edit_component && !empty($edit_component['image'])): ?>
                                <div class="mt-2">
                                    <small class="text-muted">Current image:</small><br>
                                    <img src="<?php echo htmlspecialchars($edit_component['image']); ?>" alt="Current image"
                                        class="component-image mt-1">
                                </div>
                            <?php endif; ?>
                        </div>

                        <!-- Dynamic Specifications based on Component Type -->
                        <div id="specificationsSection">
                            <?php if ($edit_component): ?>
                                <!-- Specifications will be loaded here based on component type -->
                            <?php else: ?>
                                <p class="text-muted">Select a component type to see specifications</p>
                            <?php endif; ?>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary">
                            <?php echo $edit_component ? 'Update Component' : 'Add Component'; ?>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <!-- SweetAlert2 -->
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

    <script>
        // Component type change handler
        function loadSpecifications(category, specifications = null) {
            const specsSection = document.getElementById('specificationsSection');
            let specsHTML = '';

            // Parse specifications if provided
            const specs = specifications ? JSON.parse(specifications) : {};

            switch (category) {
                case 'processor':
                    specsHTML = `
                        <h6 class="mt-4 mb-3">Processor Specifications</h6>
                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">Number of Cores</label>
                                    <input type="number" name="cores" class="form-control" min="1" value="${specs.cores || ''}">
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">Base Clock Speed (GHz)</label>
                                    <input type="number" name="base_clock" class="form-control" step="0.1" min="0" value="${specs.base_clock || ''}">
                                </div>
                            </div>
                        </div>
                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">Socket Type</label>
                                    <input type="text" name="socket_type" class="form-control" placeholder="e.g., LGA1700, AM5" value="${specs.socket_type || ''}">
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">Wattage (TDP)</label>
                                    <input type="number" name="wattage" class="form-control" min="0" placeholder="e.g., 65" value="${specs.wattage || ''}">
                                </div>
                            </div>
                        </div>
                    `;
                    break;

                case 'graphics_card':
                    specsHTML = `
                        <h6 class="mt-4 mb-3">Graphics Card Specifications</h6>
                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">VRAM (GB)</label>
                                    <input type="number" name="vram" class="form-control" min="1" value="${specs.vram || ''}">
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">Memory Type</label>
                                    <select name="memory_type" class="form-select">
                                        <option value="GDDR7" ${specs.memory_type === 'GDDR7' ? 'selected' : ''}>GDDR7</option>
                                        <option value="GDDR6" ${specs.memory_type === 'GDDR6' ? 'selected' : ''}>GDDR6</option>
                                        <option value="GDDR6X" ${specs.memory_type === 'GDDR6X' ? 'selected' : ''}>GDDR6X</option>
                                        <option value="GDDR5" ${specs.memory_type === 'GDDR5' ? 'selected' : ''}>GDDR5</option>
                                        <option value="HBM2" ${specs.memory_type === 'HBM2' ? 'selected' : ''}>HBM2</option>
                                    </select>
                                </div>
                            </div>
                        </div>
                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">Clock Speed (MHz)</label>
                                    <input type="number" name="clock_speed" class="form-control" min="0" value="${specs.clock_speed || ''}">
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">Power Connectors</label>
                                    <input type="text" name="power_connectors" class="form-control" placeholder="e.g., 8-pin + 6-pin" value="${specs.power_connectors || ''}">
                                </div>
                            </div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Wattage</label>
                            <input type="number" name="wattage" class="form-control" min="0" value="${specs.wattage || ''}">
                        </div>
                    `;
                    break;

                case 'memory':
                    specsHTML = `
                        <h6 class="mt-4 mb-3">Memory Specifications</h6>
                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">Capacity (GB)</label>
                                    <input type="number" name="capacity" class="form-control" min="1" value="${specs.capacity || ''}">
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">Memory Type</label>
                                    <select name="memory_type" class="form-select">
                                        <option value="DDR4" ${specs.type === 'DDR4' ? 'selected' : ''}>DDR4</option>
                                        <option value="DDR5" ${specs.type === 'DDR5' ? 'selected' : ''}>DDR5</option>
                                        <option value="DDR3" ${specs.type === 'DDR3' ? 'selected' : ''}>DDR3</option>
                                    </select>
                                </div>
                            </div>
                        </div>
                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">Speed (MHz)</label>
                                    <input type="number" name="speed" class="form-control" min="0" value="${specs.speed || ''}">
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">Number of Modules</label>
                                    <input type="number" name="modules" class="form-control" min="1" value="${specs.modules || '2'}">
                                </div>
                            </div>
                        </div>
                    `;
                    break;

                case 'storage':
                    specsHTML = `
                        <h6 class="mt-4 mb-3">Storage Specifications</h6>
                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">Capacity (GB)</label>
                                    <input type="number" name="capacity" class="form-control" min="1" value="${specs.capacity || ''}">
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">Storage Type</label>
                                    <select name="storage_type" class="form-select">
                                        <option value="SSD" ${specs.type === 'SSD' ? 'selected' : ''}>SSD</option>
                                        <option value="HDD" ${specs.type === 'HDD' ? 'selected' : ''}>HDD</option>
                                        <option value="NVMe" ${specs.type === 'NVMe' ? 'selected' : ''}>NVMe SSD</option>
                                    </select>
                                </div>
                            </div>
                        </div>
                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">Form Factor</label>
                                    <select name="form_factor" class="form-select">
                                        <option value="2.5-inch" ${specs.form_factor === '2.5-inch' ? 'selected' : ''}>2.5-inch</option>
                                        <option value="3.5-inch" ${specs.form_factor === '3.5-inch' ? 'selected' : ''}>3.5-inch</option>
                                        <option value="M.2" ${specs.form_factor === 'M.2' ? 'selected' : ''}>M.2</option>
                                    </select>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">Interface</label>
                                    <input type="text" name="interface" class="form-control" placeholder="e.g., SATA III, PCIe 4.0" value="${specs.interface || ''}">
                                </div>
                            </div>
                        </div>
                    `;
                    break;

                case 'motherboard':
                    specsHTML = `
                        <h6 class="mt-4 mb-3">Motherboard Specifications</h6>
                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">Socket Type</label>
                                    <input type="text" name="socket_type" class="form-control" placeholder="e.g., LGA1700, AM5" value="${specs.socket_type || ''}">
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">Form Factor</label>
                                    <select name="form_factor" class="form-select">
                                        <option value="ATX" ${specs.form_factor === 'ATX' ? 'selected' : ''}>ATX</option>
                                        <option value="Micro-ATX" ${specs.form_factor === 'Micro-ATX' ? 'selected' : ''}>Micro-ATX</option>
                                        <option value="Mini-ITX" ${specs.form_factor === 'Mini-ITX' ? 'selected' : ''}>Mini-ITX</option>
                                    </select>
                                </div>
                            </div>
                        </div>
                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">Memory Slots</label>
                                    <input type="number" name="memory_slots" class="form-control" min="1" value="${specs.memory_slots || '4'}">
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">Max Memory (GB)</label>
                                    <input type="number" name="max_memory" class="form-control" min="1" value="${specs.max_memory || ''}">
                                </div>
                            </div>
                        </div>
                    `;
                    break;

                case 'power_supply':
                    specsHTML = `
                        <h6 class="mt-4 mb-3">Power Supply Specifications</h6>
                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">Wattage</label>
                                    <input type="number" name="wattage" class="form-control" min="0" value="${specs.wattage || ''}">
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">Efficiency Rating</label>
                                    <select name="efficiency_rating" class="form-select">
                                        <option value="80 Plus" ${specs.efficiency_rating === '80 Plus' ? 'selected' : ''}>80 Plus</option>
                                        <option value="80 Plus Bronze" ${specs.efficiency_rating === '80 Plus Bronze' ? 'selected' : ''}>80 Plus Bronze</option>
                                        <option value="80 Plus Silver" ${specs.efficiency_rating === '80 Plus Silver' ? 'selected' : ''}>80 Plus Silver</option>
                                        <option value="80 Plus Gold" ${specs.efficiency_rating === '80 Plus Gold' ? 'selected' : ''}>80 Plus Gold</option>
                                        <option value="80 Plus Platinum" ${specs.efficiency_rating === '80 Plus Platinum' ? 'selected' : ''}>80 Plus Platinum</option>
                                        <option value="80 Plus Titanium" ${specs.efficiency_rating === '80 Plus Titanium' ? 'selected' : ''}>80 Plus Titanium</option>
                                    </select>
                                </div>
                            </div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Modular</label>
                            <select name="modular" class="form-select">
                                <option value="Non-modular" ${specs.modular === 'Non-modular' ? 'selected' : ''}>Non-modular</option>
                                <option value="Semi-modular" ${specs.modular === 'Semi-modular' ? 'selected' : ''}>Semi-modular</option>
                                <option value="Full-modular" ${specs.modular === 'Full-modular' ? 'selected' : ''}>Full-modular</option>
                            </select>
                        </div>
                    `;
                    break;

                case 'case':
                    specsHTML = `
                        <h6 class="mt-4 mb-3">Case Specifications</h6>
                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">Form Factor</label>
                                    <select name="case_form_factor" class="form-select">
                                        <option value="ATX" ${specs.form_factor === 'ATX' ? 'selected' : ''}>ATX</option>
                                        <option value="Micro-ATX" ${specs.form_factor === 'Micro-ATX' ? 'selected' : ''}>Micro-ATX</option>
                                        <option value="Mini-ITX" ${specs.form_factor === 'Mini-ITX' ? 'selected' : ''}>Mini-ITX</option>
                                        <option value="E-ATX" ${specs.form_factor === 'E-ATX' ? 'selected' : ''}>E-ATX</option>
                                    </select>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">Dimensions (H x W x D)</label>
                                    <input type="text" name="dimensions" class="form-control" placeholder="e.g., 450 x 210 x 480 mm" value="${specs.dimensions || ''}">
                                </div>
                            </div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Expansion Slots</label>
                            <input type="number" name="expansion_slots" class="form-control" min="0" value="${specs.expansion_slots || ''}">
                        </div>
                    `;
                    break;

                default:
                    specsHTML = '<p class="text-muted">Select a component type to see specifications</p>';
            }

            specsSection.innerHTML = specsHTML;
        }

        // Initialize component category change handler
        document.getElementById('componentCategory').addEventListener('change', function () {
            const category = this.value;
            loadSpecifications(category);
        });

        // Load specifications for editing
        <?php if ($edit_component): ?>
            document.addEventListener('DOMContentLoaded', function () {
                const category = '<?php echo $edit_component['category']; ?>';
                const specifications = '<?php echo $edit_component['specifications']; ?>';
                loadSpecifications(category, specifications);

                // Show the modal automatically when editing
                const editModal = new bootstrap.Modal(document.getElementById('addComponentModal'));
                editModal.show();
            });
        <?php endif; ?>

        // Handle edit button clicks - FIXED: Use correct file name
        document.querySelectorAll('.btn-edit').forEach(function (btn) {
            btn.addEventListener('click', function () {
                const componentId = this.getAttribute('data-id');
                window.location.href = 'my_products.php?edit_id=' + componentId;
            });
        });

        // Handle delete button clicks
        document.querySelectorAll('.btn-delete').forEach(function (btn) {
            btn.addEventListener('click', function () {
                var id = this.getAttribute('data-id');
                var name = this.getAttribute('data-name');
                document.getElementById('delete_id').value = id;
                document.getElementById('deleteComponentName').textContent = name;
                var deleteModal = new bootstrap.Modal(document.getElementById('deleteComponentModal'));
                deleteModal.show();
            });
        });

        // Logout handling removed from this page; use Store Settings to logout
    </script>
</body>

</html>