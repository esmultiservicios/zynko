<?php

require_once __DIR__ . '/../Support/Environment.php';
require_once __DIR__.'/../Support/Plan.php';
require_once __DIR__.'/../Support/ZynkoSecrets.php';
require_once __DIR__.'/../Support/ZynkoTransport.php';
require_once __DIR__.'/../Support/InboxMessageTrace.php';
final class InboundEmailService {
    public function __construct(private PDO $pdo, private string $root) {}

    private function decrypt(?string $cipher): string {
        $env=@parse_ini_file(zynkoEnvFile($this->root),false,INI_SCANNER_RAW)?:[];
        return ZynkoSecrets::open($cipher,$env,'mail',true);
    }

    private function openImap(array $cfg): mixed
    {
        $host=trim((string)($cfg['imap_host']??''));
        $port=(int)($cfg['imap_port']??993);
        $mode=strtolower((string)($cfg['imap_secure']??'ssl'));
        $user=trim((string)($cfg['imap_username']??''));
        $pass=$this->decrypt($cfg['imap_password']??null);
        $folder=trim((string)($cfg['imap_folder']??''))?:'INBOX';
        if(!in_array($mode,['ssl','tls'],true)||!ZynkoTransport::mailHost($host)||$port<1||$port>65535||
            $user===''||$pass===''||preg_match('/[\x00-\x1f{}]/',$folder)){
            throw new RuntimeException('IMAP requiere un servidor válido, TLS y credenciales.');
        }
        $hostname=str_contains($host,':')?'['.$host.']':$host;
        // c-client verifies both the certificate chain and the peer hostname by default.
        $stream=@imap_open('{'.$hostname.':'.$port.'/imap/'.$mode.'/validate-cert}'.$folder,$user,$pass,0,1,['DISABLE_AUTHENTICATOR'=>'GSSAPI']);
        if (!$stream) {
            imap_errors();
            imap_alerts();
        }
        return $stream;
    }

    public function test(array $cfg): array {
        if(!zynkoPlanAllowsChannel(zynkoPlanContext($this->pdo,(int)($cfg['tenant_id']??0)),'email'))return ['ok'=>true,'processed'=>0,'message'=>'Recepción no incluida en la suscripción.'];
        $mode=strtoupper((string)($cfg['inbound_method']??'NONE'));
        if($mode==='NONE')return ['ok'=>false,'message'=>'Selecciona IMAP o Microsoft Graph para la recepción entrante.'];
        if($mode==='IMAP')return $this->testImap($cfg);
        if($mode==='GRAPH')return $this->testGraph($cfg);
        return ['ok'=>false,'message'=>'Método de recepción no reconocido.'];
    }

    private function testImap(array $cfg): array {
        if(!function_exists('imap_open'))return ['ok'=>false,'message'=>'La extensión PHP IMAP no está habilitada en este servidor. Actívala en cPanel / Select PHP Version antes de usar recepción IMAP.'];
        try{$stream=$this->openImap($cfg);}
        catch(RuntimeException $error){return ['ok'=>false,'message'=>$error->getMessage()];}
        if(!$stream)return ['ok'=>false,'message'=>'No se pudo verificar TLS o autenticar el buzón IMAP.'];
        $folder=trim((string)($cfg['imap_folder']??''))?:'INBOX';
        $count=imap_num_msg($stream);imap_close($stream);
        return ['ok'=>true,'message'=>'Conexión IMAP correcta. Buzón accesible ('.$count.' mensaje(s) visibles en '.$folder.').'];
    }

    private function testGraph(array $cfg): array {
        if(!function_exists('curl_init'))return ['ok'=>false,'message'=>'cURL no está disponible en PHP.'];
        $tenant=trim((string)($cfg['tenant_graph_id']??''));$client=trim((string)($cfg['client_id']??''));$secret=$this->decrypt($cfg['client_secret']??null);$user=trim((string)($cfg['graph_user']??''));
        if($tenant===''||$client===''||$secret===''||$user==='')return ['ok'=>false,'message'=>'Graph entrante requiere Tenant ID, Client ID, Client Secret y buzón.'];
        $ch=curl_init('https://login.microsoftonline.com/'.rawurlencode($tenant).'/oauth2/v2.0/token');
        curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>http_build_query(['client_id'=>$client,'client_secret'=>$secret,'scope'=>'https://graph.microsoft.com/.default','grant_type'=>'client_credentials']),CURLOPT_CONNECTTIMEOUT=>5,CURLOPT_TIMEOUT=>12]);
        $raw=curl_exec($ch);$code=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE);$err=curl_error($ch);unset($ch);
        $token=json_decode((string)$raw,true)['access_token']??'';if($code<200||$code>=300||$token==='')return ['ok'=>false,'message'=>'Graph OAuth no pudo autenticarse'.($err!==''?': '.$err:'. Revisa permisos Mail.Read de aplicación y consentimiento de administrador.')];
        $ch=curl_init('https://graph.microsoft.com/v1.0/users/'.rawurlencode($user).'/mailFolders/inbox?$select=id,displayName,totalItemCount');
        curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_HTTPHEADER=>['Authorization: Bearer '.$token,'Accept: application/json'],CURLOPT_CONNECTTIMEOUT=>5,CURLOPT_TIMEOUT=>12]);$body=curl_exec($ch);$code=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE);unset($ch);
        if($code<200||$code>=300)return ['ok'=>false,'message'=>'Graph autenticó, pero no pudo leer el buzón. Verifica Mail.Read de aplicación y acceso al usuario configurado.'];
        $box=json_decode((string)$body,true);return ['ok'=>true,'message'=>'Microsoft Graph entrante está listo. Bandeja INBOX accesible con '.(int)($box['totalItemCount']??0).' mensaje(s).'];
    }

    public function pollTenant(int $tenantId): array {
        $q=$this->pdo->prepare('SELECT * FROM correo WHERE tenant_id=? AND is_default=1 AND inbound_enabled=1 ORDER BY correo_id DESC LIMIT 1');$q->execute([$tenantId]);$cfg=$q->fetch();
        if(!$cfg)return ['ok'=>true,'processed'=>0,'message'=>'Recepción no habilitada.'];
        if(!zynkoPlanAllowsChannel(zynkoPlanContext($this->pdo,$tenantId),'email'))return ['ok'=>true,'processed'=>0,'message'=>'Recepción no incluida en la suscripción.'];
        $mode=strtoupper((string)($cfg['inbound_method']??'NONE'));
        return $mode==='IMAP'?$this->pollImap($tenantId,$cfg):($mode==='GRAPH'?$this->pollGraph($tenantId,$cfg):['ok'=>true,'processed'=>0,'message'=>'Recepción desactivada.']);
    }

    private function uuid4(): string {$d=random_bytes(16);$d[6]=chr((ord($d[6])&0x0f)|0x40);$d[8]=chr((ord($d[8])&0x3f)|0x80);return vsprintf('%s%s-%s-%s-%s-%s%s%s',str_split(bin2hex($d),4));}
    private function emailChannel(int $tenantId,string $display): int {
        $this->pdo->beginTransaction();try{
        $this->pdo->prepare("SELECT id FROM tenants WHERE id=? FOR UPDATE")->execute([$tenantId]);
        $q=$this->pdo->prepare("SELECT id FROM channels WHERE tenant_id=? AND type='email' ORDER BY id LIMIT 1");$q->execute([$tenantId]);$id=(int)$q->fetchColumn();
        zynkoPlanRequireConnection($this->pdo,$tenantId,zynkoPlanContext($this->pdo,$tenantId),'email',$id);
        if(!$id){$this->pdo->prepare("INSERT INTO channels(tenant_id,uuid,type,name,display_address,status,settings_json,last_event_at) VALUES(?,?, 'email','Correo',?,'connected','{}',NOW())")->execute([$tenantId,$this->uuid4(),$display]);$id=(int)$this->pdo->lastInsertId();}
        else $this->pdo->prepare("UPDATE channels SET status='connected',display_address=COALESCE(NULLIF(?,''),display_address),last_event_at=NOW() WHERE id=?")->execute([$display,$id]);
        $this->pdo->commit();return $id;
        }catch(Throwable $e){if($this->pdo->inTransaction())$this->pdo->rollBack();throw $e;}
    }
    /** true = inserted, false = already persisted on this channel, null = capacity deferred. */
    private function ingest(int $tenantId,int $channelId,string $externalId,string $email,string $name,string $subject,string $body,int $sentEpoch,?string $oldImapId=null): ?bool {
        $sentEpoch=InboxMessageTrace::eventEpoch($sentEpoch)??time();
        $sentAt=InboxMessageTrace::format(gmdate('Y-m-d H:i:s',$sentEpoch),InboxMessageTrace::zone($this->pdo,$tenantId));
        $externalId=mb_substr(trim($externalId),0,190);
        $legacyId=$oldImapId===null?$externalId:mb_substr($oldImapId,0,190);
        if ($externalId==='') {
            $identity=$email.'|'.$subject.'|'.$sentAt.'|'.$body;
            $legacyId='email:'.sha1($identity);
            $externalId='email:'.hash('sha256',$identity);
        }
        $this->pdo->beginTransaction();
        try {
            $this->pdo->prepare('SELECT id FROM tenants WHERE id=? FOR UPDATE')->execute([$tenantId]);
            $q=$this->pdo->prepare("SELECT 1 FROM messages m JOIN conversations c ON c.id=m.conversation_id AND c.tenant_id=m.tenant_id JOIN contacts sender ON sender.id=c.contact_id AND sender.tenant_id=c.tenant_id WHERE m.tenant_id=? AND c.channel_id=? AND m.direction='in' AND (m.external_message_id=? OR (m.external_message_id=? AND sender.email=?)) LIMIT 1");
            $q->execute([$tenantId,$channelId,$externalId,$legacyId,$email]);
            if ($q->fetchColumn()) {
                $this->pdo->commit();
                return false;
            }
            $q=$this->pdo->prepare('SELECT id FROM contacts ct WHERE tenant_id=? AND email=? AND NOT EXISTS(SELECT 1 FROM contact_identities ci WHERE ci.tenant_id=ct.tenant_id AND ci.contact_id=ct.id AND ci.channel_id<>?) ORDER BY id LIMIT 1');$q->execute([$tenantId,$email,$channelId]);$contactId=(int)$q->fetchColumn();
            if(!$contactId){$this->pdo->prepare('INSERT INTO contacts(tenant_id,uuid,name,email) VALUES(?,?,?,?)')->execute([$tenantId,$this->uuid4(),mb_substr($name?:$email,0,160),$email]);$contactId=(int)$this->pdo->lastInsertId();}
            $q=$this->pdo->prepare("SELECT id FROM conversations WHERE tenant_id=? AND channel_id=? AND contact_id=? AND status IN ('open','pending') AND archived_at IS NULL AND deleted_at IS NULL ORDER BY id DESC LIMIT 1");$q->execute([$tenantId,$channelId,$contactId]);$convId=(int)$q->fetchColumn();
            if(!$convId){try{$convId=zynkoPlanCreateChat($this->pdo,$tenantId,$channelId,$contactId,'email',$this->uuid4());}catch(OverflowException $e){$this->pdo->rollBack();return null;}}
            $message=trim(($subject!==''?'Asunto: '.$subject."\n\n":'').$body);if($message==='')$message='[Correo sin contenido de texto]';
            $this->pdo->prepare("INSERT INTO messages(tenant_id,conversation_id,uuid,external_message_id,direction,sender_type,type,body,status,sent_at) VALUES(?,?,?,?, 'in','contact','text',?,'received',?)")->execute([$tenantId,$convId,$this->uuid4(),$externalId,mb_strcut(mb_substr($message,0,50000),0,65535,'UTF-8'),$sentAt]);
            InboxMessageTrace::record($this->pdo,$tenantId,(int)$this->pdo->lastInsertId(),['timestamp'=>$sentEpoch]);
            $this->pdo->prepare('UPDATE conversations SET unread_count=unread_count+1,last_message_at=?,status=IF(status="closed","open",status) WHERE id=?')->execute([$sentAt,$convId]);
            $this->pdo->commit();
            return true;
        } catch(Throwable $e) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $e;
        }
    }

    private function pollImap(int $tenantId,array $cfg): array {
        if(!function_exists('imap_open'))return ['ok'=>false,'processed'=>0,'message'=>'La extensión PHP IMAP no está habilitada.'];
        try{$stream=$this->openImap($cfg);}
        catch(RuntimeException $error){return ['ok'=>false,'processed'=>0,'message'=>$error->getMessage()];}
        if(!$stream)return ['ok'=>false,'processed'=>0,'message'=>'No se pudo verificar TLS o autenticar el buzón IMAP.'];
        try {
            $check=imap_check($stream);
            if (!$check) throw new RuntimeException('No se pudo consultar el buzón IMAP.');
            $count=(int)$check->Nmsgs;
            if (!$count) return ['ok'=>true,'processed'=>0,'message'=>'El buzón IMAP está vacío.'];
            $status=imap_status($stream,$check->Mailbox,SA_UIDVALIDITY);
            if (!$status || empty($status->uidvalidity)) throw new RuntimeException('No se pudo verificar la identidad del buzón IMAP.');
            $channel=$this->emailChannel($tenantId,(string)($cfg['correo']??$cfg['imap_username']??''));
            $cursor=$this->pdo->prepare("SELECT JSON_UNQUOTE(JSON_EXTRACT(settings_json,'$.imap_scan_before')) FROM channels WHERE id=? AND tenant_id=?");
            $cursor->execute([$channel,$tenantId]);
            // Always include recent arrivals; rotate the second window through older unread mail.
            $newestStart=max(1,$count-9);
            $end=min($newestStart-1,(int)($cursor->fetchColumn()?:$newestStart-1));
            $start=max(1,$end-14);
            $sequence=$newestStart.':'.$count;
            if ($end>0) $sequence=$start.':'.$end.','.$sequence;
            $items=imap_fetch_overview($stream,$sequence);
            if (!is_array($items)) throw new RuntimeException('No se pudieron leer los metadatos IMAP.');
            $processed=0;
            foreach ($items as $item) {
                $uid=(int)($item->uid??0);
                if ($uid<1 || !empty($item->seen) || !empty($item->deleted)) continue;
                $addresses=imap_rfc822_parse_adrlist((string)($item->from??''),'');
                $from=$addresses[0]??null;
                $email=trim(($from->mailbox??'').'@'.($from->host??''));
                if (!filter_var($email,FILTER_VALIDATE_EMAIL) || strlen($email)>190) continue;
                $name=isset($from->personal)?imap_utf8($from->personal):$email;
                $subject=mb_substr(imap_utf8((string)($item->subject??'')),0,500);
                $rawId=trim((string)($item->message_id??''));
                $stableId=$rawId!==''?$rawId:($check->Mailbox.'|'.$status->uidvalidity.'|'.$uid);
                $externalId='imap:'.hash('sha256',$channel.'|'.$email.'|'.$stableId);
                $size=(int)($item->size??-1);
                if ($size<0 || $size>1048576) {
                    $body='[El contenido completo de este correo está disponible en el buzón original.]';
                } else {
                    $structure=imap_fetchstructure($stream,$uid,FT_UID);
                    $part=$structure->parts[0]->parts[0]??null;
                    $body=$part?imap_fetchbody($stream,$uid,'1.1',FT_UID|FT_PEEK):false;
                    if ($body===false || trim($body)==='') {
                        $part=$structure->parts[0]??$structure;
                        $body=imap_fetchbody($stream,$uid,'1',FT_UID|FT_PEEK);
                    }
                    if ($body===false || trim($body)==='') {
                        $part=$structure;
                        $body=imap_body($stream,$uid,FT_UID|FT_PEEK);
                    }
                    if ($body===false) continue;
                    if (($part->encoding??0)===3) {
                        $decoded=base64_decode($body,true);
                        if ($decoded!==false) $body=$decoded;
                    } elseif (($part->encoding??0)===4) $body=quoted_printable_decode($body);
                    $body=trim(strip_tags($body));
                }
                $sent=(int)($item->udate??0);
                $saved=$this->ingest($tenantId,$channel,$externalId,$email,$name,$subject,$body,$sent,$rawId?:null);
                if ($saved!==null) {
                    if ($saved) $processed++;
                    imap_setflag_full($stream,(string)$uid,'\Seen',ST_UID);
                }
            }
            $next=$start>1?$start-1:0;
            $this->pdo->prepare("UPDATE channels SET settings_json=JSON_SET(COALESCE(settings_json,JSON_OBJECT()),'$.imap_scan_before',?) WHERE tenant_id=? AND id=?")->execute([$next,$tenantId,$channel]);
            return ['ok'=>true,'processed'=>$processed,'message'=>'IMAP procesó '.$processed.' correo(s) nuevo(s).'];
        } finally {
            imap_close($stream);
        }
    }
    private function graphToken(array $cfg): string {
        $tenant=trim((string)$cfg['tenant_graph_id']);$client=trim((string)$cfg['client_id']);$secret=$this->decrypt($cfg['client_secret']??null);if($tenant===''||$client===''||$secret==='')return '';$ch=curl_init('https://login.microsoftonline.com/'.rawurlencode($tenant).'/oauth2/v2.0/token');curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>http_build_query(['client_id'=>$client,'client_secret'=>$secret,'scope'=>'https://graph.microsoft.com/.default','grant_type'=>'client_credentials']),CURLOPT_TIMEOUT=>15]);$raw=curl_exec($ch);unset($ch);return (string)(json_decode((string)$raw,true)['access_token']??'');
    }
    private function pollGraph(int $tenantId,array $cfg): array {
        if(!function_exists('curl_init'))return ['ok'=>false,'processed'=>0,'message'=>'cURL no disponible.'];$token=$this->graphToken($cfg);if($token==='')return ['ok'=>false,'processed'=>0,'message'=>'No se pudo obtener token de Microsoft Graph.'];$user=trim((string)$cfg['graph_user']);$url='https://graph.microsoft.com/v1.0/users/'.rawurlencode($user).'/mailFolders/inbox/messages?$top=25&$orderby=receivedDateTime%20asc&$select=id,subject,from,receivedDateTime,bodyPreview,isRead';$ch=curl_init($url);curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_HTTPHEADER=>['Authorization: Bearer '.$token,'Accept: application/json'],CURLOPT_TIMEOUT=>20]);$raw=curl_exec($ch);$code=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE);unset($ch);if($code<200||$code>=300)return ['ok'=>false,'processed'=>0,'message'=>'Microsoft Graph no pudo leer INBOX (HTTP '.$code.').'];$items=json_decode((string)$raw,true)['value']??[];$channel=$this->emailChannel($tenantId,$user);$processed=0;foreach($items as $m){$email=trim((string)($m['from']['emailAddress']['address']??''));if(!filter_var($email,FILTER_VALIDATE_EMAIL))continue;$name=trim((string)($m['from']['emailAddress']['name']??$email));$sent=(int)strtotime((string)($m['receivedDateTime']??''));if($this->ingest($tenantId,$channel,'graph:'.(string)($m['id']??''),$email,$name,(string)($m['subject']??''),(string)($m['bodyPreview']??''),$sent))$processed++;}return ['ok'=>true,'processed'=>$processed,'message'=>'Microsoft Graph procesó '.$processed.' correo(s) nuevo(s).'];
    }

}
