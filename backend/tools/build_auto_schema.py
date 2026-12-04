#!/usr/bin/env python3
"""Build CREATE-only runtime catalogs from reviewed schemas, never from row data."""
from pathlib import Path
import hashlib
import json
import re

ROOT = Path(__file__).resolve().parents[2]
PATTERN = re.compile(r'CREATE TABLE\s+(?:IF NOT EXISTS\s+)?`?(\w+)`?\s*\(.*?\)\s*ENGINE\s*=\s*\w+[^;]*;', re.I | re.S)


def definitions(relative):
    source = ROOT / relative
    text = source.read_text()
    entries = {}
    for match in PATTERN.finditer(text):
        name = match.group(1)
        sql = re.sub(r'^CREATE TABLE\s+(?:IF NOT EXISTS\s+)?`?\w+`?', f'CREATE TABLE IF NOT EXISTS `{name}`', match.group(0), count=1, flags=re.I)
        # Only new absent tables use these defaults. Existing tables are untouched.
        # Keep the reviewed engine: some legacy wide MyISAM tables cannot be
        # silently converted to InnoDB without redesigning their column types.
        sql = re.sub(r'(?:DEFAULT\s+)?CHARSET\s*=\s*\w+', 'DEFAULT CHARSET=utf8mb4', sql, flags=re.I)
        sql = re.sub(r'CHARACTER SET\s+\w+', 'CHARACTER SET utf8mb4', sql, flags=re.I)
        sql = re.sub(r'COLLATE\s*(=|\s)\s*\w+', lambda m: 'COLLATE' + ('=' if m.group(1) == '=' else ' ') + 'utf8mb4_general_ci', sql, flags=re.I)
        sql = re.sub(r'\s+AUTO_INCREMENT\s*=\s*\d+', '', sql, flags=re.I)
        if re.search(r'ENGINE=InnoDB\b', sql, re.I):
            sql = re.sub(r'\s+ROW_FORMAT\s*=\s*\w+', '', sql, flags=re.I)
            sql = sql[:-1] + ' ROW_FORMAT=DYNAMIC;'
        assert sql.count(';') == 1 and sql.endswith(';'), name
        assert 'DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci' in sql, name
        assert not re.search(r'\b(?:INSERT INTO|ALTER TABLE|DROP TABLE|TRUNCATE|CREATE DATABASE|USE\s+`)\b', sql, re.I), name
        entries[name] = {'sql': sql, 'depends': re.findall(r'REFERENCES\s+`?(\w+)`?', sql, re.I), 'source': relative}
    assert entries, relative
    return entries


def build():
    output = ROOT / 'backend/src/pos-schema'
    output.mkdir(parents=True, exist_ok=True)
    extra = {}
    for file in ['database/2026-06-28_pos_settings_layout_mode.sql', 'database/2026-07-23_tbl_pos_user_permissions.sql', 'database/2026-11-16_pos_table_layout.sql']:
        extra.update(definitions(file))
    optional = definitions('database/2026-11-16_pos_optional_api_tables.sql')
    for kind, source, count in [('primary', 'database/2026-11-13_grumpy_primary_schema.sql', 82), ('report', 'database/2026-11-13_reports_database_schema.sql', 84)]:
        tables = definitions(source)
        assert len(tables) == count
        # This unrelated legacy HRIS table has 86 VARCHAR columns and exceeds
        # MySQL's 65,535-byte row limit when converted to utf8mb4. Do not silently
        # change its field types or deploy a CREATE statement that cannot run.
        tables.pop('tbl_payroll_employee_masterlist')
        tables.update(extra)
        if kind == 'primary':
            tables.update(definitions('database/2026-12-03_pos_order_allergy_logs.sql'))
        tables.update({name: value for name, value in optional.items() if (kind == 'report') == (name == 'tbl_pos_report_backfill_jobs')})
        for name, value in tables.items():
            assert all(dependency in tables for dependency in value['depends']), name
        sources = {entry['source'] for entry in tables.values()}
        document = {'schemaVersion': 1, 'catalog': kind, 'newTableEngine': 'preserve reviewed definition', 'newTableCollation': 'utf8mb4_general_ci', 'excludedTables': {'tbl_payroll_employee_masterlist': 'Legacy HRIS/payroll schema exceeds the utf8mb4 row-size limit; retain its existing audited schema or migrate it separately.'}, 'sources': {file: hashlib.sha256((ROOT/file).read_bytes()).hexdigest() for file in sorted(sources)}, 'tables': tables}
        (output / f'{kind}.json').write_text(json.dumps(document, indent=2) + '\n')
        # The same definitions are supplied for manual installation; no seeds/ALTER.
        sql = '-- CREATE-ONLY: select your ' + kind.upper() + ' database before running.\n-- Existing tables, accounts, rows and settings are preserved.\n\n'
        pending, written = dict(tables), set()
        while pending:
            ready = [name for name, entry in pending.items() if set(entry['depends']) <= written]
            assert ready, 'Cyclic table dependency'
            for name in ready:
                sql += pending.pop(name)['sql'] + '\n\n'
                written.add(name)
        (ROOT / f'database/2026-11-16_auto_create_{kind}.sql').write_text(sql)
        print(f'{kind}: {len(tables)} approved CREATE-only definitions')


if __name__ == '__main__':
    build()
