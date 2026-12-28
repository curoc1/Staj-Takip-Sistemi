<?php
declare(strict_types=1);
namespace STS\Tests;

require_once __DIR__.'/interviews.php';

use STS\Domain\Problem;
use STS\School\{InterviewService,PlacementDesk};

function runPlacementDeskSuite(): array
{
    $suite=new SuiteRunner('placement desk');
    $suite->add('The first admin sees no invented counts or hidden sample records',static function():void {
        $env=new TestEnv();
        try {
            $model=(new PlacementDesk($env->app))->view($env->admin,[],true);
            foreach (['schools','rows','areas','groups','calls'] as $field) Assert::same([], $model[$field]);
            foreach (['n','waiting','placed'] as $field) Assert::same(0, $model[$field]);
        } finally {$env->cleanup();}
    });
    $suite->add('School search folds Turkish and keeps class identifiers together',static function():void {
        $env=new TestEnv();
        try {
            $f=interviewFixture($env);
            $school=$env->app->school;
            $admin=$env->admin;
            $class=$school->createClass($admin,$f['departmentId'],['name'=>'12/B ATP','category_id'=>$f['categoryId']]);
            $st=$school->createStudentWithGuardian($admin,[
                'class_id'=>$class,'full_name'=>'Işıl Şahin','student_no'=>'203','email'=>'isil@example.test',
                'guardian_full_name'=>'Aylin Şahin','guardian_phone'=>'5301010843'
            ]);
            $desk=new PlacementDesk($env->app);
            foreach (['isIl sahin','203','12/B','12b','12 b','BİLİŞİM 12/B'] as $query) {
                $model=$desk->view($admin,['q'=>$query],false,true);
                Assert::same(1,$model['count'],$query);
                Assert::same((int)$st['student_id'], (int)$model['rows'][0]['id']);
                Assert::same('12/B ATP',$model['rows'][0]['label']);
            }
            Assert::same(2,$desk->view($admin,['q'=>'bilisim'])['count']);
            Assert::same(0,$desk->view($admin,['q'=>'12/B','sinif'=>(string)$f['classId']])['count']);
            Assert::same(1,$desk->view($admin,['sinif'=>(string)$class,'sayfa'=>'100'])['page']);
        } finally {$env->cleanup();}
    });
    $suite->add('Follow-up is independent of placement and disappears after assignment',static function():void {
        $env=new TestEnv(strtotime('2026-10-27 21:00:00 UTC'));
        try {
            $f=interviewFixture($env);
            $app=$env->app; $a=$env->admin;
            $id=$f['student']['student_id'];
            $desk=new PlacementDesk($app);
            (new InterviewService($app))->save($a,$id,interviewForm($f)+['status'=>'positive']);
            $m=$desk->view($a,[],true);
            Assert::same('positive',$m['calls'][0]['status']);
            Assert::same(1,$m['waiting']);
            Assert::same(0,$m['placed']);
            $t=$app->school->createTeacher($a,$f['schoolId'],['full_name'=>'Deniz Topal','email'=>'teacher2@example.test']);
            $term=$app->school->createTerm($a,$f['schoolId'],['name'=>'2026–27','start_date'=>'2026-09-01','end_date'=>'2027-06-30']);
            $app->school->assignInternship($a,['student_id'=>$id,'teacher_id'=>$t['teacher_id'],'workplace_id'=>$f['workplaceId'],'term_id'=>$term,'start_date'=>'2026-10-28','end_date'=>'2027-06-30']);
            $m=$desk->view($a,[],true);
            Assert::same([],$m['calls']);
            Assert::same([],$m['rows']);
            Assert::same(0,$m['waiting']);
            Assert::same(1,$m['placed']);
            Assert::same(1,$desk->view($a,['q'=>'isletme','durum'=>'placed'])['count']);
        } finally {$env->cleanup();}
    });
    $suite->add('Non-admin roles cannot search the school roll',static function():void {
        $env=new TestEnv();
        try {
            $desk=new PlacementDesk($env->app);
            foreach (['student','guardian','teacher','official'] as $role) {
                $actor=array_replace($env->admin,['role'=>$role]);
                Assert::throws(Problem::class,fn()=>$desk->view($actor,['q'=>'123'],false,true));
                Assert::throws(Problem::class,fn()=>$desk->view($actor,[],true));
            }
        } finally {$env->cleanup();}
    });
    return $suite->run();
}
