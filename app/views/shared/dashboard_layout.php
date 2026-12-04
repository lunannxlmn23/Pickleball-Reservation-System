<?php

require_once __DIR__ . '/icons.php';

const DASHBOARD_MENUS = [
    'admin' => [
        'dashboard' => ['Dashboard', 'grid'],
        'applications' => ['Owner Applications', 'briefcase'],
        'listings' => ['Listings', 'building'],
        'users' => ['Users', 'users'],
        'disputes' => ['Disputes', 'alert-circle'],
        'payments' => ['Payments', 'credit-card'],
        'platform_rules' => ['Platform Rules', 'shield-check'],
        'audit_log' => ['Audit Log', 'clock'],
        'settings' => ['Settings', 'settings'],
        'reports' => ['Reviews & Reports', 'chart'],
    ],
    'owner' => [
        'dashboard' => ['Dashboard', 'grid'],
        'reservations' => ['Reservations', 'calendar'],
        'courts' => ['Courts', 'paddle'],
        'schedules' => ['Schedules', 'clock'],
        'refunds_due' => ['Refunds Due', 'credit-card'],
        'earnings' => ['Earnings', 'chart'],
        'settings' => ['Settings', 'settings'],
        'reviews' => ['Reviews', 'file-text'],
    ],
    'player' => [
        'dashboard' => ['Dashboard', 'grid'],
        'book' => ['Book Court', 'calendar'],
        'reservations' => ['My Reservations', 'clock'],
        'profile' => ['Profile', 'user'],
        'settings' => ['Settings', 'settings'],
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

function dashboardFirstName(?string $name): string
{
    $trimmed = trim((string) $name);
    if ($trimmed === '') {
        return '';
    }
    $parts = preg_split('/\s+/', $trimmed);
    return $parts[0] ?? $trimmed;
}

function dashboardMenu(string $role, string $view, array $params = [], string $baseHref = 'dashboard.php'): void
{
    ?>
    <nav class="sidebar-nav" aria-label="Main navigation">
        <?php foreach (DASHBOARD_MENUS[$role] as $key => $item): ?>
            <?php
            [$label, $icon] = $item;
            $href = $item[2] ?? $baseHref . '?' . http_build_query(['view' => $key] + $params);
            ?>
            <?php if ($href === false): ?>
                <span class="pr-nav-disabled" aria-disabled="true" title="Planned for Phase 4">
                    <?= pr_icon($icon, 'pr-icon') ?>
                    <span><?= dashboardEscape($label) ?></span>
                </span>
                <?php continue; ?>
            <?php endif; ?>
            <a data-view="<?= dashboardEscape($key) ?>" href="<?= dashboardEscape($href) ?>"
               class="<?= $key === $view ? 'active' : '' ?>"
               <?= $key === $view ? 'aria-current="page"' : '' ?> title="<?= dashboardEscape($label) ?>">
                <?= pr_icon($icon, 'pr-icon') ?>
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
        <button class="<?= $sidebar ? 'sidebar-logout' : 'pr-header-btn' ?>" type="submit" title="Sign Out">
            <?= pr_icon('log-out', $sidebar ? 'pr-icon' : 'pr-icon pr-icon--sm') ?>
            <span>Sign Out</span>
        </button>
    </form>
    <?php
}

function playerNavigation(string $view, ?string $name, ?array $notifications, ?string $applicationLabel, string $baseHref): void
{
    $firstName = dashboardFirstName($name);
    ?>
    <header class="pr-dashboard-topbar pr-player-topbar">
        <a class="pr-player-brand" href="<?= dashboardEscape($baseHref) ?>">
            <?= pr_brand_mark('light') ?>
            <strong>PickleReserve</strong>
        </a>
        <nav class="pr-player-tabs" aria-label="Player navigation">
            <?php foreach (['book' => ['Available Courts', 'paddle'], 'reservations' => ['My Reservations', 'calendar'],
                'dashboard' => ['Overview', 'grid']] as $key => [$label, $icon]): ?>
                <a href="<?= dashboardEscape($baseHref . '?view=' . $key) ?>"<?= $view === $key ? ' aria-current="page"' : '' ?>>
                    <?= pr_icon($icon, 'pr-icon pr-icon--sm') ?> <span><?= $label ?></span>
                </a>
            <?php endforeach; ?>
        </nav>
        <div class="pr-dashboard-tools">
            <details class="pr-tool-popover">
                <summary class="pr-tool-btn" aria-label="Support">
                    <?= pr_icon('help', 'pr-icon') ?><span class="pr-tool-label">Support</span>
                </summary>
                <div class="pr-popover-card">
                    <strong>Need assistance?</strong>
                    <p>For court availability or payment questions, contact the facility listed in your reservation details.</p>
                </div>
            </details>
            <?php if ($notifications !== null) notificationBell($notifications); ?>
            <span class="pr-topbar-divider" aria-hidden="true"></span>
            <details class="pr-tool-popover pr-player-account">
                <summary class="pr-tool-btn pr-player-account-trigger" aria-label="Account menu">
                    <?php if ($firstName !== ''): ?>
                        <span class="pr-player-account-name"><?= dashboardEscape($firstName) ?></span>
                    <?php endif; ?>
                    <span class="pr-dashboard-avatar" aria-hidden="true"><?= pr_icon('user', 'pr-icon') ?></span>
                </summary>
                <div class="pr-popover-card pr-player-account-panel">
                    <div class="pr-player-account-head">
                        <span class="pr-dashboard-avatar" aria-hidden="true"><?= pr_icon('user', 'pr-icon') ?></span>
                        <div class="pr-player-account-meta">
                            <strong><?= dashboardEscape($name ?? 'Player') ?></strong>
                            <small>Player Account</small>
                        </div>
                    </div>
                    <nav class="pr-player-account-nav" aria-label="Account">
                        <?php foreach (['profile' => 'Profile', 'settings' => 'Settings'] as $key => $label): ?>
                            <a href="<?= dashboardEscape($baseHref . '?view=' . $key) ?>"<?= $view === $key ? ' aria-current="page"' : '' ?>>
                                <?= pr_icon($key === 'profile' ? 'user' : 'settings', 'pr-icon pr-icon--sm') ?>
                                <span><?= $label ?></span>
                            </a>
                        <?php endforeach; ?>
                        <?php if ($applicationLabel !== null): ?>
                            <a href="../owner/application.php"<?= $view === 'application' ? ' aria-current="page"' : '' ?>>
                                <?= pr_icon('briefcase', 'pr-icon pr-icon--sm') ?>
                                <span><?= dashboardEscape($applicationLabel) ?></span>
                            </a>
                        <?php endif; ?>
                    </nav>
                    <div class="pr-player-account-foot">
                        <?php dashboardLogout(false); ?>
                    </div>
                </div>
            </details>
        </div>
    </header>
    <?php
}

function dashboardLayoutStart(
    string $role,
    string $view,
    bool $signedIn,
    array $params = [],
    ?string $name = null,
    ?array $notifications = null,
    ?string $applicationLabel = null,
    string $baseHref = 'dashboard.php',
    ?string $topbarTitle = null,
    ?string $topbarSub = null
): void {
    if (!$signedIn) {
        echo '<main class="pr-main">';
        return;
    }
    if ($role === 'player') {
        ?>
        <div class="pr-dashboard-shell pr-dashboard-shell--player">
            <a class="pr-skip-link" href="#dashboard">Skip to main content</a>
            <div class="pr-shell-body">
                <?php playerNavigation($view, $name, $notifications, $applicationLabel, $baseHref); ?>
                <main class="admin-main" id="dashboard" tabindex="-1">
        <?php
        return;
    }

    $roleSub = match ($role) {
        'admin' => 'Admin',
        'owner' => 'Owner Dashboard',
        default => 'Player Dashboard',
    };
    $roleBadge = ucfirst($role);
    $firstName = dashboardFirstName($name);
    $supportCopy = match ($role) {
        'admin' => 'Review pending applications, disputes, and audit entries from the sidebar. All Admin actions are recorded in the Audit Log.',
        'owner' => 'Manage courts, one-hour schedules, payment verification, and refunds for your assigned facilities.',
        default => 'For court availability or payment destination questions, contact the facility listed in your reservation details.',
    };
    ?>
    <div class="admin-shell pr-dashboard-shell pr-dashboard-shell--<?= dashboardEscape($role) ?>">
        <a class="pr-skip-link" href="#dashboard">Skip to main content</a>
        <div class="pr-drawer-backdrop" data-drawer-backdrop aria-hidden="true"></div>
        <aside id="pr-sidebar" class="sidebar">
            <a class="sidebar-brand" href="<?= dashboardEscape($baseHref) ?>">
                <?= pr_brand_mark('dark') ?>
                <span class="sidebar-brand-copy">
                    <strong class="sidebar-brand-name">PickleReserve</strong>
                    <span class="sidebar-brand-sub"><?= dashboardEscape($roleSub) ?></span>
                </span>
            </a>

            <?php dashboardMenu($role, $view, $params, $baseHref); ?>

            <div class="sidebar-bottom">
                <?php if ($applicationLabel !== null): ?>
                    <a class="pr-onboarding-link<?= $view === 'application' ? ' active' : '' ?>" href="../owner/application.php"<?= $view === 'application' ? ' aria-current="page"' : '' ?>>
                        <?= pr_icon('briefcase', 'pr-icon') ?>
                        <span><?= dashboardEscape($applicationLabel) ?></span>
                    </a>
                <?php endif; ?>
                <?php dashboardLogout(true); ?>
            </div>
        </aside>

        <div class="pr-shell-body">
            <header class="pr-dashboard-topbar">
                <div class="pr-topbar-left">
                    <button type="button" class="pr-drawer-toggle" aria-expanded="false" aria-controls="pr-sidebar" aria-label="Open navigation menu">
                        <?= pr_icon('menu', 'pr-icon pr-icon--lg') ?>
                    </button>
                    <?php if ($topbarTitle !== null): ?>
                        <div class="pr-topbar-heading">
                            <h1 class="pr-topbar-title"><?= dashboardEscape($topbarTitle) ?></h1>
                            <?php if ($topbarSub !== null && $topbarSub !== ''): ?>
                                <p class="pr-topbar-sub"><?= dashboardEscape($topbarSub) ?></p>
                            <?php endif; ?>
                        </div>
                    <?php else: ?>
                        <strong class="pr-welcome"><?= $firstName !== '' ? 'Welcome, ' . dashboardEscape($firstName) : 'Welcome' ?></strong>
                    <?php endif; ?>
                </div>

                <div class="pr-dashboard-tools">
                    <details class="pr-tool-popover">
                        <summary class="pr-tool-btn">
                            <?= pr_icon('help', 'pr-icon') ?>
                            <span class="pr-tool-label">Support</span>
                        </summary>
                        <div class="pr-popover-card">
                            <strong>Need assistance?</strong>
                            <p><?= dashboardEscape($supportCopy) ?></p>
                        </div>
                    </details>

                    <?php if ($notifications !== null) notificationBell($notifications); ?>

                    <span class="pr-topbar-divider" aria-hidden="true"></span>

                    <div class="pr-dashboard-user">
                        <div class="pr-dashboard-user-meta">
                            <strong><?= dashboardEscape($name ?? $roleBadge) ?></strong>
                            <small><?= dashboardEscape($roleBadge) ?></small>
                        </div>
                        <span class="pr-dashboard-avatar" aria-hidden="true">
                            <?= pr_icon('user', 'pr-icon') ?>
                        </span>
                    </div>
                </div>
            </header>

            <main class="admin-main" id="dashboard" tabindex="-1">
    <?php
}

function dashboardLayoutEnd(string $role, bool $signedIn = true): void
{
    echo '</main>';
    if ($signedIn) {
        echo '</div></div><script src="../assets/js/dashboard.js" defer></script>';
    }
}
