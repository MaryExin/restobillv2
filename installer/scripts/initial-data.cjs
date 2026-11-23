// Converts an explicitly supplied MySQL/phpMyAdmin backup to inert portable rows.
// No SQL statement from the input is executed or included in the output.
const fs = require('node:fs');
const crypto = require('node:crypto');
const { TextDecoder } = require('node:util');

const identifierPattern = /^[A-Za-z_][A-Za-z0-9_]*$/;
const columnTypes = new Set(('tinyint smallint mediumint int integer bigint decimal numeric double float real boolean bool bit char varchar tinytext text mediumtext longtext binary varbinary tinyblob blob mediumblob longblob date datetime timestamp time year enum set json').split(' '));
const hash = value => crypto.createHash('sha256').update(value).digest('hex');

function fail(message, statement = 0) {
  // Never include source SQL, row values or filenames in parser errors.
  throw new Error(`Initial data ${statement ? `statement ${statement}: ` : ''}${message}`);
}

function tokenize(sql, executable = false) {
  const result = [];
  for (let index = 0; index < sql.length;) {
    const char = sql[index], next = sql[index + 1];
    if (/\s/.test(char)) { index++; continue; }
    if (char === '#' || (char === '-' && next === '-' && /\s/.test(sql[index + 2] || ' '))) {
      const end = sql.indexOf('\n', index); index = end < 0 ? sql.length : end + 1; continue;
    }
    if (char === '/' && next === '*') {
      const end = sql.indexOf('*/', index + 2);
      if (end < 0) fail('contains an unfinished comment.');
      if (sql[index + 2] === '!') {
        if (executable) fail('contains nested executable comments.');
        const inner = tokenize(sql.slice(index + 3, end).replace(/^\d{5,6}\s*/, ''), true);
        if (inner[0]?.type !== 'word' || inner[0].value.toUpperCase() !== 'SET' || inner.some(token => token.value === ';')) {
          fail('contains an unsupported executable comment.');
        }
        result.push({ type: 'directive', value: inner });
      }
      index = end + 2; continue;
    }
    if (char === "'" || char === '"' || char === '`') {
      const quote = char; let value = ''; let closed = false; index++;
      while (index < sql.length) {
        const item = sql[index++];
        if (item === quote) {
          if (sql[index] === quote) { value += quote; index++; continue; }
          closed = true; break;
        }
        if (item === '\\') {
          if (index >= sql.length) fail('contains an unfinished quoted value.');
          const escaped = sql[index++];
          const replacements = { '0':'\0', b:'\b', n:'\n', r:'\r', t:'\t', Z:'\x1a', '\\':'\\', "'":"'", '"':'"' };
          // MySQL retains the wildcard escape outside a LIKE expression.
          value += escaped === '%' || escaped === '_' ? '\\' + escaped : (replacements[escaped] ?? escaped);
        } else value += item;
      }
      if (!closed) fail('contains an unfinished quoted value.');
      result.push({ type: quote === '`' ? 'identifier' : 'string', value });
      continue;
    }
    const number = sql.slice(index).match(/^[+-]?(?:\d+(?:\.\d*)?|\.\d+)(?:[eE][+-]?\d+)?/);
    if (number) { result.push({ type:'number', value:number[0] }); index += number[0].length; continue; }
    const word = sql.slice(index).match(/^[A-Za-z_][A-Za-z0-9_$]*/);
    if (word) { result.push({ type:'word', value:word[0] }); index += word[0].length; continue; }
    if ('(),.;=@'.includes(char)) { result.push({ type:'symbol', value:char }); index++; continue; }
    fail('contains unsupported SQL syntax.');
  }
  return result;
}

class Reader {
  constructor(tokens, statement) { this.tokens = tokens; this.index = 0; this.statement = statement; }
  peek(value) { const token = this.tokens[this.index]; return token && ['word','symbol'].includes(token.type) && token.value.toUpperCase() === value.toUpperCase(); }
  take(value) { if (this.peek(value)) { this.index++; return true; } return false; }
  expect(value) { if (!this.take(value)) this.error('contains unsupported or incomplete syntax.'); }
  pop() { const value = this.tokens[this.index++]; if (!value) this.error('ends unexpectedly.'); return value; }
  id() {
    const token = this.pop();
    if (!['word','identifier'].includes(token.type) || !identifierPattern.test(token.value)) this.error('contains an unsupported identifier.');
    return token.value;
  }
  string() { const token = this.pop(); if (token.type !== 'string') this.error('requires a quoted metadata value.'); return token.value; }
  unsigned() {
    const token = this.pop();
    if (token.type !== 'number' || !/^\d+$/.test(token.value)) this.error('requires an unsigned integer.');
    return token.value.replace(/^0+(?=\d)/, '');
  }
  finish() { if (this.index !== this.tokens.length) this.error('contains trailing or unsupported SQL.'); }
  error(message) { fail(message, this.statement); }
}

function statements(tokens) {
  const statements = []; let current = [];
  for (const token of tokens) {
    if (token.type === 'directive') {
      if (current.length) fail('contains an executable comment inside another statement.');
      current = token.value;
    } else if (token.type === 'symbol' && token.value === ';') {
      if (current.length) statements.push(current);
      current = [];
    } else current.push(token);
  }
  if (current.length) statements.push(current);
  return statements;
}

function group(reader) {
  reader.expect('('); const result = []; let depth = 1;
  while (depth) {
    const token = reader.pop();
    if (token.value === '(' && token.type === 'symbol') depth++;
    if (token.value === ')' && token.type === 'symbol') depth--;
    if (depth) result.push(token);
  }
  return result;
}

function clauses(tokens, statement) {
  const result = []; let depth = 0, current = [];
  for (const token of tokens) {
    if (token.type === 'symbol' && token.value === '(') depth++;
    if (token.type === 'symbol' && token.value === ')') depth--;
    if (depth < 0) fail('contains unbalanced metadata.', statement);
    if (token.type === 'symbol' && token.value === ',' && depth === 0) {
      if (!current.length) fail('contains empty metadata.', statement);
      result.push(current); current = [];
    } else current.push(token);
  }
  if (depth || !current.length) fail('contains incomplete metadata.', statement);
  result.push(current); return result;
}

function literal(reader) {
  const token = reader.pop();
  if (token.type === 'string' || token.type === 'number') return token.value;
  if (token.type === 'word' && token.value.toUpperCase() === 'NULL') return null;
  if (token.type === 'word' && ['TRUE','FALSE'].includes(token.value.toUpperCase())) return token.value.toUpperCase() === 'TRUE' ? '1' : '0';
  reader.error('only permits quoted strings, numeric literals or NULL in rows.');
}

function defaultValue(reader) {
  // These built-in defaults are metadata only; none is evaluated for row data.
  if (['CURRENT_TIMESTAMP','CURRENT_DATE','CURRENT_TIME','CURDATE','CURTIME'].some(value => reader.take(value))) {
    if (reader.take('(')) { if (!reader.peek(')')) reader.unsigned(); reader.expect(')'); }
  } else literal(reader);
}

function columnDefinition(reader) {
  const name = reader.id(), type = reader.id().toLowerCase();
  if (!columnTypes.has(type)) reader.error('contains an unsupported column type.');
  if (type === 'double') reader.take('PRECISION');
  if (reader.peek('(')) {
    const definition = new Reader(group(reader), reader.statement);
    do {
      if (type === 'enum' || type === 'set') definition.string();
      else definition.unsigned();
    } while (definition.take(','));
    definition.finish();
  }
  let autoIncrement = false;
  while (reader.index < reader.tokens.length) {
    if (reader.take('UNSIGNED') || reader.take('ZEROFILL') || reader.take('NULL')) continue;
    if (reader.take('NOT')) { reader.expect('NULL'); continue; }
    if (reader.take('DEFAULT')) { defaultValue(reader); continue; }
    if (reader.take('ON')) { reader.expect('UPDATE'); reader.expect('CURRENT_TIMESTAMP'); if (reader.take('(')) { if (!reader.peek(')')) reader.unsigned(); reader.expect(')'); } continue; }
    if (reader.take('AUTO_INCREMENT')) { autoIncrement = true; continue; }
    if (reader.take('CHARACTER')) { reader.expect('SET'); reader.id(); continue; }
    if (reader.take('COLLATE')) { reader.id(); continue; }
    if (reader.take('COMMENT')) { reader.string(); continue; }
    reader.error('contains an unsupported column expression or modifier.');
  }
  return { name, autoIncrement };
}

function keyColumns(reader, knownColumns) {
  const body = new Reader(group(reader), reader.statement);
  do {
    const column = body.id();
    if (!knownColumns.has(column.toLowerCase())) body.error('index references an undeclared column.');
    if (body.take('(')) { body.unsigned(); body.expect(')'); }
    body.take('ASC') || body.take('DESC');
  } while (body.take(','));
  body.finish();
}

function indexDefinition(reader, table, tables) {
  if (reader.take('CONSTRAINT')) {
    reader.id(); reader.expect('FOREIGN'); reader.expect('KEY');
    keyColumns(reader, table.columnNames);
    reader.expect('REFERENCES'); const target = reader.id();
    const referenced = tables.get(target.toLowerCase());
    // The referenced table may be declared later, but its destination must be approved.
    if (!table.approvedNames.has(target.toLowerCase())) reader.error('foreign key references an unapproved table.');
    const columns = new Reader(group(reader), reader.statement);
    do { const name = columns.id(); if (referenced && !referenced.columnNames.has(name.toLowerCase())) columns.error('foreign key references an undeclared column.'); } while (columns.take(','));
    columns.finish();
    while (reader.take('ON')) {
      if (!reader.take('DELETE') && !reader.take('UPDATE')) reader.error('contains an unsupported foreign-key modifier.');
      if (reader.take('CASCADE') || reader.take('RESTRICT')) continue;
      if (reader.take('SET')) { reader.expect('NULL'); continue; }
      reader.expect('NO'); reader.expect('ACTION');
    }
  } else {
    if (reader.take('PRIMARY')) reader.expect('KEY');
    else {
      reader.take('UNIQUE');
      if (!reader.take('KEY') && !reader.take('INDEX')) reader.error('contains unsupported key metadata.');
      if (!reader.peek('(')) reader.id();
    }
    if (reader.take('USING')) { if (!reader.take('BTREE') && !reader.take('HASH')) reader.error('unsupported index type.'); }
    keyColumns(reader, table.columnNames);
    if (reader.take('USING')) { if (!reader.take('BTREE') && !reader.take('HASH')) reader.error('unsupported index type.'); }
  }
  reader.finish();
}

function setAutoIncrement(reader, table, value) {
  if (value === '0' || value.length > 20 || BigInt(value) > 18446744073709551615n) reader.error('contains an out-of-range next-ID counter.');
  table.nextId = value;
}

function tableOptions(reader, table) {
  while (reader.index < reader.tokens.length) {
    if (reader.take('AUTO_INCREMENT')) { reader.expect('='); setAutoIncrement(reader, table, reader.unsigned()); continue; }
    if (reader.take('ENGINE')) {
      reader.take('='); const engine = reader.id().toUpperCase();
      if (!['INNODB','MYISAM','ARIA','MEMORY'].includes(engine)) reader.error('contains an unsupported storage engine.');
      continue;
    }
    const isDefault = reader.take('DEFAULT');
    if (reader.take('CHARSET') || (reader.take('CHARACTER') && (reader.expect('SET'), true)) || reader.take('COLLATE')) {
      reader.take('='); reader.id(); continue;
    }
    if (isDefault) reader.error('contains unsupported table defaults.');
    if (reader.take('ROW_FORMAT')) { reader.take('='); if (!['DYNAMIC','COMPACT','REDUNDANT','COMPRESSED','FIXED','DEFAULT'].some(value => reader.take(value))) reader.error('contains an unsupported row format.'); continue; }
    if (reader.take('COMMENT')) { reader.take('='); reader.string(); continue; }
    reader.error('contains an unsupported table option.');
  }
}

function setMetadata(reader) {
  if (reader.take('NAMES')) {
    if (!['UTF8','UTF8MB4'].some(value => reader.take(value))) reader.error('requires a UTF-8 dump.');
    reader.finish(); return;
  }
  let old = false;
  if (reader.take('@')) old = true;
  const key = reader.id().toUpperCase(); reader.expect('=');
  const saved = { OLD_CHARACTER_SET_CLIENT:'CHARACTER_SET_CLIENT', OLD_CHARACTER_SET_RESULTS:'CHARACTER_SET_RESULTS', OLD_COLLATION_CONNECTION:'COLLATION_CONNECTION' };
  if (old) {
    if (!saved[key]) reader.error('contains an unsupported session variable.');
    reader.expect('@'); reader.expect('@'); reader.expect(saved[key]);
  } else if (Object.values(saved).includes(key)) {
    reader.expect('@'); reader.expect('OLD_' + key);
  } else if (key === 'SQL_MODE') {
    const allowed = new Set(['NO_AUTO_VALUE_ON_ZERO','STRICT_TRANS_TABLES','STRICT_ALL_TABLES','NO_ZERO_DATE','NO_ZERO_IN_DATE','ERROR_FOR_DIVISION_BY_ZERO','NO_ENGINE_SUBSTITUTION']);
    const modes = reader.string().toUpperCase().split(',').filter(Boolean);
    if (modes.some(mode => !allowed.has(mode.trim()))) reader.error('contains an unsupported SQL mode.');
  } else if (key === 'TIME_ZONE') {
    if (reader.string() !== '+00:00') reader.error('requires UTC dump timestamps.');
  } else if (['FOREIGN_KEY_CHECKS','UNIQUE_CHECKS','AUTOCOMMIT'].includes(key)) {
    if (!['0','1'].includes(reader.unsigned())) reader.error('contains an unsupported session setting.');
  } else reader.error('contains an unsupported SET statement.');
  reader.finish();
}

function approvedSchema(manifest) {
  const schemas = manifest?.schemas;
  if (!schemas?.primary?.tables || !schemas?.report?.tables) fail('requires both reviewed destination schemas.');
  const primary = new Map(Object.entries(schemas.primary.tables).map(([name, columns]) => [name.toLowerCase(), { name, columns }]));
  const report = new Map(Object.entries(schemas.report.tables).map(([name, columns]) => [name.toLowerCase(), { name, columns }]));
  const approved = new Map();
  for (const [name, table] of primary) {
    if (!report.has(name)) continue;
    const reportColumns = new Set(report.get(name).columns.map(column => column.toLowerCase()));
    approved.set(name, { name: table.name, columns: new Map(table.columns.filter(column => reportColumns.has(column.toLowerCase())).map(column => [column.toLowerCase(), column])) });
  }
  return approved;
}

function parseInitialData(sourceBytes, { schemaManifest } = {}) {
  const bytes = Buffer.isBuffer(sourceBytes) ? sourceBytes : Buffer.from(sourceBytes);
  if (!bytes.length || bytes.length > 256 * 1024 * 1024) fail('source must be nonempty and no larger than 256 MiB.');
  let sql;
  try { sql = new TextDecoder('utf-8', { fatal: true }).decode(bytes); } catch { fail('source must be valid UTF-8.'); }
  const approved = approvedSchema(schemaManifest), tables = new Map();
  const input = statements(tokenize(sql));
  for (let index = 0; index < input.length; index++) {
    const reader = new Reader(input[index], index + 1);
    if (reader.take('SET')) { setMetadata(reader); continue; }
    if (reader.take('START')) { reader.expect('TRANSACTION'); reader.finish(); continue; }
    if (reader.take('COMMIT')) { reader.finish(); continue; }
    if (reader.take('CREATE')) {
      reader.expect('TABLE'); if (reader.take('IF')) { reader.expect('NOT'); reader.expect('EXISTS'); }
      const name = reader.id(), key = name.toLowerCase(), destination = approved.get(key);
      if (!destination || tables.has(key)) reader.error('table is unapproved or declared more than once.');
      const definitions = clauses(group(reader), reader.statement);
      const table = { name: destination.name, columns: [], columnNames: new Set(), insertColumns: null, rows: [], autoColumns: new Set(), approvedNames: new Set(approved.keys()), nextId: null };
      const keys = [];
      for (const definition of definitions) {
        const item = new Reader(definition, reader.statement);
        if (['PRIMARY','KEY','INDEX','UNIQUE','CONSTRAINT'].some(value => item.peek(value))) { keys.push(item); continue; }
        const column = columnDefinition(item), lower = column.name.toLowerCase();
        if (!destination.columns.has(lower) || table.columnNames.has(lower)) item.error('column is unapproved or declared more than once.');
        table.columns.push(destination.columns.get(lower)); table.columnNames.add(lower);
        if (column.autoIncrement) table.autoColumns.add(lower);
      }
      if (!table.columns.length) reader.error('declares no supported columns.');
      tables.set(key, table);
      for (const item of keys) indexDefinition(item, table, tables);
      tableOptions(reader, table); continue;
    }
    if (reader.take('INSERT')) {
      reader.expect('INTO'); const name = reader.id(), table = tables.get(name.toLowerCase());
      if (!table) reader.error('INSERT references a table without approved CREATE metadata.');
      const columnReader = new Reader(group(reader), reader.statement), columns = [], seen = new Set();
      do {
        const column = columnReader.id().toLowerCase();
        if (!table.columnNames.has(column) || seen.has(column)) columnReader.error('INSERT column is undeclared or repeated.');
        columns.push(approved.get(name.toLowerCase()).columns.get(column)); seen.add(column);
      } while (columnReader.take(','));
      columnReader.finish(); reader.expect('VALUES');
      if (table.insertColumns === null) table.insertColumns = table.columns.filter(column => seen.has(column.toLowerCase()));
      if (table.insertColumns.length !== columns.length || table.insertColumns.some(column => !seen.has(column.toLowerCase()))) reader.error('INSERT column sets differ within one table.');
      const positions = table.insertColumns.map(column => columns.indexOf(column));
      do {
        reader.expect('('); const values = [];
        do { values.push(literal(reader)); } while (reader.take(','));
        reader.expect(')');
        if (values.length !== columns.length) reader.error('INSERT row width does not match its column list.');
        table.rows.push(positions.map(position => values[position]));
      } while (reader.take(','));
      reader.finish(); continue;
    }
    if (reader.take('ALTER')) {
      reader.expect('TABLE'); const table = tables.get(reader.id().toLowerCase());
      if (!table) reader.error('ALTER references an undeclared table.');
      for (const definition of clauses(reader.tokens.slice(reader.index), reader.statement)) {
        const item = new Reader(definition, reader.statement);
        if (item.take('ADD')) { indexDefinition(item, table, tables); continue; }
        if (item.take('MODIFY')) {
          item.take('COLUMN'); const column = columnDefinition(item);
          if (!table.columnNames.has(column.name.toLowerCase())) item.error('MODIFY references an undeclared column.');
          if (column.autoIncrement) table.autoColumns.add(column.name.toLowerCase());
          continue;
        }
        item.expect('AUTO_INCREMENT'); item.expect('='); setAutoIncrement(item, table, item.unsigned()); item.finish();
      }
      continue;
    }
    reader.error('operation is not supported; SQL is never executed.');
  }
  if (!tables.size) fail('contains no approved tables.');
  const outputTables = [...tables.values()].map(table => ({ name:table.name, columns:table.insertColumns ?? table.columns, rows:table.rows }));
  const tableAutoIncrement = Object.fromEntries([...tables.values()].filter(table => table.nextId !== null).map(table => [table.name, table.nextId]));
  const rowCount = outputTables.reduce((sum, table) => sum + table.rows.length, 0);
  return { formatVersion:1, sourceSha256:hash(bytes), tables:outputTables, tableAutoIncrement, tableCount:outputTables.length, rowCount };
}

function prepareInitialData({ source, schemaManifest }) {
  const result = parseInitialData(fs.readFileSync(source), { schemaManifest: typeof schemaManifest === 'string' ? JSON.parse(fs.readFileSync(schemaManifest, 'utf8')) : schemaManifest });
  const contents = Buffer.from(JSON.stringify(result) + '\n');
  return { contents, metadata: { sha256:hash(contents), sourceSha256:result.sourceSha256, tableCount:result.tableCount, rowCount:result.rowCount } };
}

module.exports = { parseInitialData, prepareInitialData };
