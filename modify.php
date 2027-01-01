<?php 
	$cache_time=10;
	$OJ_CACHE_SHARE=false;
	require_once('./include/cache_start.php');
    require_once('./include/db_info.inc.php');
	require_once('./include/setlang.php');
	$view_title= "Welcome To Online Judge";
	require_once("./include/check_post_key.php");
	require_once("./include/my_func.inc.php");
	require_once("./include/password_store.inc.php");
if(
		(isset($OJ_EXAM_CONTEST_ID)&&$OJ_EXAM_CONTEST_ID>0)||
		(isset($OJ_ON_SITE_CONTEST_ID)&&$OJ_ON_SITE_CONTEST_ID>0)
   ){
		$view_errors= $MSG_MODIFY_NOT_ALLOWED_FOR_EXAM;
		require("template/".$OJ_TEMPLATE."/error.php");
		exit ();
}
$err_str="";
$err_cnt=0;
$len;
if (empty($_SESSION[$OJ_NAME.'_'.'user_id'])) {
	header("Location: ./loginpage.php");
	exit(0);
}
$user_id=$_SESSION[$OJ_NAME.'_'.'user_id'];
// 별명과 이메일은 이 화면에서 바꾸지 않는다.
$password=$_POST['opassword'];
$sql="SELECT `user_id`,`password` FROM `users` WHERE `user_id`=?";
$result=pdo_query($sql,$user_id);
 $row=$result[0];
if ($row && oj_password_verify($password,$row['password'])) $rows_cnt = 1;
else $rows_cnt = 0;

if ($rows_cnt==0){
	$err_str=$err_str."지금 비밀번호가 틀렸습니다.\\n";
	$err_cnt++;
}
// 새 비밀번호를 비워 두면 비밀번호는 그대로 둔다.
$new_password=(string)($_POST['npassword'] ?? '');
if ($err_cnt==0 && ($new_password!=="" || ($_POST['rptpassword'] ?? '')!=="")){
	$problem=oj_password_problem($user_id,$new_password,$_POST['rptpassword'] ?? '',$row['password']);
	if ($problem!==""){
		$err_str=$err_str.$problem."\\n";
		$err_cnt++;
	}
}
$len=strlen($_POST['school']);
if ($len>100){
	$err_str=$err_str."School Name Too Long!";
	$err_cnt++;
}
$school = trim($_POST['school']);
$allowed_schools = json_decode(file_get_contents(__DIR__ . '/school_list.json'), true);

if ($school !== '' && !in_array($school, $allowed_schools)) {
  $err_str .= "허용되지 않은 학교입니다!\\n";
  $err_cnt++;
}

if ($err_cnt>0){
	print "<script language='javascript'>\n";
	echo "alert('";
	echo $err_str;
	print "');\n history.go(-1);\n</script>";
	exit(0);
	
}
$school=(htmlentities ($school,ENT_QUOTES,"UTF-8"));
pdo_query("UPDATE `users` SET `school`=? WHERE `user_id`=?",$school,$user_id);
if ($new_password!=="") oj_password_save($user_id,$new_password);
header("Location: ./");
?>
