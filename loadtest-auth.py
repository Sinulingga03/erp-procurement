#!/usr/bin/env python3
"""Authenticate once through the real dev-login route and export its cookies.

Usage:
  python loadtest-auth.py [base-url] [output-dir]
  set DEV_LOGIN_TOKEN in the environment first; never put the token on CLI.

Then run the printed wrk/hey command. Requests are read-only GETs by default.
"""
import http.cookiejar
import os
import pathlib
import sys
import urllib.parse
import urllib.request

BASE = (sys.argv[1] if len(sys.argv) > 1 else
        "http://localhost/erp-procurementdev/public").rstrip("/")
OUT = pathlib.Path(sys.argv[2] if len(sys.argv) > 2 else "loadtest-auth")
TOKEN = os.environ.get("DEV_LOGIN_TOKEN")
if not TOKEN:
    raise SystemExit("DEV_LOGIN_TOKEN environment variable is required")

OUT.mkdir(parents=True, exist_ok=True)
jar = http.cookiejar.MozillaCookieJar()
client = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(jar))
login_url = BASE + "/dev-login?" + urllib.parse.urlencode({"token": TOKEN})
req = urllib.request.Request(login_url, headers={"User-Agent": "erp-procurement-loadtest/1.0"})
try:
    with client.open(req, timeout=30) as response:
        login_status = response.status
except urllib.error.HTTPError as exc:
    login_status = exc.code
    if login_status not in (301, 302, 303, 307, 308):
        raise SystemExit(f"dev-login failed: HTTP {login_status}")

if not jar:
    raise SystemExit(f"dev-login returned HTTP {login_status} but set no cookies")

# Cookie files are written after the authenticated check below.

# Verify the protected endpoint before load test: require 200 and no login redirect.
target = BASE + "/requests"
check = urllib.request.Request(target, headers={"Accept": "text/html", "User-Agent": "erp-procurement-loadtest/1.0"})
try:
    with client.open(check, timeout=30) as response:
        status, final_url, body = response.status, response.geturl(), response.read()
except urllib.error.HTTPError as exc:
    raise SystemExit(f"GET /requests failed: HTTP {exc.code}")
if status != 200 or "/login" in final_url.lower():
    raise SystemExit(f"Authentication verification failed: HTTP {status}, redirected to {final_url}")

jar_path = OUT / "cookies.txt"
jar.save(str(jar_path), ignore_discard=True, ignore_expires=True)
# Python's MozillaCookieJar rewrites bare "localhost" as "localhost.local", which
# curl/wrk then refuse to send. Normalise the domain back to the real host.
raw = jar_path.read_text(encoding="utf-8")
jar_path.write_text(raw.replace("localhost.local", "localhost"), encoding="utf-8")
header = "; ".join(f"{c.name}={c.value}" for c in jar)
(OUT / "cookie-header.txt").write_text(header, encoding="ascii")
print(f"Authentication verified: dev-login HTTP {login_status}; GET /requests HTTP {status}; bytes={len(body)}")
print(f"Netscape cookie jar: {jar_path.resolve()}")
print(f"Cookie header file: {(OUT / 'cookie-header.txt').resolve()}")
