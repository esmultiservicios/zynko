<?php
declare(strict_types=1);

final class MediaExtraction
{
    private string $dir;
    private string $format;
    private string $binary;
    public function __construct(array $env,$stream,string $mime)
    {
        $this->binary=$env['ZYNKO_FFMPEG']??'';
        $this->format=match($mime){
            'audio/mp4','video/mp4','video/quicktime','video/3gpp'=>'mov',
            'audio/ogg','audio/opus','video/ogg'=>'ogg','audio/webm','video/webm'=>'matroska',
            'audio/mpeg'=>'mp3','audio/aac'=>'aac','audio/flac'=>'flac','audio/wav'=>'wav',
            default=>throw new DomainException('format')
        };
        $this->dir=sys_get_temp_dir().DIRECTORY_SEPARATOR.'zynko-av-'.bin2hex(random_bytes(16));
        if(!mkdir($this->dir,0700))throw new RuntimeException();
        $out=fopen($this->dir.'/source','xb');
        try{if(!stream_copy_to_stream($stream,$out))throw new RuntimeException();}
        finally{fclose($out);fclose($stream);}
    }
    private function convert(array $args):void
    {
        $null=PHP_OS_FAMILY==='Windows'?'NUL':'/dev/null';
        $p=proc_open([$this->binary,'-nostdin','-v','error','-max_alloc','67108864','-threads','1',
            '-protocol_whitelist','file','-f',$this->format,'-i','source','-map_metadata','-1','-threads','1',...$args],
            [['file',$null,'r'],['file',$null,'w'],['file',$null,'w']],$pipes,$this->dir,[],['bypass_shell'=>true]);
        if(!$p)throw new RuntimeException();
        $until=microtime(true)+45;
        do{
            usleep(50000);$status=proc_get_status($p);
            if(microtime(true)>$until){proc_terminate($p,9);break;}
        }while($status['running']);
        proc_close($p);
        if($status['exitcode']!==0)throw new DomainException('format');
    }
    public function audio():array
    {
        $this->convert(['-vn','-map','0:a:0','-ac','1','-ar','16000','-t','601','-c:a','pcm_s16le','speech.wav']);
        $file=$this->dir.'/speech.wav';
        $bytes=filesize($file);
        if($bytes<100||$bytes>19200128)throw new DomainException('duration');
        return [$file,ceil($bytes/32000)];
    }
    public function frames():array
    {
        $this->convert(['-an','-map','0:v:0','-vf','fps=1/5:round=up,scale=512:512:force_original_aspect_ratio=decrease',
            '-frames:v','12','-q:v','5','frame%02d.jpg']);
        $frames=[];
        foreach(glob($this->dir.'/frame*.jpg') as $path){
            if(filesize($path)>524288)throw new DomainException('format');
            $frames[]=['type'=>'input_image','detail'=>'low','image_url'=>'data:image/jpeg;base64,'.base64_encode(file_get_contents($path))];
        }
        if(!$frames)throw new DomainException('format');
        return $frames;
    }
    public function __destruct()
    {
        if(!isset($this->dir)||!is_dir($this->dir))return;
        foreach(glob($this->dir.'/*') as $file)unlink($file);
        rmdir($this->dir);
    }
}
