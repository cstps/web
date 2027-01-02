<?php
ini_set('log_errors', 1);
error_reporting(E_ALL);

ini_set("display_errors","Off");


?>
<?php require_once("./include/db_info.inc.php");
require_once(__DIR__ . '/include/exam_lock.inc.php');
exam_lock_enforce();
global $mark_base,$mark_per_problem,$mark_per_punish;
 $mark_start=60;
 $mark_end=100;
 $mark_sigma=5;
if(isset($OJ_LANG)){
		require_once("./lang/$OJ_LANG.php");
}
require_once("./include/const.inc.php");
require_once("./include/my_func.inc.php");
require_once("./include/course_functions.inc.php");
// 로그인 하기 전에는 작업안됨
if (!isset($_SESSION[$OJ_NAME.'_'.'user_id'])){
	if (isset($OJ_GUEST) && $OJ_GUEST) {
		$_SESSION[$OJ_NAME.'_'.'user_id'] = "Guest";
	}
	else {
		$view_errors = "<button><a href=loginpage.php>$MSG_Login</a></button>";
		require("template/".$OJ_TEMPLATE."/error.php");
		exit(0);
	}
}
// Excel 내보내기에서 사용자 입력을 텍스트 셀로 출력한다.
function contest_export_text_cell($value)
{
    $value = (string)$value;

    // 제어문자를 제거하여 셀 내용이 분리되지 않도록 한다.
    $value = preg_replace('/[\x00-\x1F\x7F]/', ' ', $value);

    // 수식 시작 문자가 있는 경우 Excel 텍스트 접두어를 추가한다.
    if (preg_match('/^\s*[=+\-@]/', $value) === 1) {
        $value = "'" . $value;
    }

    return '<td style="mso-number-format:\'\@\';" x:str>'
        . htmlspecialchars(
            $value,
            ENT_QUOTES | ENT_SUBSTITUTE,
            'UTF-8'
        )
        . '</td>';
}

class TM{
	var $solved=0;
	var $time=0;
	var $p_wa_num;
	var $p_ac_sec;
	var $user_id;
    var $nick;
    var $mark=0;
	var $score_sum = 0; // ✅ 총점

	function __construct(){
		$this->solved=0;
		$this->time=0;
		$this->p_wa_num=array(0);
		$this->p_ac_sec=array(0);
	}
	function Add($pid,$sec,$res,$mark_base,$mark_per_problem,$mark_per_punish){
		global $OJ_CE_PENALTY;
//		echo "Add $pid $sec $res<br>";
		global $score_map;
		if (isset($this->p_ac_sec[$pid])&&$this->p_ac_sec[$pid]>0)
			return;
		if ($res!=4){
			if(isset($OJ_CE_PENALTY)&&!$OJ_CE_PENALTY&&$res==11) return;  // ACM WF punish no ce
			if(isset($this->p_wa_num[$pid])){
				$this->p_wa_num[$pid]++;
			}else{
				$this->p_wa_num[$pid]=1;
			}
		}else{
			$this->p_ac_sec[$pid]=$sec;
			$this->solved++;
			$this->time+=$sec+$this->p_wa_num[$pid]*1200;
			if($this->mark==0){
				$this->mark=$mark_base;
			}else{
				$this->mark+=$mark_per_problem;
			}
			$punish=intval($this->p_wa_num[$pid]*$mark_per_punish);
			if($punish<intval($mark_per_problem*.8))
				$this->mark-=$punish;
			else
				$this->mark-=intval($mark_per_problem*.8);
//			if($this->mark<$mark_base)
//				$this->mark=$mark_base;
//			echo "Time:".$this->time."<br>";
//			echo "Solved:".$this->solved."<br>";
			$score = isset($score_map[$pid]) ? $score_map[$pid] : 100;
			$this->score_sum += $score;

		}
	}
}
// solved - penaltiy
// function s_cmp($A,$B){
// //	echo "Cmp....<br>";
// 	if ($A->solved!=$B->solved) return $A->solved<$B->solved;
// 	else return $A->time>$B->time;
// }
// 총점-시간방식
function s_cmp($A,$B){
    if ($A->score_sum != $B->score_sum) return $B->score_sum <=> $A->score_sum;
    return $A->time <=> $B->time;
}

function normalDistribution( $x,  $u,  $s) {

		$ret = 1 / ($s * sqrt(2 *  M_PI))
				* pow( M_E, -pow($x - $u, 2) / (2 * $s * $s));

		return $ret;

	}

function  getMark($users,  $start,  $end, $s) {
	 $accum = 0;
		 $p=0;
		 $ret = 0;
		 $cn=count($users);
		 // 참가자가 없으면 0으로 나누게 되므로 계산하지 않는다.
		 if ($cn===0) return;


		for ( $i = $end; $i > $start; $i--) {

		    $prob = $cn
					* normalDistribution($i, ($start + $end) / 2+10, ($end - $start)
							/ $s);
			$accum += $prob;


		}

		$p=$accum/$cn;
		$accum=0;
		$i=0;

		for ($i = $end; $i > $start; $i--) {
			$prob = $cn
					* normalDistribution($i, ($start + $end) / 2+10, ($end - $start)
							/ $s);
			$accum += $prob;
			while ($accum > $p/2) {
				if ($ret<$cn)
				$users[$ret]->mark=$i;
				$accum -= $p;
				$ret++;
			}
		}
		while($ret<$cn){
			$users[$ret]->mark=$users[$ret-1]->mark;
			$ret++;
		}
		return $ret;

	}



// contest start time
if (!isset($_GET['cid'])) die("No Such Contest!");
$cid=intval($_GET['cid']);

// Course 수행모드 학생은 순위 파일을 다운로드할 수 없다.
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

// 문제별 score 불러오기
$score_map = array();
$sql = "SELECT `num`, `score` FROM `contest_problem` WHERE `contest_id` = ?";
$result = pdo_query($sql, $cid);
foreach ($result as $row) {
    $score_map[intval($row['num'])] = intval($row['score']);
}

//require_once("contest-header.php");
$sql="SELECT `start_time`,`title`,`end_time` FROM `contest` WHERE `contest_id`=?";
$result=pdo_query($sql,$cid) ;
$rows_cnt=count($result);
$start_time=0;
$end_time=0;
if ($rows_cnt > 0) {
    $row = $result[0];
    $start_time = strtotime($row[0]);
    $title = $row[1];
    $end_time = strtotime($row[2]);

    $ftitle = rawurlencode(preg_replace('/\.|\\\|\\/|\:|\*|\?|\"|\<|\>|\|/', '', $title));

    // 다운로드 헤더는 출력 전에 설정한다.
    if (ob_get_level() > 0) {
        ob_clean();
    }

    header("Content-Type: application/vnd.ms-excel; charset=UTF-8");
    header(
        'Content-Disposition: attachment; filename="contest'
        . $cid . '_' . $ftitle . '.xls"'
    );
}


if ($start_time==0){
	echo "No Such Contest";
	//require_once("oj-footer.php");
	exit(0);
}

if ($start_time>time()){
	echo "Contest Not Started!";
	//require_once("oj-footer.php");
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
if(!isset($OJ_RANK_LOCK_PERCENT)) $OJ_RANK_LOCK_PERCENT=0;
$lock=$end_time-($end_time-$start_time)*$OJ_RANK_LOCK_PERCENT;

$sql="SELECT count(1) FROM `contest_problem` WHERE `contest_id`=?";
$result=pdo_query($sql,$cid);
 $row=$result[0];
$pid_cnt=intval($row[0]);
if($pid_cnt==1) {
	$mark_base=100;
	$mark_per_problem=0;
}else{
	$mark_per_problem=(100-$mark_base)/($pid_cnt-1);
}
$mark_per_punish=$mark_per_problem/5;

	$sql="select
        user_id,nick,solution.result,solution.num,solution.in_date
                        from solution where solution.contest_id=? and num>=0 and problem_id>0
        ORDER BY user_id,solution_id";

//echo $sql;
$result=pdo_query($sql,$cid);
$user_cnt=0;
$user_name='';
$U=array();
 foreach($result as $row){
	$n_user=$row['user_id'];
	if (strcmp($user_name,$n_user)){
		$user_cnt++;
		$U[$user_cnt]=new TM();
		$U[$user_cnt]->user_id=$row['user_id'];
                $U[$user_cnt]->nick=$row['nick'];

		$user_name=$n_user;
	}

        if( time()<$end_time+$OJ_RANK_LOCK_DELAY && $lock<strtotime($row['in_date']) && !isset($_SESSION[$OJ_NAME.'_'.'administrator']) )
		  $U[$user_cnt]->Add($row['num'],strtotime($row['in_date'])-$start_time,0,$mark_base,$mark_per_problem,$mark_per_punish);
        else
		  $U[$user_cnt]->Add($row['num'],strtotime($row['in_date'])-$start_time,intval($row['result']),$mark_base,$mark_per_problem,$mark_per_punish);
}

usort($U,"s_cmp");
$rank=1;
//echo "<style> td{font-size:14} </style>";
//echo "<title>Contest RankList -- $title</title>";
echo "<center><h3>Contest RankList -- "
    . htmlspecialchars(
        (string)$title,
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    )
    . "</h3></center>";
echo "<table border=1><tr><td>Rank<td>User<td>Nick<td>Solved<td>Mark<td>Score<td>Penalty";

for ($i=0;$i<$pid_cnt;$i++)
	echo "<td>$PID[$i]";
echo "</tr>";
getMark($U,$mark_start,$mark_end,$mark_sigma);

for ($i=0;$i<$user_cnt;$i++){
	if ($i&1) echo "<tr class=oddrow align=center>";
	else echo "<tr class=evenrow align=center>";
	// don't count rank while nick start with *
	if(substr((string)$U[$i]->nick,0,1)==='*'){
                echo "<td>*";
        }else{
                echo "<td>$rank";
                $rank++;
        }

	$uuid=$U[$i]->user_id;

        $usolved=$U[$i]->solved;

        echo contest_export_text_cell($uuid);
        echo contest_export_text_cell($U[$i]->nick);

        echo "<td>$usolved</td>";
	echo "<td>";
        if($usolved==0) $U[$i]->mark=0;

	echo $U[$i]->mark>0?intval($U[$i]->mark):0;
	echo "</td>";
	echo "<td>" . ($U[$i]->score_sum ?? 0) . "</td>"; // ✅ score_sum 출력
	echo "<td>".sec2str($U[$i]->time)."</td>";
	for ($j=0;$j<$pid_cnt;$j++){
		echo "<td>";
		if(isset($U[$i])){
			if (isset($U[$i]->p_ac_sec[$j])&&$U[$i]->p_ac_sec[$j]>0)
				echo sec2str($U[$i]->p_ac_sec[$j]);
			if (isset($U[$i]->p_wa_num[$j])&&$U[$i]->p_wa_num[$j]>0)
				echo "(-".$U[$i]->p_wa_num[$j].")";
		}
		echo "</td>";
	}
	echo "</tr>";
}
echo "</table>";

?>
