<?php
$cache_time = 10;
$OJ_CACHE_SHARE = false;

require_once('./include/db_info.inc.php');
require_once('./include/setlang.php');

$view_title = "Welcome To Online Judge";

if(!isset($_SESSION[$OJ_NAME.'_'.'user_id'])){
  header("location:loginpage.php");
  exit(0);
}

require_once("./include/const.inc.php");
require_once("./include/course_functions.inc.php");
// 개인 학습 기록은 매 요청마다 권한을 검사하고 캐시하지 않는다.
header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');


if(!isset($_GET['sid'])){
  echo "No such code!\n";
  require_once("oj-footer.php");
  exit(0);
}

function is_valid($str2){
  global $_SESSION,$OJ_NAME,$OJ_FRIENDLY_LEVEL;
  if(isset($_SESSION[$OJ_NAME.'_'.'source_browser'])) return true;
    //return true; // 누구나 비교 결과와 실행 오류를 보게 하려면 이 줄 맨 앞의 주석을 풀고 $OJ_SHOW_DIFF=true;로 설정한다. if you fail to view diff , try remove the // at beginning of this line.
  if($OJ_FRIENDLY_LEVEL>3) return true;

  $n = strlen($str2);
  $str = str_split($str2);
  $m = 1;
  for($i=0; $i<$n; $i++){
    if(is_numeric($str[$i]))
      $m++;
  }
  return $n/$m>3;
}

if(!isset($_SESSION[$OJ_NAME.'_'.'user_id'])){
  $view_errors = $MSG_WARNING_ACCESS_DENIED ;
  require("template/".$OJ_TEMPLATE."/error.php");
  exit(0);
}

$ok = false;
$id = strval(intval($_GET['sid']));

$sql = "SELECT * FROM `solution` WHERE `solution_id`=?";
$result = pdo_query($sql,$id);
$row = $result[0];
$lang = $row['language'];
$contest_id = intval($row['contest_id']);
$isRE = $row['result']==10;


// ============================================================
// Course 수행모드 학생의 상세 실행정보 차단
//
// 채점 결과 자체는 status.php에서 확인할 수 있다.
// 다만 Runtime/WA 상세정보는 테스트 데이터나
// 정답 추론에 이용될 수 있으므로 수행모드에서는 제한한다.
//
// 관리자 계열은 기존 권한을 유지한다.
// ============================================================

$current_user =
    isset($_SESSION[$OJ_NAME.'_'.'user_id'])
        ? trim(
            (string)$_SESSION[
                $OJ_NAME.'_'.'user_id'
            ]
        )
        : '';

$is_reinfo_privileged = (
    isset($_SESSION[$OJ_NAME.'_administrator']) ||
    isset($_SESSION[$OJ_NAME.'_source_browser']) ||
    (
        $contest_id > 0 &&
        isset(
            $_SESSION[
                $OJ_NAME.'_m'.$contest_id
            ]
        )
    )
);

$is_course_performance_student = (
    $current_user !== '' &&
    !$is_reinfo_privileged &&
    course_should_restrict_student_history(
        $current_user
    )
);

$is_own_solution = (
    $row &&
    isset($row['user_id']) &&
    $row['user_id'] === $current_user
);

// 수행모드 학생은 본인의 제출이라도
// 수행모드 시작 전 Runtime Error 기록은 열람할 수 없다.
if (
    $is_course_performance_student &&
    $is_own_solution &&
    isset($row['in_date']) &&
    course_should_restrict_student_record(
        $current_user,
        $row['in_date']
    )
) {
    $view_errors =
        "<h2>수행모드에서는 기존 실행 오류 기록을 볼 수 없습니다.</h2>";

    require(
        "template/".
        $OJ_TEMPLATE.
        "/error.php"
    );

    exit(0);
}

if (
    (
        isset($_SESSION[$OJ_NAME.'_'.'user_id']) &&
        $row &&
        $row['user_id'] == $_SESSION[$OJ_NAME.'_'.'user_id']
    ) ||
    isset($_SESSION[$OJ_NAME.'_'.'source_browser']) ||
    isset($_SESSION[$OJ_NAME.'_'.'administrator'])
) {
    $ok = true;
}

$view_reinfo = "";

// 수행모드 학생의 본인 Runtime Error는
// 오류의 핵심 메시지만 추출하여 보여준다.
if (
    $is_course_performance_student &&
    $is_own_solution &&
    $isRE
) {
    $sql =
        "SELECT `error` ".
        "FROM `runtimeinfo` ".
        "WHERE `solution_id`=?";

    $runtime_result = pdo_query(
        $sql,
        $id
    );

    $runtime_error = '';

    if (
        isset($runtime_result[0]) &&
        isset($runtime_result[0]['error'])
    ) {
        $runtime_error =
            (string)$runtime_result[0]['error'];
    }

    $safe_runtime_error = '';

    // Python의 처리되지 않은 예외에서
    // 예외 이름과 설명만 추출한다.
    if (
        $lang == 6 &&
        preg_match(
            '/^([A-Za-z_][A-Za-z0-9_.]*(?:Error|Exception):[^\\r\\n]*)/m',
            $runtime_error,
            $matches
        )
    ) {
        $safe_runtime_error = $matches[1];
    }

    if ($safe_runtime_error === '') {
        $safe_runtime_error =
            '프로그램 실행 중 오류가 발생했습니다.';
    }

    $view_reinfo = htmlentities(
        $safe_runtime_error,
        ENT_QUOTES,
        'UTF-8'
    );

    require(
        "template/".
        $OJ_TEMPLATE.
        "/reinfo.php"
    );


    exit(0);
}
if(  ($ok && $OJ_FRIENDLY_LEVEL>2) ||
    (
      isset($_SESSION[$OJ_NAME.'_'.'source_browser']) || ($ok&&$lang!=3&&$contest_id==0&& // 테스트 자료가 약한 문제에서 답만 모아 내는 것을 막음
  !(                                                                                   // 기본으로 Java와 대회에서는 틀린 답 비교와 실행 오류를 보여 주지 않음
    (isset($OJ_EXAM_CONTEST_ID)&&$OJ_EXAM_CONTEST_ID>0)||                              // 연습과 대회에서 모두 보여 주려면 여기 있는
    (isset($OJ_ON_SITE_CONTEST_ID)&&$OJ_ON_SITE_CONTEST_ID>0)                          // 모든 조건을 다음처럼 $ok 하나로 줄인다: if($ok){
  ))
     )                   // if you want a friendly WA and RE, change line 63-69 to "if($ok){"
  ){

  if($row['user_id']!=$_SESSION[$OJ_NAME.'_'.'user_id']){
    $view_mail_link= "<a href='mail.php?to_user=".htmlentities($row['user_id'],ENT_QUOTES,"UTF-8")."&title=$MSG_SUBMIT $id'>Mail the auther</a>";
  }

  $sql = "SELECT `error` FROM `runtimeinfo` WHERE `solution_id`=?";
  $result = pdo_query($sql,$id);

  if(isset($result[0])){
    $row = $result[0];
  }

  if($OJ_SHOW_DIFF && $row && ($ok||$isRE) && ($OJ_TEST_RUN||is_valid($row['error'])||$ok)){
    $view_reinfo = htmlentities(str_replace("\n\r","\n",$row['error']),ENT_QUOTES,"UTF-8");
    // 관리자(administrator)는 모두 보이도록 합니다.
    if(!(isset($_SESSION[$OJ_NAME.'_'.'administrator']) || isset($_SESSION[$OJ_NAME.'_'.'source_browser']))){
      if($OJ_SHOW_DIFF_MIN){// 채점결과 최소정보만 보여주기 21.12.20
          $str1 = "time_space_table:";
          $str2 = "==============================\n========[";
          if(strpos($view_reinfo,$str1)!==false){
            if( strpos($view_reinfo,$str2)!==false) {
              $tmp = explode($str2,$view_reinfo)[0];
              $tmp = $tmp."일부만 보여줍니다\n";
              $view_reinfo =  $tmp.explode("time_space_table:",$view_reinfo)[1];
            }
            else{
              $view_reinfo =  explode("time_space_table:",$view_reinfo)[1];
              $view_reinfo .="일부만 보여줍니다";
            }
            $ERROR_E =["AC","WA","TLE","RE","PE"];
            $ERROR_K =["정답","틀림","시간초과","실행오류","표현오류"];
            for($tmp=0;$tmp<count($ERROR_E);$tmp++){
              $view_reinfo = str_replace($ERROR_E[$tmp],$ERROR_K[$tmp],$view_reinfo);
            }
          }else{ // 너무 길어 다 안 보일 경우
            $view_reinfo = explode("==============================\n========[",$view_reinfo)[0];
            $view_reinfo .="일부만 보여줍니다";
          }
        }
    }
  }
  else{
    $view_errors = $MSG_WARNING_ACCESS_DENIED;
    //$view_reinfo = "자료 보호를 위해 이 오류 내용은 볼 수 없습니다. 누구나 보게 하려면 관리자가 \$OJ_SHOW_DIFF=true;로 설정하고<br>이 파일의 is_valid가 항상 true를 돌려주도록 주석을 풀어야 합니다.  <br>\n Sorry , not available (RE:".$isRE.",OJ_SHOW_DIFF:".$OJ_SHOW_DIFF.",TR:".$OJ_TEST_RUN.",valid:".is_valid($row['error']).")";
  }
}
else{
  $view_errors = $MSG_WARNING_ACCESS_DENIED;
  require("template/".$OJ_TEMPLATE."/error.php");
  exit(0);
}

/////////////////////////Template

if($OJ_SHOW_DIFF==false){
  $view_errors = $MSG_WARNING_ACCESS_DENIED;
  require("template/".$OJ_TEMPLATE."/error.php");
  exit(0);
}
else{
  require("template/".$OJ_TEMPLATE."/reinfo.php");
}
/////////////////////////Common foot
?>
