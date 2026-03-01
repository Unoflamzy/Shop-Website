<?php
require_once __DIR__ . '/includes/auth.php';
requireLogin();
require_once __DIR__ . '/config/database.php';

$pdo = getDB();
$message = '';
$error = '';

function ensureSalesSchema(PDO $pdo): void {
    $productCostColStmt = $pdo->query("SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'products' AND COLUMN_NAME = 'cost_price'");
    $hasProductCostPrice = (int) $productCostColStmt->fetchColumn() > 0;
    if (!$hasProductCostPrice) {
        $pdo->exec("ALTER TABLE products ADD COLUMN cost_price DECIMAL(10,2) NOT NULL DEFAULT 0.00 AFTER price");
    }

    $unitCostColStmt = $pdo->query("SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'sale_items' AND COLUMN_NAME = 'unit_cost'");
    $hasUnitCost = (int) $unitCostColStmt->fetchColumn() > 0;
    if (!$hasUnitCost) {
        $pdo->exec("ALTER TABLE sale_items ADD COLUMN unit_cost DECIMAL(10,2) NOT NULL DEFAULT 0.00 AFTER line_total");
    }

    $lineCostTotalColStmt = $pdo->query("SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'sale_items' AND COLUMN_NAME = 'line_cost_total'");
    $hasLineCostTotal = (int) $lineCostTotalColStmt->fetchColumn() > 0;
    if (!$hasLineCostTotal) {
        $pdo->exec("ALTER TABLE sale_items ADD COLUMN line_cost_total DECIMAL(10,2) NOT NULL DEFAULT 0.00 AFTER unit_cost");
    }
}

ensureSalesSchema($pdo);

function normalizePostedLines(array $items): array {
    $lineMap = [];
    foreach ($items as $item) {
        $pid = (int) ($item['product_id'] ?? 0);
        $qty = (int) ($item['quantity'] ?? 0);
        if ($pid <= 0 || $qty <= 0) {
            continue;
        }
        if (!isset($lineMap[$pid])) {
            $lineMap[$pid] = 0;
        }
        $lineMap[$pid] += $qty;
    }

    $lines = [];
    foreach ($lineMap as $pid => $qty) {
        $lines[] = ['product_id' => (int) $pid, 'quantity' => (int) $qty];
    }
    return $lines;
}

function canEditSale(array $sale): bool {
    return isOwner() || (int) $sale['user_id'] === currentUserId();
}

function aggregateSaleItems(array $items): array {
    $map = [];
    foreach ($items as $item) {
        $pid = (int) $item['product_id'];
        if (!isset($map[$pid])) {
            $map[$pid] = [
                'product_id' => $pid,
                'quantity' => 0,
                'unit_price' => (float) $item['unit_price'],
                'unit_cost' => (float) ($item['unit_cost'] ?? 0),
            ];
        }
        $map[$pid]['quantity'] += (int) $item['quantity'];
    }
    return $map;
}

function loadSaleForEdit(PDO $pdo, int $saleId): ?array {
    $saleStmt = $pdo->prepare("
        SELECT s.id, s.user_id, s.total, s.sale_date, s.created_at, u.full_name, u.username
        FROM sales s
        JOIN users u ON u.id = s.user_id
        WHERE s.id = ?
    ");
    $saleStmt->execute([$saleId]);
    $sale = $saleStmt->fetch(PDO::FETCH_ASSOC);
    if (!$sale) {
        return null;
    }

    $itemsStmt = $pdo->prepare('SELECT product_id, quantity, unit_price, unit_cost FROM sale_items WHERE sale_id = ? ORDER BY id');
    $itemsStmt->execute([$saleId]);
    $rows = $itemsStmt->fetchAll(PDO::FETCH_ASSOC);
    $sale['line_map'] = aggregateSaleItems($rows);
    return $sale;
}

$editSaleId = (int) ($_GET['sale_id'] ?? 0);
$editingSale = null;
$formLines = [['product_id' => 0, 'quantity' => 1]];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? 'record_sale';
    $postedLines = $_POST['items'] ?? [];
    $validLines = normalizePostedLines(is_array($postedLines) ? $postedLines : []);

    if (empty($validLines)) {
        $error = 'Add at least one item with quantity.';
    } elseif ($action === 'update_sale') {
        $editSaleId = (int) ($_POST['sale_id'] ?? 0);
        if ($editSaleId <= 0) {
            $error = 'Sale not found for editing.';
        } else {
            $formLines = $validLines;
            $pdo->beginTransaction();
            try {
                $saleStmt = $pdo->prepare('SELECT id, user_id, sale_date FROM sales WHERE id = ? FOR UPDATE');
                $saleStmt->execute([$editSaleId]);
                $sale = $saleStmt->fetch(PDO::FETCH_ASSOC);
                if (!$sale) {
                    throw new RuntimeException('Sale record no longer exists.');
                }
                if (!canEditSale($sale)) {
                    throw new RuntimeException('You are not allowed to edit this sale.');
                }

                $oldItemsStmt = $pdo->prepare('SELECT product_id, quantity, unit_price, unit_cost FROM sale_items WHERE sale_id = ? FOR UPDATE');
                $oldItemsStmt->execute([$editSaleId]);
                $oldRows = $oldItemsStmt->fetchAll(PDO::FETCH_ASSOC);
                $oldLineMap = aggregateSaleItems($oldRows);

                // Restore old stock before validating new edited quantities.
                foreach ($oldLineMap as $oldLine) {
                    $pdo->prepare('UPDATE products SET quantity = quantity + ? WHERE id = ?')
                        ->execute([(int) $oldLine['quantity'], (int) $oldLine['product_id']]);
                }

                $productStmt = $pdo->prepare('SELECT id, name, price, cost_price, quantity FROM products WHERE id = ? FOR UPDATE');
                $newLines = [];
                $newTotal = 0.0;
                foreach ($validLines as $line) {
                    $productStmt->execute([$line['product_id']]);
                    $product = $productStmt->fetch(PDO::FETCH_ASSOC);
                    if (!$product) {
                        throw new RuntimeException('One of the selected products no longer exists.');
                    }

                    $qty = (int) $line['quantity'];
                    if ($qty > (int) $product['quantity']) {
                        throw new RuntimeException('Not enough stock for: ' . $product['name']);
                    }

                    $snapshot = $oldLineMap[(int) $product['id']] ?? null;
                    $unitPrice = $snapshot ? (float) $snapshot['unit_price'] : (float) $product['price'];
                    $unitCost = $snapshot ? (float) $snapshot['unit_cost'] : (float) $product['cost_price'];
                    $lineTotal = $qty * $unitPrice;
                    $lineCostTotal = $qty * $unitCost;
                    $newTotal += $lineTotal;
                    $newLines[] = [
                        'product_id' => (int) $product['id'],
                        'quantity' => $qty,
                        'unit_price' => $unitPrice,
                        'line_total' => $lineTotal,
                        'unit_cost' => $unitCost,
                        'line_cost_total' => $lineCostTotal,
                    ];
                }

                if ($newTotal <= 0) {
                    throw new RuntimeException('No valid items to update.');
                }

                $pdo->prepare('DELETE FROM sale_items WHERE sale_id = ?')->execute([$editSaleId]);
                $insItem = $pdo->prepare('INSERT INTO sale_items (sale_id, product_id, quantity, unit_price, line_total, unit_cost, line_cost_total) VALUES (?, ?, ?, ?, ?, ?, ?)');
                foreach ($newLines as $newLine) {
                    $insItem->execute([
                        $editSaleId,
                        $newLine['product_id'],
                        $newLine['quantity'],
                        $newLine['unit_price'],
                        $newLine['line_total'],
                        $newLine['unit_cost'],
                        $newLine['line_cost_total'],
                    ]);
                    $pdo->prepare('UPDATE products SET quantity = quantity - ? WHERE id = ?')
                        ->execute([$newLine['quantity'], $newLine['product_id']]);
                }

                $pdo->prepare('UPDATE sales SET total = ? WHERE id = ?')->execute([$newTotal, $editSaleId]);
                $pdo->commit();
                $message = 'Sale updated successfully. New total: ' . number_format($newTotal, 2);
                $editSaleId = 0;
                $formLines = [['product_id' => 0, 'quantity' => 1]];
            } catch (RuntimeException $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                $error = $e->getMessage();
            } catch (Exception $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                $error = 'Error updating sale. Please try again.';
            }
        }
    } else {
        $pdo->beginTransaction();
        try {
            $productStmt = $pdo->prepare('SELECT id, name, price, cost_price, quantity FROM products WHERE id = ? FOR UPDATE');
            $lines = [];
            $total = 0.0;
            foreach ($validLines as $line) {
                $productStmt->execute([$line['product_id']]);
                $product = $productStmt->fetch(PDO::FETCH_ASSOC);
                if (!$product) {
                    throw new RuntimeException('One of the selected products no longer exists.');
                }

                $qty = (int) $line['quantity'];
                if ($qty > (int) $product['quantity']) {
                    throw new RuntimeException('Not enough stock for: ' . $product['name']);
                }

                $lineTotal = $qty * (float) $product['price'];
                $lineCostTotal = $qty * (float) $product['cost_price'];
                $total += $lineTotal;
                $lines[] = [
                    'product_id' => (int) $product['id'],
                    'quantity' => $qty,
                    'unit_price' => (float) $product['price'],
                    'line_total' => $lineTotal,
                    'unit_cost' => (float) $product['cost_price'],
                    'line_cost_total' => $lineCostTotal,
                ];
            }

            if ($total <= 0) {
                throw new RuntimeException('No valid items.');
            }

            $today = date('Y-m-d');
            $userId = currentUserId();
            $ins = $pdo->prepare('INSERT INTO sales (user_id, total, sale_date) VALUES (?, ?, ?)');
            $ins->execute([$userId, $total, $today]);
            $saleId = (int) $pdo->lastInsertId();

            $insItem = $pdo->prepare('INSERT INTO sale_items (sale_id, product_id, quantity, unit_price, line_total, unit_cost, line_cost_total) VALUES (?, ?, ?, ?, ?, ?, ?)');
            foreach ($lines as $line) {
                $insItem->execute([
                    $saleId,
                    $line['product_id'],
                    $line['quantity'],
                    $line['unit_price'],
                    $line['line_total'],
                    $line['unit_cost'],
                    $line['line_cost_total'],
                ]);
                $pdo->prepare('UPDATE products SET quantity = quantity - ? WHERE id = ?')
                    ->execute([$line['quantity'], $line['product_id']]);
            }

            $pdo->commit();
            $message = 'Sale recorded. Total: ' . number_format($total, 2);
            $formLines = [['product_id' => 0, 'quantity' => 1]];
        } catch (RuntimeException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $error = $e->getMessage();
            $formLines = $validLines ?: [['product_id' => 0, 'quantity' => 1]];
        } catch (Exception $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $error = 'Error recording sale. Please try again.';
            $formLines = $validLines ?: [['product_id' => 0, 'quantity' => 1]];
        }
    }
}

if ($editSaleId > 0) {
    $editingSale = loadSaleForEdit($pdo, $editSaleId);
    if (!$editingSale) {
        $error = $error ?: 'Sale not found.';
        $editSaleId = 0;
    } elseif (!canEditSale($editingSale)) {
        $error = $error ?: 'You are not allowed to edit this sale.';
        $editSaleId = 0;
    } else {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || empty($formLines) || (count($formLines) === 1 && (int) $formLines[0]['product_id'] === 0)) {
            $formLines = array_values(array_map(static function ($line) {
                return [
                    'product_id' => (int) $line['product_id'],
                    'quantity' => (int) $line['quantity'],
                ];
            }, $editingSale['line_map']));
        }
    }
}

if (empty($formLines)) {
    $formLines = [['product_id' => 0, 'quantity' => 1]];
}

$products = $pdo->query('SELECT id, name, sku, price, quantity FROM products ORDER BY name')->fetchAll(PDO::FETCH_ASSOC);

$recentSalesSql = "
    SELECT s.id, s.total, s.sale_date, s.created_at, s.user_id, u.full_name, u.username
    FROM sales s
    JOIN users u ON u.id = s.user_id
";
if (!isOwner()) {
    $recentSalesSql .= " WHERE s.user_id = " . (int) currentUserId();
}
$recentSalesSql .= " ORDER BY s.created_at DESC LIMIT 20";
$recentSales = $pdo->query($recentSalesSql)->fetchAll(PDO::FETCH_ASSOC);

$pageTitle = 'Record Sale';
require_once __DIR__ . '/includes/header.php';
?>

<div class="page-head">
    <h1>Record Sale</h1>
    <p><?php echo $editSaleId > 0 ? 'Edit selected sale and correct mistakes safely.' : 'Add items and quantities. Stock is reduced when you save.'; ?></p>
</div>

<?php if ($message): ?><div class="alert alert-success"><?php echo htmlspecialchars($message); ?></div><?php endif; ?>
<?php if ($error): ?>
<div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div>
<?php endif; ?>

<?php if ($editSaleId > 0 && $editingSale): ?>
<div class="alert alert-warning">
    Editing sale #<?php echo (int) $editingSale['id']; ?> recorded on <?php echo htmlspecialchars($editingSale['sale_date']); ?> by <?php echo htmlspecialchars($editingSale['full_name'] ?: $editingSale['username']); ?>.
    Existing item prices are preserved for products already in this sale.
</div>
<?php endif; ?>

<form method="post" action="record-sale.php" id="sale-form" aria-label="Record sale form">
    <input type="hidden" name="action" value="<?php echo $editSaleId > 0 ? 'update_sale' : 'record_sale'; ?>">
    <?php if ($editSaleId > 0): ?>
    <input type="hidden" name="sale_id" value="<?php echo (int) $editSaleId; ?>">
    <?php endif; ?>
    <div class="sale-lines">
        <div class="sale-line row-head">
            <span>Product</span>
            <span>Qty</span>
            <span>Price</span>
            <span></span>
        </div>
        <?php foreach ($formLines as $idx => $line): ?>
        <div class="sale-line" data-line="<?php echo (int) $idx; ?>">
            <select name="items[<?php echo (int) $idx; ?>][product_id]" class="product-select" required aria-label="Product">
                <option value="">Select product</option>
                <?php foreach ($products as $p): ?>
                <option value="<?php echo (int) $p['id']; ?>" data-price="<?php echo (float) $p['price']; ?>" <?php echo (int) $line['product_id'] === (int) $p['id'] ? 'selected' : ''; ?>>
                    <?php echo htmlspecialchars($p['name']); ?> — <?php echo number_format($p['price'], 2); ?> (stock: <?php echo (int) $p['quantity']; ?>)
                </option>
                <?php endforeach; ?>
            </select>
            <input type="number" name="items[<?php echo (int) $idx; ?>][quantity]" min="1" value="<?php echo max(1, (int) $line['quantity']); ?>" class="qty-input" required aria-label="Quantity">
            <span class="line-price">0.00</span>
            <button type="button" class="btn btn-small remove-line" aria-label="Remove line item">Remove</button>
        </div>
        <?php endforeach; ?>
    </div>
    <div class="form-actions">
        <button type="button" class="btn btn-secondary" id="add-line" aria-label="Add another item line">Add another item</button>
        <?php if ($editSaleId > 0): ?>
        <a href="record-sale.php" class="btn btn-secondary">Cancel edit</a>
        <button type="submit" class="btn btn-primary" aria-label="Update sale">Update sale</button>
        <?php else: ?>
        <button type="submit" class="btn btn-primary" aria-label="Submit sale">Record sale</button>
        <?php endif; ?>
    </div>
    <p class="sale-total">Total: <strong id="sale-total">0.00</strong></p>
</form>

<template id="line-tpl">
    <div class="sale-line" data-line="">
        <select name="items[][product_id]" class="product-select" required aria-label="Product">
            <option value="">Select product</option>
            <?php foreach ($products as $p): ?>
            <option value="<?php echo (int) $p['id']; ?>" data-price="<?php echo (float) $p['price']; ?>"><?php echo htmlspecialchars($p['name']); ?> — <?php echo number_format($p['price'], 2); ?> (stock: <?php echo (int) $p['quantity']; ?>)</option>
            <?php endforeach; ?>
        </select>
        <input type="number" name="items[][quantity]" min="1" value="1" class="qty-input" required aria-label="Quantity">
        <span class="line-price">0.00</span>
        <button type="button" class="btn btn-small remove-line" aria-label="Remove line">Remove</button>
    </div>
</template>

<section class="panel">
    <h2>Recent sales</h2>
    <div class="table-wrap">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Date</th>
                    <th>Total</th>
                    <th>Recorded by</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($recentSales as $sale): ?>
                <tr>
                    <td><?php echo htmlspecialchars($sale['sale_date']); ?></td>
                    <td><?php echo number_format((float) $sale['total'], 2); ?></td>
                    <td><?php echo htmlspecialchars($sale['full_name'] ?: $sale['username']); ?></td>
                    <td>
                        <?php if (isOwner() || (int) $sale['user_id'] === currentUserId()): ?>
                        <a class="btn btn-small btn-secondary" href="record-sale.php?sale_id=<?php echo (int) $sale['id']; ?>">Edit</a>
                        <?php else: ?>
                        <span>—</span>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
