-- Course 데이터 시각화 활동 (CODAP)
-- 새 테이블만 만든다. 기존 테이블의 구조와 자료는 변경하지 않는다. 여러 번 실행해도 된다.

-- 활동 설정: 학생에게 묻는 질문, 제출 허용, 만점, 점수 공개
CREATE TABLE IF NOT EXISTS course_codap (
    activity_id INT NOT NULL,

    -- [{"id": "...", "text": "..."}] 형식
    questions_json TEXT NOT NULL,

    allow_submit TINYINT(1) NOT NULL DEFAULT 1,
    max_score SMALLINT UNSIGNED NOT NULL DEFAULT 100,

    -- 1이면 학생이 점수와 의견을 볼 수 있다.
    is_released TINYINT(1) NOT NULL DEFAULT 0,

    -- 여러 화면에서 동시에 고칠 때의 덮어쓰기 방지
    revision BIGINT UNSIGNED NOT NULL DEFAULT 1,
    updated_by VARCHAR(48) NOT NULL,

    created_at DATETIME NOT NULL
        DEFAULT CURRENT_TIMESTAMP,

    updated_at DATETIME NOT NULL
        DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,

    PRIMARY KEY (activity_id),

    CONSTRAINT fk_course_codap_activity
        FOREIGN KEY (activity_id)
        REFERENCES course_activity (activity_id)
        ON DELETE RESTRICT

) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_0900_ai_ci;


-- 활동을 열 때 CODAP에 넣는 CSV. 실제 파일은 웹 공개 경로 밖의 /home/judge/course_files 에 저장한다.
CREATE TABLE IF NOT EXISTS course_codap_file (
    file_id INT NOT NULL AUTO_INCREMENT,
    activity_id INT NOT NULL,

    original_name VARCHAR(120)
        CHARACTER SET utf8mb4
        COLLATE utf8mb4_bin
        NOT NULL,

    stored_name VARCHAR(80)
        CHARACTER SET ascii
        COLLATE ascii_bin
        NOT NULL,

    mime_type VARCHAR(127) NOT NULL,
    file_size BIGINT UNSIGNED NOT NULL,

    file_sha256 CHAR(64)
        CHARACTER SET ascii
        COLLATE ascii_bin
        NOT NULL,

    created_at DATETIME NOT NULL
        DEFAULT CURRENT_TIMESTAMP,

    PRIMARY KEY (file_id),
    UNIQUE KEY uk_course_codap_file_stored (stored_name),
    UNIQUE KEY uk_course_codap_file_name (activity_id, original_name),

    CONSTRAINT fk_course_codap_file_codap
        FOREIGN KEY (activity_id)
        REFERENCES course_codap (activity_id)
        ON DELETE RESTRICT

) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_0900_ai_ci;


-- 학생별 작업 중인 내용
CREATE TABLE IF NOT EXISTS course_codap_draft (
    activity_id INT NOT NULL,
    user_id VARCHAR(48) NOT NULL,

    -- CODAP 문서(JSON)를 gzip으로 줄인 것. 아직 없으면 NULL
    document_gz MEDIUMBLOB NULL,

    document_sha256 CHAR(64)
        CHARACTER SET ascii
        COLLATE ascii_bin
        NOT NULL DEFAULT '',

    -- {"질문 id": "답"} 형식
    answers_json MEDIUMTEXT NOT NULL,

    -- 교사 확인용 참고 값. 학생 화면이 보낸다.
    graph_count SMALLINT UNSIGNED NOT NULL DEFAULT 0,

    -- 여러 기기에서 저장할 때의 덮어쓰기 방지
    revision BIGINT UNSIGNED NOT NULL DEFAULT 1,

    created_at DATETIME NOT NULL
        DEFAULT CURRENT_TIMESTAMP,

    updated_at DATETIME NOT NULL
        DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,

    PRIMARY KEY (activity_id, user_id),

    CONSTRAINT fk_course_codap_draft_codap
        FOREIGN KEY (activity_id)
        REFERENCES course_codap (activity_id)
        ON DELETE RESTRICT

) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_0900_ai_ci;


-- 제출본. 제출한 뒤에는 수정하지 않는다.
CREATE TABLE IF NOT EXISTS course_codap_submission (
    submission_id BIGINT NOT NULL AUTO_INCREMENT,
    activity_id INT NOT NULL,
    user_id VARCHAR(48) NOT NULL,
    submission_no INT NOT NULL,

    document_gz MEDIUMBLOB NOT NULL,

    -- 제출할 때의 질문과 답. 교사가 나중에 질문을 고쳐도 바뀌지 않는다.
    answers_json MEDIUMTEXT NOT NULL,

    -- 제출할 때의 그래프 그림(PNG, base64) 목록. 학생 화면이 만든 참고 그림이다.
    images_json MEDIUMTEXT NOT NULL,

    -- 문서와 답으로 만든 값. 같은 내용을 두 번 제출하지 않게 한다.
    content_sha256 CHAR(64)
        CHARACTER SET ascii
        COLLATE ascii_bin
        NOT NULL,

    graph_count SMALLINT UNSIGNED NOT NULL DEFAULT 0,

    submitted_at DATETIME NOT NULL
        DEFAULT CURRENT_TIMESTAMP,

    PRIMARY KEY (submission_id),
    UNIQUE KEY uk_course_codap_submission_no (activity_id, user_id, submission_no),

    CONSTRAINT fk_course_codap_submission_codap
        FOREIGN KEY (activity_id)
        REFERENCES course_codap (activity_id)
        ON DELETE RESTRICT

) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_0900_ai_ci;


-- 제출본마다 남긴 점수와 의견. 고칠 때마다 새 행을 추가하고 마지막 행을 사용하므로 변경 이력이 남는다.
CREATE TABLE IF NOT EXISTS course_codap_grade (
    grade_id BIGINT NOT NULL AUTO_INCREMENT,
    submission_id BIGINT NOT NULL,
    score DECIMAL(5,1) NULL DEFAULT NULL,
    -- JSON 문자열
    feedback TEXT NOT NULL,
    graded_by VARCHAR(48) NOT NULL,

    graded_at DATETIME NOT NULL
        DEFAULT CURRENT_TIMESTAMP,

    PRIMARY KEY (grade_id),
    KEY idx_course_codap_grade_latest (submission_id, grade_id),

    CONSTRAINT fk_course_codap_grade_submission
        FOREIGN KEY (submission_id)
        REFERENCES course_codap_submission (submission_id)
        ON DELETE RESTRICT

) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_0900_ai_ci;
