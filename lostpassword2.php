<?php

// 비밀번호 찾기 메일은 쓰지 않는다. 담당 선생님이 새 비밀번호를 정해 준다.
require_once("./include/db_info.inc.php");
require_once("./include/setlang.php");

$view_errors = "비밀번호를 잊었다면 담당 선생님에게 새 비밀번호를 요청하세요.";
require("template/" . $OJ_TEMPLATE . "/error.php");
