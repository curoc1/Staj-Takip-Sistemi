<?php
declare(strict_types=1);
namespace STS\School;

use STS\Application;
use STS\Domain\Problem;

/** The school office's list uses exactly the active population of SchoolRepository::globalStats. */
final class PlacementDesk
{
    private const POPULATION = <<<'SQL'
        FROM students s
        JOIN users u ON u.id=s.user_id
        JOIN school_classes c ON c.id=s.class_id
        JOIN departments d ON d.id=s.department_id
        JOIN schools sch ON sch.id=s.school_id
        LEFT JOIN class_categories cat ON cat.id=c.category_id
        LEFT JOIN internships a ON a.id=(
            SELECT ai.id FROM internships ai
            JOIN terms at ON at.id=ai.term_id
            JOIN workplaces aw ON aw.id=ai.workplace_id
            WHERE ai.student_id=s.id AND ai.status='active' AND ai.archived_at IS NULL
              AND at.archived_at IS NULL AND aw.archived_at IS NULL
            ORDER BY ai.start_date DESC, ai.id DESC LIMIT 1
        )
        LEFT JOIN workplaces w ON w.id=a.workplace_id
        WHERE u.active=1 AND u.archived_at IS NULL AND c.archived_at IS NULL
          AND d.archived_at IS NULL AND sch.archived_at IS NULL
        SQL;

    public function __construct(private Application $app) {}

    public static function fold(string $s): string
    {
        $s = strtr($s,['Ç'=>'c','ç'=>'c','Ğ'=>'g','ğ'=>'g','ı'=>'i','İ'=>'i','Ö'=>'o','ö'=>'o','Ş'=>'s','ş'=>'s','Ü'=>'u','ü'=>'u']);
        return trim((string)preg_replace('/[^\p{L}\p{N}]+/u',' ',strtolower($s)));
    }

    private static function label(string $name, ?string $program): string
    {
        $name=trim($name);
        $program=trim((string)$program);
        return $program==='' || preg_match('/(?:^|\s)'.preg_quote($program,'/').'$/iu',$name)
            ? $name : $name.' '.$program;
    }

    public function view(array $actor,array $filters,bool $home=false,bool $lookup=false): array
    {
        $this->app->access->requireRole($actor,['admin']);
        $db = $this->app->db;
        $pick = static fn($k) => is_string($filters[$k]??null) ? trim($filters[$k]) : '';
        $num = static fn($k) => ctype_digit($pick($k)) ? (int)$pick($k) : 0;
        $q = $home ? '' : $pick('q');
        if (strlen($q)>300) throw new Problem('Daha kısa bir arama yazın.');
        $status = $home ? 'waiting' : (in_array($pick('durum'),['placed','waiting'],true) ? $pick('durum') : 'all');
        $dept = $home ? 0 : $num('alan');
        $class = $home ? 0 : $num('sinif');
        $where = self::POPULATION;
        $args=[];
        if ($dept) { $where.=' AND d.id=?'; $args[]=$dept; }
        if ($class) { $where.=' AND c.id=?'; $args[]=$class; }
        if ($q!=='') {
            $db->pdo->sqliteCreateFunction('sts_fold',[self::class,'fold'],1);
            $folded = self::fold($q);
            // "12/B" must match the class itself, not the B in Bilişim or the school name.
            $hasClass = preg_match('/(?:^| )((?:9|1[0-2])) *([a-z])(?= |$)/',$folded,$parts);
            if ($hasClass) {
                $where.=" AND instr(' '||sts_fold(c.name)||' ',?)>0";
                $args[]=' '.$parts[1].' '.$parts[2].' ';
                $folded=str_replace($parts[0],' ',$folded);
            }
            $words = array_slice(array_filter(explode(' ',$folded),'strlen'),0,12);
            if (!$words && !$hasClass) $where.=' AND 0';
            foreach ($words as $word) {
                $where.=" AND instr(sts_fold(s.full_name||' '||s.student_no||' '||c.name||' '||coalesce(cat.name,'')||' '||d.name||' '||sch.name||' '||coalesce(w.name,'')),?)>0";
                $args[]=$word;
            }
        }
        $totals=$db->one("SELECT count(*) AS n,count(a.id) AS placed ".$where,$args);
        $n=(int)$totals['n'];
        $placed=(int)$totals['placed'];
        $waiting=$n-$placed;
        $count=match($status){'placed'=>$placed,'waiting'=>$waiting,default=>$n};
        $pageSize=$home || $lookup ? 5 : 20;
        $last=max(1,(int)ceil($count/$pageSize));
        $page=$home || $lookup ? 1 : min($last,max(1,$num('sayfa')));
        $offset=($page-1)*$pageSize;
        $where.=match($status){'placed'=>' AND a.id IS NOT NULL','waiting'=>' AND a.id IS NULL',default=>''};
        $rows=$db->all("SELECT s.id,s.student_no AS number,s.full_name AS name,d.name AS department,
            c.name AS class,cat.name AS program,sch.name AS school,w.name AS workplace,a.id AS assignment "
            .$where." ORDER BY (a.id IS NOT NULL), s.full_name COLLATE NOCASE, s.id LIMIT $pageSize OFFSET $offset",$args);
        foreach ($rows as $i=>$row) $rows[$i]['label']=self::label($row['class'],$row['program']);
        $data=compact('n','placed','waiting','rows','count','status','q','dept','class','page','last','offset');
        if ($lookup) return $data;
        $data['calls']=[];
        if ($home) {
            $data['calls']=$db->all("SELECT s.id, s.full_name AS name, iw.name AS workplace, iv.date, iv.status "
                ."FROM workplace_interviews iv JOIN (SELECT s.id,s.full_name,s.school_id,s.department_id "
                .self::POPULATION." AND a.id IS NULL AND cat.archived_at IS NULL) s ON s.id=iv.student_id
                  JOIN workplaces iw ON iw.id=iv.workplace_id AND iw.school_id=s.school_id
                    AND (iw.department_id=s.department_id OR iw.department_id IS NULL)
                 WHERE iw.archived_at IS NULL AND iv.archived_at IS NULL AND iv.status IN ('pending','positive')
                 ORDER BY iv.date ASC,iv.id ASC");
        }
        $data['areas']=$db->all("SELECT d.id, d.name, sch.name AS school,count(*) AS enrolled,count(a.id) AS filled "
            .self::POPULATION." GROUP BY d.id ORDER BY enrolled-filled DESC, d.name");
        $data['schools']=$db->all("SELECT id,name FROM schools WHERE archived_at IS NULL ORDER BY name");
        $data['groups']=$db->all("SELECT c.id,c.name,cat.name AS program,d.id AS area,d.name AS department,sch.name AS school
            FROM school_classes c JOIN departments d ON c.department_id=d.id JOIN schools sch ON sch.id=d.school_id
            LEFT JOIN class_categories cat ON cat.id=c.category_id
            WHERE c.archived_at IS NULL AND d.archived_at IS NULL AND sch.archived_at IS NULL
            ORDER BY sch.name,d.name,c.name,cat.name");
        foreach ($data['groups'] as $i=>$g) $data['groups'][$i]['label']=self::label($g['name'],$g['program']);
        return $data;
    }
}
