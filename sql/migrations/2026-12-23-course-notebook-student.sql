-- Course Notebook 학생 작업과 제출
-- 2026-12-23-course-notebook.sql 다음에 적용한다. 기존 테이블은 변경하지 않는다.

-- 학생별 작업 중인 내용. 실행 결과는 저장하지 않는다.
-- 수행모드 작업은 시작 시각별로 따로 보관하고, 평소 작업은 1000-01-01을 쓴다.
CREATE TABLE IF NOT EXISTS course_notebook_draft (
    activity_id INT NOT NULL,
    user_id VARCHAR(48) NOT NULL,
    performance_started_at DATETIME NOT NULL DEFAULT '1000-01-01 00:00:00',

    content_json MEDIUMTEXT NOT NULL,

    -- 작업을 시작하거나 확인한 교사 원본의 버전
    base_revision BIGINT UNSIGNED NOT NULL,

    -- 여러 기기에서 저장할 때의 덮어쓰기 방지
    revision BIGINT UNSIGNED NOT NULL DEFAULT 1,

    -- 교사 확인용 진행 상황. 학생 화면이 보낸 참고 값이다.
    total_cells SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    run_cells SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    error_cells SMALLINT UNSIGNED NOT NULL DEFAULT 0,

    created_at DATETIME NOT NULL
        DEFAULT CURRENT_TIMESTAMP,

    updated_at DATETIME NOT NULL
        DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,

    PRIMARY KEY (activity_id, user_id, performance_started_at),

    CONSTRAINT fk_course_notebook_draft_notebook
        FOREIGN KEY (activity_id)
        REFERENCES course_notebook (activity_id)
        ON DELETE RESTRICT

) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_0900_ai_ci;


-- 제출본. 제출한 뒤에는 수정하지 않는다. 표와 그림 등 실행 결과를 함께 보관한다.
CREATE TABLE IF NOT EXISTS course_notebook_submission (
    submission_id BIGINT NOT NULL AUTO_INCREMENT,
    activity_id INT NOT NULL,
    user_id VARCHAR(48) NOT NULL,
    submission_no INT NOT NULL,

    content_json MEDIUMTEXT NOT NULL,

    content_sha256 CHAR(64)
        CHARACTER SET ascii
        COLLATE ascii_bin
        NOT NULL,

    total_cells SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    run_cells SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    error_cells SMALLINT UNSIGNED NOT NULL DEFAULT 0,

    submitted_at DATETIME NOT NULL
        DEFAULT CURRENT_TIMESTAMP,

    PRIMARY KEY (submission_id),

    UNIQUE KEY uk_course_notebook_submission_no (
        activity_id,
        user_id,
        submission_no
    ),

    CONSTRAINT fk_course_notebook_submission_notebook
        FOREIGN KEY (activity_id)
        REFERENCES course_notebook (activity_id)
        ON DELETE RESTRICT

) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_0900_ai_ci;
