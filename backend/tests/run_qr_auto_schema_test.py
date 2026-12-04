#!/usr/bin/env python3
"""Exercise QR lazy table setup through real HTTP on an isolated MariaDB."""
from pathlib import Path
import json
import os
import shutil
import socket
import subprocess
import tempfile
import time
import urllib.error
import urllib.parse
import urllib.request

repo = Path(__file__).resolve().parents[2]
runtime = repo / 'installer/cache/standalone-runtime/darwin'
base = Path(tempfile.mkdtemp(prefix='restobill-qr-schema-', dir='/private/tmp'))
policy = ['/usr/bin/sandbox-exec', '-p', '(version 1)(allow default)(deny file-read* (subpath "/Applications/XAMPP"))']
env = {**os.environ, 'PATH': '/usr/bin:/bin:/usr/sbin:/sbin', 'PHP_INI_SCAN_DIR': ''}
processes = []
checks = 0


def run(arguments, **kwargs):
    return subprocess.run(policy + [str(arg) for arg in arguments], env=env, check=True, **kwargs)


def free_port():
    with socket.socket() as listener:
        listener.bind(('127.0.0.1', 0))
        return listener.getsockname()[1]


def wait_for_port(process, port):
    for _ in range(150):
        if process.poll() is not None:
            raise RuntimeError('Disposable QR fixture service exited before listening')
        try:
            with socket.create_connection(('127.0.0.1', port), timeout=.2):
                return
        except OSError:
            time.sleep(.1)
    raise RuntimeError('Disposable QR fixture service did not listen')


def check(condition, label):
    global checks
    if not condition:
        raise RuntimeError(label)
    checks += 1
    print('PASS ' + label, flush=True)


try:
    data = base / 'data'
    temporary = base / 'tmp'
    data.mkdir(mode=0o700)
    temporary.mkdir(mode=0o700)
    with (base / 'initialize.log').open('wb') as log:
        run([runtime / 'bin/mysql_install_db', '--no-defaults', f'--basedir={runtime}',
             f'--datadir={data}', f'--tmpdir={temporary}', '--auth-root-authentication-method=normal', '--skip-test-db'],
            stdout=log, stderr=subprocess.STDOUT, timeout=60)
    run([runtime / 'bin/php', '-n', repo / 'installer/common/database-admin.php',
         '--prepare-init-file', base / 'init.sql', '--credentials', base / 'root.txt', '--data-dir', data], stdout=subprocess.DEVNULL)
    port = free_port()
    with (base / 'service.log').open('wb') as log:
        command = [runtime / 'bin/mysqld', '--no-defaults', f'--basedir={runtime}', f'--datadir={data}',
            f'--socket={base}/mysql.sock', f'--pid-file={base}/mysql.pid', f'--tmpdir={temporary}',
            '--bind-address=127.0.0.1', f'--port={port}', '--skip-name-resolve', '--event-scheduler=OFF',
            f'--init-file={base}/init.sql', '--innodb-buffer-pool-size=32M']
        process = subprocess.Popen(policy + [str(arg) for arg in command], env=env, stdout=log, stderr=subprocess.STDOUT)
        processes.append(process)
        wait_for_port(process, port)
    http_root = base / 'http-backend'
    shutil.copytree(repo / 'backend', http_root,
        ignore=shutil.ignore_patterns('vendor', '.env', '.env.*', 'config.php', 'tests', 'uploads', 'item_pictures', '*.log'))
    shutil.copytree(repo / 'installer/cache/build-vendor', http_root / 'vendor')

    def fixture(mode):
        try:
            result = run([runtime / 'bin/php', '-n', repo / 'backend/tests/qr_auto_schema_fixture.php',
                '--fixture', base, '--port', port, '--mode', mode], stdout=subprocess.PIPE, stderr=subprocess.PIPE, timeout=45)
        except subprocess.CalledProcessError as error:
            raise RuntimeError(error.stderr.decode(errors='replace')) from None
        return json.loads(result.stdout)

    before = fixture('init')
    check(before['tables'] == [] and before['ordinary_rows_unchanged'], 'old POS fixture begins without QR storage')
    tokens = json.loads((base / 'http-fixture.json').read_text())
    http_port = free_port()
    with (base / 'http.log').open('wb') as log:
        http = subprocess.Popen(policy + [str(runtime / 'bin/php'), '-n', '-S', f'127.0.0.1:{http_port}', '-t', str(http_root)],
            env=env, stdout=log, stderr=subprocess.STDOUT)
        processes.append(http)
        wait_for_port(http, http_port)

        def request(action, token=None, host_token=None, extra=None, endpoint='qr-ordering.php'):
            payload = {'action': action, 'category_code': 'GEN', 'unit_code': '1001', **(extra or {})}
            method = 'GET' if action in ['menu', 'pending', 'status'] else 'POST'
            url = f'http://127.0.0.1:{http_port}/api/{endpoint}'
            headers = {'Content-Type': 'application/json'}
            if token:
                headers['Authorization'] = 'Bearer ' + token
            if host_token:
                headers['X-QR-Host-Token'] = host_token
            if method == 'GET':
                url += '?' + urllib.parse.urlencode(payload)
            req = urllib.request.Request(url, data=json.dumps(payload).encode() if method == 'POST' else None,
                method=method, headers=headers)
            try:
                with urllib.request.urlopen(req, timeout=15) as response:
                    return response.status, json.loads(response.read())
            except urllib.error.HTTPError as error:
                return error.code, json.loads(error.read())

        status, _ = request('setup')
        check(status == 400 and fixture('inspect')['tables'] == [], 'missing POS authorization creates no tables')
        status, _ = request('setup', token=tokens['inactive'])
        check(status == 403 and fixture('inspect')['tables'] == [], 'inactive POS identity creates no tables')
        status, _ = request('setup', token=tokens['authorized'], extra={'unit_code': 'NO-SUCH-UNIT'})
        check(status == 400 and fixture('inspect')['tables'] == [], 'unavailable branch creates no tables')
        status, _ = request('menu', host_token='0' * 64)
        check(status in [401, 503] and fixture('inspect')['tables'] == [], 'public host guess cannot initialize missing authorization storage')
        status, result = request('setup', token=tokens['authorized'])
        check(status == 200 and result.get('success') is True, 'authorized POS setup automatically creates missing QR storage')
        check(fixture('inspect')['allergy_logs'] == 0, 'authorized setup also creates empty allergy storage')
        host_token = result['data']['host_token']
        ready = fixture('inspect')
        check(set(ready['tables']) == {'tbl_pos_qr_hosts', 'tbl_pos_qr_order_items', 'tbl_pos_qr_orders'}
              and 'continuation_order_id' in ready['columns']
              and set(ready['collations']) == {'utf8mb4_general_ci'}, 'created QR tables include continuation and approved collation')
        status, again = request('setup', token=tokens['authorized'])
        check(status == 200 and again['data']['host_token'] == host_token and fixture('inspect')['ordinary_rows_unchanged'],
              'repeated setup preserves the host token and every existing non-QR record')
        fixture('drop-orders')
        fixture('drop-qr-transactions')
        status, _ = request('menu', host_token='0' * 64)
        check(status == 401 and fixture('inspect')['tables'] == ['tbl_pos_qr_hosts'], 'invalid host cannot recreate order tables')
        status, menu = request('menu', host_token=host_token)
        state = fixture('inspect')
        check(status == 200 and len(menu['data']['products']) == 1 and len(state['tables']) == 3
              and state['ordinary_rows_unchanged'],
              'verified host recreates missing QR and required POS tables before reading the menu')
        fixture('drop-payment-storage')
        status, _ = request('payment', extra={'transaction_id': 'NO-SUCH-FIXTURE-TRANSACTION',
            'TotalAmountDue': 0, 'payment_amount': 0}, endpoint='pos_payment_post_transaction.php')
        state = fixture('inspect')
        check(status == 500 and state['payment_storage_ready'] and state['ordinary_rows_unchanged'],
              'payment prepares missing payment, discount and loyalty storage before rejecting an absent transaction')
        order = {'request_id': '45ae85ad-e1ab-4a4a-808a-e4fd0e59a4d1', 'order_type': 'DINE IN',
            'table_number': 'Table 01', 'items': [{'product_id': 'QR-FIXTURE-MEAL', 'quantity': 2}]}
        status, submitted = request('submit', host_token=host_token, extra=order)
        check(status == 200 and submitted['data']['total_amount'] == 224, 'automatically created tables accept a real synthetic QR request')
        status, repeated = request('submit', host_token=host_token, extra=order)
        check(status == 200 and submitted == repeated and fixture('inspect')['orders'] == 1, 'request retry does not duplicate the QR order')
        status, _ = request('setup', token=tokens['authorized'])
        check(status == 200 and fixture('inspect')['orders'] == 1, 'later table preparation preserves submitted orders')
        status, blank_retry = request('submit', host_token=host_token, extra={**order, 'allergy_notes': ''})
        check(status == 200 and blank_retry == submitted, 'pre-allergy payload retries match explicit blank allergy field')
        allergy_order = {**order, 'request_id': '45ae85ad-e1ab-4a4a-808a-e4fd0e59a4d3', 'allergy_notes': 'Peanuts', 'customer_name': 'Fixture guest'}
        status, allergy_receipt = request('submit', host_token=host_token, extra=allergy_order)
        check(status == 200 and allergy_receipt['data']['allergy_notes'] == 'Peanuts'
              and 'transaction_allergy_notes' not in allergy_receipt['data'], 'public submission returns only guest allergy declaration')
        status, allergy_retry = request('submit', host_token=host_token, extra=allergy_order)
        check(status == 200 and allergy_retry == allergy_receipt and fixture('inspect')['allergy_logs'] == 1,
              'QR retries do not duplicate allergy log')
        status, _ = request('submit', host_token=host_token, extra={**allergy_order, 'allergy_notes': 'Milk'})
        check(status == 409 and fixture('inspect')['allergy_logs'] == 1, 'changed allergy with reused request ID is rejected')
        status, allergy_status = request('status', host_token=host_token, extra={
            'order_id': allergy_receipt['data']['order_id'], 'tracking_token': allergy_receipt['data']['tracking_token']})
        check(status == 200 and allergy_status['data']['allergy_notes'] == 'Peanuts'
              and 'transaction_allergy_notes' not in allergy_status['data'], 'public tracking never reveals transaction aggregate')
        status, queue = request('pending', token=tokens['authorized'])
        check(status == 200 and next(row for row in queue['data']['orders'] if row['order_id'] == allergy_order['request_id'])['allergy_notes'] == 'Peanuts',
              'cashier queue includes submitted allergy notes')
        fixture('old-column')
        status, incompatible = request('submit', host_token=host_token,
            extra={**order, 'request_id': '45ae85ad-e1ab-4a4a-808a-e4fd0e59a4d2'})
        state = fixture('inspect')
        check(status == 503 and 'database update' in incompatible['message']
              and 'continuation_order_id' not in state['columns'] and state['orders'] == 2,
              'existing incompatible schema remains untouched with a clear migration-needed response')
        fixture('deny-create')
        status, denied = request('menu', host_token=host_token)
        check(status == 503 and denied.get('success') is False
              and not any(fragment in json.dumps(denied).lower() for fragment in ['sqlstate', 'engine=', 'qr_fixture_app', 'identified by'])
              and fixture('inspect')['tables'] == ['tbl_pos_qr_hosts'], 'denied CREATE permission fails safely without SQL details or partial tables')
        fixture('restore-create')
        status, _ = request('menu', host_token=host_token)
        check(status == 200 and fixture('inspect')['ordinary_rows_unchanged'], 'authorized retry succeeds after CREATE permission is restored')
    print(f'Passed {checks} QR schema HTTP integration checks.', flush=True)
finally:
    for process in reversed(processes):
        if process.poll() is None:
            process.terminate()
            try:
                process.wait(timeout=20)
            except subprocess.TimeoutExpired:
                process.kill()
                process.wait()
    shutil.rmtree(base)
    print('Stopped disposable QR services and removed all temporary databases, tokens and configuration.', flush=True)
