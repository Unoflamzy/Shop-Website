<?php
require_once __DIR__ . '/includes/auth.php';
requireOwner();
require_once __DIR__ . '/config/database.php';

$pdo = getDB();
$message = '';
$error = '';

function ensureUsersContactSchema(PDO $pdo): void {
    $emailColStmt = $pdo->query("SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'email'");
    $hasEmail = (int) $emailColStmt->fetchColumn() > 0;
    if (!$hasEmail) {
        $pdo->exec("ALTER TABLE users ADD COLUMN email VARCHAR(120) DEFAULT NULL AFTER full_name");
    }

    $phoneColStmt = $pdo->query("SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'phone'");
    $hasPhone = (int) $phoneColStmt->fetchColumn() > 0;
    if (!$hasPhone) {
        $pdo->exec("ALTER TABLE users ADD COLUMN phone VARCHAR(30) DEFAULT NULL AFTER email");
    }
}

ensureUsersContactSchema($pdo);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    if ($action === 'add') {
        $username = trim($_POST['username'] ?? '');
        $password = $_POST['password'] ?? '';
        $full_name = trim($_POST['full_name'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        $role = $_POST['role'] === 'owner' ? 'owner' : 'shop_keeper';
        if ($username === '' || strlen($password) < 4) {
            $error = 'Username and password (min 4 characters) are required.';
        } elseif ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'Please provide a valid email address.';
        } else {
            $stmt = $pdo->prepare('SELECT id FROM users WHERE username = ?');
            $stmt->execute([$username]);
            if ($stmt->fetch()) {
                $error = 'Username already exists.';
            } else {
                $hash = password_hash($password, PASSWORD_DEFAULT);
                $pdo->prepare('INSERT INTO users (username, password, role, full_name, email, phone) VALUES (?, ?, ?, ?, ?, ?)')
                    ->execute([$username, $hash, $role, $full_name, $email ?: null, $phone ?: null]);
                $message = 'User added.';
            }
        }
    } elseif ($action === 'toggle') {
        $id = (int) ($_POST['id'] ?? 0);
        if ($id && $id !== currentUserId()) {
            // Owner can soft-remove keepers by toggling account status.
            $stmt = $pdo->prepare("UPDATE users SET is_active = 1 - is_active WHERE id = ? AND role = 'shop_keeper'");
            $stmt->execute([$id]);
            if ($stmt->rowCount() > 0) {
                $message = 'Keeper status updated.';
            } else {
                $error = 'Only keeper accounts can be updated here.';
            }
        }
    }
}

$users = $pdo->query('SELECT id, username, full_name, email, phone, role, is_active, created_at FROM users ORDER BY role, username')->fetchAll(PDO::FETCH_ASSOC);
$totalUsers = count($users);
$activeKeepers = 0;
foreach ($users as $u) {
    if ($u['role'] === 'shop_keeper' && (int) $u['is_active'] === 1) {
        $activeKeepers++;
    }
}

$pageTitle = 'Users';
require_once __DIR__ . '/includes/header.php';
?>

<div class="page-head">
    <h1>Users</h1>
    <p>Add shop keepers or other owners. Shop keepers can only use Price Check and Record Sale.</p>
</div>

<section class="page-kpis">
    <article class="kpi-card">
        <p class="kpi-label">Total users</p>
        <h3 class="kpi-value"><?php echo $totalUsers; ?></h3>
    </article>
    <article class="kpi-card">
        <p class="kpi-label">Active keepers</p>
        <h3 class="kpi-value"><?php echo $activeKeepers; ?></h3>
    </article>
</section>

<?php if ($message): ?>
<div class="alert alert-success"><?php echo htmlspecialchars($message); ?></div>
<?php endif; ?>
<?php if ($error): ?>
<div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div>
<?php endif; ?>

<div class="panel">
    <h2>Add user</h2>
    <form method="post" class="form-inline" aria-label="Add user form">
        <input type="hidden" name="action" value="add">
        <input type="text" name="username" placeholder="Username" required>
        <input type="password" name="password" placeholder="Password (min 4)" required minlength="4">
        <input type="text" name="full_name" placeholder="Full name">
        <input type="email" name="email" placeholder="Email (optional)">
        <input type="text" name="phone" placeholder="Phone (optional)">
        <select name="role">
            <option value="shop_keeper">Shop keeper</option>
            <option value="owner">Owner</option>
        </select>
        <button type="submit" class="btn btn-primary" aria-label="Add user">Add user</button>
    </form>
</div>

<section class="panel">
    <h2>User accounts</h2>
    <div class="table-wrap">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Username</th>
                    <th>Full name</th>
                    <th>Contact</th>
                    <th>Role</th>
                    <th>Status</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($users as $u): ?>
                <tr class="<?php echo !$u['is_active'] ? 'row-inactive' : ''; ?>">
                    <td><?php echo htmlspecialchars($u['username']); ?></td>
                    <td><?php echo htmlspecialchars($u['full_name'] ?? '—'); ?></td>
                    <td>
                        <div class="user-contact">
                            <span><?php echo htmlspecialchars($u['email'] ?? '—'); ?></span>
                            <span><?php echo htmlspecialchars($u['phone'] ?? '—'); ?></span>
                        </div>
                    </td>
                    <td><?php echo $u['role'] === 'owner' ? 'Owner' : 'Shop keeper'; ?></td>
                    <td><?php echo $u['is_active'] ? 'Active' : 'Inactive'; ?></td>
                    <td>
                        <?php if ((int) $u['id'] !== currentUserId() && $u['role'] === 'shop_keeper'): ?>
                        <form method="post" class="inline-form">
                            <input type="hidden" name="action" value="toggle">
                            <input type="hidden" name="id" value="<?php echo (int) $u['id']; ?>">
                            <button type="submit" class="btn btn-small" aria-label="<?php echo $u['is_active'] ? 'Deactivate' : 'Activate'; ?> keeper <?php echo htmlspecialchars($u['username']); ?>"><?php echo $u['is_active'] ? 'Deactivate keeper' : 'Activate keeper'; ?></button>
                        </form>
                        <?php elseif ((int) $u['id'] === currentUserId()): ?>
                        <em>You</em>
                        <?php else: ?>
                        <em>Owner account</em>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
