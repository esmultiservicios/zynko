<?php
declare(strict_types=1);

require_once __DIR__.'/ThreadsApi.php';
require_once __DIR__.'/../Support/ChannelSecurity.php';
require_once __DIR__.'/../Support/Plan.php';
require_once __DIR__.'/../Support/InboxMessageTrace.php';
require_once __DIR__.'/../Support/Realtime.php';

final class ThreadsConnector
{
    private ThreadsApi $api;

    public function __construct(private PDO $db, private array $env, ?ThreadsApi $api = null)
    {
        $this->api=$api??new ThreadsApi($env);
    }

    public function channel(int $tenant,int $id): array
    {
        $q=$this->db->prepare("SELECT * FROM channels WHERE tenant_id=? AND id=? AND type='threads'");
        $q->execute([$tenant,$id]);
        $row=$q->fetch(PDO::FETCH_ASSOC);
        if (!$row) throw new RuntimeException('Canal Threads no disponible.',404);
        return $row;
    }

    private function plan(int $tenant): array
    {
        $status=$this->db->prepare('SELECT status FROM tenants WHERE id=?');$status->execute([$tenant]);
        $plan=zynkoPlanContext($this->db,$tenant,false);
        if (!in_array($status->fetchColumn(),['active','trial','past_due'],true) || !ThreadsApi::ready($this->env) || !zynkoPlanAllowsChannel($plan,'threads') || !zynkoPlanAllowsModule($plan,'inbox'))
            throw new RuntimeException('Threads requiere configuración del servidor y permiso del plan.',403);
        return $plan;
    }

    private function lock(string $name, callable $run): mixed
    {
        $q=$this->db->prepare('SELECT GET_LOCK(?,0)');
        $q->execute([$name]);
        if ((int)$q->fetchColumn()!==1) throw new RuntimeException('Hay otra operación de Threads en curso.',409);
        try {return $run();} finally {
            $q=$this->db->prepare('SELECT RELEASE_LOCK(?)');$q->execute([$name]);
        }
    }

    public function start(int $tenant,int $user,int $id,string $session): array
    {
        $this->plan($tenant);
        if (!zynkoChannelCatalogAvailable($this->db,'threads')) throw new RuntimeException('Threads no está habilitado en el catálogo.',403);
        if ($id>0) $this->channel($tenant,$id);
        $state=bin2hex(random_bytes(32));
        return ['url'=>$this->api->authorize($state),'flow'=>[
            'hash'=>hash('sha256',$state),'tenant'=>$tenant,'user'=>$user,'id'=>$id,'session'=>hash('sha256',$session),
            'until'=>time()+600,
        ]];
    }

    public static function consume(array $flow,string $state,int $tenant,int $user,string $session): bool
    {
        return strlen($state)===64 && ($flow['until']??0)>=time() && ($flow['tenant']??null)===$tenant
            && ($flow['user']??null)===$user && hash_equals((string)($flow['session']??''),hash('sha256',$session))
            && hash_equals((string)($flow['hash']??''),hash('sha256',$state));
    }

    public function finish(int $tenant,int $id,string $code): array
    {
        $this->plan($tenant);
        if (!zynkoChannelCatalogAvailable($this->db,'threads')) throw new RuntimeException('Threads no está habilitado en el catálogo.',403);
        [$token,$account]=$this->api->exchange($code);
        return $this->save($tenant,$id,'',$token,$account);
    }

    public function save(int $tenant,int $id,string $name,string $token,string $expected=''): array
    {
        $this->plan($tenant);
        if (!zynkoChannelCatalogAvailable($this->db,'threads')) throw new RuntimeException('Threads no está habilitado en el catálogo.',403);
        if ($id) $old=$this->channel($tenant,$id);
        if ($token==='' && !empty($old['token_ciphertext'])) $token=$this->token($old);
        if ($token==='' || strlen($token)>4096 || preg_match('/[\x00-\x20\x7f]/',$token))
            throw new RuntimeException('Ingrese un token de usuario válido de Threads.',400);
        $profile=$this->api->inspect($token);
        if ($expected!=='' && $expected!==$profile['id']) throw new RuntimeException('Threads autorizó una cuenta diferente.',403);
        return $this->lock('zynko_threads_asset_'.$profile['id'],function() use($tenant,$id,$name,$token,$profile){
            $this->db->beginTransaction();
            try {
                $q=$this->db->prepare('SELECT id FROM tenants WHERE id=? FOR UPDATE');$q->execute([$tenant]);$q->fetchColumn();
                $plan=$this->plan($tenant);
                $q=$this->db->prepare("SELECT * FROM channels WHERE type='threads' AND external_account_id=? FOR UPDATE");
                $q->execute([$profile['id']]);$matches=$q->fetchAll(PDO::FETCH_ASSOC);
                $existing=$matches[0]??null;
                if (count($matches)>1 || ($existing && (int)$existing['tenant_id']!==$tenant)
                    || ($id && (int)($existing['id']??0)!==$id)) throw new RuntimeException('La cuenta ya está vinculada o no coincide con el canal.',409);
                $id=(int)($existing['id']??0);
                zynkoPlanRequireConnection($this->db,$tenant,$plan,'threads',$id);
                $settings=$existing?ChannelSecurity::settings($existing):[];
                $settings['provider_mode']='threads';$settings['attention_mode']='human';
                $settings['threads_profile']=$profile;
                $settings['threads_authorized_at']=time();
                $label=mb_substr(trim($name)?:($existing['name']??'Threads · @'.$profile['username']),0,120);
                $json=json_encode($settings,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES);
                $cipher=ChannelSecurity::encrypt($token,$this->env);
                $expiry=$profile['expires']?gmdate('Y-m-d H:i:s',$profile['expires']):null;
                if ($id) {
                    $q=$this->db->prepare("UPDATE channels SET name=?,display_address=?,settings_json=?,status='connected',token_ciphertext=?,token_expires_at=? WHERE tenant_id=? AND id=?");
                    $q->execute([$label,'@'.$profile['username'],$json,$cipher,$expiry,$tenant,$id]);
                } else {
                    $q=$this->db->prepare("INSERT INTO channels(tenant_id,uuid,type,name,external_account_id,display_address,settings_json,status,token_ciphertext,token_expires_at)
                        VALUES(?,UUID(),'threads',?,?,?,?,'connected',?,?)");
                    $q->execute([$tenant,$label,$profile['id'],'@'.$profile['username'],$json,$cipher,$expiry]);
                    $id=(int)$this->db->lastInsertId();
                }
                $this->db->commit();
                return ['channel_id'=>$id,'authorization_verified'=>true,'validated'=>true,'profile'=>$profile];
            } catch (Throwable $error) {
                if ($this->db->inTransaction()) $this->db->rollBack();
                throw $error;
            }
        });
    }

    public function validate(int $tenant,int $id): array
    {
        $channel=$this->channel($tenant,$id);
        try {
            return $this->save($tenant,$id,$channel['name'],$this->token($channel),(string)$channel['external_account_id']);
        } catch (RuntimeException $error) {
            if ($error->getCode()===401) $this->db->prepare("UPDATE channels SET status='warning' WHERE id=? AND tenant_id=? AND status='connected' AND token_ciphertext=?")
                ->execute([$id,$tenant,$channel['token_ciphertext']]);
            throw $error;
        }
    }

    public function disconnect(int $tenant,int $id): void
    {
        $channel=$this->channel($tenant,$id);
        $this->lock('zynko_threads_asset_'.$channel['external_account_id'],function() use($tenant,$id){
            $q=$this->db->prepare("UPDATE channels SET status='disconnected',token_ciphertext=NULL,token_expires_at=NULL,
                settings_json=JSON_REMOVE(settings_json,'$.threads_profile','$.threads_cursors') WHERE tenant_id=? AND id=? AND type='threads'");
            $q->execute([$tenant,$id]);
        });
    }

    private function token(array $channel): string
    {
        return ChannelSecurity::secret((string)($channel['token_ciphertext']??''),$this->env);
    }

    private function access(array $channel,string $scope): string
    {
        $this->plan((int)$channel['tenant_id']);
        $profile=ChannelSecurity::settings($channel)['threads_profile']??[];
        $token=$this->token($channel);
        if ($channel['status']!=='connected' || $token==='' || (!empty($profile['expires']) && $profile['expires']<=time())
            || (!empty($profile['data_expiry']) && $profile['data_expiry']<=time()))
            throw new RuntimeException('Vuelva a autorizar la cuenta de Threads.',401);
        if (!in_array($scope,$profile['scopes']??[],true)) throw new RuntimeException('La cuenta no concedió el permiso necesario de Threads.',403);
        return $token;
    }

    public function sync(int $tenant,int $id): int
    {
        $channel=$this->channel($tenant,$id);
        return $this->lock('zynko_threads_asset_'.$channel['external_account_id'],function() use($tenant,$id){
            $channel=$this->channel($tenant,$id);
            $settings=ChannelSecurity::settings($channel);
            $profile=$settings['threads_profile']??[];
            try {
                $token=$this->access($channel,'threads_basic');
                // Meta allows refresh for an unexpired long-lived token at least 24h old.
                if (($profile['expires']??0)>0 && $profile['expires']-time()<604800 && ($profile['issued']??0)>0
                    && time()-$profile['issued']>=86400 && ($profile['expires']-$profile['issued'])>86400) {
                    $token=$this->api->refresh($token);
                    $profile=$this->api->inspect($token);
                    if ($profile['id']!==$channel['external_account_id']) throw new RuntimeException('La renovación cambió de cuenta.',401);
                    $q=$this->db->prepare("UPDATE channels SET token_ciphertext=?,token_expires_at=?,settings_json=JSON_SET(settings_json,'$.threads_profile',JSON_EXTRACT(?,'$')) WHERE tenant_id=? AND id=?");
                    $q->execute([ChannelSecurity::encrypt($token,$this->env),gmdate('Y-m-d H:i:s',$profile['expires']),
                        json_encode($profile,JSON_THROW_ON_ERROR),$tenant,$id]);
                }
                $count=0;$cursors=$settings['threads_cursors']??[];
                $streams=['post'=>'me/threads'];
                if (in_array('threads_manage_mentions',$profile['scopes']??[],true)) $streams['mention']='me/mentions';
                if (in_array('threads_read_replies',$profile['scopes']??[],true)) $streams['published_reply']='me/replies';
                foreach ($streams as $kind=>$path) {
                    $extra=$kind==='published_reply'?['fields'=>ThreadsApi::FIELDS.',root_post,replied_to']:[];
                    [$items,$after]=$this->api->page($token,$path,(string)($cursors[$kind]??''),$extra);
                    foreach ($items as $item) if (is_array($item)) {
                        $root=$kind==='published_reply'?(ThreadsApi::id($item['root_post']['id']??'')?:ThreadsApi::id($item['replied_to']['id']??'')):'';
                        $count+=$this->ingest($channel,$kind,$item,$root);
                    }
                    $cursors[$kind]=$after;
                }
                if (in_array('threads_read_replies',$profile['scopes']??[],true)) {
                    $q=$this->db->prepare("SELECT provider_id,replies_cursor FROM threads_items WHERE tenant_id=? AND channel_id=? AND kind='post' AND deleted=0
                        ORDER BY checked_utc IS NOT NULL,checked_utc,provider_id LIMIT 3");
                    $q->execute([$tenant,$id]);
                    foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $root) {
                        [$items,$after]=$this->api->page($token,$root['provider_id'].'/conversation',(string)$root['replies_cursor'],['fields'=>ThreadsApi::FIELDS.',replied_to,is_reply_owned_by_me']);
                        foreach ($items as $item) if (is_array($item)) $count+=$this->ingest($channel,'reply',$item,$root['provider_id']);
                        $this->db->prepare("UPDATE threads_items SET replies_cursor=?,checked_utc=UTC_TIMESTAMP() WHERE tenant_id=? AND channel_id=? AND provider_id=?")
                            ->execute([$after,$tenant,$id,$root['provider_id']]);
                    }
                }
                $q=$this->db->prepare("UPDATE channels SET last_event_at=NOW(),settings_json=JSON_SET(settings_json,'$.threads_cursors',JSON_EXTRACT(?,'$')) WHERE tenant_id=? AND id=?");
                $q->execute([json_encode($cursors,JSON_THROW_ON_ERROR),$tenant,$id]);
                return $count;
            } catch (RuntimeException $error) {
                if ($error->getCode()===401) $this->db->prepare("UPDATE channels SET status='warning' WHERE tenant_id=? AND id=? AND status='connected'")
                    ->execute([$tenant,$id]);
                throw $error;
            }
        });
    }

    private function item(int $tenant,int $channel,string $provider): ?array
    {
        $q=$this->db->prepare('SELECT * FROM threads_items WHERE tenant_id=? AND channel_id=? AND provider_id=?');
        $q->execute([$tenant,$channel,$provider]);
        return $q->fetch(PDO::FETCH_ASSOC)?:null;
    }

    private static function permalink(string $url): string
    {
        return strlen($url)<=512 && preg_match('~^https://(?:www\.)?threads\.(?:com|net)/@[a-z0-9._-]+/post/[a-z0-9_-]+/?$~iD',$url)?$url:'';
    }

    private function ingest(array $channel,string $kind,array $item,string $root='',?int $agent=null): int
    {
        $tenant=(int)$channel['tenant_id'];$id=(int)$channel['id'];
        $provider=ThreadsApi::id($item['id']??'');if ($provider==='') return 0;
        $old=$this->item($tenant,$id,$provider);
        if (!empty($old['deleted'])) return 0; // tombstones survive stale pages
        $root=$old['root_id']??($root?:$provider);
        $kind=$old['kind']??$kind;
        $ownName=ChannelSecurity::settings($channel)['threads_profile']['username']??'';
        $username=mb_substr((string)($item['username']??($old['username']??'')),0,120);
        $own=($kind==='post'||$kind==='published_reply'||!empty($item['is_reply_owned_by_me'])||($ownName!==''&&strcasecmp($username,$ownName)===0));
        if ($own && $kind==='mention') return 0;
        $body=mb_substr((string)($item['text']??($old['body']??'')),0,20000);
        $url=self::permalink((string)($item['permalink']??($old['permalink']??'')));
        $epoch=is_string($item['timestamp']??null)?strtotime($item['timestamp']):false;
        $utc=$epoch?gmdate('Y-m-d H:i:s',$epoch):($old['occurred_utc']??null);
        $this->db->beginTransaction();
        try {
            $q=$this->db->prepare("INSERT INTO threads_items(tenant_id,channel_id,provider_id,kind,root_id,username,permalink,body,occurred_utc)
                VALUES(?,?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE username=VALUES(username),permalink=VALUES(permalink),body=VALUES(body),
                occurred_utc=COALESCE(occurred_utc,VALUES(occurred_utc))");
            $q->execute([$tenant,$id,$provider,$kind,$root,$username,$url,$body,$utc]);
            if (!empty($old['message_id'])) {
                if ($body!==($old['body']??'')) $this->db->prepare("UPDATE messages SET body=? WHERE tenant_id=? AND id=?")
                    ->execute([$this->messageBody($kind,$body),$tenant,$old['message_id']]);
                $this->db->commit();return 0;
            }
            if ($kind==='post') {$this->db->commit();return $old?0:1;}
            $conv=$this->conversation($channel,$root);
            if (!$conv) {$this->db->commit();return 0;}
            $sentAt=$utc?InboxMessageTrace::format($utc,InboxMessageTrace::zone($this->db,$tenant)):(string)$this->db->query('SELECT NOW()')->fetchColumn();
            $q=$this->db->prepare("INSERT INTO messages(tenant_id,conversation_id,uuid,external_message_id,direction,sender_type,sender_user_id,type,body,status,sent_at)
                VALUES(?,?,UUID(),?,?,?,?,'text',?,?,?)");
            $q->execute([$tenant,$conv,'threads:'.hash('sha256',$id.'|'.$provider),$own?'out':'in',
                $agent?'user':($own?'system':'contact'),$agent,$this->messageBody($kind,$body),$own?'sent':'received',$sentAt]);
            $mid=(int)$this->db->lastInsertId();
            $replyTo=ThreadsApi::id($item['replied_to']['id']??'');
            InboxMessageTrace::record($this->db,$tenant,$mid,['origin'=>'threads_'.$kind,'timestamp'=>$epoch?:null,
                'quote'=>$replyTo!==''?'threads:'.hash('sha256',$id.'|'.$replyTo):'',
                'inbound_name'=>$own?'':($username!==''?'@'.$username:'')]);
            $this->db->prepare('UPDATE threads_items SET conversation_id=?,message_id=? WHERE tenant_id=? AND channel_id=? AND provider_id=?')
                ->execute([$conv,$mid,$tenant,$id,$provider]);
            $this->db->prepare("UPDATE conversations SET last_message_at=GREATEST(COALESCE(last_message_at,?),?),
                unread_count=unread_count+? WHERE tenant_id=? AND id=?")
                ->execute([$sentAt,$sentAt,(int)!$own,$tenant,$conv]);
            zynkoRealtimePublishMessage($this->db,$tenant,$mid,['channel'=>'threads','sender'=>$own?'system':'contact','historical'=>$epoch!==false&&$epoch<time()-900]);
            zynkoRealtimePublish($this->db,$tenant,'conversation.updated',['conversation_id'=>$conv,'channel'=>'threads','message_id'=>$mid],'conversation',(string)$conv);
            $this->db->commit();return 1;
        } catch (Throwable $error) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $error;
        }
    }

    private function messageBody(string $kind,string $body): string
    {
        return $body!==''?$body:match($kind){'mention'=>'Mención pública de Threads',default=>'Respuesta pública de Threads'};
    }

    private function conversation(array $channel,string $root): int
    {
        $tenant=(int)$channel['tenant_id'];$id=(int)$channel['id'];
        $q=$this->db->prepare('SELECT id FROM tenants WHERE id=? FOR UPDATE');$q->execute([$tenant]);$q->fetchColumn();
        $q=$this->db->prepare("SELECT c.id,c.deleted_at FROM contact_identities i JOIN conversations c
            ON c.tenant_id=i.tenant_id AND c.channel_id=i.channel_id AND c.contact_id=i.contact_id
            WHERE i.tenant_id=? AND i.channel_id=? AND i.external_id=? LIMIT 1");
        $q->execute([$tenant,$id,'post:'.$root]);$row=$q->fetch(PDO::FETCH_ASSOC);
        if ($row) return $row['deleted_at']?0:(int)$row['id'];
        $plan=$this->plan($tenant);
        zynkoPlanRequireChatCapacity($this->db,$tenant,$plan,'threads');
        $q=$this->db->prepare("INSERT INTO contacts(tenant_id,uuid,name) VALUES(?,UUID(),?)");
        $q->execute([$tenant,'Threads · '.$root]);$contact=(int)$this->db->lastInsertId();
        $q=$this->db->prepare('INSERT INTO contact_identities(tenant_id,contact_id,channel_id,external_id) VALUES(?,?,?,?)');
        $q->execute([$tenant,$contact,$id,'post:'.$root]);
        $q=$this->db->prepare("INSERT INTO conversations(tenant_id,uuid,channel_id,contact_id,status) VALUES(?,UUID(),?,?,'open')");
        $q->execute([$tenant,$id,$contact]);
        return (int)$this->db->lastInsertId();
    }

    public function list(int $tenant,int $id,int $page): array
    {
        $this->plan($tenant);$this->channel($tenant,$id);
        $page=max(1,min(100000,$page));$offset=($page-1)*15;
        $q=$this->db->prepare("SELECT provider_id,root_id,kind,username,permalink,body,occurred_utc,conversation_id
            FROM threads_items WHERE channel_id=? AND tenant_id=? AND deleted=0 ORDER BY occurred_utc DESC,provider_id DESC LIMIT 16 OFFSET ".$offset);
        $q->execute([$id,$tenant]);return $q->fetchAll(PDO::FETCH_ASSOC);
    }

    public function insights(int $tenant,int $id,string $post=''): array
    {
        $channel=$this->channel($tenant,$id);
        if ($post!=='') {
            $row=$this->item($tenant,$id,$post);
            if (!$row || $row['kind']!=='post' || $row['deleted']) throw new RuntimeException('Publicación no encontrada.',404);
        }
        return $this->api->insights($this->access($channel,'threads_manage_insights'),$post);
    }

    public function publicTarget(int $tenant,int $conversation,int $replyTo=0): ?array
    {
        $q=$this->db->prepare("SELECT ch.id channel_id,ch.status,ch.settings_json,i.external_id,x.provider_id,x.permalink,x.kind,x.deleted
            FROM conversations c JOIN channels ch ON ch.id=c.channel_id AND ch.tenant_id=c.tenant_id AND ch.type='threads'
            JOIN contact_identities i ON i.tenant_id=c.tenant_id AND i.channel_id=ch.id AND i.contact_id=c.contact_id
            JOIN threads_items x ON x.channel_id=ch.id AND x.tenant_id=ch.tenant_id
                AND CONCAT('post:',x.provider_id)=i.external_id
            WHERE c.tenant_id=? AND c.id=? AND c.deleted_at IS NULL AND c.archived_at IS NULL AND c.api_only=0");
        $q->execute([$tenant,$conversation]);$root=$q->fetch(PDO::FETCH_ASSOC);
        if (!$root || $root['deleted']) return null;
        if (!$replyTo) return $root;
        $q=$this->db->prepare("SELECT provider_id FROM threads_items WHERE tenant_id=? AND channel_id=? AND conversation_id=? AND message_id=? AND deleted=0");
        $q->execute([$tenant,$root['channel_id'],$conversation,$replyTo]);
        $provider=$q->fetchColumn();
        if (!$provider) return null;
        $root['provider_id']=$provider;return $root;
    }

    public function publish(int $tenant,int $id,int $user,string $request,string $body,string $target=''): string
    {
        if (!preg_match('/^[a-f0-9]{32}$/D',$request) || trim($body)==='' || mb_strlen($body)>500)
            throw new RuntimeException('Escriba una respuesta de hasta 500 caracteres.',400);
        $channel=$this->channel($tenant,$id);
        return $this->lock('zynko_threads_asset_'.$channel['external_account_id'],function() use($tenant,$id,$user,$request,$body,$target){
            $channel=$this->channel($tenant,$id);
            $token=$this->access($channel,'threads_content_publish');
            $hash=hash('sha256',$target."\n".$body);
            $q=$this->db->prepare('SELECT * FROM threads_publications WHERE tenant_id=? AND channel_id=? AND request_id=?');
            $q->execute([$tenant,$id,$request]);$previous=$q->fetch(PDO::FETCH_ASSOC);
            $parent=$target===''?null:$this->item($tenant,$id,$target);
            if ($target!=='' && (!$parent || $parent['deleted'])) throw new RuntimeException('La interacción pública ya no está disponible.',404);
            if ($previous) {
                if ((int)$previous['user_id']!==$user || !hash_equals($previous['intent_hash'],$hash)) throw new RuntimeException('Esta solicitud ya está en uso.',409);
                if ($previous['state']==='published') {
                    if (!$this->item($tenant,$id,$previous['provider_id']))
                        $this->recordPublication($channel,$previous['provider_id'],$body,$parent,$user);
                    return $previous['provider_id'];
                }
                if ($previous['state']!=='rejected') throw new RuntimeException('Revise Threads antes de iniciar otro envío. La solicitud anterior no se repetirá.',409);
                $this->db->prepare("UPDATE threads_publications SET state='sending' WHERE tenant_id=? AND channel_id=? AND request_id=?")
                    ->execute([$tenant,$id,$request]);
            } else {
                $this->db->prepare("INSERT INTO threads_publications(channel_id,tenant_id,user_id,request_id,intent_hash,created_utc) VALUES(?,?,?,?,?,UTC_TIMESTAMP())")
                    ->execute([$id,$tenant,$user,$request,$hash]);
            }
            $publishing=false;
            try {
                $container=$this->api->create($token,$body,$target);
                if ($container==='') throw new RuntimeException('Threads no confirmó el contenedor.');
                $publishing=true;
                $provider=$this->api->publish($token,$container);
                if ($provider==='') throw new RuntimeException('Threads no confirmó la publicación.');
            } catch (Throwable $error) {
                $state=$publishing&&!in_array($error->getCode(),[400,401,403,429],true)?'uncertain':'rejected';
                $this->db->prepare('UPDATE threads_publications SET state=? WHERE tenant_id=? AND channel_id=? AND request_id=?')
                    ->execute([$state,$tenant,$id,$request]);
                throw $error;
            }
            $this->db->prepare("UPDATE threads_publications SET state='published',provider_id=? WHERE tenant_id=? AND channel_id=? AND request_id=?")
                ->execute([$provider,$tenant,$id,$request]);
            $this->recordPublication($channel,$provider,$body,$parent,$user);
            return $provider;
        });
    }

    private function recordPublication(array $channel,string $provider,string $body,?array $parent,int $user): void
    {
        $this->ingest($channel,$parent?'published_reply':'post',[
            'id'=>$provider,'text'=>$body,'timestamp'=>gmdate(DATE_ATOM),'replied_to'=>['id'=>$parent['provider_id']??''],
            'username'=>ChannelSecurity::settings($channel)['threads_profile']['username']??'',
        ],(string)($parent['root_id']??''),$user);
    }

    public function webhook(array $payload): int
    {
        if ((string)($payload['app_id']??'')!==$this->env['THREADS_APP_ID']) return 0;
        $field=$payload['values']['field']??'';$item=$payload['values']['value']??null;
        if (!is_array($item) || !in_array($field,['replies','mentions','publish','delete'],true)) return 0;
        $target=ThreadsApi::id($payload['target_id']??'');
        $provider=ThreadsApi::id($item['id']??'');
        if ($provider===''||$target==='') return 0;
        $ownership=$field==='replies'?ThreadsApi::id($item['root_post']['id']??''):'';
        if ($field==='replies') {
            $q=$this->db->prepare("SELECT ch.* FROM channels ch JOIN threads_items p ON p.tenant_id=ch.tenant_id AND p.channel_id=ch.id
                WHERE ch.type='threads' AND ch.status='connected' AND p.provider_id=? AND p.kind='post' AND p.deleted=0 LIMIT 2");
            $q->execute([$ownership?:$target]);
        } else {
            $account=$field==='delete'?(ThreadsApi::id($item['owner']['owner_id']??'')?:$target):$target;
            $q=$this->db->prepare("SELECT * FROM channels WHERE type='threads' AND status='connected' AND external_account_id=? LIMIT 2");
            $q->execute([$account]);
        }
        $matches=$q->fetchAll(PDO::FETCH_ASSOC);
        if (count($matches)!==1) return 0;
        $channel=$matches[0];$tenant=(int)$channel['tenant_id'];$id=(int)$channel['id'];
        return $this->lock('zynko_threads_asset_'.$channel['external_account_id'],function() use($tenant,$id,$field,$provider,$item,$ownership,$target){
            $channel=$this->channel($tenant,$id);
            if ($channel['status']!=='connected') return 0;
            $scope=match($field){'replies'=>'threads_read_replies','mentions'=>'threads_manage_mentions',default=>'threads_basic'};
            try {$this->access($channel,$scope);} catch (RuntimeException $denied) {return 0;}
            if ($field==='delete') return $this->markDeleted($tenant,$id,$provider);
            if ($field==='publish') {
                // This webhook can omit the post/reply flag; use authoritative collection endpoints.
                $signal=$this->db->prepare("INSERT IGNORE INTO channel_event_receipts(channel_id,tenant_id,event_key) VALUES(?,?,?)");
                $signal->execute([$id,$tenant,hash('sha256','threads-publish:'.$provider)]);
                if (!$signal->rowCount()) return 0;
                $this->db->prepare('UPDATE channels SET last_event_at=NULL WHERE tenant_id=? AND id=?')->execute([$tenant,$id]);
                return 1;
            }
            return $this->ingest($channel,$field==='replies'?'reply':'mention',
                $item,$field==='replies'?($ownership?:$target):'');
        });
    }

    private function markDeleted(int $tenant,int $id,string $provider): int
    {
        $this->db->beginTransaction();
        try {
            $old=$this->item($tenant,$id,$provider);
            $this->db->prepare("INSERT INTO threads_items(tenant_id,channel_id,provider_id,kind,root_id,deleted)
                VALUES(?,?,?,'post',?,1) ON DUPLICATE KEY UPDATE deleted=1,body=NULL,username='',permalink=''")
                ->execute([$tenant,$id,$provider,$provider]);
            if (!empty($old['message_id'])) {
                $this->db->prepare("UPDATE messages SET body=NULL,meta_coexistence_revoked=1 WHERE tenant_id=? AND id=?")
                    ->execute([$tenant,$old['message_id']]);
            }
            $this->db->commit();return empty($old['deleted'])?1:0;
        } catch (Throwable $error) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $error;
        }
    }

    public function lifecycle(array $signed,bool $delete): string
    {
        $account=ThreadsApi::id($signed['user_id']??'');
        if ($account==='') throw new RuntimeException('Solicitud de Threads inválida.',400);
        $issued=(int)($signed['issued_at']??0);
        // All callbacks for this app-scoped identity share the asset lock with sync and publishing.
        $confirmation=hash_hmac('sha256','threads-delete:'.$account.':'.$issued,$this->env['THREADS_APP_SECRET']);
        return $this->lock('zynko_threads_asset_'.$account,function() use($account,$issued,$delete,$confirmation){
            $this->db->beginTransaction();
            try {
                if ($delete) {
                    $q=$this->db->prepare("INSERT IGNORE INTO threads_data_requests(confirmation,completed_utc) VALUES(?,UTC_TIMESTAMP())");
                    $q->execute([$confirmation]);
                    if ($q->rowCount()===0) {$this->db->commit();return $confirmation;}
                }
                $q=$this->db->prepare("SELECT * FROM channels WHERE type='threads' AND external_account_id=? FOR UPDATE");
                $q->execute([$account]);
                foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $ch) {
                    $tenant=(int)$ch['tenant_id'];$id=(int)$ch['id'];
                    $authorized=(int)(ChannelSecurity::settings($ch)['threads_authorized_at']??0);
                    if (!$delete && $issued && $authorized>$issued) continue;
                    if ($delete) $this->erase($tenant,$id);
                    $this->db->prepare("UPDATE channels SET status='disconnected',token_ciphertext=NULL,token_expires_at=NULL,
                        settings_json=JSON_REMOVE(settings_json,'$.threads_profile','$.threads_cursors','$.threads_authorized_at'),
                        display_address=NULL".($delete?",external_account_id=NULL,name='Threads'":"")."
                        WHERE tenant_id=? AND id=? AND type='threads'")->execute([$tenant,$id]);
                }
                $this->db->commit();return $confirmation;
            } catch (Throwable $error) {
                if ($this->db->inTransaction()) $this->db->rollBack();
                throw $error;
            }
        });
    }

    private function erase(int $tenant,int $id): void
    {
        $q=$this->db->prepare("SELECT id,contact_id FROM conversations WHERE tenant_id=? AND channel_id=?");
        $q->execute([$tenant,$id]);
        foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $cid=(int)$row['id'];$contact=(int)$row['contact_id'];
            // Shared realtime events include a copy of message content.
            $this->db->prepare("DELETE e FROM realtime_events e JOIN messages m
                ON e.tenant_id=m.tenant_id AND e.entity_type='message'
                AND CONVERT(e.entity_id USING utf8mb4) COLLATE utf8mb4_bin=CONVERT(CAST(m.id AS CHAR) USING utf8mb4) COLLATE utf8mb4_bin
                WHERE m.tenant_id=? AND m.conversation_id=?")->execute([$tenant,$cid]);
            $this->db->prepare("DELETE FROM realtime_events WHERE tenant_id=? AND entity_type='conversation' AND entity_id=?")
                ->execute([$tenant,(string)$cid]);
            $this->db->prepare("DELETE FROM messages WHERE tenant_id=? AND conversation_id=?")->execute([$tenant,$cid]);
            $this->db->prepare("DELETE FROM conversation_notes WHERE tenant_id=? AND conversation_id=?")->execute([$tenant,$cid]);
            $this->db->prepare("UPDATE conversations SET deleted_at=COALESCE(deleted_at,NOW()),archived_at=NOW(),unread_count=0 WHERE tenant_id=? AND id=?")
                ->execute([$tenant,$cid]);
            $this->db->prepare("DELETE FROM contact_identities WHERE tenant_id=? AND channel_id=? AND contact_id=?")
                ->execute([$tenant,$id,$contact]);
            $this->db->prepare("UPDATE contacts SET name='Threads',custom_fields=NULL,avatar_url=NULL,phone=NULL,email=NULL
                WHERE tenant_id=? AND id=? AND NOT EXISTS(SELECT 1 FROM contact_identities i WHERE i.tenant_id=? AND i.contact_id=?)")
                ->execute([$tenant,$contact,$tenant,$contact]);
            $this->db->prepare("DELETE d FROM conversation_followup_delivery d JOIN conversation_followups f
                ON f.id=d.followup_id AND f.tenant_id=d.tenant_id WHERE f.tenant_id=? AND f.conversation_id=?")->execute([$tenant,$cid]);
            foreach (['conversation_followups','nivo_attention_state','nivo_prospects','nivo_conversation_memory','nivo_learning_queue'] as $table)
                $this->db->prepare("DELETE FROM ".$table." WHERE tenant_id=? AND conversation_id=?")->execute([$tenant,$cid]);
        }
        foreach (['threads_items','threads_publications','channel_event_receipts'] as $table)
            $this->db->prepare('DELETE FROM '.$table.' WHERE tenant_id=? AND channel_id=?')->execute([$tenant,$id]);
    }

    public function deletionComplete(string $code): bool
    {
        if (!preg_match('/^[a-f0-9]{64}$/D',$code)) return false;
        $q=$this->db->prepare('SELECT 1 FROM threads_data_requests WHERE confirmation=?');
        $q->execute([$code]);return (bool)$q->fetchColumn();
    }
}
