<?php
require_once __DIR__ . '/includes/auth.php';
requireOwner();
require_once __DIR__ . '/config/database.php';

$pdo = getDB();
$stmt = $pdo->query('SELECT id, name, sku, price, quantity, reorder_level FROM products WHERE quantity <= reorder_level AND reorder_level > 0 ORDER BY quantity ASC');
$lowStock = $stmt->fetchAll(PDO::FETCH_ASSOC);
$allProducts = $pdo->query('SELECT id, name, quantity, reorder_level FROM products ORDER BY name')->fetchAll(PDO::FETCH_ASSOC);
$totalTracked = count($allProducts);
$lowTracked = count($lowStock);

$pageTitle = 'Low Stock';
require_once __DIR__ . '/includes/header.php';
?>

<div class="page-head">
    <h1>Low Stock</h1>
    <p>Products at or below reorder level. Restock these to avoid running out.</p>
</div>

<section class="page-kpis">
    <article class="kpi-card">
        <p class="kpi-label">Low stock items</p>
        <h3 class="kpi-value"><?php echo $lowTracked; ?></h3>
    </article>
    <article class="kpi-card">
        <p class="kpi-label">Products tracked</p>
        <h3 class="kpi-value"><?php echo $totalTracked; ?></h3>
    </article>
</section>

<?php if (count($lowStock) === 0): ?>
<div class="alert alert-success">No products are currently below reorder level.</div>
<?php else: ?>
<div class="alert alert-warning">
    <strong><?php echo count($lowStock); ?> product(s)</strong> need attention.
</div>
<section class="panel">
    <h2>Items needing attention</h2>
    <div class="table-wrap">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Product</th>
                    <th>SKU</th>
                    <th>Price</th>
                    <th>In stock</th>
                    <th>Reorder at</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($lowStock as $p): ?>
                <tr>
                    <td><?php echo htmlspecialchars($p['name']); ?></td>
                    <td><?php echo htmlspecialchars($p['sku'] ?? '—'); ?></td>
                    <td><?php echo number_format($p['price'], 2); ?></td>
                    <td class="qty-low"><?php echo (int) $p['quantity']; ?></td>
                    <td><?php echo (int) $p['reorder_level']; ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
<?php endif; ?>

<section class="panel">
    <h2>All products (stock vs reorder level)</h2>
    <div class="table-wrap">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Product</th>
                    <th>In stock</th>
                    <th>Reorder at</th>
                    <th>Status</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($allProducts as $p): ?>
                <?php $low = (int) $p['quantity'] <= (int) $p['reorder_level'] && (int) $p['reorder_level'] > 0; ?>
                <tr class="<?php echo $low ? 'row-low' : ''; ?>">
                    <td><?php echo htmlspecialchars($p['name']); ?></td>
                    <td><?php echo (int) $p['quantity']; ?></td>
                    <td><?php echo (int) $p['reorder_level']; ?></td>
                    <td><?php echo $low ? 'Low stock' : 'OK'; ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php if (count($allProducts) === 0): ?>
    <p class="no-results">No products. Add them from the Products page.</p>
    <?php endif; ?>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
