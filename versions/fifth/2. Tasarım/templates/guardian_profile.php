<?php
$profile = '/guardians/' . (int) $guardian['id'];
$update = $profile . '/update';
$account = '/admin/users/' . (int) $guardian['user_id'];
$active = (bool) $guardian['active'];
?>
<div class="page-head">
    <div>
        <p class="entity-label">Veli profili</p>
        <h1 class="page-head__title">
            <?= $e($guardian['full_name']) ?>
            <span class="pill <?= $active ? 'pill--success' : 'pill--warning' ?>"><?= $active ? 'Aktif' : 'Pasif' ?></span>
        </h1>
        <p class="page-head__sub">İletişim bilgileri, bağlı öğrenciler ve hesap erişimi</p>
    </div>
</div>
<div class="detail-grid">
    <section class="panel" id="guardian-edit" tabindex="-1">
        <div class="panel__head">
            <h2 class="panel__title">İletişim bilgileri</h2>
        </div>
        <?= $formError($update) ?>
        <form method="post" action="<?= $e($update) ?>" class="form-grid">
            <?= $csrfField ?>
            <label class="field field--span-2">Adı soyadı
                <input class="input" name="full_name" maxlength="200" value="<?= $e($old('full_name', $guardian['full_name'], $update)) ?>" required>
            </label>
            <label class="field">Giriş telefonu
                <input class="input mono" name="phone" type="tel" data-phone-input required maxlength="20" value="<?= $e($old('phone', $guardian['phone'], $update)) ?>">
            </label>
            <label class="field">Kurtarma e-postası (isteğe bağlı)
                <input class="input" name="email" type="email" value="<?= $e($old('email', (string) $guardian['email'], $update)) ?>">
            </label>
            <p class="field--full field__hint">Telefon düzeltmesi aşağıdaki tüm çocuklar için geçerlidir.</p>
            <div class="form-actions field--full"><button type="submit" class="btn btn--primary">İletişim bilgilerini kaydet</button></div>
        </form>
    </section>
    <div class="detail-col">
        <section class="panel" id="linked-students">
            <div class="panel__head">
                <h2 class="panel__title">Bağlı öğrenciler <span class="count"><?= $e(count($guardian['children'])) ?></span></h2>
                <?php if ($active && !$guardian['archived_at']): ?>
                    <a class="btn btn--primary btn--sm no-print" href="<?= $e($profile) ?><?= $candidates === null ? '?link=1' : '' ?>#linked-students"><?= $candidates === null ? '+ Öğrenci bağla' : 'Vazgeç' ?></a>
                <?php endif; ?>
            </div>
            <?= $formError($profile . '/link-student') ?>
            <?php if ($candidates !== null): ?>
                <div class="link-picker no-print">
                    <h3><?= $e($guardian['full_name']) ?> için öğrenci seçin</h3>
                    <?php if (!$candidates): ?>
                        <p>Bağlanabilecek başka aktif öğrenci yok.</p>
                    <?php else: ?>
                        <label class="field">Öğrenci ara
                            <input type="search" class="input" data-table-filter="link-candidates" placeholder="Ad, okul numarası veya sınıf">
                        </label>
                        <span role="status" data-filter-status="link-candidates"></span>
                        <div id="link-candidates">
                        <?php foreach ($candidates as $candidate): ?>
                            <form data-filter-row method="post" action="<?= $e($profile) ?>/link-student">
                                <?= $csrfField ?>
                                <input type="hidden" name="student_id" value="<?= (int) $candidate['id'] ?>">
                                <input type="hidden" name="previous_guardian_id" value="<?= (int) $candidate['guardian_id'] ?>">
                                <div><strong><?= $e($candidate['full_name']) ?> · <?= $e($candidate['student_no']) ?></strong>
                                    <small><?= $e(implode(' · ', [$candidate['school_name'], $candidate['department_name'], $candidate['class_name'] . ' ' . $candidate['category_name']])) ?></small>
                                    <small>Mevcut veli: <?= $e($candidate['previous_name']) ?></small>
                                </div>
                                <button class="btn btn--nav btn--sm" <?= $confirmAction($candidate['full_name'], $candidate['full_name'] . ' adlı öğrencinin yeni velisi ' . $guardian['full_name'] . ' olacak. ' . $candidate['previous_name'] . ' bu öğrenciye erişimini kaybedecek. Diğer öğrenciler etkilenmeyecek.') ?>>Bağla</button>
                            </form>
                        <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            <?php elseif (!$active || $guardian['archived_at']): ?>
                <p>Öğrenci bağlamak için önce veli hesabını etkinleştirin.</p>
            <?php endif; ?>
            <?php if (!$guardian['children']): ?>
                <div class="empty-state empty-state--compact"><p>Bağlı öğrenci yok.</p></div>
            <?php else: ?>
                <ul class="guardian-children-list">
                    <?php foreach ($guardian['children'] as $child): ?>
                        <li>
                            <a class="table-link" href="/students/<?= $e($child['student_id']) ?>"><?= $e($child['full_name']) ?></a>
                            <span class="cell-sub"><?= $e($child['school_name']) ?> · <?= $e($child['class_name']) ?></span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </section>
        <section class="panel panel--danger-zone">
            <div class="panel__head">
                <h2 class="panel__title">Hesap işlemleri</h2>
            </div>
            <div class="control-bar">
                <?php if ($active): ?>
                    <form method="post" action="<?= $e($account) ?>/reset" class="inline-form">
                        <?= $csrfField ?><input type="hidden" name="redirect" value="<?= $e($profile) ?>">
                        <button <?= $confirmAction($guardian['full_name'], 'Kayıtlı adres için doğrulama veya parola yenileme bağlantısı istenecek.') ?> class="btn btn--outline btn--sm">Parola sıfırla</button>
                    </form>
                <?php endif; ?>
                <form method="post" action="<?= $e($account) ?>/state" class="inline-form">
                    <?= $csrfField ?><input type="hidden" name="redirect" value="<?= $e($profile) ?>">
                    <input type="hidden" name="state" value="<?= $active ? 'inactive' : 'active' ?>">
                    <button <?= $confirmAction($guardian['full_name'], $active ? 'Veli hesabı kapanacak ve tüm çocuklara erişim duracak.' : 'Veli bu hesaba bağlı çocukları tekrar görebilecek.') ?> class="btn <?= $active ? 'btn--danger' : 'btn--outline' ?> btn--sm">
                        <?= $active ? 'Veli hesabını pasifleştir' : 'Veli hesabını aktifleştir' ?>
                    </button>
                </form>
            </div>
        </section>
    </div>
</div>
