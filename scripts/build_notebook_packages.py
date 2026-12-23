#!/usr/bin/env python3
"""1024.kr Notebook 전용 Pyodide 패키지 구축 도구 (Python 3.6 이상, 표준 라이브러리만 사용)

하는 일
  1. 기존 Pyodide 314.0.7 코어가 공식 배포본과 같은지 SHA-256으로 확인한다. (읽기만 함)
  2. 교과 실습에 필요한 패키지와 한글 글꼴만 내려받아 SHA-256을 확인한다.
  3. 필요한 패키지만 담은 Notebook 전용 pyodide-lock.json을 만든다.

사용법
  python3 build_notebook_packages.py --core <기존 코어 폴더> --out <새 폴더> [--tarball <파일>]

  --tarball : CDN에 접속할 수 없을 때, 미리 받은 공식 pyodide-314.0.7.tar.bz2(약 338MB)를 쓴다.
"""
import argparse
import hashlib
import json
import os
import shutil
import sys
import tarfile
import urllib.request

VERSION = "314.0.7"
CDN = "https://cdn.jsdelivr.net/pyodide/v%s/full/" % VERSION
TARBALL_SHA = "192b5864e6e6d30ab074861af800cb8b4acb0998ef0f9342c3367448aeb86645"

# 공식 배포본의 코어 파일
CORE = {
    "pyodide.mjs": "6f1d60f7bf529beb300f0f47983c921d3982363640ba20af0e38efdddbc66109",
    "pyodide.asm.mjs": "f7cdc8ece80678ceb712f8e65ebe6d3a83203a180c399865f49612a051693635",
    "pyodide.asm.wasm": "cc36e3cab04fdfc9a63ff13eb52eae2b911bf46c025cc7b281f394bd3de1d5e6",
    "python_stdlib.zip": "fa1957e5777068fc4f7437f96d860ae2fbe9c19732ba06c84e004ec16dd7dd7a",
    "pyodide-lock.json": "5dc2fc119108bc148c7457dc86e7675b5c87e1cafd420b9c34c1eaef7b36c010",
}

# Pyodide 공식 목록에서 가져올 패키지 (의존성은 자동으로 추가)
ROOTS = ["numpy", "pandas", "matplotlib", "scipy", "scikit-learn", "xlrd", "wordcloud"]

# 공식 목록에 없는 순수 Python 패키지 (PyPI)
PYPI = "https://files.pythonhosted.org/packages/"
EXTRA = [
    {"name": "seaborn", "version": "0.13.2", "imports": ["seaborn"],
     "depends": ["numpy", "pandas", "matplotlib"],
     "url": PYPI + "83/11/00d3c3dfc25ad54e731d91449895a79e4bf2384dc3ac01809010ba88f6d5/seaborn-0.13.2-py3-none-any.whl",
     "sha256": "636f8336facf092165e27924f223d3c62ca560b1f2bb5dff7ab7fad265361987"},
    {"name": "openpyxl", "version": "3.1.5", "imports": ["openpyxl"],
     "depends": ["et-xmlfile"],
     "url": PYPI + "c0/da/977ded879c29cbd04de313843e76868e6e13408a94ed6b987245dc7c8506/openpyxl-3.1.5-py2.py3-none-any.whl",
     "sha256": "5282c12b107bffeef825f4617dc029afaf41d0ea60823bbb665ef3079dc79de2"},
    {"name": "et-xmlfile", "version": "2.0.0", "imports": ["et_xmlfile"],
     "depends": [],
     "url": PYPI + "c1/8b/5fe2cc11fee489817272089c4203e679c63b570a5aaeb18d852ae3cbba6a/et_xmlfile-2.0.0-py3-none-any.whl",
     "sha256": "7a91720bc756843502c3b7504c77b8fe44217c85c537d85037f0f536151b2caa"},
]

# 나눔고딕 (SIL OFL 1.1)
GF = "https://raw.githubusercontent.com/google/fonts/ba5b6e57f9ba58c967fbe54dafb5eaa12fcc77c9/ofl/nanumgothic/"
FONTS = {
    "NanumGothic-Regular.ttf": "76f45ef4a6bcff344c837c95a7dcc26e017e38b5846d5ae0cdcb5b86be2e2d31",
    "NanumGothic-Bold.ttf": "f96298f9fb18e364d2370f4c3ce948ac67a2b61af992d7234bc15c42b033c674",
    "OFL.txt": "eeacf16032901d0ed0456876ec77b8f0fda6b3fecec7d972f8543eb602e6c30f",
}


def die(msg):
    sys.exit("[중단] " + msg)


def sha(path):
    h = hashlib.sha256()
    with open(path, "rb") as f:
        for b in iter(lambda: f.read(1 << 20), b""):
            h.update(b)
    return h.hexdigest()


def fetch(url, dest, want):
    """이미 올바른 파일이 있으면 건너뛰고, 검증을 통과한 파일만 제자리에 둔다."""
    if os.path.exists(dest) and sha(dest) == want:
        return
    part = dest + ".part"
    try:
        req = urllib.request.Request(url, headers={"User-Agent": "1024kr-build"})
        with urllib.request.urlopen(req, timeout=120) as r, open(part, "wb") as f:
            shutil.copyfileobj(r, f)
    except Exception as e:
        die("다운로드 실패: %s\n       %s" % (url, e))
    place(part, dest, want)


def place(part, dest, want):
    if sha(part) != want:
        os.remove(part)
        die("SHA-256 불일치: " + os.path.basename(dest))
    os.replace(part, dest)


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument("--core", required=True)
    ap.add_argument("--out", required=True)
    ap.add_argument("--tarball")
    a = ap.parse_args()

    core, out = os.path.realpath(a.core), os.path.realpath(a.out)
    if out == core or out.startswith(core + os.sep):
        die("--out은 기존 코어 폴더 밖이어야 합니다.")

    bad = []
    for name, want in CORE.items():
        p = os.path.join(core, name)
        if not os.path.isfile(p):
            bad.append(name + " 없음")
        elif sha(p) != want:
            bad.append(name + " 내용 다름")
    if bad:
        die("코어 확인 실패: " + ", ".join(bad))
    print("[1/4] 코어 5개 파일: 공식 배포본과 일치")

    with open(os.path.join(core, "pyodide-lock.json"), encoding="utf-8") as f:
        lock = json.load(f)
    allp, need, todo = lock["packages"], set(), list(ROOTS)
    while todo:
        n = todo.pop()
        if n not in need:
            need.add(n)
            todo += allp[n]["depends"]

    pk, ft = os.path.join(out, "packages"), os.path.join(out, "fonts")
    os.makedirs(pk, exist_ok=True)
    os.makedirs(ft, exist_ok=True)

    if a.tarball:
        if sha(a.tarball) != TARBALL_SHA:
            die("tarball SHA-256 불일치")
        want = {allp[n]["file_name"]: allp[n]["sha256"] for n in need}
        with tarfile.open(a.tarball, "r:bz2") as t:
            for m in t:
                b = os.path.basename(m.name)
                if m.isfile() and b in want:
                    dest = os.path.join(pk, b)
                    with t.extractfile(m) as s, open(dest + ".part", "wb") as f:
                        shutil.copyfileobj(s, f)
                    place(dest + ".part", dest, want.pop(b))
        if want:
            die("tarball에 없는 파일: " + ", ".join(want))
    else:
        for n in sorted(need):
            fetch(CDN + allp[n]["file_name"], os.path.join(pk, allp[n]["file_name"]), allp[n]["sha256"])
    print("[2/4] Pyodide 패키지 %d개: 검증 완료" % len(need))

    packages = {n: allp[n] for n in need}
    for e in EXTRA:
        fn = e["url"].rsplit("/", 1)[1]
        fetch(e["url"], os.path.join(pk, fn), e["sha256"])
        packages[e["name"]] = {
            "depends": e["depends"], "file_name": fn, "imports": e["imports"],
            "install_dir": "site", "name": e["name"], "package_type": "package",
            "sha256": e["sha256"], "unvendored_tests": False, "version": e["version"],
        }
    for fn, want in FONTS.items():
        fetch(GF + fn, os.path.join(ft, fn), want)
    print("[3/4] 추가 패키지 %d개, 한글 글꼴 2개: 검증 완료" % len(EXTRA))

    lock["packages"] = {k: packages[k] for k in sorted(packages)}
    with open(os.path.join(out, "pyodide-lock.json"), "w", encoding="utf-8") as f:
        json.dump(lock, f, ensure_ascii=False, indent=1, sort_keys=True)
        f.write("\n")

    known = {p["file_name"] for p in packages.values()}
    stray = sorted(set(os.listdir(pk)) - known)
    if stray:
        die("packages 폴더에 목록에 없는 파일이 있습니다: " + ", ".join(stray))
    size = sum(os.path.getsize(os.path.join(d, f)) for d, _, fs in os.walk(out) for f in fs)
    print("[4/4] 완료: 패키지 %d개, 전체 %.1f MB" % (len(packages), size / 1e6))


if __name__ == "__main__":
    main()
