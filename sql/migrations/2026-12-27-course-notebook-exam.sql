-- Course Notebook 평가(차시별 수행모드)와 화면 이탈 기록
-- 2026-12-25-course-notebook-grade.sql 다음에 적용한다. 기존 테이블은 변경하지 않는다.

-- Notebook별 평가 설정. 행이 없으면 평가를 쓰지 않는 활동이다.
CREATE TABLE IF NOT EXISTS course_notebook_exam (
    activity_id INT NOT NULL,
    minutes SMALLINT UNSIGNED NOT NULL DEFAULT 50,

    -- 1이면 평가 중이거나 점수를 공개한 뒤에만 학생이 열 수 있다.
    only_open TINYINT(1) NOT NULL DEFAULT 1,

    -- 1이면 평가 중에 다른 Notebook과 학습 자료를 열 수 없다.
    lock_others TINYINT(1) NOT NULL DEFAULT 0,

    -- 1이면 화면을 벗어난 시각과 시간을 기록한다.
    record_leave TINYINT(1) NOT NULL DEFAULT 1,

    -- 객관식 정답과 배점. 학생 화면에는 보내지 않는다.
    answer_key TEXT NOT NULL,

    -- 현재 시각이 두 값 사이이면 평가 중이다.
    started_at DATETIME NULL DEFAULT NULL,
    ends_at DATETIME NULL DEFAULT NULL,

    updated_by VARCHAR(48) NOT NULL,

    updated_at DATETIME NOT NULL
        DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,

    PRIMARY KEY (activity_id),
    KEY idx_course_notebook_exam_ends (ends_at),

    CONSTRAINT fk_course_notebook_exam_notebook
        FOREIGN KEY (activity_id)
        REFERENCES course_notebook (activity_id)
        ON DELETE RESTRICT

) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_0900_ai_ci;


-- 학생이 평가를 시작한 때(kind=start)와 화면을 벗어난 때(hidden, blur).
-- seconds가 NULL이면 아직 돌아오지 않은 것이다.
CREATE TABLE IF NOT EXISTS course_notebook_leave (
    leave_id BIGINT NOT NULL AUTO_INCREMENT,
    activity_id INT NOT NULL,
    user_id VARCHAR(48) NOT NULL,

    -- 학생 화면이 만든 번호. 같은 요청을 다시 보내도 한 번만 기록한다.
    client_id CHAR(16) NOT NULL,

    kind VARCHAR(8) NOT NULL,
    left_at DATETIME NOT NULL,
    seconds INT UNSIGNED NULL DEFAULT NULL,

    PRIMARY KEY (leave_id),
    UNIQUE KEY uq_course_notebook_leave_client (activity_id, user_id, client_id),

    CONSTRAINT fk_course_notebook_leave_notebook
        FOREIGN KEY (activity_id)
        REFERENCES course_notebook (activity_id)
        ON DELETE RESTRICT

) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_0900_ai_ci;
