<?php
 $cache_time=10; 
 $OJ_CACHE_SHARE=false;
	require_once('./include/cache_start.php');
    require_once('./include/db_info.inc.php');
	require_once('./include/setlang.php');
	require_once("./include/const.inc.php");
	require_once("./include/my_func.inc.php");
	if(isset($OJ_OI_MODE)&&$OJ_OI_MODE){
		header("location:index.php");
		exit();
	}
 // check user
$user=$_GET['user'];
if (!is_valid_user_name($user)){
	echo "No such User!";
	exit(0);
}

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

//사용자가 NOIP 방식 대회에 참가 중인지 확인하고, 참가 중이면 제출 결과를 볼 수 없도록 정보를 보여 주지 않는다 2020.7.25
$now = date('Y-m-d H:i', time());
$sql = "select 1 from `solution` where  `user_id`=? and  problem_id>0 and `contest_id` IN (select `contest_id` from `contest` where `start_time` < ? and `end_time` > ? and `title` like ?)";
$rrs = pdo_query($sql, $user ,$now , $now , "%$OJ_NOIP_KEYWORD%");
$flag = count($rrs) > 0 ;
if($flag)
{	
	$view_errors =  "<h2> $MSG_NOIP_WARNING </h2>";
	require("template/".$OJ_TEMPLATE."/error.php");
	exit(0);
}

// 푼 문제와 날짜별 활동은 본인과 교사만 본다.
require_once('./include/user_privacy.inc.php');
if (!oj_user_is_me($user) && !oj_user_sees_all()) {
	http_response_code(403);
	$view_errors = "<h2>다른 사용자의 학습 기록은 볼 수 없습니다.</h2>";
	require("template/".$OJ_TEMPLATE."/error.php");
	exit(0);
}

$view_title=$user ."@".$OJ_NAME;
$sql="SELECT `school`,`email`,`nick` FROM `users` WHERE `user_id`=?";
$result=pdo_query($sql,$user);
$row_cnt=count($result);
if ($row_cnt==0){ 
	$view_errors= "No such User!";
	require("template/".$OJ_TEMPLATE."/error.php");
	exit(0);
}

$row=$result[0];
$is_admin = isset($_SESSION[$OJ_NAME.'_'.'administrator']) || isset($_SESSION[$OJ_NAME.'_'.'source_browser']);

$is_profile_owner =
    isset($_SESSION[$OJ_NAME.'_'.'user_id']) &&
    $user === $_SESSION[$OJ_NAME.'_'.'user_id'];

if ($is_admin || $is_profile_owner) {
    $nick = $row['nick'];
    $email = $row['email'];
    $school = $row['school'];
} else {
    $nick = "비공개";
    $email = "비공개";
    $school = "비공개";
}

// count solved
$sql="SELECT count(DISTINCT problem_id) as `ac` FROM `solution` WHERE `user_id`=? AND `result`=4";
$result=pdo_query($sql,$user) ;
$row=$result[0];
$AC=$row['ac'];

// count submission
$sql="SELECT count(solution_id) as `Submit` FROM `solution` WHERE `user_id`=? and  problem_id>0";
$result=pdo_query($sql,$user) ;
$row=$result[0];
$Submit=$row['Submit'];

// update solved 
$sql="UPDATE `users` SET `solved`='".strval($AC)."',`submit`='".strval($Submit)."' WHERE `user_id`=?";
$result=pdo_query($sql,$user);
$sql="SELECT count(*) as `Rank` FROM `users` WHERE `solved`>?";
$result=pdo_query($sql,$AC);
 $row=$result[0];
$Rank=intval($row[0])+1;

 if (isset($_SESSION[$OJ_NAME.'_'.'administrator'])){
$sql="SELECT user_id,password,ip,`time` FROM `loginlog` WHERE `user_id`=? order by `time` desc LIMIT 0,10";
$view_userinfo=pdo_query($sql,$user) ;
echo "</table>";

}
$sql="SELECT result,count(1) FROM solution WHERE `user_id`=? AND result>=4 group by result order by result";
	$result=pdo_query($sql,$user);
	$view_userstat=array();
	$i=0;
	 foreach($result as $row){
		$view_userstat[$i++]=$row;
	}
	

$sql=	"SELECT UNIX_TIMESTAMP(date(in_date))*1000 md,count(1) c FROM `solution` where  `user_id`=?  group by md order by md desc ";
	$result=pdo_query($sql,$user);//mysql_escape_string($sql));
	$chart_data_all= array();
//echo $sql;
    
	 foreach($result as $row){
		$chart_data_all[$row['md']]=$row['c'];
    }
    
$sql=	"SELECT UNIX_TIMESTAMP(date(in_date))*1000 md,count(1) c FROM `solution` where  `user_id`=? and result=4 group by md order by md desc ";
	$result=pdo_query($sql,$user);//mysql_escape_string($sql));
	$chart_data_ac= array();
//echo $sql;
    
	 foreach($result as $row){
		$chart_data_ac[$row['md']]=$row['c'];
    }
  
  
    
/////////////////////////Template
require("template/".$OJ_TEMPLATE."/userinfo.php");
/////////////////////////Common foot
if(file_exists('./include/cache_end.php'))
	require_once('./include/cache_end.php');
?>

