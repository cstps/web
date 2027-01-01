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

if (!$_SESSION[$OJ_NAME.'_'.'user_id']) {
    die();
}
$user_id=$_SESSION[$OJ_NAME.'_'.'user_id'];
$password=$_POST['old-password'];
$sql="SELECT `user_id`,`password` FROM `users` WHERE `user_id`=?";
$result=pdo_query($sql,$user_id);
 $row=$result[0];
if ($row && oj_password_verify($password,$row['password'])) $rows_cnt = 1;
else $rows_cnt = 0;
if ($rows_cnt==0){
	$err_str=$err_str."옛날 비밀번호가 틀렸습니다.";
	$err_cnt++;
}
if ($err_cnt==0){
	$err_str=oj_password_problem($user_id,$_POST['new1-password'] ?? '',$_POST['new2-password'] ?? '',$row['password']);
	if ($err_str!=="") $err_cnt++;
}
if ($err_cnt>0){
	print "<script language='javascript'>\n";
	echo "alert('";
	echo $err_str;
	print "');\n history.go(-1);\n</script>";
	exit(0);
	
}
if (!oj_password_save($user_id,$_POST['new1-password'])) {
	http_response_code(500);
	exit("비밀번호를 저장하지 못했습니다.");
}
?>
<script>
    alert("비밀번호를 바꾸었습니다.");
    history.back(-1);
</script>
<?php
?>