<?php
$pageTitle = $pageTitle ?? 'Shop Management';
$currentPage = basename($_SERVER['PHP_SELF'] ?? '');
$isActive = static function ($file) use ($currentPage) {
    return $currentPage === $file ? 'is-active' : '';
};
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($pageTitle); ?></title>
    <link rel="icon" type="image/png" href="uploads/favicon.png">
    <link rel="shortcut icon" href="uploads/favicon.png">
    <link rel="stylesheet" href="css/style.css">
</head>
<body>
    <header class="site-header">
        <div class="header-inner">
            <a href="dashboard.php" class="logo">Shop Manager</a>
            <button type="button" class="sidebar-toggle" id="sidebar-toggle" aria-label="Collapse sidebar" aria-pressed="false">Collapse</button>
            <button type="button" class="nav-toggle" aria-label="Toggle navigation" aria-expanded="false" aria-controls="main-nav">Menu</button>
            <nav class="main-nav" id="main-nav" aria-label="Main navigation">
                <a href="dashboard.php" class="<?php echo $isActive('dashboard.php'); ?>" title="Dashboard">
                    <span class="nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24" role="img" focusable="false"><path d="M3 10.5L12 3l9 7.5"></path><path d="M5.5 9.5V21h13V9.5"></path></svg></span>
                    <span class="nav-text">Dashboard</span>
                </a>
                <a href="price-check.php" class="<?php echo $isActive('price-check.php'); ?>" title="Price Check">
                    <span class="nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24" role="img" focusable="false"><path d="M20 12l-8 8-8-8 8-8h8v8z"></path><circle cx="16.3" cy="7.7" r="1.3"></circle></svg></span>
                    <span class="nav-text">Price Check</span>
                </a>
                <a href="record-sale.php" class="<?php echo $isActive('record-sale.php'); ?>" title="Record Sale">
                    <span class="nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24" role="img" focusable="false"><rect x="4" y="3.5" width="16" height="17" rx="2"></rect><path d="M8 8.5h8M8 12h8M8 15.5h5"></path></svg></span>
                    <span class="nav-text">Record Sale</span>
                </a>
                <?php if (isOwner()): ?>
                <a href="products.php" class="<?php echo $isActive('products.php'); ?>" title="Products">
                    <span class="nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24" role="img" focusable="false"><path d="M3.5 8.5L12 4l8.5 4.5L12 13 3.5 8.5z"></path><path d="M3.5 8.5V16L12 20l8.5-4V8.5"></path></svg></span>
                    <span class="nav-text">Products</span>
                </a>
                <a href="low-stock.php" class="<?php echo $isActive('low-stock.php'); ?>" title="Low Stock">
                    <span class="nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24" role="img" focusable="false"><path d="M12 4L21 20H3L12 4z"></path><path d="M12 9v5"></path><circle cx="12" cy="16.8" r="0.9"></circle></svg></span>
                    <span class="nav-text">Low Stock</span>
                </a>
                <a href="reports.php" class="<?php echo $isActive('reports.php'); ?>" title="Reports">
                    <span class="nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24" role="img" focusable="false"><path d="M4 20V4"></path><path d="M4 20h16"></path><rect x="7" y="12" width="2.8" height="6"></rect><rect x="11" y="9" width="2.8" height="9"></rect><rect x="15" y="6" width="2.8" height="12"></rect></svg></span>
                    <span class="nav-text">Reports</span>
                </a>
                <a href="users.php" class="<?php echo $isActive('users.php'); ?>" title="Users">
                    <span class="nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24" role="img" focusable="false"><circle cx="9" cy="9" r="3"></circle><circle cx="17" cy="10" r="2.5"></circle><path d="M3.5 19c0-2.8 2.5-5 5.5-5s5.5 2.2 5.5 5"></path><path d="M13.7 19c.2-1.9 1.8-3.4 3.8-3.4 2.1 0 3.9 1.6 4 3.7"></path></svg></span>
                    <span class="nav-text">Users</span>
                </a>
                <?php endif; ?>
                <a href="settings.php" class="<?php echo $isActive('settings.php'); ?>" title="Settings">
                    <span class="nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24" role="img" focusable="false"><circle cx="12" cy="12" r="2.8"></circle><path d="M19 12a7 7 0 0 0-.1-1.2l2-1.5-2-3.5-2.4.8a7 7 0 0 0-2.1-1.2L14 3h-4l-.4 2.4a7 7 0 0 0-2.1 1.2l-2.4-.8-2 3.5 2 1.5A7 7 0 0 0 5 12c0 .4 0 .8.1 1.2l-2 1.5 2 3.5 2.4-.8a7 7 0 0 0 2.1 1.2L10 21h4l.4-2.4a7 7 0 0 0 2.1-1.2l2.4.8 2-3.5-2-1.5c.1-.4.1-.8.1-1.2z"></path></svg></span>
                    <span class="nav-text">Settings</span>
                </a>
                <a href="logout.php" class="nav-logout" title="Logout (<?php echo htmlspecialchars(currentUserName()); ?>)">
                    <span class="nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24" role="img" focusable="false"><path d="M10 4H5v16h5"></path><path d="M14 8l5 4-5 4"></path><path d="M9 12h10"></path></svg></span>
                    <span class="nav-text">Logout (<?php echo htmlspecialchars(currentUserName()); ?>)</span>
                </a>
            </nav>
        </div>
    </header>
    <main class="main-content">
        <div class="content-shell">
