const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {spawnSync} = require('node:child_process');
const endpoint = path.resolve(__dirname, '../api/import_db.php');
const candidates = [process.env.POS_TEST_PHP, path.resolve(__dirname, '../../installer/cache/standalone-runtime/darwin/bin/php'), '/Applications/XAMPP/xamppfiles/bin/php', 'php'].filter(Boolean);
const php = candidates.find(file => spawnSync(file, ['-n','-r','exit(PHP_VERSION_ID >= 80200 ? 0 : 1);']).status === 0);
assert.ok(php, 'PHP8.2+ is required for this no-database endpoint test');

test('legacy importer returns410 for every former operation without touching database configuration', () => {
  for (const method of ['GET','POST','PUT','PATCH','DELETE','HEAD']) {
    const source = '$_SERVER["REQUEST_METHOD"]=$argv[1]; register_shutdown_function(function(){fwrite(STDERR,(string)http_response_code());}); require $argv[2];';
    const result=spawnSync(php,['-n','-r',source,method,endpoint],{encoding:'utf8',env:{PATH:process.env.PATH,DB_HOST:'must-not-connect.invalid',DB_NAME:'must-not-open'}});
    assert.equal(result.status,0,result.stderr);
    assert.equal(result.stderr,'410');
    const body=JSON.parse(result.stdout);
    assert.equal(body.success,false);
    assert.equal(body.code,'LEGACY_IMPORT_DISABLED');
  }
});

test('preflight has an empty204 response', () => {
  const result=spawnSync(php,['-n','-r','$_SERVER["REQUEST_METHOD"]="OPTIONS"; register_shutdown_function(function(){fwrite(STDERR,(string)http_response_code());}); require $argv[1];',endpoint],{encoding:'utf8'});
  assert.equal(result.status,0,result.stderr);
  assert.equal(result.stderr,'204');
  assert.equal(result.stdout,'');
});

test('disabled endpoint cannot load configuration or execute connection/file/SQL functions', () => {
  const source=fs.readFileSync(endpoint,'utf8');
  const probe='foreach(token_get_all(file_get_contents($argv[1])) as $token){if(is_array($token)&&in_array($token[0],[T_REQUIRE,T_REQUIRE_ONCE,T_INCLUDE,T_INCLUDE_ONCE,T_NEW],true)){exit(1);}}';
  assert.equal(spawnSync(php,['-n','-r',probe,endpoint]).status,0);
  const calls=[...source.matchAll(/\b([A-Za-z_][A-Za-z0-9_]*)\s*\(/g)].map(match=>match[1]);
  assert.ok(calls.every(name=>['declare','header','if','http_response_code','json_encode'].includes(name)),calls.join(', '));
  assert.doesNotMatch(source,/DROP\s+DATABASE|CREATE\s+DATABASE|mysqli|PDO|file_get_contents|move_uploaded_file/i);
});
