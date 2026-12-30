-- 수업 제출물 내려받기 기록: 누가 언제 어느 범위를 받았는지 남긴다.
-- 새 테이블만 만든다. 기존 테이블의 구조와 자료는 변경하지 않는다. 여러 번 실행해도 된다.

CREATE TABLE IF NOT EXISTS course_work_export (
    export_id BIGINT NOT NULL AUTO_INCREMENT,
    course_id INT NOT NULL,

    -- 내려받은 교사
    user_id VARCHAR(48) NOT NULL,

    -- 학생 한 명만 받았으면 그 아이디, 전체이면 NULL
    student_id VARCHAR(48) NULL,

    -- 사람이 읽는 범위 설명 (차시, 활동 종류, 마지막/모든 제출)
    scope VARCHAR(200) NOT NULL,

    file_count INT UNSIGNED NOT NULL DEFAULT 0,
    started_at DATETIME NOT NULL
        DEFAULT CURRENT_TIMESTAMP,

    -- 끝까지 보냈을 때만 채운다.
    finished_at DATETIME NULL,

    PRIMARY KEY (export_id),
    KEY idx_course_work_export_course (course_id, export_id),

    CONSTRAINT fk_course_work_export_course
        FOREIGN KEY (course_id)
        REFERENCES course (course_id)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
