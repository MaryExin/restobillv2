#!/usr/bin/env python3
"""Exercise manual forms and their merge engine on disposable MariaDB."""
from pathlib import Path
import json
import os
import shutil
import socket
import subprocess
import tempfile
import time
import urllib.error
import urllib.request

repo = Path(__file__).resolve().parents[2]
runtime = repo / 'installer/cache/standalone-runtime/darwin'
base = Path(tempfile.mkdtemp(prefix='lightem-business-importtest-', dir='/private/tmp'))
policy = ['/usr/bin/sandbox-exec', '-p', '(version 1)(allow default)(deny file-read* (subpath "/Applications/XAMPP"))']
env = {**os.environ, 'PATH': '/usr/bin:/bin:/usr/sbin:/sbin', 'PHP_INI_SCAN_DIR': ''}
process = None
http_process = None


def run(arguments, **kwargs):
    return subprocess.run(policy + [str(argument) for argument in arguments], env=env, check=True, **kwargs)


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
        process = subprocess.Popen(policy + [str(argument) for argument in command], env=env,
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
            raise RuntimeError('Disposable business import database did not start')
        http_root = base / 'http-backend'
        for part in ['api', 'src']:
            destination = http_root / part
            destination.mkdir(parents=True, mode=0o700)
            for file in (repo / 'backend' / part).glob('*.php'):
                if file.name != 'config.php':
                    shutil.copyfile(file, destination / file.name)
        shutil.copytree(repo / 'installer/cache/build-vendor', http_root / 'vendor')
        print('Running manual setup and internal merge fixtures with XAMPP access denied.', flush=True)
        run([runtime / 'bin/php', '-n', repo / 'backend/tests/PosBusinessSetupImport.integration.php',
             '--fixture', base, '--port', port], timeout=120)
        credentials = json.loads((base / 'http-fixture.json').read_text())
        with socket.socket() as listener:
            listener.bind(('127.0.0.1', 0))
            http_port = listener.getsockname()[1]
        with (base / 'http.log').open('wb') as http_log:
            http_process = subprocess.Popen(policy + [str(runtime / 'bin/php'), '-n',
                '-d', 'upload_max_filesize=2M', '-d', 'post_max_size=9M',
                '-d', f'upload_tmp_dir={temporary}', '-S', f'127.0.0.1:{http_port}', '-t', str(http_root)],
                env=env, stdout=http_log, stderr=subprocess.STDOUT, start_new_session=True)
            for _ in range(100):
                if http_process.poll() is not None:
                    raise RuntimeError('Disposable PHP HTTP fixture did not start')
                try:
                    with socket.create_connection(('127.0.0.1', http_port), timeout=.2):
                        pass
                    break
                except OSError:
                    time.sleep(.1)
            else:
                raise RuntimeError('Disposable PHP HTTP fixture did not listen')

            def request(token, payload=None):
                headers = {'Content-Type': 'application/json'}
                if token is not None:
                    headers['Authorization'] = f'Bearer {token}'
                req = urllib.request.Request(f'http://127.0.0.1:{http_port}/api/pos_business_setup.php',
                    data=None if payload is None else json.dumps(payload).encode(),
                    headers=headers, method='GET' if payload is None else 'POST')
                try:
                    with urllib.request.urlopen(req, timeout=10) as response:
                        return response.status, json.loads(response.read())
                except urllib.error.HTTPError as error:
                    return error.code, json.loads(error.read())

            http_checks = 0

            def check(condition, label):
                global http_checks
                if not condition:
                    raise RuntimeError(label)
                http_checks += 1
                print(f'PASS {label}', flush=True)

            status, _ = request(None)
            check(status == 400, 'manual setup endpoint rejects a missing authorization header')
            for identity, expected in [('admin', 403), ('expired', 401), ('forged', 401), ('wrongVersion', 401)]:
                status, response = request(credentials[identity], {'action': 'create', 'table': 'tbl_main_corporations', 'values': {}})
                check(status == expected, f'actual JSON form endpoint rejects {identity} token with HTTP {expected}')
            status, response = request(credentials['developer'])
            check(status == 200 and response.get('success') is True, 'developer can load manual setup field metadata and records')
            tables = {table['table']: table for table in response['data']['tables']}
            expected_tables = {'tbl_main_business_category', 'tbl_main_corporations', 'tbl_main_business_units', 'lkp_sales_type', 'tbl_pricing_by_sales_type'}
            check(set(tables) == expected_tables
                and all(table.get('fields') and isinstance(table.get('rows'), list) for table in tables.values())
                and all(field['name'] not in {'ID', 'seq', 'usertracker', 'createdtime'}
                        for table in tables.values() for field in table['fields']),
                'manual metadata exposes five business forms without local IDs or audit fields')

            def values(table, overrides):
                fields = {field['name']: field.get('default_value', '') for field in tables[table]['fields']}
                if set(overrides) - set(fields):
                    raise RuntimeError('The manual form is missing an expected business field')
                return {**fields, **overrides}

            def listing():
                status, response = request(credentials['developer'])
                if status != 200 or response.get('success') is not True:
                    raise RuntimeError('Cannot reload manual setup records')
                return {table['table']: table for table in response['data']['tables']}

            def find_record(table, key, expected):
                matches = [row for row in listing()[table]['rows'] if str(row['values'][key]) == expected]
                if len(matches) != 1:
                    raise RuntimeError('Manual listing did not resolve exactly one expected record')
                return matches[0]

            def create(table, form_values):
                return request(credentials['developer'], {'action': 'create', 'table': table, 'values': form_values})

            def update(table, row, form_values):
                return request(credentials['developer'], {'action': 'update', 'table': table,
                    'id': row['id'], 'version': row['version'], 'values': form_values})

            corporation = values('tbl_main_corporations', {'Corp_Code': '303', 'Corp_Name': 'Created manual corporation', 'Status': 'Active'})
            status, response = create('tbl_main_corporations', corporation)
            check(status == 200 and response.get('success') is True and response['data']['changed'] is True,
                'manual corporation form creates a new record from JSON fields')
            created = find_record('tbl_main_corporations', 'Corp_Code', '303')
            check(isinstance(created['id'], str) and bool(created['version']),
                'created records expose exact string IDs and edit versions')
            status, response = create('tbl_main_corporations', {**corporation, 'Corp_Name': 'Forbidden duplicate overwrite'})
            check(status == 409 and response.get('code') == 'DUPLICATE_ENTRY' and response.get('message') == 'Duplicate entry',
                'creating an existing key reports Duplicate entry even with different details')
            check(find_record('tbl_main_corporations', 'Corp_Code', '303') == created,
                'duplicate creation does not update the existing record or version')
            edited_values = {**created['values'], 'Corp_Name': 'Edited manual corporation'}
            status, response = update('tbl_main_corporations', created, edited_values)
            check(status == 200 and response.get('success') is True and response['data']['changed'] is True,
                'explicit Edit updates only the selected existing record')
            edited = find_record('tbl_main_corporations', 'Corp_Code', '303')
            check(edited['id'] == created['id'] and edited['key'] == created['key']
                and edited['version'] != created['version'] and edited['values']['Corp_Name'] == 'Edited manual corporation',
                'explicit edit preserves identity and advances its record version')
            status, response = update('tbl_main_corporations', created, {**created['values'], 'Corp_Name': 'Stale overwrite'})
            check(status == 409 and response.get('code') == 'STALE_RECORD'
                and find_record('tbl_main_corporations', 'Corp_Code', '303') == edited,
                'stale edit version cannot overwrite a newer saved form')
            status, response = update('tbl_main_corporations', edited, {**edited['values'], 'Corp_Code': '304'})
            check(status == 409 and response.get('code') == 'IMMUTABLE_KEY'
                and find_record('tbl_main_corporations', 'Corp_Code', '303') == edited,
                'editing cannot rename an existing business key')
            large = find_record('tbl_main_corporations', 'Corp_Code', '9007199254740991')
            status, response = update('tbl_main_corporations', large, {**large['values'], 'Corp_Name': 'Edited large manual corporation'})
            large_edited = find_record('tbl_main_corporations', 'Corp_Code', '9007199254740991')
            check(status == 200 and large_edited['id'] == '9007199254000001'
                and large_edited['values']['Corp_Name'] == 'Edited large manual corporation',
                'manual editing preserves a large DOUBLE ID and maximum exact corporation code')

            category = values('tbl_main_business_category', {'Category_Code': 'MANUAL-CAT', 'Category_Name': 'Manual category',
                'Print_Color1': '86', 'Print_Color2': '138', 'Print_Color3': '255', 'Status': 'Active'})
            status, response = create('tbl_main_business_category', category)
            check(status == 200 and response.get('success') is True, 'manual category form creates its entered business fields')
            padded_category = values('tbl_main_business_category', {'Category_Code': ' PADDED-CAT ',
                'Category_Name': 'Canonical category', 'Print_Color1': '0', 'Print_Color2': '0', 'Print_Color3': '0', 'Status': 'Active'})
            status, response = create('tbl_main_business_category', padded_category)
            padded_row = response.get('data', {}).get('row')
            check(status == 200 and response.get('success') is True and isinstance(padded_row, dict)
                and padded_row['values']['Category_Code'] == 'PADDED-CAT'
                and isinstance(padded_row['id'], str) and bool(padded_row['id']) and bool(padded_row['version']),
                'padded create key returns the saved canonical record, ID and version without a false failure')
            status, response = update('tbl_main_business_category', padded_row,
                {**padded_row['values'], 'Category_Name': 'Edited canonical category'})
            canonical_edited = find_record('tbl_main_business_category', 'Category_Code', 'PADDED-CAT')
            check(status == 200 and response.get('success') is True and canonical_edited['id'] == padded_row['id']
                and canonical_edited['values']['Category_Name'] == 'Edited canonical category',
                'canonical record returned after padded creation supports an explicit edit')
            unit = values('tbl_main_business_units', {'Category_Code': 'MANUAL-CAT', 'Corp_Code': '303', 'Unit_Code': 'MANUAL-UNIT',
                'Unit_Name': 'Manual branch', 'Date_Open': '2026-11-13', 'Status': 'Active'})
            status, response = create('tbl_main_business_units', unit)
            check(status == 200 and response.get('success') is True, 'manual business-unit form resolves existing category and corporation')
            sales = values('lkp_sales_type', {'sales_type_id': 'ST-MANUAL', 'description': 'MANUAL ORDER', 'deletestatus': 'Active'})
            status, response = create('lkp_sales_type', sales)
            check(status == 200 and response.get('success') is True, 'manual sales-type form supplies business fields without audit inputs')
            pricing = values('tbl_pricing_by_sales_type', {'busunitcode': 'MANUAL-UNIT', 'sales_type_id': 'ST-MANUAL',
                'pricing_category': 'PRICE-MANUAL', 'deletestatus': 'Active'})
            status, response = create('tbl_pricing_by_sales_type', pricing)
            check(status == 200 and response.get('success') is True, 'manual pricing form resolves its selected unit and sales type')
            pricing_created = find_record('tbl_pricing_by_sales_type', 'busunitcode', 'MANUAL-UNIT')
            status, response = create('tbl_pricing_by_sales_type', {**pricing, 'pricing_category': 'PRICE-SECOND'})
            check(status == 409 and response.get('code') == 'DUPLICATE_ENTRY'
                and find_record('tbl_pricing_by_sales_type', 'busunitcode', 'MANUAL-UNIT') == pricing_created,
                'pricing duplicate detection matches unit and sales type without replacing its pricing category')
            status, response = update('tbl_pricing_by_sales_type', pricing_created,
                {**pricing_created['values'], 'pricing_category': 'PRICE-EDITED'})
            pricing_edited = find_record('tbl_pricing_by_sales_type', 'busunitcode', 'MANUAL-UNIT')
            check(status == 200 and pricing_edited['id'] == pricing_created['id']
                and pricing_edited['values']['pricing_category'] == 'PRICE-EDITED',
                'explicit pricing edit changes the category while retaining its local mapping ID')
            status, response = create('tbl_main_business_units', {**unit, 'Unit_Code': 'MANUAL-BAD', 'Category_Code': 'ABSENT-CATEGORY'})
            check(status == 422 and response.get('success') is False,
                'manual form returns validation errors for missing parent references')
            expectations = {'corporations': [
                {'id': edited['id'], 'code': '303', 'name': 'Edited manual corporation'},
                {'id': large_edited['id'], 'code': '9007199254740991', 'name': 'Edited large manual corporation'},
            ]}
            (base / 'http-expectations.json').write_text(json.dumps(expectations))
            run([runtime / 'bin/php', '-n', repo / 'backend/tests/PosBusinessSetupImport.integration.php',
                 '--fixture', base, '--port', port, '--verify-http'], timeout=30)
            print(f'Completed {http_checks} isolated HTTP manual-form checks.', flush=True)
finally:
    if http_process is not None and http_process.poll() is None:
        http_process.terminate()
        try:
            http_process.wait(timeout=10)
        except subprocess.TimeoutExpired:
            http_process.kill()
            http_process.wait()
    if process is not None and process.poll() is None:
        process.terminate()
        try:
            process.wait(timeout=20)
        except subprocess.TimeoutExpired:
            process.kill()
            process.wait()
    shutil.rmtree(base)
    print('Stopped the disposable import server and removed all fixture data.', flush=True)
