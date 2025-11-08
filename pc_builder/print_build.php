<?php
// print_build.php - printable view for a saved build; opens print dialog for PDF export
session_start();
include('db_connect.php');

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit();
}

$build_id = isset($_GET['build_id']) ? intval($_GET['build_id']) : 0;
if ($build_id <= 0) {
    echo "<p>Invalid build id.</p>";
    exit();
}

// Ensure the build belongs to the current user
$user_id = intval($_SESSION['user_id']);
$stmt = mysqli_prepare($conn, "SELECT * FROM user_builds WHERE id = ? AND user_id = ? LIMIT 1");
if (!$stmt) {
    echo "<p>Unable to prepare query.</p>";
    exit();
}
mysqli_stmt_bind_param($stmt, 'ii', $build_id, $user_id);
mysqli_stmt_execute($stmt);
$res = mysqli_stmt_get_result($stmt);
$build = mysqli_fetch_assoc($res);
mysqli_stmt_close($stmt);

if (!$build) {
    echo "<p>Build not found or you don't have permission to view it.</p>";
    exit();
}

$components = json_decode($build['components'], true);
$allowed = array('cpu', 'gpu', 'ram', 'motherboard', 'storage', 'psu', 'case');
$rows = array();
$total_price = 0.0;
foreach ($allowed as $key) {
    $val = isset($components[$key]) ? $components[$key] : null;
    $name = '-';
    $price = null;
    if ($val && strpos($val, 'db') === 0) {
        $cid = intval(substr($val, 2));
        if ($cid > 0) {
            $s = mysqli_prepare($conn, "SELECT name, price FROM components WHERE id = ? LIMIT 1");
            if ($s) {
                mysqli_stmt_bind_param($s, 'i', $cid);
                mysqli_stmt_execute($s);
                $r = mysqli_stmt_get_result($s);
                if ($r && ($c = mysqli_fetch_assoc($r))) {
                    $name = $c['name'];
                    $price = floatval(preg_replace('/[^0-9\.\-]/', '', $c['price']));
                    $total_price += $price;
                }
                mysqli_stmt_close($s);
            }
        }
    } elseif ($val) {
        // non-db value (sample) - display raw
        $name = htmlspecialchars($val);
    }
    $rows[$key] = ['name' => $name, 'price' => $price];
}

// Build HTML content for either printing or PDF generation
$html = '<!doctype html><html lang="en"><head><meta charset="utf-8"><link rel="icon" href="assets/images/logo.png" type="image/png"><meta name="viewport" content="width=device-width, initial-scale=1">';
$html .= '<title>Build #' . htmlspecialchars($build['id']) . ' - Export</title>';
$html .= '<style>body{font-family: Arial, Helvetica, sans-serif; color:#111; padding:20px;}h1{font-size:20px;margin-bottom:4px}.meta{color:#666;font-size:13px;margin-bottom:12px}table{width:100%;border-collapse:collapse;margin-top:12px}th,td{padding:8px 10px;border:1px solid #ddd;text-align:left}th{background:#f6f6f6}.total{font-weight:700;font-size:16px}@media print{body{padding:8mm}}</style>';
$html .= '</head><body>';
$html .= '<h1>Saved Build #' . htmlspecialchars($build['id']) . '</h1>';
$html .= '<div class="meta">Created: ' . date('M j, Y g:ia', strtotime($build['created_at'])) . ' &nbsp; | &nbsp; Score: ' . intval($build['score']) . '</div>';
$html .= '<table><thead><tr><th>Component</th><th>Selection</th><th style="text-align:right">Price</th></tr></thead><tbody>';
foreach ($rows as $cname => $data) {
    $html .= '<tr>';
    $html .= '<td>' . htmlspecialchars(ucfirst($cname)) . '</td>';
    $html .= '<td>' . htmlspecialchars($data['name']) . '</td>';
    $html .= '<td style="text-align:right">' . ($data['price'] !== null ? '₱' . number_format((float) $data['price'], 2) : '-') . '</td>';
    $html .= '</tr>';
}
$html .= '<tr><td colspan="2" class="total">Total</td><td style="text-align:right" class="total">₱' . number_format($total_price, 2) . '</td></tr>';
$html .= '</tbody></table>';

// If Dompdf is installed, generate a PDF and force download; otherwise render printable HTML (fallback)
if (class_exists('Dompdf\\Dompdf')) {
    try {
        // use Dompdf to render PDF
        $dompdf = new \Dompdf\Dompdf();
        $dompdf->loadHtml($html);
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();
        $pdfOutput = $dompdf->output();
        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="build_' . $build['id'] . '.pdf"');
        header('Content-Length: ' . strlen($pdfOutput));
        echo $pdfOutput;
        exit();
    } catch (Exception $e) {
        // fall through to HTML render below
        error_log('Dompdf generation failed: ' . $e->getMessage());
    }
}

// Fallback: render printable HTML and trigger print dialog
echo $html;
echo '<script>window.addEventListener("load",function(){setTimeout(function(){window.print();},300);});window.onafterprint=function(){try{window.close();}catch(e){}};</script>';
echo '</body></html>';
exit();
