<?php
require_once __DIR__ . '/includes/auth.php';
requireLogin();
require_once __DIR__ . '/config/database.php';

$pdo = getDB();
$lowStockCount = 0;
$lowStockAlertSignature = '';
$showLowStockAlert = false;
$recentSales = [];
$totalProducts = 0;
$todaySalesTotal = 0;
$todaySalesCount = 0;
if (isOwner()) {
    $lowStockRows = $pdo->query("SELECT id, quantity, reorder_level FROM products WHERE quantity <= reorder_level AND reorder_level > 0 ORDER BY id")
        ->fetchAll(PDO::FETCH_ASSOC);
    $lowStockCount = count($lowStockRows);
    $lowStockAlertSignature = sha1(json_encode($lowStockRows));

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'dismiss_low_stock_alert') {
        $_SESSION['low_stock_dismissed_signature'] = $lowStockAlertSignature;
        header('Location: dashboard.php');
        exit;
    }

    if ($lowStockCount === 0) {
        unset($_SESSION['low_stock_dismissed_signature']);
    }
    $dismissedSignature = $_SESSION['low_stock_dismissed_signature'] ?? '';
    $showLowStockAlert = $lowStockCount > 0 && $dismissedSignature !== $lowStockAlertSignature;

    $stmt = $pdo->query("SELECT s.id, s.total, s.sale_date, s.created_at, u.full_name, u.username 
        FROM sales s 
        JOIN users u ON u.id = s.user_id 
        ORDER BY s.created_at DESC LIMIT 10");
    $recentSales = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $totalProducts = (int) $pdo->query("SELECT COUNT(*) FROM products")->fetchColumn();
    $todaySalesStmt = $pdo->prepare("SELECT COALESCE(SUM(total),0) AS total, COUNT(*) AS cnt FROM sales WHERE sale_date = ?");
    $todaySalesStmt->execute([date('Y-m-d')]);
    $todaySales = $todaySalesStmt->fetch(PDO::FETCH_ASSOC) ?: ['total' => 0, 'cnt' => 0];
    $todaySalesTotal = (float) ($todaySales['total'] ?? 0);
    $todaySalesCount = (int) ($todaySales['cnt'] ?? 0);
}

$allowedSections = isOwner()
    ? ['welcome', 'low_stock_alert', 'quick_actions', 'recent_sales']
    : ['welcome', 'quick_actions'];
$dashboardSections = $allowedSections;
try {
    $stmt = $pdo->prepare('SELECT home_sections_json FROM user_settings WHERE user_id = ?');
    $stmt->execute([currentUserId()]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($row && !empty($row['home_sections_json'])) {
        $decoded = json_decode($row['home_sections_json'], true);
        if (is_array($decoded)) {
            $filtered = [];
            foreach ($decoded as $key) {
                if (in_array($key, $allowedSections, true) && !in_array($key, $filtered, true)) {
                    $filtered[] = $key;
                }
            }
            if (!empty($filtered)) {
                $dashboardSections = $filtered;
            }
        }
    }
} catch (Exception $e) {
    // Keep default dashboard layout if user_settings table is missing.
}

$pageTitle = 'Dashboard';
require_once __DIR__ . '/includes/header.php';
?>

<div class="page-head">
    <h1>Dashboard</h1>
    <p>Welcome, <?php echo htmlspecialchars($_SESSION['full_name'] ?: currentUserName()); ?>.</p>
</div>

<div class="dashboard">
    <?php if (isOwner()): ?>
    <section class="metric-grid">
        <article class="metric-card">
            <p class="metric-label">Products</p>
            <h3><?php echo (int) $totalProducts; ?></h3>
        </article>
        <article class="metric-card">
            <p class="metric-label">Low stock items</p>
            <h3><?php echo (int) $lowStockCount; ?></h3>
        </article>
        <article class="metric-card">
            <p class="metric-label">Today's sales</p>
            <h3><?php echo number_format($todaySalesTotal, 2); ?></h3>
            <p class="metric-sub"><?php echo $todaySalesCount; ?> transaction(s)</p>
        </article>
    </section>
    <?php endif; ?>

    <?php foreach ($dashboardSections as $section): ?>
        <?php if ($section === 'welcome'): ?>
            <p class="welcome">Use quick actions to manage stock, pricing, and reports.</p>
        <?php endif; ?>

        <?php if ($section === 'low_stock_alert' && isOwner() && $showLowStockAlert): ?>
            <div class="alert alert-warning">
                <strong>Low stock:</strong> <?php echo $lowStockCount; ?> product(s) are at or below reorder level.
                <a href="low-stock.php">View low stock</a>
                <form method="post" class="inline-form">
                    <input type="hidden" name="action" value="dismiss_low_stock_alert">
                    <button type="submit" class="btn btn-small btn-secondary">Clear</button>
                </form>
            </div>
        <?php endif; ?>

        <?php if ($section === 'quick_actions'): ?>
            <div class="quick-actions">
                <a href="price-check.php" class="card card-link">
                    <span class="card-title">Price Check</span>
                    <span class="card-desc">Look up item price by name</span>
                </a>
                <a href="record-sale.php" class="card card-link">
                    <span class="card-title">Record Sale</span>
                    <span class="card-desc">Enter sale and reduce stock</span>
                </a>
                <?php if (isOwner()): ?>
                <a href="products.php" class="card card-link">
                    <span class="card-title">Products</span>
                    <span class="card-desc">Manage inventory and reorder levels</span>
                </a>
                <a href="low-stock.php" class="card card-link">
                    <span class="card-title">Low Stock</span>
                    <span class="card-desc"><?php echo $lowStockCount; ?> item(s) need attention</span>
                </a>
                <a href="reports.php" class="card card-link">
                    <span class="card-title">Reports</span>
                    <span class="card-desc">Daily total, by product, by date, by staff</span>
                </a>
                <a href="users.php" class="card card-link">
                    <span class="card-title">Users</span>
                    <span class="card-desc">Add shop keepers</span>
                </a>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <?php if ($section === 'recent_sales' && isOwner() && count($recentSales) > 0): ?>
            <section class="recent-sales panel">
                <h2>Recent sales</h2>
                <div class="table-wrap">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Date</th>
                                <th>Total</th>
                                <th>Staff</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($recentSales as $s): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($s['sale_date']); ?></td>
                                <td><?php echo number_format($s['total'], 2); ?></td>
                                <td><?php echo htmlspecialchars($s['full_name'] ?: $s['username']); ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </section>
        <?php endif; ?>
    <?php endforeach; ?>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
