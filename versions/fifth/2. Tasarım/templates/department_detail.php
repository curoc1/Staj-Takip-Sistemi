<?php
declare(strict_types=1);

use STS\Infrastructure\GmailSmtp;
/**
 * @var array $actor
 * @var array $department
 * @var string $tab
 * @var bool $includeArchived
 * @var array $classes
 * @var array $categories
 * @var array $teachers
 * @var array $workplaces
 * @var array $guardians
 * @var int $now
 * @var callable $e
 * @var callable $phoneFmt
 * @var string $csrfField
 */
$isAdmin = ($actor['role'] ?? '') === 'admin';
$deptId = (int) $department['id'];
$schoolId = (int) $department['school_id'];
$stats = $department['stats'] ?? [];
$archivedQuery = $includeArchived ? '&archived=1' : '';
$currentUrl = '/departments/' . $deptId . '?tab=' . $tab . $archivedQuery;
$deptStudentPath = '/departments/' . $deptId . '/students/create';
$activeClasses = array_values(array_filter($classes, static fn(array $c): bool => $c['archived_at'] === null));
$canEnroll = $isAdmin && $department['archived_at'] === null && $department['school_archived_at'] === null && $activeClasses !== [];
?>

<div class="page-head">
    <div>
        <p class="entity-label">Alan yönetimi</p>
        <?php
        $guide = match ($tab) {
            'students' => ['Alan öğrenci listesi', 'Öğrencinin adına basarak profilini veya sınıf adına basarak sınıf listesini açabilirsiniz.'],
            'teachers' => ['Koordinatör öğretmen ne yapar?', 'Öğrencinin stajını takip eden ve haftalık raporlarını inceleyen öğretmendir. Bu liste seçili alana bağlı öğretmenleri gösterir.'],
            'workplaces' => ['İşletme ile işletme yetkilisi arasındaki fark', 'İşletme staj yapılan kurumdur. Yetkili, o kurum adına giriş yapan kişidir. Kayıt açacaksanız önce işletmeyi, sonra yetkiliyi ekleyin.'],
            'guardians' => ['Veli kaydı nasıl eşleşir?', 'Aynı telefon numarasıyla kayıtlı kardeşler tek veli hesabına bağlanır. Öğrencinin kendi telefon numarası veli numarasından farklı olmalıdır.'],
            default => ['Bu alanın sınıflarına geçin', $isAdmin
                ? 'Listeden sınıfı açarak öğrencileri görün. Sınıf Ekle yeni bir sınıf açar. Öğrenci Ekle ise bu alandaki mevcut bir sınıfa kayıt yapar.'
                : 'Öğrencileri ve staj durumlarını görmek için ilgili sınıfı açın.'],
        };
        ?>
        <div class="heading-with-guide">
            <h1 class="page-head__title">
                <?= $e($department['name']) ?>
                <?php if (($department['code'] ?? '') !== ''): ?>
                    <span class="pill pill--neutral mono"><?= $e($department['code']) ?></span>
                <?php endif; ?>
            </h1>
            <?php require __DIR__ . '/page_guide.php'; ?>
        </div>
        <p class="page-head__sub"><?php if ($includeArchived ?? false): ?><span class="pill pill--warning">Arşiv dahil</span> <?php endif; ?><?= $e($department['school_name']) ?> · <?= $e($stats['classes'] ?? 0) ?> sınıf · <?= $e($stats['teachers'] ?? 0) ?> öğretmen · <?= $e($stats['workplaces'] ?? 0) ?> işletme</p>
    </div>
    <div class="page-head__actions">
        <?php if ($includeArchived): ?>
            <a class="btn btn--outline btn--sm" href="/departments/<?= $e($deptId) ?>?tab=<?= $e($tab) ?>">Yalnızca aktif kayıtlar</a>
        <?php else: ?>
            <a class="btn btn--outline btn--sm" href="/departments/<?= $e($deptId) ?>?tab=<?= $e($tab) ?>&archived=1">Arşivlenenleri Göster</a>
        <?php endif; ?>
        <a class="btn btn--outline btn--sm" href="/reports?department_id=<?= $e($deptId) ?>">Alan Raporu</a>
    </div>
</div>

<?php $placementBase = '/departments/' . $deptId . '?tab=students' . $archivedQuery; require __DIR__ . '/placement_stats.php'; ?>

<nav class="tab-bar department-tabs" aria-label="Alan sekmeleri">
    <a class="tab-bar__item"<?= $tab === 'classes' ? ' aria-current="page"' : '' ?> href="/departments/<?= $e($deptId) ?>?tab=classes<?= $e($archivedQuery) ?>">
        Sınıflar <span class="tab-bar__count"><?= $e(count($classes)) ?></span>
    </a>
    <a class="tab-bar__item"<?= $tab === 'students' ? ' aria-current="page"' : '' ?> href="/departments/<?= $e($deptId) ?>?tab=students<?= $e($archivedQuery) ?>">Öğrenciler <span class="tab-bar__count"><?= $e((int) ($stats['total_students'] ?? 0)) ?></span></a>
    <a class="tab-bar__item"<?= $tab === 'teachers' ? ' aria-current="page"' : '' ?> href="/departments/<?= $e($deptId) ?>?tab=teachers<?= $e($archivedQuery) ?>">
        Öğretmenler <span class="tab-bar__count"><?= $e(count($teachers)) ?></span>
    </a>
    <a class="tab-bar__item"<?= $tab === 'workplaces' ? ' aria-current="page"' : '' ?> href="/departments/<?= $e($deptId) ?>?tab=workplaces<?= $e($archivedQuery) ?>">
        İşletmeler <span class="tab-bar__count"><?= $e(count($workplaces)) ?></span>
    </a>
    <a class="tab-bar__item"<?= $tab === 'guardians' ? ' aria-current="page"' : '' ?> href="/departments/<?= $e($deptId) ?>?tab=guardians<?= $e($archivedQuery) ?>">
        Veliler <span class="tab-bar__count"><?= $e(count($guardians)) ?></span>
    </a>
</nav>

<?php if ($tab === 'classes'): ?>
    <?php
    $firstCategoryPath = '/schools/' . $schoolId . '/categories/create';
    $classCreatePath = '/departments/' . $deptId . '/classes/create';
    ?>
    <section class="panel">
        <div class="panel__head">
            <h2 class="panel__title">Sınıflar</h2>
            <?php if ($isAdmin && $department['archived_at'] === null): ?>
                <div class="create-actions">
                    <?php if ($canEnroll): ?>
                        <button type="button" class="btn btn--outline btn--sm no-print"
                                data-open-create="create-dept-student" aria-haspopup="dialog" aria-controls="create-dept-student">+ Öğrenci ve Veli Ekle</button>
                    <?php endif; ?>
                    <button type="button" class="btn btn--primary btn--sm no-print"
                            data-open-create="create-class" aria-haspopup="dialog" aria-controls="create-class">+ Sınıf Ekle</button>
                </div>
            <?php endif; ?>
        </div>
        <?php if ($isAdmin && $department['archived_at'] === null): ?>
            <dialog id="create-class" class="create-dialog no-print" aria-labelledby="create-class-title"
                    <?= (($_GET['new_class'] ?? '') === '1' || $oldForm === $classCreatePath || $oldForm === $firstCategoryPath) ? ' data-reopen-create' : '' ?>>
                <h2 id="create-class-title" tabindex="-1">Sınıf Ekle</h2>
                <p class="disclosure-help">Okulda tanımlı program türlerinden birini seçerek yeni sınıf açınız.</p>
                <?php if ($categories === []): ?>
                    <form method="post" action="/schools/<?= $e($schoolId) ?>/categories/create" class="form-stack">
                        <?= $csrfField ?>
                        <?= $formError($firstCategoryPath) ?>
                        <input type="hidden" name="return_department" value="<?= $e($deptId) ?>">
                        <label for="first-category">Önce bir program türü oluşturun</label>
                        <input id="first-category" class="input" name="name" maxlength="80" required placeholder="Örn. ATP" value="<?= $e($old('name', '', $firstCategoryPath)) ?>">
                        <div class="form-actions">
                            <button type="button" class="btn btn--outline" data-close-create>Vazgeç</button>
                            <button class="btn btn--primary" type="submit">Program türünü ekle ve devam et</button>
                        </div>
                    </form>
                <?php else: ?>
                    <form method="post" action="/departments/<?= $e($deptId) ?>/classes/create" class="form-grid">
                        <?= $csrfField ?>
                        <?= $formError($classCreatePath) ?>
                        <div class="field">
                            <label class="field__label" for="class-category">Program türü *</label>
                            <select id="class-category" class="input" name="category_id" required>
                                <option value="">Program türü seçin…</option>
                                <?php foreach ($categories as $cat): ?>
                                    <option value="<?= $e((int) $cat['id']) ?>"<?= $old('category_id', '', $classCreatePath) === (string) (int) $cat['id'] ? ' selected' : '' ?>><?= $e($cat['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="field field--span-2">
                            <label class="field__label" for="class-name">Sınıf Adı *</label>
                            <input id="class-name" class="input" type="text" name="name" maxlength="80" required placeholder="Örn. 12/A" value="<?= $e($old('name', '', $classCreatePath)) ?>">
                        </div>
                        <div class="form-actions field--full">
                            <button type="button" class="btn btn--outline" data-close-create>Vazgeç</button>
                            <button type="submit" class="btn btn--primary">Sınıfı Oluştur</button>
                        </div>
                    </form>
                <?php endif; ?>
            </dialog>
        <?php endif; ?>
        <?php if ($classes === []): ?>
            <div class="empty-state">
                <p>Bu alanda henüz sınıf tanımlanmamıştır.</p>
            </div>
        <?php else: ?>
            <div class="table-wrap">
                <table data-mobile-records class="data-table">
                    <thead>
                        <tr>
                            <th>Sınıf</th>
                            <th>Program türü</th>
                            <th class="col-num">Toplam Öğrenci</th>
                            <th class="col-num">İşletmede</th>
                            <th class="col-num">İşletmesiz</th>
                            <th class="col-actions">İşlemler</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($classes as $cls): ?>
                            <?php $cs = $cls['stats'] ?? []; ?>
                            <tr class="<?= $cls['archived_at'] !== null ? 'row-archived' : '' ?>">
                                <td>
                                    <a class="table-link" href="/classes/<?= $e((int) $cls['id']) ?><?= $archiveSuffix ?>"><?= $e($cls['name']) ?></a>
                                    <?php if ($cls['archived_at'] !== null): ?>
                                        <span class="pill pill--neutral">Arşivli</span>
                                    <?php endif; ?>
                                </td>
                                <td><span class="pill pill--info"><?= $e($cls['category_name']) ?></span></td>
                                <td class="col-num"><strong><?= $e((int) ($cs['total_students'] ?? 0)) ?></strong></td>
                                <td class="col-num"><span class="pill pill--success"><?= $e((int) ($cs['placed_students'] ?? 0)) ?></span></td>
                                <td class="col-num"><span class="pill <?= (int) ($cs['unplaced_students'] ?? 0) > 0 ? 'pill--warning' : 'pill--neutral' ?>"><?= $e((int) ($cs['unplaced_students'] ?? 0)) ?></span></td>
                                <td class="col-actions"><div class="row-actions row-actions--class<?= $isAdmin ? ' row-actions--admin' : '' ?>">
                                    <a class="btn btn--nav btn--sm row-action-open" href="/classes/<?= $e((int) $cls['id']) ?><?= $archiveSuffix ?>">Öğrenci Listesi</a>
                                    <?php if ($isAdmin): ?>
                                        <?php if ($cls['archived_at'] === null && $department['archived_at'] === null && $department['school_archived_at'] === null): ?>
                                            <?php
                                            $classEditPath = '/classes/' . $cls['id'] . '/update';
                                            $openEditDialog('edit-class-' . $cls['id'], 'Sınıfı düzenle — ' . $cls['name'], $classEditPath, ['name']);
                                            ?>
                                                <form method="post" action="<?= $e($classEditPath) ?>" class="form-stack">
                                                    <?= $csrfField ?>
                                                    <input type="hidden" name="redirect" value="<?= $e($currentUrl) ?>">
                                                    <label for="class-name-<?= $e($cls['id']) ?>">Sınıf adı</label>
                                                    <input class="input" id="class-name-<?= $e($cls['id']) ?>" name="name" required maxlength="80" value="<?= $e($cls['name']) ?>">
                                                    <div class="form-actions">
                                                        <button type="button" class="btn btn--outline" data-close-create>Vazgeç</button>
                                                        <button type="submit" class="btn btn--primary">Kaydet</button>
                                                    </div>
                                                </form>
                                            </dialog>
                                        <?php endif; ?>
                                        <form method="post" action="/schools/<?= $e($schoolId) ?>/archive-entity" class="inline-form">
                                            <?= $csrfField ?>
                                            <input type="hidden" name="entity" value="class">
                                            <input type="hidden" name="id" value="<?= $e((int) $cls['id']) ?>">
                                            <input type="hidden" name="archived" value="<?= $cls['archived_at'] === null ? '1' : '0' ?>">
                                            <input type="hidden" name="redirect" value="<?= $e($currentUrl) ?>">
                                            <button <?= $confirmAction($cls['name'], 'Kayıt aktif listeden kaldırılacak. Arşiv görünümünden tekrar açabilirsiniz.', $cls['archived_at'] === null) ?> class="btn btn--outline btn--sm"><?= $cls['archived_at'] === null ? 'Arşivle' : 'Geri Al' ?></button>
                                        </form>
                                    <?php endif; ?>
                                </div></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>

<?php elseif ($tab === 'students'): ?>
    <?php if ($filter !== '') {
    $departmentStudents = array_filter($departmentStudents, static fn($r) => !empty($r['active']) && $r['archived_at'] === null && $r['class_archived_at'] === null
        && ($filter === 'total' || ($filter === 'placed') === !empty($r['has_placement'])));
} ?>
<div id="placement-results"><section class="panel" id="department-students">
    <?php if ($filter !== ''): ?>
        <div class="placement-filter" data-placement-active="<?= $e($filter) ?>">
            <strong><?= $e($filterLabels[$filter]) ?> · <?= count($departmentStudents) ?></strong>
            <a data-clear-placement href="<?= $e($placementBase) ?>#placement-results">Filtreyi kaldır</a>
        </div>
    <?php endif; ?>

        <div class="panel__head">
            <h2 class="panel__title">Alan öğrenci listesi (<?= count($departmentStudents) ?>)</h2>
            <?php if ($canEnroll): ?>
                <button type="button" class="btn btn--primary btn--sm no-print"
                        data-open-create="create-dept-student" aria-haspopup="dialog" aria-controls="create-dept-student">+ Öğrenci ve Veli Ekle</button>
            <?php endif; ?>
        </div>
        <?php if (!$departmentStudents): ?>
            <p class="empty-state">Bu görünümde öğrenci yok.</p>
        <?php else: ?>
            <div class="panel-toolbar no-print" data-filter-control hidden>
                <label class="search-box">
                    <i class="icon icon--search" aria-hidden="true"></i>
                    <span class="sr-only">Alan öğrencilerinde ara</span>
                    <input type="search" placeholder="Öğrenci adı, no veya sınıf ara…" data-table-filter="department-students-table">
                </label>
                <p class="filter-status" data-filter-status="department-students-table" role="status"></p>
            </div>
            <div class="table-wrap">
                <table data-mobile-records class="data-table" id="department-students-table">
                    <thead><tr><th>Öğrenci</th><th>No</th><th>Sınıf</th><?php if ($includeArchived): ?><th>Hesap durumu</th><?php endif; ?><?php if ($isAdmin && $department['archived_at'] === null): ?><th class="col-actions no-print">İşlemler</th><?php endif; ?></tr></thead>
                    <tbody>
                        <?php foreach ($departmentStudents as $student): ?>
                            <tr>
                                <td><a class="table-link" href="/students/<?= $e($student['id']) ?><?= $archiveSuffix ?>"><?= $e($student['full_name']) ?></a>
                                    <?php if (!empty($student['active']) && $student['archived_at'] === null && $student['class_archived_at'] === null && empty($student['has_placement'])): ?>
                                        <div class="cell-sub">İşletmesiz</div>
                                    <?php endif; ?>
                                </td>
                                <td><?= $e($student['student_no']) ?></td>
                                <td><a class="table-link" href="/classes/<?= $e($student['class_id']) ?><?= $archiveSuffix ?>"><?= $e($student['class_name']) ?></a>
                                    <?php if ($student['class_archived_at'] !== null): ?><span class="pill pill--neutral">Arşivli sınıf</span><?php endif; ?>
                                </td>
                                <?php if ($includeArchived): ?>
                                    <td><?= $student['archived_at'] !== null ? 'Arşivli' : ($student['active'] ? 'Aktif' : 'Pasif') ?></td>
                                <?php endif; ?>
                            <?php if ($isAdmin && $department['archived_at'] === null): ?>
                                    <td class="col-actions no-print"><?php if (!empty($student['active']) && $student['archived_at'] === null && $student['class_archived_at'] === null && empty($student['has_placement'])): ?><a class="btn btn--assign btn--sm no-print" href="/students/<?= $e($student['id']) ?><?= $archiveSuffix ?>#assign">İşletme Ata</a><?php endif; ?></td>
                                <?php endif; ?>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>

</div>
<?php elseif ($tab === 'teachers'): ?>
    <?php $teacherCreatePath = '/departments/' . $deptId . '/teachers/create'; ?>
    <section class="panel">
        <div class="panel__head">
            <h2 class="panel__title">Koordinatör Öğretmenler</h2>
            <?php if ($isAdmin && $department['archived_at'] === null): ?>
                <button type="button" class="btn btn--primary btn--sm no-print"
                        data-open-create="create-teacher" aria-haspopup="dialog" aria-controls="create-teacher">+ Öğretmen Ekle</button>
            <?php endif; ?>
        </div>
        <?php if ($isAdmin && $department['archived_at'] === null): ?>
            <dialog id="create-teacher" class="create-dialog no-print" aria-labelledby="create-teacher-title"
                    <?= $oldForm === $teacherCreatePath ? ' data-reopen-create' : '' ?>>
                <h2 id="create-teacher-title" tabindex="-1">Öğretmen Ekle</h2>
                <p class="disclosure-help">Koordinatör öğretmen hesabı oluşturunuz; parola boş bırakılırsa otomatik üretilir.</p>
                <form method="post" action="/departments/<?= $e($deptId) ?>/teachers/create" class="form-grid"<?= $oldForm === $teacherCreatePath ? ' data-form-retry' : '' ?>>
                    <?= $csrfField ?>
                    <?= $formError($teacherCreatePath) ?>
                    <h3 class="registration-heading field--full">Öğretmen bilgileri</h3>
                    <div class="field">
                        <label class="field__label" for="teacher-name">Adı soyadı *</label>
                        <input id="teacher-name" class="input" type="text" name="full_name" maxlength="200" required value="<?= $e($old('full_name', '', $teacherCreatePath)) ?>">
                    </div>
                    <div class="field">
                        <label class="field__label" for="teacher-email">E-posta *</label>
                        <input id="teacher-email" class="input" type="email" name="email" maxlength="200" required value="<?= $e($old('email', '', $teacherCreatePath)) ?>">
                    </div>
                    <div class="field">
                        <label class="field__label" for="teacher-phone">Cep Telefonu (5XXXXXXXXX)</label>
                        <input id="teacher-phone" class="input" type="tel" name="phone" maxlength="20" placeholder="5XXXXXXXXX" data-phone-input value="<?= $e($old('phone', '', $teacherCreatePath)) ?>">
                    </div>
                    <h3 class="registration-heading field--full">Hesap bilgileri</h3>
                    <div class="field">
                        <label class="field__label" for="teacher-username">Kullanıcı Adı (İsteğe bağlı)</label>
                        <input id="teacher-username" class="input" type="text" name="username" maxlength="80" placeholder="Boşsa otomatik üretilir" value="<?= $e($old('username', '', $teacherCreatePath)) ?>">
                    </div>
                    <div class="field field--span-2">
                        <label class="field__label" for="teacher-password">Parola (Boşsa Otomatik Üretilir, 0 ile Başlayamaz)</label>
                        <div class="input-group">
                            <input id="teacher-password" class="input mono" type="<?= $isAdmin ? 'text' : 'password' ?>" name="password" maxlength="72" autocomplete="new-password" placeholder="Boş bırakın veya üretin" data-auto-password>
                            <button type="button" class="btn btn--outline btn--sm" data-generate-password="teacher-password">Şifre Üret</button>
                            <button type="button" class="btn btn--outline btn--sm" data-copy-from="teacher-password">Kopyala</button>
                        </div>
                    </div>
                    <div class="field field--checkbox field--full account-mail-opt-in">
                        <label class="checkbox-label">
                            <input type="checkbox" name="send_mail" value="1"<?= $old('send_mail', '', $teacherCreatePath) === '1' ? ' checked' : '' ?>>
                            <span>Kullanıcı adı ve ilk parolayı öğretmene e-postayla gönder<small>Kayıt tamamlanınca formdaki e-posta adresine gönderilir.</small></span>
                        </label>
                    </div>
                    <div class="form-actions field--full">
                        <button type="button" class="btn btn--outline" data-close-create>Vazgeç</button>
                        <button type="submit" class="btn btn--primary">Öğretmeni Kaydet</button>
                    </div>
                </form>
            </dialog>
        <?php endif; ?>
        <?php if ($teachers === []): ?>
            <div class="empty-state">
                <p>Bu alanda kayıtlı koordinatör öğretmen bulunmamaktadır.</p>
            </div>
        <?php else: ?>
            <div class="table-wrap">
                <table data-mobile-records class="data-table">
                    <thead>
                        <tr>
                            <th>Adı soyadı</th>
                            <th>Kullanıcı Adı / E-posta</th>
                            <th>Telefon</th>
                            <th>Durum</th>
                            <?php if ($isAdmin): ?><th class="col-actions">İşlem</th><?php endif; ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($teachers as $t): ?>
                            <?php $isLocked = $t['locked_until'] !== null && (int) $t['locked_until'] > $now; ?>
                            <tr class="<?= $t['archived_at'] !== null ? 'row-archived' : '' ?>">
                                <td><strong><?= $e($t['full_name']) ?></strong></td>
                                <td>
                                    <span class="mono"><?= $e($t['username']) ?></span>
                                    <div class="cell-sub"><?= $e($t['email']) ?></div>
                                </td>
                                <td class="mono"><?= $e($phoneFmt($t['phone'])) ?></td>
                                <td>
                                    <?php if ($t['archived_at'] !== null): ?>
                                        <span class="pill pill--neutral">Arşivli</span>
                                    <?php elseif (empty($t['active'])): ?>
                                        <span class="pill pill--warning">Pasif</span>
                                    <?php else: ?>
                                        <span class="pill pill--success">Aktif</span>
                                    <?php endif; ?>
                                    <?php if ($isLocked): ?>
                                        <span class="pill pill--danger">Kilitli</span>
                                    <?php endif; ?>
                                </td>
                                <?php if ($isAdmin): ?>
                                    <td class="col-actions"><div class="row-actions">
                                        <?php
                                        $teacherEditPath = '/teachers/' . $t['id'] . '/update';
                                        $openEditDialog('edit-teacher-' . $t['id'], 'Öğretmeni düzenle — ' . $t['full_name'], $teacherEditPath, ['full_name', 'email', 'phone']);
                                        ?>
                                            <form method="post" action="<?= $e($teacherEditPath) ?>" class="form-stack">
                                                <?= $csrfField ?>
                                                <input type="hidden" name="return_to" value="<?= $e($currentUrl) ?>">
                                                <label>Adı soyadı<input class="input" name="full_name" value="<?= $e($t['full_name']) ?>" maxlength="200" required></label>
                                                <label>E-posta<input class="input" type="email" name="email" value="<?= $e($t['email']) ?>" maxlength="200" required></label>
                                                <label>Telefon<input class="input" type="tel" name="phone" value="<?= $e($t['phone']) ?>" maxlength="20"></label>
                                                <div class="form-actions">
                                                    <button type="button" class="btn btn--outline" data-close-create>Vazgeç</button>
                                                    <button type="submit" class="btn btn--primary">Kaydet</button>
                                                </div>
                                            </form>
                                            <section class="teacher-account">
                                                <h3>Öğretmen hesabı</h3><p class="field__hint">Bu işlemler giriş erişimini etkiler. İletişim bilgilerini değiştirmek için yukarıdaki Kaydet düğmesini kullanın.</p>
                                                <div class="control-bar">
                                                    <?php if ($t['user_role'] === 'teacher' && !empty($t['active']) && $t['archived_at'] === null
                                                        && $department['archived_at'] === null && $department['school_archived_at'] === null
                                                        && GmailSmtp::acceptsRecipient($t['email'])): ?>
                                                        <form method="post" action="/departments/<?= $e($deptId) ?>/teachers/<?= $e((int) $t['id']) ?>/enrollment-mail" class="inline-form">
                                                            <?= $csrfField ?>
                                                            <button type="submit" class="btn btn--outline btn--xs">Bilgi e-postasını tekrar gönder</button>
                                                        </form>
                                                    <?php endif; ?>
                                                    <form method="post" action="/admin/users/<?= $e((int) $t['user_id']) ?>/reset" class="inline-form">
                                                        <?= $csrfField ?>
                                                        <input type="hidden" name="redirect" value="<?= $e($currentUrl) ?>">
                                                        <button <?= $confirmAction($t['full_name'], 'Bu hesap için parola yenileme istenecek. Kurtarma kanalı doğrulanana kadar mevcut parola geçerli kalır.') ?> class="btn btn--outline btn--xs">Parola Sıfırla</button>
                                                    </form>
                                                    <?php if ($isLocked): ?>
                                                        <form method="post" action="/admin/users/<?= $e((int) $t['user_id']) ?>/unlock" class="inline-form">
                                                            <?= $csrfField ?>
                                                            <input type="hidden" name="redirect" value="<?= $e($currentUrl) ?>">
                                                            <button type="submit" class="btn btn--outline btn--xs">Kilit Aç</button>
                                                        </form>
                                                    <?php endif; ?>
                                                    <form method="post" action="/admin/users/<?= $e((int) $t['user_id']) ?>/state" class="inline-form">
                                                        <?= $csrfField ?>
                                                        <input type="hidden" name="redirect" value="<?= $e($currentUrl) ?>">
                                                        <input type="hidden" name="state" value="<?= !empty($t['active']) && $t['archived_at'] === null ? 'inactive' : 'active' ?>">
                                                        <button <?= $confirmAction($t['full_name'], 'Öğretmen hesabına giriş kapanacak. Geçmiş atamalar korunacak.', !empty($t['active']) && $t['archived_at'] === null) ?> class="btn btn--outline btn--xs"><?= !empty($t['active']) && $t['archived_at'] === null ? 'Pasifleştir' : 'Aktifleştir' ?></button>
                                                    </form>
                                                </div>
                                            </section>
                                        </dialog>
                                    </div></td>
                                <?php endif; ?>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>

<?php elseif ($tab === 'workplaces'): ?>
    <?php
    $wpCreatePath = '/departments/' . $deptId . '/workplaces/create';
    $offCreatePath = '/departments/' . $deptId . '/officials/create';
    ?>
    <section class="panel">
        <div class="panel__head">
            <h2 class="panel__title">İşletmeler ve Yetkililer</h2>
            <?php if ($isAdmin && $department['archived_at'] === null): ?>
                <div class="create-actions">
                    <button type="button" class="btn btn--outline btn--sm no-print"
                            data-open-create="create-official" aria-haspopup="dialog" aria-controls="create-official">+ İşletme Yetkilisi ekle ve bağla</button>
                    <button type="button" class="btn btn--primary btn--sm no-print"
                            data-open-create="create-workplace" aria-haspopup="dialog" aria-controls="create-workplace">+ İşletme Ekle</button>
                </div>
            <?php endif; ?>
        </div>
        <?php if ($isAdmin && $department['archived_at'] === null): ?>
            <dialog id="create-workplace" class="create-dialog no-print" aria-labelledby="create-workplace-title"
                    <?= $oldForm === $wpCreatePath ? ' data-reopen-create' : '' ?>>
                <h2 id="create-workplace-title" tabindex="-1">İşletme Ekle</h2>
                <p class="disclosure-help">Yeni staj işletmesi ve kontenjan bilgisi tanımlayınız.</p>
                <form method="post" action="/departments/<?= $e($deptId) ?>/workplaces/create" class="form-grid"<?= $oldForm === $wpCreatePath ? ' data-form-retry' : '' ?>>
                    <?= $csrfField ?>
                    <?= $formError($wpCreatePath) ?>
                    <h3 class="registration-heading field--full">İşletme bilgileri</h3>
                    <div class="field field--span-2">
                        <label class="field__label" for="wp-name">İşletme Adı *</label>
                        <input id="wp-name" class="input" type="text" name="name" maxlength="200" required value="<?= $e($old('name', '', $wpCreatePath)) ?>">
                    </div>
                    <div class="field">
                        <label class="field__label" for="wp-sector">Sektör</label>
                        <input id="wp-sector" class="input" type="text" name="sector" maxlength="120" value="<?= $e($old('sector', '', $wpCreatePath)) ?>">
                    </div>
                    <div class="field">
                        <label class="field__label" for="wp-quota">Kontenjan</label>
                        <input id="wp-quota" class="input" type="number" name="quota" min="0" data-default-value="2" value="<?= $e($old('quota', '2', $wpCreatePath)) ?>">
                    </div>
                    <h3 class="registration-heading field--full">İletişim bilgileri</h3>
                    <div class="field">
                        <label class="field__label" for="wp-phone">İşletme Telefonu</label>
                        <input id="wp-phone" class="input" type="text" name="phone" maxlength="40" value="<?= $e($old('phone', '', $wpCreatePath)) ?>">
                    </div>
                    <div class="field field--span-2">
                        <label class="field__label" for="wp-address">Adres</label>
                        <input id="wp-address" class="input" type="text" name="address" maxlength="400" value="<?= $e($old('address', '', $wpCreatePath)) ?>">
                    </div>
                    <div class="form-actions field--full">
                        <button type="button" class="btn btn--outline" data-close-create>Vazgeç</button>
                        <button type="submit" class="btn btn--primary">İşletmeyi Kaydet</button>
                    </div>
                </form>
            </dialog>
            <dialog id="create-official" class="create-dialog no-print" aria-labelledby="create-official-title"
                    <?= $oldForm === $offCreatePath ? ' data-reopen-create' : '' ?>>
                <h2 id="create-official-title" tabindex="-1">İşletme Yetkilisi ekle ve bağla</h2>
                <p class="disclosure-help">Seçili işletme için yetkili kullanıcı hesabı oluşturur ve otomatik bağlar.</p>
                <?php if ($workplaces === []): ?>
                    <p class="muted-text">Önce en az bir işletme ekleyiniz.</p>
                    <button type="button" class="btn btn--outline" data-close-create>Kapat</button>
                <?php else: ?>
                    <form method="post" action="/departments/<?= $e($deptId) ?>/officials/create" class="form-grid"<?= $oldForm === $offCreatePath ? ' data-form-retry' : '' ?>>
                        <?= $csrfField ?>
                        <?= $formError($offCreatePath) ?>
                        <div class="field field--span-2">
                            <label class="field__label" for="off-wp">İşletme *</label>
                            <select id="off-wp" class="input" name="workplace_id" required>
                                <option value="">İşletme seçiniz…</option>
                                <?php foreach ($workplaces as $w): ?>
                                    <?php if ($w['archived_at'] === null): ?>
                                        <option value="<?= $e((int) $w['id']) ?>" <?= $old('workplace_id', '', $offCreatePath) === (string) (int) $w['id'] ? 'selected' : '' ?>><?= $e($w['name']) ?></option>
                                    <?php endif; ?>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="field">
                            <label class="field__label" for="off-name">Yetkilinin adı soyadı *</label>
                            <input id="off-name" class="input" type="text" name="full_name" maxlength="200" required value="<?= $e($old('full_name', '', $offCreatePath)) ?>">
                        </div>
                        <div class="field">
                            <label class="field__label" for="off-email">E-posta *</label>
                            <input id="off-email" class="input" type="email" name="email" maxlength="200" required value="<?= $e($old('email', '', $offCreatePath)) ?>">
                        </div>
                        <div class="field">
                            <label class="field__label" for="off-phone">Cep Telefonu (5XXXXXXXXX)</label>
                            <input id="off-phone" class="input" type="tel" name="phone" maxlength="20" placeholder="5XXXXXXXXX" data-phone-input value="<?= $e($old('phone', '', $offCreatePath)) ?>">
                        </div>
                        <div class="field">
                            <label class="field__label" for="off-user">Kullanıcı Adı (İsteğe bağlı)</label>
                            <input id="off-user" class="input" type="text" name="username" maxlength="80" placeholder="Boşsa otomatik" value="<?= $e($old('username', '', $offCreatePath)) ?>">
                        </div>
                        <div class="field field--span-2">
                            <label class="field__label" for="off-pass">Parola (Boşsa Otomatik Üretilir)</label>
                            <div class="input-group">
                                <input id="off-pass" class="input mono" type="<?= $isAdmin ? 'text' : 'password' ?>" name="password" maxlength="72" autocomplete="new-password" data-auto-password>
                                <button type="button" class="btn btn--outline btn--sm" data-generate-password="off-pass">Şifre Üret</button>
                                <button type="button" class="btn btn--outline btn--sm" data-copy-from="off-pass">Kopyala</button>
                            </div>
                        </div>
                        <div class="field field--checkbox field--full">
                            <label class="checkbox-label">
                                <input type="checkbox" name="send_mail" value="1"<?= $old('send_mail', '', $offCreatePath) === '1' ? ' checked' : '' ?>>
                                <span>Kayıt sonrası yetkiliye hesap bilgilerini e-postayla gönder</span>
                            </label>
                        </div>
                        <div class="form-actions field--full">
                            <button type="button" class="btn btn--outline" data-close-create>Vazgeç</button>
                            <button type="submit" class="btn btn--primary">Yetkiliyi Oluştur ve Bağla</button>
                        </div>
                    </form>
                <?php endif; ?>
            </dialog>
        <?php endif; ?>
        <?php if ($workplaces === []): ?>
            <div class="empty-state">
                <p>Bu alanda kayıtlı işletme bulunmamaktadır.</p>
            </div>
        <?php else: ?>
            <div class="table-wrap">
                <table data-mobile-records class="data-table">
                    <thead>
                        <tr>
                            <th>İşletme</th>
                            <th>Sektör / İletişim</th>
                            <th class="col-num">Aktif Stajyer / Kontenjan</th>
                            <th>İşletmenin yetkilileri</th>
                            <?php if ($isAdmin): ?><th class="col-actions">İşlem</th><?php endif; ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($workplaces as $wp): ?>
                            <?php
                            $activeCount = (int) ($wp['active_intern_count'] ?? 0);
                            $quota = (int) ($wp['quota'] ?? 0);
                            ?>
                            <tr class="<?= $wp['archived_at'] !== null ? 'row-archived' : '' ?>">
                                <td>
                                    <strong><?= $e($wp['name']) ?></strong>
                                    <?php if ($wp['archived_at'] !== null): ?>
                                        <span class="pill pill--neutral">Arşivli</span>
                                    <?php endif; ?>
                                    <?php if (($wp['address'] ?? '') !== ''): ?>
                                        <div class="cell-sub"><?= $e($wp['address']) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?= $e($wp['sector'] ?: '—') ?>
                                    <?php if (($wp['phone'] ?? '') !== ''): ?>
                                        <div class="cell-sub mono"><?= $e($wp['phone']) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td class="col-num">
                                    <span class="pill <?= ($quota > 0 && $activeCount >= $quota) ? 'pill--warning' : 'pill--info' ?>">
                                        <?= $e($activeCount) ?> / <?= $e($quota > 0 ? $quota : '∞') ?>
                                    </span>
                                </td>
                                <td>
                                    <?php if ($isAdmin && $department['archived_at'] === null && $wp['archived_at'] === null): ?>
                                        <button type="button" hidden data-link-official="<?= (int) $wp['id'] ?>" class="btn btn--outline btn--sm no-print" aria-haspopup="dialog" aria-controls="create-official" aria-label="<?= $e($wp['name']) ?> için yetkili ekle">+ Yetkili ekle</button>
                                    <?php endif; ?>
                                    <?php if (empty($wp['officials'])): ?>
                                        <span class="muted-text">Yetkili tanımlı değil</span>
                                    <?php else: ?>
                                        <ul class="compact-list">
                                            <?php foreach ($wp['officials'] as $off): ?>
                                                <li>
                                                    <strong><?= $e($off['full_name']) ?></strong>
                                                    <span class="mono cell-sub">(<?= $e($off['username']) ?>)</span>
                                                    <?php if ($isAdmin): ?>
                                                        <?php if (!empty($off['active']) && $off['archived_at'] === null && GmailSmtp::acceptsRecipient($off['email'] ?? '')): ?>
                                                            <form method="post" action="/admin/users/<?= $e((int) $off['user_id']) ?>/send-mail" class="inline-form">
                                                                <?= $csrfField ?>
                                                                <input type="hidden" name="mode" value="info">
                                                                <input type="hidden" name="redirect" value="<?= $e($currentUrl) ?>">
                                                                <button type="submit" class="btn btn--link btn--xs">Bilgi Maili</button>
                                                            </form>
                                                        <?php endif; ?>
                                                        <form method="post" action="/admin/users/<?= $e((int) $off['user_id']) ?>/reset" class="inline-form">
                                                            <?= $csrfField ?>
                                                            <input type="hidden" name="redirect" value="<?= $e($currentUrl) ?>">
                                                            <button <?= $confirmAction($off['full_name'], 'Bu hesap için parola yenileme istenecek. Kurtarma kanalı doğrulanana kadar mevcut parola geçerli kalır.') ?> class="btn btn--link btn--xs">Parola Sıfırla</button>
                                                        </form>
                                                    <?php endif; ?>
                                                </li>
                                            <?php endforeach; ?>
                                        </ul>
                                    <?php endif; ?>
                                </td>
                                <?php if ($isAdmin): ?>
                                    <td class="col-actions"><div class="row-actions row-actions--pair">
                                        <?php
                                        $editPath = "/departments/{$deptId}/workplaces/{$wp['id']}/update";
                                        $openEditDialog('edit-workplace-' . $wp['id'], 'İşletmeyi düzenle — ' . $wp['name'], $editPath, ['name', 'sector', 'quota', 'phone', 'address']);
                                        ?>
                                            <form method="post" action="<?= $e($editPath) ?>" class="form-stack">
                                                <?= $csrfField ?>
                                                <input type="hidden" name="department_id" value="<?= $wp['department_id'] !== null ? (int) $wp['department_id'] : '' ?>">
                                                <div class="field">
                                                    <label class="field__label" for="wp-ed-name-<?= $e((int) $wp['id']) ?>">İşletme Adı *</label>
                                                    <input id="wp-ed-name-<?= $e((int) $wp['id']) ?>" class="input" type="text" name="name" maxlength="200" required value="<?= $e($wp['name']) ?>">
                                                </div>
                                                <div class="field">
                                                    <label class="field__label" for="wp-ed-sector-<?= $e((int) $wp['id']) ?>">Sektör</label>
                                                    <input id="wp-ed-sector-<?= $e((int) $wp['id']) ?>" class="input" type="text" name="sector" maxlength="120" value="<?= $e($wp['sector']) ?>">
                                                </div>
                                                <div class="field">
                                                    <label class="field__label" for="wp-ed-quota-<?= $e((int) $wp['id']) ?>">Kontenjan</label>
                                                    <input id="wp-ed-quota-<?= $e((int) $wp['id']) ?>" class="input" type="number" name="quota" min="0" value="<?= $e($quota) ?>">
                                                </div>
                                                <div class="field">
                                                    <label class="field__label" for="wp-ed-phone-<?= $e((int) $wp['id']) ?>">Telefon</label>
                                                    <input id="wp-ed-phone-<?= $e((int) $wp['id']) ?>" class="input mono" type="text" name="phone" maxlength="40" value="<?= $e($wp['phone']) ?>">
                                                </div>
                                                <div class="field">
                                                    <label class="field__label" for="wp-ed-address-<?= $e((int) $wp['id']) ?>">Adres</label>
                                                    <input id="wp-ed-address-<?= $e((int) $wp['id']) ?>" class="input" type="text" name="address" maxlength="400" value="<?= $e($wp['address']) ?>">
                                                </div>
                                                <div class="form-actions">
                                                    <button type="button" class="btn btn--outline" data-close-create>Vazgeç</button>
                                                    <button type="submit" class="btn btn--primary">Kaydet</button>
                                                </div>
                                            </form>
                                        </dialog>
                                        <form method="post" action="/schools/<?= $e($schoolId) ?>/archive-entity" class="inline-form">
                                            <?= $csrfField ?>
                                            <input type="hidden" name="entity" value="workplace">
                                            <input type="hidden" name="id" value="<?= $e((int) $wp['id']) ?>">
                                            <input type="hidden" name="archived" value="<?= $wp['archived_at'] === null ? '1' : '0' ?>">
                                            <input type="hidden" name="redirect" value="<?= $e($currentUrl) ?>">
                                            <button <?= $confirmAction($wp['name'], 'Kayıt aktif listeden kaldırılacak. Arşiv görünümünden tekrar açabilirsiniz.', $wp['archived_at'] === null) ?> class="btn btn--outline btn--sm"><?= $wp['archived_at'] === null ? 'Arşivle' : 'Geri Al' ?></button>
                                        </form>
                                    </div></td>
                                <?php endif; ?>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>

<?php elseif ($tab === 'guardians'): ?>
    <section class="panel">
        <div class="panel__head">
            <div>
                <h2 class="panel__title">Kayıtlı veliler</h2>
                <p class="panel__meta">Veliler sisteme yalnızca başında 0 olmadan 10 haneli telefon numarası (5XXXXXXXXX) ile giriş yapar.</p>
            </div>
        </div>
        <?php if ($guardians === []): ?>
            <div class="empty-state">
                <p>Bu alanda kayıtlı öğrenci velisi bulunmamaktadır.</p>
            </div>
        <?php else: ?>
            <div class="panel-toolbar no-print" data-filter-control hidden>
                <label class="search-box"><span class="sr-only">Veli, telefon veya öğrenci ara</span><input type="search" data-table-filter="guardian-directory" placeholder="Veli, telefon veya öğrenci ara"></label>
                <span data-filter-status="guardian-directory" role="status"></span>
            </div>
            <div class="table-wrap">
                <table id="guardian-directory"  data-mobile-records class="data-table">
                    <thead>
                        <tr>
                            <th>Velinin adı soyadı</th>
                            <th>Giriş Telefonu (5XXXXXXXXX)</th>
                            <th>Bağlı Öğrenciler</th>
                            <th>Hesap Durumu</th>
                            <?php if ($isAdmin): ?><th class="col-actions">İşlemler</th><?php endif; ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($guardians as $g): ?>
                            <?php $isLocked = $g['locked_until'] !== null && (int) $g['locked_until'] > $now; ?>
                            <tr class="<?= $g['archived_at'] !== null ? 'row-archived' : '' ?>">
                                <td><?php if ($isAdmin): ?>
                                    <a class="table-link" href="/guardians/<?= (int) $g['id'] ?>"><?= $e($g['full_name']) ?></a>
                                <?php else: ?><strong><?= $e($g['full_name']) ?></strong><?php endif; ?></td>
                                <td>
                                    <code class="mono"><?= $e($g['phone']) ?></code>
                                    <div class="cell-sub"><?= $e($phoneFmt($g['phone'])) ?></div>
                                </td>
                                <td>
                                    <div class="chip-group">
                                        <?php foreach ($g['children'] as $child): ?>
                                            <a class="chip-link" href="/students/<?= $e((int) $child['student_id']) ?><?= $e($archiveSuffix) ?>">
                                                <?= $e($child['full_name']) ?> (<?= $e($child['class_name']) ?>)
                                            </a>
                                        <?php endforeach; ?>
                                    </div>
                                </td>
                                <td>
                                    <?php if ($g['archived_at'] !== null): ?>
                                        <span class="pill pill--neutral">Arşivli</span>
                                    <?php elseif (empty($g['active'])): ?>
                                        <span class="pill pill--warning">Pasif</span>
                                    <?php else: ?>
                                        <span class="pill pill--success">Aktif</span>
                                    <?php endif; ?>
                                    <?php if ($isLocked): ?>
                                        <span class="pill pill--danger">Kilitli</span>
                                    <?php endif; ?>
                                </td>
                                <?php if ($isAdmin): ?>
                                    <td class="col-actions"><div class="row-actions">
                                        <a class="btn btn--edit btn--xs no-print" href="/guardians/<?= (int) $g['id'] ?>#guardian-edit" aria-label="<?= $e($g['full_name'] . ' — Düzenle') ?>">Düzenle</a>
                                        <form method="post" action="/admin/users/<?= $e((int) $g['user_id']) ?>/reset" class="inline-form">
                                            <?= $csrfField ?>
                                            <input type="hidden" name="redirect" value="<?= $e($currentUrl) ?>">
                                            <button <?= $confirmAction($g['full_name'], 'Bu hesap için parola yenileme istenecek. Kurtarma kanalı doğrulanana kadar mevcut parola geçerli kalır.') ?> class="btn btn--outline btn--xs">Parola Sıfırla</button>
                                        </form>
                                        <?php if ($isLocked): ?>
                                            <form method="post" action="/admin/users/<?= $e((int) $g['user_id']) ?>/unlock" class="inline-form">
                                                <?= $csrfField ?>
                                                <input type="hidden" name="redirect" value="<?= $e($currentUrl) ?>">
                                                <button type="submit" class="btn btn--outline btn--xs">Kilit Aç</button>
                                            </form>
                                        <?php endif; ?>
                                    </div></td>
                                <?php endif; ?>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>
<?php endif; ?>

<?php if ($canEnroll && in_array($tab, ['classes', 'students'], true)): ?>
<dialog id="create-dept-student" class="create-dialog no-print" aria-labelledby="create-dept-student-title"
        <?= $oldForm === $deptStudentPath ? ' data-reopen-create' : '' ?>>
    <h2 id="create-dept-student-title" tabindex="-1">Öğrenci ve Veli Ekle</h2>
    <p class="disclosure-help">Sınıfın içine girmeden bu alana öğrenci ve veli kaydı açınız.</p>
    <form method="post" action="<?= $e($deptStudentPath) ?>" class="form-stack" data-student-guardian-form data-school-id="<?= $e($schoolId) ?>"<?= $oldForm === $deptStudentPath ? ' data-form-retry' : '' ?>>
        <?= $csrfField ?>
        <?= $formError($deptStudentPath) ?>
        <div class="form-grid">
            <h3 class="registration-heading field--full">Öğrenci bilgileri</h3>
            <div class="field field--span-2">
                <label class="field__label" for="dept-st-class">Sınıf *</label>
                <select id="dept-st-class" class="input" name="class_id" required>
                    <option value="">Sınıf seçiniz…</option>
                    <?php foreach ($activeClasses as $ac): ?>
                        <option value="<?= $e((int) $ac['id']) ?>" <?= $old('class_id', '', $deptStudentPath) === (string) (int) $ac['id'] ? 'selected' : '' ?>>
                            <?= $e($ac['name']) ?> (<?= $e($ac['category_name']) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="field">
                <label class="field__label" for="dept-st-name">Öğrenci Adı Soyadı *</label>
                <input id="dept-st-name" class="input" type="text" name="full_name" maxlength="200" required value="<?= $e($old('full_name', '', $deptStudentPath)) ?>">
            </div>
            <div class="field">
                <label class="field__label" for="dept-st-no">Öğrenci No *</label>
                <input id="dept-st-no" class="input" type="text" name="student_no" maxlength="50" required value="<?= $e($old('student_no', '', $deptStudentPath)) ?>">
            </div>
            <div class="field">
                <label class="field__label" for="dept-st-email">Öğrenci E-posta *</label>
                <input id="dept-st-email" class="input" type="email" name="email" maxlength="200" required value="<?= $e($old('email', '', $deptStudentPath)) ?>">
            </div>
            <div class="field">
                <label class="field__label" for="dept-st-phone">Öğrenci Cep Telefonu</label>
                <input id="dept-st-phone" class="input mono" type="tel" name="phone" maxlength="20" placeholder="5XXXXXXXXX" data-phone-input value="<?= $e($old('phone', '', $deptStudentPath)) ?>">
            </div>
            <div class="field field--span-2">
                <label class="field__label" for="dept-st-pass">Öğrenci Şifresi</label>
                <div class="input-group">
                    <input id="dept-st-pass" class="input mono" type="<?= $isAdmin ? 'text' : 'password' ?>" name="password" maxlength="72" autocomplete="new-password" placeholder="Boş bırakın veya üretin" data-auto-password>
                    <button type="button" class="btn btn--outline btn--sm" data-generate-password="dept-st-pass">Şifre Üret</button>
                </div>
            </div>
            <h3 class="registration-heading field--full">Veli bilgileri</h3>
            <div class="field">
                <label class="field__label" for="dept-st-gphone">Veli Cep Telefonu *</label>
                <input id="dept-st-gphone" class="input mono" type="tel" name="guardian_phone" maxlength="20" placeholder="5XXXXXXXXX" required data-phone-input data-guardian-lookup value="<?= $e($old('guardian_phone', '', $deptStudentPath)) ?>">
            </div>
            <div class="field">
                <label class="field__label" for="dept-st-gname">Veli Adı Soyadı *</label>
                <input id="dept-st-gname" class="input" type="text" name="guardian_full_name" maxlength="200" required data-guardian-name value="<?= $e($old('guardian_full_name', '', $deptStudentPath)) ?>">
            </div>
            <div class="guardian-lookup-banner is-hidden field--full" data-guardian-banner role="status" aria-live="polite"></div>
            <div class="field field--checkbox field--full account-mail-opt-in">
                <label class="checkbox-label">
                    <input type="checkbox" name="send_mail" value="1"<?= $old('send_mail', '', $deptStudentPath) === '1' ? ' checked' : '' ?>>
                    <span>Kullanıcı adı ve ilk parolayı öğrenciye e-postayla gönder<small>Kayıt tamamlanınca formdaki e-posta adresine gönderilir.</small></span>
                </label>
            </div>
        </div>
        <div class="form-actions">
            <button type="button" class="btn btn--outline" data-close-create>Vazgeç</button>
            <button type="submit" class="btn btn--primary">Öğrenci ve Veliyi Kaydet</button>
        </div>
    </form>
</dialog>
<?php endif; ?>
