-- 데이터 시각화(CODAP) 활동의 평가.
-- 2026-12-30-course-codap.sql 다음에 한 번만 적용한다.
--
-- 평가 중의 작업을 평소 작업과 따로 저장하기 위해 저장본에 평가 시작 시각을 더한다.
-- 평소 작업은 1000-01-01 00:00:00이다. 지금 있는 작업은 모두 평소 작업이 되며 지워지지 않는다.

ALTER TABLE course_codap_draft
    ADD COLUMN exam_started DATETIME NOT NULL DEFAULT '1000-01-01 00:00:00' AFTER user_id,
    DROP PRIMARY KEY,
    ADD PRIMARY KEY (activity_id, user_id, exam_started);
