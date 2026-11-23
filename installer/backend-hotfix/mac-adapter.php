<?php
declare(strict_types=1);

function hotfixMacServices(string $state): array {
    if (posix_geteuid() !== 0) throw new RuntimeException('Run this patch with administrator privileges.');
    $plist='/Library/LaunchDaemons/com.lightem.standalone.http.plist';
    $label='system/com.lightem.standalone.http';
    $validate = static function () use ($state,$plist,$label): array {
        foreach ([$state,$state.'/installation.json',$plist] as $path) {
            hotfixSafePath($path);
            if (!file_exists($path) || fileowner($path)!==0 || (fileperms($path)&0022)!==0) throw new RuntimeException('The standalone service configuration is not privately owned.');
        }
        $installed=hotfixJson($state.'/installation.json');
        $runtime=$installed['runtimeRoot']??'';
        if (($installed['runtimeKind']??'')!=='standalone' || !is_string($runtime) || !preg_match('~\A/Library/Lightem/runtime/[0-9]{14}\z~D',$runtime)) throw new RuntimeException('The installed runtime path is not recognized.');
        hotfixSafePath($runtime); hotfixSafePath($runtime.'/bin/httpd');
        $metadata=json_decode(hotfixProcess(['/usr/bin/plutil','-convert','json','-o','-',$plist]),true,512,JSON_THROW_ON_ERROR);
        if (($metadata['Label']??'')!=='com.lightem.standalone.http' || ($metadata['UserName']??'')!=='root' || isset($metadata['Program']) ||
            ($metadata['ProgramArguments']??null)!==[$runtime.'/bin/httpd','-f',$state.'/config/httpd.conf','-DFOREGROUND']) throw new RuntimeException('The HTTP service belongs to a different installation.');
        $pipes=[]; $process=proc_open(['/bin/launchctl','print',$label],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
        if (!is_resource($process)) throw new RuntimeException('Cannot inspect the standalone HTTP service.');
        fclose($pipes[0]);$text=stream_get_contents($pipes[1]);stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);$exit=proc_close($process);
        if ($exit!==0 && $exit!==113) throw new RuntimeException('Cannot inspect the standalone HTTP service.');
        $loaded=$exit===0;
        if ($loaded && (!preg_match('/^\s*program = (.+)$/m',$text,$match) || trim($match[1])!==$runtime.'/bin/httpd')) throw new RuntimeException('The loaded HTTP executable does not match this installation.');
        $running=$loaded && preg_match('/^\s*state = running\s*$/m',$text)===1;
        // A registered but restarting service is unsafe to patch in place.
        if ($loaded && !$running) throw new RuntimeException('The HTTP service is changing state. Close POS and retry after it settles.');
        return ['running'=>$running,'runtime'=>$runtime];
    };
    return [
        'inspect'=>$validate,
        'stop'=>static function () use($validate,$label):void {
            $state=$validate(); if (!$state['running']) return;
            hotfixProcess(['/bin/launchctl','bootout',$label]);
            for($attempt=0;$attempt<100;$attempt++){
                $processes=hotfixProcess(['/bin/ps','-axo','command=']);
                if(!$validate()['running']&&!preg_match('~^'.preg_quote($state['runtime'].'/bin/httpd','~').'(?:\s|$)~m',$processes))return;
                usleep(100000);
            }
            throw new RuntimeException('The standalone HTTP service did not stop.');
        },
        'start'=>static function () use($validate,$plist):void {
            if ($validate()['running']) return;
            hotfixProcess(['/bin/launchctl','bootstrap','system',$plist]);
            for($attempt=0;$attempt<100;$attempt++){
                try {if($validate()['running'])return;} catch(RuntimeException $error){if($attempt===99)throw $error;}
                usleep(100000);
            }
            throw new RuntimeException('The standalone HTTP service did not start.');
        },
        'metadata'=>static function(string $file):array {
            hotfixSafePath($file);$stat=stat($file);
            if($stat===false||$stat['uid']!==0||($stat['mode']&0022)!==0)throw new RuntimeException('Backend file ownership needs review before patching.');
            return ['uid'=>$stat['uid'],'gid'=>$stat['gid'],'mode'=>$stat['mode']&0777];
        },
        'setMetadata'=>static function(string $file,array $metadata):void {
            hotfixSafePath($file);
            if(!chown($file,$metadata['uid'])||!chgrp($file,$metadata['gid'])||!chmod($file,$metadata['mode']))throw new RuntimeException('Cannot preserve the backend file permissions.');
        },
    ];
}
