<?php
include('db_connect.php');
session_start();
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>PC Builder</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body {
            background: linear-gradient(135deg, #181c24 0%, #232837 100%);
            color: #f8f9fa;
            min-height: 100vh;
        }

        .btn-outline-primary {
            color: #f8f9fa;
            border-color: #f8f9fa;
        }

        .btn-outline-primary:hover {
            background-color: #f8f9fa;
            color: #232837;
        }

        .navbar {
            background: rgba(0, 0, 0, 0.2) !important;
            backdrop-filter: blur(10px);
        }

        h1,
        .lead {
            color: #f8f9fa;
            text-shadow: 0 2px 4px rgba(0, 0, 0, 0.2);
        }
    </style>
</head>

<body>
    <nav class="navbar navbar-expand-lg navbar-dark bg-dark">
        <div class="container">
            <a class="navbar-brand" href="index.php">
                <i class="fas fa-desktop me-2"></i>PC Builder
            </a>
            <div class="navbar-nav ms-auto">
                <?php if (isset($_SESSION['user_id'])): ?>
                    <span class="navbar-text me-3">
                        Welcome, <?php echo $_SESSION['user_name']; ?>
                    </span>
                    <a class="nav-link" href="logout.php">Logout</a>
                <?php else: ?>
                    <a class="nav-link" href="login.php">Login</a>
                    <a class="nav-link" href="register.php">Register</a>
                <?php endif; ?>
            </div>
        </div>
    </nav>

    <div class="container mt-5">
        <div class="text-center">
            <h1>Welcome to PC Builder </h1>
            <p class="lead">Build your dream PC with our comprehensive component catalog</p>

            <?php if (!isset($_SESSION['user_id'])): ?>
                <div class="mt-4">
                    <a href="register.php" class="btn btn-primary btn-lg me-3">Get Started</a>
                    <a href="login.php" class="btn btn-outline-primary btn-lg">Login</a>
                </div>
            <?php else: ?>
                <div class="mt-4">
                    <a href="browse_components.php" class="btn btn-primary btn-lg">Browse Components</a>
                </div>
            <?php endif; ?>
        </div>
    </div>
</body>

</html>