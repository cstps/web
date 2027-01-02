#!/usr/bin/env python3
"""
Nginx 접속 기록에서 날짜별 방문 횟수를 세어 visit_stats 테이블에 저장한다. (root로 실행)

  visit_stats.py check   읽을 수 있는지 확인한다. 아무것도 저장하지 않는다.
  visit_stats.py all     남아 있는 기록 전체를 센다. 처음 한 번만 실행한다.
  visit_stats.py         어제와 오늘을 다시 센다. 한 시간마다 자동으로 실행한다.

IP 주소는 같은 사람을 두 번 세지 않으려고 계산하는 동안에만 쓰고 저장하지 않는다.
"""
import collections
import datetime as dt
import glob
import gzip
import os
import re
import subprocess
import sys

LOG = os.environ.get('VISIT_LOG', '/var/log/nginx/access.log')
WEB = os.environ.get('VISIT_WEB', '/home/judge/src/web')
DB = os.environ.get('VISIT_DB', 'jol')

LINE = re.compile(r'^(\S+) \S+ .*?\[(\d\d)/(\w{3})/(\d{4}):(\d\d):[^\]]*\] "(\S+) (\S+)[^"]*" (\d{3}) .*"([^"]*)"\s*$')
MONTH = {m: i + 1 for i, m in enumerate('Jan Feb Mar Apr May Jun Jul Aug Sep Oct Nov Dec'.split())}
BOT = re.compile(r'bot|crawl|spider|slurp|scan|preview|monitor|curl|wget|python|java/|go-http|httpclient|headless|okhttp|yeti|facebookexternal', re.I)
DEVICES = (('맥·아이패드', 'iPad'), ('아이폰', 'iPhone'), ('안드로이드', 'Android'), ('윈도우', 'Windows NT'),
           ('맥·아이패드', 'Macintosh'), ('크롬북', 'CrOS'), ('리눅스', 'Linux'))


def pages():
    """화면을 그리는 PHP 파일만 고른다. 저장, 자동 확인, 그림 주소는 방문으로 세지 않는다."""
    found = set()
    for path in glob.glob(WEB + '/*.php'):
        with open(path, encoding='utf-8', errors='ignore') as f:
            text = f.read()
        if re.search(r'(template/|TEMPLATE).*\.php|header\.php', text) and 'ajax' not in os.path.basename(path):
            found.add(os.path.basename(path))
    return found


def files(everything):
    names = [LOG, LOG + '.1', LOG + '.2', LOG + '.2.gz']
    if everything:
        names = sorted(glob.glob(LOG + '*'))
    return [n for n in names if os.path.isfile(n)]


def read(names, first):
    """날짜마다 {(종류, 이름): 횟수}를 만든다."""
    screen, counts, people = pages(), collections.defaultdict(collections.Counter), collections.defaultdict(set)
    lines = bad = 0
    for name in names:
        with (gzip.open if name.endswith('.gz') else open)(name, 'rt', encoding='utf-8', errors='replace') as f:
            for line in f:
                lines += 1
                m = LINE.match(line)
                if not m:
                    bad += 1
                    continue
                ip, d, mon, y, hour, method, url, status, agent = m.groups()
                if method != 'GET' or status != '200' or BOT.search(agent) or len(agent) < 20 or mon not in MONTH:
                    continue
                page = url.split('?')[0].lstrip('/') or 'index.php'
                if page.startswith('class-share/'):
                    if '.' in page.rsplit('/', 1)[-1] and not page.endswith('/index.php') or '/admin' in page:
                        continue
                    page = 'class-share/'
                elif page not in screen:
                    continue
                day = dt.date(int(y), MONTH[mon], int(d))
                if first and day < first:
                    continue
                device = next((n for n, word in DEVICES if word in agent), '그 밖')
                count = counts[day]
                count['view', ''] += 1
                count['page', page] += 1
                count['hour', hour] += 1
                if (ip, agent) not in people[day]:
                    people[day].add((ip, agent))
                    count['visitor', ''] += 1
                    count['device', device] += 1
    return counts, lines, bad


def mysql(sql):
    done = subprocess.run(['mysql', '--default-character-set=utf8mb4', '-N', '-B', DB], input="SET time_zone = '+09:00';\n" + sql,
                          stdout=subprocess.PIPE, stderr=subprocess.PIPE, universal_newlines=True)
    if done.returncode:
        sys.exit('DB 오류: ' + done.stderr.strip()[:300])
    return done.stdout


def save(counts, first):
    out = ['START TRANSACTION;']
    for day, count in sorted(counts.items()):
        out.append("DELETE FROM visit_stats WHERE day = '%s' AND kind IN ('visitor', 'view', 'page', 'hour', 'device');" % day)
        out.append('INSERT INTO visit_stats (day, kind, name, hits) VALUES ' + ', '.join(
            "('%s', '%s', '%s', %d)" % (day, kind, name.replace('\\', '').replace("'", '')[:100], hits)
            for (kind, name), hits in sorted(count.items())) + ';')
    # 로그인한 회원 수와 제출 수. 나중에 회원 자료를 지워도 이미 센 숫자는 줄지 않게 큰 값을 남긴다.
    for kind, what, table, column, more in (
            ('member', 'COUNT(DISTINCT user_id)', 'loginlog', 'time', " AND password = 'login ok'"),
            ('submit', 'COUNT(*)', 'solution', 'in_date', '')):
        since = "'%s'" % first if first else "'2000-01-01'"
        out.append("INSERT INTO visit_stats (day, kind, name, hits) SELECT day, '%s', '', n FROM (SELECT DATE(%s) AS day, %s AS n FROM %s "
                   "WHERE %s >= %s%s GROUP BY DATE(%s)) AS t ON DUPLICATE KEY UPDATE hits = GREATEST(hits, t.n);"
                   % (kind, column, what, table, column, since, more, column))
    out.append('COMMIT;')
    mysql('\n'.join(out))


def main():
    mode = sys.argv[1] if len(sys.argv) > 1 else ''
    if mode not in ('', 'check', 'all'):
        sys.exit(__doc__)
    first = None if mode else dt.date.today() - dt.timedelta(days=1)
    names = files(bool(mode))
    if not names:
        sys.exit('접속 기록을 찾지 못했습니다: ' + LOG)
    counts, lines, bad = read(names, first)
    if mode == 'check':
        print('접속 기록 파일 %d개, %d줄 (읽지 못한 줄 %d개)' % (len(names), lines, bad))
        for day, c in sorted(counts.items()):
            print('  %s  방문자 %d명, 화면 %d번' % (day, c['visitor', ''], c['view', '']))
        return
    save(counts, first)
    if mode:
        print('%d일치를 저장했습니다.' % len(counts))


main()
