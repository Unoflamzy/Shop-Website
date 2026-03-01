<?php
require_once __DIR__ . '/includes/auth.php';
requireLogin();
require_once __DIR__ . '/config/database.php';

$pdo = getDB();
$message = '';
$error = '';

function ensureSettingsSchema(PDO $pdo): void {
    $colStmt = $pdo->query("SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'profile_photo'");
    $hasProfilePhoto = (int) $colStmt->fetchColumn() > 0;
    if (!$hasProfilePhoto) {
        $pdo->exec("ALTER TABLE users ADD COLUMN profile_photo VARCHAR(255) DEFAULT NULL AFTER full_name");
    }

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

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS user_settings (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL UNIQUE,
            home_sections_json TEXT,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        )
    ");
}

function getAllowedSections(bool $owner): array {
    return $owner
        ? ['welcome', 'low_stock_alert', 'quick_actions', 'recent_sales']
        : ['welcome', 'quick_actions'];
}

function normalizeSections(array $ordered, array $visible, array $allowed): array {
    $allowedLookup = array_fill_keys($allowed, true);
    $visibleLookup = array_fill_keys(array_values(array_intersect($visible, $allowed)), true);
    if (empty($visibleLookup)) {
        return $allowed;
    }

    $normalized = [];
    foreach ($ordered as $key) {
        if (isset($allowedLookup[$key]) && isset($visibleLookup[$key]) && !in_array($key, $normalized, true)) {
            $normalized[] = $key;
        }
    }

    foreach ($allowed as $key) {
        if (isset($visibleLookup[$key]) && !in_array($key, $normalized, true)) {
            $normalized[] = $key;
        }
    }

    return $normalized;
}

function sectionLabel(string $key): string {
    $labels = [
        'welcome' => 'Welcome Message',
        'low_stock_alert' => 'Low Stock Alert',
        'quick_actions' => 'Quick Actions',
        'recent_sales' => 'Recent Sales',
    ];
    return $labels[$key] ?? $key;
}

function deleteProfilePhotoFile(?string $photoPath): void {
    if ($photoPath === null || $photoPath === '') {
        return;
    }

    $prefix = 'uploads/profile_photos/';
    if (strpos($photoPath, $prefix) !== 0) {
        return;
    }

    $baseDir = realpath(__DIR__ . '/uploads/profile_photos');
    $filePath = __DIR__ . '/' . ltrim($photoPath, '/');
    $realFile = realpath($filePath);
    if ($baseDir && $realFile && strpos($realFile, $baseDir) === 0 && is_file($realFile)) {
        @unlink($realFile);
    }
}

ensureSettingsSchema($pdo);
$userId = currentUserId();
$isOwnerUser = isOwner();
$allowedSections = getAllowedSections($isOwnerUser);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'update_profile') {
        $fullName = trim($_POST['full_name'] ?? '');
        $username = trim($_POST['username'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        $photoPath = null;
        $removeProfilePhoto = isset($_POST['remove_profile_photo']) && $_POST['remove_profile_photo'] === '1';
        $hasNewPhotoUpload = !empty($_FILES['profile_photo']['name']);
        $existingPhotoPath = null;

        $existingStmt = $pdo->prepare('SELECT profile_photo FROM users WHERE id = ?');
        $existingStmt->execute([$userId]);
        $existingRow = $existingStmt->fetch(PDO::FETCH_ASSOC);
        if ($existingRow) {
            $existingPhotoPath = $existingRow['profile_photo'] ?? null;
        }

        if ($username === '') {
            $error = 'Username is required.';
        } else {
            $stmt = $pdo->prepare('SELECT id FROM users WHERE username = ? AND id <> ?');
            $stmt->execute([$username, $userId]);
            if ($stmt->fetch()) {
                $error = 'Username is already taken.';
            }
        }

        if ($error === '' && $email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'Please enter a valid email address.';
        }

        if ($error === '' && $removeProfilePhoto && $hasNewPhotoUpload) {
            $error = 'Choose either a new profile photo or remove your current one.';
        }

        if ($error === '' && $hasNewPhotoUpload) {
            $upload = $_FILES['profile_photo'];
            if (($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
                $error = 'Profile photo upload failed.';
            } elseif (($upload['size'] ?? 0) > 2 * 1024 * 1024) {
                $error = 'Profile photo must be 2MB or less.';
            } else {
                $finfo = new finfo(FILEINFO_MIME_TYPE);
                $mime = $finfo->file($upload['tmp_name']);
                $allowedMimes = [
                    'image/jpeg' => 'jpg',
                    'image/png' => 'png',
                    'image/webp' => 'webp',
                    'image/gif' => 'gif',
                ];
                if (!isset($allowedMimes[$mime])) {
                    $error = 'Only JPG, PNG, WEBP, or GIF images are allowed.';
                } else {
                    $targetDir = __DIR__ . '/uploads/profile_photos';
                    if (!is_dir($targetDir)) {
                        mkdir($targetDir, 0755, true);
                    }
                    try {
                        $randomSuffix = bin2hex(random_bytes(4));
                    } catch (Exception $e) {
                        $randomSuffix = (string) mt_rand(1000, 9999);
                    }
                    $fileName = 'user_' . $userId . '_' . time() . '_' . $randomSuffix . '.' . $allowedMimes[$mime];
                    $targetPath = $targetDir . '/' . $fileName;
                    if (!move_uploaded_file($upload['tmp_name'], $targetPath)) {
                        $error = 'Unable to save the uploaded photo.';
                    } else {
                        $photoPath = 'uploads/profile_photos/' . $fileName;
                    }
                }
            }
        }

        if ($error === '') {
            if ($removeProfilePhoto) {
                $stmt = $pdo->prepare('UPDATE users SET full_name = ?, username = ?, email = ?, phone = ?, profile_photo = NULL WHERE id = ?');
                $stmt->execute([$fullName, $username, $email ?: null, $phone ?: null, $userId]);
                deleteProfilePhotoFile($existingPhotoPath);
            } elseif ($photoPath !== null) {
                $stmt = $pdo->prepare('UPDATE users SET full_name = ?, username = ?, email = ?, phone = ?, profile_photo = ? WHERE id = ?');
                $stmt->execute([$fullName, $username, $email ?: null, $phone ?: null, $photoPath, $userId]);
                deleteProfilePhotoFile($existingPhotoPath);
            } else {
                $stmt = $pdo->prepare('UPDATE users SET full_name = ?, username = ?, email = ?, phone = ? WHERE id = ?');
                $stmt->execute([$fullName, $username, $email ?: null, $phone ?: null, $userId]);
            }
            $_SESSION['username'] = $username;
            $_SESSION['full_name'] = $fullName;
            $message = 'Profile updated successfully.';
        }
    } elseif ($action === 'update_password') {
        $currentPassword = $_POST['current_password'] ?? '';
        $newPassword = $_POST['new_password'] ?? '';
        $confirmPassword = $_POST['confirm_password'] ?? '';

        if ($currentPassword === '' || $newPassword === '' || $confirmPassword === '') {
            $error = 'All password fields are required.';
        } elseif (strlen($newPassword) < 4) {
            $error = 'New password must be at least 4 characters.';
        } elseif ($newPassword !== $confirmPassword) {
            $error = 'New password and confirmation do not match.';
        } else {
            $stmt = $pdo->prepare('SELECT password FROM users WHERE id = ? AND is_active = 1');
            $stmt->execute([$userId]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$user || !password_verify($currentPassword, $user['password'])) {
                $error = 'Current password is incorrect.';
            } else {
                $newHash = password_hash($newPassword, PASSWORD_DEFAULT);
                $upd = $pdo->prepare('UPDATE users SET password = ? WHERE id = ?');
                $upd->execute([$newHash, $userId]);
                $message = 'Password changed successfully.';
            }
        }
    } elseif ($action === 'update_layout') {
        $ordered = $_POST['section_order'] ?? [];
        $visibleMap = $_POST['section_visible'] ?? [];
        $visible = array_keys(is_array($visibleMap) ? $visibleMap : []);

        $normalized = normalizeSections(is_array($ordered) ? $ordered : [], $visible, $allowedSections);
        $json = json_encode($normalized);

        $stmt = $pdo->prepare('INSERT INTO user_settings (user_id, home_sections_json) VALUES (?, ?) ON DUPLICATE KEY UPDATE home_sections_json = VALUES(home_sections_json)');
        $stmt->execute([$userId, $json]);
        $message = 'Dashboard layout saved.';
    }
}

$stmt = $pdo->prepare('SELECT id, username, full_name, email, phone, profile_photo FROM users WHERE id = ?');
$stmt->execute([$userId]);
$currentUser = $stmt->fetch(PDO::FETCH_ASSOC);

$savedSections = $allowedSections;
$settingsStmt = $pdo->prepare('SELECT home_sections_json FROM user_settings WHERE user_id = ?');
$settingsStmt->execute([$userId]);
$settingsRow = $settingsStmt->fetch(PDO::FETCH_ASSOC);
if ($settingsRow && !empty($settingsRow['home_sections_json'])) {
    $decoded = json_decode($settingsRow['home_sections_json'], true);
    if (is_array($decoded)) {
        $savedSections = normalizeSections($decoded, $decoded, $allowedSections);
    }
}

$pageTitle = 'Settings';
require_once __DIR__ . '/includes/header.php';
?>

<div class="page-head">
    <h1>Settings</h1>
    <p>Manage your account details and dashboard layout.</p>
</div>

<section class="page-kpis">
    <article class="kpi-card">
        <p class="kpi-label">Account</p>
        <h3 class="kpi-value"><?php echo htmlspecialchars($currentUser['username'] ?? ''); ?></h3>
    </article>
    <article class="kpi-card">
        <p class="kpi-label">Role</p>
        <h3 class="kpi-value"><?php echo $isOwnerUser ? 'Owner' : 'Shop keeper'; ?></h3>
    </article>
</section>

<?php if ($message): ?>
<div class="alert alert-success"><?php echo htmlspecialchars($message); ?></div>
<?php endif; ?>
<?php if ($error): ?>
<div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div>
<?php endif; ?>

<div class="settings-grid">
    <section class="panel">
        <h2>Profile</h2>
        <form method="post" enctype="multipart/form-data" class="stack-form" aria-label="Profile settings form">
            <input type="hidden" name="action" value="update_profile">
            <label for="full_name">Full name</label>
            <input type="text" id="full_name" name="full_name" value="<?php echo htmlspecialchars($currentUser['full_name'] ?? ''); ?>" maxlength="100">

            <label for="username">Username</label>
            <input type="text" id="username" name="username" value="<?php echo htmlspecialchars($currentUser['username'] ?? ''); ?>" required maxlength="50">

            <label for="email">Email</label>
            <input type="email" id="email" name="email" value="<?php echo htmlspecialchars($currentUser['email'] ?? ''); ?>" maxlength="120">

            <label for="phone">Phone</label>
            <input type="text" id="phone" name="phone" value="<?php echo htmlspecialchars($currentUser['phone'] ?? ''); ?>" maxlength="30">

            <label for="profile_photo">Profile photo (JPG, PNG, WEBP, GIF - up to 2MB)</label>
            <input type="file" id="profile_photo" name="profile_photo" accept="image/jpeg,image/png,image/webp,image/gif">

            <?php if (!empty($currentUser['profile_photo'])): ?>
            <div class="profile-photo-preview">
                <img src="<?php echo htmlspecialchars($currentUser['profile_photo']); ?>" alt="Current profile photo">
            </div>
            <label class="inline-checkbox" for="remove_profile_photo">
                <input type="checkbox" id="remove_profile_photo" name="remove_profile_photo" value="1">
                Remove current profile photo
            </label>
            <?php endif; ?>

            <div class="form-actions">
                <button type="submit" class="btn btn-primary">Save profile</button>
            </div>
        </form>
    </section>

    <section class="panel">
        <h2>Password</h2>
        <form method="post" id="settings-password-form" class="stack-form" aria-label="Password settings form">
            <input type="hidden" name="action" value="update_password">
            <label for="current_password">Current password</label>
            <input type="password" id="current_password" name="current_password" autocomplete="current-password" required>

            <label for="new_password">New password</label>
            <input type="password" id="new_password" name="new_password" autocomplete="new-password" minlength="4" required>

            <label for="confirm_password">Confirm new password</label>
            <input type="password" id="confirm_password" name="confirm_password" autocomplete="new-password" minlength="4" required>

            <div class="form-actions">
                <button type="submit" class="btn btn-primary">Update password</button>
            </div>
        </form>
    </section>
</div>

<section class="panel">
    <h2>Dashboard Layout</h2>
    <p class="layout-help">Choose which sections appear on your dashboard and arrange their order.</p>
    <form method="post" id="layout-form" aria-label="Dashboard layout settings form">
        <input type="hidden" name="action" value="update_layout">
        <ul class="layout-list" id="layout-list">
            <?php foreach ($savedSections as $sectionKey): ?>
            <li class="layout-item">
                <input type="hidden" name="section_order[]" value="<?php echo htmlspecialchars($sectionKey); ?>">
                <label class="layout-label">
                    <input type="checkbox" name="section_visible[<?php echo htmlspecialchars($sectionKey); ?>]" checked>
                    <span><?php echo htmlspecialchars(sectionLabel($sectionKey)); ?></span>
                </label>
                <div class="layout-controls">
                    <button type="button" class="btn btn-small btn-secondary move-up" aria-label="Move section up">Up</button>
                    <button type="button" class="btn btn-small btn-secondary move-down" aria-label="Move section down">Down</button>
                </div>
            </li>
            <?php endforeach; ?>
            <?php foreach ($allowedSections as $sectionKey): ?>
                <?php if (!in_array($sectionKey, $savedSections, true)): ?>
                <li class="layout-item">
                    <input type="hidden" name="section_order[]" value="<?php echo htmlspecialchars($sectionKey); ?>">
                    <label class="layout-label">
                        <input type="checkbox" name="section_visible[<?php echo htmlspecialchars($sectionKey); ?>]">
                        <span><?php echo htmlspecialchars(sectionLabel($sectionKey)); ?></span>
                    </label>
                    <div class="layout-controls">
                        <button type="button" class="btn btn-small btn-secondary move-up" aria-label="Move section up">Up</button>
                        <button type="button" class="btn btn-small btn-secondary move-down" aria-label="Move section down">Down</button>
                    </div>
                </li>
                <?php endif; ?>
            <?php endforeach; ?>
        </ul>
        <div class="form-actions">
            <button type="submit" class="btn btn-primary">Save layout</button>
        </div>
    </form>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
