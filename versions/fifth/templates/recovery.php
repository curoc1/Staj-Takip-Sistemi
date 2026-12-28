<section class="auth-card">
    <h1><?= $purpose === 'verify' ? 'Kurtarma adresini doğrula' : 'Yeni parola belirle' ?></h1>
    <?php if (isset($error)): ?><p class="alert alert--error" role="alert"><?= $e($error) ?></p><?php endif; ?>
    <form method="post" action="/recover/<?= $e($purpose) ?>" class="form-stack">
        <?= $csrfField ?>
        <label class="field" id="recovery-code">Bağlantıdaki doğrulama kodu
            <input class="input" type="password" name="token" autocomplete="off" required maxlength="64">
        </label>
        <?php if ($purpose === 'reset'): ?>
            <label class="field">Yeni parola (8–72 karakter)
                <input class="input" type="password" name="password" autocomplete="new-password" required minlength="8" maxlength="72">
            </label>
        <?php endif; ?>
        <button class="btn btn--primary" type="submit"><?= $purpose === 'verify' ? 'Adresi doğrula' : 'Yeni parolayı kaydet' ?></button>
        <a href="/login">Girişe dön</a>
    </form>
</section>
<script src="/assets/recovery.js" defer></script>
