<?php
// Run from the Rhymix root with a copy of the candidate model renamed BoardCandidate.
if (PHP_SAPI !== 'cli') exit;
require 'common/autoload.php';
Context::init();
$db = Rhymix\Framework\DB::getInstance();
$pdo = $db->getHandle();
$pdo->exec('START TRANSACTION READ ONLY');
$old = getModel('attendance');
require __DIR__.'/candidate.php';
$new = new BoardCandidate;
$count = fn() => (int)$pdo->query("SHOW SESSION STATUS LIKE 'Com_select'")->fetchColumn(1);
if ($new->getBoardStats([], null) !== []) exit(1);
$tested = 0;
foreach (['today','yesterday','last sunday','last day of last month'] as $when) {
    $day = date('Ymd', strtotime($when));
    $week = $old->getWeek($day);
    $rows = $db->query('SELECT member_srl FROM attendance WHERE regdate LIKE ? ORDER BY regdate DESC LIMIT 20', $day.'%')->fetchAll(PDO::FETCH_OBJ);
    if (!$rows) continue;
    $before = $count();
    $stats = $new->getBoardStats($rows, $week);
    $batch = $count() - $before;
    if ($batch !== 3) exit(2);
    $before = $count();
    foreach ($rows as $row) {
        $id = $row->member_srl;
        $s = $stats[$id] ?? null;
        if (!$s || $s->days !== $old->getTotalAttendance($id)
            || $s->weekly !== $old->getWeeklyData($id,$week)->weekly
            || $s->continuity !== $old->getTotalData($id)->continuity) exit(3);
        $tested++;
    }
    echo $day.' rows='.count($rows).' previous='.($count()-$before).' batch='.$batch.PHP_EOL;
}
$pdo->rollBack();
if (!$tested) exit(4);
echo "PASS $tested rows\n";
