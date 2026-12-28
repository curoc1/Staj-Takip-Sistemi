<?php
declare(strict_types=1);
/** @var array $stats Counts within the current hierarchy level. */
$indicators = [
    ['total_students', 'Toplam Öğrenci', 'people', 'total'],
    ['placed_students', 'Staja yerleştirilen', 'briefcase', 'placed'],
    ['unplaced_students', 'Staja yerleşmeyen', 'clock', 'waiting'],
];
$filter = $_GET['placement'] ?? '';
$filterLabels = ['waiting'=>'Staja yerleşmeyenler','placed'=>'Staja yerleşenler','total'=>'Aktif öğrenciler'];
if (!isset($placementBase) || !is_string($filter) || !isset($filterLabels[$filter])) $filter = '';
?>
<section class="kpi-strip" aria-label="Öğrenci yerleştirme durumu">
    <?php foreach ($indicators as [$key, $label, $icon, $tone]): ?>
        <?php if (isset($placementBase)): ?>
        <a class="kpi-card kpi-card--<?= $e($tone) ?>" href="<?= $e($placementBase . (str_contains($placementBase, '?') ? '&' : '?') . 'placement=' . $tone) ?>#placement-results"<?= $filter === $tone ? ' aria-current="true"' : '' ?>>
        <?php else: ?><div class="kpi-card kpi-card--<?= $e($tone) ?>"><?php endif; ?>
            <span class="metric-icon"><i class="icon icon--<?= $e($icon) ?>" aria-hidden="true"></i></span>
            <span class="kpi-card__label"><span class="kpi-full"><?= $e($label) ?></span><span class="kpi-short"><?= $e(['total'=>'Toplam', 'placed'=>'Yerleşen', 'waiting'=>'Yerleşmeyen'][$tone]) ?></span></span>
            <strong class="kpi-card__value"><?= $e((int) ($stats[$key] ?? 0)) ?></strong>
        <?php if (isset($placementBase)): ?></a><?php else: ?></div><?php endif; ?>
    <?php endforeach; ?>
</section>
