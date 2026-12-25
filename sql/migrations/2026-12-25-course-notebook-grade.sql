-- Course Notebook 점수와 의견
-- 2026-12-23-course-notebook-student.sql 다음에 적용한다. 기존 테이블은 변경하지 않는다.

-- 활동별 채점 설정. 행이 없으면 만점 100, 비공개로 본다.
CREATE TABLE IF NOT EXISTS course_notebook_grading (
    activity_id INT NOT NULL,
    max_score SMALLINT UNSIGNED NOT NULL DEFAULT 100,

    -- 1이면 학생이 점수와 의견을 볼 수 있다.
    is_released TINYINT(1) NOT NULL DEFAULT 0,

    updated_by VARCHAR(48) NOT NULL,

    updated_at DATETIME NOT NULL
        DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,

    PRIMARY KEY (activity_id),

    CONSTRAINT fk_course_notebook_grading_notebook
        FOREIGN KEY (activity_id)
        REFERENCES course_notebook (activity_id)
        ON DELETE RESTRICT

) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_0900_ai_ci;


-- 제출본마다 남긴 점수와 의견. 고칠 때마다 새 행을 추가하고 마지막 행을 사용하므로 변경 이력이 남는다.
-- score가 NULL이고 feedback이 비어 있으면 채점을 지운 것이다.
CREATE TABLE IF NOT EXISTS course_notebook_grade (
    grade_id BIGINT NOT NULL AUTO_INCREMENT,
    submission_id BIGINT NOT NULL,
    score DECIMAL(5,1) NULL DEFAULT NULL,
    feedback TEXT NOT NULL,
    graded_by VARCHAR(48) NOT NULL,

    graded_at DATETIME NOT NULL
        DEFAULT CURRENT_TIMESTAMP,

    PRIMARY KEY (grade_id),

    KEY idx_course_notebook_grade_latest (
        submission_id,
        grade_id
    ),

    CONSTRAINT fk_course_notebook_grade_submission
        FOREIGN KEY (submission_id)
        REFERENCES course_notebook_submission (submission_id)
        ON DELETE RESTRICT

) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_0900_ai_ci;
