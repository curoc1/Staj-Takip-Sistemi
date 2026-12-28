<?php
declare(strict_types=1);
$query = http_build_query(['month' => $month] + $filters);
$labels = ['present' => 'Geldi', 'absent' => 'Gelmedi', 'excused' => 'İzinli', 'late' => 'Geç geldi'];
?>
<div class="page-head">
    <div><h1 class="page-head__title">Aylık devamsızlık</h1>
        <p class="page-head__sub"><?= $e($month) ?> · Her öğrenci için aynı takvim günü bir kez sayılır. Çelişen kayıtlar karar verilene kadar incelemede kalır.</p>
    </div>
    <div class="page-head__actions no-print">
        <a class="btn btn--outline btn--sm" href="/reports/monthly.csv?<?= $e($query) ?>" download>CSV İndir</a>
        <button type="button" class="btn btn--primary btn--sm" data-print-page>Yazdır</button>
    </div>
</div>
<form method="get" class="panel form-grid form-grid--four">
    <label class="field">Ay<input class="input" type="month" name="month" required value="<?= $e($month) ?>"></label>
    <?php foreach (['school_id' => ['Okul','schools'], 'term_id' => ['Dönem','terms'], 'class_id' => ['Sınıf','classes'], 'student_id' => ['Öğrenci','students']] as $key => [$label,$option]): ?>
        <label class="field"><?= $e($label) ?><select class="input" name="<?= $e($key) ?>">
            <option value="">Tümü</option>
            <?php foreach ($options[$option] as $id => $name): ?>
                <option value="<?= $e($id) ?>" <?= (string) ($filters[$key] ?? '') === (string) $id ? 'selected' : '' ?>><?= $e($name) ?></option>
            <?php endforeach; ?>
        </select></label>
    <?php endforeach; ?>
    <div class="form-actions"><button class="btn btn--primary no-print">Filtrele</button></div>
</form>

<section class="panel"><h2 class="panel__title">Devamsızlık sıralaması</h2>
<?php if (!$rows): ?>
    <p>Bu ay ve seçim için staj kaydı bulunamadı.</p>
<?php else: ?>
    <div class="table-wrap"><table class="data-table">
        <thead><tr><th>Öğrenci</th><th>Kayıtlı gün</th><th>Kesin devamsız gün</th><th>İncelemedeki gün</th></tr></thead>
        <tbody>
        <?php foreach ($rows as $r): ?>
            <tr><td><?= $e($r['student_name']) ?> · <?= $e($r['student_no']) ?></td>
                <td><?= $e($r['recorded']) ?></td><td><?= $e($r['absent']) ?></td><td><?= $e($r['review']) ?></td></tr>
            <?php foreach ($r['conflicts'] as $date => $day): ?>
                <tr><td colspan="4"><strong><?= $e($dateFmt($date)) ?> · İncelemede</strong>
                    <?php foreach ($day['sources'] as $source): ?>
                        <span class="pill pill--neutral"><?= $e($source['name']) ?> · <?= $e($labels[$source['status']]) ?></span>
                    <?php endforeach; ?>
                    <?php if ($actor['role'] === 'admin' && $day['complete']): ?>
                        <form class="inline-form no-print" method="post" action="/reports/monthly/review">
                            <?= $csrfField ?>
                            <input type="hidden" name="student_id" value="<?= $e($r['student_id']) ?>">
                            <input type="hidden" name="date" value="<?= $e($date) ?>">
                            <input type="hidden" name="evidence" value="<?= $e($day['evidence']) ?>">
                            <label>Gün sonucu <select class="input" name="status" required>
                                <option value="">Seçin</option>
                                <?php foreach ($labels as $value => $label): ?><option value="<?= $e($value) ?>"><?= $e($label) ?></option><?php endforeach; ?>
                            </select></label>
                            <button class="btn btn--primary btn--sm">İncelemeyi sonuçlandır</button>
                        </form>
                    <?php elseif ($actor['role'] === 'admin'): ?>
                        <a class="table-link" href="/reports/monthly?<?= $e(http_build_query(['month' => $month, 'student_id' => $r['student_id']])) ?>">Günün tüm kayıtlarını incele</a>
                    <?php endif; ?>
                </td></tr>
            <?php endforeach; ?>
        <?php endforeach; ?>
        </tbody>
    </table></div>
<?php endif; ?>
</section>
