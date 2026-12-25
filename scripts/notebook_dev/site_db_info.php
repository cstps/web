<?php
// NOTEBOOK-DEV-SITE
// 개발용 사이트 설정. setup_site.sh가 include/db_info.inc.php로 복사한다. (Git에는 올라가지 않음)
// 비밀번호는 이 파일에 없고 ~/1024kr-dev/notebook-dev-db.cnf 에서 읽는다.

if (PHP_SAPI !== 'cli-server' && PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$dev_base = dirname(__DIR__, 2);
$dev_cnf = parse_ini_file($dev_base . '/notebook-dev-db.cnf');

if (!is_array($dev_cnf) || ($dev_cnf['database'] ?? '') !== 'jol_notebook_dev') {
    http_response_code(500);
    exit('개발용 DB 접속 정보가 올바르지 않습니다.');
}

$DB_HOST = 'localhost';
$DB_NAME = $dev_cnf['database'];
$DB_USER = $dev_cnf['user'];
$DB_PASS = $dev_cnf['password'];
unset($dev_cnf);

define('COURSE_NOTEBOOK_DEV_FILE_DIR', $dev_base . '/site-data/files');

$OJ_NAME = 'NBDEV';
$OJ_HOME = './';
$OJ_ADMIN = 'dev@localhost';
$OJ_DATA = $dev_base . '/site-data/none';
$OJ_LANG = 'ko';
$OJ_TEMPLATE = 'syzoj';
$OJ_CSS = 'white.css';
$OJ_CDN_URL = '';
$OJ_LANGMASK = 2097076;
$OJ_FRIENDLY_LEVEL = 3;
$OJ_LOGIN_MOD = 'hustoj';
$OJ_NOIP_KEYWORD = 'noip';
$OJ_RANK_HIDDEN = '';
$OJ_MARK = 'mark';
$OJ_KEEP_TIME = '30';
$OJ_BEIAN = false;
$OJ_BBS = false;
$OJ_ONLINE = $OJ_SIM = $OJ_DICT = $OJ_VCODE = $OJ_MAIL = $OJ_MEMCACHE = $OJ_REDIS = false;
$OJ_SAE = $OJ_UDP = $OJ_PRINTER = $OJ_REGISTER = $OJ_NEED_LOGIN = $OJ_LONG_LOGIN = false;
$OJ_AUTO_SHARE = $OJ_OI_MODE = $OJ_BENCHMARK_MODE = $OJ_SaaS_ENABLE = $OJ_FREE_PRACTICE = false;
$OJ_ACE_EDITOR = $OJ_SHOW_DIFF = $OJ_TEST_RUN = $OJ_MATHJAX = false;
$OJ_RANK_LOCK_PERCENT = $OJ_RANK_LOCK_DELAY = $OJ_ON_SITE_TEAM_TOTAL = 0;
$OJ_WEIBO_AUTH = $OJ_RR_AUTH = $OJ_QQ_AUTH = false;
$domain = $DOMAIN = 'localhost';

ini_set('session.save_path', $dev_base . '/site-data/sessions');
session_name('NBDEVSESSID');
@session_start();
date_default_timezone_set('Asia/Seoul');

require_once(__DIR__ . '/pdo.php');
require_once(__DIR__ . '/../lang/' . $OJ_LANG . '.php');
pdo_query("SET time_zone = '+9:00'");
