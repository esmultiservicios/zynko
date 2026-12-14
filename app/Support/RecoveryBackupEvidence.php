<?php
declare(strict_types=1);

final class ZynkoRecoveryBackupEvidence
{
    public const FILES=['account.gpg','configuration.gpg','server.gpg'];
    public const RECEIPT='zynko-backup-receipt.json';

    public static function privatePath(string $path,string $root): bool
    {
        $real=realpath(file_exists($path)?$path:dirname($path));
        $project=realpath($root);
        if($real===false||$project===false||is_link($path))return false;
        $real=strtolower(str_replace(DIRECTORY_SEPARATOR,'/',$real));
        $project=strtolower(str_replace(DIRECTORY_SEPARATOR,'/',$project));
        return $real!==$project&&!str_starts_with($real,$project.'/')
            &&!preg_match('~(?:^|/)(?:public_html|wwwroot|htdocs)(?:/|$)~',$real);
    }

    public static function verify(string $directory,string $root): array
    {
        if(!is_dir($directory)||!self::privatePath($directory,$root))throw new RuntimeException('location');
        $manifest=$directory.'/backup.json';
        if(is_link($manifest))throw new RuntimeException('manifest');
        $raw=file_get_contents($manifest,false,null,0,4096);
        $data=json_decode(is_string($raw)?$raw:'',true,32,JSON_THROW_ON_ERROR);
        if(!is_int($data['created_at']??null)||$data['created_at']<=0||$data['created_at']>time()
            ||!is_array($data['sha256']??null)||array_diff_key($data['sha256'],array_flip(self::FILES))){
            throw new RuntimeException('manifest');
        }
        foreach(self::FILES as $name){
            $file=$directory.'/'.$name;
            $hash=$data['sha256'][$name]??'';
            if(!is_string($hash)||!preg_match('/^[a-f0-9]{64}$/D',$hash)||is_link($file)||!is_file($file)||filesize($file)<=0){
                throw new RuntimeException('artifact');
            }
            $actual=hash_file('sha256',$file);
            if($actual===false||!hash_equals($hash,$actual))throw new RuntimeException('integrity');
        }
        return ['created_at'=>$data['created_at'],'verified_at'=>time(),'manifest_sha256'=>hash('sha256',$raw)];
    }

    public static function status(string $receipt,string $root,int $maxAge): bool
    {
        if(basename($receipt)!==self::RECEIPT||!is_file($receipt)||!self::privatePath($receipt,$root)||$maxAge<1)return false;
        $raw=@file_get_contents($receipt,false,null,0,4096);
        $data=json_decode(is_string($raw)?$raw:'',true);
        $created=$data['created_at']??null;
        $verified=$data['verified_at']??null;
        return is_int($created)&&is_int($verified)&&$created>0&&$created<=$verified&&$verified<=time()
            &&time()-$created<=$maxAge&&is_string($data['manifest_sha256']??null)
            &&preg_match('/^[a-f0-9]{64}$/D',$data['manifest_sha256'])===1;
    }
}
