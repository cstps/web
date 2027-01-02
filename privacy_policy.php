<?php
////////////////////////////Common head
$cache_time = 30;
$OJ_CACHE_SHARE = false;
require_once('./include/cache_start.php');
require_once('./include/db_info.inc.php');
require_once('./include/memcache.php');
require_once('./include/setlang.php');
require_once('./include/bbcode.php');
$view_title = "Welcome To Online Judge";

/////////////////////////Template
$policy_file = ($_GET['v'] ?? '') === '20260131' ? 'privacy_policy_20260131.php' : 'privacy_policy.php';
require("template/" . $OJ_TEMPLATE . "/" . $policy_file);



/////////////////////////Common foot
if (file_exists('./include/cache_end.php'))
    require_once('./include/cache_end.php');
?>
