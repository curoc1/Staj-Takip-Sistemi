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
    if ($role === 'admin') {
        $navigation['office'] = ['/merkez', 'Genel bakış', 'grid'];
        $navigation['pupils'] = ['/ogrenciler', 'Öğrenciler', 'people'];
    }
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
$homeUrl = ($actor['role'] ?? '') === 'admin' ? '/merkez' : '/';
?>
<!doctype html>
<html lang="tr">
<?php $inPlace = $actor !== null && ($_SERVER['HTTP_X_STS_VISIT'] ?? '') === '1'; ?>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <?php if (!$inPlace): ?><script src="/assets/theme.js?v=1"></script><?php endif; ?>
    <title><?= $e($title) ?> — Staj Takip Sistemi</title>
    <?php if (!$inPlace): ?>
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
    <script src="/assets/view.js?v=visit26f" defer></script>
    <?php if ($actor !== null): ?>
        <script src="/assets/profile-photo.js?v=visit26f" defer></script>
    <?php endif; ?>
    <script src="/assets/confirm-action.js?v=visit26f" defer></script>
    <script src="/assets/create-dialog.js?v=visit26f" defer></script>
    <script src="/assets/app.js?v=d4.4" defer></script>
    <script src="/assets/sidebar.js?v=visit26f" defer></script>
    <script src="/assets/attendance.js?v=visit26f" defer></script>
    <script src="/assets/page-guide.js?v=visit26f" defer></script>
    <?php if ($actor !== null): ?>
        <script src="/assets/mail-cooldown.js?v=visit26f" defer></script>
        <script src="/assets/audit-live.js?v=visit26f" defer></script>
        <script src="/assets/automation.js?v=visit26f" defer></script>
        <script src="/assets/office.js?v=d4.4" defer></script>
        <script src="/assets/navigation.js?v=d4.4" defer></script>
    <?php endif; ?>
    <?php endif; ?>
    <?php if ($actor === null): ?><link rel="preload" as="image" href="/assets/atolye.webp" fetchpriority="high"><?php endif; ?>
</head>
<body data-visit-version="d4.4" class="<?= $actor === null ? 'page-auth' : 'page-app screen-' . $e($screen) . ($showSchoolExplorer ? ' with-tree' : '') ?>"
    <?php if (($actor['role'] ?? null) === 'admin'): ?>
        data-navigation-scope="<?= $e($navigationScope) ?>" data-remember-branches="<?= $navigationPreferences['schools'] ? '1' : '0' ?>"
    <?php endif; ?>>
    <?php if (!$inPlace): ?>
    <link rel="stylesheet" href="/assets/app.css?v=text27b">
    <link rel="stylesheet" href="/assets/design-2.css?v=text27b">
    <link rel="stylesheet" href="/assets/design-4.css?v=slots21b">
    <link rel="stylesheet" href="/assets/account-mail.css">
    <link rel="stylesheet" href="/assets/fifth-version.css?v=text27b">
    <?php if ($actor !== null): ?>
        <link rel="stylesheet" href="/assets/audit-live.css?v=text27b">
    <?php endif; ?>
    <?php if ($actor !== null): ?>
        <link rel="stylesheet" href="/assets/automation.css?v=text27b">
    <?php endif; ?>
    <link rel="stylesheet" href="/assets/compact.css?v=text27b">
    <link rel="stylesheet" href="/assets/qa-layout.css?v=text27b">
    <link rel="stylesheet" href="/assets/sts-finish.css?v=d391056fd452">
    <link rel="stylesheet" href="/assets/theme.css?v=text27b">
    <?php if (($actor['role']??null)==='admin'): ?><link rel="stylesheet" href="/assets/interviews.css?v=d4.4"><?php endif; ?>
    <link rel="stylesheet" href="/assets/dort.css?v=d4.4">
    <?php endif; ?>
    <a href="#main-content"  class="skip-link">İçeriğe geç</a>
    <?php $themeButton = static function () { ?><button id="theme-toggle" type="button" class="btn btn--outline btn--sm no-print" hidden aria-label="Koyu temaya geç">
                        <svg aria-hidden="true" class="moon" viewBox="0 0 24 24"><path d="M20.8 14A9 9 0 0 1 10 3.2 9 9 0 1 0 20.8 14Z"/></svg>
                        <svg aria-hidden="true" class="sun" viewBox="0 0 24 24"><circle cx="12" cy="12" r="4"/><path d="M12 2v2m0 16v2M2 12h2m16 0h2M5 5l1.5 1.5m11 11L19 19M5 19l1.5-1.5m11-11L19 5"/></svg>
                    </button><?php }; ?>
    <header id="site-sidebar" class="site-header no-print">
        <div class="container masthead">
            <a class="brand" href="<?= $e($homeUrl) ?>">
                <img src="/assets/sts-logo-icon.png" alt="" width="62" height="36">
                <span>Staj Takip Sistemi</span>
            </a>
            <?php if ($actor === null): ?>
                <span class="masthead__context"><i class="icon icon--school" aria-hidden="true"></i> Mesleki Eğitim Portalı</span>
                <?php $themeButton(); ?>
            <?php else: ?>
                <button type="button" class="btn btn--sm sidebar-close" aria-label="Menüyü kapat" hidden>×</button>
            <?php endif; ?>
        </div>
        <?php if ($actor !== null): ?>
            <?php $treeOwnsCurrent = $showSchoolExplorer && in_array($screen, ['school_detail', 'department_detail', 'class_roster', 'student_detail', 'guardian_profile'], true); ?>
            <nav class="container topnav" aria-label="Ana menü">
                <?php foreach ($navigation as $key => [$url, $label, $icon]): ?>
                    <?php
                    $isSectionParent = $key === 'schools' && $treeOwnsCurrent;
                    $isCurrentNav = $key === $activeNav && !$isSectionParent;
                    ?>
                    <a class="topnav__link<?= $isSectionParent ? ' topnav__link--section' : '' ?>" href="<?= $e($url) ?>"<?= $isCurrentNav ? ' aria-current="page"' : '' ?>>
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
                            aria-controls="school-explorer" aria-expanded="false" hidden>Sınıflar</button>
                <?php endif; ?>
                <?php if ($role==='admin'): ?>
                <button type="button" class="v-search-launch" data-open-create="find-student" aria-haspopup="dialog" aria-label="Öğrenci ara">
                    <i class="icon icon--search" aria-hidden="true"></i><span>Öğrenci ara</span><kbd>Ctrl K</kbd>
                </button>
                <?php endif; ?>
                <div class="account">
                    <span class="account__icon icon icon--user" aria-hidden="true"></span>
                    <div><strong><?= $e($actor['username']) ?></strong><small><?= $e($roleLabel($role)) ?></small></div>
                    <?php $themeButton(); ?>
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
                            <p class="cred-banner__warn">Bu bilgilere yalnız bu sayfada erişebilirsiniz. Ayrılmadan önce kopyalayın.</p>
                        </div>
                    </div>
                    <div class="cred-grid">
                        <?php foreach (array_values($credentials['items']) as $credIndex=>$item): ?>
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
                                                <details class="cred-reveal">
                                                    <summary><span>Parolayı göster</span><span>Parolayı gizle</span></summary>
                                                    <code id="cred-once-<?= $credIndex ?>" class="cred-code cred-code--pass"><?= $e($item['password']) ?></code>
                                                </details>
                                                <button type="button" class="btn btn--primary btn--xs" data-copy-from="cred-once-<?= $credIndex ?>">Parolayı kopyala</button>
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
            <?php if (($actor['role']??null)==='admin'): ?>
                <dialog id="find-student" class="create-dialog v-find" aria-labelledby="find-label">
                    <h2 id="find-label" tabindex="-1">Öğrenci ara</h2>
                    <form method="get" action="/ogrenciler">
                        <label for="find-box">Ad, numara, sınıf veya işletme</label>
                        <input type="text" inputmode="search" autocomplete="off" class="input" name="q" id="find-box" maxlength="90">
                        <p role="status" data-find-status>En az iki karakter yazın.</p>
                        <div data-find-results></div>
                        <div class="form-actions"><button type="button" class="btn btn--outline" data-close-create>Kapat</button>
                            <button type="submit" class="btn btn--primary">Listeyi aç</button></div>
                    </form>
                </dialog>
            <?php endif; ?>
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
