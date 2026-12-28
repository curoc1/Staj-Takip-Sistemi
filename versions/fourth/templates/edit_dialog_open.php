<button type="button" class="btn btn--outline btn--sm no-print"
        data-open-create="<?= $e($id) ?>" aria-haspopup="dialog" aria-controls="<?= $e($id) ?>"
        aria-describedby="<?= $e($id) ?>-title"><?= $e($label) ?></button>
<dialog id="<?= $e($id) ?>" class="create-dialog no-print" data-edit-dialog aria-labelledby="<?= $e($id) ?>-title"
        <?php if ($retry): ?>data-reopen-create data-edit-draft="<?= $e(json_encode($draft, JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR)) ?>"<?php endif; ?>>
    <h2 id="<?= $e($id) ?>-title" tabindex="-1"><?= $e($title) ?></h2>
    <?= $retry ? $formError($action) : '' ?>
