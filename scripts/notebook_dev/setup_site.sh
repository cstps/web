#!/usr/bin/env bash
# 개발용 사이트 준비. 저장소 최상위 폴더에서 실행한다: bash scripts/notebook_dev/setup_site.sh
#  - 운영 include에서 비밀번호가 없는 공용 파일 6개만 복사한다. db_info.inc.php는 복사하지 않는다.
#  - 만들어지는 파일은 .gitignore 대상이거나 저장소 밖에 있다.
set -euo pipefail

LIVE=${LIVE_INCLUDE:-/home/judge/src/web/include}
ROOT=$(cd "$(dirname "$0")/../.." && pwd)
BASE=$(dirname "$ROOT")

[ "$ROOT" != "$(dirname "$LIVE")" ] || { echo "[중단] 운영 폴더에서는 실행할 수 없습니다."; exit 1; }
[ -f "$BASE/notebook-dev-db.cnf" ] || { echo "[중단] 개발용 DB 접속 정보가 없습니다."; exit 1; }
if [ -e "$ROOT/include/db_info.inc.php" ] && ! grep -q NOTEBOOK-DEV-SITE "$ROOT/include/db_info.inc.php"; then
    echo "[중단] 다른 설정의 include/db_info.inc.php가 있습니다."; exit 1
fi

for f in const.inc.php memcache.php setlang.php cookie_helper.php csrf_check.php jquery-latest.js; do
    if [ -r "$LIVE/$f" ]; then cat "$LIVE/$f"; else sudo cat "$LIVE/$f"; fi > "$ROOT/include/$f"
done
cp "$ROOT/scripts/notebook_dev/site_db_info.php" "$ROOT/include/db_info.inc.php"
mkdir -p -m 700 "$BASE/site-data" "$BASE/site-data/files" "$BASE/site-data/sessions"
echo "[1/2] 개발용 사이트 설정 완료"
echo "[2/2] $(php "$ROOT/scripts/notebook_dev/site_seed.php")"

cd "$ROOT"
[ -z "$(git status --porcelain -- include | grep -vE 'course_notebook\.inc\.php$' || true)" ] ||
    { echo "[주의] include에 Git 대상 변경이 있습니다. 출력을 확인해 주세요."; git status --short -- include; }
