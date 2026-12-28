<?php
$profile = '/guardians/' . (int) $guardian['id'];
$update = $profile . '/update';
$account = '/admin/users/' . (int) $guardian['user_id'];
$active = (bool) $guardian['active'];
?>
<div class="page-head"><div><h1><?= $e($guardian['full_name']) ?></h1><p>Veli profili · <?= $active ? 'Aktif' : 'Pasif' ?></p></div></div>
<section class="panel">
    <h2>İletişim bilgileri</h2>
    <?= $formError($update) ?>
    <form method="post" action="<?= $e($update) ?>" class="form-grid">
        <?= $csrfField ?>
        <label class="field">Adı soyadı
            <input class="input" name="full_name" maxlength="200" value="<?= $e($old('full_name', $guardian['full_name'], $update)) ?>" required>
        </label>
        <label class="field">Giriş telefonu
            <input class="input" name="phone" type="tel" data-phone-input required maxlength="20" value="<?= $e($old('phone', $guardian['phone'], $update)) ?>">
        </label>
        <label class="field">Kurtarma e-postası (isteğe bağlı)
            <input class="input" name="email" type="email" value="<?= $e($old('email', (string) $guardian['email'], $update)) ?>">
        </label>
        <p class="field--full">Telefon düzeltmesi aşağıdaki tüm çocuklar için geçerlidir.</p>
        <div class="form-actions field--full"><button type="submit" class="btn btn--edit">İletişim bilgilerini kaydet</button></div>
    </form>
</section>
<section class="panel">
    <h2>Bağlı öğrenciler</h2>
    <?php if (!$guardian['children']): ?><p>Bağlı öğrenci yok.</p><?php endif; ?>
    <ul><?php foreach ($guardian['children'] as $child): ?>
        <li><a href="/students/<?= $e($child['student_id']) ?>"><?= $e($child['full_name']) ?></a> · <?= $e($child['school_name']) ?> / <?= $e($child['class_name']) ?></li>
    <?php endforeach; ?></ul>
</section>
<section class="panel">
    <h2>Hesap işlemleri</h2>
    <div class="control-bar">
        <?php if ($active): ?>
            <form method="post" action="<?= $e($account) ?>/reset">
                <?= $csrfField ?><input type="hidden" name="redirect" value="<?= $e($profile) ?>">
                <button <?= $confirmAction($guardian['full_name'], 'Kayıtlı adres için doğrulama veya parola yenileme bağlantısı istenecek.') ?> class="btn btn--outline">Parola sıfırla</button>
            </form>
        <?php endif; ?>
        <form method="post" action="<?= $e($account) ?>/state">
            <?= $csrfField ?><input type="hidden" name="redirect" value="<?= $e($profile) ?>">
            <input type="hidden" name="state" value="<?= $active ? 'inactive' : 'active' ?>">
            <button <?= $confirmAction($guardian['full_name'], $active ? 'Veli hesabı kapanacak ve tüm çocuklara erişim duracak.' : 'Veli bu hesaba bağlı çocukları tekrar görebilecek.') ?> class="btn <?= $active ? 'btn--danger' : 'btn--outline' ?>">
                <?= $active ? 'Veli hesabını pasifleştir' : 'Veli hesabını aktifleştir' ?>
            </button>
        </form>
    </div>
</section>
