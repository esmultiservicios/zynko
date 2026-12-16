<?php
declare(strict_types=1);
require_once __DIR__.'/InboxSendMedia.php';

/** Draft files reuse the existing private chat store and interrupted-upload journal. */
final class InboxComposerDraft
{
    private const TTL=86400;

    public function __construct(private PDO $db,private string $root,private int $tenant,
        private int $user,private int $conversation,private int $channel) {}

    private function key(): string
    {
        return hash('sha256',"$this->tenant:$this->user:$this->conversation:$this->channel");
    }

    private function manifest(): string
    {
        return $this->root.'/storage/tmp/inbox-uploads/draft-'.$this->key().'.json';
    }

    public function lock(): void
    {
        $lock=$this->lockName();
        $q=$this->db->prepare('SELECT GET_LOCK(?,3)');$q->execute([$lock]);
        if((int)$q->fetchColumn()!==1)throw new RuntimeException('El borrador está ocupado. Intente nuevamente.');
        register_shutdown_function(function()use($lock):void{
            try{$this->db->prepare('SELECT RELEASE_LOCK(?)')->execute([$lock]);}catch(Throwable $error){}
        });
    }

    private function lockName(): string
    {
        return 'zynko_draft_'.substr($this->key(),0,48);
    }

    public function read(): array
    {
        $file=$this->manifest();
        if(!is_file($file)||filemtime($file)<=time()-self::TTL)return ['revision'=>'','files'=>[]];
        return json_decode((string)file_get_contents($file),true,16,JSON_THROW_ON_ERROR);
    }

    public function describe(array $draft,array $env): array
    {
        unset($draft['discards']);
        if(isset($draft['text']))$draft['text']=ZynkoSecrets::open($draft['text'],$env,'inbox-draft:'.$this->key());
        $draft['files']=array_map(static function(array $entry):array{
            unset($entry['url']);return $entry;
        },$draft['files']);
        return $draft;
    }

    public function save(array $channel,array $ids,array $uploads,array $recorded,string $revision,string $text,array $env): array
    {
        $current=$this->read();
        if(!hash_equals($current['revision'],$revision))throw new RuntimeException('El borrador cambió en otra pestaña. Recargue antes de reemplazarlo.');
        $caps=InboxSendMedia::capabilities($channel);
        if(!array_is_list($ids)||count($ids)>$caps['maxFiles'])throw new RuntimeException('Seleccione hasta cinco archivos.');
        $existing=array_column($current['files'],null,'id');
        $files=[];$batch=[];
        foreach($ids as $index=>$id){
            if(!is_string($id)||!preg_match('/^[0-9a-f]{32}$/D',$id)||array_key_exists($id,$files))
                throw new RuntimeException('Adjunto de borrador inválido.');
            if(isset($existing[$id])){
                $files[$id]=$existing[$id];
                continue;
            }
            foreach(['name','type','tmp_name','error','size'] as $field)
                $batch[$field][$index]=$uploads[$field][$index]??null;
            $files[$id]=null;
        }
        if(!$files){
            $draft=$this->write([], $text===''?'':ZynkoSecrets::seal(mb_strcut($text,0,40000,'UTF-8'),$env,'inbox-draft:'.$this->key()),$current['discards']??[]);
            $this->retire($current['files'],[]);
            return $draft;
        }
        $created=[];$markers=[];
        try{
            if($batch)[$staged,$created,$markers]=InboxSendMedia::store($batch,$channel,$this->root,$this->tenant,$this->conversation);
            $position=0;
            foreach($ids as $index=>$id)if(!isset($files[$id])){
                $files[$id]=$staged[$position++]+['id'=>$id,'size'=>(int)$batch['size'][$index],
                    'recorded'=>in_array((string)$index,$recorded,true)];
            }
            $files=array_values($files);
            $this->eligible($files,$channel);
            foreach($files as $entry){
                $marker=$this->marker($entry);
                if(!is_file($marker)||file_put_contents($marker,$entry['url']."\n".$this->lockName(),LOCK_EX)===false)
                    throw new RuntimeException('El adjunto preparado ya no está disponible.');
            }
            $draft=$this->write($files,$text===''?'':ZynkoSecrets::seal(mb_strcut($text,0,40000,'UTF-8'),$env,'inbox-draft:'.$this->key()),$current['discards']??[]);
            $this->retire($current['files'],$ids);
            return $draft;
        }catch(Throwable $error){
            foreach($created as $path)if(is_file($path))unlink($path);
            InboxSendMedia::forgetUploads($markers);
            throw $error;
        }
    }

    private function write(array $files,string $text,array $discards): array
    {
        $draft=['revision'=>bin2hex(random_bytes(16)),'files'=>$files,'text'=>$text,'discards'=>$discards];
        $file=$this->manifest();$temp=$file.'.writing';
        if(!is_dir(dirname($file))&&!mkdir(dirname($file),0700,true)&&!is_dir(dirname($file)))
            throw new RuntimeException('No se pudo preparar el borrador.');
        if(file_put_contents($temp,json_encode($draft,JSON_THROW_ON_ERROR),LOCK_EX)===false||!rename($temp,$file))
            throw new RuntimeException('No se pudo guardar el borrador.');
        return $draft;
    }

    public function discard(string $operation,string $id): array
    {
        if(!preg_match('/^[0-9a-f]{32}$/D',$id)||!preg_match('/^(?:all|draft|[0-9a-f]{32})$/D',$operation))
            throw new RuntimeException('Descarte inválido.');
        $current=$this->read();
        $discards=$current['discards']??[];
        if(in_array($id,$discards,true))return $current;
        $files=array_values(array_filter($current['files'],static fn(array $entry):bool=>
            $operation!=='all'&&$operation!=='draft'&&$operation!==$entry['id']));
        $discards[]=$id;
        $draft=$this->write($files,$operation==='draft'?'':($current['text']??''),array_slice($discards,-64));
        $this->retire($current['files'],array_column($files,'id'));
        return $draft;
    }

    public function file(array $draft,string $id): array
    {
        $entry=array_column($draft['files'],null,'id')[$id]??null;
        if(!$entry||!is_file($this->path($entry)))throw new RuntimeException('Adjunto de borrador no disponible.');
        return $entry;
    }

    public function path(array $entry): string
    {
        $base="uploads/chat/$this->tenant/$this->conversation/";
        if(!str_starts_with($entry['url'],$base)||!preg_match('/^[0-9a-f]{32}\.[a-z0-9]+$/D',substr($entry['url'],strlen($base))))
            throw new RuntimeException('Adjunto de borrador inválido.');
        $path=$this->root.'/storage/'.$entry['url'];
        if(is_link($path))throw new RuntimeException('Adjunto de borrador inválido.');
        return $path;
    }

    private function marker(array $entry): string
    {
        return dirname($this->manifest()).'/'.basename($entry['url']).'.pending';
    }

    private function retire(array $entries,array $retained): void
    {
        foreach($entries as $entry){
            $marker=$this->marker($entry);
            if(!in_array($entry['id'],$retained,true)&&is_file($marker))
                touch($marker,time()-self::TTL-1);
        }
    }

    private function eligible(array $entries,array $channel): void
    {
        $caps=InboxSendMedia::capabilities($channel);
        $allowed=$caps['formats']?array_merge(...array_values($caps['formats'])):[];
        if(count($entries)>$caps['maxFiles']||array_sum(array_column($entries,'size'))>$caps['maxTotal'])
            throw new RuntimeException('Los adjuntos superan el límite de carga.');
        foreach($entries as $entry){
            $limit=str_starts_with($entry['mime'],'image/')?$caps['maxImageBytes']:$caps['maxBytes'];
            if(!isset($allowed[$entry['mime']])||$entry['size']>$limit||!is_file($this->path($entry)))
                throw new RuntimeException('El archivo ya no está disponible para este canal.');
        }
    }

    public function forSend(array $channel,string $revision,int $otherFiles): array
    {
        $draft=$this->read();
        if($revision===''||!hash_equals($draft['revision'],$revision)
            ||count($draft['files'])+$otherFiles>InboxSendMedia::MAX_FILES)
            throw new RuntimeException('El borrador cambió o venció. Revise los archivos antes de enviar.');
        $this->eligible($draft['files'],$channel);
        $media=[];$markers=[];
        $used=$this->db->prepare("SELECT 1 FROM messages WHERE tenant_id=? AND conversation_id=?
            AND JSON_CONTAINS(media_json,JSON_OBJECT('url',?),'$') LIMIT 1");
        foreach($draft['files'] as $entry){
            $used->execute([$this->tenant,$this->conversation,$entry['url']]);
            if($used->fetchColumn())throw new RuntimeException('El archivo ya pertenece a un mensaje registrado.');
            $marker=$this->marker($entry);
            if(!is_file($marker)||!touch($marker))throw new RuntimeException('La preparación del adjunto venció.');
            $markers[]=$marker;
            $part=array_intersect_key($entry,array_flip(['name','url','mime']));
            if($entry['recorded']&&$entry['mime']==='audio/ogg')$part['voice']=true;
            $media[]=$part;
        }
        return [$media,$markers];
    }

    public function clear(): void
    {
        $discards=$this->read()['discards']??[];
        if($discards){$this->write([],'',$discards);return;}
        $file=$this->manifest();
        if(is_file($file))unlink($file);
    }
}
