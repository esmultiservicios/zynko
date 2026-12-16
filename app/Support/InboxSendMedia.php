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
            'application/vnd.ms-excel'=>'xls','application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'=>'xlsx',
            'application/vnd.ms-powerpoint'=>'ppt','application/vnd.openxmlformats-officedocument.presentationml.presentation'=>'pptx'],
    ];

    public static function capabilities(array $channel): array
    {
        $type=$channel['type'];
        $available=$type==='webchat'||($channel['status']??'connected')==='connected';
        $official=$type==='whatsapp'&&in_array(ChannelSecurity::mode($channel),['meta_cloud','meta_coexistence'],true);
        $formats=$available&&in_array($type,['whatsapp','telegram','messenger','webchat'],true)?self::FORMATS:[];
        if($available&&$type==='instagram'&&ChannelSecurity::mode($channel)==='instagram')$formats=self::instagramFormats();
        if($official)unset($formats['image']['image/webp']);
        if($type==='telegram'||($type==='whatsapp'&&!$official)){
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
            'maxImageBytes'=>min($maxBytes,$maxTotal,match($type){'whatsapp'=>5*1024*1024,'instagram'=>8*1000*1000,default=>self::MAX_BYTES})];
    }

    public static function instagramFormats(): array
    {
        return ['image'=>['image/jpeg'=>'jpg','image/png'=>'png'],'video'=>['video/mp4'=>'mp4'],
            'audio'=>['audio/mp4'=>'m4a','audio/x-wav'=>'wav','audio/wav'=>'wav','audio/aac'=>'aac'],
            'document'=>['application/pdf'=>'pdf']];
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
        $caps=self::capabilities($channel);$formats=$caps['formats'];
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
            if(str_starts_with($mime,'image/')&&$size>$caps['maxImageBytes']){
                throw new RuntimeException('La imagen supera el límite permitido en este canal.');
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
        $journal=$root.'/storage/tmp/inbox-uploads';
        if(!is_dir($journal)&&!mkdir($journal,0700,true)&&!is_dir($journal)){
            throw new RuntimeException('No se pudo preparar el registro de carga.');
        }
        $media=[];$created=[];$markers=[];
        try{
            foreach($batch as [$path,$name,$mime,$extension]){
                $file=bin2hex(random_bytes(16)).'.'.$extension;
                $target=$directory.'/'.$file;
                $marker=$journal.'/'.$file.'.pending';
                if(file_put_contents($marker,$relative.'/'.$file,LOCK_EX)===false)
                    throw new RuntimeException('No se pudo registrar la carga.');
                $markers[]=$marker;
                if(!move_uploaded_file($path,$target))throw new RuntimeException('No se pudo guardar el adjunto.');
                $created[]=$target;
                $media[]=['name'=>$name,'url'=>$relative.'/'.$file,'mime'=>$mime];
            }
        }catch(Throwable $error){
            foreach($created as $file)unlink($file);
            self::forgetUploads($markers);
            throw $error;
        }
        return [$media,$created,$markers];
    }

    public static function forgetUploads(array $markers): void
    {
        foreach($markers as $marker)if(is_file($marker))unlink($marker);
    }

    public static function cleanUploads(PDO $db,string $root,?int $now=null): void
    {
        $dir=$root.'/storage/tmp/inbox-uploads';
        if(!is_dir($dir)||is_link($dir))return;
        $threshold=($now??time())-86400;
        $query=$db->prepare("SELECT 1 FROM messages WHERE tenant_id=? AND conversation_id=?
            AND JSON_CONTAINS(media_json,JSON_OBJECT('url',?),'$') LIMIT 1");
        $files=scandir($dir);
        if($files===false)return;
        $cursorFile=$dir.'/.cleanup-cursor';
        $cursor=is_file($cursorFile)?(string)file_get_contents($cursorFile,false,null,0,128):'';
        $lock=$db->prepare('SELECT GET_LOCK(?,0)');
        $release=$db->prepare('SELECT RELEASE_LOCK(?)');
        $seen=0;$removed=0;$last='';$more=false;
        foreach($files as $name){
            if($name<=$cursor||$name[0]==='.')continue;
            if(++$seen>250||$removed>=40){$more=true;break;}
            $last=$name;
            $entry=new SplFileInfo($dir.'/'.$name);
            if(!$entry->isFile()||$entry->isLink()||$entry->getMTime()>$threshold)continue;
            $marker=$entry->getPathname();
            $lockName='';
            if(preg_match('/^draft-([0-9a-f]{48})[0-9a-f]{16}\.json(?:\.writing)?$/D',$name,$scope)){
                $lockName='zynko_draft_'.$scope[1];$relative='';
            }elseif(preg_match('/^thumb-[0-9a-f]{32}\.png$/D',$name)){
                $relative='';
            }else{
                [$relative,$lockName]=array_pad(explode("\n",(string)file_get_contents($marker,false,null,0,512),2),2,'');
                if(!preg_match('#^uploads/chat/([1-9][0-9]*)/([1-9][0-9]*)/([0-9a-f]{32}\.[a-z0-9]{2,5})$#D',$relative,$matched)
                    ||$name!==$matched[3].'.pending'||($lockName!==''&&!preg_match('/^zynko_draft_[0-9a-f]{48}$/D',$lockName)))continue;
            }
            if($lockName!==''){
                $lock->execute([$lockName]);
                if((int)$lock->fetchColumn()!==1)continue;
            }
            try{
                clearstatcache(true,$marker);
                if(!is_file($marker)||filemtime($marker)>$threshold)continue;
                if($relative!==''){
                    $query->execute([(int)$matched[1],(int)$matched[2],$relative]);
                    if(!$query->fetchColumn()){
                        $file=$root.'/storage/'.$relative;
                        $real=realpath($file);
                        $base=realpath($root.'/storage/uploads/chat');
                        if($real&&(!$base||!str_starts_with($real,$base.DIRECTORY_SEPARATOR)||is_link($file)||!is_file($real)||!unlink($real)))continue;
                    }
                }
                if(unlink($marker))$removed++;
            }finally{
                if($lockName!=='')$release->execute([$lockName]);
            }
        }
        file_put_contents($cursorFile,$more?$last:'',LOCK_EX);
    }
}
