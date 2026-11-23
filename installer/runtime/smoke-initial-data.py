#!/usr/bin/env python3
"""Verify initial-data provisioning in a disposable socket-only MariaDB.

The production input is the parser's normalized JSON. Optional --source-sql
also compares a parser-approved original against MariaDB's literal decoding,
using a dedicated reference database account with no global privileges. No
installed service or configuration is opened; XAMPP reads are denied to every
database/PHP child. Private fixture rows are removed when the test finishes.
"""
from pathlib import Path
import argparse
import hashlib
import json
import os
import shutil
import subprocess
import tempfile
import time

parser = argparse.ArgumentParser()
mode = parser.add_mutually_exclusive_group(required=True)
mode.add_argument('--initial-data')
mode.add_argument('--generic', action='store_true', help='Run the existing generic provisioning regression suite instead.')
parser.add_argument('--report')
parser.add_argument('--source-sql', help='Optional original dump for restricted disposable SQL-decoding comparison.')
arguments = parser.parse_args()
repo = Path(__file__).resolve().parents[2]
runtime = repo / 'installer/cache/standalone-runtime/darwin'
raw = Path(arguments.initial_data).resolve(strict=True).read_bytes() if arguments.initial_data else None
initial = json.loads(raw) if raw else None
if arguments.source_sql and initial is None:
    parser.error('--source-sql requires --initial-data')
original = Path(arguments.source_sql).resolve(strict=True) if arguments.source_sql else None
if original is not None:
    # Validate through the full production grammar before any SQL execution.
    # Deep equality also pins this test to the exact normalized artifact.
    verifier = """const fs=require('node:fs');const assert=require('node:assert/strict');
const {parseInitialData}=require(process.argv[1]);
const actual=parseInitialData(fs.readFileSync(process.argv[2]),{schemaManifest:JSON.parse(fs.readFileSync(process.argv[3],'utf8'))});
try{assert.deepEqual(actual,JSON.parse(fs.readFileSync(process.argv[4],'utf8')))}catch{throw new Error('Source and normalized initial-data artifact differ; values withheld.')}
"""
    result = subprocess.run(['node', '-e', verifier, str(repo / 'installer/scripts/initial-data.cjs'),
                             str(original), str(repo / 'installer/schema/schema-manifest.json'),
                             str(Path(arguments.initial_data).resolve())], capture_output=True, text=True)
    if result.returncode:
        raise RuntimeError('Source dump grammar/artifact verification failed; no SQL was executed and diagnostic values are withheld.')
prefix = 'lightem-installer-dbtest-' if arguments.generic else 'lightem-initial-datatest-'
base = Path(tempfile.mkdtemp(prefix=prefix, dir='/private/tmp'))
os.chmod(base, 0o700)
policy = ['/usr/bin/sandbox-exec', '-p', '(version 1)(allow default)(deny file-read* (subpath "/Applications/XAMPP"))']
environment = {**os.environ, 'PATH': '/usr/bin:/bin:/usr/sbin:/sbin', 'PHP_INI_SCAN_DIR': ''}
process = None


def run(command, **options):
    return subprocess.run(policy + [str(value) for value in command], env=environment, check=True, **options)


try:
    data = base / 'data'
    temporary = base / 'tmp'
    data.mkdir(mode=0o700)
    temporary.mkdir(mode=0o700)
    with (base / 'initialize.log').open('wb') as log:
        run([runtime / 'bin/mysql_install_db', '--no-defaults', f'--basedir={runtime}',
             f'--datadir={data}', f'--tmpdir={temporary}', '--auth-root-authentication-method=normal',
             '--skip-test-db'], stdout=log, stderr=subprocess.STDOUT, timeout=60)
    with (base / 'service.log').open('wb') as log:
        command = [runtime / 'bin/mysqld', '--no-defaults', f'--basedir={runtime}', f'--datadir={data}',
                   f'--socket={base}/mysql.sock', f'--pid-file={base}/mysql.pid', f'--tmpdir={temporary}',
                   '--skip-networking', '--event-scheduler=OFF', '--innodb-buffer-pool-size=32M']
        process = subprocess.Popen(policy + [str(value) for value in command], env=environment,
                                   stdout=log, stderr=subprocess.STDOUT)
        for _ in range(150):
            if process.poll() is not None:
                raise RuntimeError('Disposable initial-data MariaDB exited before becoming ready.')
            if (base / 'mysql.sock').exists():
                break
            time.sleep(.1)
        else:
            raise RuntimeError('Disposable initial-data MariaDB did not become ready.')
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
        manifest = {
            'version': '0.0.1', 'buildId': 'initial-data-fixture-1', 'backendSha256': 'a' * 64,
            'runtimeKind': 'standalone',
        }
        if initial is not None:
            seed = payload / 'database/initial-data.json'
            seed.write_bytes(raw)
            os.chmod(seed, 0o600)
            manifest['initialData'] = {
                'sha256': hashlib.sha256(raw).hexdigest(), 'sourceSha256': initial['sourceSha256'],
                'tableCount': initial['tableCount'], 'rowCount': initial['rowCount'],
            }
        (payload / 'manifest.json').write_text(json.dumps(manifest))
        if original is not None:
            source_audit = base / 'source-audit.sql'
            source_audit.write_bytes(original.read_bytes())
            os.chmod(source_audit, 0o600)
        command = [runtime / 'bin/php', '-n', '-d', 'zend.exception_ignore_args=1']
        if arguments.generic:
            command += [repo / 'installer/tests/provision.test.php', '--test-socket', base / 'mysql.sock', '--backend', backend]
        else:
            command += [repo / 'installer/tests/initial-data.test.php', '--fixture', base]
        if original is not None:
            command += ['--runtime', runtime]
        if arguments.report and not arguments.generic:
            command += ['--report', str(Path(arguments.report).resolve())]
        print('Running ' + ('generic provisioning' if arguments.generic else 'initial-data')
              + ' fixtures with private socket and XAMPP reads denied.', flush=True)
        run(command, timeout=240)
finally:
    if process is not None and process.poll() is None:
        process.terminate()
        try:
            process.wait(timeout=20)
        except subprocess.TimeoutExpired:
            process.kill()
            process.wait()
    shutil.rmtree(base)
    print('Stopped the fixture server and removed all temporary database/configuration/row files.', flush=True)
