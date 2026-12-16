<?php
declare(strict_types=1);

final class InboxPdfThumbnail
{
    public static function render(string $pdf,array $env): ?string
    {
        $configured=trim((string)($env['ZYNKO_PDFTOPPM']??''));
        if(!preg_match('~^(?:[A-Za-z]:[/\\\\]|/)~',$configured)||!function_exists('proc_open'))return null;
        $program=realpath($configured);
        if(!$program||!is_file($program)||!is_executable($program))return null;
        $temporary=dirname(__DIR__,2).'/storage/tmp/inbox-uploads/thumb-'.bin2hex(random_bytes(16));
        $image=$temporary.'.png';
        $null=PHP_OS_FAMILY==='Windows'?'NUL':'/dev/null';
        $process=proc_open([$program,'-f','1','-l','1','-singlefile','-png','-scale-to','240',$pdf,$temporary],
            [0=>['file',$null,'r'],1=>['file',$null,'w'],2=>['file',$null,'w']],$pipes,null,null,['bypass_shell'=>true]);
        if(!is_resource($process))return null;
        try{
            $deadline=microtime(true)+3;
            do{
                $status=proc_get_status($process);
                if(!$status['running'])break;
                usleep(20000);
            }while(microtime(true)<$deadline);
            if($status['running']){proc_terminate($process,9);return null;}
            if($status['exitcode']!==0||!is_file($image)||filesize($image)>256*1024)return null;
            $data=file_get_contents($image);
            return is_string($data)&&str_starts_with($data,"\x89PNG\r\n\x1a\n")?$data:null;
        }finally{
            proc_close($process);
            if(is_file($image))unlink($image);
        }
    }
}
