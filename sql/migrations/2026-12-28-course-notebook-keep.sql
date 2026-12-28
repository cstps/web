-- 학생이 Notebook에서 쓰는 파일을 수업 단위로 보관한다 (수행평가의 공공 데이터 등)
-- 2026-12-27-course-notebook-exam.sql 다음에 적용한다. 기존 테이블은 변경하지 않는다.

-- 행이 있는 Notebook에서만 학생이 파일을 보관하고 꺼내 쓸 수 있다.
CREATE TABLE IF NOT EXISTS course_notebook_keep (
    activity_id INT NOT NULL,
    updated_by VARCHAR(48) NOT NULL,

    created_at DATETIME NOT NULL
        DEFAULT CURRENT_TIMESTAMP,

    PRIMARY KEY (activity_id),

    CONSTRAINT fk_course_notebook_keep_notebook
        FOREIGN KEY (activity_id)
        REFERENCES course_notebook (activity_id)
        ON DELETE RESTRICT

) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_0900_ai_ci;


-- 학생이 보관한 파일. 실제 파일은 수업 자료와 같은 /home/judge/course_files 에 저장한다.
CREATE TABLE IF NOT EXISTS course_notebook_student_file (
    file_id INT NOT NULL AUTO_INCREMENT,
    course_id INT NOT NULL,
    user_id VARCHAR(48) NOT NULL,

    -- 코드에서 쓰는 파일 이름이므로 한 학생 안에서 겹치지 않아야 한다.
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

    UNIQUE KEY uk_course_notebook_student_file_stored (
        stored_name
    ),

    UNIQUE KEY uk_course_notebook_student_file_name (
        course_id,
        user_id,
        original_name
    ),

    CONSTRAINT fk_course_notebook_student_file_course
        FOREIGN KEY (course_id)
        REFERENCES course (course_id)
        ON DELETE RESTRICT

) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_0900_ai_ci;
