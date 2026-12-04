#!/usr/bin/env python3
"""Real PDO/mysqli tests in a disposable MariaDB; installed XAMPP is unreadable."""
from pathlib import Path
import os
import shutil
import socket
import subprocess
import tempfile
import time

repo = Path(__file__).resolve().parents[2]
runtime = repo / 'installer/cache/standalone-runtime/darwin'
base = Path(tempfile.mkdtemp(prefix='restobill-schema-helper-', dir='/private/tmp'))
policy = ['/usr/bin/sandbox-exec', '-p', '(version 1)(allow default)(deny file-read* (subpath "/Applications/XAMPP"))']
env = {**os.environ, 'PATH':'/usr/bin:/bin:/usr/sbin:/sbin', 'PHP_INI_SCAN_DIR':''}
server = None

def run(args, **kwargs):
    return subprocess.run(policy + [str(x) for x in args], env=env, check=True, **kwargs)

try:
    data, temporary = base/'data', base/'tmp'
    data.mkdir(mode=0o700); temporary.mkdir(mode=0o700)
    with (base/'init.log').open('wb') as log:
        run([runtime/'bin/mysql_install_db','--no-defaults',f'--basedir={runtime}',f'--datadir={data}',f'--tmpdir={temporary}','--auth-root-authentication-method=normal','--skip-test-db'], stdout=log, stderr=subprocess.STDOUT, timeout=60)
    run([runtime/'bin/php','-n',repo/'installer/common/database-admin.php','--prepare-init-file',base/'init.sql','--credentials',base/'root.txt','--data-dir',data],stdout=subprocess.DEVNULL)
    with socket.socket() as listener:
        listener.bind(('127.0.0.1',0)); port=listener.getsockname()[1]
    with (base/'server.log').open('wb') as log:
        command=[runtime/'bin/mysqld','--no-defaults',f'--basedir={runtime}',f'--datadir={data}',f'--tmpdir={temporary}',f'--socket={base}/mysql.sock',f'--pid-file={base}/mysql.pid','--bind-address=127.0.0.1',f'--port={port}','--skip-name-resolve','--event-scheduler=OFF',f'--init-file={base}/init.sql','--innodb-buffer-pool-size=32M']
        server=subprocess.Popen(policy+[str(x) for x in command],env=env,stdout=log,stderr=subprocess.STDOUT)
        for _ in range(150):
            if server.poll() is not None: raise RuntimeError('Private MariaDB exited before listening')
            try:
                with socket.create_connection(('127.0.0.1',port),timeout=.2): break
            except OSError: time.sleep(.1)
        else: raise RuntimeError('Private MariaDB did not listen')
        run([runtime/'bin/php','-n',repo/'backend/tests/pos_auto_schema_test.php','--fixture',base,'--port',port],timeout=90)
        run([runtime/'bin/php','-n',repo/'backend/tests/pos_order_allergies_mysql_test.php','--fixture',base,'--port',port],timeout=90)
finally:
    if server and server.poll() is None:
        server.terminate()
        try: server.wait(timeout=20)
        except subprocess.TimeoutExpired: server.kill(); server.wait()
    shutil.rmtree(base)
    print('Stopped private MariaDB and removed all fixture data and credentials.',flush=True)
