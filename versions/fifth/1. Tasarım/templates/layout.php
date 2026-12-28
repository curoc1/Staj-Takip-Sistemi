<?php
declare(strict_types=1);
/**
 * @var string $title
 * @var string $content
 * @var ?array $actor
 * @var callable $e
 * @var callable $roleLabel
 * @var string $csrfField
 * @var ?array $flash
 * @var ?array $credentials
 * @var int $unreadCount
 * @var string $activeNav
 * @var array $breadcrumbs
 */
$navigation = [];
if ($actor !== null) {
    $role = $actor['role'];
    if ($role !== 'admin') {
        $navigation['dashboard'] = ['/', 'Panelim', 'grid'];
    }
    if (in_array($role, ['admin', 'teacher'], true)) {
        $navigation['schools'] = [$schoolsNavUrl ?? '/schools', 'Okullar', 'school'];
        $navigation['reports'] = ['/reports', 'Raporlar', 'chart'];
    }
    $navigation['notifications'] = ['/notifications', 'Bildirimler', 'bell'];
    if ($role === 'admin') {
        $navigation['automation'] = ['/admin/automations', 'Otomasyon', 'bolt'];
        $navigation['audit'] = [$auditNavUrl ?? '/admin/audit', 'Denetim Günlüğü', 'book'];
    }
}
$homeUrl = ($actor['role'] ?? '') === 'admin' ? '/schools' : '/';
?>
<!doctype html>
<html lang="tr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= $e($title) ?> — Staj Takip Sistemi</title>
    <link rel="icon" type="image/png" href="/assets/sts-logo-icon.png">
    <link rel="apple-touch-icon" href="/assets/sts-logo-icon.png">
    <style nonce="<?= $e($styleNonce) ?>">
        @keyframes skeleton-sweep { from { background-position:100% 0 } to { background-position:0 0 } }
        /* Opening palette and header geometry. */
        @media screen {
            :root {
                --slot-color: #e4e9ed;
                --slot-light: #f1f4f6;
                --skeleton-fill: linear-gradient(105deg,var(--slot-color) 29%,var(--slot-light) 50%,var(--slot-color) 71%) 100% 0 / 240% 100% var(--slot-color);
            }
            @supports (color:color-mix(in srgb, black, white)) {
                :root {
                    --slot-color:color-mix(in srgb,var(--sts58-accent,var(--teal,#53647a)) 12%,var(--surface,#fff));
                    --slot-light:color-mix(in srgb,var(--sts58-accent,var(--teal,#53647a)) 4%,var(--surface,#fff));
                }
            }
            html[data-theme="dark"] {
                --slot-color:#2c3746; --slot-light:#384456;
                --skeleton-fill:linear-gradient(105deg,var(--slot-color) 29%,var(--slot-light) 50%,var(--slot-color) 71%) 100% 0 / 240% 100% var(--slot-color);
            }
            @media (prefers-reduced-motion:no-preference) {
                :root { --skeleton-animation:skeleton-sweep 1.55s linear infinite }
            }
            /* Keep room for the header buttons revealed by the deferred scripts. */
            html[data-sts-opening] .page-app .workspace-header :is([data-open-navigation-settings], #theme-toggle)[hidden] {
                display:inline-flex !important;
                visibility:hidden;
            }
            @media (max-width:1079px) {
                html[data-sts-opening] .page-app:not(.has-sidebar-toggle) > :is(#site-sidebar, #school-explorer) {
                    display:none !important;
                }
                html[data-sts-opening] .page-app:not(.has-sidebar-toggle) .workspace-header .sidebar-toggle[hidden] {
                    display:inline-flex !important;
                    visibility:hidden;
                }
            }
            html[data-sts-opening] #main-content > .container { visibility:hidden; pointer-events:none }
        }
    </style>
    <script src="/assets/loading.js?v=opening21" async fetchpriority="high"></script>
    <?php if ($screen === 'student_detail'): ?>
        <script src="/assets/profile-photo.js?v=2" defer></script>
    <?php endif; ?>
    <script src="/assets/confirm-action.js" defer></script>
    <script src="/assets/create-dialog.js?v=3" defer></script>
    <script src="/assets/app.js?v=14dec5b" defer></script>
    <script src="/assets/sidebar.js?v=4" defer></script>
    <script src="/assets/attendance.js" defer></script>
    <script src="/assets/page-guide.js" defer></script>
    <?php if (!empty($flash['remaining_seconds'])): ?>
        <script src="/assets/mail-cooldown.js" defer></script>
    <?php endif; ?>
    <?php if (in_array($screen, ['audit', 'automation_logs'], true)): ?>
        <script src="/assets/audit-live.js?v=automation-main-2" defer></script>
    <?php endif; ?>
    <?php if (in_array($screen, ['automations', 'automation_logs'], true)): ?>
        <script src="/assets/automation.js?v=design4-recipients" defer></script>
    <?php endif; ?>
    <?php if ($actor === null): ?><link rel="preload" as="image" href="/assets/atolye.webp" fetchpriority="high"><?php endif; ?>
    <link rel="stylesheet" href="/assets/renk.css?v=d1aeb8449562">
</head>
<body class="<?= $actor === null ? 'page-auth' : 'page-app screen-' . $e($screen) . ($showSchoolExplorer ? ' with-tree' : '') ?>"
    <?php if (($actor['role'] ?? null) === 'admin'): ?>
        data-navigation-scope="<?= $e($navigationScope) ?>" data-remember-branches="<?= $navigationPreferences['schools'] ? '1' : '0' ?>"
    <?php endif; ?>>
    <link rel="stylesheet" href="/assets/app.css?v=design4-main-2">
    <link rel="stylesheet" href="/assets/design-2.css?v=bilgi-2">
    <link rel="stylesheet" href="/assets/design-4.css?v=slots21b">
    <link rel="stylesheet" href="/assets/account-mail.css">
    <link rel="stylesheet" href="/assets/fifth-version.css?v=2">
    <?php if (in_array($screen, ['audit', 'automation_logs'], true)): ?>
        <link rel="stylesheet" href="/assets/audit-live.css?v=2">
    <?php endif; ?>
    <?php if (in_array($screen, ['automations', 'automation_logs'], true)): ?>
        <link rel="stylesheet" href="/assets/automation.css?v=design4-recipients">
    <?php endif; ?>
    <link rel="stylesheet" href="/assets/qa-layout.css?v=8">
    <link rel="stylesheet" href="/assets/sts-finish.css?v=4b4c1d9ba722">
    <a href="#main-content"  class="skip-link">İçeriğe geç</a>
    <header id="site-sidebar" class="site-header no-print">
        <div class="container masthead">
            <a class="brand" href="<?= $e($homeUrl) ?>">
                <img src="/assets/sts-logo-icon.png" alt="" width="62" height="36">
                <span>Staj Takip Sistemi</span>
            </a>
            <?php if ($actor === null): ?>
                <span class="masthead__context"><i class="icon icon--school" aria-hidden="true"></i> Mesleki Eğitim Portalı</span>
            <?php else: ?>
                <button type="button" class="btn btn--sm sidebar-close" aria-label="Menüyü kapat" hidden>×</button>
            <?php endif; ?>
        </div>
        <?php if ($actor !== null): ?>
            <nav class="container topnav" aria-label="Ana menü">
                <?php foreach ($navigation as $key => [$url, $label, $icon]): ?>
                    <a class="topnav__link<?= $key === 'schools' && $showSchoolExplorer ? ' topnav__link--section' : '' ?>" href="<?= $e($url) ?>"<?= ($key === $activeNav && ($key !== 'schools' || $screen === 'schools')) ? ' aria-current="page"' : '' ?>>
                        <i class="icon icon--<?= $e($icon) ?>" aria-hidden="true"></i><?= $e($label) ?>
                        <?php if ($key === 'notifications' && $unreadCount > 0): ?>
                            <span class="badge-count" aria-label="<?= $e($unreadCount . ' okunmamış bildirim') ?>"><?= $e($unreadCount) ?></span>
                        <?php endif; ?>
                    </a>
                <?php endforeach; ?>
            </nav>
        <?php endif; ?>
    </header>
    <?php if ($showSchoolExplorer): require __DIR__ . '/navigation_tree.php'; endif; ?>
    <?php if ($actor !== null): ?>
        <header class="workspace-header no-print">
            <div class="container workspace-header__inner">
                <button type="button" class="btn btn--outline sidebar-toggle" aria-controls="site-sidebar" aria-expanded="false" hidden>Menü</button>
            <?php if ($breadcrumbs !== []): ?>
                <nav class="breadcrumbs" aria-label="Konum yolu">
                    <?php $parent = $breadcrumbs[count($breadcrumbs) - 2]['href'] ?? null; ?>
                    <?php if ($parent): ?><a class="back-link workspace-back" aria-label="Bir üst sayfaya dön" href="<?= $e($parent) ?>"><span class="workspace-back__arrow" aria-hidden="true"></span>Geri</a><?php endif; ?>
                    <ol class="breadcrumbs__list">
                        <?php foreach ($breadcrumbs as $idx => $crumb): ?>
                            <li class="breadcrumbs__item">
                                <?php if (!empty($crumb['href'])): ?>
                                    <a class="breadcrumbs__link" href="<?= $e($crumb['href']) ?>"><?= $e($crumb['label']) ?></a>
                                <?php else: ?>
                                    <span class="breadcrumbs__current" aria-current="page"><?= $e($crumb['label']) ?></span>
                                <?php endif; ?>
                            </li>
                        <?php endforeach; ?>
                    </ol>
                </nav>
            <?php else: ?>
                <span class="workspace-header__title"><?= $e($title) ?></span>
            <?php endif; ?>
                <?php if ($showSchoolExplorer): ?>
                    <button type="button" class="btn btn--outline sidebar-toggle school-explorer-toggle"
                            aria-controls="school-explorer" aria-expanded="false" hidden>Okullar</button>
                <?php endif; ?>
                <div class="account">
                    <span class="account__icon icon icon--user" aria-hidden="true"></span>
                    <div><strong><?= $e($actor['username']) ?></strong><small><?= $e($roleLabel($role)) ?></small></div>
                    <?php if ($role === 'admin'): ?>
                        <button type="button" class="btn btn--outline btn--sm" data-open-navigation-settings aria-haspopup="dialog" hidden>Ayarlar</button>
                    <?php endif; ?>
                    <form method="post" action="/logout">
                        <?= $csrfField ?>
                        <button class="btn btn--outline btn--sm" <?= $confirmAction($actor['username'], 'Bu cihazdaki oturumunuz kapatılacak.') ?>>Çıkış</button>
                    </form>
                </div>
            </div>
        </header>
    <?php endif; ?>
    <?php if (($actor['role'] ?? null) === 'admin'): require __DIR__ . '/navigation_settings.php'; endif; ?>
    <div class="print-brand" aria-hidden="true"><img src="/assets/sts-logo-icon.png" alt="" width="47" height="27">Staj Takip Sistemi</div>
    <span class="sr-only" role="status" id="page-loading-status"></span>
    <main id="main-content" tabindex="-1" class="main-shell">
        <div class="container">
            <?php if ($screen !== 'login') require __DIR__ . '/flash_alert.php'; ?>

            <?php if ($credentials !== null && !empty($credentials['items'])): ?>
                <section class="cred-banner no-print" aria-label="Tek seferlik giriş bilgileri">
                    <div class="cred-banner__head">
                        <div>
                            <h2 class="cred-banner__title"><?= $e($credentials['title'] ?? 'Yeni Hesap Giriş Bilgileri') ?></h2>
                            <p class="cred-banner__warn">Bu bilgiler yalnızca bir kez gösterilir. Sayfadan ayrılmadan önce kopyalayın.</p>
                        </div>
                    </div>
                    <div class="cred-grid">
                        <?php foreach ($credentials['items'] as $item): ?>
                            <div class="cred-card">
                                <div class="cred-card__head">
                                    <span class="pill pill--info"><?= $e($item['role_label'] ?? '') ?></span>
                                    <strong class="cred-card__name"><?= $e($item['full_name'] ?? '') ?></strong>
                                </div>
                                <dl class="cred-dl">
                                    <div class="cred-dl__row">
                                        <dt><?= $e($item['login_label'] ?? 'Giriş') ?></dt>
                                        <dd>
                                            <code class="cred-code"><?= $e($item['login_value'] ?? '') ?></code>
                                            <button type="button" class="btn btn--outline btn--xs" data-copy-text="<?= $e($item['login_value'] ?? '') ?>">Kopyala</button>
                                        </dd>
                                    </div>
                                    <?php if (!empty($item['password'])): ?>
                                        <div class="cred-dl__row">
                                            <dt>Parola</dt>
                                            <dd>
                                                <code class="cred-code cred-code--pass"><?= $e($item['password']) ?></code>
                                                <button type="button" class="btn btn--primary btn--xs" data-copy-text="<?= $e($item['password']) ?>">Parolayı Kopyala</button>
                                            </dd>
                                        </div>
                                    <?php endif; ?>
                                </dl>
                                <?php if (!empty($item['note'])): ?>
                                    <p class="cred-card__note"><?= $e($item['note']) ?></p>
                                <?php endif; ?>
                                <?php if (($actor['role'] ?? null) === 'admin' && ($tab ?? null) === 'teachers'
                                    && isset($item['teacher_mail_id'], $item['teacher_mail_department_id'])
                                    && (int) ($department['id'] ?? 0) === $item['teacher_mail_department_id']): ?>
                                    <form method="post" action="/departments/<?= $e($item['teacher_mail_department_id']) ?>/teachers/<?= $e($item['teacher_mail_id']) ?>/enrollment-mail" class="inline-form">
                                        <?= $csrfField ?>
                                        <button type="submit" class="btn btn--outline btn--xs">Bilgi e-postası gönder</button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </section>
            <?php endif; ?>

            <?php if ($actor !== null): ?><noscript><p>Onay gerektiren işlemler için JavaScript’i etkinleştirin.</p></noscript><?php endif; ?>
            <?= $content ?>
        </div>
    </main>

    <?php if ($actor !== null): ?>
        <dialog id="action-confirmation" class="create-dialog no-print" aria-labelledby="confirm-title" aria-describedby="confirm-effect">
            <h2 id="confirm-title"></h2>
            <p id="confirm-effect"></p>
            <div class="form-actions">
                <button type="button" class="btn btn--outline" data-cancel-action autofocus>Vazgeç</button>
                <button type="button" class="btn btn--danger" data-accept-action>Onayla</button>
            </div>
        </dialog>
    <?php endif; ?>
    <footer class="footer no-print">
        <div class="container footer__inner">
            <span>Staj Takip Sistemi</span>
            <span>İşletmelerde Mesleki Eğitim</span>
        </div>
    </footer>
</body>
</html>
