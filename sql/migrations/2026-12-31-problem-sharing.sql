-- 문제은행: 교사 공유 설정과 데이터 시각화 문제.
-- 2026-12-30-notebook-problem.sql, 2026-12-30-course-codap.sql 다음에 한 번만 적용한다.
-- 저장된 문제와 제출은 바뀌지 않으며, 지금 있는 문제는 모두 공유하지 않음(private)이 된다.

ALTER TABLE notebook_problem
    -- private: 만든 교사와 관리자만, shared: 다른 교사가 보고 복사할 수 있음
    ADD COLUMN sharing VARCHAR(8) NOT NULL DEFAULT 'private' AFTER level,

    -- Notebook이 아닌 활동(데이터 시각화)도 문제로 쓸 수 있게 가리키는 곳을 넓힌다.
    DROP FOREIGN KEY fk_notebook_problem_notebook,
    ADD CONSTRAINT fk_notebook_problem_activity
        FOREIGN KEY (activity_id)
        REFERENCES course_activity (activity_id)
        ON DELETE RESTRICT;
