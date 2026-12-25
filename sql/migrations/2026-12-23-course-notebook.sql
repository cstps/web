-- Course Notebook 활동 (데이터 과학 수업)
-- 새 테이블만 만든다. 기존 Course, Lesson, Activity 데이터와 구조는 변경하지 않는다.

-- 교사가 만든 Notebook 원본. 학생 작업은 여기에 저장하지 않는다.
CREATE TABLE IF NOT EXISTS course_notebook (
    activity_id INT NOT NULL,

    -- ipynb(nbformat 4) 형식. 실행 결과는 저장하지 않는다.
    content_json MEDIUMTEXT NOT NULL,

    -- 여러 화면에서 동시에 고칠 때의 덮어쓰기 방지
    revision BIGINT UNSIGNED NOT NULL DEFAULT 1,

    allow_submit TINYINT(1) NOT NULL DEFAULT 1,
    updated_by VARCHAR(48) NOT NULL,

    created_at DATETIME NOT NULL
        DEFAULT CURRENT_TIMESTAMP,

    updated_at DATETIME NOT NULL
        DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,

    PRIMARY KEY (activity_id),

    CONSTRAINT fk_course_notebook_activity
        FOREIGN KEY (activity_id)
        REFERENCES course_activity (activity_id)
        ON DELETE RESTRICT

) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_0900_ai_ci;


-- Notebook에서 읽을 수업 자료 (CSV, Excel 등)
-- 실제 파일은 웹 공개 경로 밖의 /home/judge/course_files 에 저장한다.
CREATE TABLE IF NOT EXISTS course_notebook_file (
    file_id INT NOT NULL AUTO_INCREMENT,
    activity_id INT NOT NULL,

    -- 코드에서 쓰는 파일 이름이므로 한 활동 안에서 겹치지 않아야 한다.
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

    UNIQUE KEY uk_course_notebook_file_stored (
        stored_name
    ),

    UNIQUE KEY uk_course_notebook_file_name (
        activity_id,
        original_name
    ),

    CONSTRAINT fk_course_notebook_file_notebook
        FOREIGN KEY (activity_id)
        REFERENCES course_notebook (activity_id)
        ON DELETE RESTRICT

) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_0900_ai_ci;
