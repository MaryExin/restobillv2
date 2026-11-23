#!/usr/bin/env node
// Portable API files for an existing XAMPP installation. Never deploys or provisions.
const fs = require('node:fs');
const path = require('node:path');
const crypto = require('node:crypto');
const JSZip = require('jszip');
const { pipeline } = require('node:stream/promises');

const ROOT = path.resolve(__dirname, '../..');
const hash = file => crypto.createHash('sha256').update(fs.readFileSync(file)).digest('hex');
const deniedNames = /^(?:\.env|config\.php|debug.*|.*\.log|\.DS_Store|\.lightem-.*)$/i;

function walk(root, callback, relative = '') {
  for (const item of fs.readdirSync(path.join(root, relative), { withFileTypes: true }).sort((a,b) => a.name.localeCompare(b.name))) {
    const name = path.join(relative, item.name);
    if (item.isSymbolicLink()) throw new Error(`Unexpected symlink: ${name}`);
    if (item.isDirectory()) walk(root, callback, name);
    else if (item.isFile()) callback(path.join(root, name), name);
  }
}

function copyFile(source, target) {
  if (!fs.statSync(source).isFile()) throw new Error('Expected a regular source file.');
  fs.mkdirSync(path.dirname(target), { recursive: true, mode: 0o755 });
  fs.copyFileSync(source, target);
  fs.chmodSync(target, 0o644);
}

function assertNoCredentialLiterals(contents, label) {
  // Report locations only: never reproduce a suspected credential in build logs.
  const assignment = /\$[A-Za-z_]\w*(?:->[A-Za-z_]\w*)?\s*=\s*(["'])([^\r\n]*?)\1\s*;/g;
  for (const match of contents.matchAll(assignment)) {
    const variable = match[0].slice(0, match[0].indexOf('='));
    if (/(?:password|passwd|secret|token|api.?key)/i.test(variable) && match[2] && !match[2].includes('$')) {
      throw new Error(`Embedded credential assignment in ${label}; value omitted.`);
    }
  }
  const comments = contents.replace(/\/\*[\s\S]*?\*\/|\/\/[^\n]*/g, ' ');
  if (/->sendEmail(?:toBoard)?\s*\(\s*["'][^"']*["']\s*,\s*["'][^"']*["']\s*,\s*["'][^"']+["']/.test(comments)) {
    throw new Error(`Embedded mail credential argument in ${label}; value omitted.`);
  }
  if (/\bnew\s+(?:PDO|Database|mysqli)\s*\(\s*(["'])([^"'$]*)\1\s*,\s*(["'])([^"'$]*)\3\s*,\s*(["'])([^"'$]+)\5/.test(comments)) {
    throw new Error(`Embedded database connection credentials in ${label}; value omitted.`);
  }
}

function preparePayload({ root = ROOT, vendor, destination, buildId }) {
  if (!/^\d{14}$/.test(buildId)) throw new Error('Use a fourteen-digit build ID.');
  if (fs.existsSync(destination)) throw new Error('Payload destination already exists; choose a new output directory.');
  const installed = JSON.parse(fs.readFileSync(path.join(vendor, 'composer/installed.json'), 'utf8'));
  const packages = Array.isArray(installed) ? installed : installed.packages;
  for (const name of ['vlucas/phpdotenv', 'phpmailer/phpmailer', 'phpoffice/phpspreadsheet']) {
    if (!packages.some(item => item.name === name)) throw new Error(`Missing required Composer dependency: ${name}`);
  }
  const lock = JSON.parse(fs.readFileSync(path.join(root, 'backend/composer.lock'), 'utf8'));
  const locked = new Map(lock.packages.map(item => [item.name, item.version]));
  if (packages.length !== locked.size || packages.some(item => locked.get(item.name) !== item.version)) {
    throw new Error('Vendor packages do not match backend/composer.lock.');
  }
  const sourceProof = [];
  const copySource = (source, relative) => {
    copyFile(source, path.join(destination, relative));
    sourceProof.push({ source: path.relative(root, source).split(path.sep).join('/'), file: relative, sha256: hash(source) });
  };
  for (const folder of ['api', 'src']) {
    walk(path.join(root, 'backend', folder), (source, relative) => {
      if (deniedNames.test(path.basename(relative))) return;
      const allowed = relative.endsWith('.php') || path.basename(relative) === '.htaccess' ||
        (folder === 'src' && relative.startsWith(`pos-schema${path.sep}`) && relative.endsWith('.json'));
      if (!allowed) return;
      if (relative.endsWith('.php')) assertNoCredentialLiterals(fs.readFileSync(source, 'utf8'), `${folder}/${relative}`);
      copySource(source, `htdocs/${folder}/${relative.split(path.sep).join('/')}`);
    });
  }
  for (const file of ['api/pos_business_setup.php', 'api/qr-ordering.php', 'api/pos_auto_schema.php',
    'src/PosSmtpConfig.php', 'src/pos-schema/primary.json', 'src/pos-schema/report.json']) {
    if (!fs.existsSync(path.join(destination, 'htdocs', file))) throw new Error(`Required API payload file missing: ${file}`);
  }
  for (const part of ['autoload.php', 'composer', ...packages.map(item => item.name)]) {
    if (part.includes('..') || path.isAbsolute(part)) throw new Error('Invalid Composer package path.');
    const source = path.join(vendor, part), target = path.join(destination, 'htdocs/vendor', part);
    if (fs.lstatSync(source).isSymbolicLink()) throw new Error('Unexpected vendor link.');
    if (fs.statSync(source).isDirectory()) walk(source, (file, relative) => copyFile(file, path.join(target, relative)));
    else copyFile(source, target);
  }
  for (const name of ['composer.json', 'composer.lock']) copySource(path.join(root, 'backend', name), `htdocs/${name}`);
  copySource(path.join(root, 'backend/.htaccess'), 'htdocs/.htaccess');
  fs.appendFileSync(path.join(destination, 'htdocs/.htaccess'), '\n# Backend bundle: private configuration and dependency metadata.\n<FilesMatch "^(?:config\\.php(?:\\..*)?|composer\\.(?:json|lock)|\\.lightem-.*)$">\n  Require all denied\n</FilesMatch>\n');
  for (const folder of ['src', 'vendor']) fs.writeFileSync(path.join(destination, 'htdocs', folder, '.htaccess'), 'Require all denied\n');
  for (const folder of ['uploads', 'item_pictures', 'profile_pictures', 'pos_second_screen', 'api/images']) {
    fs.mkdirSync(path.join(destination, 'htdocs', folder), { recursive: true });
    fs.writeFileSync(path.join(destination, 'htdocs', folder, '.htaccess'), 'Options -Indexes\n<FilesMatch "\\.(?:php[0-9]?|phtml|phar|cgi|pl)$">\n  Require all denied\n</FilesMatch>\n');
  }
  for (const name of ['.env.example', 'config.example.php']) {
    copySource(path.join(root, 'installer/backend-bundle/templates', name), `configuration-templates/${name}`);
  }
  for (const name of ['primary', 'report']) {
    copySource(path.join(root, `database/2026-11-16_auto_create_${name}.sql`), `manual-sql/create-missing-${name}-tables.sql`);
  }
  copySource(path.join(root, 'installer/backend-bundle/READ ME FIRST.txt'), 'READ ME FIRST.txt');
  if (fs.existsSync(path.join(destination, 'htdocs/.env')) || fs.existsSync(path.join(destination, 'htdocs/api/config.php'))) {
    throw new Error('Private configuration must not be in the payload.');
  }
  const files = [];
  walk(destination, (file, relative) => files.push({ file: relative.split(path.sep).join('/'), size: fs.statSync(file).size, sha256: hash(file) }));
  // Ensure a concurrent source edit cannot silently produce a mixed release.
  for (const item of sourceProof) if (hash(path.join(root, item.source)) !== item.sha256) throw new Error(`Source changed during packaging: ${item.source}`);
  const manifest = { edition: 'backend-only-xampp', buildId, php: '8.2+', apiPath: '/api',
    credentialsIncluded: false, databaseRowsIncluded: false, automaticDeployment: false,
    primaryDatabaseName: 'user-configured', reportDatabaseName: 'reports_database',
    packages: packages.map(item => ({ name: item.name, version: item.version })), sourceProof, files };
  fs.writeFileSync(path.join(destination, 'backend-manifest.json'), JSON.stringify(manifest, null, 2) + '\n');
  return manifest;
}

async function build(options) {
  const output = path.resolve(options.output);
  fs.mkdirSync(output, { recursive: true });
  const payload = path.join(output, 'Restobill Backend XAMPP');
  const manifest = preparePayload({ ...options, destination: payload });
  const zip = new JSZip();
  walk(payload, (file, relative) => zip.file(`Restobill Backend XAMPP/${relative.split(path.sep).join('/')}`, fs.createReadStream(file), { unixPermissions: 0o100644 }));
  const archive = path.join(output, `Restobill-Backend-XAMPP-${options.buildId}.zip`);
  if (fs.existsSync(archive)) throw new Error('Backend archive already exists.');
  await pipeline(zip.generateNodeStream({ streamFiles: true, compression: 'DEFLATE', compressionOptions: { level: 6 }, platform: 'UNIX' }), fs.createWriteStream(archive, { flags: 'wx' }));
  const release = { buildId: options.buildId, file: path.basename(archive), size: fs.statSync(archive).size,
    sha256: hash(archive), payloadFiles: manifest.files.length + 1, edition: manifest.edition };
  fs.writeFileSync(path.join(output, 'backend-release.json'), JSON.stringify(release, null, 2) + '\n');
  console.log(JSON.stringify(release, null, 2));
  return release;
}

if (require.main === module) {
  const options = { root: ROOT, vendor: path.join(ROOT, 'installer/cache/backend-bundle-dependencies/vendor') };
  const args = process.argv.slice(2);
  for (let index = 0; index < args.length; index += 2) {
    if (!['--output','--vendor','--build-id'].includes(args[index]) || !args[index + 1]) throw new Error('Use --output DIRECTORY --build-id YYYYMMDDHHMMSS [--vendor DIRECTORY].');
    options[args[index] === '--build-id' ? 'buildId' : args[index].slice(2)] = args[index + 1];
  }
  if (!options.output || !options.buildId) throw new Error('--output and --build-id are required.');
  build(options).catch(error => { console.error(error.message); process.exitCode = 1; });
}
module.exports = { preparePayload, assertNoCredentialLiterals, build };
