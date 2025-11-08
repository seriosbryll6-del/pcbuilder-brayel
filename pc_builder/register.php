<?php
include('db_connect.php');
session_start();

// If user is already logged in, redirect to appropriate page
if (isset($_SESSION['user_id'])) {
    if ($_SESSION['user_role'] == 'admin') {
        header('Location: dashboard.php');
    } else {
        header('Location: index.php');
    }
    exit();
}

$error = '';
$success = '';

// File upload configuration
$upload_dir = 'uploads/government_ids/';
$allowed_types = ['jpg', 'jpeg', 'png', 'pdf'];
$max_size = 5 * 1024 * 1024; // 5MB

// Create upload directory if it doesn't exist
if (!file_exists($upload_dir)) {
    mkdir($upload_dir, 0777, true);
}

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $first_name = mysqli_real_escape_string($conn, $_POST['first_name'] ?? '');
    $last_name = mysqli_real_escape_string($conn, $_POST['last_name'] ?? '');
    $name = trim($first_name . ' ' . $last_name);
    $email = mysqli_real_escape_string($conn, $_POST['email']);
    $password = $_POST['password'];
    $confirm_password = $_POST['confirm_password'];
    $role = mysqli_real_escape_string($conn, $_POST['role']);
    $phone = mysqli_real_escape_string($conn, $_POST['phone'] ?? '');
    $address = mysqli_real_escape_string($conn, $_POST['address'] ?? '');
    $store_name = mysqli_real_escape_string($conn, $_POST['store_name'] ?? '');
    $government_id_path = '';

    // Validation
    if (empty($first_name) || empty($last_name) || empty($email) || empty($password)) {
        $error = "All fields are required! Please provide your first and last name, email, and password.";
    } elseif ($password !== $confirm_password) {
        $error = "Passwords do not match!";
    } elseif (strlen($password) < 6) {
        $error = "Password must be at least 6 characters long!";
    } elseif ($role == 'store_owner' && empty($_FILES['government_id']['name'])) {
        $error = "Government ID is required for store owner registration!";
    } elseif ($role == 'store_owner' && (empty($phone) || empty($address))) {
        $error = "Phone number and address are required for store owner registration!";
    } elseif ($role == 'store_owner' && empty($store_name)) {
        $error = "Store name is required for store owner registration!";
    } else {
        // Check if email already exists
        $check_email = mysqli_query($conn, "SELECT id FROM users WHERE email = '$email'");
        if (mysqli_num_rows($check_email) > 0) {
            $error = "Email already exists!";
        } else {
            // Handle government ID upload for store owners
            if ($role == 'store_owner' && isset($_FILES['government_id']) && $_FILES['government_id']['error'] == 0) {
                $file = $_FILES['government_id'];
                $file_extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
                $file_size = $file['size'];

                // Validate file type
                if (!in_array($file_extension, $allowed_types)) {
                    $error = "Only JPG, PNG, and PDF files are allowed for government ID!";
                } elseif ($file_size > $max_size) {
                    $error = "File size must be less than 5MB!";
                } else {
                    // Generate unique filename
                    $government_id_filename = uniqid() . '_' . time() . '.' . $file_extension;
                    $government_id_path = $upload_dir . $government_id_filename;

                    if (!move_uploaded_file($file['tmp_name'], $government_id_path)) {
                        $error = "Failed to upload government ID. Please try again.";
                    }
                }
            }

            // If no errors, proceed with registration
            if (empty($error)) {
                // Hash password
                $hashed_password = password_hash($password, PASSWORD_DEFAULT);

                // Set verification status
                $verification_status = ($role == 'store_owner') ? 'pending' : 'verified';

        // Ensure users table has a store_name column (for store owners)
        $col_check = mysqli_query($conn, "SHOW COLUMNS FROM users LIKE 'store_name'");
        if (!$col_check || mysqli_num_rows($col_check) == 0) {
            // Add column
            @mysqli_query($conn, "ALTER TABLE users ADD COLUMN store_name VARCHAR(255) DEFAULT NULL");
        }

        // Insert user (include store_name)
        $sql = "INSERT INTO users (name, email, password, role, phone, address, government_id, government_id_verified, status, store_name) 
            VALUES ('$name', '$email', '$hashed_password', '$role', '$phone', '$address', '$government_id_path', '$verification_status', 'active', '" . mysqli_real_escape_string($conn, $store_name) . "')";

                if (mysqli_query($conn, $sql)) {
                    $success = "Registration successful!";

                    // Auto-login after registration
                    $user_id = mysqli_insert_id($conn);
                    $_SESSION['user_id'] = $user_id;
                    $_SESSION['user_name'] = $name;
                    $_SESSION['user_role'] = $role;
                    $_SESSION['user_email'] = $email;

                    // Redirect based on role
                    if ($role == 'store_owner') {
                        // Store owners need verification before accessing dashboard
                        $_SESSION['success'] = "Registration successful! Your account is pending verification.";
                        header('Location: verification_pending.php');
                    } else {
                        // Regular users go directly to home page
                        $_SESSION['success'] = "Registration successful! Welcome to PC Builder Pro.";
                        header('Location: index.php');
                    }
                    exit();
                } else {
                    $error = "Error: " . mysqli_error($conn);
                    // Delete uploaded file if database insertion failed
                    if ($government_id_path && file_exists($government_id_path)) {
                        unlink($government_id_path);
                    }
                }
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Register | PC Builder</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <style>
        body {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }

        .register-card {
            background: white;
            border-radius: 15px;
            box-shadow: 0 15px 35px rgba(0, 0, 0, 0.1);
            overflow: hidden;
        }

        .register-header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 2rem;
            text-align: center;
        }

        /* Make the two role cards equal-height and centered for a balanced layout */
        .row.role-row>.col-md-6 {
            display: flex;
        }

        .role-card {
            border: 2px solid #e9ecef;
            border-radius: 10px;
            padding: 1.5rem;
            margin-bottom: 1rem;
            cursor: pointer;
            transition: all 0.3s ease;

            /* Flex layout to center content and ensure equal height */
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            width: 100%;
            height: 100%;
            min-height: 200px;
            text-align: center;
        }

        .role-card:hover {
            border-color: #667eea;
            transform: translateY(-4px);
            box-shadow: 0 8px 20px rgba(102, 126, 234, 0.12);
        }

        .role-card.selected {
            border-color: #667eea;
            background-color: #f8f9ff;
            box-shadow: 0 10px 30px rgba(102, 126, 234, 0.08);
        }

        .role-icon {
            font-size: 1.5rem;
            margin-bottom: 1rem;
            color: #fff;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            width: 56px;
            height: 56px;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 50%;
        }

        .role-card h5 {
            margin: 0.5rem 0 0.25rem 0;
            font-weight: 600;
        }

        .role-card p {
            margin-bottom: 0.5rem;
            color: #6c757d;
        }

        .role-card small {
            margin-top: 0.5rem;
            display: block;
        }

        .password-strength {
            height: 5px;
            border-radius: 5px;
            margin-top: 5px;
            transition: all 0.3s ease;
        }

        .strength-weak {
            background-color: #dc3545;
            width: 25%;
        }

        .strength-medium {
            background-color: #ffc107;
            width: 50%;
        }

        .strength-strong {
            background-color: #28a745;
            width: 100%;
        }

        .file-upload {
            border: 2px dashed #dee2e6;
            border-radius: 10px;
            padding: 2rem;
            text-align: center;
            transition: all 0.3s ease;
            cursor: pointer;
        }

        .file-upload:hover {
            border-color: #667eea;
            background-color: #f8f9ff;
        }

        .file-upload.dragover {
            border-color: #667eea;
            background-color: #e3f2fd;
        }

        .file-preview {
            max-width: 200px;
            max-height: 200px;
            display: none;
            margin-top: 1rem;
        }

        .required-fields {
            border-left: 4px solid #dc3545;
            padding-left: 1rem;
        }
    </style>
</head>

<body>
    <div class="container">
        <div class="row justify-content-center">
            <div class="col-md-10 col-lg-8">
                <div class="register-card">
                    <div class="register-header">
                        <h2><i class="fas fa-desktop me-2"></i>PC Builder</h2>
                        <p class="mb-0">Create Your Account</p>
                    </div>

                    <div class="p-4 p-md-5">
                        <?php if ($error): ?>
                            <div class="alert alert-danger alert-dismissible fade show" role="alert">
                                <i class="fas fa-exclamation-triangle me-2"></i><?php echo $error; ?>
                                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                            </div>
                        <?php endif; ?>

                        <?php if ($success): ?>
                            <div class="alert alert-success alert-dismissible fade show" role="alert">
                                <i class="fas fa-check-circle me-2"></i><?php echo $success; ?>
                                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                            </div>
                        <?php endif; ?>

                        <form method="POST" id="registerForm" enctype="multipart/form-data" novalidate>
                            <!-- Account Type Selection -->
                            <div class="mb-4">
                                <label class="form-label fw-bold">Choose Account Type</label>
                                <div class="row">
                                    <div class="col-md-6">
                                        <div class="role-card text-center" onclick="selectRole('user')"
                                            id="userRoleCard">
                                            <div class="role-icon">
                                                <i class="fas fa-user"></i>
                                            </div>
                                            <h5>Regular User</h5>
                                            <p class="text-muted small">Build PCs, browse components, and save builds.
                                            </p>
                                            <small class="text-success"><i class="fas fa-bolt"></i> Instant
                                                access</small>
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="role-card text-center" onclick="selectRole('store_owner')"
                                            id="storeOwnerRoleCard">
                                            <div class="role-icon">
                                                <i class="fas fa-store"></i>
                                            </div>
                                            <h5>Store Owner</h5>
                                            <p class="text-muted small">Sell components and manage your store inventory
                                            </p>
                                            <small class="text-warning"><i class="fas fa-info-circle"></i> Verification
                                                required</small>
                                        </div>
                                    </div>
                                </div>
                                <input type="hidden" name="role" id="selectedRole" value="user" required>
                            </div>

                            <!-- Basic Information -->
                            <div class="required-fields mb-4">
                                <h6 class="text-danger mb-3">
                                    <i class="fas fa-asterisk me-2"></i>Required Information
                                </h6>
                                <div class="row">
                                        <div class="col-md-6">
                                            <div class="mb-3">
                                                <label class="form-label">First Name *</label>
                                                <input type="text" class="form-control" name="first_name"
                                                    value="<?php echo htmlspecialchars($_POST['first_name'] ?? ''); ?>" required
                                                    placeholder="Enter your first name">
                                                <div class="invalid-feedback">Please enter your first name.</div>
                                            </div>
                                        </div>
                                        <div class="col-md-6">
                                            <div class="mb-3">
                                                <label class="form-label">Last Name *</label>
                                                <input type="text" class="form-control" name="last_name"
                                                    value="<?php echo htmlspecialchars($_POST['last_name'] ?? ''); ?>" required
                                                    placeholder="Enter your last name">
                                                <div class="invalid-feedback">Please enter your last name.</div>
                                            </div>
                                        </div>
                                    <div class="col-md-6">
                                        <div class="mb-3">
                                            <label class="form-label">Email Address *</label>
                                            <input type="email" class="form-control" name="email"
                                                value="<?php echo htmlspecialchars($_POST['email'] ?? ''); ?>" required
                                                placeholder="Enter your email address">
                                            <div class="invalid-feedback">Please enter a valid email address.</div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- Store Owner Additional Fields (Initially Hidden) -->
                            <div id="storeOwnerFields" style="display: none;">
                                <div class="required-fields mb-4">
                                    <h6 class="text-danger mb-3">
                                        <i class="fas fa-store me-2"></i>Store Owner Requirements
                                    </h6>
                                    <div class="alert alert-info">
                                        <i class="fas fa-info-circle me-2"></i>
                                        <strong>Store Owner Registration</strong><br>
                                        To register as a store owner, you need to provide additional information and
                                        upload a government-issued ID for verification. Your account will be activated
                                        after admin approval.
                                    </div>

                                    <div class="row">
                                        <div class="col-md-6">
                                            <div class="mb-3">
                                                <label class="form-label">Store Name *</label>
                                                <input type="text" class="form-control" name="store_name" id="storeName"
                                                    value="<?php echo htmlspecialchars($_POST['store_name'] ?? ''); ?>"
                                                    placeholder="Enter your store name" required>
                                                <div class="invalid-feedback">Store name is required for store owners.</div>
                                            </div>
                                        </div>
                                        <div class="col-md-6">
                                            <div class="mb-3">
                                                <label class="form-label">Phone Number *</label>
                                                <input type="tel" class="form-control" name="phone" id="storePhone"
                                                    value="<?php echo htmlspecialchars($_POST['phone'] ?? ''); ?>"
                                                    placeholder="Enter your phone number" required>
                                                <div class="invalid-feedback">Phone number is required for store owners.
                                                </div>
                                            </div>
                                        </div>
                                        <div class="col-md-6">
                                            <div class="mb-3">
                                                <label class="form-label">Store Address *</label>
                                                <input type="text" class="form-control" name="address" id="storeAddress"
                                                    value="<?php echo htmlspecialchars($_POST['address'] ?? ''); ?>"
                                                    placeholder="Enter your store address" required>
                                                <div class="invalid-feedback">Store address is required for store
                                                    owners.</div>
                                            </div>
                                        </div>
                                    </div>

                                    <!-- Government ID Upload -->
                                    <div class="mb-3">
                                        <label class="form-label">Government Issued ID *</label>
                                        <div class="file-upload"
                                            onclick="document.getElementById('governmentId').click()"
                                            id="fileUploadArea" ondragover="handleDragOver(event)"
                                            ondrop="handleFileDrop(event)">
                                            <input type="file" name="government_id" id="governmentId"
                                                accept=".jpg,.jpeg,.png,.pdf" style="display: none;"
                                                onchange="handleFileSelect(this)" required>
                                            <div id="fileUploadContent">
                                                <i class="fas fa-cloud-upload-alt fa-2x text-muted mb-3"></i>
                                                <h5>Upload Government ID</h5>
                                                <p class="text-muted mb-2">Drag & drop or click to upload</p>
                                                <small class="text-muted">Supported formats: JPG, PNG, PDF (Max
                                                    5MB)</small>
                                            </div>
                                            <div id="filePreview" class="file-preview"></div>
                                        </div>
                                        <small class="text-muted">
                                            <i class="fas fa-info-circle"></i>
                                            Upload a clear photo or scan of your government-issued ID (Driver's License,
                                            Passport, National ID)
                                        </small>
                                        <div class="invalid-feedback" id="fileError">Government ID is required for store
                                            owner registration.</div>
                                    </div>
                                </div>
                            </div>

                            <!-- Password Fields -->
                            <div class="required-fields mb-4">
                                <h6 class="text-danger mb-3">
                                    <i class="fas fa-lock me-2"></i>Security Information
                                </h6>
                                <div class="row">
                                    <div class="col-md-6">
                                        <div class="mb-3">
                                            <label class="form-label">Password *</label>
                                            <input type="password" class="form-control" name="password" id="password"
                                                required onkeyup="checkPasswordStrength()"
                                                placeholder="Enter your password">
                                            <div class="password-strength" id="passwordStrength"></div>
                                            <small class="text-muted">Minimum 6 characters</small>
                                            <div class="invalid-feedback">Please enter a password with at least 6
                                                characters.</div>
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="mb-3">
                                            <label class="form-label">Confirm Password *</label>
                                            <input type="password" class="form-control" name="confirm_password"
                                                id="confirmPassword" required onkeyup="checkPasswordMatch()"
                                                placeholder="Confirm your password">
                                            <div class="mt-1" id="passwordMatch"></div>
                                            <div class="invalid-feedback">Please confirm your password.</div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- Terms and Conditions -->
                            <div class="mb-4">
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" id="terms" required>
                                    <label class="form-check-label" for="terms">
                                        I agree to the <a href="#" class="text-decoration-none">Terms and Conditions</a>
                                        and <a href="#" class="text-decoration-none">Privacy Policy</a>
                                    </label>
                                    <div class="invalid-feedback">You must agree to the terms and conditions.</div>
                                </div>
                            </div>

                            <button type="submit" class="btn btn-primary w-100 py-2 mb-3">
                                <i class="fas fa-user-plus me-2"></i>Create Account
                            </button>

                            <div class="text-center">
                                <p class="mb-0">Already have an account?
                                    <a href="login.php" class="text-decoration-none fw-bold">Sign In</a>
                                </p>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function selectRole(role) {
            document.getElementById('selectedRole').value = role;

            // Update card styles
            document.getElementById('userRoleCard').classList.remove('selected');
            document.getElementById('storeOwnerRoleCard').classList.remove('selected');

            if (role === 'user') {
                document.getElementById('userRoleCard').classList.add('selected');
                document.getElementById('storeOwnerFields').style.display = 'none';

                // Clear file input when switching to user
                document.getElementById('governmentId').value = '';
                resetFilePreview();

                // Remove required attributes from store owner fields
                document.getElementById('storePhone').removeAttribute('required');
                document.getElementById('storeAddress').removeAttribute('required');
                document.getElementById('governmentId').removeAttribute('required');
                var sn = document.getElementById('storeName'); if (sn) sn.removeAttribute('required');
            } else {
                document.getElementById('storeOwnerRoleCard').classList.add('selected');
                document.getElementById('storeOwnerFields').style.display = 'block';

                // Add required attributes for store owner fields
                document.getElementById('storePhone').setAttribute('required', 'required');
                document.getElementById('storeAddress').setAttribute('required', 'required');
                document.getElementById('governmentId').setAttribute('required', 'required');
                var sn2 = document.getElementById('storeName'); if (sn2) sn2.setAttribute('required','required');
            }
        }

        function checkPasswordStrength() {
            const password = document.getElementById('password').value;
            const strengthBar = document.getElementById('passwordStrength');

            let strength = 0;
            if (password.length >= 6) strength++;
            if (password.match(/[a-z]/) && password.match(/[A-Z]/)) strength++;
            if (password.match(/\d/)) strength++;
            if (password.match(/[^a-zA-Z\d]/)) strength++;

            strengthBar.className = 'password-strength ';
            if (password.length === 0) {
                strengthBar.className = 'password-strength';
            } else if (strength < 2) {
                strengthBar.className += 'strength-weak';
            } else if (strength < 4) {
                strengthBar.className += 'strength-medium';
            } else {
                strengthBar.className += 'strength-strong';
            }
        }

        function checkPasswordMatch() {
            const password = document.getElementById('password').value;
            const confirmPassword = document.getElementById('confirmPassword').value;
            const matchDiv = document.getElementById('passwordMatch');

            if (confirmPassword.length === 0) {
                matchDiv.innerHTML = '';
            } else if (password === confirmPassword) {
                matchDiv.innerHTML = '<small class="text-success"><i class="fas fa-check"></i> Passwords match</small>';
            } else {
                matchDiv.innerHTML = '<small class="text-danger"><i class="fas fa-times"></i> Passwords do not match</small>';
            }
        }

        function handleDragOver(event) {
            event.preventDefault();
            event.stopPropagation();
            event.currentTarget.classList.add('dragover');
        }

        function handleFileDrop(event) {
            event.preventDefault();
            event.stopPropagation();
            event.currentTarget.classList.remove('dragover');

            const files = event.dataTransfer.files;
            if (files.length > 0) {
                handleFileSelect({ files: files });
            }
        }

        function handleFileSelect(input) {
            const file = input.files ? input.files[0] : (input.files && input.files[0]);
            const preview = document.getElementById('filePreview');
            const uploadContent = document.getElementById('fileUploadContent');

            if (file) {
                const fileSize = (file.size / 1024 / 1024).toFixed(2); // MB
                const fileName = file.name;
                const fileType = file.type;

                // Validate file type and size
                const allowedTypes = ['image/jpeg', 'image/jpg', 'image/png', 'application/pdf'];
                if (!allowedTypes.includes(fileType)) {
                    alert('Please select a JPG, PNG, or PDF file.');
                    resetFilePreview();
                    return;
                }

                if (file.size > 5 * 1024 * 1024) {
                    alert('File size must be less than 5MB.');
                    resetFilePreview();
                    return;
                }

                // Show file info
                uploadContent.style.display = 'none';
                preview.style.display = 'block';

                if (fileType.startsWith('image/')) {
                    // Show image preview
                    const reader = new FileReader();
                    reader.onload = function (e) {
                        preview.innerHTML = `
                            <img src="${e.target.result}" class="img-fluid rounded" alt="Preview">
                            <div class="mt-2">
                                <strong>${fileName}</strong><br>
                                <small class="text-muted">${fileSize} MB</small>
                                <button type="button" class="btn btn-sm btn-outline-danger ms-2" onclick="resetFilePreview()">
                                    <i class="fas fa-times"></i>
                                </button>
                            </div>
                        `;
                    };
                    reader.readAsDataURL(file);
                } else {
                    // Show PDF info
                    preview.innerHTML = `
                        <div class="text-center">
                            <i class="fas fa-file-pdf fa-3x text-danger mb-2"></i>
                            <div>
                                <strong>${fileName}</strong><br>
                                <small class="text-muted">${fileSize} MB</small>
                                <button type="button" class="btn btn-sm btn-outline-danger ms-2" onclick="resetFilePreview()">
                                    <i class="fas fa-times"></i>
                                </button>
                            </div>
                        </div>
                    `;
                }
            }
        }

        function resetFilePreview() {
            document.getElementById('governmentId').value = '';
            document.getElementById('filePreview').style.display = 'none';
            document.getElementById('filePreview').innerHTML = '';
            document.getElementById('fileUploadContent').style.display = 'block';
        }

        // Form validation
        document.getElementById('registerForm').addEventListener('submit', function (event) {
            const form = event.target;
            if (!form.checkValidity()) {
                event.preventDefault();
                event.stopPropagation();
            }
            form.classList.add('was-validated');
        });

        // Initialize with user role selected
        document.addEventListener('DOMContentLoaded', function () {
            selectRole('user');
        });
    </script>
</body>

</html>