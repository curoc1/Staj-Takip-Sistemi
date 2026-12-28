<?php
declare(strict_types=1);
/**
 * @var array $actor
 * @var array $class
 * @var array $roster
 * @var array $departments
 * @var array $schoolClasses
 * @var callable $e
 * @var callable $phoneFmt
 * @var callable $statusMeta
 * @var string $csrfField
 */
$isAdmin = ($actor['role'] ?? '') === 'admin';
$classId = (int) $class['id'];
$deptId = (int) $class['department_id'];
$stats = $class['stats'] ?? [];
$currentUrl = '/classes/' . $classId . $archiveSuffix;
?>

<div class="page-head">
    <div>
        <p class="entity-label">Sınıf listesi</p>
        <?php
        $guide = ['Öğrenci listesinde nasıl ilerlerim?', $isAdmin
            ? 'Öğrencinin adına basarak kartını açın. Staj yeri olmayan bir öğrenci için İşletme Ata’yı kullanın. Yeni öğrenci kaydı için Öğrenci ve veli ekle’ye basın.'
            : 'Öğrencinin adına basarak profilini ve kayıtlı staj bilgilerini açın. Sınıfın genel durumunu Sınıf Raporu’nda görün.'];
        ?>
        <div class="heading-with-guide">
            <h1 class="page-head__title">
                <?= $e($class['name']) ?>
                <?php if (!preg_match('/(?:^|\s)'.preg_quote($class['category_name'],'/').'$/iu',trim($class['name']))): ?>
                <span class="pill pill--info"><?= $e($class['category_name']) ?></span>
                <?php endif; ?>
                <?php if ($class['archived_at'] !== null): ?>
                    <span class="pill pill--neutral">Arşivli</span>
                <?php endif; ?>
            </h1>
            <?php require __DIR__ . '/page_guide.php'; ?>
        </div>
        <p class="page-head__sub"><?php if ($includeArchived ?? false): ?><span class="pill pill--warning">Arşiv dahil</span> <?php endif; ?><?= $e($class['school_name']) ?> · <?= $e($class['department_name']) ?> · Sınıf öğrenci ve staj yerleştirme listesi</p>
    </div>
    <div class="page-head__actions no-print">
        <a class="btn btn--outline btn--sm" href="/classes/<?= $e($classId) ?><?= $includeArchived ? '' : '?archived=1' ?>"><?= $includeArchived ? 'Aktif listeye dön' : 'Arşivlenenleri göster' ?></a>
        <a class="btn btn--outline btn--sm" href="/reports?class_id=<?= $e($classId) ?>">Sınıf Raporu</a>
        <button type="button" class="btn btn--outline btn--sm" data-print-page>Yazdır</button>
    </div>
</div>

<?php $placementBase = '/classes/' . $classId . $archiveSuffix; require __DIR__ . '/placement_stats.php'; ?>

<?php
$studentCreatePath = '/classes/' . $classId . '/students/create';
$oldClassVal = $old('class_id', (string) $classId, $studentCreatePath);
$selectedDepartment = $deptId;
foreach ($schoolClasses as $schoolClass) {
    if ((string) $schoolClass['id'] === $oldClassVal) {
        $selectedDepartment = (int) $schoolClass['department_id'];
        break;
    }
}

?>
<?php if ($filter !== '') {
    $roster = array_filter($roster, static fn($r) => !empty($r['active']) && $r['archived_at'] === null
        && ($filter === 'total' || ($filter === 'placed') === !empty($r['active_internship_id'])));
} ?>
<section class="panel" id="placement-results">
    <?php if ($filter !== ''): ?>
        <div class="placement-filter" data-placement-active="<?= $e($filter) ?>">
            <strong><?= $e($filterLabels[$filter]) ?> · <?= count($roster) ?></strong>
            <a data-clear-placement href="<?= $e($placementBase) ?>#placement-results">Filtreyi kaldır</a>
        </div>
    <?php endif; ?>

    <div class="panel__head panel__head--toolbar">
        <div class="heading-with-guide">
            <h2 class="panel__title">Öğrenci listesi <span class="count"><?= $e(count($roster)) ?></span></h2>
            <?php
            $guide = ['Öğrenci durumları', 'İşletmesiz, bu öğrencinin aktif bir staj yerinin olmadığını gösterir. Arşivli bir öğrenci eski kayıtlarda görünmeye devam eder.', 'class-roster-status-guide'];
            require __DIR__ . '/page_guide.php';
            ?>
        </div>
        <?php if ($canEnroll): ?>
            <div class="panel__head-actions">
                <button type="button" class="btn btn--primary btn--sm no-print"
                        data-open-create="create-class-student" aria-haspopup="dialog" aria-controls="create-class-student">+ Öğrenci ve veli ekle</button>
            </div>
        <?php endif; ?>
    </div>
    <?php if ($roster !== []): ?>
        <div class="panel-toolbar no-print" data-filter-control hidden>
            <label class="search-box" for="roster-search">
                <i class="icon icon--search" aria-hidden="true"></i>
                <span class="sr-only">Öğrenci, numara, işletme veya durum ara</span>
                <input
                    id="roster-search"
                    type="search"
                    placeholder="Ad, no, işletme veya durum ara…"
                    data-table-filter="class-roster-table"
                >
            </label>
            <p class="filter-status" data-filter-status="class-roster-table" role="status"></p>
        </div>
    <?php endif; ?>
    <?php if ($canEnroll): ?>
        <dialog id="create-class-student" class="create-dialog no-print" aria-labelledby="create-class-student-title"
                <?= $oldForm === $studentCreatePath ? ' data-reopen-create' : '' ?>>
            <h2 id="create-class-student-title" tabindex="-1">Öğrenci ve veli ekle</h2>
            <p class="disclosure-help">Kayıtlı bir veli, telefon numarasıyla öğrenciye bağlanır.</p>
            <form method="post" action="/classes/<?= $e($classId) ?>/students/create" class="form-stack" data-student-guardian-form<?= $oldForm === $studentCreatePath ? ' data-form-retry' : '' ?> data-school-id="<?= $e($class['school_id']) ?>">
                <?= $csrfField ?>
                <?= $formError($studentCreatePath) ?>

                <fieldset class="fieldset">
                    <legend class="fieldset__legend">Öğrenci bilgileri</legend>
                    <div class="form-grid">
                        <div class="field">
                            <label class="field__label" for="sg-dept">Alan / Bölüm</label>
                            <select id="sg-dept" class="input" data-dept-filter="sg-class" data-default-value="<?= $e($deptId) ?>">
                                <?php foreach ($departments as $d): ?>
                                    <option value="<?= $e((int) $d['id']) ?>" <?= (int) $d['id'] === $selectedDepartment ? 'selected' : '' ?>>
                                        <?= $e($d['name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="field">
                            <label class="field__label" for="sg-class">Sınıf *</label>
                            <select id="sg-class" class="input" name="class_id" data-default-value="<?= $e($classId) ?>" required>
                                <?php foreach ($schoolClasses as $sc): ?>
                                    <option
                                        value="<?= $e((int) $sc['id']) ?>"
                                        data-dept-id="<?= $e((int) $sc['department_id']) ?>"
                                        <?= (string) (int) $sc['id'] === $oldClassVal ? 'selected' : '' ?>
                                    >
                                        <?= $e($sc['name']) ?> (<?= $e($sc['category_name']) ?>) — <?= $e($sc['department_name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="field">
                            <label class="field__label" for="sg-fullname">Öğrencinin adı soyadı *</label>
                            <input id="sg-fullname" class="input" type="text" name="full_name" maxlength="200" required value="<?= $e($old('full_name', '', $studentCreatePath)) ?>">
                        </div>

                        <div class="field">
                            <label class="field__label" for="sg-no">Öğrenci numarası *</label>
                            <input id="sg-no" class="input" type="text" name="student_no" maxlength="50" required value="<?= $e($old('student_no', '', $studentCreatePath)) ?>">
                        </div>

                        <div class="field">
                            <label class="field__label" for="sg-email">Öğrencinin e-posta adresi *</label>
                            <input id="sg-email" class="input" type="email" name="email" maxlength="200" required value="<?= $e($old('email', '', $studentCreatePath)) ?>">
                        </div>

                        <div class="field">
                            <label class="field__label" for="sg-phone">Öğrencinin cep telefonu (isteğe bağlı)</label>
                            <input id="sg-phone" class="input mono" type="tel" name="phone" maxlength="20" placeholder="5XXXXXXXXX" data-phone-input value="<?= $e($old('phone', '', $studentCreatePath)) ?>">
                        </div>

                        <div class="field field--span-2">
                            <label class="field__label" for="sg-password">Öğrenci şifresi</label>
                            <div class="input-group">
                                <input id="sg-password" class="input mono" type="<?= $isAdmin ? 'text' : 'password' ?>" name="password" maxlength="72" autocomplete="new-password" placeholder="Boş bırakın veya üretin" data-auto-password>
                                <button type="button" class="btn btn--outline btn--sm" data-generate-password="sg-password">Şifre Üret</button>
                                <button type="button" class="btn btn--outline btn--sm" data-copy-from="sg-password">Kopyala</button>
                            </div>
                        </div>
                    </div>
                </fieldset>

                <fieldset class="fieldset fieldset--guardian">
                    <legend class="fieldset__legend">Veli bilgileri</legend>
                    <div class="guardian-lookup-banner is-hidden" data-guardian-banner role="status" aria-live="polite"></div>
                    <div class="form-grid">
                        <div class="field">
                            <label class="field__label" for="sg-guardian-phone">Veli cep telefonu *</label>
                            <input
                                id="sg-guardian-phone"
                                class="input mono"
                                type="tel"
                                name="guardian_phone"
                                maxlength="20"
                                placeholder="5XXXXXXXXX"
                                required
                                data-phone-input
                                data-guardian-lookup
                                value="<?= $e($old('guardian_phone', '', $studentCreatePath)) ?>"
                            >
                            <span class="field__hint">Başında 0 olmadan 10 hane girin. Kayıtlı veli otomatik olarak bulunur.</span>
                        </div>

                        <div class="field">
                            <label class="field__label" for="sg-guardian-name">Velinin adı soyadı *</label>
                            <input
                                id="sg-guardian-name"
                                class="input"
                                type="text"
                                name="guardian_full_name"
                                maxlength="200"
                                required
                                data-guardian-name
                                value="<?= $e($old('guardian_full_name', '', $studentCreatePath)) ?>"
                            >
                        </div>

                        <div class="field field--span-2" data-guardian-password-wrap>
                            <label class="field__label" for="sg-guardian-pass">Yeni veli şifresi</label>
                            <div class="input-group">
                                <input id="sg-guardian-pass" class="input mono" type="<?= $isAdmin ? 'text' : 'password' ?>" name="guardian_password" maxlength="72" autocomplete="new-password" placeholder="Boş bırakın veya üretin" data-auto-password>
                                <button type="button" class="btn btn--outline btn--sm" data-generate-password="sg-guardian-pass">Şifre Üret</button>
                                <button type="button" class="btn btn--outline btn--sm" data-copy-from="sg-guardian-pass">Kopyala</button>
                            </div>
                        </div>
                    </div>
                </fieldset>

                <div class="field field--checkbox account-mail-opt-in">
                    <label class="checkbox-label">
                        <input type="checkbox" name="send_mail" value="1"<?= $old('send_mail', '', $studentCreatePath) === '1' ? ' checked' : '' ?>>
                        <span>Kullanıcı adı ve ilk parolayı öğrenciye e-postayla gönder<small>Kayıt tamamlanınca formdaki e-posta adresine gönderilir.</small></span>
                    </label>
                </div>

                <div class="form-actions">
                    <button type="button" class="btn btn--outline" data-close-create>Vazgeç</button>
                    <button type="submit" class="btn btn--primary">Öğrenci ve Veliyi Kaydet</button>
                </div>
            </form>
        </dialog>
    <?php endif; ?>

    <?php if ($roster === []): ?>
        <div class="empty-state">
            <p><?= $filter !== '' ? 'Bu filtreye uyan öğrenci yok.' : 'Bu sınıfta henüz kayıtlı öğrenci bulunmamaktadır.' ?></p>
        </div>
    <?php else: ?>
        <div class="table-wrap">
            <table data-mobile-records class="data-table" id="class-roster-table">
                <thead>
                    <tr>
                        <th>Öğrenci</th>
                        <th>No</th>
                        <th>İşletme</th>
                        <th>Koordinatör</th>
                        <th>Velisi</th>
                        <th>Veli Telefon</th>
                        <th class="col-actions no-print">İşlemler</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($roster as $row): ?>
                        <?php
                        $isArchived = $row['archived_at'] !== null;
                        $isInactive = empty($row['active']) && !$isArchived;
                        $st = $statusMeta((string) $row['internship_status']);
                        $studentStatus = $isArchived ? 'Arşivli' : ($isInactive ? 'Pasif' : '');
                        $guardianPhone = $phoneFmt($row['guardian_phone']);
                        $searchBlob = implode(' ', [
                            $row['full_name'],
                            $row['student_no'],
                            $row['workplace_name'] ?? 'İşletmesiz',
                            $row['teacher_name'] ?? '',
                            $row['guardian_name'],
                            $row['guardian_phone'],
                            $guardianPhone,
                            $st['label'],
                            $studentStatus,
                        ]);
                        ?>
                        <tr class="<?= $isArchived ? 'row-archived' : '' ?>" data-filter-text="<?= $e($searchBlob) ?>">
                            <td>
                                <a class="table-link" href="/students/<?= $e((int) $row['student_id']) ?><?= $archiveSuffix ?>"><?= $e($row['full_name']) ?></a>
                                <?php if ($studentStatus !== ''): ?>
                                    <span class="pill <?= $isArchived ? 'pill--neutral' : 'pill--warning' ?>"><?= $e($studentStatus) ?></span>
                                <?php endif; ?>
                            </td>
                            <td class="mono"><?= $e($row['student_no']) ?></td>
                            <td>
                                <?php if (!empty($row['active_internship_id'])): ?>
                                    <a class="table-link" href="/internships/<?= $e((int) $row['active_internship_id']) ?>"><?= $e($row['workplace_name']) ?></a>
                                    <div><span class="pill <?= $e($st['class']) ?>"><?= $e($st['label']) ?></span></div>
                                <?php else: ?>
                                    <span class="pill pill--warning">İşletmesiz</span>
                                <?php endif; ?>
                            </td>
                            <td><?= $e($row['teacher_name'] ?: '—') ?></td>
                            <td><?php if ($isAdmin): ?><a class="table-link" href="/guardians/<?= $e($row['guardian_id']) ?>"><?= $e($row['guardian_name']) ?></a><?php else: ?><?= $e($row['guardian_name']) ?><?php endif; ?></td>
                            <td class="mono"><?= $e($guardianPhone) ?></td>
                            <td class="col-actions no-print"><div class="roster-actions<?= $isAdmin ? ' roster-actions--admin' : '' ?>">
                                <?php if ($isAdmin && !$isArchived && !$isInactive && empty($row['active_internship_id'])): ?>
                                    <a class="btn btn--assign btn--sm" href="/students/<?= $e((int) $row['student_id']) ?><?= $archiveSuffix ?>#assign">İşletme Ata</a>
                                <?php endif; ?>
                                <a class="btn <?= $isAdmin ? 'btn--edit' : 'btn--nav' ?> btn--sm student-profile-link" href="/students/<?= $e((int) $row['student_id']) ?><?= $archiveSuffix ?><?= $isAdmin ? '#student-edit' : '' ?>"><?= $isAdmin ? 'Düzenle' : 'Profili Aç' ?></a>
                                <?php if ($isAdmin): ?>
                                    <form method="post" action="/admin/users/<?= $e((int) $row['user_id']) ?>/state" class="inline-form">
                                        <?= $csrfField ?>
                                        <input type="hidden" name="redirect" value="<?= $e($currentUrl) ?>">
                                        <input type="hidden" name="state" value="<?= $isArchived ? 'active' : 'archived' ?>">
                                        <button <?= $confirmAction($row['full_name'], 'Öğrenci aktif sınıf listesinden kaldırılacak ve hesabına giriş kapanacak.', !$isArchived) ?> class="btn btn--outline btn--sm"><?= $isArchived ? 'Geri Al' : 'Arşivle' ?></button>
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
