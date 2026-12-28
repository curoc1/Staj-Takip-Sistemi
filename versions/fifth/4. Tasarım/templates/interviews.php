<?php
declare(strict_types=1);

/**
 * @var callable $e
 * @var string $csrfField
 * @var int $studentId
 * @var array $interviewPanel
 * @var array $interviewOld
 */
$ivOld = is_array($interviewOld ?? null) ? $interviewOld : [];
$ivAction = '/students/' . $studentId . '/interviews';
$ivStatuses = $interviewPanel['status_labels'];
$ivLimit = $interviewPanel['note_limit'];
$ivPlanOld = ($ivOld['action'] ?? '') === 'plan' ? $ivOld : [];
$ivValue = static fn(array $old, string $key, string $default = ''): string =>
    is_string($old[$key] ?? null) || is_int($old[$key] ?? null) ? (string) $old[$key] : $default;
$ivPlanStatus = $ivValue($ivPlanOld, 'status', 'pending');
$ivPlanStatus = isset($ivStatuses[$ivPlanStatus]) ? $ivPlanStatus : 'pending';
?>
<section id="interviews" class="iv-panel" aria-labelledby="iv-title">
    <h2 id="iv-title">İşletme görüşmeleri</h2>
    <?php if (!$interviewPanel['can_plan']): ?>
        <p class="iv-help">Öğrencinin hesabı veya okul kaydı etkin olmadığı için görüşmeler yalnızca görüntülenebilir.</p>
    <?php elseif ($interviewPanel['workplaces'] === []): ?>
        <p class="iv-help">Öğrencinin alanında veya okul genelinde görüşme planlanabilecek bir işletme bulunmuyor.</p>
    <?php else: ?>
        <form class="iv-form" method="post" action="<?= $e($ivAction) ?>" aria-labelledby="iv-plan-title">
            <h3 id="iv-plan-title">Yeni görüşme</h3>
            <?= $csrfField ?>
            <input type="hidden" name="action" value="plan">
            <div class="iv-fields">
                <div class="iv-field">
                    <label for="iv-plan-workplace">İşletme</label>
                    <select class="iv-control" id="iv-plan-workplace" name="workplace_id" required>
                        <option value="">İşletme seçin</option>
                        <?php foreach ($interviewPanel['workplaces'] as $ivWorkplace): ?>
                            <option value="<?= $e($ivWorkplace['id']) ?>"<?= $ivValue($ivPlanOld, 'workplace_id') === (string) $ivWorkplace['id'] ? ' selected' : '' ?>><?= $e($ivWorkplace['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="iv-field">
                    <label for="iv-plan-date">Görüşme tarihi</label>
                    <input class="iv-control" id="iv-plan-date" type="date" name="date" value="<?= $e($ivValue($ivPlanOld, 'date', $interviewPanel['today'])) ?>" min="0001-01-01" max="9999-12-31" required>
                </div>
                <div class="iv-field">
                    <label for="iv-plan-status">Sonuç</label>
                    <select class="iv-control" id="iv-plan-status" name="status" required>
                        <?php foreach ($ivStatuses as $ivStatus => $ivLabel): ?>
                            <option value="<?= $e($ivStatus) ?>"<?= $ivPlanStatus === $ivStatus ? ' selected' : '' ?>><?= $e($ivLabel) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            <div class="iv-field">
                <label for="iv-plan-note">Kısa not (isteğe bağlı)</label>
                <textarea class="iv-control iv-note-input" id="iv-plan-note" name="note" rows="2" maxlength="<?= $e($ivLimit) ?>" aria-describedby="iv-note-hint"><?= $e($ivValue($ivPlanOld, 'note')) ?></textarea>
                <p class="iv-help" id="iv-note-hint">En fazla <?= $e($ivLimit) ?> karakter.</p>
            </div>
            <button type="submit" class="btn btn--primary iv-button">Görüşmeyi kaydet</button>
        </form>
    <?php endif; ?>

    <?php foreach ([
        ['upcoming', 'Yaklaşan görüşmeler', 'Planlanmış bir görüşme yok.'],
        ['history', 'Görüşme geçmişi', 'Geçmiş görüşme kaydı yok.'],
    ] as [$ivKey, $ivTitle, $ivEmpty]): ?>
        <div class="iv-group">
            <h3><?= $e($ivTitle) ?></h3>
            <?php if ($interviewPanel[$ivKey] === []): ?>
                <p class="iv-help"><?= $e($ivEmpty) ?></p>
            <?php else: ?>
                <ul class="iv-list" role="list">
                    <?php foreach ($interviewPanel[$ivKey] as $ivRow): ?>
                        <?php
                        $ivId = (string) $ivRow['id'];
                        $ivVersion = (string) $ivRow['version'];
                        $ivDate = $ivRow['date'];
                        $ivTitleId = 'iv-workplace-' . $ivId;
                        $ivResultId = 'iv-result-' . $ivId;
                        $ivSelected = $ivRow['status'];
                        if (($ivOld['action'] ?? '') === 'result' && $ivValue($ivOld, 'interview_id') === $ivId
                            && $ivValue($ivOld, 'version') === $ivVersion && isset($ivStatuses[$ivValue($ivOld, 'status')])) {
                            $ivSelected = $ivValue($ivOld, 'status');
                        }
                        ?>
                        <li class="iv-entry">
                            <h4 id="<?= $e($ivTitleId) ?>"><?= $e($ivRow['workplace_name']) ?></h4>
                            <p class="iv-meta">
                                <time datetime="<?= $e($ivDate) ?>"><?= $e(substr($ivDate, 8, 2) . '.' . substr($ivDate, 5, 2) . '.' . substr($ivDate, 0, 4)) ?></time>
                                <strong class="iv-state iv-state--<?= $e($ivRow['status']) ?>"><?= $e($ivStatuses[$ivRow['status']]) ?></strong>
                                <?php if ($ivRow['archived_at'] !== null): ?><span>Arşivde</span><?php endif; ?>
                            </p>
                            <?php if ($ivRow['note'] !== ''): ?>
                                <p class="iv-entry-note"><?= $e($ivRow['note']) ?></p>
                            <?php endif; ?>
                            <?php if ($ivRow['can_assign']): ?>
                                <a class="iv-next" href="#assign" data-suggest-workplace="<?= (int)$ivRow['workplace_id'] ?>" aria-describedby="<?= $e($ivTitleId) ?>">Bu işletmeyle atama formunu aç →</a>
                            <?php endif; ?>
                            <?php if ($ivRow['can_record_result']): ?>
                                <form class="iv-result-form" method="post" action="<?= $e($ivAction) ?>">
                                    <?= $csrfField ?>
                                    <input type="hidden" name="action" value="result">
                                    <input type="hidden" name="interview_id" value="<?= $e($ivId) ?>">
                                    <input type="hidden" name="version" value="<?= $e($ivVersion) ?>">
                                    <div class="iv-field">
                                        <label for="<?= $e($ivResultId) ?>">Sonuç</label>
                                        <select class="iv-control" id="<?= $e($ivResultId) ?>" name="status" aria-describedby="<?= $e($ivTitleId) ?>" required>
                                            <?php foreach ($ivStatuses as $ivStatus => $ivLabel): ?>
                                                <option value="<?= $e($ivStatus) ?>"<?= $ivSelected === $ivStatus ? ' selected' : '' ?>><?= $e($ivLabel) ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <button type="submit" class="btn btn--primary iv-button" aria-describedby="<?= $e($ivTitleId) ?>">Sonucu kaydet</button>
                                </form>
                            <?php elseif ($ivRow['can_archive']): ?>
                                <p class="iv-help">İşletme bu öğrenci için artık seçilemiyor.</p>
                            <?php endif; ?>
                            <?php if ($ivRow['can_archive']): ?>
                                <details class="iv-archive">
                                    <summary class="iv-summary" aria-describedby="<?= $e($ivTitleId) ?>">Arşivle</summary>
                                    <form class="iv-form" method="post" action="<?= $e($ivAction) ?>">
                                        <?= $csrfField ?>
                                        <input type="hidden" name="action" value="archive">
                                        <input type="hidden" name="interview_id" value="<?= $e($ivId) ?>">
                                        <input type="hidden" name="version" value="<?= $e($ivVersion) ?>">
                                        <p class="iv-help">Görüşme geçmişte saklanır. Sonucu artık düzenlenemez.</p>
                                        <button type="submit" class="btn btn--primary iv-button" aria-describedby="<?= $e($ivTitleId) ?>">Görüşmeyi arşivle</button>
                                    </form>
                                </details>
                            <?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </div>
    <?php endforeach; ?>
</section>
