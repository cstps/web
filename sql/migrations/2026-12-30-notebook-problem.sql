-- 데이터 과학·인공지능 문제은행.
-- 문제은행 수업 하나를 만들고, 그 안의 Notebook 활동을 문제로 쓴다.
-- 두 번 실행해도 수업을 다시 만들지 않는다. 기존 테이블은 바꾸지 않는다.

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS notebook_problem_bank (
    course_id INT NOT NULL,
    lesson_id INT NOT NULL,

    PRIMARY KEY (course_id),

    CONSTRAINT fk_notebook_problem_bank_lesson
        FOREIGN KEY (lesson_id, course_id)
        REFERENCES course_lesson (lesson_id, course_id)
        ON DELETE RESTRICT

) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_0900_ai_ci;


CREATE TABLE IF NOT EXISTS notebook_problem (
    activity_id INT NOT NULL,

    -- data: 데이터 과학, ai: 인공지능
    field VARCHAR(8) NOT NULL,
    topic VARCHAR(40) NOT NULL DEFAULT '',

    -- 1 기초, 2 보통, 3 도전
    level TINYINT NOT NULL DEFAULT 1,

    -- 자동 채점 정답(JSON). 학생 화면에는 보내지 않는다.
    answer_key TEXT NOT NULL,

    updated_by VARCHAR(48) NOT NULL,

    created_at DATETIME NOT NULL
        DEFAULT CURRENT_TIMESTAMP,

    updated_at DATETIME NOT NULL
        DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,

    PRIMARY KEY (activity_id),
    KEY idx_notebook_problem_field (field, activity_id),

    CONSTRAINT fk_notebook_problem_notebook
        FOREIGN KEY (activity_id)
        REFERENCES course_notebook (activity_id)
        ON DELETE RESTRICT

) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_0900_ai_ci;


START TRANSACTION;

SET @new_bank = (SELECT COUNT(*) = 0 FROM notebook_problem_bank);

INSERT INTO course
    (course_name, school, school_year, semester, description, status, block_code_clipboard, created_by)
SELECT '데이터 과학·인공지능 문제은행', '', 2027, 1,
       '문제은행이 쓰는 수업입니다. 지우거나 종료하지 마세요.', 1, 0, 'system'
FROM DUAL WHERE @new_bank = 1;

SET @course_id = IF(@new_bank = 1, LAST_INSERT_ID(), 0);

INSERT INTO course_lesson
    (course_id, lesson_no, title, description, sort_order, visible, status, created_by)
SELECT @course_id, 1, '문제', '', 1, 1, 1, 'system'
FROM DUAL WHERE @new_bank = 1;

INSERT INTO notebook_problem_bank (course_id, lesson_id)
SELECT @course_id, LAST_INSERT_ID()
FROM DUAL WHERE @new_bank = 1;

COMMIT;
