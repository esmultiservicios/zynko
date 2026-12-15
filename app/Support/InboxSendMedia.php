<?php
declare(strict_types=1);
require_once __DIR__.'/AttachmentMime.php';
require_once __DIR__.'/ChannelSecurity.php';

final class InboxSendMedia
{
    public const MAX_BYTES = 10 * 1024 * 1024;
    public const MAX_FILES = 5;
    private const FORMATS = [
        'image' => ['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'],
        'video' => ['video/mp4'=>'mp4'],
        'audio' => ['audio/mpeg'=>'mp3','audio/ogg'=>'ogg','audio/mp4'=>'m4a'],
        'document' => ['application/pdf'=>'pdf','text/plain'=>'txt','application/msword'=>'doc',
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document'=>'docx',
            'application/vnd.ms-excel'=>'xls','application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'=>'xlsx'],
    ];

    public static function capabilities(array $channel): array
    {
        $type=$channel['type'];
        $available=$type==='webchat'||($channel['status']??'connected')==='connected';
        $official=$type==='whatsapp'&&in_array(ChannelSecurity::mode($channel),['meta_cloud','meta_coexistence'],true);
        $formats=$available&&in_array($type,['whatsapp','telegram','messenger','instagram','webchat'],true)?self::FORMATS:[];
        if($official)unset($formats['image']['image/webp']);
        if(in_array($type,['telegram','instagram'],true)||($type==='whatsapp'&&!$official)){
            unset($formats['audio']['audio/mp4']);
        }
        $uploadLimit=ini_parse_quantity((string)ini_get('upload_max_filesize'));
        $postLimit=ini_parse_quantity((string)ini_get('post_max_size'));
        $maximumFiles=min(self::MAX_FILES,max(0,(int)ini_get('max_file_uploads')));
        $maxBytes=$uploadLimit>0?min(self::MAX_BYTES,$uploadLimit):self::MAX_BYTES;
        $maxTotal=$postLimit>0?max(0,$postLimit-16384):self::MAX_FILES*self::MAX_BYTES;
        return ['formats'=>$maximumFiles&&$maxTotal?$formats:[],'location'=>$available&&($official||$type==='telegram'),'contacts'=>$available&&$official,
            'communication'=>self::communicationCapabilities($channel),
            'maxBytes'=>min($maxBytes,$maxTotal),'maxTotal'=>$maxTotal,'maxFiles'=>$maximumFiles,
            'maxImageBytes'=>$type==='whatsapp'?min($maxBytes,$maxTotal,5*1024*1024):min($maxBytes,$maxTotal)];
    }

    public static function communicationCapabilities(array $channel): array
    {
        // No provider adapter implements a real-time call or screen-sharing session yet.
        return ['voice'=>false,'video'=>false,'screen'=>false];
    }

    public static function mime(string $path): string
    {
        $mime=AttachmentMime::file($path);
        return match($mime){
            'application/ogg'=>'audio/ogg',
            'audio/x-m4a'=>'audio/mp4',
            default=>$mime,
        };
    }

    /** Validate the entire batch before moving any file into private storage. */
    public static function store(array $incoming, array $channel, string $root, int $tenant, int $conversation): array
    {
        $formats=self::capabilities($channel)['formats'];
        $allowed=$formats?array_merge(...array_values($formats)):[];
        $names=$incoming['name']??null;
        if(!is_array($names)||!$names||count($names)>self::MAX_FILES){
            throw new RuntimeException('Seleccione entre uno y cinco archivos.');
        }
        $batch=[];
        foreach($names as $index=>$name){
            $path=$incoming['tmp_name'][$index]??'';
            $size=$incoming['size'][$index]??0;
            if(($incoming['error'][$index]??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK||!is_uploaded_file($path)){
                throw new RuntimeException('No se recibió el archivo completo.');
            }
            if($size<1||$size>self::MAX_BYTES)throw new RuntimeException('Cada adjunto debe tener entre 1 byte y 10 MB.');
            $mime=self::mime($path);
            $prefix=$mime==='audio/ogg'?(string)file_get_contents($path,false,null,0,320):'';
            if($mime==='audio/ogg'&&(!str_starts_with($prefix,"OggS\x00")||strlen($prefix)<28
                ||!(ord($prefix[5])&2)||substr($prefix,27+ord($prefix[26]),8)!=='OpusHead')){
                throw new RuntimeException('Use audio OGG con códec Opus.');
            }
            if($channel['type']==='whatsapp'&&str_starts_with($mime,'image/')&&$size>5*1024*1024){
                throw new RuntimeException('Las imágenes de WhatsApp no pueden superar 5 MB.');
            }
            $extension=$allowed[$mime]??null;
            if(!$extension)throw new RuntimeException('El formato del archivo no está permitido en este canal.');
            $stem=pathinfo(basename(str_replace(chr(92),'/',(string)$name)),PATHINFO_FILENAME);
            $batch[]=[$path,mb_substr($stem?:'archivo',0,140).'.'.$extension,$mime,$extension];
        }
        $relative="uploads/chat/$tenant/$conversation";
        $directory=$root.'/storage/'.$relative;
        if(!is_dir($directory)&&!mkdir($directory,0775,true)&&!is_dir($directory)){
            throw new RuntimeException('No se pudo preparar el almacenamiento privado.');
        }
        $media=[];$created=[];
        try{
            foreach($batch as [$path,$name,$mime,$extension]){
                $file=bin2hex(random_bytes(16)).'.'.$extension;
                $target=$directory.'/'.$file;
                if(!move_uploaded_file($path,$target))throw new RuntimeException('No se pudo guardar el adjunto.');
                $created[]=$target;
                $media[]=['name'=>$name,'url'=>$relative.'/'.$file,'mime'=>$mime];
            }
        }catch(Throwable $error){
            foreach($created as $file)unlink($file);
            throw $error;
        }
        return [$media,$created];
    }
}
