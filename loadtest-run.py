#!/usr/bin/env python3
"""Run an authenticated load test using Apache Bench (ab) or pure-Python fallback.

Usage:
  python loadtest-run.py [--engine ab] [--users 100] [--requests 1000] [--auth-dir loadtest-auth]
                          [--target /requests] [--base http://localhost/erp-procurementdev/public]

The auth-dir must contain cookie-header.txt created by loadtest-auth.py.
Environment: DEV_LOGIN_TOKEN must be set (used by loadtest-auth.py if auth-dir missing).
"""
import argparse
import os
import pathlib
import shutil
import subprocess
import sys
import urllib.error
import urllib.request

AB_EXE = pathlib.Path(r"C:/xampp/apache/bin/ab.exe")


def load_cookie_header(auth_dir: pathlib.Path) -> str:
    hdr = auth_dir / "cookie-header.txt"
    if not hdr.exists():
        raise SystemExit(f"Missing {hdr}. Run loadtest-auth.py first.")
    return hdr.read_text(encoding="ascii").strip()


def run_ab(url: str, cookie_header: str, concurrency: int, requests: int) -> None:
    if not AB_EXE.exists():
        raise SystemExit(f"Apache Bench not found at {AB_EXE}")
    cmd = [
        str(AB_EXE),
        "-c", str(concurrency),
        "-n", str(requests),
        "-H", f"Cookie: {cookie_header}",
        "-H", "Accept: text/html",
        url,
    ]
    print("Running:", " ".join(cmd))
    try:
        subprocess.run(cmd, check=True)
    except subprocess.CalledProcessError as exc:
        raise SystemExit(f"ab exited with code {exc.returncode}")


def run_python(url: str, cookie_header: str, concurrency: int, requests: int) -> None:
    import concurrent.futures
    import statistics
    import time

    def one(_):
        req = urllib.request.Request(url, headers={"Cookie": cookie_header, "Accept": "text/html"})
        start = time.perf_counter()
        try:
            with urllib.request.urlopen(req, timeout=30) as r:
                return r.status, len(r.read()), time.perf_counter() - start
        except urllib.error.HTTPError as exc:
            return exc.code, len(exc.read()), time.perf_counter() - start
        except Exception as exc:
            return 0, 0, time.perf_counter() - start

    print(f"Python load test: {concurrency} concurrent, {requests} total requests")
    start_all = time.perf_counter()
    ok = redir = fail = 0
    latencies = []
    with concurrent.futures.ThreadPoolExecutor(max_workers=concurrency) as ex:
        futures = [ex.submit(one, i) for i in range(requests)]
        for f in concurrent.futures.as_completed(futures):
            status, size, latency = f.result()
            latencies.append(latency)
            if status == 200 and size > 1000:
                ok += 1
            elif status in (301, 302, 303, 307, 308):
                redir += 1
            else:
                fail += 1
    dur = time.perf_counter() - start_all
    print(f"Duration: {dur:.3f}s  Requests: {requests}  OK: {ok}  Redirected: {redir}  Failed: {fail}")
    if latencies:
        latencies.sort()
        print(f"Latency (ms): min={latencies[0]*1000:.1f} median={latencies[len(latencies)//2]*1000:.1f} "
              f"p95={latencies[int(len(latencies)*0.95)]*1000:.1f} max={latencies[-1]*1000:.1f}")
        print(f"Throughput: {requests/dur:.1f} req/s")


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument("--engine", choices=["ab", "python"], default="ab" if AB_EXE.exists() else "python")
    ap.add_argument("--users", type=int, default=100)
    ap.add_argument("--requests", type=int, default=1000)
    ap.add_argument("--auth-dir", type=pathlib.Path, default="loadtest-auth")
    ap.add_argument("--target", default="/requests")
    ap.add_argument("--base", default="http://localhost/erp-procurementdev/public")
    args = ap.parse_args()

    base = args.base.rstrip("/")
    url = base + args.target
    cookie = load_cookie_header(args.auth_dir)

    if args.engine == "ab":
        run_ab(url, cookie, args.users, args.requests)
    else:
        run_python(url, cookie, args.users, args.requests)


if __name__ == "__main__":
    main()