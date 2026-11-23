#!/usr/bin/env node
const fs=require('node:fs');
const path=require('node:path');
const crypto=require('node:crypto');
const {pipeline}=require('node:stream/promises');
const JSZip=require('jszip');
const ROOT=path.resolve(__dirname,'../..');
const sha=file=>crypto.createHash('sha256').update(fs.readFileSync(file)).digest('hex');
const allowed=relative=>/^(api|src)\/[A-Za-z0-9_]+\.php$/.test(relative)&&relative!=='api/config.php';

async function buildHotfix({root=ROOT,baseline,output,patchId,files,dependencies=[],proof}) {
  if(!/^[a-z0-9-]{1,80}$/.test(patchId)||!Array.isArray(files)||!files.length||files.length>8||[...files,...dependencies].some(file=>!allowed(file))||new Set([...files,...dependencies]).size!==files.length+dependencies.length)throw new Error('Invalid exact PHP hotfix file list.');
  const oldManifest=JSON.parse(fs.readFileSync(path.join(baseline,'../manifest.json'),'utf8'));
  if(oldManifest.runtimeKind!=='standalone'||!/^\d{14}$/.test(oldManifest.buildId))throw new Error('Baseline must be a staged standalone backend.');
  if(fs.existsSync(output))throw new Error('Choose a new hotfix output folder.');
  const manifest={formatVersion:1,patchId,buildIds:[oldManifest.buildId],files:[],dependencies:[]};
  for(const relative of files){
    const source=path.join(root,'backend',relative),old=path.join(baseline,relative);
    if(!fs.statSync(source).isFile()||fs.lstatSync(source).isSymbolicLink())throw new Error('The patch source is not a regular PHP file.');
    manifest.files.push({path:relative,beforeSha256:fs.existsSync(old)?sha(old):null,sha256:sha(source)});
  }
  for(const relative of dependencies){
    const old=path.join(baseline,relative),source=path.join(root,'backend',relative);
    if(!fs.existsSync(old)||sha(old)!==sha(source))throw new Error('An unchanged dependency differs from the baseline.');
    manifest.dependencies.push({path:relative,sha256:sha(old)});
  }
  let proofBytes;
  if(proof){
    proofBytes=fs.readFileSync(proof);const evidence=JSON.parse(proofBytes.toString('utf8'));
    if(evidence.regression!==true||evidence.sourceBuildId!==oldManifest.buildId||manifest.files.some(file=>evidence.overlaySha256?.[file.path]!==file.sha256))throw new Error('The regression proof does not match this hotfix.');
  }
  const folder=path.join(output,'QR Acceptance Fix');fs.mkdirSync(folder,{recursive:true});
  for(const name of fs.readdirSync(path.join(root,'installer/backend-hotfix'))){
    const source=path.join(root,'installer/backend-hotfix',name);
    if(!fs.statSync(source).isFile()||name==='.DS_Store')continue;
    fs.copyFileSync(source,path.join(folder,name));fs.chmodSync(path.join(folder,name),name.endsWith('.command')?0o755:0o644);
  }
  for(const file of manifest.files){const target=path.join(folder,'payload',file.path);fs.mkdirSync(path.dirname(target),{recursive:true});fs.copyFileSync(path.join(root,'backend',file.path),target);if(sha(target)!==file.sha256)throw new Error('Source changed during hotfix packaging.');}
  if(proofBytes){fs.mkdirSync(path.join(folder,'Verification'));fs.writeFileSync(path.join(folder,'Verification/qr-http-regression.json'),proofBytes);}
  fs.writeFileSync(path.join(folder,'hotfix-manifest.json'),JSON.stringify(manifest,null,2)+'\n');
  const inventory=[];function walk(dir,relative=''){for(const entry of fs.readdirSync(dir,{withFileTypes:true}).sort((a,b)=>a.name.localeCompare(b.name))){if(entry.isSymbolicLink())throw new Error('Unexpected hotfix link.');const name=path.join(relative,entry.name);if(entry.isDirectory())walk(path.join(dir,entry.name),name);else inventory.push({file:name.split(path.sep).join('/'),sha256:sha(path.join(folder,name)),size:fs.statSync(path.join(folder,name)).size});}}walk(folder);
  fs.writeFileSync(path.join(folder,'SHA256SUMS.txt'),inventory.map(item=>`${item.sha256}  ${item.file}`).join('\n')+'\n');
  const zip=new JSZip();for(const item of [...inventory,{file:'SHA256SUMS.txt'}])zip.file(`QR Acceptance Fix/${item.file}`,fs.createReadStream(path.join(folder,item.file)),{unixPermissions:item.file.endsWith('.command')?0o100755:0o100644});
  const archive=path.join(output,`Restobill-${patchId}-Windows-and-Mac.zip`);
  await pipeline(zip.generateNodeStream({streamFiles:true,compression:'DEFLATE',platform:'UNIX'}),fs.createWriteStream(archive,{flags:'wx'}));
  const receipt={patchId,buildIds:manifest.buildIds,file:path.basename(archive),sha256:sha(archive),size:fs.statSync(archive).size,payloadFiles:manifest.files.map(item=>item.path),dependencies:manifest.dependencies,files:inventory};
  fs.writeFileSync(path.join(output,'hotfix-release.json'),JSON.stringify(receipt,null,2)+'\n');return receipt;
}
if(require.main===module){const options={files:[],dependencies:[]};const args=process.argv.slice(2);for(let i=0;i<args.length;i+=2){if(!args[i+1])throw new Error('Missing hotfix build option.');if(args[i]==='--file')options.files.push(args[i+1]);else if(args[i]==='--dependency')options.dependencies.push(args[i+1]);else if(args[i]==='--patch-id')options.patchId=args[i+1];else if(['--baseline','--output','--proof'].includes(args[i]))options[args[i].slice(2)]=path.resolve(args[i+1]);else throw new Error('Unknown hotfix build option.');}if(!options.baseline||!options.output||!options.patchId)throw new Error('Use --baseline, --output, --patch-id and one or more --file options.');buildHotfix(options).then(result=>console.log(JSON.stringify(result,null,2))).catch(error=>{console.error(error.message);process.exitCode=1;});}
module.exports={buildHotfix};
