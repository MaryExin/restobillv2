<?php
declare(strict_types=1);
require dirname(__DIR__) . '/backend-hotfix/hotfix.php';

$checks=0; $roots=[];
function hfCheck(bool $ok,string $label):void {global $checks;if(!$ok)throw new RuntimeException($label);$checks++;}
function hfRemove(string $root):void {if(is_link($root)||is_file($root)){unlink($root);return;}foreach(scandir($root)?:[] as $name)if($name!=='.'&&$name!=='..')hfRemove($root.'/'.$name);rmdir($root);}
function hfWrite(string $path,string $value):void {if(!is_dir(dirname($path)))mkdir(dirname($path),0700,true);file_put_contents($path,$value);chmod($path,0640);}
function hfFixture():array {
    global $roots;
    $base=realpath(sys_get_temp_dir()).'/restobill-hotfix-fixture-'.bin2hex(random_bytes(6));$roots[]=$base;
    $root=$base.'/backend';$patch=$base.'/patch';$backups=$base.'/backups';mkdir($backups,0700,true);
    hfWrite($root.'/.env','SYNTHETIC_CONFIG_ONLY=unchanged');
    hfWrite($root.'/api/config.php','<?php return ["fixture"=>"unchanged"];');
    hfWrite($root.'/.lightem-managed-install.json',json_encode(['installerId'=>'com.lenard.restobill.setup','runtimeKind'=>'standalone','buildId'=>'20261119012856']));
    hfWrite($root.'/src/Database.php','<?php // fixture dependency');
    hfWrite($root.'/src/PosBillAudit.php','<?php // unchanged fixture dependency');
    hfWrite($base.'/data/sentinel','synthetic database sentinel');
    $manifest=['formatVersion'=>1,'patchId'=>'qr-fixture','buildIds'=>['20261119012856'],'files'=>[],
        'dependencies'=>[['path'=>'src/PosBillAudit.php','sha256'=>hash_file('sha256',$root.'/src/PosBillAudit.php')]]];
    foreach(['api/save_order.php','src/QrOrderGateway.php','src/PosOrderAudit.php'] as $index=>$file){
        if($index<2)hfWrite($root.'/'.$file,'<?php // old fixture '.$index);
        hfWrite($patch.'/payload/'.$file,'<?php // new fixture '.$index);
        $manifest['files'][]=['path'=>$file,'beforeSha256'=>$index<2?hash_file('sha256',$root.'/'.$file):null,'sha256'=>hash_file('sha256',$patch.'/payload/'.$file)];
    }
    hfWrite($patch.'/hotfix-manifest.json',json_encode($manifest));
    $state=(object)['running'=>true,'stops'=>0,'starts'=>0,'checkpointFail'=>false,'startFailOnce'=>false,'metadataFail'=>false,'rollbackFail'=>false];
    $services=[
        'inspect'=>static fn():array=>['running'=>$state->running],
        'stop'=>static function()use($state):void{$state->stops++;$state->running=false;},
        'start'=>static function()use($state):void{$state->starts++;if($state->startFailOnce){$state->startFailOnce=false;throw new RuntimeException('Synthetic restart failure.');}$state->running=true;},
        'lint'=>static fn(string $file)=>hotfixProcess([PHP_BINARY,'-n','-l',$file]),
        'metadata'=>static fn(string $file):array=>['mode'=>fileperms($file)&0777],
        'setMetadata'=>static function(string $file,array $metadata)use($state):void{if($state->metadataFail)throw new RuntimeException('Synthetic metadata failure.');chmod($file,$metadata['mode']);},
        'checkpoint'=>static function()use($state):void{if($state->checkpointFail){if($state->rollbackFail)$state->metadataFail=true;throw new RuntimeException('Synthetic replacement failure.');}},
    ];
    return compact('base','root','patch','backups','manifest','state','services');
}
function hfRun(array $fixture,bool $apply):array {return hotfixApply($fixture['root'],$fixture['patch'],$fixture['backups'],$fixture['services'],$apply);}
function hfFails(callable $fn,string $label):string {try{$fn();}catch(Throwable $error){hfCheck(true,$label);return $error->getMessage();}throw new RuntimeException($label);}
try{
    $f=hfFixture();$before=hotfixPreserved($f['root']);$result=hfRun($f,false);
    hfCheck($result['dryRun']&&$result['changedFiles']===3,'Dry run reports exact changes.');
    hfCheck(scandir($f['backups'])===['.','..']&&$f['state']->stops===0,'Dry run does not back up, write, or stop HTTP.');
    hfCheck(hotfixPreserved($f['root'])===$before,'Dry run preserves private configuration.');

    $result=hfRun($f,true);hfCheck($result['success']&&is_dir($result['backup']),'Apply creates a verified private backup.');
    foreach($f['manifest']['files'] as $entry)hfCheck(hotfixHash($f['root'].'/'.$entry['path'])===$entry['sha256'],'Installed file matches patch.');
    foreach(array_slice($f['manifest']['files'],0,2) as $entry)hfCheck(hotfixHash($result['backup'].'/files/'.$entry['path'])===$entry['beforeSha256'],'Backup preserves original bytes.');
    hfCheck((fileperms($result['backup'])&0777)===0700,'Backup folder is private.');
    hfCheck((fileperms($f['root'].'/api/save_order.php')&0777)===0640,'Original permissions are retained.');
    hfCheck($f['state']->stops===1&&$f['state']->starts===1&&$f['state']->running,'Only HTTP state is restored.');
    hfCheck(hotfixPreserved($f['root'])===$before&&file_get_contents($f['base'].'/data/sentinel')==='synthetic database sentinel','Configuration, marker and database sentinel stay unchanged.');
    hfCheck(hotfixJson($result['backup'].'/receipt.json')['phase']==='committed','Committed receipt saved.');
    hfCheck(hfRun($f,true)['alreadyApplied']&&$f['state']->stops===1,'Repeat invocation makes no changes.');

    $f=hfFixture();$f['state']->running=false;hfRun($f,true);hfCheck($f['state']->stops===0&&$f['state']->starts===0&&!$f['state']->running,'Previously stopped HTTP stays stopped.');

    $f=hfFixture();hfWrite($f['root'].'/api/save_order.php','<?php // local customization');
    hfFails(fn()=>hfRun($f,true),'Unknown original checksum is rejected.');
    hfCheck(scandir($f['backups'])===['.','..']&&$f['state']->stops===0,'Rejected custom file has no deployment side effects.');
    $f=hfFixture();hfWrite($f['root'].'/src/PosBillAudit.php','<?php // customized dependency');
    hfFails(fn()=>hfRun($f,true),'Unknown dependency checksum is rejected.');

    foreach(['api/config.php','../api/save_order.php','data/table.php'] as $bad){
        $f=hfFixture();$manifest=$f['manifest'];$manifest['files'][0]['path']=$bad;hfWrite($f['patch'].'/hotfix-manifest.json',json_encode($manifest));
        hfFails(fn()=>hfRun($f,true),'Forbidden configuration/path target rejected.');
    }
    $f=hfFixture();unlink($f['root'].'/api/save_order.php');symlink($f['root'].'/api/config.php',$f['root'].'/api/save_order.php');
    hfFails(fn()=>hfRun($f,true),'Redirected target rejected.');

    $f=hfFixture();$before=hotfixPreserved($f['root']);$f['state']->checkpointFail=true;
    hfFails(fn()=>hfRun($f,true),'Late replacement failure triggers rollback.');
    foreach($f['manifest']['files'] as $entry)hfCheck(hotfixHash($f['root'].'/'.$entry['path'])===$entry['beforeSha256'],'Rollback restores originals and removes added files.');
    hfCheck($f['state']->running&&$f['state']->starts===1&&!file_exists($f['backups'].'/qr-hotfix-pending.json'),'Rollback restores running state and clears pending receipt.');
    hfCheck(hotfixPreserved($f['root'])===$before,'Rollback leaves private config unchanged.');

    $f=hfFixture();$f['state']->startFailOnce=true;
    hfFails(fn()=>hfRun($f,true),'Restart failure rolls back patch.');
    foreach($f['manifest']['files'] as $entry)hfCheck(hotfixHash($f['root'].'/'.$entry['path'])===$entry['beforeSha256'],'Failed restart restores every original.');
    hfCheck($f['state']->running&&$f['state']->starts===2,'Original HTTP restarts after rollback.');

    $f=hfFixture();$f['state']->checkpointFail=true;$f['state']->rollbackFail=true;
    $message=hfFails(fn()=>hfRun($f,true),'Failed rollback retains recovery state.');
    hfCheck(str_contains($message,'Recovery is required')&&!$f['state']->running,'Failed rollback leaves HTTP stopped.');
    hfCheck(is_file($f['backups'].'/qr-hotfix-pending.json'),'Failed rollback retains pending record.');
    hfFails(fn()=>hfRun($f,true),'Subsequent patch refuses unfinished recovery.');
    echo "PASS $checks file-only hotfix checks; disposable filesystem and mocked HTTP service only.\n";
}finally{foreach($roots as $root)if(is_dir($root))hfRemove($root);}
