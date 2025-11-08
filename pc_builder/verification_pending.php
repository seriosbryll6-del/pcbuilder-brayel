<?php
include('db_connect.php');
session_start();

// Check if user is store owner
if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] != 'store_owner') {
    header('Location: login.php');
    exit();
}

// Fetch user data
$user_id = $_SESSION['user_id'];
$user_query = mysqli_query($conn, "SELECT * FROM users WHERE id = $user_id");
$user = mysqli_fetch_assoc($user_query);
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <link rel="icon" href="assets/images/logo.png" type="image/png">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Verification Pending | PC Builder</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <style>
        body {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
        min-height: 100vh;
        /* keep background full-height; centering will be handled on the container to avoid nested-flex quirks */
        }
        /* Make the Bootstrap container a full-height flexbox so the inner card centers exactly */
        .container {
            min-height: 100vh; /* full viewport height */
            display: flex;
            align-items: center; /* vertical centering */
            justify-content: center; /* horizontal centering */
            padding-top: 0; /* remove default top spacing that can offset centering */
            padding-bottom: 0;
        }

        .verification-card {
            background: white;
            border-radius: 15px;
            box-shadow: 0 15px 35px rgba(0, 0, 0, 0.1);
            max-width: 720px; /* slightly wider */
            width: 100%;
        }
    </style>
</head>

<body>
    <div class="container">
        <div class="row justify-content-center">
            <div class="col-md-10 col-lg-8">
                <div class="verification-card p-5 text-center">
                    <div class="mb-4">
                        <i class="fas fa-clock fa-4x text-warning mb-3"></i>
                        <h2>Verification Pending</h2>
                    </div>

                    <div class="alert alert-info">
                        <h5>Thank you for registering as a Store Owner!</h5>
                        <p class="mb-0">
                            Your government ID is currently under review. This process usually takes 1-2 business days.
                            You will receive an email notification once your account has been verified.
                        </p>
                    </div>

                    <div class="mb-4">
                        <h5>What happens next?</h5>
                        <div class="row text-start mt-3">
                            <div class="col-md-6">
                                <div class="d-flex mb-3">
                                    <div class="flex-shrink-0">
                                        <i class="fas fa-search text-primary me-3"></i>
                                    </div>
                                    <div>
                                        <h6>Document Review</h6>
                                        <small class="text-muted">Our team will verify your government ID</small>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="d-flex mb-3">
                                    <div class="flex-shrink-0">
                                        <i class="fas fa-envelope text-success me-3"></i>
                                    </div>
                                    <div>
                                        <h6>Email Notification</h6>
                                        <small class="text-muted">You'll receive an email once verified</small>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="d-grid gap-2">
                        <a href="logout.php" class="btn btn-outline-primary">Logout</a>
                        <a href="index.php" class="btn btn-primary">Return to Homepage</a>
                    </div>

                    <div class="mt-4">
                        <small class="text-muted">
                            Need help? <a href="mailto:support@pcbuilder.com" class="text-decoration-none">Contact
                                Support</a>
                        </small>
                    </div>
                </div>
            </div>
        </div>
    </div>
</body>

</html>