<?php
$OJ_CACHE_SHARE = false;
$cache_time = 10;
require_once('./include/cache_start.php');
require_once('./include/db_info.inc.php');
require_once(__DIR__ . '/include/exam_lock.inc.php');
exam_lock_enforce();
require_once('./include/setlang.php');
$view_title = $MSG_CONTEST . $MSG_RANKLIST;
$title = "";
require_once("./include/const.inc.php");
require_once("./include/my_func.inc.php");

// 현재 사용자의 user_id
$user_id=$_SESSION[$OJ_NAME.'_'.'user_id'];

/************************  데이터베이스  *******************************/

/**
 * 사용자가 공유한 코드를 저장한다
 * @param $title
 * @param $code
 * @param $user_id
 * @param $language
 * @return mixed
 */
function saveShareCode($title,$code,$language,$user_id){
    $sql = "INSERT INTO share_code(`user_id`,`title`,`share_code`,`language`,`share_time`) VALUES (?,?,?,?,NOW());";
    $rows = pdo_query($sql, $user_id, $title, $code, $language);
    return $rows;
}

/**
 * sid 하나의 자세한 내용을 가져온다
 * @param $OJ_MEMCACHE
 * @param $sid
 * @return mixed
 */
function getShareCodeBySid($OJ_MEMCACHE,$sid){
    if ($OJ_MEMCACHE) {
        $sql = "SELECT * FROM share_code where share_id = '$sid';";
        require("./include/memcache.php");
        $share_info = mysql_query_cache($sql);
    } else {
        $sql = "SELECT * FROM share_code where share_id = ?";
        $share_info = pdo_query($sql, $sid);
    }
    return $share_info;
}

/**
 * share_id의 코드가 그 사용자의 것인지 확인한다
 * @param $sid
 * @param $user_id
 * @return bool
 */
function checkCodeOwner($sid, $user_id){
    $sql = "SELECT share_id FROM share_code WHERE user_id = ? AND share_id = ?";
    $result = pdo_query($sql, $user_id, $sid);
    if(count($result)==0){
        return false;
    }else {
        return true;
    }
}

/**
 * sid 하나의 코드를 지운다
 * @param $sid
 * @param $user_id
 */
function deleteShareCodeBySid($sid, $user_id){
    $sql = "DELETE FROM share_code WHERE user_id = ? AND share_id = ?";
    pdo_query($sql, $user_id, $sid);
}

/**
 * sid 하나의 코드를 고친다
 * @param $sid
 * @param $code
 * @param $language
 * @param $user_id
 * @return mixed
 */
function updateShareCodeBySid($sid, $title,$code, $language, $user_id) {
    $sql = "UPDATE share_code SET title=?,share_code = ?,`language` = ? WHERE share_id = ? AND user_id = ?";
    pdo_query($sql,$title, $code, $language, $sid, $user_id);
    return $sid;
}


/*****************************  요청 처리 *******************************/
// 진행 중인 대회가 있으면 쓸 수 없음
if(
    (isset($OJ_EXAM_CONTEST_ID)&&$OJ_EXAM_CONTEST_ID>0)||
    (isset($OJ_ON_SITE_CONTEST_ID)&&$OJ_ON_SITE_CONTEST_ID>0)||
    (isset($OJ_SHARE_CODE)&&!$OJ_SHARE_CODE)
){
    $view_errors= "지금은 코드 공유 기능을 쓸 수 없습니다.";
    require("template/".$OJ_TEMPLATE."/error.php");
    exit (0);
}


// 공유한 코드 지우기
if(isset($_POST['delete'])) {
    $sid = $_POST['delete'];
    header('Content-Type:application/json');
    if (!isset($_SESSION[$OJ_NAME.'_'.'user_id'])){
        echo '{
        "status": "error",
        "msg": "먼저 로그인하세요."
       }';
    }else {
        if(!checkCodeOwner($sid, $user_id)){
            echo '{
            "status": "error",
            "msg": "삭제할 권한이 없습니다."
           }';
        }else {
            deleteShareCodeBySid($sid, $user_id);
            echo '{
            "status": "success",
            "msg": "삭제했습니다."
           }';
        }
    }
    exit(0);
}


// 공유한 코드 보기
if(isset($_GET['sid'])){
    // share_id
    $sid = intval($_GET['sid']);
    $share_info = getShareCodeBySid($OJ_MEMCACHE,$sid);
    // 코드가 없음
    if(count($share_info)==0){
        $view_errors= "코드를 찾을 수 없습니다.";
        require("template/".$OJ_TEMPLATE."/error.php");
    }else {
        //echo array_column($share_info,"user_id")[0] ;
        $sid = array_column($share_info,"share_id")[0];
        $author = array_column($share_info,"user_id")[0];
        $title = array_column($share_info,"title")[0];
        $language = array_column($share_info,"language")[0];
        $share_time = array_column($share_info,"share_time")[0];
        $view_src = array_column($share_info,"share_code")[0];
        if($author==$user_id){
            $readOnly = false;
            $isOwner = true;
        }else {
            $readOnly = true;
        }
        require("template/" . $OJ_TEMPLATE . "/sharecodepage.php");
    }
    exit(0);
}

// 코드 저장. 새로 올리기와 고치기를 모두 처리한다
if(isset($_POST['code'])) {
    if (!isset($_SESSION[$OJ_NAME.'_'.'user_id'])){
        $view_errors= "<a href=loginpage.php>$MSG_Login</a>";
        require("template/".$OJ_TEMPLATE."/error.php");
    }else {
        header('Content-Type:application/json');

        $vcode = $_POST['vcode'];
        if($_SESSION[$OJ_NAME.'_'."vcode"]==null||$vcode!= $_SESSION[$OJ_NAME.'_'."vcode"]||$vcode==""||$vcode==null){
            $_SESSION[$OJ_NAME.'_'."vcode"]=null;
            echo '{
            "status": "error",
            "msg": "확인코드가 다릅니다."
           }';
        }else {
            if(isset($_POST['sid'])) {
                $sid = $_POST['sid'];
            }
            $title = $_POST['title'];
            $code = $_POST['code'];
            $language = $_POST['language'];
            try {
                if(isset($_POST['sid'])) {
                    $new_id = updateShareCodeBySid($sid,$title, $code, $language, $user_id);
                }else {
                    $new_id = saveShareCode($title,$code, $language, $user_id);
                }

            }catch (Exception $e) {
                echo '{
                "status": "error",
                "msg": "지금은 처리할 수 없습니다. 잠시 뒤 다시 시도하세요."
               }';
                exit(0);
            }

            echo '{
            "status": "success",
            "msg": "등록했습니다.",
            "data": {
              "sid":'.$new_id.'
            }
           }';
        }
    }
    exit(0);
}

// 요청에 값이 없으면 코드 올리기 화면으로 간다
if (!is_array($_GET)||count($_GET)==0) {
    if (!isset($_SESSION[$OJ_NAME.'_'.'user_id'])){
        $view_errors= "<a href=loginpage.php>$MSG_Login</a>";
        require("template/".$OJ_TEMPLATE."/error.php");
    }else {
        $readOnly = false;
        require("template/" . $OJ_TEMPLATE . "/sharecodepage.php");
    }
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

/////////////////////////Common foot
if (file_exists('./include/cache_end.php'))
    require_once('./include/cache_end.php');
?>


