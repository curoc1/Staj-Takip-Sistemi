<?php
declare(strict_types=1);
$query = http_build_query(['month' => $month] + $filters);
$labels = ['present' => 'Geldi', 'absent' => 'Gelmedi', 'excused' => 'İzinli', 'late' => 'Geç geldi'];
?>
<div class="page-head">
    <div>
        <p class="entity-label">Raporlama · Aylık özet</p>
        <h1 class="page-head__title">Aylık devamsızlık</h1>
        <p class="page-head__sub"><?= $e($month) ?> · Her öğrenci için aynı takvim günü bir kez sayılır. Çelişen kayıtlar karar verilene kadar incelemede kalır.</p>
    </div>
    <div class="page-head__actions no-print">
        <a class="btn btn--nav btn--sm" href="#report-results">Sonuçlar (<?= count($rows) ?>)</a>
        <a class="btn btn--outline btn--sm" href="/reports/monthly.csv?<?= $e($query) ?>" download>CSV İndir</a>
        <button type="button" class="btn btn--outline btn--sm" data-print-page>Yazdır</button>
    </div>
</div>
<?php $shared = http_build_query(array_filter(array_intersect_key($filters, array_flip(['school_id','term_id','student_id','class_id'])), static fn($v) => is_scalar($v) && (string)$v !== '')); ?>
<nav class="report-views no-print" aria-label="Rapor türü">
<a href="/reports<?= $shared ? '?' . $e($shared) : '' ?>">Staj raporları</a><span aria-current="page">Aylık devamsızlık</span>
</nav>
<div class="no-print" id="pending-filters" role="status" hidden>Filtreler değişti. İndirmeden veya yazdırmadan önce sonuçları güncelleyin.
<button class="btn btn--primary btn--sm" type="submit" form="report-filter">Filtreleri uygula</button></div>
<form id="report-filter" method="get" class="panel form-grid form-grid--four">
    <label class="field">Ay<input class="input" type="month" name="month" required value="<?= $e($month) ?>"></label>
    <?php foreach (['school_id' => ['Okul','schools'], 'term_id' => ['Dönem','terms'], 'class_id' => ['Sınıf','classes'], 'student_id' => ['Öğrenci','students']] as $key => [$label,$option]): ?>
        <label class="field"><?= $e($label) ?><select class="input" name="<?= $e($key) ?>">
            <option value="">Tümü</option>
            <?php foreach ($options[$option] as $id => $name): ?>
                <option value="<?= $e($id) ?>" <?= (string) ($filters[$key] ?? '') === (string) $id ? 'selected' : '' ?>><?= $e($name) ?></option>
            <?php endforeach; ?>
        </select></label>
    <?php endforeach; ?>
    <div class="form-actions field--full"><button class="btn btn--primary btn--sm no-print">Filtrele</button></div>
</form>

<section class="panel" id="report-results"><div class="panel__head"><h2 class="panel__title">Devamsızlık sıralaması</h2></div>
<?php if (!$rows): ?>
    <div class="empty-state empty-state--compact"><p>Bu ay ve seçim için staj kaydı bulunamadı.</p></div>
<?php else: ?>
    <div class="table-wrap"><table class="data-table month-results">
        <thead><tr><th>Öğrenci</th><th class="col-num">Kayıtlı gün</th><th class="col-num">Kesin devamsız gün</th><th class="col-num">İncelemedeki gün</th></tr></thead>
        <tbody>
        <?php foreach ($rows as $r): ?>
            <tr><td><strong><?= $e($r['student_name']) ?></strong> <span class="mono cell-sub">· <?= $e($r['student_no']) ?></span></td>
                <td class="col-num" data-title="Kayıtlı gün"><?= $e($r['recorded']) ?></td><td class="col-num" data-title="Kesin devamsız gün"><?= $e($r['absent']) ?></td><td class="col-num" data-title="İncelemedeki gün"><?= $e($r['review']) ?></td></tr>
            <?php foreach ($r['conflicts'] as $date => $day): ?>
                <tr class="conflict-row"><td colspan="4"><div class="conflict-box"><strong><?= $e($dateFmt($date)) ?> · İncelemede</strong>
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
                    <?php endif; ?>
                </div></td></tr>
            <?php endforeach; ?>
        <?php endforeach; ?>
        </tbody>
    </table></div>
<?php endif; ?>
</section>
