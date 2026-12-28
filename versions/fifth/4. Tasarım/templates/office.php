<?php
declare(strict_types=1);
$officeDay=(new DateTimeImmutable('@'.$now))->setTimezone(new DateTimeZone('Europe/Istanbul'));
$months=['','Ocak','Şubat','Mart','Nisan','Mayıs','Haziran','Temmuz','Ağustos','Eylül','Ekim','Kasım','Aralık'];
$dayNames=['Pazar','Pazartesi','Salı','Çarşamba','Perşembe','Cuma','Cumartesi'];
$dayTitle=$officeDay->format('j').' '.$months[(int)$officeDay->format('n')].' '.$officeDay->format('Y').' · '.$dayNames[(int)$officeDay->format('w')];
$percent=$desk['n'] ? (int)round($desk['placed']*100/$desk['n']) : 0;
$listLink=static function(array $changes=[]) use ($isHome,$desk) {
    $filters=$isHome?[]:['durum'=>$desk['status'],'q'=>$desk['q'],'alan'=>$desk['dept'],'sinif'=>$desk['class']];
    $qs=http_build_query(array_filter(array_replace($filters,$changes),static fn($v)=>$v!==''&&$v!==0&&$v!=='all'));
    return '/ogrenciler'.($qs?'?'.$qs:'');
};
$oneSchool=count($desk['schools'])===1;
$groups=$desk['groups'];
$targetSchool=$oneSchool?'/schools/'.$desk['schools'][0]['id']:'/schools';
?>
<div class="v-desk">
    <header class="v-page">
        <div>
            <h1><?= $isHome?'Staj yerleşimi':'Öğrenciler' ?></h1>
            <p><?= $isHome ? $e($dayTitle) : 'Aktif öğrencileri bulun, görüşme planlayın veya staj ataması yapın.' ?></p>
        </div>
        <?php if ($groups): ?>
            <button class="btn btn--primary" type="button" data-open-create="v-enroll" aria-haspopup="dialog"><span aria-hidden="true">＋</span> Öğrenci ekle</button>
        <?php elseif (!$isHome && $desk['schools']): ?>
            <a class="btn btn--primary" href="<?= $e($targetSchool) ?>">Okul kayıtlarını aç</a>
        <?php endif; ?>
    </header>
    <?php if ($groups): ?>
        <dialog id="v-enroll" class="create-dialog v-find" aria-labelledby="v-enroll-title">
            <h2 id="v-enroll-title" tabindex="-1">Öğrenci hangi sınıfta?</h2>
            <p>Öğrenci ve veli formu seçtiğiniz sınıfla açılır.</p>
            <div class="v-choose">
            <?php foreach ($groups as $g): ?>
                <a href="/departments/<?= (int)$g['area'] ?>?tab=students&amp;kayit=<?= (int)$g['id'] ?>">
                    <strong><?= $e($g['label']) ?></strong>
                    <span><?= $e(($oneSchool?'':$g['school'].' · ').$g['department']) ?></span>
                    <span aria-hidden="true">→</span>
                </a>
            <?php endforeach; ?>
            </div>
            <div class="form-actions"><button class="btn btn--outline" type="button" data-close-create>Vazgeç</button></div>
        </dialog>
    <?php endif; ?>
    <?php if ($isHome && !$groups): ?>
        <section class="v-setup v-box">
            <div><h2><?= $desk['schools']?'İlk sınıfı oluşturun':'Okulunuzu ekleyerek başlayın' ?></h2>
                <p>Okul ve sınıf bilgileri tamamlandığında öğrenci kaydı açabilir, ardından işletme görüşmelerini ve stajları takip edebilirsiniz.</p>
                <ol><li>Okulu ve eğitim dönemini ekleyin.</li><li>Program türünü, alanı ve sınıfı tanımlayın.</li><li>Öğrenciyi ve velisini aynı formda kaydedin.</li></ol>
                <a class="btn btn--primary" href="<?= $desk['schools']?$e($targetSchool):'/schools?yeni=okul' ?>"><?= $desk['schools']?'Okulu aç':'Okul ekle' ?></a>
            </div>
            <img src="/assets/atolye.webp" alt="" width="1122" height="1402">
        </section>
    <?php elseif ($isHome): ?>
        <section class="v-summary" aria-label="Yerleşim özeti">
            <div class="v-progress">
                <div class="v-dial" aria-hidden="true">
                    <svg viewBox="0 0 104 104"><circle cx="52" cy="52" r="44"/><?php if ($percent): ?><circle cx="52" cy="52" r="44" pathLength="100" stroke-dasharray="<?= $percent ?> 100" transform="rotate(-90 52 52)"/><?php endif; ?></svg>
                    <b><?= $desk['n']?'%'.$percent:'—' ?></b>
                </div>
                <div><span>Yerleşme oranı</span><strong><?= $desk['n']?$desk['placed'].' / '.$desk['n'].' öğrenci':'Kayıt bekleniyor' ?></strong></div>
            </div>
            <?php foreach ([['all','n','Toplam öğrenci','people'],['placed','placed','Staja yerleşen','briefcase'],['waiting','waiting','İşletme bekleyen','clock']] as [$filter,$key,$label,$icon]): ?>
                <a class="v-stat v-<?= $key ?>" href="<?= $e($listLink(['durum'=>$filter])) ?>">
                    <span class="v-chip"><i class="icon icon--<?= $icon ?>" aria-hidden="true"></i></span>
                    <span><?= $label ?></span><strong><?= $desk[$key] ?></strong><span class="v-arrow" aria-hidden="true">↗</span>
                </a>
            <?php endforeach; ?>
        </section>
    <?php else: ?>
        <section class="v-filters v-box">
            <form method="get" action="/ogrenciler">
                <label>Öğrenci ara<input class="input" name="q" type="search" placeholder="Ad, numara veya işletme" value="<?= $e($desk['q']) ?>" maxlength="90"></label>
                <label>Alan<select name="alan" class="input" data-office-area>
                    <option value="">Tüm alanlar</option>
                    <?php foreach ($desk['areas'] as $a): ?><option value="<?= (int)$a['id'] ?>" <?= $desk['dept']==$a['id']?'selected':'' ?>><?= $e(($oneSchool?'':$a['school'].' · ').$a['name']) ?></option><?php endforeach; ?>
                </select></label>
                <label>Sınıf<select name="sinif" class="input" data-office-class>
                    <option value="">Tüm sınıflar</option>
                    <?php foreach ($groups as $g): ?><option value="<?= (int)$g['id'] ?>" data-area="<?= (int)$g['area'] ?>" <?= $desk['class']==$g['id']?'selected':'' ?>><?= $e($g['label'].' · '.$g['department'].($oneSchool?'':' · '.$g['school'])) ?></option><?php endforeach; ?>
                </select></label>
                <input type="hidden" name="durum" value="<?= $e($desk['status']) ?>">
                <button class="btn btn--primary" type="submit">Filtrele</button>
            </form>
            <nav class="v-channels" aria-label="Yerleşim durumu">
                <?php foreach ([['all','n','Tümü'],['waiting','waiting','İşletme bekleyen'],['placed','placed','Yerleşen']] as [$kind,$key,$label]): ?>
                    <a href="<?= $e($listLink(['durum'=>$kind])) ?>" <?= $kind===$desk['status']?'aria-current="page"':'' ?>><?= $label ?> <b><?= $desk[$key] ?></b></a>
                <?php endforeach; ?>
                <?php if ($desk['q']!==''||$desk['dept']||$desk['class']||$desk['status']!=='all'): ?><a href="/ogrenciler" class="v-reset">Filtreleri temizle</a><?php endif; ?>
            </nav>
        </section>
    <?php endif; ?>
    <?php if (!$isHome || $groups): ?>
    <div class="<?= $isHome?'v-grid':'v-listing' ?>">
        <section class="v-box v-roster" aria-labelledby="roster-name">
            <header class="v-head">
                <h2 id="roster-name"><?= $isHome?'İşletme bekleyenler':'Öğrenci listesi' ?> <span class="v-count"><?= $desk['count'] ?></span></h2>
                <?php if ($isHome && $desk['count']): ?><a href="/ogrenciler?durum=waiting">Tümünü gör <span aria-hidden="true">→</span></a><?php endif; ?>
            </header>
            <?php if (!$desk['rows']): ?>
                <div class="v-zero">
                <?php if ($isHome && $desk['n']): ?><strong>Tüm aktif öğrenciler staja yerleşti.</strong><a href="/ogrenciler?durum=placed">Atamaları gör →</a>
                <?php elseif ($isHome): ?><p>İlk öğrenciyi kaydettiğinizde yerleşim durumu burada görünecek.</p>
                <?php else: ?><p>Bu filtrelere uygun öğrenci bulunamadı.</p><a href="/ogrenciler">Tüm öğrencilere dön</a><?php endif; ?>
                </div>
            <?php else: ?>
                <div class="v-row v-cols" aria-hidden="true"><span>Öğrenci</span><span>Sınıf ve alan</span><?php if (!$isHome): ?><span>İşletme</span><?php endif; ?><span>İşlem</span></div>
                <?php foreach ($desk['rows'] as $row): $url='/students/'.(int)$row['id']; ?>
                    <article class="v-row">
                        <div class="v-who">
                            <a href="<?= $url ?>"><?= $e($row['name']) ?></a>
                            <small>No. <?= $e($row['number']) ?><?= $oneSchool?'':' · '.$e($row['school']) ?></small>
                        </div>
                        <div><strong><?= $e($row['label']) ?></strong><small><?= $e($row['department']) ?></small></div>
                        <?php if (!$isHome): ?><div><?= $row['assignment']?$e($row['workplace']):'<span class="v-await">Atama bekliyor</span>' ?></div><?php endif; ?>
                        <div class="v-actions">
                            <a class="btn btn--nav" href="<?= $url ?>#assign" aria-label="<?= $e($row['name'].($row['assignment']?' stajını aç':' için işletme ata')) ?>"><?= $row['assignment']?'Stajı aç':'İşletme ata' ?></a>
                            <?php if (!$row['assignment']): ?><a href="<?= $url ?>#interviews" aria-label="<?= $e($row['name']) ?> için görüşmeler">Görüşmeler</a><?php endif; ?>
                        </div>
                    </article>
                <?php endforeach; ?>
                <?php if (!$isHome && $desk['last']>1): ?>
                    <nav class="v-paging" aria-label="Öğrenci sayfaları">
                        <?php if ($desk['page']>1): ?><a href="<?= $e($listLink(['sayfa'=>$desk['page']-1])) ?>">← Önceki</a><?php endif; ?>
                        <span><?= $desk['page'] ?> / <?= $desk['last'] ?></span>
                        <?php if ($desk['page']<$desk['last']): ?><a href="<?= $e($listLink(['sayfa'=>$desk['page']+1])) ?>">Sonraki →</a><?php endif; ?>
                    </nav>
                <?php endif; ?>
            <?php endif; ?>
        </section>
        <?php if ($isHome): ?>
        <aside class="v-stack" aria-label="Alanlar ve görüşmeler">
            <section class="v-box v-areas">
                <header class="v-head"><h2>Alanlara göre yerleşim</h2></header>
                <?php if (!$desk['areas']): ?><p class="v-zero">Öğrencisi olan alanlar burada listelenir.</p><?php endif; ?>
                <?php foreach ($desk['areas'] as $a): ?>
                    <a class="v-meter" href="<?= $e($listLink(['alan'=>$a['id']])) ?>">
                        <strong><?= $e(($oneSchool?'':$a['school'].' · ').$a['name']) ?></strong>
                        <span><?= (int)$a['filled'] ?> / <?= (int)$a['enrolled'] ?></span>
                        <progress aria-label="<?= $e($a['name']) ?> yerleşen öğrenci" value="<?= (int)$a['filled'] ?>" max="<?= (int)$a['enrolled'] ?>"></progress>
                    </a>
                <?php endforeach; ?>
            </section>
            <section class="v-box v-calls">
                <header class="v-head"><h2>İşletme görüşmeleri</h2></header>
                <?php if (!$desk['calls']): ?>
                    <div class="v-zero"><p>Takip bekleyen görüşme yok.</p><?php if ($desk['waiting']): ?><a href="/ogrenciler?durum=waiting">Görüşme için öğrenci seç →</a><?php endif; ?></div>
                <?php endif; ?>
                <?php foreach ($desk['calls'] as $i=>$call):
                    $positive=$call['status']==='positive';
                    $late=!$positive && $call['date']<$officeDay->format('Y-m-d');
                    if ($i===5): ?>
                        <details class="v-call-more"><summary>Diğer <?= count($desk['calls'])-5 ?> görüşmeyi göster</summary>
                    <?php endif; ?>
                    <a class="v-call" href="/students/<?= (int)$call['id'] ?>#interviews">
                        <span class="v-moment"><time datetime="<?= $e($call['date']) ?>"><?= $e($dateFmt($call['date'])) ?></time>
                            <span class="v-when <?= $positive?'v-positive':($late?'v-overdue':'') ?>"><?= $positive?'Olumlu görüşme':($late?'Sonuç bekliyor':'Planlandı') ?></span></span>
                        <strong><?= $e($call['name']) ?></strong><small><?= $e($call['workplace']) ?></small>
                    </a>
                <?php endforeach; ?>
                <?php if (count($desk['calls'])>5): ?></details><?php endif; ?>
            </section>
        </aside>
        <?php endif; ?>
    </div>
    <?php endif; ?>
</div>
