<?php
declare(strict_types=1);

namespace STS\Tests;

require_once __DIR__.'/tracking_and_security.php';
use STS\Tracking\QrAttendance;

function runQrSuite(): array
{
    $suite = new SuiteRunner('qr_attendance');
    $withSite = static function (callable $check): void {
        $env = new TestEnv(strtotime('2026-11-10 08:00:00 Europe/Istanbul'));
        try {
            $f = buildTrackingFixture($env);
            $qr = new QrAttendance($env->app);
            $f['issue'] = ['workplace_id'=>$f['workplace_id'],'mode'=>'issue','revision'=>'0'];
            $qr->station($f['admin'],$f['issue']);
            $f['code'] = $qr->panel($f['official'])['stations'][0]['code'];
            $check($env,$qr,$f);
        } finally {
            unset($_SESSION['qr_claim']);
            $env->cleanup();
        }
    };
    $suite->add('Single-use student confirmation, role boundaries, expiry, rotation and wrong day',static fn()=>$withSite(
        static function ($env,$qr,$f) {
            $s = $f['student'];
            $c = $f['code'];
            Assert::problem(fn()=>$qr->station($f['official'],$f['issue']),403);
            Assert::problem(fn()=>$qr->panel($f['guardian']),403);
            Assert::problem(fn()=>$qr->preview($f['teacher'],$c),403);
            $p = $qr->preview($s,$c);
            $env->clock->advance(121);
            Assert::problem(fn()=>$qr->confirm($s,$p),409);
            $env->clock->set(strtotime('2026-11-10 23:59:50 Europe/Istanbul'));
            $p = $qr->preview($s,$c);
            $env->clock->advance(20);
            Assert::problem(fn()=>$qr->confirm($s,$p),409);
            $p = $qr->preview($s,$c);
            Assert::same('2026-11-11',$p['day']);
            $qr->station($f['admin'],['mode'=>'rotate','revision'=>'1','workplace_id'=>$f['workplace_id']]);
            Assert::problem(fn()=>$qr->confirm($s,$p),422);
            Assert::same([], $qr->panel($s)['days']);
        }));
    $suite->add('An incomplete day cannot be approved and can be closed only after midnight',static fn()=>$withSite(
        static function ($env,$qr,$f) {
            $s = $f['student'];
            $p = $qr->preview($s,$f['code']);
            $qr->confirm($s,$p);
            Assert::problem(fn()=>$qr->confirm($s,$p),409);
            Assert::problem(fn()=>$qr->preview($s,$f['code']),409);
            $d = $qr->panel($s)['days'][0]['id'];
            $reject = ['day_id'=>$d,'decision'=>'rejected'];
            Assert::problem(fn()=>$qr->review($f['official'],$reject),409);
            $env->clock->advance(86400);
            Assert::same(1,$qr->panel($f['official'],['view'=>'review'])['pending']);
            Assert::problem(fn()=>$qr->review($f['official'],['day_id'=>$d,'decision'=>'approved']),409);
            $qr->review($f['official'],$reject);
            Assert::same('rejected',$qr->panel($s)['days'][0]['decision']);
            Assert::same([], $env->app->db->all('SELECT id FROM attendance'));
        }));
    $suite->add('Manual absence entered between scans and review cannot be overwritten',static fn()=>$withSite(
        static function ($env,$qr,$f) {
            $s = $f['student'];
            $p = $qr->preview($s,$f['code']);
            $qr->confirm($s,$p);
            $env->clock->advance(7*3600);
            $qr->confirm($s,$qr->preview($s,$f['code']));
            $d = $qr->panel($s)['days'][0]['id'];
            $approve = ['day_id'=>$d,'decision'=>'approved'];
            Assert::problem(fn()=>$qr->review($s,$approve),403);
            Assert::problem(fn()=>$qr->review($f['teacher'],$approve),403);
            $env->app->tracking->saveAttendance($f['official'],$f['internship_id'],['date'=>$p['day'],'status'=>'absent','note'=>'Manuel']);
            Assert::problem(fn()=>$qr->review($f['admin'],$approve),409);
            Assert::same([['status'=>'absent','note'=>'Manuel']],$env->app->db->all('SELECT status,note FROM attendance'));
            Assert::same('pending',$qr->panel($s)['days'][0]['decision']);
        }));
    $suite->add('Istanbul date boundary, single approval, no lost days when paginating',static fn()=>$withSite(
        static function ($env,$qr,$f) {
            $s = $f['student'];
            $env->clock->set(strtotime('2026-11-11 00:01:00 Europe/Istanbul'));
            $qr->confirm($s,$qr->preview($s,$f['code']));
            $env->clock->advance(3600);
            $qr->confirm($s,$qr->preview($s,$f['code']));
            $form = ['decision'=>'approved','day_id'=>$qr->panel($s)['days'][0]['id']];
            $qr->review($f['official'],$form);
            Assert::problem(fn()=>$qr->review($f['admin'],$form),409);
            Assert::same([['date'=>'2026-11-11','status'=>'present']],$env->app->db->all('SELECT date,status FROM attendance'));
            for ($i=1;$i<=22;$i++) {
                $env->clock->advance(86400);
                $qr->confirm($s,$qr->preview($s,$f['code']));
            }
            $a = $qr->panel($f['admin']);
            $b = $qr->panel($f['admin'],['page'=>2]);
            Assert::same(20,count($a['days']));
            Assert::same(3,count($b['days']));
            Assert::same(21,$a['pending']);
            Assert::same(23,count(array_unique(array_column(array_merge($a['days'],$b['days']),'id'))));
        }));
    return $suite->run();
}

if (PHP_SAPI==='cli' && realpath($_SERVER['SCRIPT_FILENAME']??'')===__FILE__) {
    $res = runQrSuite();
    exit($res['failed']>0 ? 1 : 0);
}
