<?php
require_once __DIR__ . '/includes/auth.php';
requireLogin();
require_once __DIR__ . '/config/database.php';

$pdo = getDB();
$results = [];
$query = trim($_GET['q'] ?? '');

function ensurePriceCheckSchema(PDO $pdo): void {
    $colStmt = $pdo->query("SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'products' AND COLUMN_NAME = 'product_image'");
    $hasProductImage = (int) $colStmt->fetchColumn() > 0;
    if (!$hasProductImage) {
        $pdo->exec("ALTER TABLE products ADD COLUMN product_image VARCHAR(255) DEFAULT NULL AFTER reorder_level");
    }
}

ensurePriceCheckSchema($pdo);

if ($query !== '') {
    $stmt = $pdo->prepare('SELECT id, name, sku, price, quantity, reorder_level, product_image FROM products WHERE name LIKE ? ORDER BY name');
    $stmt->execute(['%' . $query . '%']);
    $results = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

$pageTitle = 'Price Check';
require_once __DIR__ . '/includes/header.php';
?>

<div class="page-head">
    <h1>Price Check</h1>
    <p>Search by product name to show price for customers.</p>
</div>

<form method="get" action="price-check.php" class="search-form" data-auto-submit="true" aria-label="Price check search form">
    <input type="search" name="q" placeholder="Enter product name..." value="<?php echo htmlspecialchars($query); ?>" autofocus aria-label="Search product by name">
    <button type="submit" class="btn btn-primary" aria-label="Search products">Search</button>
</form>

<?php if ($query !== ''): ?>
<div class="price-results">
    <?php if (count($results) === 0): ?>
    <p class="no-results">No products found for "<?php echo htmlspecialchars($query); ?>".</p>
    <?php else: ?>
    <div class="table-wrap">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Product</th>
                    <th>SKU</th>
                    <th>Price</th>
                    <th>In stock</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($results as $p): ?>
                <tr>
                    <td>
                        <div class="product-cell">
                            <?php if (!empty($p['product_image'])): ?>
                            <img src="<?php echo htmlspecialchars($p['product_image']); ?>" alt="<?php echo htmlspecialchars($p['name']); ?>" class="product-thumb">
                            <?php else: ?>
                            <span class="product-thumb product-thumb-empty" aria-hidden="true">N/A</span>
                            <?php endif; ?>
                            <span class="product-cell-name"><?php echo htmlspecialchars($p['name']); ?></span>
                        </div>
                    </td>
                    <td><?php echo htmlspecialchars($p['sku'] ?? '—'); ?></td>
                    <td class="price"><?php echo number_format($p['price'], 2); ?></td>
                    <td><?php echo (int) $p['quantity']; ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</div>
<?php endif; ?>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
