#!/usr/bin/env python3
"""Exercise database reset only in an isolated, disposable MariaDB instance.

The child sandbox denies XAMPP access. No installed service, application,
database directory or configuration is touched.
"""
from pathlib import Path
import json
import os
import shutil
import socket
import subprocess
import tempfile
import time

repo = Path(__file__).resolve().parents[2]
runtime = repo / 'installer/cache/standalone-runtime/darwin'
base = Path(tempfile.mkdtemp(prefix='lightem-standalone-resettest-', dir='/private/tmp'))
policy = ['/usr/bin/sandbox-exec', '-p', '(version 1)(allow default)(deny file-read* (subpath "/Applications/XAMPP"))']
env = {**os.environ, 'PATH': '/usr/bin:/bin:/usr/sbin:/sbin', 'PHP_INI_SCAN_DIR': ''}
process = None


def run(arguments, **kwargs):
    return subprocess.run(policy + [str(arg) for arg in arguments], env=env, check=True, **kwargs)


try:
    data = base / 'data'
    temporary = base / 'tmp'
    data.mkdir(mode=0o700)
    temporary.mkdir(mode=0o700)
    with (base / 'initialize.log').open('wb') as log:
        run([runtime / 'bin/mysql_install_db', '--no-defaults', f'--basedir={runtime}',
             f'--datadir={data}', f'--tmpdir={temporary}', '--auth-root-authentication-method=normal',
             '--skip-test-db'], stdout=log, stderr=subprocess.STDOUT, timeout=60)
    run([runtime / 'bin/php', '-n', repo / 'installer/common/database-admin.php',
         '--prepare-init-file', base / 'init.sql', '--credentials', base / 'root.txt',
         '--data-dir', data], stdout=subprocess.DEVNULL)
    with socket.socket() as listener:
        listener.bind(('127.0.0.1', 0))
        port = listener.getsockname()[1]
    with (base / 'service.log').open('wb') as log:
        command = [runtime / 'bin/mysqld', '--no-defaults', f'--basedir={runtime}',
                   f'--datadir={data}', f'--socket={base}/mysql.sock', f'--pid-file={base}/mysql.pid',
                   f'--tmpdir={temporary}', '--bind-address=127.0.0.1', f'--port={port}',
                   '--skip-name-resolve', '--event-scheduler=OFF', f'--init-file={base}/init.sql',
                   '--innodb-buffer-pool-size=32M']
        process = subprocess.Popen(policy + [str(arg) for arg in command], env=env,
                                   stdout=log, stderr=subprocess.STDOUT, start_new_session=True)
        for _ in range(150):
            if process.poll() is not None:
                raise RuntimeError((base / 'service.log').read_text())
            try:
                with socket.create_connection(('127.0.0.1', port), timeout=.2):
                    pass
                break
            except OSError:
                time.sleep(.1)
        else:
            raise RuntimeError('Disposable reset database did not start')
        backend = base / 'backend'
        for part in ['api', 'src']:
            destination = backend / part
            destination.mkdir(parents=True, mode=0o700)
            for file in (repo / 'backend' / part).glob('*.php'):
                if file.name != 'config.php':
                    shutil.copyfile(file, destination / file.name)
        shutil.copytree(repo / 'installer/cache/build-vendor', backend / 'vendor')
        for part in ['uploads', 'item_pictures', 'api/images']:
            (backend / part).mkdir(parents=True, mode=0o700, exist_ok=True)
        payload = base / 'payload'
        payload.mkdir(mode=0o700)
        shutil.copytree(repo / 'installer/schema', payload / 'database')
        (payload / 'manifest.json').write_text(json.dumps({
            'version': '0.0.1', 'buildId': 'reset-fixture-1', 'backendSha256': 'a' * 64,
            'runtimeKind': 'standalone', 'runtimeVersion': 'fixture', 'runtimeSha256': 'b' * 64,
        }))
        print('Running reset recovery fixtures with XAMPP access denied.', flush=True)
        run([runtime / 'bin/php', '-n', repo / 'installer/tests/reset.test.php',
             '--fixture', base, '--port', port, '--runtime', runtime], timeout=240)
finally:
    if process is not None and process.poll() is None:
        process.terminate()
        try:
            process.wait(timeout=20)
        except subprocess.TimeoutExpired:
            process.kill()
            process.wait()
    shutil.rmtree(base)
    print('Stopped the disposable reset server and removed all fixture data.', flush=True)
