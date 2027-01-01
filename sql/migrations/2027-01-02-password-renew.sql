-- 비밀번호를 새 방식으로 저장하고, 지금 있는 계정은 다음 로그인 때 새 비밀번호를 정하게 한다.
-- 한 번만 적용한다. 지금 비밀번호와 회원 정보는 바뀌지 않는다.

-- 새 방식은 60자이므로 칸이 좁으면 늘린다.
SET @password_length = (
    SELECT CHARACTER_MAXIMUM_LENGTH
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'password'
);
SET @password_sql = IF(
    @password_length < 100,
    'ALTER TABLE users MODIFY COLUMN password VARCHAR(100) NULL DEFAULT NULL',
    'DO 0'
);
PREPARE password_statement FROM @password_sql;
EXECUTE password_statement;
DEALLOCATE PREPARE password_statement;

ALTER TABLE users
    -- 1이면 로그인할 때 새 비밀번호를 정해야 한다.
    ADD COLUMN must_change_password TINYINT NOT NULL DEFAULT 0;

UPDATE users
SET must_change_password = 1;
