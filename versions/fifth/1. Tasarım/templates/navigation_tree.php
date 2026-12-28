<?php
declare(strict_types=1);

$currentPath = rtrim((string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH), '/');
$trail = array_column($breadcrumbs, 'href');
$indexDefaults = in_array($screen, ['schools', 'dashboard'], true);
$current = static function (string $url) use ($currentPath, $trail, $archiveSuffix): string {
    if ($currentPath === $url) {
        return ' aria-current="page"';
    }
    return in_array($url . $archiveSuffix, $trail, true) ? ' data-ancestor' : '';
};
?>
<nav id="school-explorer" class="tree-pane no-print" aria-label="Okul ağacı"<?= $indexDefaults ? ' data-index-defaults' : '' ?>>
    <div class="tree-pane__header">
        <a class="tree-pane__directory" href="/schools<?= $archiveSuffix ?>"<?= $currentPath === '/schools' ? ' aria-current="page"' : '' ?>>Okullar</a>
        <button type="button" class="btn btn--sm sidebar-close" aria-label="Okul ağacını kapat" hidden>×</button>
    </div>
    <div class="tree-drawer" role="group" aria-label="Okullar, alanlar ve sınıflar">
        <?php if ($screen === 'guardian_profile'): ?>
            <span class="tree-profile" aria-current="page">Veli · <?= $e($guardian['full_name']) ?></span>
        <?php endif; ?>
        <?php if (!$schoolTree): ?><p class="tree-pane__empty">Aktif okul bulunamadı.</p><?php endif; ?>
        <?php foreach ($schoolTree as $id => $node): ?>
            <?php
            $schoolUrl = '/schools/' . $id;
            $schoolOpen = $indexDefaults || $current($schoolUrl) !== '';
            ?>
            <div class="tree-branch" data-branch="<?= $e($schoolUrl) ?>">
                <div class="tree-branch__row">
                    <a href="<?= $e($schoolUrl . $archiveSuffix) ?>"<?= $current($schoolUrl) ?>><?= $e($node['name']) ?></a>
                    <?php if ($node['departments']): ?>
                        <button type="button" class="tree-branch__toggle" aria-controls="school-branch-<?= $e($id) ?>"
                                aria-label="<?= $e($node['name'] . ' alanları') ?>" aria-expanded="<?= $schoolOpen ? 'true' : 'false' ?>"></button>
                    <?php endif; ?>
                </div>
                <?php if ($node['departments']): ?>
                    <div class="tree-branch__children" id="school-branch-<?= $e($id) ?>"<?= $schoolOpen ? '' : ' hidden' ?>>
                        <?php foreach ($node['departments'] as $deptId => $dept): ?>
                            <?php
                            $departmentUrl = '/departments/' . $deptId;
                            $departmentOpen = !$indexDefaults && $current($departmentUrl) !== '';
                            ?>
                            <div class="tree-branch" data-branch="<?= $e($departmentUrl) ?>">
                                <div class="tree-branch__row">
                                    <a href="<?= $e($departmentUrl . $archiveSuffix) ?>"<?= $current($departmentUrl) ?>><?= $e($dept['name']) ?></a>
                                    <?php if ($dept['classes']): ?>
                                        <button type="button" class="tree-branch__toggle" aria-controls="department-branch-<?= $e($deptId) ?>"
                                                aria-label="<?= $e($dept['name'] . ' sınıfları') ?>" aria-expanded="<?= $departmentOpen ? 'true' : 'false' ?>"></button>
                                    <?php endif; ?>
                                </div>
                                <?php if ($dept['classes']): ?>
                                    <div class="tree-branch__children" id="department-branch-<?= $e($deptId) ?>"<?= $departmentOpen ? '' : ' hidden' ?>>
                                        <?php foreach ($dept['classes'] as $classId => $name): ?>
                                            <?php $classUrl = '/classes/' . $classId; ?>
                                            <a href="<?= $e($classUrl . $archiveSuffix) ?>"<?= $current($classUrl) ?>><?= $e($name) ?></a>
                                            <?php if ($screen === 'student_detail' && (int) $detail['student']['class_id'] === (int) $classId): ?>
                                                <span class="tree-profile" aria-current="page"><?= $e($detail['student']['full_name']) ?></span>
                                            <?php endif; ?>
                                        <?php endforeach; ?>
                                    </div>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
    </div>
</nav>
