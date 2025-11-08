<?php
include('db_connect.php');

// Read SQL file
$sql = file_get_contents('components_table.sql');

// Split SQL into separate commands
$commands = array_filter(array_map('trim', explode(';', $sql)), 'strlen');

$success = true;
$messages = [];

// Execute each command
foreach ($commands as $command) {
    try {
        if (mysqli_query($conn, $command)) {
            $messages[] = "Success: Command executed successfully";
        } else {
            $success = false;
            $messages[] = "Error: " . mysqli_error($conn);
        }
    } catch (Exception $e) {
        $success = false;
        $messages[] = "Error: " . $e->getMessage();
    }
}

// Output results
if ($success) {
    echo "Database tables created/updated successfully!\n";
} else {
    echo "Some errors occurred during database update:\n";
}

foreach ($messages as $message) {
    echo $message . "\n";
}

mysqli_close($conn);
?>