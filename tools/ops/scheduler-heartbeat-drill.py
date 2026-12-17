#!/usr/bin/env python3
"""Isolated scheduler → HTTP probe → independent observer → local alert receiver drill.
Default: wall-clock timing; --scale 12 shortens the test clock only. No real monitor or alerts.
"""
import argparse
import base64
from contextlib import ExitStack
from http.client import HTTPConnection, HTTPException
from http.server import BaseHTTPRequestHandler, HTTPServer
import json
import multiprocessing as mp
import os
from pathlib import Path
import secrets
import shutil
import socket
import sqlite3
import subprocess
import tempfile
import time

HOST = "127.0.0.1"
BASE = Path(__file__).resolve().parents[2] / "backend"
KIND = {"scheduler", "renewals", "paid_expiry"}


def call(port, verb, path, headers=None, body=None):
    # Fixed loopback only. Don't follow redirects or forward the probe's bearer token.
    conn = HTTPConnection(HOST, port, timeout=2.5)
    try:
        conn.request(verb, path, headers=headers or {}, body=body)
        r = conn.getresponse()
        return r.status, json.loads(r.read(4096) or b"{}")
    finally:
        conn.close()


def receiver(ready, receipts):
    class Handler(BaseHTTPRequestHandler):
        seen = set()

        def do_POST(self):
            if self.path != '/alerts':
                self.send_error(404)
                return
            data = json.loads(self.rfile.read(int(self.headers["Content-Length"])))
            key = (data["seq"], data["state"])
            if key not in self.seen:
                self.seen.add(key)
                receipts.put((key, time.monotonic()))
            self.send_response(204)
            self.end_headers()

        def log_message(self, *args):
            pass

    with HTTPServer((HOST, 0), Handler) as s:
        ready.send(s.server_port)
        s.serve_forever()


def accepted(status, data):
    if status != 200 or not isinstance(data, dict) or data.get('healthy') is not True:
        return False
    lanes = data.get('lanes')
    # In this drill all three lanes are deliberately enabled.
    return isinstance(lanes, dict) and set(lanes) == KIND and all(v == 'ok' for v in lanes.values())


def observer(origin, target, token, poll, stop, started):
    # This process has no Laravel state, no fixture-clock input, no scheduler calls.
    last, consecutive_errors, sequence = None, 0, 0
    while not stop.is_set():
        try:
            status, data = call(origin, 'GET', '/api/ops/scheduler-health',
                                {'Authorization': 'Bearer ' + token, 'Accept': 'application/json'})
            good = accepted(status, data)
        except (OSError, ValueError, HTTPException):
            good = False
        consecutive_errors = 0 if good else consecutive_errors + 1
        state = 'healthy' if good else ('down' if consecutive_errors >= 2 else None)
        if state and state != last:
            if good and last is None:
                last = 'healthy'
                started.set()
            else:
                kind = 'recovery' if good else 'down'
                try:
                    ack, _ = call(target, 'POST', '/alerts', {'Content-Type': 'application/json'},
                                  json.dumps({'seq': sequence + 1, 'state': kind}))
                    if 200 <= ack < 300:
                        sequence += 1
                        last = state
                except (OSError, ValueError, HTTPException):
                    pass  # Retry the same transition ID on the next poll.
        stop.wait(poll)


def run_tick(php, wrapper, env):
    # Actual artisan schedule:run via the real application, not a hand-written heartbeat.
    p = subprocess.run([php, str(wrapper), 'schedule:run', '--no-ansi', '--no-interaction'],
                       cwd=BASE, env=env, timeout=30, stdout=subprocess.PIPE, stderr=subprocess.STDOUT)
    if p.returncode:
        raise RuntimeError('isolated schedule:run returned nonzero')
    return p.stdout


def producer(php, wrapper, env, stop, ready, cadence):
    while not stop.is_set():
        started = time.monotonic()
        output = run_tick(php, wrapper, env)
        if b'platform:apply-subscription-periods' not in output or b'ops:scheduler-heartbeat' not in output:
            raise RuntimeError('actual scheduled billing/tail tasks not seen')
        ready.set()
        stop.wait(max(.1, cadence - (time.monotonic() - started)))


def terminate(p):
    if p.is_alive():
        p.terminate()
    p.join(4)


def wait_for(callback, timeout):
    until = time.monotonic() + timeout
    while time.monotonic() < until:
        try:
            if callback():
                return
        except (OSError, ValueError, HTTPException):
            pass
        time.sleep(.08)
    raise RuntimeError('timed out waiting for a local drill assertion')


def main():
    ap = argparse.ArgumentParser(description=__doc__)
    ap.add_argument('--scale', type=int, choices=(1, 12), default=1)
    args = ap.parse_args()
    php = shutil.which("php")
    if not php or not (BASE / 'vendor/autoload.php').exists():
        raise SystemExit('PHP 8.4 and locked backend dependencies must already be installed.')
    if any(f.is_file() and f.name != '.env.example' for f in BASE.glob('.env*')):
        raise SystemExit('Use an isolated checkout without dotenv files. No user environment is loaded.')
    ctx = mp.get_context('spawn')
    with tempfile.TemporaryDirectory(prefix='nakhoda-heartbeat-') as td, ExitStack() as stack:
        d = Path(td)
        for child in ('framework/cache/data', 'framework/sessions', 'framework/views', 'logs', 'app/private'):
            (d / 'storage' / child).mkdir(parents=True, exist_ok=True)
        db = d / 'db.sqlite'
        db.touch()
        token = secrets.token_hex(32)
        env = {'HOME': td, 'PATH': os.path.dirname(php) + ':/usr/bin:/bin',
               'APP_ENV': 'testing', 'APP_DEBUG': 'false', 'APP_URL': 'http://127.0.0.1',
               'APP_KEY': 'base64:' + base64.b64encode(os.urandom(32)).decode(),
               'APP_CONFIG_CACHE': str(d/'config.php'), 'APP_PACKAGES_CACHE': str(d/'packages.php'),
               'APP_SERVICES_CACHE': str(d/'services.php'), 'APP_ROUTES_CACHE': str(d/'routes.php'),
               'APP_EVENTS_CACHE': str(d/'events.php'), 'LARAVEL_STORAGE_PATH': str(d/'storage'),
               'DB_CONNECTION': 'sqlite', 'DB_DATABASE': str(db), 'CACHE_STORE': 'file',
               'SESSION_DRIVER': 'array', 'QUEUE_CONNECTION': 'sync', 'MAIL_MAILER': 'array',
               'LOG_CHANNEL': 'stderr', 'AWS_EC2_METADATA_DISABLED': 'true',
               'SENTRY_LARAVEL_DSN': '', 'SCHEDULER_MONITOR_TOKEN': token,
               'PAID_SUBSCRIPTION_EXPIRY_ENABLED': 'true', 'BILLING_SERVICE_PERIOD_ENROLLMENT': 'true'}
        subprocess.run([php, 'artisan', 'migrate', '--force', '--no-interaction', '--quiet'],
                       cwd=BASE, env=env, check=True, timeout=45, stdout=subprocess.DEVNULL)
        # Choose a safe synthetic Thursday noon (no daily/weekly backup or prune).
        # This file exists only in the drill. Production code has no adjustable clock/deadline.
        now = time.time()
        php_clock = ("<?php\nrequire_once " + json.dumps(str(BASE/'vendor/autoload.php')) +
                     ";\nIlluminate\\Support\\Carbon::setTestNow(Illuminate\\Support\\Carbon::createFromTimestampUTC(" +
                     "1797509460 + (int)((microtime(true) - " + str(now) + ") * " + str(args.scale) + ")));\n")
        wrapper, router = d / 'tick.php', d / 'router.php'
        wrapper.write_text(php_clock + 'require ' + json.dumps(str(BASE/'artisan')) + ';')
        router.write_text(php_clock + 'require ' + json.dumps(str(BASE/'public/index.php')) + ';')
        with socket.socket() as sock:
            sock.bind((HOST, 0))
            port = sock.getsockname()[1]
        server = subprocess.Popen([php, '-S', HOST+':'+str(port), str(router)], cwd=BASE, env=env,
                                  stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
        stack.callback(lambda: server.wait(timeout=5)); stack.callback(server.terminate)
        hdr = {'Authorization': 'Bearer '+token}
        wait_for(lambda: call(port, 'GET', '/api/ops/scheduler-health', hdr)[0] == 503, 10)
        recv_port, send_port = ctx.Pipe(duplex=False)
        q = ctx.Queue()
        sink = ctx.Process(target=receiver, args=(send_port, q)); sink.start()
        stack.callback(terminate, sink)
        assert recv_port.poll(5), 'local alert sink did not start'
        alert_port = recv_port.recv()
        stop_tick, tick_ready = ctx.Event(), ctx.Event()
        proc = ctx.Process(target=producer, args=(php, wrapper, env, stop_tick, tick_ready, 60./args.scale))
        proc.start(); stack.callback(terminate, proc)
        assert tick_ready.wait(20), 'local scheduler failed to complete a tick'
        code, data = call(port, 'GET', '/api/ops/scheduler-health', hdr)
        assert code == 200 and all(data['lanes'].get(k) == 'ok' for k in KIND), data
        stop_obs, observed = ctx.Event(), ctx.Event()
        observer_proc = ctx.Process(target=observer, args=(port, alert_port, token, 30./args.scale, stop_obs, observed))
        observer_proc.start(); stack.callback(terminate, observer_proc)
        assert observed.wait(10), 'observer did not see an authenticated healthy sample'
        # Stop only the synthetic scheduler; the app, external observer and sink keep running.
        stop_tick.set(); proc.join(15)
        assert proc.exitcode == 0
        stopped = time.monotonic()
        (seq, state), received_down = q.get(timeout=255./args.scale + 8)
        assert (seq, state) == (1, 'down')
        assert call(port, 'GET', '/api/ops/scheduler-health', hdr)[0] == 503
        # Keep it down for at least one further poll; a duplicate would be the next event.
        time.sleep(32./args.scale)
        assert sink.is_alive() and observer_proc.is_alive() and server.poll() is None
        resumed = time.monotonic()
        run_tick(php, wrapper, env)
        (seq, state), received_up = q.get(timeout=35./args.scale + 8)
        assert (seq, state) == (2, 'recovery')
        assert call(port, 'GET', '/api/ops/scheduler-health', hdr)[0] == 200
        # Replay the same notification to the synthetic sink; receiving it is idempotent.
        assert call(alert_port, 'POST', '/alerts', {'Content-Type': 'application/json'},
                    json.dumps({'seq': 2, 'state': 'recovery'}))[0] == 204
        from queue import Empty
        try:
            q.get(timeout=.5)
            raise RuntimeError('duplicate notification')
        except Empty:
            pass
        # Lose the entire monitoring path: it must not be on the billing path.
        stop_obs.set(); observer_proc.join(5)
        assert not observer_proc.is_alive()
        terminate(sink)
        # Fault only the newly created local SQLite fixture to exercise an actual
        # nonzero exit in ONE lane, even though the scheduler itself returns zero.
        # Age markers instead of waiting another 180 seconds. Array cache lets a
        # second fixture pass run in the same minute despite the prior election.
        for k in KIND:
            os.utime(d/'storage/framework/scheduler-heartbeat'/(k+'.ok'), (1, 1))
        same_minute = {**env, 'CACHE_STORE': 'array'}
        with sqlite3.connect(db) as c:
            c.execute('ALTER TABLE subscription_payment_effects RENAME COLUMN due_on TO drill_unavailable_due_on')
        run_tick(php, wrapper, same_minute)
        fail_code, failed = call(port, 'GET', '/api/ops/scheduler-health', hdr)
        assert fail_code == 503 and failed['lanes'] == {
            'scheduler':'ok', 'renewals':'stale', 'paid_expiry':'ok'}, failed
        with sqlite3.connect(db) as c:
            c.execute('ALTER TABLE subscription_payment_effects RENAME COLUMN drill_unavailable_due_on TO due_on')
        run_tick(php, wrapper, same_minute)
        assert accepted(*call(port, 'GET', '/api/ops/scheduler-health', hdr))
        print(json.dumps({'result':'PASS', 'clock_scale':args.scale, 'origin':'Laravel HTTP',
                          'processes':'scheduler stopped; HTTP origin, observer and receiver remained up',
                          'initial_lanes':data['lanes'], 'alerts':['down','recovery'], 'duplicate_alerts':0,
                          'pause_to_delivered_down_seconds':round(received_down-stopped,3),
                          'resume_to_delivered_recovery_seconds':round(received_up-resumed,3),
                          'actual_failed_lane':failed['lanes'], 'continued_without_observer_or_sink':True,
                          'production_touched':False}, indent=2))


if __name__ == '__main__':
    main()
