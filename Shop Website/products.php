<?php
require_once __DIR__ . '/includes/auth.php';
requireOwner();
require_once __DIR__ . '/config/database.php';

$pdo = getDB();
$message = '';
$error = '';

function ensureProductsSchema(PDO $pdo): void {
    $colStmt = $pdo->query("SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'products' AND COLUMN_NAME = 'product_image'");
    $hasProductImage = (int) $colStmt->fetchColumn() > 0;
    if (!$hasProductImage) {
        $pdo->exec("ALTER TABLE products ADD COLUMN product_image VARCHAR(255) DEFAULT NULL AFTER reorder_level");
    }

    $costColStmt = $pdo->query("SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'products' AND COLUMN_NAME = 'cost_price'");
    $hasCostPrice = (int) $costColStmt->fetchColumn() > 0;
    if (!$hasCostPrice) {
        $pdo->exec("ALTER TABLE products ADD COLUMN cost_price DECIMAL(10,2) NOT NULL DEFAULT 0.00 AFTER price");
    }
}

function deleteProductImageFile(?string $imagePath): void {
    if ($imagePath === null || $imagePath === '') {
        return;
    }

    $prefix = 'uploads/product_images/';
    if (strpos($imagePath, $prefix) !== 0) {
        return;
    }

    $baseDir = realpath(__DIR__ . '/uploads/product_images');
    $filePath = __DIR__ . '/' . ltrim($imagePath, '/');
    $realFile = realpath($filePath);
    if ($baseDir && $realFile && strpos($realFile, $baseDir) === 0 && is_file($realFile)) {
        @unlink($realFile);
    }
}

function storeProductImageUpload(array $upload, int $productId): array {
    if (($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        return ['path' => null, 'error' => 'Product image upload failed.'];
    }

    if (($upload['size'] ?? 0) > 3 * 1024 * 1024) {
        return ['path' => null, 'error' => 'Product image must be 3MB or less.'];
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($upload['tmp_name']);
    $allowedMimes = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'image/gif' => 'gif',
    ];
    if (!isset($allowedMimes[$mime])) {
        return ['path' => null, 'error' => 'Only JPG, PNG, WEBP, or GIF images are allowed.'];
    }

    $targetDir = __DIR__ . '/uploads/product_images';
    if (!is_dir($targetDir)) {
        mkdir($targetDir, 0755, true);
    }

    try {
        $randomSuffix = bin2hex(random_bytes(4));
    } catch (Exception $e) {
        $randomSuffix = (string) mt_rand(1000, 9999);
    }

    $fileName = 'product_' . $productId . '_' . time() . '_' . $randomSuffix . '.' . $allowedMimes[$mime];
    $targetPath = $targetDir . '/' . $fileName;
    if (!move_uploaded_file($upload['tmp_name'], $targetPath)) {
        return ['path' => null, 'error' => 'Unable to save the uploaded product image.'];
    }

    return ['path' => 'uploads/product_images/' . $fileName, 'error' => null];
}

ensureProductsSchema($pdo);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    if ($action === 'add') {
        $name = trim($_POST['name'] ?? '');
        $sku = trim($_POST['sku'] ?? '');
        $price = (float) ($_POST['price'] ?? 0);
        $costPrice = (float) ($_POST['cost_price'] ?? 0);
        $quantity = (int) ($_POST['quantity'] ?? 0);
        $reorder_level = (int) ($_POST['reorder_level'] ?? 5);

        if ($name === '' || $price <= 0 || $costPrice < 0) {
            $error = 'Name and positive price are required. Cost price cannot be negative.';
        } else {
            try {
                $stmt = $pdo->prepare('INSERT INTO products (name, sku, price, cost_price, quantity, reorder_level) VALUES (?, ?, ?, ?, ?, ?)');
                $stmt->execute([$name, $sku ?: null, $price, $costPrice, $quantity, $reorder_level]);
                $productId = (int) $pdo->lastInsertId();

                if (!empty($_FILES['product_image']['name'])) {
                    $uploadResult = storeProductImageUpload($_FILES['product_image'], $productId);
                    if ($uploadResult['error'] !== null) {
                        $error = $uploadResult['error'];
                    } else {
                        $pdo->prepare('UPDATE products SET product_image = ? WHERE id = ?')
                            ->execute([$uploadResult['path'], $productId]);
                    }
                }

                if ($error === '') {
                    $message = 'Product added.';
                }
            } catch (PDOException $e) {
                $error = 'Unable to add product. SKU may already exist.';
            }
        }
    } elseif ($action === 'edit') {
        $id = (int) ($_POST['id'] ?? 0);
        $name = trim($_POST['name'] ?? '');
        $sku = trim($_POST['sku'] ?? '');
        $price = (float) ($_POST['price'] ?? 0);
        $costPrice = (float) ($_POST['cost_price'] ?? 0);
        $quantity = (int) ($_POST['quantity'] ?? 0);
        $reorder_level = (int) ($_POST['reorder_level'] ?? 5);
        $removeImage = isset($_POST['remove_product_image']) && $_POST['remove_product_image'] === '1';
        $hasNewImageUpload = !empty($_FILES['product_image']['name']);

        if ($id && $name && $price > 0 && $costPrice >= 0) {
            $existingStmt = $pdo->prepare('SELECT product_image FROM products WHERE id = ?');
            $existingStmt->execute([$id]);
            $existing = $existingStmt->fetch(PDO::FETCH_ASSOC);
            if (!$existing) {
                $error = 'Product not found.';
            } elseif ($removeImage && $hasNewImageUpload) {
                $error = 'Choose either a new image or remove the current one.';
            } else {
                $existingImagePath = $existing['product_image'] ?? null;
                $newImagePath = null;
                if ($hasNewImageUpload) {
                    $uploadResult = storeProductImageUpload($_FILES['product_image'], $id);
                    if ($uploadResult['error'] !== null) {
                        $error = $uploadResult['error'];
                    } else {
                        $newImagePath = $uploadResult['path'];
                    }
                }

                if ($error === '') {
                    try {
                        if ($removeImage) {
                            $stmt = $pdo->prepare('UPDATE products SET name = ?, sku = ?, price = ?, cost_price = ?, quantity = ?, reorder_level = ?, product_image = NULL WHERE id = ?');
                            $stmt->execute([$name, $sku ?: null, $price, $costPrice, $quantity, $reorder_level, $id]);
                            deleteProductImageFile($existingImagePath);
                        } elseif ($newImagePath !== null) {
                            $stmt = $pdo->prepare('UPDATE products SET name = ?, sku = ?, price = ?, cost_price = ?, quantity = ?, reorder_level = ?, product_image = ? WHERE id = ?');
                            $stmt->execute([$name, $sku ?: null, $price, $costPrice, $quantity, $reorder_level, $newImagePath, $id]);
                            deleteProductImageFile($existingImagePath);
                        } else {
                            $stmt = $pdo->prepare('UPDATE products SET name = ?, sku = ?, price = ?, cost_price = ?, quantity = ?, reorder_level = ? WHERE id = ?');
                            $stmt->execute([$name, $sku ?: null, $price, $costPrice, $quantity, $reorder_level, $id]);
                        }
                        $message = 'Product updated.';
                    } catch (PDOException $e) {
                        $error = 'Unable to update product. SKU may already exist.';
                    }
                }
            }
        }
    } elseif ($action === 'delete') {
        $id = (int) ($_POST['id'] ?? 0);
        if ($id) {
            $salesLinkStmt = $pdo->prepare('SELECT COUNT(*) FROM sale_items WHERE product_id = ?');
            $salesLinkStmt->execute([$id]);
            $linkedSalesCount = (int) $salesLinkStmt->fetchColumn();

            if ($linkedSalesCount > 0) {
                $error = 'This product cannot be deleted because it has recorded sales.';
            } else {
                $existingStmt = $pdo->prepare('SELECT product_image FROM products WHERE id = ?');
                $existingStmt->execute([$id]);
                $existing = $existingStmt->fetch(PDO::FETCH_ASSOC);

                try {
                    $pdo->prepare('DELETE FROM products WHERE id = ?')->execute([$id]);
                    if ($existing) {
                        deleteProductImageFile($existing['product_image'] ?? null);
                    }
                    $message = 'Product deleted.';
                } catch (PDOException $e) {
                    $error = 'Unable to delete product right now.';
                }
            }
        }
    }
}

$products = $pdo->query('SELECT id, name, sku, price, cost_price, quantity, reorder_level, product_image FROM products ORDER BY name')->fetchAll(PDO::FETCH_ASSOC);

$pageTitle = 'Products';
require_once __DIR__ . '/includes/header.php';
?>

<div class="page-head">
    <h1>Products</h1>
    <p>Add and edit products. Set reorder level for low-stock alerts.</p>
</div>

<?php if ($message): ?>
<div class="alert alert-success"><?php echo htmlspecialchars($message); ?></div>
<?php endif; ?>
<?php if ($error): ?>
<div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div>
<?php endif; ?>

<div class="panel">
    <h2>Add product</h2>
    <form method="post" enctype="multipart/form-data" class="form-inline" aria-label="Add product form">
        <input type="hidden" name="action" value="add">
        <input type="text" name="name" placeholder="Product name" required>
        <input type="text" name="sku" placeholder="SKU (optional)">
        <input type="number" name="price" step="0.01" min="0.01" placeholder="Price" required>
        <input type="number" name="cost_price" step="0.01" min="0" value="0.00" placeholder="Cost price" required>
        <input type="number" name="quantity" min="0" value="0" placeholder="Qty">
        <input type="number" name="reorder_level" min="0" value="5" placeholder="Reorder at">
        <input type="file" name="product_image" accept="image/jpeg,image/png,image/webp,image/gif" aria-label="Product image">
        <button type="submit" class="btn btn-primary" aria-label="Add product">Add</button>
    </form>
</div>

<?php if (count($products) > 0): ?>
<section class="panel">
    <h2>Product list</h2>
    <div class="table-wrap">
        <table class="data-table product-table">
            <thead>
                <tr>
                    <th>SKU</th>
                    <th>Product</th>
                    <th>Price</th>
                    <th>Cost</th>
                    <th>Qty</th>
                    <th>Reorder</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($products as $p): ?>
                <tr>
                    <td><?php echo htmlspecialchars($p['sku'] ?: '—'); ?></td>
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
                    <td><?php echo number_format($p['price'], 2); ?></td>
                    <td><?php echo number_format($p['cost_price'], 2); ?></td>
                    <td><?php echo (int) $p['quantity']; ?></td>
                    <td><?php echo (int) $p['reorder_level']; ?></td>
                    <td>
                        <div class="product-actions">
                            <button type="button" class="btn btn-small btn-edit icon-btn" aria-label="Edit <?php echo htmlspecialchars($p['name']); ?>" data-id="<?php echo (int) $p['id']; ?>"
                                data-name="<?php echo htmlspecialchars($p['name']); ?>"
                                data-sku="<?php echo htmlspecialchars($p['sku'] ?? ''); ?>"
                                data-price="<?php echo (float) $p['price']; ?>"
                                data-cost="<?php echo (float) $p['cost_price']; ?>"
                                data-quantity="<?php echo (int) $p['quantity']; ?>"
                                data-reorder="<?php echo (int) $p['reorder_level']; ?>"
                                data-image="<?php echo htmlspecialchars($p['product_image'] ?? ''); ?>">
                                <svg viewBox="0 0 24 24" role="img" focusable="false" aria-hidden="true"><path d="M4 20h4l10-10-4-4L4 16v4z"></path><path d="M13.5 6.5l4 4"></path></svg>
                            </button>
                            <form method="post" class="inline-form" onsubmit="return confirm('Delete this product?');">
                                <input type="hidden" name="action" value="delete">
                                <input type="hidden" name="id" value="<?php echo (int) $p['id']; ?>">
                                <button type="submit" class="btn btn-small btn-danger icon-btn" aria-label="Delete <?php echo htmlspecialchars($p['name']); ?>">
                                    <svg viewBox="0 0 24 24" role="img" focusable="false" aria-hidden="true"><path d="M4 7h16"></path><path d="M9 7V5h6v2"></path><path d="M7 7l1 12h8l1-12"></path></svg>
                                </button>
                            </form>
                        </div>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
<?php else: ?>
<p class="no-results">No products yet. Add one above.</p>
<?php endif; ?>

<div id="edit-modal" class="modal" hidden aria-hidden="true">
    <div class="modal-content">
        <h2>Edit product</h2>
        <form method="post" enctype="multipart/form-data" id="edit-form" aria-label="Edit product form">
            <input type="hidden" name="action" value="edit">
            <input type="hidden" name="id" id="edit-id">
            <label>Name <input type="text" name="name" id="edit-name" required></label>
            <label>SKU <input type="text" name="sku" id="edit-sku"></label>
            <label>Price <input type="number" name="price" id="edit-price" step="0.01" min="0.01" required></label>
            <label>Cost price <input type="number" name="cost_price" id="edit-cost" step="0.01" min="0" required></label>
            <label>Quantity <input type="number" name="quantity" id="edit-quantity" min="0"></label>
            <label>Reorder level <input type="number" name="reorder_level" id="edit-reorder" min="0"></label>
            <label>Product image <input type="file" name="product_image" id="edit-product-image" accept="image/jpeg,image/png,image/webp,image/gif"></label>
            <div class="product-photo-preview" id="edit-image-preview-wrap" hidden>
                <img src="" alt="Current product image" id="edit-image-preview">
            </div>
            <label class="inline-checkbox" for="remove_product_image" id="remove-product-image-wrap" hidden>
                <input type="checkbox" id="remove_product_image" name="remove_product_image" value="1">
                Remove current image
            </label>
            <div class="form-actions">
                <button type="button" class="btn btn-secondary cancel-edit" aria-label="Cancel editing">Cancel</button>
                <button type="submit" class="btn btn-primary" aria-label="Save product changes">Save</button>
            </div>
        </form>
    </div>
</div>

<script>
document.querySelectorAll('.btn-edit').forEach(function(btn) {
    btn.addEventListener('click', function() {
        var m = document.getElementById('edit-modal');
        var currentImage = this.dataset.image || '';
        var imagePreviewWrap = document.getElementById('edit-image-preview-wrap');
        var imagePreview = document.getElementById('edit-image-preview');
        var removeImageWrap = document.getElementById('remove-product-image-wrap');
        var removeImage = document.getElementById('remove_product_image');
        var imageInput = document.getElementById('edit-product-image');

        document.getElementById('edit-id').value = this.dataset.id;
        document.getElementById('edit-name').value = this.dataset.name;
        document.getElementById('edit-sku').value = this.dataset.sku || '';
        document.getElementById('edit-price').value = this.dataset.price;
        document.getElementById('edit-cost').value = this.dataset.cost;
        document.getElementById('edit-quantity').value = this.dataset.quantity;
        document.getElementById('edit-reorder').value = this.dataset.reorder;

        if (imageInput) {
            imageInput.value = '';
        }
        if (removeImage) {
            removeImage.checked = false;
        }
        if (currentImage && imagePreview && imagePreviewWrap && removeImageWrap) {
            imagePreview.src = currentImage;
            imagePreviewWrap.hidden = false;
            removeImageWrap.hidden = false;
        } else if (imagePreviewWrap && removeImageWrap) {
            imagePreviewWrap.hidden = true;
            removeImageWrap.hidden = true;
        }

        m.hidden = false;
        m.setAttribute('aria-hidden', 'false');
    });
});
var cancelEdit = document.querySelector('.cancel-edit');
if (cancelEdit) {
    cancelEdit.addEventListener('click', function() {
        var modal = document.getElementById('edit-modal');
        modal.hidden = true;
        modal.setAttribute('aria-hidden', 'true');
    });
}
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
