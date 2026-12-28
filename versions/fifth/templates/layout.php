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
        :root { --skeleton-fill: linear-gradient(100deg, #e4def3 30%, #faf8ff 50%, #e4def3 70%) 100% 0 / 250% 100% #e4def3; }
        @keyframes skeleton-sweep { from { background-position: 100% 0 } to { background-position: 0 0 } }
        .entry-skeleton { display: none; }
        @media screen {
            body:not(:has(#main-content :is(h1, h2, [role="alert"]))) > .entry-skeleton {
                display: grid; gap: .85rem; position: absolute; top: 7rem; left: 5%; width: min(90%, 28rem); pointer-events: none;
            }
            .entry-skeleton span { height: .9rem; border-radius: .35rem; background: var(--skeleton-fill); }
            .entry-skeleton span:first-child { width: 65%; height: 1.8rem; }
            .entry-skeleton span:last-child { width: 78%; }
        }
        @media screen and (min-width: 1080px) {
            .page-app > .entry-skeleton { margin-left: var(--rail-width, 224px); }
            .with-tree > .entry-skeleton { margin-left: calc(2 * var(--rail-width, 224px)); }
            .page-auth > .entry-skeleton { left: 57%; top: 32vh; width: min(36%, 26rem); }
        }
        @media (prefers-reduced-motion: no-preference) {
            :root { --skeleton-animation: skeleton-sweep 1.35s linear infinite; }
            .entry-skeleton span { animation: var(--skeleton-animation); }
        }
    </style>
    <script src="/assets/loading.js?v=1" async></script>
    <?php if ($screen === 'student_detail'): ?>
        <script src="/assets/profile-photo.js?v=2" defer></script>
    <?php endif; ?>
    <script src="/assets/confirm-action.js" defer></script>
    <script src="/assets/create-dialog.js?v=3" defer></script>
    <script src="/assets/app.js?v=2" defer></script>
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
</head>
<body class="<?= $actor === null ? 'page-auth' : 'page-app screen-' . $e($screen) . ($showSchoolExplorer ? ' with-tree' : '') ?>"
    <?php if (($actor['role'] ?? null) === 'admin'): ?>
        data-navigation-scope="<?= $e($navigationScope) ?>" data-remember-branches="<?= $navigationPreferences['schools'] ? '1' : '0' ?>"
    <?php endif; ?>>
    <!-- Body stylesheets let the small first-paint placeholder precede their render barrier. -->
    <div class="entry-skeleton" aria-hidden="true"><span></span><span></span><span></span></div>
    <link rel="stylesheet" href="/assets/app.css?v=design4-main-2">
    <link rel="stylesheet" href="/assets/design-2.css?v=bilgi-2">
    <link rel="stylesheet" href="/assets/design-4.css?v=school-tabs-2">
    <link rel="stylesheet" href="/assets/account-mail.css">
    <link rel="stylesheet" href="/assets/fifth-version.css?v=2">
    <?php if (in_array($screen, ['audit', 'automation_logs'], true)): ?>
        <link rel="stylesheet" href="/assets/audit-live.css?v=2">
    <?php endif; ?>
    <?php if (in_array($screen, ['automations', 'automation_logs'], true)): ?>
        <link rel="stylesheet" href="/assets/automation.css?v=design4-recipients">
    <?php endif; ?>
    <a href="#main-content" class="skip-link">İçeriğe geç</a>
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
