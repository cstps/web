<?php

// 개발용 DB에 시험 계정과 수업을 넣는다. 이미 있으면 아무것도 하지 않는다.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$cnf = parse_ini_file(dirname(__DIR__, 3) . '/notebook-dev-db.cnf');

if (!is_array($cnf) || ($cnf['database'] ?? '') !== 'jol_notebook_dev') {
    exit("[중단] 개발용 DB 접속 정보가 올바르지 않습니다.\n");
}

$db = new PDO(
    'mysql:host=localhost;dbname=jol_notebook_dev;charset=utf8mb4', $cnf['user'], $cnf['password'],
    array(PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION)
);

if (intval($db->query('SELECT COUNT(*) FROM course')->fetchColumn()) > 0) {
    exit("시험 수업이 이미 있습니다.\n");
}

// 기본값이 없는 열이 있어도 시험 자료를 넣을 수 있게 한다.
$db->exec("SET SESSION sql_mode = ''");
$db->beginTransaction();

$run = function ($sql, $values) use ($db) {
    $db->prepare($sql)->execute($values);
};

foreach (array(
    'dev_teacher' => '담당 교사', 'dev_other_teacher' => '다른 교사',
    'dev_student' => '시험 학생', 'dev_outsider' => '비수강 학생'
) as $id => $nick) {
    $run("INSERT INTO users (user_id, nick, school, password) VALUES (?, ?, '개발 시험', '!')", array($id, $nick));
}

foreach (array(array(1, '데이터 과학 (개발 시험)', 'dev_teacher'), array(2, '다른 수업', 'dev_other_teacher')) as $c) {
    $run(
        "INSERT INTO course (course_id, course_name, school, school_year, semester, description, status, created_by)
         VALUES (?, ?, '개발 시험', 2027, 1, '', 1, ?)",
        $c
    );
    $run("INSERT INTO course_teacher (course_id, user_id, role, status) VALUES (?, ?, 'owner', 1)", array($c[0], $c[2]));
}

$run("INSERT INTO course_student (course_id, user_id, student_no, status) VALUES (1, 'dev_student', '10101', 1)", array());

foreach (array(1 => '데이터 과학의 이해', 2 => '데이터 전처리와 시각화') as $no => $title) {
    $run(
        "INSERT INTO course_lesson (course_id, lesson_no, title, description, sort_order, visible, status, created_by)
         VALUES (1, ?, ?, '', ?, 1, 1, 'dev_teacher')",
        array($no, $title, $no)
    );
}

$db->commit();
echo "시험 계정 4개, 수업 2개, 차시 2개를 넣었습니다.\n";
