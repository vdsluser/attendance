<?php
if (PHP_SAPI !== 'cli') exit;
class attendance {
    function makeObject() { return new stdClass; }
}
class Context {
    static $act = 'dispBoardContent';
    static function get($key) { return self::$act; }
    static function getLang($key) { return $key; }
}
function getModel($name) {
    $GLOBALS['loads']++;
    return new class {
        function getConfig() { return (object)['about_birth_day'=>'yes', 'about_birth_day_y'=>'yes']; }
    };
}
require __DIR__.'/../attendance.model.php';
require __DIR__.'/../attendance.controller.php';
class BadgeTest extends attendanceModel {
    public $reads = 0, $month, $year;
    function getMonthlyData($monthly, $member_srl) { $this->reads++; return $this->month; }
    function getYearlyData($yearly, $member_srl) { $this->reads++; return $this->year; }
}
$m = new BadgeTest;
foreach ([
    ['20261218',31,365,true,false,false,0],
    ['20240228',28,59,true,false,false,0],
    ['20240229',29,60,true,true,false,2],
    ['20261231',31,365,true,true,true,2],
    ['20241231',30,365,true,false,false,2],
    ['20241231',30,365,false,true,true,2],
] as [$date,$m->month,$m->year,$real,$monthly,$yearly,$reads]) {
    $m->reads = 0;
    $r = $m->isPerfect(1,$date,$real);
    if ($r->monthly_perfect !== $monthly || $r->yearly_perfect !== $yearly || $m->reads !== $reads) exit(2);
}
$loads = 0;
$c = new attendanceController;
$html = '<input type="text" placeholder="YYYY-MM-DD" name="birthday_ui">';
$c->triggerBeforeDisplay($html);
if ($loads || str_contains($html,'disabled')) exit(3);
Context::$act = 'dispMemberModifyInfo';
$c->triggerBeforeDisplay($html);
if ($loads !== 1 || !str_contains($html,'disabled')) exit(4);
echo "display 8 PASS\n";
