<?php
$cache_time=30;
$OJ_CACHE_SHARE=false;
	$debug = false;
	require_once('./include/cache_start.php');
    require_once('./include/db_info.inc.php');
	ini_set("display_errors","Off");
	require_once('./include/setlang.php');

	// 접속 기록에는 아이디와 IP가 있으므로 관리자에게만 보여 준다.
	if (!isset($_SESSION[$OJ_NAME.'_'.'administrator'])) {
		http_response_code(403);
		$view_errors = "관리자만 볼 수 있는 화면입니다.";
		require("template/".$OJ_TEMPLATE."/error.php");
		exit(0);
	}

	require_once('./include/online.php');
	$on = new online();
	$view_title= "Welcome To Online Judge";
	require_once('./include/iplocation.php');
	$ip = new IpLocation();
	$users = $on->getAll();
	
?>



<?php 
$view_online=Array();
		
if (isset($_SESSION[$OJ_NAME.'_'.'administrator'])){

			$sql="SELECT * FROM `loginlog`";
			$search=isset($_GET['search']) && is_string($_GET['search']) ? $_GET['search'] : '';
			if ($search!=''){
				$sql=$sql." WHERE ip like ? ";
				$search="%$search%";
			}else{
				$sql=$sql." where user_id<>? ";
				$search=$_SESSION[$OJ_NAME.'_'.'user_id'];
			}
			$sql=$sql."  order by `time` desc LIMIT 0,50";

			$result=pdo_query($sql,$search) ;
			$i=0;
}

	foreach($result as $row){
					
					$view_online[$i][0]= "<a href='userinfo.php?user=".htmlentities($row[0],ENT_QUOTES,"UTF-8")."'>".htmlentities($row[0],ENT_QUOTES,"UTF-8")."</a>";
					$view_online[$i][1]=htmlentities($row[1],ENT_QUOTES,"UTF-8");
					$view_online[$i][2]=htmlentities($row[2],ENT_QUOTES,"UTF-8");
					$view_online[$i][3]=htmlentities($row[3],ENT_QUOTES,"UTF-8");
					
					$i++;
			}
	
/////////////////////////Template
require("template/".$OJ_TEMPLATE."/online.php");
/////////////////////////Common foot
if(file_exists('./include/cache_end.php'))
	require_once('./include/cache_end.php');
?>
