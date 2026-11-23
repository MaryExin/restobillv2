const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const crypto = require('node:crypto');
const { parseInitialData, prepareInitialData } = require('../scripts/initial-data.cjs');

const schemaManifest = { schemas: { primary: { tables: { fixture: ['id','value','amount','stamp'], parent:['id'] } }, report: { tables: { fixture:['id','value','amount','stamp'], parent:['id'] } } } };
const create = 'CREATE TABLE `fixture` (`id` bigint NOT NULL, `value` text DEFAULT NULL, `amount` decimal(30,8) DEFAULT NULL, `stamp` datetime DEFAULT current_timestamp()) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;';
const parse = sql => parseInitialData(Buffer.from(sql), { schemaManifest });

test('preserves exact numeric strings, Unicode, NULL and legacy dates without evaluating SQL', () => {
  const sql = `${create}\nINSERT INTO fixture (id,value,amount,stamp) VALUES (9007199254740993,'café 🍜',-12345678901234567890.12345678,'0000-00-00 00:00:00'),(0,NULL,1.25e+10,'2026-11-19 00:00:00');`;
  const data = parse(sql);
  assert.deepEqual(data.tables[0].rows, [
    ['9007199254740993','café 🍜','-12345678901234567890.12345678','0000-00-00 00:00:00'],
    ['0',null,'1.25e+10','2026-11-19 00:00:00'],
  ]);
  assert.equal(data.rowCount, 2);
  assert.equal(data.sourceSha256, crypto.createHash('sha256').update(sql).digest('hex'));
});

test('decodes MySQL escaped and doubled quotes while retaining literal delimiters/comment text', () => {
  const sql = create + String.raw`INSERT INTO fixture (id,value,amount,stamp) VALUES (1,'quote\' and ''double''; -- /* SQL */ \0\b\n\r\t\Z\\\%\_\q',NULL,NULL),(2,';',NULL,NULL),(3,'(',NULL,NULL);`;
  const data = parse(sql);
  assert.equal(data.tables[0].rows[0][1], "quote' and 'double'; -- /* SQL */ \0\b\n\r\t\x1a\\\\%\\_q");
  assert.equal(data.tables[0].rows[1][1], ';');
  assert.equal(data.tables[0].rows[2][1], '(');
});

test('accepts phpMyAdmin session metadata and extracts only approved row values', () => {
  const sql = `-- Fixture only\nSET SQL_MODE="NO_AUTO_VALUE_ON_ZERO"; START TRANSACTION; SET time_zone='+00:00';
/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET NAMES utf8mb4 */;
${create}
INSERT INTO fixture (value,id,stamp,amount) VALUES ('first',2,NULL,1.20);
INSERT INTO fixture (id,value,amount,stamp) VALUES (1,'second',3,NULL);
ALTER TABLE fixture ADD PRIMARY KEY (id), ADD KEY value_idx (value(20));
ALTER TABLE fixture MODIFY id bigint NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=9007199254740995;
COMMIT; /*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;`;
  const data = parse(sql);
  assert.deepEqual(data.tables[0].columns, ['id','value','amount','stamp']);
  assert.deepEqual(data.tables[0].rows, [['2','first','1.20',null],['1','second','3',null]]);
  assert.deepEqual(data.tableAutoIncrement, { fixture:'9007199254740995' });
});

test('keeps empty tables and permits consistent subset INSERT columns', () => {
  const data = parse(`${create} CREATE TABLE parent (id int NOT NULL); INSERT INTO fixture (value,id) VALUES ('only supplied fields',1);`);
  assert.equal(data.tableCount, 2);
  assert.deepEqual(data.tables[0].columns, ['id','value']);
  assert.deepEqual(data.tables[1].rows, []);
  assert.deepEqual(data.tables[1].columns, ['id']);
});

test('matches table and column identifiers case-insensitively to reviewed schema names', () => {
  const data = parse('CREATE TABLE FIXTURE (ID bigint, VALUE text, AMOUNT decimal(20,2), STAMP datetime); INSERT INTO FIXTURE (Value,ID) VALUES (NULL,1);');
  assert.equal(data.tables[0].name, 'fixture');
  assert.deepEqual(data.tables[0].columns, ['id','value']);
});

test('retains declarative CREATE and ALTER next-ID counters without numeric precision loss', () => {
  const data = parse('CREATE TABLE parent (id bigint NOT NULL AUTO_INCREMENT, PRIMARY KEY(id)) ENGINE=InnoDB AUTO_INCREMENT=18446744073709551615;');
  assert.equal(data.tableAutoIncrement.parent, '18446744073709551615');
  for (const counter of ['0','-1','1.5','1e2','18446744073709551616']) {
    assert.throws(() => parse(`${create} ALTER TABLE fixture AUTO_INCREMENT=${counter};`), /Initial data/);
  }
});

test('only allows inert known timestamp defaults and simple local foreign-key metadata', () => {
  const data = parse(`CREATE TABLE parent(id int NOT NULL); CREATE TABLE fixture(id int NOT NULL, value text, amount decimal(10,2), stamp datetime DEFAULT curdate()); ALTER TABLE fixture ADD CONSTRAINT fk_fixture FOREIGN KEY(id) REFERENCES parent(id) ON DELETE CASCADE ON UPDATE RESTRICT;`);
  assert.equal(data.tableCount, 2);
  assert.throws(() => parse('CREATE TABLE fixture(id int DEFAULT sleep(1),value text,amount int,stamp datetime);'), /Initial data/);
});

const rejectedStatements = [
  'DROP TABLE fixture;', 'DELETE FROM fixture;', 'UPDATE fixture SET value=NULL;',
  'CREATE DATABASE other;', 'USE other;', 'SELECT 1;', 'GRANT ALL ON fixture TO user;',
  'DELIMITER $$', 'CREATE TRIGGER sample BEFORE INSERT ON fixture FOR EACH ROW SET @x=1;',
  'CREATE TABLE other AS SELECT * FROM fixture;', 'LOCK TABLES fixture WRITE;',
  '/*!40101 DROP TABLE fixture */;', '/*!40101 SET @x=1 */;',
  "INSERT INTO another.fixture (id,value) VALUES (1,'x');",
  "INSERT INTO fixture (id,value) VALUES (1,CONCAT('a','b'));",
  'INSERT INTO fixture (id,value) VALUES (1,CURRENT_TIMESTAMP());',
  'INSERT INTO fixture (id,value) VALUES (1,0x6162);',
  "INSERT INTO fixture (id,value) VALUES (1,X'6162');",
  'INSERT INTO fixture (id,value) VALUES (1,@variable);',
  "INSERT INTO fixture (id,value) VALUES (1,'x') ON DUPLICATE KEY UPDATE value='x';",
  'INSERT INTO fixture (id,value) SELECT 1,NULL;',
  'INSERT IGNORE INTO fixture (id,value) VALUES (1,NULL);',
  'ALTER TABLE fixture DROP COLUMN value;',
  'ALTER TABLE fixture ADD COLUMN injected text;',
  'ALTER TABLE fixture ADD CONSTRAINT fk_bad FOREIGN KEY(id) REFERENCES other.parent(id);',
  "SET SQL_MODE='NO_BACKSLASH_ESCAPES';", "SET SQL_MODE='ANSI_QUOTES';", "SET time_zone='+08:00';",
];
for (const [index, statement] of rejectedStatements.entries()) {
  test(`rejects unsupported/executable SQL variant ${index + 1}`, () => {
    assert.throws(() => parse(create + statement), /Initial data/);
  });
}

test('rejects malformed rows, conflicting column sets and invalid UTF-8 without logging data', () => {
  for (const sql of [
    create + "INSERT INTO fixture(id,value) VALUES (1,'private-row',3);",
    create + "INSERT INTO fixture(id,id) VALUES (1,2);",
    create + "INSERT INTO fixture(id,value) VALUES (1,'private-row'); INSERT INTO fixture(id,amount) VALUES (2,3);",
    create + "INSERT INTO fixture(id,value) VALUES (1,'private-row);",
    create + '/* unfinished',
  ]) {
    assert.throws(() => parse(sql), error => error.message.startsWith('Initial data') && !error.message.includes('private-row'));
  }
  assert.throws(() => parseInitialData(Buffer.from([0xff]), { schemaManifest }), /valid UTF-8/);
});

test('requires every supplied table/column to exist in BOTH destination schemas', () => {
  const modified = JSON.parse(JSON.stringify(schemaManifest));
  modified.schemas.report.tables.fixture = ['id'];
  assert.throws(() => parseInitialData(Buffer.from(create), { schemaManifest:modified }), /unapproved/);
  assert.throws(() => parse('CREATE TABLE unknown (id int);'), /unapproved/);
});

test('build interface returns deterministic contents and hashes without writing a data bundle', t => {
  const temp = fs.mkdtempSync(path.join(os.tmpdir(), 'restobill-initial-parser-'));
  t.after(() => fs.rmSync(temp, { recursive:true, force:true }));
  const source = path.join(temp, 'synthetic.sql'), manifestFile = path.join(temp, 'schema.json');
  fs.writeFileSync(source, create + "INSERT INTO fixture(id,value) VALUES (1,'fixture only');", { mode:0o600 });
  fs.writeFileSync(manifestFile, JSON.stringify(schemaManifest));
  const result = prepareInitialData({ source, schemaManifest:manifestFile });
  assert.equal(result.metadata.sha256, crypto.createHash('sha256').update(result.contents).digest('hex'));
  assert.equal(result.metadata.rowCount, 1);
  assert.equal(result.metadata.tableCount, 1);
  assert.deepEqual(result, prepareInitialData({ source, schemaManifest:manifestFile }));
  assert.deepEqual(fs.readdirSync(temp).sort(), ['schema.json','synthetic.sql']);
});
