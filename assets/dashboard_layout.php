<?php

require_once __DIR__ . '/icons.php';

const DASHBOARD_MENUS = [
    'admin' => [
        'dashboard' => ['Dashboard', 'grid'],
        'applications' => ['Owner Applications', 'briefcase'],
        'listings' => ['Listings', 'building'],
        'users' => ['Users', 'users'],
        'disputes' => ['Disputes', 'alert-circle'],
        'payments' => ['Payments', 'file-text'],
        'platform_rules' => ['Platform Rules', 'shield-check'],
        'audit_log' => ['Audit Log', 'clock'],
        'settings' => ['Settings', 'settings'],
        'reports' => ['Reviews and Reports (Coming soon)', 'chart'],
    ],
    'owner' => [
        'dashboard' => ['Dashboard', 'grid'],
        'reservations' => ['Reservations', 'calendar'],
        'courts' => ['Courts', 'court'],
        'schedules' => ['Schedules', 'clock'],
        'reviews' => ['Reviews', 'file-text'],
        'earnings' => ['Earnings', 'chart'],
        'settings' => ['Settings', 'settings'],
    ],
    'player' => [
        'reservations' => ['My Reservations', 'calendar', 'dashboard.php#bookings'],
        'application' => ['Become an Owner', 'briefcase', '../owner/application.php'],
    ],
];

function dashboardView(string $role, mixed $requested): ?string
{
    if ($requested === null) {
        return 'dashboard';
    }
    return is_string($requested) && isset(DASHBOARD_MENUS[$role][$requested]) ? $requested : null;
}

function dashboardEscape(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function dashboardMenu(string $role, string $view, array $params = []): void
{
    $navClass = match ($role) {
        'admin' => 'sidebar-nav',
        'owner' => 'facility-tabs',
        default => 'pr-header-actions',
    };
    $linkClass = match ($role) {
        'owner' => 'facility-tab',
        'player' => 'pr-header-link',
        default => '',
    };
    ?>
    <nav class="<?= $navClass ?>" aria-label="Main navigation">
        <?php foreach (DASHBOARD_MENUS[$role] as $key => $item): ?>
            <?php
            [$label, $icon] = $item;
            $href = $item[2] ?? 'dashboard.php?' . http_build_query(['view' => $key] + $params);
            ?>
            <a data-view="<?= dashboardEscape($key) ?>" href="<?= dashboardEscape($href) ?>"
               class="<?= $role === 'admin' && $key === $view ? 'active' : $linkClass ?>"
               <?= $key === $view ? 'aria-current="page"' : '' ?> title="<?= dashboardEscape($label) ?>">
                <?= pr_icon($icon, $role === 'admin' ? 'pr-icon' : 'pr-icon pr-icon--sm') ?>
                <span><?= dashboardEscape($label) ?></span>
            </a>
        <?php endforeach; ?>
    </nav>
    <?php
}

function dashboardLogout(bool $sidebar): void
{
    ?>
    <form action="../logout.php" method="post">
        <input type="hidden" name="csrf_token" value="<?= dashboardEscape($_SESSION['csrf_token'] ?? '') ?>">
        <button class="<?= $sidebar ? 'sidebar-logout' : 'pr-header-btn' ?>" type="submit" title="Log out">
            <?= pr_icon('log-out', $sidebar ? 'pr-icon' : 'pr-icon pr-icon--sm') ?>
            <span>Log out</span>
        </button>
    </form>
    <?php
}

function dashboardLayoutStart(string $role, string $view, bool $signedIn, array $params = [], ?string $name = null): void
{
    if ($role === 'admin') {
        ?>
        <div class="admin-shell">
            <aside class="sidebar">
                <a class="sidebar-brand" href="dashboard.php">
                    <?= pr_brand_mark('dark') ?>
                    <span class="sidebar-brand-copy">
                        <span class="sidebar-brand-name">PickleReserve</span>
                        <span class="sidebar-brand-sub">Admin Console</span>
                    </span>
                </a>
                <?php dashboardMenu($role, $view); ?>
                <div class="sidebar-bottom"><?php dashboardLogout(true); ?></div>
            </aside>
            <main class="admin-main" id="dashboard">
        <?php
        return;
    }
    ?>
    <header class="pr-header">
        <div class="pr-wrap pr-header-inner">
            <a class="pr-brand" href="dashboard.php">
                <?= pr_brand_mark('dark') ?>
                <span class="pr-brand-title">PickleReserve</span>
                <span class="pr-brand-role"><?= dashboardEscape(ucfirst($role)) ?></span>
            </a>
            <?php if ($signedIn): ?>
                <div class="pr-header-actions">
                    <?php if ($role === 'player') dashboardMenu($role, $view); ?>
                    <?php if ($name !== null): ?>
                        <span class="pr-header-user">
                            <span class="pr-header-avatar"><?= dashboardEscape(mb_strtoupper(mb_substr($name, 0, 1))) ?></span>
                            <span><?= dashboardEscape($name) ?></span>
                        </span>
                    <?php endif; ?>
                    <?php dashboardLogout(false); ?>
                </div>
            <?php endif; ?>
        </div>
    </header>
    <main class="pr-main">
    <?php if ($signedIn && $role === 'owner'): ?>
        <div class="pr-wrap">
            <?php dashboardMenu($role, $view, $params); ?>
        </div>
    <?php endif; ?>
    <?php
}

function dashboardLayoutEnd(string $role): void
{
    echo '</main>';
    if ($role === 'admin') {
        echo '</div>';
    }
}
