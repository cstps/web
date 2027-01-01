-- 학생 화면의 ‘할 일’: 학생이 마지막으로 본 점수·의견을 기억한다.
-- 새 테이블만 만든다. 기존 테이블의 구조와 자료는 변경하지 않는다. 여러 번 실행해도 된다.

CREATE TABLE IF NOT EXISTS course_feedback_seen (
    activity_id INT NOT NULL,
    user_id VARCHAR(48) NOT NULL,

    -- 활동 종류에 따라 course_notebook_grade 또는 course_codap_grade의 번호
    grade_id BIGINT NOT NULL,
    seen_at DATETIME NOT NULL
        DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,

    PRIMARY KEY (activity_id, user_id),

    CONSTRAINT fk_course_feedback_seen_activity
        FOREIGN KEY (activity_id)
        REFERENCES course_activity (activity_id)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- 지금까지 공개한 점수·의견은 이미 본 것으로 넣어, 한꺼번에 ‘새 의견’으로 나오지 않게 한다.
INSERT IGNORE INTO course_feedback_seen (activity_id, user_id, grade_id)
SELECT s.activity_id, s.user_id, MAX(g.grade_id)
FROM course_notebook_grade g
INNER JOIN course_notebook_submission s ON s.submission_id = g.submission_id
INNER JOIN course_notebook_grading r ON r.activity_id = s.activity_id AND r.is_released = 1
GROUP BY s.activity_id, s.user_id;

INSERT IGNORE INTO course_feedback_seen (activity_id, user_id, grade_id)
SELECT s.activity_id, s.user_id, MAX(g.grade_id)
FROM course_codap_grade g
INNER JOIN course_codap_submission s ON s.submission_id = g.submission_id
INNER JOIN course_codap r ON r.activity_id = s.activity_id AND r.is_released = 1
GROUP BY s.activity_id, s.user_id;
