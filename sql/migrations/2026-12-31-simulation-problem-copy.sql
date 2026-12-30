-- 그림 문제: 다른 문제를 복사해 만든 문제에 원본 번호를 남긴다.
-- 2026-10-23-simulation-problem-bank.sql 다음에 한 번만 적용한다. 저장된 문제와 제출은 바뀌지 않는다.

ALTER TABLE simulation_problem
    -- 복사한 원본 문제 번호. 직접 만든 문제는 NULL
    ADD COLUMN copied_from BIGINT NULL;
