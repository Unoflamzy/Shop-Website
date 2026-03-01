<?php
require_once __DIR__ . '/includes/auth.php';
requireOwner();
require_once __DIR__ . '/config/database.php';

$pdo = getDB();
$report = $_GET['report'] ?? 'daily';
$date = $_GET['date'] ?? date('Y-m-d');
$from = $_GET['from'] ?? date('Y-m-d', strtotime('-30 days'));
$to = $_GET['to'] ?? date('Y-m-d');

$dailyTotal = null;
$byProduct = [];
$byDateRange = [];
$byStaff = [];
$profitSummary = [
    'revenue' => 0,
    'cost' => 0,
    'profit' => 0,
    'margin_pct' => 0,
    'line_count' => 0,
];
$topMarginProducts = [];
$deadStock = [];
$slowMoving = [];
$hasLegacyCostRows = false;
$reportOverview = [
    'revenue' => 0,
    'transactions' => 0,
    'gross_profit' => 0,
    'avg_sale' => 0,
    'low_stock' => 0,
];

$overviewStmt = $pdo->prepare("
    SELECT 
        COALESCE(SUM(s.total), 0) AS revenue,
        COUNT(DISTINCT s.id) AS transactions,
        COALESCE(SUM(si.line_total - COALESCE(si.line_cost_total, si.quantity * COALESCE(si.unit_cost, 0))), 0) AS gross_profit
    FROM sales s
    LEFT JOIN sale_items si ON si.sale_id = s.id
    WHERE s.sale_date BETWEEN ? AND ?
");
$overviewStmt->execute([$from, $to]);
$overview = $overviewStmt->fetch(PDO::FETCH_ASSOC) ?: $reportOverview;
$reportOverview['revenue'] = (float) ($overview['revenue'] ?? 0);
$reportOverview['transactions'] = (int) ($overview['transactions'] ?? 0);
$reportOverview['gross_profit'] = (float) ($overview['gross_profit'] ?? 0);
$reportOverview['avg_sale'] = $reportOverview['transactions'] > 0
    ? $reportOverview['revenue'] / $reportOverview['transactions']
    : 0;
$reportOverview['low_stock'] = (int) $pdo->query("SELECT COUNT(*) FROM products WHERE quantity <= reorder_level AND reorder_level > 0")->fetchColumn();

if ($report === 'daily') {
    $stmt = $pdo->prepare('SELECT COALESCE(SUM(total), 0) AS total, COUNT(*) AS count FROM sales WHERE sale_date = ?');
    $stmt->execute([$date]);
    $dailyTotal = $stmt->fetch(PDO::FETCH_ASSOC);
}
if ($report === 'product') {
    $stmt = $pdo->prepare("
        SELECT p.name, SUM(si.quantity) AS qty_sold, SUM(si.line_total) AS revenue
        FROM sale_items si
        JOIN products p ON p.id = si.product_id
        JOIN sales s ON s.id = si.sale_id
        WHERE s.sale_date BETWEEN ? AND ?
        GROUP BY si.product_id
        ORDER BY revenue DESC
    ");
    $stmt->execute([$from, $to]);
    $byProduct = $stmt->fetchAll(PDO::FETCH_ASSOC);
}
if ($report === 'daterange') {
    $stmt = $pdo->prepare('SELECT sale_date, SUM(total) AS total, COUNT(*) AS count FROM sales WHERE sale_date BETWEEN ? AND ? GROUP BY sale_date ORDER BY sale_date');
    $stmt->execute([$from, $to]);
    $byDateRange = $stmt->fetchAll(PDO::FETCH_ASSOC);
}
if ($report === 'staff') {
    $stmt = $pdo->prepare("
        SELECT u.full_name, u.username, SUM(s.total) AS total, COUNT(s.id) AS count
        FROM sales s
        JOIN users u ON u.id = s.user_id
        WHERE s.sale_date BETWEEN ? AND ?
        GROUP BY s.user_id
        ORDER BY total DESC
    ");
    $stmt->execute([$from, $to]);
    $byStaff = $stmt->fetchAll(PDO::FETCH_ASSOC);
}
if ($report === 'profit') {
    $stmt = $pdo->prepare("
        SELECT 
            COALESCE(SUM(si.line_total), 0) AS revenue,
            COALESCE(SUM(COALESCE(si.line_cost_total, si.quantity * COALESCE(si.unit_cost, 0))), 0) AS cost,
            COUNT(si.id) AS line_count
        FROM sale_items si
        JOIN sales s ON s.id = si.sale_id
        WHERE s.sale_date BETWEEN ? AND ?
    ");
    $stmt->execute([$from, $to]);
    $profitSummary = $stmt->fetch(PDO::FETCH_ASSOC) ?: $profitSummary;
    $profitSummary['profit'] = (float) $profitSummary['revenue'] - (float) $profitSummary['cost'];
    $profitSummary['margin_pct'] = (float) $profitSummary['revenue'] > 0
        ? ((float) $profitSummary['profit'] / (float) $profitSummary['revenue']) * 100
        : 0;

    $legacyStmt = $pdo->prepare("
        SELECT COUNT(*) 
        FROM sale_items si
        JOIN sales s ON s.id = si.sale_id
        WHERE s.sale_date BETWEEN ? AND ?
          AND COALESCE(si.unit_cost, 0) = 0
          AND COALESCE(si.line_cost_total, 0) = 0
          AND COALESCE(si.line_total, 0) > 0
    ");
    $legacyStmt->execute([$from, $to]);
    $hasLegacyCostRows = (int) $legacyStmt->fetchColumn() > 0;
}
if ($report === 'margin_top') {
    $stmt = $pdo->prepare("
        SELECT 
            p.name,
            SUM(si.quantity) AS qty_sold,
            SUM(si.line_total) AS revenue,
            SUM(COALESCE(si.line_cost_total, si.quantity * COALESCE(si.unit_cost, 0))) AS cost,
            (SUM(si.line_total) - SUM(COALESCE(si.line_cost_total, si.quantity * COALESCE(si.unit_cost, 0)))) AS profit,
            CASE 
                WHEN SUM(si.line_total) > 0 THEN ((SUM(si.line_total) - SUM(COALESCE(si.line_cost_total, si.quantity * COALESCE(si.unit_cost, 0)))) / SUM(si.line_total)) * 100
                ELSE 0
            END AS margin_pct
        FROM sale_items si
        JOIN products p ON p.id = si.product_id
        JOIN sales s ON s.id = si.sale_id
        WHERE s.sale_date BETWEEN ? AND ?
        GROUP BY si.product_id, p.name
        HAVING SUM(si.quantity) > 0
        ORDER BY margin_pct DESC, profit DESC
        LIMIT 20
    ");
    $stmt->execute([$from, $to]);
    $topMarginProducts = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $legacyStmt = $pdo->prepare("
        SELECT COUNT(*) 
        FROM sale_items si
        JOIN sales s ON s.id = si.sale_id
        WHERE s.sale_date BETWEEN ? AND ?
          AND COALESCE(si.unit_cost, 0) = 0
          AND COALESCE(si.line_cost_total, 0) = 0
          AND COALESCE(si.line_total, 0) > 0
    ");
    $legacyStmt->execute([$from, $to]);
    $hasLegacyCostRows = (int) $legacyStmt->fetchColumn() > 0;
}
if ($report === 'dead_stock') {
    $stmt = $pdo->query("
        SELECT 
            p.name,
            p.sku,
            p.quantity,
            p.reorder_level,
            MAX(s.sale_date) AS last_sale_date
        FROM products p
        LEFT JOIN sale_items si ON si.product_id = p.id
        LEFT JOIN sales s ON s.id = si.sale_id
        GROUP BY p.id, p.name, p.sku, p.quantity, p.reorder_level
        HAVING p.quantity > 0 
           AND (MAX(s.sale_date) IS NULL OR MAX(s.sale_date) < DATE_SUB(CURDATE(), INTERVAL 90 DAY))
        ORDER BY last_sale_date IS NULL DESC, last_sale_date ASC, p.quantity DESC
    ");
    $deadStock = $stmt->fetchAll(PDO::FETCH_ASSOC);
}
if ($report === 'slow_moving') {
    $stmt = $pdo->query("
        SELECT 
            p.name,
            p.sku,
            p.quantity,
            p.reorder_level,
            MAX(s.sale_date) AS last_sale_date
        FROM products p
        LEFT JOIN sale_items si ON si.product_id = p.id
        LEFT JOIN sales s ON s.id = si.sale_id
        GROUP BY p.id, p.name, p.sku, p.quantity, p.reorder_level
        HAVING p.quantity > 0 
           AND (MAX(s.sale_date) IS NULL OR MAX(s.sale_date) < DATE_SUB(CURDATE(), INTERVAL 30 DAY))
        ORDER BY last_sale_date IS NULL DESC, last_sale_date ASC, p.quantity DESC
    ");
    $slowMoving = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

$pageTitle = 'Reports';
require_once __DIR__ . '/includes/header.php';
?>

<div class="page-head">
    <h1>Sales Report</h1>
    <p>Manage and review your sales reports.</p>
</div>

<section class="report-kpi-grid">
    <article class="report-kpi-card report-kpi-revenue">
        <p>Total Amount</p>
        <h3><?php echo number_format($reportOverview['revenue'], 2); ?></h3>
    </article>
    <article class="report-kpi-card report-kpi-transactions">
        <p>Total Transactions</p>
        <h3><?php echo (int) $reportOverview['transactions']; ?></h3>
    </article>
    <article class="report-kpi-card report-kpi-profit">
        <p>Gross Profit</p>
        <h3><?php echo number_format($reportOverview['gross_profit'], 2); ?></h3>
    </article>
    <article class="report-kpi-card report-kpi-lowstock">
        <p>Low Stock Items</p>
        <h3><?php echo (int) $reportOverview['low_stock']; ?></h3>
    </article>
</section>

<div class="report-controls no-print report-toolbar">
    <form method="get" class="report-form report-form-grid" aria-label="Report filters">
        <label>Choose Date
            <div class="report-date-range">
                <input type="date" name="from" value="<?php echo htmlspecialchars($from); ?>">
                <span>to</span>
                <input type="date" name="to" value="<?php echo htmlspecialchars($to); ?>">
            </div>
        </label>
        <label>Report Type
            <select name="report">
                <option value="daily" <?php echo $report === 'daily' ? 'selected' : ''; ?>>Daily sales total</option>
                <option value="product" <?php echo $report === 'product' ? 'selected' : ''; ?>>Sales by product</option>
                <option value="daterange" <?php echo $report === 'daterange' ? 'selected' : ''; ?>>Sales by date range</option>
                <option value="staff" <?php echo $report === 'staff' ? 'selected' : ''; ?>>Sales by staff</option>
                <option value="profit" <?php echo $report === 'profit' ? 'selected' : ''; ?>>Profit summary</option>
                <option value="margin_top" <?php echo $report === 'margin_top' ? 'selected' : ''; ?>>Top products by margin</option>
                <option value="dead_stock" <?php echo $report === 'dead_stock' ? 'selected' : ''; ?>>Dead stock (90 days)</option>
                <option value="slow_moving" <?php echo $report === 'slow_moving' ? 'selected' : ''; ?>>Slow moving (30 days)</option>
            </select>
        </label>
        <label>Single Date (for daily)
            <input type="date" name="date" value="<?php echo htmlspecialchars($date); ?>">
        </label>
        <div class="report-toolbar-actions">
            <button type="submit" class="btn btn-primary" aria-label="Generate report">Generate Report</button>
            <button type="button" class="btn btn-secondary" onclick="window.print()" aria-label="Print current report">Print</button>
        </div>
    </form>
</div>

<section id="report-content" class="report-content">
    <div class="report-section-head">
        <h2>Sales Report</h2>
    </div>
    <?php if ($report === 'daily'): ?>
    <div class="report-block">
        <h2>Daily sales — <?php echo htmlspecialchars($date); ?></h2>
        <p class="report-summary"><strong>Total:</strong> <?php echo number_format($dailyTotal['total'] ?? 0, 2); ?></p>
        <p class="report-meta">Number of transactions: <?php echo (int) ($dailyTotal['count'] ?? 0); ?></p>
    </div>
    <?php endif; ?>

    <?php if ($report === 'product'): ?>
    <div class="report-block">
        <h2>Sales by product (<?php echo htmlspecialchars($from); ?> to <?php echo htmlspecialchars($to); ?>)</h2>
        <div class="table-wrap">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Product</th>
                    <th>Qty sold</th>
                    <th>Revenue</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($byProduct as $r): ?>
                <tr>
                    <td><?php echo htmlspecialchars($r['name']); ?></td>
                    <td><?php echo (int) $r['qty_sold']; ?></td>
                    <td><?php echo number_format($r['revenue'], 2); ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        </div>
        <?php if (count($byProduct) === 0): ?>
        <p class="no-results">No sales in this period.</p>
        <?php endif; ?>
    </div>
    <?php endif; ?>

    <?php if ($report === 'daterange'): ?>
    <div class="report-block">
        <h2>Sales by date (<?php echo htmlspecialchars($from); ?> to <?php echo htmlspecialchars($to); ?>)</h2>
        <div class="table-wrap">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Date</th>
                    <th>Transactions</th>
                    <th>Total</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($byDateRange as $r): ?>
                <tr>
                    <td><?php echo htmlspecialchars($r['sale_date']); ?></td>
                    <td><?php echo (int) $r['count']; ?></td>
                    <td><?php echo number_format($r['total'], 2); ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        </div>
        <?php if (count($byDateRange) === 0): ?>
        <p class="no-results">No sales in this period.</p>
        <?php endif; ?>
    </div>
    <?php endif; ?>

    <?php if ($report === 'staff'): ?>
    <div class="report-block">
        <h2>Sales by staff (<?php echo htmlspecialchars($from); ?> to <?php echo htmlspecialchars($to); ?>)</h2>
        <div class="table-wrap">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Staff</th>
                    <th>Transactions</th>
                    <th>Total</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($byStaff as $r): ?>
                <tr>
                    <td><?php echo htmlspecialchars($r['full_name'] ?: $r['username']); ?></td>
                    <td><?php echo (int) $r['count']; ?></td>
                    <td><?php echo number_format($r['total'], 2); ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        </div>
        <?php if (count($byStaff) === 0): ?>
        <p class="no-results">No sales in this period.</p>
        <?php endif; ?>
    </div>
    <?php endif; ?>

    <?php if ($report === 'profit'): ?>
    <div class="report-block">
        <h2>Profit summary (<?php echo htmlspecialchars($from); ?> to <?php echo htmlspecialchars($to); ?>)</h2>
        <p class="report-summary"><strong>Revenue:</strong> <?php echo number_format((float) ($profitSummary['revenue'] ?? 0), 2); ?></p>
        <p class="report-summary"><strong>Total cost:</strong> <?php echo number_format((float) ($profitSummary['cost'] ?? 0), 2); ?></p>
        <p class="report-summary"><strong>Gross profit:</strong> <?php echo number_format((float) ($profitSummary['profit'] ?? 0), 2); ?></p>
        <p class="report-meta">Margin: <?php echo number_format((float) ($profitSummary['margin_pct'] ?? 0), 2); ?>% | Sale lines: <?php echo (int) ($profitSummary['line_count'] ?? 0); ?></p>
        <?php if ($hasLegacyCostRows): ?>
        <div class="alert alert-warning">Some older sales in this date range do not have saved cost snapshots. Their cost is treated as 0.00.</div>
        <?php endif; ?>
    </div>
    <?php endif; ?>

    <?php if ($report === 'margin_top'): ?>
    <div class="report-block">
        <h2>Top products by margin (<?php echo htmlspecialchars($from); ?> to <?php echo htmlspecialchars($to); ?>)</h2>
        <div class="table-wrap">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Product</th>
                    <th>Qty sold</th>
                    <th>Revenue</th>
                    <th>Cost</th>
                    <th>Profit</th>
                    <th>Margin %</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($topMarginProducts as $r): ?>
                <tr>
                    <td><?php echo htmlspecialchars($r['name']); ?></td>
                    <td><?php echo (int) $r['qty_sold']; ?></td>
                    <td><?php echo number_format((float) $r['revenue'], 2); ?></td>
                    <td><?php echo number_format((float) $r['cost'], 2); ?></td>
                    <td><?php echo number_format((float) $r['profit'], 2); ?></td>
                    <td><?php echo number_format((float) $r['margin_pct'], 2); ?>%</td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        </div>
        <?php if (count($topMarginProducts) === 0): ?>
        <p class="no-results">No sales in this period.</p>
        <?php endif; ?>
        <?php if ($hasLegacyCostRows): ?>
        <div class="alert alert-warning">Some older sales in this date range do not have saved cost snapshots. Their cost is treated as 0.00.</div>
        <?php endif; ?>
    </div>
    <?php endif; ?>

    <?php if ($report === 'dead_stock'): ?>
    <div class="report-block">
        <h2>Dead stock (no sales in last 90 days)</h2>
        <div class="table-wrap">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Product</th>
                    <th>SKU</th>
                    <th>Qty in stock</th>
                    <th>Reorder at</th>
                    <th>Last sale</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($deadStock as $r): ?>
                <tr>
                    <td><?php echo htmlspecialchars($r['name']); ?></td>
                    <td><?php echo htmlspecialchars($r['sku'] ?? '—'); ?></td>
                    <td><?php echo (int) $r['quantity']; ?></td>
                    <td><?php echo (int) $r['reorder_level']; ?></td>
                    <td><?php echo $r['last_sale_date'] ? htmlspecialchars($r['last_sale_date']) : 'Never'; ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        </div>
        <?php if (count($deadStock) === 0): ?>
        <p class="no-results">No dead stock currently.</p>
        <?php endif; ?>
    </div>
    <?php endif; ?>

    <?php if ($report === 'slow_moving'): ?>
    <div class="report-block">
        <h2>Slow-moving stock (no sales in last 30 days)</h2>
        <div class="table-wrap">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Product</th>
                    <th>SKU</th>
                    <th>Qty in stock</th>
                    <th>Reorder at</th>
                    <th>Last sale</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($slowMoving as $r): ?>
                <tr>
                    <td><?php echo htmlspecialchars($r['name']); ?></td>
                    <td><?php echo htmlspecialchars($r['sku'] ?? '—'); ?></td>
                    <td><?php echo (int) $r['quantity']; ?></td>
                    <td><?php echo (int) $r['reorder_level']; ?></td>
                    <td><?php echo $r['last_sale_date'] ? htmlspecialchars($r['last_sale_date']) : 'Never'; ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        </div>
        <?php if (count($slowMoving) === 0): ?>
        <p class="no-results">No slow-moving stock currently.</p>
        <?php endif; ?>
    </div>
    <?php endif; ?>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
