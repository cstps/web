<?php
$OJ_CACHE_SHARE = false;
$cache_time = 10;
require_once('./include/cache_start.php');
require_once('./include/db_info.inc.php');
require_once('./include/setlang.php');
$view_title = $MSG_CONTEST . $MSG_RANKLIST;
$title = "";
require_once("./include/const.inc.php");
require_once("./include/my_func.inc.php");
require_once("./include/course_functions.inc.php");
require_once("./include/memcache.php");

/************************  데이터베이스  *******************************/
/**
 * 대회의 제출 기록을 가져온다
 * @param $OJ_MEMCACHE
 * @param $cid
 * @return mixed
 */
function getSubmitByCid($OJ_MEMCACHE,$cid){
    if ($OJ_MEMCACHE) {
        $sql = "SELECT `solution_id`,`user_id`,`problem_id`,`in_date`,`result` FROM solution WHERE `contest_id`='$cid' and num>=0 and problem_id>0";
        $subList = mysql_query_cache($sql);
    } else {
        $sql = "SELECT `solution_id`,`user_id`,`problem_id`,`in_date`,`result` FROM solution WHERE `contest_id`= ? and num>=0 and problem_id>0";
        $subList = pdo_query($sql, $cid);
    }
    return $subList;
}

/**
 * 대회에 제출한 적이 있는 계정을 가져온다
 * @param $OJ_MEMCACHE
 * @param $cid
 * @return mixed
 */
function getTeamByCid($OJ_MEMCACHE,$cid){
    if ($OJ_MEMCACHE) {
        $sql = "SELECT a.user_id,nick FROM (SELECT distinct user_id FROM solution WHERE contest_id = '$cid')AS a INNER JOIN users WHERE users.user_id = a.user_id";
        $teamList = mysql_query_cache($sql);
    } else {
        $sql = "SELECT a.user_id,nick FROM (SELECT distinct user_id FROM solution WHERE contest_id = ?)AS a INNER JOIN users WHERE users.user_id = a.user_id";
        $teamList = pdo_query($sql, $cid);
    }
    return $teamList;
}

/**
 * 문제 번호와 대회 안의 순서를 잇는 표를 가져온다
 * @param $OJ_MEMCACHE
 * @param $cid
 * @return array
 */
function getProblemMapByCid($OJ_MEMCACHE,$cid) {
    if ($OJ_MEMCACHE) {
        $sql = "SELECT `problem_id`,`num` FROM contest_problem WHERE `contest_id` = '$cid'";
        $proList = mysql_query_cache($sql);
    } else {
        $sql = "SELECT `problem_id`,`num` FROM contest_problem WHERE `contest_id` = ?";
        $proList = pdo_query($sql, $cid);
    }
    $arr = array();
    for($i=0;$i<count($proList);$i++) {
        $row = $proList[$i];
        $arr[$row['problem_id']] = chr(65+$row['num']);
    }
    //print_r($arr);
    return $arr;
}

/*****************************  도구 함수 *******************************/
/**
 * 화면에서 쓰는 채점 결과 번호가 OJ와 달라 바꿔 준다
 * @param $result
 * @return int
 */
function changeResult($result){
    switch($result) {
        case 4 : $resultID = 0;break;
        case 5 : $resultID = 1;break;
        case 6 : $resultID = 4;break;
        case 7 : $resultID = 2;break;
        case 8 : $resultID = 3;break;
        case 9 : $resultID = 6;break;
        case 10 : $resultID = 5;break;
        case 11 : $resultID = 7;break;
        default : $resultID = -1;break;
    }
    return $resultID;
}

/**
 * 제출 기록 하나를 json으로 바꾼다
 * @param $submit
 * @param $problemMap
 */
function submit2Array($submit,$problemMap){
    //`solution_id`,`user_id`,`problem_id`,`in_date`,`result`
    $arr = array();
    $arr["submitID"] = $submit["solution_id"];
    $arr["userID"] = $submit["user_id"];
    $arr["alphabetID"] = $problemMap[$submit["problem_id"]];
    $arr["subTime"] = $submit["in_date"];
    $arr["resultID"] = changeResult($submit["result"]);
    return $arr;
}

/**
 * 팀 정보 하나를 json으로 바꾼다
 * @param $team
 */
function team2Array($team) {
    // a.user_id,nick
    $arr = array();
    $arr["userID"] = $team["user_id"];
    $arr["nickName"] = $team["nick"];
    $arr["realName"] = "";
    $arr["official"] = 1;
    return $arr;
}



// 요청에 값이 없을 때
if (!isset($_GET['cid'])) {
    $view_errors = "No Such Contest";
    require("template/" . $OJ_TEMPLATE . "/error.php");
    exit(0);
}

// contest_id
$cid = intval($_GET['cid']);

// Course 수행모드 학생은 순위 정보를 볼 수 없다.
// 관리자, source_browser, Contest 관리자,
// 해당 Course 담당교사는 기존 관리 권한을 유지한다.
$current_user =
    isset($_SESSION[$OJ_NAME.'_user_id'])
        ? trim((string)$_SESSION[$OJ_NAME.'_user_id'])
        : '';

$is_rank_privileged = (
    isset($_SESSION[$OJ_NAME.'_administrator']) ||
    isset($_SESSION[$OJ_NAME.'_source_browser']) ||
    isset($_SESSION[$OJ_NAME.'_m'.$cid]) ||
    course_can_view_contest_process($cid)
);

// 아이디와 별명이 모두 들어 있으므로 담당 교사에게만 보인다.
require_once(__DIR__ . '/include/user_privacy.inc.php');
oj_user_require_all($cid);

if (
    $current_user !== '' &&
    !$is_rank_privileged &&
    course_should_restrict_student_history(
        $current_user
    )
) {
    $view_errors =
        "<h2>수행모드에서는 순위 정보를 볼 수 없습니다.</h2>";

    require(
        "template/".
        $OJ_TEMPLATE.
        "/error.php"
    );

    exit(0);
}


// 관리자가 아니면 볼 수 없음
/*if (!isset($_SESSION[$OJ_NAME.'_'.'administrator'])) {
    $view_errors = "Access Deny";
    require("template/" . $OJ_TEMPLATE . "/error.php");
    exit();
}
*/
if(isset($_GET['lock_percent'])){
   $OJ_RANK_LOCK_PERCENT=floatval($_GET['lock_percent']);
   $_SESSION[$OJ_NAME."_lock_percent"]=$OJ_RANK_LOCK_PERCENT;
}
if(isset($_SESSION[$OJ_NAME."_lock_percent"])){
   $OJ_RANK_LOCK_PERCENT=$_SESSION[$OJ_NAME."_lock_percent"];
}
// 순위를 가리지 않으면 하나씩 공개할 수 없음
if (!isset($OJ_RANK_LOCK_PERCENT)||$OJ_RANK_LOCK_PERCENT==0) {
    $view_errors = "The Ranking is Unlocked";
    require("template/" . $OJ_TEMPLATE . "/error.php");
    exit(0);
}

//  대회가 있는지 확인
if ($OJ_MEMCACHE) {
    $sql = "SELECT `start_time`,`title`,`end_time` FROM `contest` WHERE `contest_id`='$cid'";
    $result = mysql_query_cache($sql);
} else {
    $sql = "SELECT `start_time`,`title`,`end_time` FROM `contest` WHERE `contest_id`=?";
    $result = pdo_query($sql, $cid);
}

// 찾은 개수
if ($result) {
    $rows_cnt = count($result);
}else {
    $rows_cnt = 0;
}

// 대회 시작 시각과 끝 시각
$start_time = 0;
$end_time = 0;

// 대회가 있으면
if ($rows_cnt > 0) {
    $row = $result[0];
    $start_time = strtotime($row['start_time']);
    $end_time = strtotime($row['end_time']);
    $title = $row['title'];
}


if (!$OJ_MEMCACHE) {
    // 시작 시각이 그대로 0이면 대회가 없는 것
    if ($start_time == 0) {
        $view_errors = "No Such Contest";
        require("template/" . $OJ_TEMPLATE . "/error.php");
        exit(0);
    }
}

// 아직 시작하지 않음
if ($start_time > time()) {
    $view_errors = "Contest Not Started!";
    require("template/" . $OJ_TEMPLATE . "/error.php");
    exit(0);
}

// 아직 끝나지 않음
if ($end_time > time()) {
    $view_errors = "Contest Not Finished!";
    require("template/" . $OJ_TEMPLATE . "/error.php");
    exit(0);
}

	$noip = (time()<$end_time) && (stripos($title,$OJ_NOIP_KEYWORD)!==false);
	if(isset($_SESSION[$OJ_NAME.'_'."administrator"])||
		isset($_SESSION[$OJ_NAME.'_'."m$cid"])||
		isset($_SESSION[$OJ_NAME.'_'."source_browser"])||
		isset($_SESSION[$OJ_NAME.'_'."contest_creator"])
	   ) $noip=false;
if($noip){
      $view_errors =  "<h2>$MSG_NOIP_WARNING</h2>";
      require("template/".$OJ_TEMPLATE."/error.php");
      exit(0);
}
// json을 요청했을 때
if (isset($_GET['type'])&&$_GET['type']=='json') {
    header('Content-Type:application/json');

    if(isset($_GET['list'])&&$_GET['list']=='submit'){

        $subList = getSubmitByCid($OJ_MEMCACHE,$cid);
		$problemMap = getProblemMapByCid($OJ_MEMCACHE,$cid);

		$arr = array();
		for($i=0;$i<count($subList);$i++){
		    $arr[$i] = submit2Array($subList[$i],$problemMap);
		}
		echo json_encode($arr);

	    }else if(isset($_GET['list'])&&$_GET['list']=='team'){
		$teamList = getTeamByCid($OJ_MEMCACHE,$cid);
		$arr = array();
		for($i=0;$i<count($teamList);$i++){
		    $arr[$i] = team2Array($teamList[$i]);
		}
		echo json_encode($arr);
	    }
	    exit(0);
	}

	//일반 화면을 요청했을 때
	$lock = $end_time - ($end_time - $start_time) * $OJ_RANK_LOCK_PERCENT;
	$start_time_str = date("Y-m-d H:i:s",$start_time);
	$lock_time_str = date("Y-m-d H:i:s",$lock);
$problem_num = pdo_query("select count(distinct problem_id ) from contest_problem where contest_id=?",$cid)[0][0];
if($OJ_ON_SITE_TEAM_TOTAL!=0)
 $team_num=$OJ_ON_SITE_TEAM_TOTAL;
else
 $team_num=pdo_query("select count(distinct user_id ) from solution where contest_id=?",$cid)[0][0];
$gold_num=intval($team_num*0.05);
$silver_num=intval($team_num*0.15);
$bronze_num=intval($team_num*0.20);

/////////////////////////Template
require("template/".$OJ_TEMPLATE."/contestrank3.php");

/////////////////////////Common foot
if (file_exists('./include/cache_end.php'))
    require_once('./include/cache_end.php');
?>


