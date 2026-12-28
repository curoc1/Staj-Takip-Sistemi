<?php
declare(strict_types=1);
/**
 * @var array $filters
 * @var array $options
 * @var array $rows
 * @var bool $showIllustrative
 * @var callable $e
 * @var callable $statusMeta
 */
$queryString = http_build_query(array_filter($filters, static fn($v): bool => is_scalar($v) && trim((string) $v) !== ''));
$csvUrl = '/reports.csv' . ($queryString !== '' ? '?' . $queryString : '');
$val = static fn(string $key): string => isset($filters[$key]) && is_scalar($filters[$key]) ? (string) $filters[$key] : '';
?>

<div class="page-head">
    <div>
        <p class="entity-label">Raporlama</p>
        <?php
        $guide = ['Raporu hazırlayın', 'Okul, sınıf veya dönem seçip filtreleri uygulayın. CSV İndir ve Yazdır işlemleri rapor sonuçlarını kullanır.'];
        ?>
        <div class="heading-with-guide">
            <h1 class="page-head__title">Raporlar ve Dışa Aktarım</h1>
            <?php require __DIR__ . '/page_guide.php'; ?>
        </div>
        <p class="page-head__sub">
            <?= $e($options['schools'][$val('school_id')] ?? 'Tüm yetkili okullar') ?> ·
            <?= $e($options['terms'][$val('term_id')] ?? 'Tüm dönemler') ?>
        </p>
    </div>
    <div class="page-head__actions no-print">
        <a class="btn btn--nav btn--sm" href="#report-results">Sonuçlar (<?= count($rows) ?>)</a>
        <a class="btn btn--outline btn--sm" href="<?= $e($csvUrl) ?>" download>CSV İndir</a>
        <button type="button" class="btn btn--outline btn--sm" data-print-page>Yazdır</button>
    </div>
</div>

<?php $shared = http_build_query(array_filter(array_intersect_key($filters, array_flip(['school_id','term_id','student_id','class_id'])), static fn($v) => is_scalar($v) && (string)$v !== '')); ?>
<nav class="report-views no-print" aria-label="Rapor türü">
<span aria-current="page">Staj raporları</span><a href="/reports/monthly<?= $shared ? '?' . $e($shared) : '' ?>">Aylık devamsızlık</a>
</nav>
<div class="no-print" id="pending-filters" role="status" hidden>Filtreler değişti. İndirmeden veya yazdırmadan önce sonuçları güncelleyin.
<button class="btn btn--primary btn--sm" type="submit" form="report-filter">Filtreleri uygula</button></div>
<details class="panel collapsible-panel no-print" open>
    <summary class="report-toggle">Rapor filtreleri</summary>
    <div class="collapsible-panel__body">
        <form id="report-filter" method="get" action="/reports" class="form-grid form-grid--four">
            <?php if ($val('archived') !== ''): ?>
                <input type="hidden" name="archived" value="<?= $e($val('archived')) ?>">
            <?php endif; ?>
            <div class="field">
                <label class="field__label" for="f-q">Serbest Arama</label>
                <input id="f-q" class="input" type="search" name="q" value="<?= $e($val('q')) ?>" placeholder="Öğrenci, no veya işletme…">
            </div>

            <div class="field">
                <label class="field__label" for="f-school">Okul</label>
                <select id="f-school" class="input" name="school_id">
                    <option value="">Tüm Okullar</option>
                    <?php foreach ($options['schools'] as $id => $label): ?>
                        <option value="<?= $e((int) $id) ?>" <?= $val('school_id') === (string) $id ? 'selected' : '' ?>><?= $e($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="field">
                <label class="field__label" for="f-dept">Alan / Bölüm</label>
                <select id="f-dept" class="input" name="department_id">
                    <option value="">Tüm Alanlar</option>
                    <?php foreach ($options['departments'] as $id => $label): ?>
                        <option value="<?= $e((int) $id) ?>" <?= $val('department_id') === (string) $id ? 'selected' : '' ?>><?= $e($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="field">
                <label class="field__label" for="f-class">Sınıf</label>
                <select id="f-class" class="input" name="class_id">
                    <option value="">Tüm Sınıflar</option>
                    <?php foreach ($options['classes'] as $id => $label): ?>
                        <option value="<?= $e((int) $id) ?>" <?= $val('class_id') === (string) $id ? 'selected' : '' ?>><?= $e($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="field">
                <label class="field__label" for="f-student">Öğrenci</label>
                <select id="f-student" class="input" name="student_id">
                    <option value="">Tüm Öğrenciler</option>
                    <?php foreach ($options['students'] as $id => $label): ?>
                        <option value="<?= $e((int) $id) ?>" <?= $val('student_id') === (string) $id ? 'selected' : '' ?>><?= $e($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="field">
                <label class="field__label" for="f-teacher">Koordinatör Öğretmen</label>
                <select id="f-teacher" class="input" name="teacher_id">
                    <option value="">Tüm Öğretmenler</option>
                    <?php foreach ($options['teachers'] as $id => $label): ?>
                        <option value="<?= $e((int) $id) ?>" <?= $val('teacher_id') === (string) $id ? 'selected' : '' ?>><?= $e($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="field">
                <label class="field__label" for="f-wp">İşletme</label>
                <select id="f-wp" class="input" name="workplace_id">
                    <option value="">Tüm İşletmeler</option>
                    <?php foreach ($options['workplaces'] as $id => $label): ?>
                        <option value="<?= $e((int) $id) ?>" <?= $val('workplace_id') === (string) $id ? 'selected' : '' ?>><?= $e($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="field">
                <label class="field__label" for="f-term">Dönem</label>
                <select id="f-term" class="input" name="term_id">
                    <option value="">Tüm Dönemler</option>
                    <?php foreach ($options['terms'] as $id => $label): ?>
                        <option value="<?= $e((int) $id) ?>" <?= $val('term_id') === (string) $id ? 'selected' : '' ?>><?= $e($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="field">
                <label class="field__label" for="f-istatus">Staj Durumu</label>
                <select id="f-istatus" class="input" name="internship_status">
                    <option value="">Tümü</option>
                    <option value="active" <?= $val('internship_status') === 'active' ? 'selected' : '' ?>>İşletmede (Aktif)</option>
                    <option value="transferred" <?= $val('internship_status') === 'transferred' ? 'selected' : '' ?>>Nakil / Değişiklik</option>
                    <option value="completed" <?= $val('internship_status') === 'completed' ? 'selected' : '' ?>>Tamamlandı</option>
                    <option value="cancelled" <?= $val('internship_status') === 'cancelled' ? 'selected' : '' ?>>İptal</option>
                </select>
            </div>

            <div class="field">
                <label class="field__label" for="f-from">Başlangıç Tarihi</label>
                <input id="f-from" class="input" type="date" name="from" value="<?= $e($val('from')) ?>">
            </div>

            <div class="field">
                <label class="field__label" for="f-to">Bitiş Tarihi</label>
                <input id="f-to" class="input" type="date" name="to" value="<?= $e($val('to')) ?>">
            </div>

            <div class="field">
                <label class="field__label" for="f-status">Devam Türü</label>
                <select id="f-status" class="input" name="status">
                    <option value="">Tümü</option>
                    <option value="present" <?= $val('status') === 'present' ? 'selected' : '' ?>>Geldi</option>
                    <option value="absent" <?= $val('status') === 'absent' ? 'selected' : '' ?>>Gelmedi</option>
                    <option value="excused" <?= $val('status') === 'excused' ? 'selected' : '' ?>>İzinli</option>
                    <option value="late" <?= $val('status') === 'late' ? 'selected' : '' ?>>Geç</option>
                </select>
            </div>

            <div class="form-actions field--full">
                <a class="btn btn--outline btn--sm" href="/reports">Filtreleri Temizle</a>
                <button type="submit" class="btn btn--primary btn--sm">Filtrele</button>
            </div>
        </form>
    </div>
</details>

<section class="panel" id="report-results">
    <div class="panel__head">
        <div class="heading-with-guide">
            <h2 class="panel__title">Staj bazında rapor sonuçları (<?= $e(count($rows)) ?> Staj Kaydı)</h2>
            <?php
            $guide = ['Dışa aktarıma ne dahil?', 'CSV İndir ve Yazdır, ekrandaki etkin filtreleri kullanır. Önce Filtrele’ye basıp sonuç listesini kontrol edin.', 'report-export-guide'];
            require __DIR__ . '/page_guide.php';
            ?>
        </div>
    </div>

    <?php if ($rows === []): ?>
        <div class="empty-state">
            <p>Seçilen filtrelere uygun staj kaydı bulunamadı.</p>
        </div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="data-table data-table--compact">
                <thead>
                    <tr>
                        <th>Öğrenci</th>
                        <th>Okul / Dönem / Kayıttaki sınıf</th>
                        <th>İşletme</th>
                        <th>Koordinatör</th>
                        <th>Durum</th>
                        <th class="col-num">Geldi</th>
                        <th class="col-num">Gelmedi</th>
                        <th class="col-num">İzinli / Geç</th>
                        <th class="col-num">Rapor (Onay)</th>
                        <th class="col-num">Ziyaret</th>
                        <th class="col-num">Puan (işletme / okul)</th>
                        <?php if ($showIllustrative): ?><th class="col-num">Örnek Puan</th><?php endif; ?>
                        <th>İnceleme Göstergesi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($rows as $r): ?>
                        <?php $st = $statusMeta((string) $r['status']); ?>
                        <tr>
                            <td>
                                <a class="table-link" href="/internships/<?= $e((int) $r['id']) ?>"><?= $e($r['student_name']) ?></a>
                                <div class="cell-sub mono">No: <?= $e($r['student_no']) ?></div>
                            </td>
                            <td>
                                <?= $e($r['school_name']) ?> · <?= $e($r['term_name']) ?>
                                <div class="cell-sub"><?= $e($r['department_name']) ?> · <?= $e($r['class_name']) ?></div>
                            </td>
                            <td><?= $e($r['workplace_name']) ?></td>
                            <td><?= $e($r['teacher_name']) ?></td>
                            <td><span class="pill <?= $e($st['class']) ?>"><?= $e($st['label']) ?></span></td>
                            <td class="col-num"><?= $e((int) $r['days_present']) ?></td>
                            <td class="col-num">
                                <span class="pill <?= (int) $r['days_absent'] > 0 ? 'pill--danger' : 'pill--neutral' ?>">
                                    <?= $e((int) $r['days_absent']) ?>
                                </span>
                            </td>
                            <td class="col-num"><?= $e((int) $r['days_excused']) ?> / <?= $e((int) $r['days_late']) ?></td>
                            <td class="col-num"><?= $e((int) $r['weekly_submitted']) ?> (<?= $e((int) $r['weekly_approved']) ?>)</td>
                            <td class="col-num"><?= $e((int) $r['visit_count']) ?></td>
                            <td class="col-num mono">
                                <?= $r['workplace_score'] !== null ? $e($r['workplace_score']) : '—' ?> /
                                <?= $r['teacher_score'] !== null ? $e($r['teacher_score']) : '—' ?>
                            </td>
                            <?php if ($showIllustrative): ?>
                                <td class="col-num mono"><?= $r['illustrative_grade'] !== null ? $e($r['illustrative_grade']) : '—' ?></td>
                            <?php endif; ?>
                            <td class="cell-sub"><?= $e($r['risk_signal']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
