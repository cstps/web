#!/usr/bin/env python3
"""관리 권한 계정의 로그인 보호를 서버에서 관리한다.

  sudo python3 staff_login.py status            등록 상태를 본다
  sudo python3 staff_login.py reset 아이디       인증 앱 등록을 지운다(다음 로그인 때 새로 등록)
  sudo python3 staff_login.py abroad 아이디 일수  해외 로그인을 정한 날만큼 허용한다(최대 90일)
  sudo python3 staff_login.py home 아이디        해외 로그인 허용을 끝낸다
"""
import os, re, subprocess, sys

DB = os.environ.get('T_DB', 'jol')
RIGHTS = ("'administrator','problem_editor','contest_creator','source_browser',"
          "'password_setter','system_config_manager','http_judge'")


def sql(text, table=False):
    command = ['mysql', '--user=root', '--protocol=socket', '--default-character-set=utf8mb4']
    command += ['-t'] if table else ['-N', '-B']
    result = subprocess.run(command + [DB], input=text, stdout=subprocess.PIPE, stderr=subprocess.PIPE,
                            universal_newlines=True)
    if result.returncode:
        sys.exit('멈췄습니다. DB 명령에 실패했습니다: ' + result.stderr.strip()[:200])
    return result.stdout.strip()


def account(text):
    if not re.fullmatch(r'[A-Za-z0-9_.@-]{1,48}', text):
        sys.exit('멈췄습니다. 아이디의 모양이 올바르지 않습니다.')
    if sql("SELECT COUNT(*) FROM users WHERE user_id='%s';" % text) != '1':
        sys.exit('멈췄습니다. 없는 아이디입니다: ' + text)
    return text


def main(args):
    if os.geteuid() != 0:
        sys.exit('sudo로 실행해 주세요.')
    if args == ['status']:
        print(sql("""SELECT p.user_id,
            IFNULL((SELECT o.created_at FROM staff_otp o WHERE o.user_id = p.user_id COLLATE utf8mb4_0900_ai_ci), '-') AS otp_registered,
            (SELECT COUNT(*) FROM staff_otp_recovery r WHERE r.user_id = p.user_id COLLATE utf8mb4_0900_ai_ci AND r.used_at IS NULL) AS recovery_left,
            (SELECT COUNT(*) FROM staff_otp_device d WHERE d.user_id = p.user_id COLLATE utf8mb4_0900_ai_ci AND d.expires_at > NOW()) AS devices,
            IFNULL((SELECT a.allowed_until FROM staff_abroad a WHERE a.user_id = p.user_id COLLATE utf8mb4_0900_ai_ci AND a.allowed_until > NOW()), '-') AS abroad_until
            FROM (SELECT DISTINCT CONVERT(user_id USING utf8mb4) AS user_id FROM privilege
                  WHERE defunct='N' AND rightstr IN (%s)) p ORDER BY 1;""" % RIGHTS, table=True))
    elif len(args) == 2 and args[0] == 'reset':
        user = account(args[1])
        sql(''.join("DELETE FROM %s WHERE user_id='%s';" % (table, user)
                    for table in ('staff_otp_device', 'staff_otp_recovery', 'staff_otp')))
        print(user + ': 인증 앱 등록을 지웠습니다. 다음 로그인 때 새로 등록합니다.')
    elif len(args) == 3 and args[0] == 'abroad' and re.fullmatch(r'[0-9]{1,2}', args[2]) and 1 <= int(args[2]) <= 90:
        user = account(args[1])
        sql("REPLACE INTO staff_abroad (user_id, allowed_until) VALUES ('%s', DATE_ADD(NOW(), INTERVAL %d DAY));"
            % (user, int(args[2])))
        print(user + ': 해외 로그인을 허용했습니다. 끝나는 때: '
              + sql("SELECT allowed_until FROM staff_abroad WHERE user_id='%s';" % user))
    elif len(args) == 2 and args[0] == 'home':
        user = account(args[1])
        sql("DELETE FROM staff_abroad WHERE user_id='%s';" % user)
        print(user + ': 해외 로그인 허용을 끝냈습니다.')
    else:
        sys.exit(__doc__)


if __name__ == '__main__':
    main(sys.argv[1:])
