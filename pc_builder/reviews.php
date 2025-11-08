<?php
// reviews.php - Admin: View user reviews/feedback
session_start();
include('db_connect.php');

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit();
}

// Optional: restrict to admins if you store role in session
// if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
//     header('Location: dashboard.php');
//     exit();
// }

// Handle deletion
if (isset($_POST['action']) && $_POST['action'] === 'delete_review' && isset($_POST['review_id'])) {
    $feedback_id = intval($_POST['review_id']);

    // delete from build_feedbacks table
    $del_stmt = mysqli_prepare($conn, "DELETE FROM build_feedbacks WHERE id = ?");
    mysqli_stmt_bind_param($del_stmt, 'i', $feedback_id);

    if (mysqli_stmt_execute($del_stmt)) {
        $_SESSION['message'] = 'Feedback deleted successfully.';
    } else {
        $_SESSION['message'] = 'Failed to delete feedback.';
    }
    header('Location: reviews.php');
    exit();
}

// Create build_feedbacks table if not exists
$create_table = "CREATE TABLE IF NOT EXISTS build_feedbacks (
    id INT AUTO_INCREMENT PRIMARY KEY,
    build_id INT,
    user_id INT,
    rating INT,
    comments TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (build_id) REFERENCES user_builds(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
)";
mysqli_query($conn, $create_table);

// Fetch feedback with user info and build details
$sql = "SELECT bf.*, u.name AS user_name, u.email AS user_email, 
        ub.components, ub.score AS build_score
        FROM build_feedbacks bf
        LEFT JOIN users u ON bf.user_id = u.id
        LEFT JOIN user_builds ub ON bf.build_id = ub.id
        ORDER BY bf.created_at DESC";
$res = mysqli_query($conn, $sql);

// Get feedback statistics
$stats_query = "SELECT 
    COUNT(*) as total_reviews,
    AVG(rating) as avg_rating,
    SUM(CASE WHEN rating = 5 THEN 1 ELSE 0 END) as five_star,
    SUM(CASE WHEN rating = 4 THEN 1 ELSE 0 END) as four_star,
    SUM(CASE WHEN rating = 3 THEN 1 ELSE 0 END) as three_star,
    SUM(CASE WHEN rating = 2 THEN 1 ELSE 0 END) as two_star,
    SUM(CASE WHEN rating = 1 THEN 1 ELSE 0 END) as one_star
FROM build_feedbacks";
$stats_result = mysqli_query($conn, $stats_query);
$stats = mysqli_fetch_assoc($stats_result);

// Assign counts to variables
$total_reviews = (int) $stats['total_reviews'];
$avg_rating = round($stats['avg_rating'], 1);
$five_star = (int) $stats['five_star'];
$four_star = (int) $stats['four_star'];
$three_star = (int) $stats['three_star'];
$two_star = (int) $stats['two_star'];
$one_star = (int) $stats['one_star'];
// AJAX endpoint: return review stats as JSON
if (isset($_GET['ajax']) && $_GET['ajax'] == '1' && isset($_GET['act']) && $_GET['act'] == 'stats') {
    header('Content-Type: application/json');
    $out = [
        'success' => true,
        'total_reviews' => (int)$stats['total_reviews'],
        'avg_rating' => $stats['avg_rating'] !== null ? round((float)$stats['avg_rating'], 2) : null,
        'five_star' => (int)$stats['five_star'],
        'four_star' => (int)$stats['four_star'],
        'three_star' => (int)$stats['three_star'],
        'two_star' => (int)$stats['two_star'],
        'one_star' => (int)$stats['one_star'],
    ];
    echo json_encode($out);
    exit();
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reviews & Feedback - PC Builder Admin</title>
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

        .stats-card.total {
            border-left-color: #0d6efd;
        }

        .stats-card.avg-rating {
            border-left-color: #ffc107;
        }

        .stats-card.five-star {
            border-left-color: #198754;
        }

        .stats-card.four-star {
            border-left-color: #20c997;
        }

        .stats-card.three-star {
            border-left-color: #fd7e14;
        }

        .stats-card.two-star {
            border-left-color: #dc3545;
        }

        .stats-card.one-star {
            border-left-color: #6c757d;
        }

        .rating-stars {
            color: #ffc107;
        }

        .btn-icon {
            padding: 0.5rem;
            margin: 0 0.25rem;
            border-radius: 8px;
            transition: all 0.2s ease;
        }

        .btn-view {
            color: #0dcaf0;
            border: 1px solid rgba(13, 202, 240, 0.2);
        }

        .btn-delete {
            color: #dc3545;
            border: 1px solid rgba(220, 53, 69, 0.2);
        }

        .btn-icon:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(0, 0, 0, 0.15);
        }

        .btn-view:hover {
            background: rgba(13, 202, 240, 0.1);
        }

        .btn-delete:hover {
            background: rgba(220, 53, 69, 0.1);
        }

        .comment-preview {
            max-width: 300px;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        .dropdown-item-form {
            padding: 0;
            margin: 0;
        }

        .dropdown-item-form .dropdown-item {
            padding: .25rem 1rem;
            display: block;
            width: 100%;
            border: none;
            background: none;
            text-align: left;
            cursor: pointer;
        }

        .dropdown-item-form .dropdown-item:hover {
            background-color: #f8f9fa;
        }

        .table .dropdown-menu {
            min-width: 120px;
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
                <a class="nav-link" href="manage_components.php">
                    <i class="fas fa-microchip"></i> PC Components
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link active" href="reviews.php">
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
            <?php if (isset($_SESSION['message'])): ?>
                <div class="alert alert-success alert-dismissible fade show" role="alert">
                    <?php echo $_SESSION['message'];
                    unset($_SESSION['message']); ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>

            <div class="d-flex justify-content-between align-items-center mb-4">
                <h2 class="fw-bold text-dark">User Reviews & Feedback</h2>
                <div class="text-end">
                    <p class="text-muted mb-1"><?php echo date('l, F j, Y'); ?></p>
                    <p class="text-muted mb-0"><?php echo date('h:i A'); ?></p>
                </div>
            </div>

            <!-- Statistics Cards -->
            <div class="row mb-4 stats-row">
                <div class="col-xl-3 col-md-6 mb-3">
                    <div class="stats-card total">
                        <div class="d-flex justify-content-between align-items-center">
                            <div>
                                <h4 class="fw-bold"><?php echo $total_reviews; ?></h4>
                                <p class="text-muted mb-0">Total Reviews</p>
                            </div>
                            <div class="text-primary">
                                <i class="fas fa-comments fa-2x"></i>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-xl-3 col-md-6 mb-3">
                    <div class="stats-card avg-rating">
                        <div class="d-flex justify-content-between align-items-center">
                            <div>
                                <h4 class="fw-bold"><?php echo $avg_rating; ?>/5</h4>
                                <p class="text-muted mb-0">Average Rating</p>
                            </div>
                            <div class="text-warning">
                                <i class="fas fa-star fa-2x"></i>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-xl-3 col-md-6 mb-3">
                    <div class="stats-card five-star">
                        <div class="d-flex justify-content-between align-items-center">
                            <div>
                                <h4 class="fw-bold"><?php echo $five_star; ?></h4>
                                <p class="text-muted mb-0">5-Star Reviews</p>
                            </div>
                            <div class="text-success">
                                <i class="fas fa-star fa-2x"></i>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-xl-3 col-md-6 mb-3">
                    <div class="stats-card four-star">
                        <div class="d-flex justify-content-between align-items-center">
                            <div>
                                <h4 class="fw-bold"><?php echo $four_star; ?></h4>
                                <p class="text-muted mb-0">4-Star Reviews</p>
                            </div>
                            <div class="text-teal">
                                <i class="fas fa-star fa-2x"></i>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-xl-3 col-md-6 mb-3">
                    <div class="stats-card three-star">
                        <div class="d-flex justify-content-between align-items-center">
                            <div>
                                <h4 class="fw-bold"><?php echo $three_star; ?></h4>
                                <p class="text-muted mb-0">3-Star Reviews</p>
                            </div>
                            <div class="text-orange">
                                <i class="fas fa-star fa-2x"></i>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-xl-3 col-md-6 mb-3">
                    <div class="stats-card two-star">
                        <div class="d-flex justify-content-between align-items-center">
                            <div>
                                <h4 class="fw-bold"><?php echo $two_star; ?></h4>
                                <p class="text-muted mb-0">2-Star Reviews</p>
                            </div>
                            <div class="text-danger">
                                <i class="fas fa-star fa-2x"></i>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-xl-3 col-md-6 mb-3">
                    <div class="stats-card one-star">
                        <div class="d-flex justify-content-between align-items-center">
                            <div>
                                <h4 class="fw-bold"><?php echo $one_star; ?></h4>
                                <p class="text-muted mb-0">1-Star Reviews</p>
                            </div>
                            <div class="text-secondary">
                                <i class="fas fa-star fa-2x"></i>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Reviews Table -->
            <div class="card table-card">
                <div class="card-header">
                    <div class="row align-items-center">
                        <div class="col-md-6">
                            <h5 class="card-title mb-0">Review Management</h5>
                            <p class="text-muted mb-0">Manage user reviews and feedback</p>
                        </div>
                    </div>
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table id="reviewsTable" class="table table-hover">
                            <thead class="table-light">
                                <tr>
                                    <th>#</th>
                                    <th>User</th>
                                    <th>Email</th>
                                    <th>Rating</th>
                                    <th>Comment</th>
                                    <th>Build Info</th>
                                    <th>Created At</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if ($res && mysqli_num_rows($res) > 0):
                                    while ($row = mysqli_fetch_assoc($res)):
                                        $id = intval($row['id']);
                                        $user = htmlspecialchars($row['user_name'] ?: 'Guest');
                                        $email = htmlspecialchars($row['user_email'] ?: '');
                                        $rating = intval($row['rating'] ?? 0);
                                        $comment = htmlspecialchars($row['comments'] ?? '');
                                        $short = (strlen($comment) > 80) ? substr($comment, 0, 80) . '...' : $comment;
                                        $created = date('M d, Y', strtotime($row['created_at']));
                                        ?>
                                        <tr>
                                            <td><?php echo $id; ?></td>
                                            <td>
                                                <div class="d-flex align-items-center">
                                                    <div class="avatar-sm bg-primary rounded-circle d-flex align-items-center justify-content-center me-2"
                                                        style="width: 32px; height: 32px;">
                                                        <span
                                                            class="text-white fw-bold"><?php echo strtoupper(substr($user, 0, 1)); ?></span>
                                                    </div>
                                                    <?php echo $user; ?>
                                                </div>
                                            </td>
                                            <td><?php echo $email; ?></td>
                                            <td>
                                                <div class="rating-stars">
                                                    <?php for ($i = 0; $i < 5; $i++): ?>
                                                        <?php if ($i < $rating): ?>
                                                            <i class="fas fa-star"></i>
                                                        <?php else: ?>
                                                            <i class="far fa-star"></i>
                                                        <?php endif; ?>
                                                    <?php endfor; ?>
                                                </div>
                                            </td>
                                            <td class="comment-preview" title="<?php echo $comment; ?>"><?php echo $short; ?></td>
                                            <td>
                                                <?php 
                                                $build_components = json_decode($row['components'], true);
                                                if ($build_components) {
                                                    echo "<small class='text-muted'>Build Score: " . htmlspecialchars($row['build_score']) . "</small><br>";
                                                    if (isset($build_components['cpu'])) {
                                                        echo "<small class='text-muted'>CPU: " . htmlspecialchars($build_components['cpu']) . "</small>";
                                                    }
                                                }
                                                ?>
                                            </td>
                                            <td><?php echo $created; ?></td>
                                            <td>
                                                <div class="dropdown">
                                                    <button class="btn btn-light btn-sm dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                                                        <i class="fas fa-ellipsis-v"></i>
                                                    </button>
                                                    <ul class="dropdown-menu dropdown-menu-end">
                                                        <li>
                                                            <a class="dropdown-item btn-view-review" href="#" 
                                                                data-id="<?php echo $id; ?>" 
                                                                data-user="<?php echo $user; ?>" 
                                                                data-email="<?php echo $email; ?>" 
                                                                data-rating="<?php echo $rating; ?>" 
                                                                data-comment="<?php echo htmlspecialchars($comment, ENT_QUOTES); ?>">
                                                                <i class="fas fa-eye me-2"></i> View Details
                                                            </a>
                                                        </li>
                                                        <li>
                                                            <form method="post" class="dropdown-item-form">
                                                                <input type="hidden" name="action" value="delete_review">
                                                                <input type="hidden" name="review_id" value="<?php echo $id; ?>">
                                                                <button type="submit" class="dropdown-item text-danger" 
                                                                    onclick="return confirm('Are you sure you want to delete this review?');">
                                                                    <i class="fas fa-trash-alt me-2"></i> Delete Review
                                                                </button>
                                                            </form>
                                                        </li>
                                                    </ul>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endwhile; else: ?>
                                    <tr>
                                        <td colspan="7" class="text-center py-4">
                                            <i class="fas fa-comments fa-3x text-muted mb-3"></i>
                                            <h5 class="text-muted">No reviews found</h5>
                                            <p class="text-muted">No reviews have been submitted yet.</p>
                                        </td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </main>

    <!-- View Modal -->
    <div class="modal fade" id="viewModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Review Details</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="row mb-3">
                        <div class="col-md-6">
                            <p><strong>User:</strong> <span id="mvUser"></span></p>
                        </div>
                        <div class="col-md-6">
                            <p><strong>Email:</strong> <span id="mvEmail"></span></p>
                        </div>
                    </div>
                    <div class="row mb-3">
                        <div class="col-md-6">
                            <p><strong>Rating:</strong> <span id="mvRating"></span></p>
                        </div>
                        <div class="col-md-6">
                            <p><strong>Review ID:</strong> <span id="mvId"></span></p>
                        </div>
                    </div>
                    <hr />
                    <div class="mb-3">
                        <strong>Comment:</strong>
                        <p id="mvComment" class="mt-2 p-3 bg-light rounded" style="white-space:pre-wrap;"></p>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>

    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.datatables.net/1.11.5/js/jquery.dataTables.min.js"></script>
    <script src="https://cdn.datatables.net/1.11.5/js/dataTables.bootstrap5.min.js"></script>
    <script>
        $(document).ready(function () {
            // Initialize DataTable
            $('#reviewsTable').DataTable({
                pageLength: 10,
                order: [[0, 'desc']]
            });

            // View review functionality
            $('.btn-view-review').on('click', function () {
                var btn = $(this);
                $('#mvId').text(btn.data('id'));
                $('#mvUser').text(btn.data('user'));
                $('#mvEmail').text(btn.data('email'));

                var r = parseInt(btn.data('rating')) || 0;
                var stars = '';
                for (var i = 0; i < 5; i++) {
                    if (i < r) stars += '<i class="fas fa-star text-warning"></i> ';
                    else stars += '<i class="far fa-star text-muted"></i> ';
                }
                $('#mvRating').html(stars + ' (' + r + '/5)');

                $('#mvComment').text(btn.data('comment'));

                var modal = new bootstrap.Modal(document.getElementById('viewModal'));
                modal.show();
            });

            // Auto-hide alerts after 5 seconds
            setTimeout(function () {
                $('.alert').fadeOut('slow');
            }, 5000);

            // Logout moved to Settings page; no logout button on this page.
        });
    </script>
</body>

</html>