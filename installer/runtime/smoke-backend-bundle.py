#!/usr/bin/env python3
"""Isolated dependency and disabled-integration checks. Never loads live config."""
import argparse
import json
import os
from pathlib import Path
import shutil
import socket
import subprocess
import tempfile
import time
import urllib.error
import urllib.request

REPO = Path(__file__).resolve().parents[2]


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--php', default=str(REPO / 'installer/cache/standalone-runtime/darwin/bin/php'))
    parser.add_argument('--vendor', default=str(REPO / 'installer/cache/backend-bundle-dependencies/vendor'))
    parser.add_argument('--payload-root', help='Optional already-built htdocs directory to verify instead of source.')
    args = parser.parse_args()
    php = str(Path(args.php).resolve())
    source = Path(args.payload_root).resolve() if args.payload_root else REPO / 'backend'
    vendor = source / 'vendor' if args.payload_root else Path(args.vendor).resolve()
    checks = 0
    with tempfile.TemporaryDirectory(prefix='restobill-backend-smoke-') as folder:
        root = Path(folder)
        web = root / 'htdocs'
        web.mkdir()
        for name in ['api', 'src']:
            shutil.copytree(source / name, web / name, ignore=shutil.ignore_patterns('config.php', 'debug*', '*.log', '.DS_Store'))
        shutil.copytree(vendor, web / 'vendor')
        # Deliberately unreachable fixture database: no check may require a DB.
        (web / '.env').write_text('DB_HOST=127.0.0.1\nDB_PORT=9\nDB_NAME=fixture_unused\nDB_USER=fixture_unused\nDB_PASS=fixture_unused\nSECRET_KEY=fixture-only-unused-signing-key\n')
        (web / 'api/config.php').write_text("<?php return ['host'=>'127.0.0.1','port'=>9,'db'=>'fixture_unused','user'=>'fixture_unused','pass'=>'fixture_unused','report_db'=>'reports_database','charset'=>'utf8mb4'];\n")
        dependency_probe = r'''
require $argv[1].'/vendor/autoload.php';
foreach (['Dotenv\\Dotenv','PHPMailer\\PHPMailer\\PHPMailer','PhpOffice\\PhpSpreadsheet\\Spreadsheet','PhpOffice\\PhpSpreadsheet\\Writer\\Xlsx','Database','Auth','JWTCodec','PosSmtpConfig'] as $class) {
    if (!class_exists($class)) throw new RuntimeException('Missing dependency: '.$class);
}
$sheet = new PhpOffice\PhpSpreadsheet\Spreadsheet();
$sheet->getActiveSheet()->setCellValue('A1','Fixture only')->setCellValue('B1',123);
$file = $argv[2].'/fixture.xlsx';
(new PhpOffice\PhpSpreadsheet\Writer\Xlsx($sheet))->save($file);
$copy = PhpOffice\PhpSpreadsheet\IOFactory::load($file);
if ($copy->getActiveSheet()->getCell('A1')->getValue() !== 'Fixture only' || $copy->getActiveSheet()->getCell('B1')->getValue() !== 123) throw new RuntimeException('XLSX roundtrip failed.');
if (PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex(27) !== 'AA') throw new RuntimeException('Spreadsheet coordinate helper failed.');
echo "PASS 10 dependency/autoload/XLSX checks.\n";
'''
        subprocess.run([php, '-n', '-r', dependency_probe, str(web), str(root)], check=True)
        checks += 10
        with socket.socket() as listener:
            listener.bind(('127.0.0.1', 0))
            port = listener.getsockname()[1]
        environment = {key: value for key, value in os.environ.items() if not key.startswith(('DB_', 'WEB_SYNC_', 'SMTP_', 'REMOTE_ORDERS_', 'REMOTE_TRANSACTIONS_', 'OPENAI_')) and key != 'SECRET_KEY'}
        log = (root / 'php.log').open('w+')
        process = subprocess.Popen([php, '-n', '-S', f'127.0.0.1:{port}', '-t', str(web)], stdout=log, stderr=log, env=environment)
        try:
            for _ in range(100):
                if process.poll() is not None:
                    raise RuntimeError('Private PHP fixture exited before startup.')
                try:
                    with socket.create_connection(('127.0.0.1', port), timeout=.1):
                        break
                except OSError:
                    time.sleep(.05)
            else:
                raise RuntimeError('Private PHP fixture did not start.')
            cases = [
                ('/api/pos_business_setup.php', None, 400, 'incomplete authorization header'),
                ('/api/send_daily_report.php', {'emailTo':'recipient@example.invalid','datefrom':'2026-01-01','dateto':'2026-01-01','reportData':[{'Fixture':1}]}, 503, 'Email delivery is not configured'),
                ('/api/read_pos_app_orders_auto.php?categoryCode=FIXTURE&unitCode=FIXTURE&pricingCode=FIXTURE', None, 503, 'Remote orders are not configured'),
                ('/api/mutationpostransactionload.php', {'busunitcode':'FIXTURE','pos_trans_id':'FIXTURE'}, 503, 'Remote transaction loading is not configured'),
                ('/api/chat.php', {'messages':[]}, 503, 'Missing OpenAI API Key'),
            ]
            for endpoint, data, expected_status, expected_message in cases:
                request = urllib.request.Request(f'http://127.0.0.1:{port}{endpoint}', data=None if data is None else json.dumps(data).encode(), headers={'Content-Type':'application/json'})
                try:
                    response = urllib.request.urlopen(request, timeout=5)
                except urllib.error.HTTPError as error:
                    response = error
                with response:
                    body = response.read()
                    result = json.loads(body)
                    assert response.status == expected_status, (endpoint, response.status)
                    assert expected_message in (result.get('message') or result.get('error') or ''), endpoint
                    assert 'application/json' in response.headers.get('Content-Type', ''), endpoint
                    checks += 1
            print(f'PASS {checks} dependency and isolated HTTP checks; no database or outbound integration used.')
        finally:
            process.terminate()
            try:
                process.wait(timeout=5)
            except subprocess.TimeoutExpired:
                process.kill()
                process.wait()
            log.close()


if __name__ == '__main__':
    main()
