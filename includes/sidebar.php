<?php
/**
 * includes/sidebar.php
 * Renders the sidebar navigation, then opens the main area
 * (topbar + content) and displays any flash message.
 */
$currentPage = basename($_SERVER['PHP_SELF']);

function navActive($fileName, $current) {
    return $fileName === $current ? 'active' : '';
}
?>

<aside class="sidebar" id="sidebar">
    <div class="sidebar-brand">
        <div class="brand-icon">
            <i class="fa-solid fa-fish-fins"></i>
        </div>
        <div class="brand-text">
            <span class="brand-name">FishGrow</span>
            <span class="brand-sub">Feed Ration System</span>
        </div>
    </div>

    <nav class="sidebar-nav">
        <div class="nav-section">Main</div>

        <a href="<?= BASE_URL ?>/pages/dashboard.php" class="nav-link <?= navActive('dashboard.php', $currentPage) ?>">
            <i class="fa-solid fa-gauge-high"></i>
            <span>Dashboard</span>
        </a>

        <a href="<?= BASE_URL ?>/pages/calculator.php" class="nav-link <?= navActive('calculator.php', $currentPage) ?>">
            <i class="fa-solid fa-calculator"></i>
            <span>Feed Calculator</span>
        </a>

        <div class="nav-section">Farm Management</div>

        <a href="<?= BASE_URL ?>/pages/ponds.php" class="nav-link <?= navActive('ponds.php', $currentPage) ?>">
            <i class="fa-solid fa-water"></i>
            <span>Ponds</span>
        </a>
        <a href="<?= BASE_URL ?>/pages/batches.php" class="nav-link <?= navActive('batches.php', $currentPage) ?>">
    <i class="fa-solid fa-layer-group"></i>
    <span>Fish Batches</span>
</a>

        <a href="<?= BASE_URL ?>/pages/species.php" class="nav-link <?= navActive('species.php', $currentPage) ?>">
            <i class="fa-solid fa-fish"></i>
            <span>Fish Species</span>
        </a>

        <a href="<?= BASE_URL ?>/pages/feeding.php" class="nav-link <?= navActive('feeding.php', $currentPage) ?>">
            <i class="fa-solid fa-clipboard-list"></i>
            <span>Feeding Logs</span>
        </a>

        <div class="nav-section">Insights</div>

        <a href="<?= BASE_URL ?>/pages/reports.php" class="nav-link <?= navActive('reports.php', $currentPage) ?>">
            <i class="fa-solid fa-chart-pie"></i>
            <span>Reports</span>
        </a>

        <?php if (isAdmin()): ?>
        <div class="nav-section">Administration</div>

        <a href="<?= BASE_URL ?>/pages/users.php" class="nav-link <?= navActive('users.php', $currentPage) ?>">
            <i class="fa-solid fa-users-gear"></i>
            <span>Users</span>
        </a>
        <?php endif; ?>
    </nav>

    <div class="sidebar-footer">
        <a href="<?= BASE_URL ?>/auth/logout.php" class="logout-link">
            <i class="fa-solid fa-right-from-bracket"></i>
            <span>Logout</span>
        </a>
    </div>
</aside>

<div class="sidebar-backdrop" id="sidebarBackdrop"></div>

<div class="main-area">
    <header class="topbar">
        <div class="topbar-left">
            <button class="sidebar-toggle d-lg-none" id="sidebarToggle" type="button" aria-label="Toggle navigation">
                <i class="fa-solid fa-bars"></i>
            </button>
            <h1 class="page-title"><?= htmlspecialchars($pageTitle) ?></h1>
        </div>

        <div class="topbar-right">
            <div class="topbar-date d-none d-md-flex">
                <i class="fa-regular fa-calendar"></i>
                <span><?= date('D, d M Y') ?></span>
            </div>

            <div class="dropdown">
                <button class="user-dropdown" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                    <span class="user-avatar"><?= strtoupper(substr(getCurrentUserName(), 0, 1)) ?></span>
                    <span class="user-meta d-none d-sm-flex">
                        <span class="user-name"><?= htmlspecialchars(getCurrentUserName()) ?></span>
                        <span class="user-role"><?= htmlspecialchars(ucfirst($_SESSION['role'] ?? 'user')) ?></span>
                    </span>
                    <i class="fa-solid fa-chevron-down chevron"></i>
                </button>

                <ul class="dropdown-menu dropdown-menu-end shadow">
                    <li>
                        <span class="dropdown-item-text small">
                            Signed in as<br>
                            <strong><?= htmlspecialchars($_SESSION['username'] ?? '') ?></strong>
                        </span>
                    </li>
                    <li><hr class="dropdown-divider"></li>
                    <li>
                        <a class="dropdown-item text-danger" href="<?= BASE_URL ?>/auth/logout.php">
                            <i class="fa-solid fa-right-from-bracket me-2"></i>Logout
                        </a>
                    </li>
                </ul>
            </div>
        </div>
    </header>

    <main class="content">

        <?php
        $flash = getFlash();
        if ($flash):
            $alertMap = ['success' => 'success', 'error' => 'danger', 'warning' => 'warning', 'info' => 'info'];
            $alertType = $alertMap[$flash['type']] ?? 'secondary';
        ?>
        <div class="alert alert-<?= $alertType ?> alert-dismissible fade show alert-auto" role="alert">
            <i class="fa-solid fa-circle-info me-2"></i>
            <?= htmlspecialchars($flash['message']) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
        <?php endif; ?>