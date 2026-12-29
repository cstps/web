-- 활동별 평가를 그림(시뮬레이션) 활동에서도 쓰기 위한 변경.
-- 2026-12-27-course-notebook-exam.sql 다음에 한 번만 적용한다.
--
-- 평가 설정과 화면 이탈 기록이 가리키는 곳만 Notebook에서 학습 활동으로 바꾼다.
-- 저장된 자료와 열은 바뀌지 않으며, 이전 버전의 화면도 그대로 동작한다.

ALTER TABLE course_notebook_exam
    DROP FOREIGN KEY fk_course_notebook_exam_notebook,
    ADD CONSTRAINT fk_course_notebook_exam_activity
        FOREIGN KEY (activity_id)
        REFERENCES course_activity (activity_id)
        ON DELETE RESTRICT;

ALTER TABLE course_notebook_leave
    DROP FOREIGN KEY fk_course_notebook_leave_notebook,
    ADD CONSTRAINT fk_course_notebook_leave_activity
        FOREIGN KEY (activity_id)
        REFERENCES course_activity (activity_id)
        ON DELETE RESTRICT;
