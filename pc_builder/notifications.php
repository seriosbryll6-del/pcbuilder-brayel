<?php
include('db_connect.php');
session_start();

// Only store owners should access this page
if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] != 'store_owner') {
    header('Location: login.php');
    exit();
}

$user_id = intval($_SESSION['user_id']);

// Gather this owner's components
$comp_res = mysqli_query($conn, "SELECT id, name, image FROM components WHERE user_id = $user_id");
$comp_map = [];
$owner_components = [];
if ($comp_res) {
    while ($r = mysqli_fetch_assoc($comp_res)) {
        $cid = intval($r['id']);
        $owner_components[] = $cid;
        $comp_map[$cid] = $r; // id => row
    }
}

$notifications = [];
if (!empty($owner_components)) {
    $where_parts = [];
    foreach ($owner_components as $cid) {
        $where_parts[] = "user_builds.components LIKE '%db" . intval($cid) . "%'";
    }
    $where_sql = implode(' OR ', $where_parts);

    $sql = "SELECT user_builds.id as build_id, user_builds.user_id as buyer_id, user_builds.components, user_builds.created_at, u.name as buyer_name, u.email as buyer_email FROM user_builds JOIN users u ON user_builds.user_id = u.id WHERE (" . $where_sql . ") AND user_builds.user_id != $user_id ORDER BY user_builds.created_at DESC LIMIT 200";
    $res = mysqli_query($conn, $sql);
    if ($res) {
        while ($row = mysqli_fetch_assoc($res)) {
            // skip if owner dismissed this build notification
            $check_dismiss = mysqli_query($conn, "SELECT id FROM store_notification_dismissals WHERE owner_id = $user_id AND build_id = " . intval($row['build_id']) . " LIMIT 1");
            if ($check_dismiss && mysqli_num_rows($check_dismiss) > 0) continue;
            $comps = json_decode($row['components'], true);
            $matched = [];
            if (is_array($comps)) {
                foreach ($comps as $k => $v) {
                    if (strpos($v, 'db') === 0) {
                        $cid = intval(substr($v, 2));
                        if (isset($comp_map[$cid])) {
                            $matched[] = ['id'=>$cid, 'name'=>$comp_map[$cid]['name'], 'image'=>$comp_map[$cid]['image']];
                        }
                    }
                }
            }
            if (!empty($matched)) {
                $notifications[] = [
                    'build_id' => intval($row['build_id']),
                    'buyer_id' => intval($row['buyer_id']),
                    'buyer_name' => $row['buyer_name'],
                    'buyer_email' => $row['buyer_email'],
                    'created_at' => $row['created_at'],
                    'components' => $matched
                ];
            }
        }
    }
}

// Include explicit store notifications (out_of_stock etc.) - only unseen
$sn_res = mysqli_query($conn, "SELECT sn.*, u.name as buyer_name, c.name as component_name, c.image as component_image FROM store_notifications sn LEFT JOIN users u ON sn.buyer_id = u.id LEFT JOIN components c ON sn.component_id = c.id WHERE sn.owner_id = $user_id AND sn.seen = 0 ORDER BY sn.created_at DESC LIMIT 200");
if ($sn_res) {
    while ($sn = mysqli_fetch_assoc($sn_res)) {
        $compEntry = array('id' => intval($sn['component_id']), 'name' => $sn['component_name'] ?: 'Component', 'image' => $sn['component_image'] ?: null, 'out_of_stock' => ($sn['type'] === 'out_of_stock'));
        $notifications[] = array(
            'build_id' => null,
            'buyer_id' => intval($sn['buyer_id']),
            'buyer_name' => $sn['buyer_name'] ?: 'System',
            'buyer_email' => '',
            'created_at' => $sn['created_at'],
            'components' => array($compEntry),
            'system_notification' => true,
            'notif_type' => $sn['type'],
            'message' => $sn['message']
        );
    }
}

?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <link rel="icon" href="assets/images/logo.png" type="image/png">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Notifications - Selections | Store Owner</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <style>
        body { background: #f8f9fa; font-family: 'Inter', system-ui, -apple-system, 'Segoe UI', Roboto, Arial; }
        .card { border-radius: 10px; }
        .thumb { width:64px;height:64px;object-fit:cover;border-radius:6px; }
    </style>
</head>
<body>
<div class="container py-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h3>Product Selections</h3>
        <div>
            <button id="clearAllNotifs" class="btn btn-outline-danger me-2" type="button">Clear All</button>
            <a href="store_owner_dashboard.php" class="btn btn-outline-secondary">Back to Dashboard</a>
        </div>
    </div>

    <div class="card">
        <div class="card-body">
            <?php if (empty($owner_components)): ?>
                <div class="alert alert-info">You have no products listed yet. Selections will appear here when buyers include your products in their builds.</div>
            <?php elseif (empty($notifications)): ?>
                <div class="alert alert-secondary">No recent selections of your products found.</div>
            <?php else: ?>
                <div class="list-group">
                    <?php foreach ($notifications as $n): ?>
                        <div class="list-group-item" <?php if (!empty($n['build_id'])) echo 'data-build-id="'.intval($n['build_id']).'"'; ?>>
                            <div class="d-flex align-items-start">
                                <div class="me-3">
                                    <?php
                                        // show first matched component thumbnail
                                        $first = $n['components'][0];
                                        $img = $first['image'];
                                        if ($img) {
                                            $candidate = __DIR__ . '/uploads/components/' . $img;
                                            if (file_exists($candidate)) {
                                                $url = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? 'https' : 'http') . '://' . $_SERVER['HTTP_HOST'] . rtrim(dirname($_SERVER['SCRIPT_NAME']), '/\\') . '/uploads/components/' . $img;
                                            } else {
                                                $url = $img;
                                            }
                                            echo '<img src="' . htmlspecialchars($url) . '" class="thumb" alt="' . htmlspecialchars($first['name']) . '">';
                                        } else {
                                            echo '<div class="thumb bg-light d-flex align-items-center justify-content-center"><i class="fas fa-image text-muted"></i></div>';
                                        }
                                    ?>
                                </div>
                                <div class="flex-grow-1">
                                    <div class="d-flex justify-content-between">
                                        <div>
                                            <strong><?php echo htmlspecialchars($n['buyer_name']); ?></strong>
                                            <div class="small text-muted">selected your product <?php
                                                // list matched names (limit 3)
                                                $names = array_map(function($c){ return $c['name']; }, $n['components']);
                                                echo htmlspecialchars(implode(', ', array_slice($names, 0, 3)));
                                                if (count($names) > 3) echo ' +'.(count($names)-3).' more';
                                            ?>
                                            </div>
                                        </div>
                                        <div class="text-end">
                                            <div class="small text-muted"><?php echo date('M j, Y g:ia', strtotime($n['created_at'])); ?></div>
                                            <div class="mt-2">
                                                <?php if (!empty($n['build_id'])): ?>
                                                    <a class="btn btn-sm btn-outline-primary" href="build_pc.php?copy_build=<?php echo $n['build_id']; ?>">View Build</a>
                                                <?php elseif (!empty($n['system_notification'])): ?>
                                                    <span class="badge bg-warning text-dark"><?php echo htmlspecialchars($n['notif_type']); ?></span>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>
<script>
document.addEventListener('DOMContentLoaded', function(){
    var btn = document.getElementById('clearAllNotifs');
    if (!btn) return;
    btn.addEventListener('click', function(){
        if (!confirm('Clear all notifications? This will mark them as seen and remove them from this list.')) return;
        // collect build ids present on the page
        var nodes = document.querySelectorAll('[data-build-id]');
        var fd = new FormData();
        nodes.forEach(function(n){
            var v = n.getAttribute('data-build-id');
            if (v) fd.append('build_ids[]', v);
        });
        // POST to existing handler
        fetch('store_owner_dashboard.php?ajax_action=clear_all', { method: 'POST', body: fd, credentials: 'same-origin' })
        .then(function(resp){ return resp.text(); })
        .then(function(txt){
            // simple feedback: reload to refresh list
            location.reload();
        }).catch(function(err){
            alert('Failed to clear notifications.');
            console.error(err);
        });
    });
});
</script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
