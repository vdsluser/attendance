<?php
if(PHP_SAPI!=='cli')exit;
class attendance {function makeObject(){return new Result;}}
class Result {function toBool(){return $GLOBALS['ok'];}}
function zDate($d,$f){return '20261218';}
function executeQuery($q,$args){$o=new Result;$o->data=(object)['count'=>$GLOBALS['count']];return $o;}
function getModel($s){return new class {function getConfig(){return (object)['about_auto_attend'=>$GLOBALS['auto']];}};}
require __DIR__.'/../attendance.controller.php';
class TestAttendance extends attendanceController {
 public $calls=0;
 function insertAttendance($g_obj,$config,$member_srl=null,$r_args=null){$this->calls++;$GLOBALS['count']++;return new Result;}
}
foreach([[1,0,'yes',7,1],[1,1,'yes',7,0],[0,0,'yes',7,0],[1,0,'no',7,0],[1,0,'yes',0,0]] as [$ok,$count,$auto,$id,$expected]){
 $c=new TestAttendance;
 $_SESSION=[];
 for($i=0;$i<2;$i++)$c->triggerAutoAttend((object)['member_srl'=>$id]);
 if($c->calls!==$expected)exit(2);
}
echo "attendance 5 PASS\n";

