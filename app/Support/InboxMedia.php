<?php
declare(strict_types=1);
require_once __DIR__.'/ConversationAttachment.php';
require_once __DIR__.'/AttachmentMime.php';

final class InboxMedia
{
    public static function mime(string $value):string
    {
        $mime=strtolower(trim(explode(';',$value)[0]));
        return match($mime){
            'audio/x-wav'=>'audio/wav','audio/x-m4a'=>'audio/mp4','audio/x-hx-aac-adts','audio/x-aac'=>'audio/aac',
            'audio/x-flac'=>'audio/flac','audio/mp3'=>'audio/mpeg','application/ogg'=>'audio/ogg',
            'audio/ogg','audio/opus','audio/mpeg','audio/wav','audio/mp4','audio/webm','audio/aac','audio/flac',
            'video/mp4','video/webm','video/ogg','video/quicktime','video/3gpp'=>$mime,
            default=>''
        };
    }

    public static function source(PDO $db,string $root,array $channel,array $file):array
    {
        if(!empty($file['provider_id'])){
            $data=(new ChannelProviderGateway($db,$root))->downloadProviderMedia($channel,(string)$file['provider_id']);
            $size=strlen($data['bytes']);
            $mime=AttachmentMime::buffer($data['bytes']);
            $stream=fopen('php://temp','w+b');
            if(fwrite($stream,$data['bytes'])!==$size)throw new RuntimeException();
            rewind($stream);
        }else{
            $path=ConversationAttachment::path($root,(string)($file['url']??''),(int)$channel['tenant_id'],(int)$channel['media_conversation_id']);
            if(!$path)throw new RuntimeException();
            $size=filesize($path);
            $mime=AttachmentMime::file($path);
            $stream=fopen($path,'rb');
        }
        if(!$stream||!$size||$size>20*1024*1024)throw new RuntimeException();
        $head=fread($stream,64);
        rewind($stream);
        if($mime==='application/octet-stream'&&str_starts_with($head,"OggS")&&str_contains($head,'OpusHead'))$mime='audio/ogg';
        if($mime==='application/octet-stream'&&strlen($head)>7&&ord($head[0])===255&&(ord($head[1])&246)===240)$mime='audio/aac';
        return [$stream,$size,self::mime($mime)?:$mime];
    }

    public static function send($stream,int $size,bool $play):void
    {
        $start=0;$end=$size-1;
        if($play){
            header('Accept-Ranges: bytes');
            $range=$_SERVER['HTTP_RANGE']??'';
            if($range!==''){
                if(!preg_match('/^bytes=(\d*)-(\d*)$/D',$range,$parts)||$parts[1].$parts[2]===''){
                    $start=$size;
                }elseif($parts[1]===''){
                    $start=max(0,$size-(int)$parts[2]);
                }else{
                    $start=(int)$parts[1];
                    if($parts[2]!=='')$end=min($end,(int)$parts[2]);
                }
                if($start>$end){
                    http_response_code(416);header("Content-Range: bytes */$size");return;
                }
                http_response_code(206);header("Content-Range: bytes $start-$end/$size");
            }
        }
        $left=$end-$start+1;
        header('Content-Length: '.$left);
        if($_SERVER['REQUEST_METHOD']==='HEAD')return;
        if(fseek($stream,$start)!==0)throw new RuntimeException();
        while($left>0&&!connection_aborted()){
            $block=fread($stream,min(65536,$left));
            if($block===false||$block==='')break;
            echo $block;$left-=strlen($block);
        }
        fclose($stream);
    }
}
