<?php
use STS\Tracking\QrAttendance;
$isStudent = $actor['role'] === 'student';
$manager = in_array($actor['role'], ['admin','workplace'],true);
$clock = static fn($ts) => $ts ? QrAttendance::local((int)$ts,'H:i:s') : '—';
$pageLink = static fn(int $n)=>'/qr?'.http_build_query(['page'=>$n]+($reviewOnly?['view'=>'review']:[])).'#qr-history';
?>
<div class="qr-workspace" data-qr-panel>
    <header class="page-head">
        <div>
            <h1 class="page-head__title">QR Yoklama</h1>
            <p class="page-head__sub"><?= $e($dateFmt($today)) ?> · Türkiye saati</p>
        </div>
        <?php if ($manager): ?><div class="qr-actions">
            <a href="#qr-codes" class="btn btn--outline">İşletme kodları</a>
            <?php if ($pending): ?><a href="/qr?view=review#qr-history" class="btn btn--primary"><?= $pending ?> kaydı incele</a><?php endif; ?>
        </div><?php endif; ?>
    </header>
    <?php if ($isStudent && $proposal): $arrive = $proposal['action']==='entry'; ?>
        <section class="panel qr-focus">
            <p class="qr-key"><?= $arrive?'İşletmeye giriş':'İşletmeden çıkış' ?></p>
            <h2 class="panel__title"><?= $e($proposal['name']) ?></h2>
            <p><?= $arrive?'İşletmeye ulaştıysanız girişinizi onaylayın.':'Giriş saatiniz '.$e($clock($proposal['arrival'])).'. Geçen süre '.QrAttendance::duration($proposal['now']-$proposal['arrival']).'. Bugün yalnızca bir çıkış kaydedebilirsiniz.' ?></p>
            <p>Onayladığınız anın saati kaydedilir. İki dakika içinde onaylamazsanız kodu tekrar okutun.</p>
            <form action="/qr/confirm" method="post" class="qr-actions">
                <?= $csrfField ?>
                <input type="hidden" name="nonce" value="<?= $e($proposal['nonce']) ?>">
                <button type="submit" class="btn btn--primary"><?= $arrive?'Girişimi onayla':'Çıkışımı onayla' ?></button>
                <a class="btn btn--outline" href="/qr">Vazgeç</a>
            </form>
        </section>
    <?php elseif ($isStudent): ?>
        <section class="panel qr-focus">
            <h2 class="panel__title">İşletme kodunu okut</h2>
            <p>Geldiğinde ve ayrılırken aynı kodu okut. İşletme adını ve işlemi kontrol edip onayla.</p>
            <button type="button" data-qr-start class="btn btn--primary">Kamerayı aç</button>
            <video muted playsinline data-qr-feed hidden></video>
            <button type="button" data-qr-stop class="btn btn--outline" hidden>Kamerayı kapat</button>
            <p role="status" data-qr-hint>Telefonunun kendi kamerasıyla da okutabilirsin. Görüntüler cihazında kalır.</p>
        </section>
    <?php endif; ?>
    <section id="qr-history" class="panel qr-history">
        <h2 class="panel__title"><?= $isStudent?'Giriş ve çıkışlarım':'Giriş ve çıkışlar' ?></h2>
        <p><?= $manager ? 'Saatleri kontrol edin. Onayladığınız gün yoklamaya “Geldi” olarak işlenir.' : 'Giriş ve çıkış kaydedildikten sonra yetkili onayı gerekir.' ?></p>
        <?php if ($manager): ?>
            <div class="qr-actions">
                <a class="btn <?= $reviewOnly?'btn--outline':'btn--primary' ?>" href="/qr#qr-history">Tümü</a>
                <a class="btn <?= $reviewOnly?'btn--primary':'btn--outline' ?>" href="/qr?view=review#qr-history">İncelenecekler (<?= $pending ?>)</a>
            </div>
        <?php endif; ?>
        <?php if (!$days): ?><p class="qr-blank"><?= $reviewOnly?'İncelenecek kayıt yok.':'Henüz giriş kaydı yok.' ?></p><?php endif; ?>
        <?php foreach ($days as $day):
            $ready = $day['exited_at'] && $day['decision']==='pending';
            $missing = !$day['exited_at'] && $day['decision']==='pending' && $day['day']<$today;
            [$state,$label] = match($day['decision']){
                'approved'=>['done','Onaylandı'], 'rejected'=>['rejected',$day['exited_at']?'Reddedildi':'Eksik çıkış kapatıldı'],
                default=>$ready ? ['review','Onay bekliyor'] : ['open',$day['day']===$today?'Çıkış bekleniyor':'Çıkış eksik'],
            };
        ?>
        <article class="qr-event">
            <div>
                <strong><?= $e($isStudent ? $day['workplace'] : $day['student']) ?></strong>
                <p><?= $e($dateFmt($day['day'])) ?><?= $isStudent?'':' · '.$e($day['workplace']) ?></p>
            </div>
            <div class="qr-times">
                <div>Giriş<strong><?= $e($clock($day['entered_at'])) ?></strong></div>
                <div>Çıkış<strong><?= $e($clock($day['exited_at'])) ?></strong></div>
                <?php if ($day['exited_at']): ?><div>Süre<strong><?= $e(QrAttendance::duration($day['exited_at']-$day['entered_at'])) ?></strong></div><?php endif; ?>
            </div>
            <span class="qr-state" data-state="<?= $state ?>"><?= $label ?></span>
            <?php if (($ready || $missing) && $manager): ?>
                <form action="/qr/review" method="post" class="qr-actions">
                    <?= $csrfField ?>
                    <input type="hidden" name="day_id" value="<?= (int)$day['id'] ?>">
                    <?php if ($ready): ?><button class="btn btn--primary" type="submit" name="decision" value="approved">Geldi olarak onayla</button><?php endif; ?>
                    <button class="btn btn--outline" name="decision" value="rejected" <?= $confirmAction($day['student'],$missing?'Eksik çıkış kapatılacak. Yoklama değişmeyecek.':'Bu talep reddedilecek. Yoklama değişmeyecek.') ?>><?= $missing?'Kaydı kapat':'Reddet' ?></button>
                </form>
            <?php endif; ?>
        </article>
        <?php endforeach; ?>
        <?php if ($more || $page>1): ?><nav class="qr-actions" aria-label="Yoklama sayfaları">
            <?php if ($page>1): ?><a class="btn btn--outline" href="<?= $e($pageLink($page-1)) ?>">Önceki</a><?php endif; ?>
            <span><?= $page ?>. sayfa</span>
            <?php if ($more): ?><a class="btn btn--outline" href="<?= $e($pageLink($page+1)) ?>">Sonraki</a><?php endif; ?>
        </nav><?php endif; ?>
    </section>
    <?php if ($manager): ?>
    <section id="qr-codes" class="panel qr-stations">
        <h2 class="panel__title">İşletme kodları</h2>
        <p>Her kod tek bir işletmeye aittir. Yazdırıp girişe asın. Kod tek başına yoklama oluşturmaz.</p>
        <?php if (!$stations): ?><p class="qr-blank">Aktif işletme bulunamadı.</p><?php endif; ?>
        <div class="qr-grid">
        <?php foreach ($stations as $station): $active=(bool)$station['code']; ?>
            <article class="qr-site" data-station="<?= (int)$station['id'] ?>">
                <div class="qr-identity"><h3><?= $e($station['name']) ?></h3><p><?= $e($station['school']) ?></p></div>
                <?php if ($active): ?>
                    <canvas data-qr-label="<?= $e($station['code']) ?>" role="img" aria-label="<?= $e($station['name']) ?> giriş ve çıkış kodu"></canvas>
                    <p class="qr-only-print">Staj Takip Sistemi · QR Yoklama</p>
                    <p class="qr-only-print">Girişte ve çıkışta kodu okutun. Öğrenci hesabınızla işlemi onaylayın.</p>
                    <button data-qr-print class="btn btn--primary" type="button" disabled>Kodu yazdır</button>
                <?php endif; ?>
                <?php if ($actor['role']==='admin'): ?>
                    <form method="post" action="/qr/station" class="qr-actions">
                        <?= $csrfField ?>
                        <input type="hidden" name="workplace_id" value="<?= (int)$station['id'] ?>">
                        <input type="hidden" name="revision" value="<?= (int)$station['revision'] ?>">
                        <?php if ($active): ?>
                            <button class="btn btn--outline" name="mode" value="rotate" <?= $confirmAction($station['name'],'Eski baskı geçersiz olacak. Yeni kodu yazdırın.') ?>>Kodu yenile</button>
                            <button class="btn btn--outline" name="mode" value="disable" <?= $confirmAction($station['name'],'Bu kodla yeni giriş ve çıkış alınamayacak.') ?>>Kodu kapat</button>
                        <?php else: ?>
                            <button type="submit" class="btn btn--primary" name="mode" value="issue">QR kod oluştur</button>
                        <?php endif; ?>
                    </form>
                <?php elseif (!$active): ?>
                    <p>Okul yöneticisi henüz bir kod açmadı.</p>
                <?php endif; ?>
            </article>
        <?php endforeach; ?>
        </div>
    </section>
    <?php endif; ?>
</div>
