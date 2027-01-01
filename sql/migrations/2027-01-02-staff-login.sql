-- 관리 권한 계정의 로그인 보호(인증 앱, 해외 접속 허용 기간).
-- 새 테이블만 만든다. 기존 테이블의 구조와 자료는 변경하지 않는다. 여러 번 실행해도 된다.

CREATE TABLE IF NOT EXISTS staff_otp (
    user_id VARCHAR(48) NOT NULL PRIMARY KEY,
    secret CHAR(32) NOT NULL,
    -- 마지막으로 쓴 번호의 30초 구간. 같은 번호를 다시 쓰지 못하게 한다.
    last_step BIGINT NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS staff_otp_recovery (
    user_id VARCHAR(48) NOT NULL,
    code_hash CHAR(64) NOT NULL,
    used_at DATETIME NULL,
    PRIMARY KEY (user_id, code_hash)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS staff_otp_device (
    token_hash CHAR(64) NOT NULL PRIMARY KEY,
    user_id VARCHAR(48) NOT NULL,
    -- 비밀번호가 바뀌면 달라져서 기억한 컴퓨터가 풀린다.
    password_mark CHAR(64) NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    expires_at DATETIME NOT NULL,
    KEY idx_staff_otp_device_user (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS staff_abroad (
    user_id VARCHAR(48) NOT NULL PRIMARY KEY,
    allowed_until DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
