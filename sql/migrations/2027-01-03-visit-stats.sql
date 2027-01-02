-- 자체 방문 통계. 날짜별 횟수만 저장하고 아이디와 IP 주소는 저장하지 않는다.
CREATE TABLE IF NOT EXISTS visit_stats (
    day DATE NOT NULL,
    kind VARCHAR(10) CHARACTER SET ascii COLLATE ascii_bin NOT NULL COMMENT 'visitor, view, member, submit, hour, page, device',
    name VARCHAR(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL DEFAULT '',
    hits INT UNSIGNED NOT NULL,
    PRIMARY KEY (day, kind, name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
