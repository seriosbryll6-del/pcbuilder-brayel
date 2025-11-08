<?php
include('db_connect.php');
session_start();

// allow only logged in admins (you can adjust role check as needed)
if (!isset($_SESSION['user_id']) || !isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'admin') {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'unauthorized']);
    exit();
}

$user_id = intval($_SESSION['user_id']);

// Expect POST 'pdf' as data URI (data:application/pdf;base64,...) and optional filename
if (!isset($_POST['pdf'])) {
    echo json_encode(['success' => false, 'error' => 'missing_pdf']);
    exit();
}

$dataUri = $_POST['pdf'];
$filename = isset($_POST['filename']) ? preg_replace('/[^a-zA-Z0-9_\-\.]/', '_', $_POST['filename']) : 'report_' . date('Ymd_His') . '.pdf';

// ensure uploads/reports exists
$outDir = __DIR__ . '/uploads/reports';
if (!is_dir($outDir)) {
    mkdir($outDir, 0755, true);
}

// Parse data URI
if (preg_match('/^data:application\/pdf;base64,/', $dataUri)) {
    $base64 = preg_replace('/^data:application\/pdf;base64,/', '', $dataUri);
    $bin = base64_decode($base64);
    if ($bin === false) {
        echo json_encode(['success' => false, 'error' => 'invalid_base64']);
        exit();
    }
    // save file
    $path = $outDir . '/' . $filename;
    if (file_put_contents($path, $bin) === false) {
        echo json_encode(['success' => false, 'error' => 'save_failed']);
        exit();
    }

    // create table if not exists
    $create = "CREATE TABLE IF NOT EXISTS generate_reports (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        filename VARCHAR(255) NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
    mysqli_query($conn, $create);

    // insert record
    $fn_esc = mysqli_real_escape_string($conn, $filename);
    mysqli_query($conn, "INSERT INTO generate_reports (user_id, filename) VALUES ($user_id, '$fn_esc')");

    echo json_encode(['success' => true, 'filename' => $filename]);
    exit();
} else {
    echo json_encode(['success' => false, 'error' => 'invalid_data_uri']);
    exit();
}

?>