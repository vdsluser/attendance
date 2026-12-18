<?php
// CLI only. Run against a disposable, socket-only MariaDB with synthetic data.
namespace AttendanceBench;
use Rhymix\Framework\DB;
use Rhymix\Framework\Config;
use BaseObject;
if (PHP_SAPI !== 'cli') exit;
require 'common/autoload.php';
$socket = getenv('BENCH_SOCKET');
if (!$socket || !preg_match('~^/tmp/attbench\.[A-Za-z0-9]+/db.sock$~D', $socket)
    || filetype($socket) !== 'socket') exit(2);
Config::set('db', ['master'=>['host'=>'localhost;unix_socket='.$socket,'database'=>'attendance_bench',
    'user'=>'root','pass'=>'','prefix'=>'test_','engine'=>'InnoDB','charset'=>'utf8mb4']]);
function db() {
    $db = DB::getInstance();
    static $checked = false;
    if (!$checked) {
        $r = $db->query('SELECT DATABASE(), @@socket')->fetchAll(\PDO::FETCH_NUM);
        if ($r !== [['attendance_bench', getenv('BENCH_SOCKET')]]) exit(3);
        $checked = true;
    }
    return $db;
}
// Keep the actual controller and transaction manager. Replace unrelated services.
class attendance {
    function makeObject($code=0,$msg='success') { return new BaseObject($code,$msg); }
}
class ModuleHandler { static function triggerCall(...$args) {} }
class Context { static function get($key) { return (object)['member_srl'=>$GLOBALS['id']]; } }
function date($format,$time=null) {
    return $time === null ? \date($format, strtotime($GLOBALS['stamp'])) : \date($format,$time);
}
function zDate($stamp,$fmt) { return \date($fmt,strtotime($stamp)); }
function getNextSequence() { return getmypid(); }
function getModel($name) { return new Services; }
function getController($name) { return new Services; }
class Services {
    function getMemberInfoByMemberSrl($id) { return (object)['member_srl'=>$id]; }
    function getConfig() { return (object)['able_module'=>'Y']; }
    function getAttendanceInfo() { return (object)['module_srl'=>1]; }
    function getPositionData($day) {
        return db()->query('SELECT COUNT(*) FROM attendance WHERE regdate LIKE ?', $day.'%')->fetchColumn();
    }
    function isExistContinuity(...$args) { return 0; }
    function isPerfect(...$args) { return (object)['monthly_perfect'=>false,'yearly_perfect'=>false]; }
    function getWeek($day) { return $day; }
    function getWeeklyData(...$args) { return (object)['weekly'=>0]; }
    function setPoint($id,$points,$mode) {
        db()->query('INSERT INTO awards (member_srl, points) VALUES (?,?)',$id,$points);
        return new BaseObject($GLOBALS['failure']==='point' ? -1 : 0);
    }
}
function executeQuery($name,$arg) {
    if ($name !== 'attendance.insertAttendance') throw new \LogicException($name);
    if ($GLOBALS['failure']==='insert') return new BaseObject(-1);
    usleep(5000);
    db()->query('INSERT INTO attendance (member_srl,regdate,greetings,today_point) VALUES (?,?,?,?)',
        $arg->member_srl,$arg->regdate,$arg->greetings,$arg->today_point);
    return new BaseObject();
}
require __DIR__.'/candidate-controller.php';
class Candidate extends attendanceController {
    function addTotalDataUpdate($member_info,$year,$year_month,$obj,$continuity) {
        if ($GLOBALS['failure']==='summary') return new BaseObject(-1);
        return $GLOBALS['variant']==='fork' ? new BaseObject() : true;
    }
}
$variant = $argv[1];
$_SERVER['REMOTE_ADDR']='127.0.0.1';
$config = (object)array_fill_keys(explode(' ','about_random about_target about_diligence_yearly about_diligence_monthly about_diligence_weekly about_birth_day use_document about_continuity'),'no');
foreach (['add_point'=>5,'first_point'=>30,'second_point'=>15,'third_point'=>5,'continuity_day'=>0,'continuity_point'=>0] as $k=>$v) $config->$k=$v;
function runCase($name,$jobs,$expected,$failureMode='') {
    global $id,$stamp,$config,$failure,$variant;
    $children=[];
    $start=microtime(true)+0.3;
    foreach ($jobs as $i=>[$id,$stamp]) {
        $pid=pcntl_fork();
        if ($pid < 0) exit(5);
        if (!$pid) {
            $failure=$failureMode;
            db();
            usleep(max(0,(int)(($start-microtime(true))*1e6)));
            $result=(new Candidate)->insertAttendance((object)['greetings'=>$i%2?'^auto^':'manual'],$config,$i%2?$id:null);
            if ($failure && $result->toBool()) exit(6);
            if (db()->getHandle()->inTransaction()) exit(7);
            exit(0);
        }
        $children[]=$pid;
    }
    $errors=0;
    foreach ($children as $pid) {
        pcntl_waitpid($pid,$status);
        if ($status!==0) $errors++;
    }
    if ($errors) throw new \RuntimeException("child failures: $errors");
    $elapsed=round((microtime(true)-$start)*1000,1);
    $rows=db()->query('SELECT COUNT(*),COUNT(DISTINCT member_srl,LEFT(regdate,8)),COALESCE(SUM(today_point),0) FROM attendance')->fetchAll(\PDO::FETCH_NUM)[0];
    $points=db()->query('SELECT COUNT(*),COALESCE(SUM(points),0) FROM awards')->fetchAll(\PDO::FETCH_NUM)[0];
    $got=array_map('intval',array_merge($rows,$points));
    echo "$variant $name n=".count($jobs)." ms=$elapsed ".json_encode($got).PHP_EOL;
    if ($expected && $got!==$expected) exit(8);
    if ($expected && $name==='rank') {
        $top=db()->query('SELECT points FROM awards ORDER BY points DESC LIMIT 4')->fetchAll(\PDO::FETCH_COLUMN);
        if (array_map('intval',$top)!==[35,20,10,5]) exit(9);
    }
    db()->query('DELETE FROM awards');
    db()->query('DELETE FROM attendance');
    db()->disconnect();
}
$midnight='20270101000000';
runCase('same',array_fill(0,12,[1,$midnight]),$variant==='original'?null:[1,1,35,1,35]);
runCase('rank',array_map(fn($i)=>[$i,$midnight],range(1,16)),$variant==='original'?null:[16,16,130,16,130]);
if ($variant==='original') exit;
runCase('rollover',array_merge(array_fill(0,4,[1,'20261231235959']),array_fill(0,4,[1,$midnight])),[2,2,70,2,70]);
foreach (['insert','point','summary'] as $f) runCase($f,[[1,$midnight]],[0,0,0,0,0],$f);
echo "PASS\n";
