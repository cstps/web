-- 코딩 문제의 교사 공유(allow_reuse): 기본값을 공유 안 함으로 바꾸고, 복사한 원본 번호를 남긴다.
-- 한 번만 적용한다. 문제 내용, 테스트 데이터, 제출 기록, 이미 대회에 넣은 문제는 바뀌지 않는다.

ALTER TABLE problem
    ALTER COLUMN allow_reuse SET DEFAULT 0,
    -- 다른 문제를 복사해 만들었으면 원본 번호, 직접 만들었으면 NULL
    ADD COLUMN copied_from INT NULL;

-- 공유하면 테스트 데이터까지 복사할 수 있게 되므로 지금 있는 문제도 모두 끈 상태에서 시작한다.
UPDATE problem
SET allow_reuse = 0;
