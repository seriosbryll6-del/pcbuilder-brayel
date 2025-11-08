<?php
// my_builds.php - Display saved PC builds for the logged-in user
session_start();
include('db_connect.php');

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

// Handle build deletion
if (isset($_POST['action']) && $_POST['action'] === 'delete_build' && isset($_POST['build_id'])) {
    $build_id = intval($_POST['build_id']);
    $user_id = intval($_SESSION['user_id']);

    // Only delete if the build belongs to the current user
    $delete_sql = "DELETE FROM user_builds WHERE id = ? AND user_id = ?";
    $stmt = mysqli_prepare($conn, $delete_sql);
    mysqli_stmt_bind_param($stmt, "ii", $build_id, $user_id);

    if (mysqli_stmt_execute($stmt)) {
        $_SESSION['message'] = "Build deleted successfully.";
    } else {
        $_SESSION['message'] = "Failed to delete build.";
    }

    header("Location: my_builds.php");
    exit();
}

// Fetch user's saved builds
$user_id = intval($_SESSION['user_id']);
$builds_sql = "SELECT * FROM user_builds WHERE user_id = ? ORDER BY created_at DESC";
$stmt = mysqli_prepare($conn, $builds_sql);
mysqli_stmt_bind_param($stmt, "i", $user_id);
mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <link rel="icon" href="assets/images/logo.png" type="image/png">
    <title>My Saved Builds - PC Builder</title>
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

        .builds-table {
            background: #ffffff;
            border-radius: 12px;
            padding: 1.5rem;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
            margin-bottom: 1.5rem;
        }

        .builds-table th {
            color: #2c3e50;
            font-weight: 600;
            border-bottom-color: #dee2e6;
            padding: 1rem 0.75rem;
            background-color: #f8f9fa;
        }

        .builds-table td {
            color: #2c3e50;
            border-bottom-color: #dee2e6;
            padding: 1rem 0.75rem;
            vertical-align: middle;
        }

        .builds-table tbody tr:hover {
            background-color: #f8f9fa;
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

        .btn-icon {
            padding: 0.5rem;
            margin: 0 0.25rem;
            border-radius: 8px;
            transition: all 0.2s ease;
        }

        .btn-delete {
            color: #dc3545;
            border: 1px solid rgba(220, 53, 69, 0.2);
        }

        .btn-view {
            color: #0088cc;
            border: 1px solid rgba(0, 136, 204, 0.2);
            background-color: rgba(0, 136, 204, 0.1);
        }

        .btn-icon:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(0, 0, 0, 0.15);
        }

        .btn-delete:hover {
            background: rgba(220, 53, 69, 0.1);
        }

        .btn-view:hover {
            background: rgba(0, 136, 204, 0.2);
        }

        /* Progress Bar */
        .progress {
            background: #31374a;
            border-radius: 6px;
            overflow: hidden;
            height: 6px;
        }

        .progress-bar {
            background: linear-gradient(90deg, #007bff, #00b4ff);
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
            <div class="fw-bold text-primary mt-2" style="font-size: 1.2rem;">PC BUILDER</div>
        </div>
        <?php
        $current_page = basename($_SERVER['PHP_SELF']);
        $submenu_show = ($current_page === 'build_pc.php' || $current_page === 'my_builds.php') ? 'show' : '';
        ?>
        <nav class="nav flex-column">
            <a class="nav-link" href="browse_components.php">
                <i class="fas fa-home"></i> Homepage
            </a>

            <!-- Build PC with collapsible submenu -->
            <a class="nav-link d-flex justify-content-between align-items-center" data-bs-toggle="collapse"
                href="#buildSubmenu" role="button" aria-expanded="<?php echo $submenu_show ? 'true' : 'false'; ?>"
                aria-controls="buildSubmenu">
                <span><i class="fas fa-tools"></i> Build PC</span>
                <i class="fas fa-chevron-down small"></i>
            </a>
            <div class="collapse <?php echo $submenu_show; ?>" id="buildSubmenu">
                <nav class="nav flex-column ms-3">
                    <a class="nav-link <?php echo $current_page === 'build_pc.php' ? 'active' : ''; ?>"
                        href="build_pc.php">
                        <i class="fas fa-wrench"></i> Start Build
                    </a>
                    <a class="nav-link <?php echo $current_page === 'my_builds.php' ? 'active' : ''; ?>"
                        href="my_builds.php">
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
            <h1><i class="fas fa-save me-2"></i>My Saved Builds</h1>
            <a href="build_pc.php" class="btn btn-primary">
                <i class="fas fa-plus me-2"></i>Create New Build
            </a>
        </div>

        <?php if (isset($_SESSION['message'])): ?>
            <div class="alert alert-success alert-dismissible fade show" role="alert">
                <?php echo $_SESSION['message']; ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
            <?php unset($_SESSION['message']); ?>
        <?php endif; ?>

        <div class="builds-table">
            <table class="table table-hover align-middle">
                <thead>
                    <tr>
                        <th>Build ID</th>
                        <th>Components</th>
                        <th>Performance</th>
                        <th>Total Price</th>
                        <th>Score</th>
                        <th>Created</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (mysqli_num_rows($result) > 0): ?>
                        <?php while ($build = mysqli_fetch_assoc($result)): ?>
                            <tr>
                                <td>#<?php echo $build['id']; ?></td>
                                <td>
                                    <?php
                                    $components = json_decode($build['components'], true);
                                    $filled = array_filter($components);
                                    echo count($filled) . " components";

                                    // Get component names
                                    $component_list = [];
                                    foreach ($filled as $type => $id) {
                                        if (strpos($id, 'db') === 0) {
                                            $comp_id = substr($id, 2);
                                            $comp_query = "SELECT name FROM components WHERE id = " . intval($comp_id);
                                            $comp_result = mysqli_query($conn, $comp_query);
                                            if ($comp_data = mysqli_fetch_assoc($comp_result)) {
                                                $component_list[] = $comp_data['name'];
                                            }
                                        }
                                    }
                                    if (!empty($component_list)) {
                                        echo '<br><small class="text-muted">' . implode(', ', $component_list) . '</small>';
                                    }
                                    ?>
                                </td>
                                <td>
                                    <?php
                                    $total_perf = 0;
                                    $perf_items = 0;
                                    foreach ($filled as $type => $id) {
                                        if (strpos($id, 'db') === 0) {
                                            $comp_id = substr($id, 2);
                                            $perf_query = "SELECT performance FROM components WHERE id = " . intval($comp_id);
                                            $perf_result = mysqli_query($conn, $perf_query);
                                            if ($perf_data = mysqli_fetch_assoc($perf_result)) {
                                                switch (strtolower($perf_data['performance'])) {
                                                    case 'high':
                                                        $total_perf += 100;
                                                        break;
                                                    case 'midrange':
                                                    case 'mid':
                                                        $total_perf += 70;
                                                        break;
                                                    case 'low':
                                                        $total_perf += 40;
                                                        break;
                                                }
                                                $perf_items++;
                                            }
                                        }
                                    }
                                    $avg_perf = $perf_items > 0 ? round($total_perf / $perf_items) : 0;
                                    $perf_class = 'success';
                                    if ($avg_perf < 60)
                                        $perf_class = 'warning';
                                    if ($avg_perf < 40)
                                        $perf_class = 'danger';
                                    ?>
                                    <div class="d-flex align-items-center">
                                        <div class="progress flex-grow-1 me-2" style="height: 8px;">
                                            <div class="progress-bar bg-<?php echo $perf_class; ?>" role="progressbar"
                                                style="width: <?php echo $avg_perf; ?>%"></div>
                                        </div>
                                        <small class="text-<?php echo $perf_class; ?> fw-bold"><?php echo $avg_perf; ?>%</small>
                                    </div>
                                </td>
                                <td>
                                    <?php
                                    $total_price = 0;
                                    foreach ($filled as $type => $id) {
                                        if (strpos($id, 'db') === 0) {
                                            $comp_id = substr($id, 2);
                                            $price_query = "SELECT price FROM components WHERE id = " . intval($comp_id);
                                            $price_result = mysqli_query($conn, $price_query);
                                            if ($price_data = mysqli_fetch_assoc($price_result)) {
                                                $total_price += floatval($price_data['price']);
                                            }
                                        }
                                    }
                                    echo '₱' . number_format($total_price, 2);
                                    ?>
                                </td>
                                <td>
                                    <div class="d-flex align-items-center">
                                        <div class="me-2"><?php echo $build['score']; ?></div>
                                        <div class="progress flex-grow-1">
                                            <div class="progress-bar" role="progressbar"
                                                style="width: <?php echo $build['score']; ?>%"></div>
                                        </div>
                                    </div>
                                </td>
                                <td><?php echo date('M j, Y g:ia', strtotime($build['created_at'])); ?></td>
                                <td class="text-end">
                                    <div class="dropdown">
                                        <button class="btn btn-secondary dropdown-toggle" type="button"
                                            data-bs-toggle="dropdown" aria-expanded="false">
                                            Actions
                                        </button>
                                        <ul class="dropdown-menu dropdown-menu-end">
                                            <li>
                                                <a class="dropdown-item"
                                                    href="build_pc.php?load_build=<?php echo $build['id']; ?>">
                                                    <i class="fas fa-eye me-2"></i>View Build
                                                </a>
                                            </li>
                                            <li>
                                                <button type="button" class="dropdown-item btn-edit-build"
                                                    data-id="<?php echo $build['id']; ?>">
                                                    <i class="fas fa-edit me-2"></i>Edit Build
                                                </button>
                                            </li>
                                            <li>
                                                <a class="dropdown-item"
                                                    href="build_pc.php?duplicate=<?php echo $build['id']; ?>">
                                                    <i class="fas fa-copy me-2"></i>Duplicate Build
                                                </a>
                                            </li>
                                            <li>
                                                <a class="dropdown-item" href="print_build.php?build_id=<?php echo $build['id']; ?>" target="_blank" rel="noopener">
                                                    <i class="fas fa-file-pdf me-2"></i>Download as PDF
                                                </a>
                                            </li>
                                            <li>
                                                <hr class="dropdown-divider">
                                            </li>
                                            <li>
                                                <form method="post" class="d-inline">
                                                    <input type="hidden" name="action" value="delete_build">
                                                    <input type="hidden" name="build_id" value="<?php echo $build['id']; ?>">
                                                    <button type="submit" class="dropdown-item text-danger"
                                                        onclick="return confirm('Are you sure you want to delete this build?');">
                                                        <i class="fas fa-trash me-2"></i>Delete Build
                                                    </button>
                                                </form>
                                            </li>
                                        </ul>
                                    </div>
                                </td>
                            </tr>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="7" class="text-center py-4">
                                <div class="text-muted">
                                    <i class="fas fa-folder-open fa-2x mb-2"></i>
                                    <p>No saved builds yet. Start by creating a new build!</p>
                                </div>
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Attach Edit Build handler: redirect to build editor and load the selected build
        document.addEventListener('DOMContentLoaded', function () {
            document.querySelectorAll('.btn-edit-build').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    var id = this.getAttribute('data-id');
                    if (!id) return;
                    // Redirect to build editor and load the build, start at step 1
                    window.location.href = 'build_pc.php?load_build=' + encodeURIComponent(id) + '&step=1';
                });
            });
        });
    </script>
</body>

</html>