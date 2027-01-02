-- 수업을 종료한 날. 학생 자료의 보관 기간(종료 후 1년)을 세는 데 쓴다.
-- 한 번만 적용한다. 진행 중인 수업은 NULL이며, 이미 종료된 수업은 마지막으로 바뀐 날을 종료한 날로 본다.

ALTER TABLE course ADD COLUMN ended_at DATETIME NULL DEFAULT NULL AFTER updated_at;

UPDATE course SET ended_at = COALESCE(updated_at, created_at) WHERE status = 0;
