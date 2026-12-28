<?php
declare(strict_types=1);

namespace STS\Tracking;

use STS\Application;
use STS\Domain\{Problem, Validate};

final class QrAttendance
{
    public function __construct(private Application $app) {}

    public static function local(int $when, string $format = 'Y-m-d'): string
    {
        return (new \DateTimeImmutable('@'.$when))->setTimezone(new \DateTimeZone('Europe/Istanbul'))->format($format);
    }

    private function stations(array $actor): array
    {
        if (!in_array($actor['role'], ['admin','workplace'], true)) {
            return [];
        }
        $admin = $actor['role'] === 'admin';
        return $this->app->db->all(
            'SELECT w.id, w.name, s.name AS school, q.code, COALESCE(q.revision,0) AS revision
             FROM workplaces w JOIN schools s ON s.id=w.school_id
             LEFT JOIN qr_stations q ON q.workplace_id=w.id
             WHERE w.archived_at IS NULL AND s.archived_at IS NULL '
             . ($admin ? '' : ' AND EXISTS(SELECT 1 FROM workplace_users wu WHERE wu.workplace_id=w.id AND wu.user_id=?) ')
             . 'ORDER BY s.name,w.name', $admin ? [] : [(int)$actor['id']]
        );
    }

    public static function duration(int $seconds): string
    {
        $mins = intdiv(max(0,$seconds),60);
        if (!$mins) return '1 dakikadan kısa';
        return ($mins >= 60 ? intdiv($mins,60).' sa ' : '').($mins%60).' dk';
    }

    public function panel(array $actor, array $filters=[]): array
    {
        $this->app->access->requireRole($actor, ['admin','workplace','teacher','student']);
        $scoped = array_column($this->app->access->list($actor), null, 'id');
        $rows = [];
        $today = self::local($this->app->clock->now());
        $reviewOnly = ($filters['view'] ?? '')==='review';
        $page = max(1, min(100000, (int)($filters['page'] ?? 1)));
        $perPage = 20;
        $pending = $total = 0;
        if ($scoped) {
            $in = implode(',', array_map('intval',array_keys($scoped)));
            $scope = " FROM qr_days d JOIN internships i ON i.id=d.internship_id AND i.workplace_id=d.workplace_id
                WHERE d.internship_id IN ($in)";
            $review = "d.decision='pending' AND (d.exited_at IS NOT NULL OR d.day<?)";
            $counts = $this->app->db->one("SELECT count(*) AS n, sum($review) AS pending".$scope,[$today]);
            $pending = (int)$counts['pending'];
            $total = $reviewOnly ? $pending : (int)$counts['n'];
            $page = min($page,max(1,(int)ceil($total/$perPage)));
            $offset = ($page-1)*$perPage;
            $history = $this->app->db->all('SELECT d.*'.$scope.($reviewOnly ? ' AND '.$review : '')
                ." ORDER BY d.entered_at DESC,d.id DESC LIMIT $perPage OFFSET $offset",$reviewOnly ? [$today] : []);
            foreach ($history as $row) {
                $i = $scoped[$row['internship_id']];
                $rows[] = $row + ['workplace'=>$i['workplace_name'], 'student'=>$i['student_name']];
            }
        }
        return ['stations'=>$this->stations($actor),'days'=>$rows,'today'=>$today,
            'reviewOnly'=>$reviewOnly,'pending'=>$pending,'page'=>$page,'more'=>$page*$perPage<$total];
    }

    public function station(array $actor, array $form): string
    {
        $this->app->access->requireRole($actor, ['admin']);
        $id = Validate::id($form['workplace_id'] ?? '');
        $mode = $form['mode'] ?? '';
        return $this->app->db->transaction(function () use ($actor,$id,$mode,$form) {
            $old = array_column($this->stations($actor), null, 'id')[$id]
                ?? throw new Problem('İşletme aktif değil.',409);
            $eligible = $old['code'] ? ['rotate','disable'] : ['issue'];
            if (!in_array($mode, $eligible, true) || (string)$old['revision'] !== ($form['revision'] ?? null)) {
                throw new Problem('İşletme kodu değişmiş. Güncel kodu kontrol edin.',409);
            }
            $code = $mode==='disable' ? null : bin2hex(random_bytes(20));
            $this->app->db->execute('INSERT INTO qr_stations(workplace_id,code,updated_at) VALUES (?,?,?)
                ON CONFLICT(workplace_id) DO UPDATE SET code=excluded.code,revision=revision+1,updated_at=excluded.updated_at',
                [$id,$code,$this->app->clock->now()]);
            $this->app->audit->record((int)$actor['id'],'qr_'.$mode,'workplace',$id);
            return match ($mode) {
                'issue'=>'QR kod hazır. İşletmeye asmak için yazdırabilirsiniz.',
                'disable'=>'QR kod kapatıldı. Mevcut kayıtlar korundu.',
                default=>'Önceki kod artık geçersiz. Yeni kodu yazdırın.',
            };
        });
    }

    private function proposal(array $actor, string $code, int $now): array
    {
        $this->app->access->requireRole($actor,['student']);
        $id = $this->app->db->one('SELECT workplace_id FROM qr_stations WHERE code=?',[$code])['workplace_id'] ?? null;
        if (!$id) throw new Problem('Bu kod artık geçerli değil. İşletmeden yeni kodu isteyin.');
        $day = self::local($now);
        $list = $this->app->access->list($actor,['workplace_id'=>$id,'internship_status'=>'active']);
        $allowed = array_values(array_filter($list,static fn($i)=>
            $day >= max($i['start_date'],$i['term_start']) && $day <= min($i['end_date'],$i['term_end'])));
        if (count($allowed)!==1) throw new Problem('Bugün bu işletmede size ait tek bir aktif staj bulunamadı. Öğretmeninize danışın.');
        $iid = (int)$allowed[0]['id'];
        $place = $this->app->access->internship($actor,$iid,true);
        if ($this->app->db->one('SELECT id FROM attendance WHERE internship_id=? AND date=?',[$iid,$day])) {
            throw new Problem('Bugünün yoklaması zaten kaydedilmiş. Düzeltme için yetkiliye başvurun.',409);
        }
        $old = $this->app->db->one('SELECT * FROM qr_days WHERE internship_id=? AND day=?',[$iid,$day]);
        if ($old && ($old['decision']!=='pending' || $old['exited_at']!==null || (int)$old['workplace_id']!==(int)$id)) {
            throw new Problem('Bugün için yeni bir işlem yapılamaz. QR yoklama kayıtlarınızı kontrol edin.',409);
        }
        if ($old && $now - (int)$old['entered_at'] < 30) {
            throw new Problem('Girişiniz az önce kaydedildi. Çıkış saatinde kodu yeniden okutun.',409);
        }
        return ['iid'=>$iid,'wid'=>(int)$id,'day'=>$day,'action'=>$old ? 'exit':'entry',
            'name'=>$place['workplace_name'],'arrival'=>$old['entered_at'] ?? null];
    }

    public function preview(array $actor, string $code): array
    {
        $now = $this->app->clock->now();
        $preview = $this->proposal($actor,$code,$now);
        $nonce = bin2hex(random_bytes(20));
        $_SESSION['qr_claim'] = ['nonce'=>$nonce,'user'=>(int)$actor['id'],'code'=>$code,
            'expires'=>$now+120,'proposed'=>$preview];
        return $preview + ['nonce'=>$nonce,'now'=>$now];
    }

    public function confirm(array $actor, array $form): string
    {
        $this->app->access->requireRole($actor,['student']);
        $claim = $_SESSION['qr_claim'] ?? null;
        if (!$claim || $claim['user']!==(int)$actor['id'] || !is_string($form['nonce'] ?? null)
            || !hash_equals($claim['nonce'],$form['nonce'])) {
            throw new Problem('Bu onay geçerli değil. Kodu yeniden okutun.',409);
        }
        unset($_SESSION['qr_claim']);
        return $this->app->db->transaction(function () use ($actor,$claim) {
            $now = $this->app->clock->now();
            if ($now >= $claim['expires']) throw new Problem('Onay süresi geçti. Kodu yeniden okutun.',409);
            $p = $this->proposal($actor,$claim['code'],$now);
            if ($p !== $claim['proposed']) throw new Problem('Kayıt değişti. Kodu yeniden okutun.',409);
            $entry = $p['action']==='entry';
            if ($entry) {
                $this->app->db->insert('INSERT INTO qr_days(internship_id,workplace_id,day,entered_at) VALUES(?,?,?,?)',
                    [$p['iid'],$p['wid'],$p['day'],$now]);
            } else {
                $changed = $this->app->db->execute("UPDATE qr_days SET exited_at=? WHERE internship_id=? AND day=? AND exited_at IS NULL AND decision='pending'",
                    [$now,$p['iid'],$p['day']]);
                if ($changed!==1) throw new Problem('Çıkış zaten kaydedilmiş.',409);
            }
            $this->app->audit->record((int)$actor['id'],'qr_'.$p['action'],'internship',$p['iid'],[],['date'=>$p['day']]);
            return $entry ? 'Girişiniz kaydedildi. Çıkarken aynı kodu yeniden okutun.' : 'Çıkışınız kaydedildi. Yetkili onayı bekleniyor.';
        });
    }

    public function review(array $actor, array $form): string
    {
        $this->app->access->requireRole($actor,['admin','workplace']);
        $id = Validate::id($form['day_id'] ?? '');
        $decision = $form['decision'] ?? '';
        if (!in_array($decision,['approved','rejected'],true)) throw new Problem('Karar seçin.');
        return $this->app->db->transaction(function () use ($actor,$decision,$id) {
            $db = $this->app->db;
            $d = $db->one('SELECT * FROM qr_days WHERE id=?',[$id]) ?? throw new Problem('Kayıt bulunamadı.',404);
            $iid = (int)$d['internship_id'];
            $i = $this->app->access->internship($actor,$iid,true);
            $closeMissing = $decision==='rejected' && $d['day'] < self::local($this->app->clock->now());
            if ((int)$i['workplace_id']!==(int)$d['workplace_id'] || $d['decision']!=='pending' || (!$d['exited_at'] && !$closeMissing)) {
                throw new Problem('Yalnızca tamamlanmış ve bekleyen işlemleri inceleyebilirsiniz.',409);
            }
            $attendance = null;
            if ($decision==='approved') {
                if ($db->one('SELECT id FROM attendance WHERE internship_id=? AND date=?',[$iid,$d['day']])) {
                    throw new Problem('O gün için yoklama var. Mevcut kayda dokunulmadı.',409);
                }
                $attendance = $this->app->tracking->saveAttendance($actor,$iid,[
                    'date'=>$d['day'],'status'=>'present','note'=>'QR giriş ve çıkışı yetkili tarafından onaylandı.',
                ]);
            }
            $db->execute('UPDATE qr_days SET decision=?,reviewed_by=?,reviewed_at=?,attendance_id=? WHERE id=?',
                [$decision,(int)$actor['id'],$this->app->clock->now(),$attendance,$id]);
            $this->app->audit->record((int)$actor['id'],'qr_'.$decision,'internship',$iid,[],['date'=>$d['day']]);
            return $attendance ? 'Onaylandı. Yoklamaya “Geldi” olarak işlendi.' : 'Talep reddedildi. Yoklama değiştirilmedi.';
        });
    }
}
