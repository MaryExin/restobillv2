const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const { preparePayload, assertNoCredentialLiterals } = require('../scripts/backend-bundle.cjs');

function fixture(t) {
  const temp = fs.mkdtempSync(path.join(os.tmpdir(), 'restobill-bundle-unit-'));
  t.after(() => fs.rmSync(temp, { recursive: true, force: true }));
  const root = path.join(temp, 'source'), vendor = path.join(temp, 'vendor'), destination = path.join(temp, 'payload');
  const write = (file, value) => { fs.mkdirSync(path.dirname(file), { recursive: true }); fs.writeFileSync(file, value); };
  for (const name of ['api/pos_business_setup.php','api/qr-ordering.php','api/pos_auto_schema.php','src/PosSmtpConfig.php']) write(path.join(root, 'backend', name), '<?php // synthetic fixture\n');
  for (const name of ['primary','report']) {
    write(path.join(root, 'backend/src/pos-schema', `${name}.json`), '{}');
    write(path.join(root, 'database', `2026-11-16_auto_create_${name}.sql`), '-- synthetic schema only\n');
  }
  write(path.join(root, 'backend/.htaccess'), 'Options -Indexes\n');
  write(path.join(root, 'backend/src/.htaccess'), 'Original rules\n');
  write(path.join(root, 'backend/.env'), 'PRIVATE_FIXTURE_ENV');
  write(path.join(root, 'backend/api/config.php'), 'PRIVATE_FIXTURE_CONFIG');
  write(path.join(root, 'backend/api/debug_inputs.txt'), 'PRIVATE_FIXTURE_DEBUG');
  write(path.join(root, 'backend/api/images/store.jpg'), 'PRIVATE_FIXTURE_IMAGE');
  write(path.join(root, 'backend/tests/private.php'), 'PRIVATE_FIXTURE_TEST');
  for (const name of ['.env.example','config.example.php']) write(path.join(root, 'installer/backend-bundle/templates', name), 'ENTER_YOUR_SETTINGS');
  write(path.join(root, 'installer/backend-bundle/READ ME FIRST.txt'), 'Fixture guide');
  const packages = ['vlucas/phpdotenv','phpmailer/phpmailer','phpoffice/phpspreadsheet'].map(name => ({ name, version: 'fixture-1' }));
  write(path.join(root, 'backend/composer.json'), '{}');
  write(path.join(root, 'backend/composer.lock'), JSON.stringify({ packages }));
  write(path.join(vendor, 'composer/installed.json'), JSON.stringify({ packages }));
  write(path.join(vendor, 'autoload.php'), '<?php // fixture');
  for (const item of packages) write(path.join(vendor, item.name, 'LICENSE'), 'fixture license');
  write(path.join(vendor, 'stray-store.txt'), 'PRIVATE_FIXTURE_VENDOR_STRAY');
  return { root, vendor, destination, buildId: '20261116000000', write };
}

test('backend payload preserves layout, includes catalogs and excludes private configuration/store files', t => {
  const f = fixture(t), manifest = preparePayload(f);
  for (const file of ['htdocs/.env','htdocs/api/config.php','htdocs/api/debug_inputs.txt','htdocs/api/images/store.jpg','htdocs/tests/private.php','htdocs/vendor/stray-store.txt']) {
    assert.equal(fs.existsSync(path.join(f.destination, file)), false, file);
  }
  assert.equal(fs.readFileSync(path.join(f.root, 'backend/api/config.php'), 'utf8'), 'PRIVATE_FIXTURE_CONFIG');
  assert.equal(fs.readFileSync(path.join(f.destination, 'htdocs/src/.htaccess'), 'utf8'), 'Require all denied\n');
  assert.match(fs.readFileSync(path.join(f.destination, 'htdocs/api/images/.htaccess'), 'utf8'), /Require all denied/);
  assert.ok(manifest.files.some(item => item.file === 'htdocs/src/pos-schema/primary.json'));
  assert.ok(manifest.files.some(item => item.file === 'manual-sql/create-missing-report-tables.sql'));
  assert.equal(manifest.credentialsIncluded, false);
  assert.equal(manifest.automaticDeployment, false);
  assert.equal(manifest.packages.length, 3);
});

test('backend bundle rejects vendor versions not pinned in its lockfile', t => {
  const f = fixture(t);
  const installed = JSON.parse(fs.readFileSync(path.join(f.vendor, 'composer/installed.json')));
  installed.packages[0].version = 'different';
  f.write(path.join(f.vendor, 'composer/installed.json'), JSON.stringify(installed));
  assert.throws(() => preparePayload(f), /do not match/);
});

test('backend bundle rejects secret literals without disclosing the value', () => {
  const secret = 'synthetic-secret-not-a-real-credential';
  for (const text of [`<?php $apiKey = '${secret}';`, `<?php $mail->Password = '${secret}';`, `<?php $sender->sendEmail('smtp.example.invalid', 'fixture', '${secret}', 'fixture@example.invalid');`, `<?php $pdo = new PDO('mysql:host=example.invalid;dbname=fixture', 'fixture', '${secret}');`]) {
    assert.throws(() => assertNoCredentialLiterals(text, 'fixture.php'), error => error.message.includes('fixture.php') && !error.message.includes(secret));
  }
  assert.doesNotThrow(() => assertNoCredentialLiterals('<?php $password = ""; $apiKey = getenv("REMOTE_ORDERS_API_KEY");', 'fixture.php'));
});
