<?php
final class OmniIdentity
{
    public static function personal(string $name):string
    {
        $name=trim($name);
        return preg_match('/^[\pL\pM][\pL\pM .’\'-]{0,79}$/uD',$name)&&!preg_match('/^(?:bsuid|contacto|contact|visitante|visitor|usuario|user|psid)\b/iu',$name)?$name:'';
    }

    public static function label(string $type,string $name):string
    {
        if(!in_array($type,['messenger','instagram','telegram','threads'],true)||($name!==''&&!ctype_digit($name)))return $name;
        $prefix=function_exists('zynkoUiText')?zynkoUiText('Contacto'):'Contacto';
        return $prefix.' · '.ucfirst($type).($name!==''?' …'.substr($name,-4):'');
    }

    public static function find(PDO $db,int $tid,int $cid):array
    {
        $q=$db->prepare('SELECT i.id,i.external_id,i.profile_json,i.contact_id,i.channel_id,ch.type FROM conversations c
            JOIN contact_identities i ON i.tenant_id=c.tenant_id AND i.channel_id=c.channel_id AND i.contact_id=c.contact_id
            JOIN channels ch ON ch.id=c.channel_id AND ch.tenant_id=c.tenant_id
            WHERE c.tenant_id=? AND c.id=? AND c.deleted_at IS NULL AND c.api_only=0 ORDER BY i.id LIMIT 1');
        $q->execute([$tid,$cid]);
        return $q->fetch(PDO::FETCH_ASSOC)?:[];
    }

    public static function refresh(PDO $db,int $tid,int $cid,array $env,?callable $lookup=null):bool
    {
        $identity=self::find($db,$tid,$cid);
        $type=$identity['type']??'';
        if(!in_array($type,['messenger','instagram'],true)||!ctype_digit($identity['external_id'])
            ||!zynkoPlanAllowsChannel(zynkoPlanContext($db,$tid),$type))return false;
        $consent=$db->prepare("SELECT 1 FROM messages
            WHERE tenant_id=? AND conversation_id=? AND direction='in' AND sender_type='contact'
            AND meta_coexistence_revoked=0 LIMIT 1");
        $consent->execute([$tid,$cid]);
        if(!$consent->fetchColumn())return false;
        $q=$db->prepare("SELECT * FROM channels WHERE tenant_id=? AND id=? AND type=? AND status='connected'");
        $q->execute([$tid,$identity['channel_id'],$type]);$ch=$q->fetch();
        if(!$ch)return false;
        $args=[$tid,$identity['id']];
        $q=$db->prepare("UPDATE contact_identities SET profile_json=JSON_SET(COALESCE(profile_json,JSON_OBJECT()),'$.retry_epoch',UNIX_TIMESTAMP()+900)
            WHERE tenant_id=? AND id=? AND COALESCE(CAST(JSON_UNQUOTE(JSON_EXTRACT(profile_json,'$.retry_epoch')) AS UNSIGNED),0)<=UNIX_TIMESTAMP()");
        $q->execute($args);
        if(!$q->rowCount())return false;
        $id=$identity['external_id'];
        try{
            if(!$lookup){
                require_once __DIR__.'/../Support/MetaGraph.php';
                $token=ChannelSecurity::secret((string)$ch['token_ciphertext'],$env);
                if($token==='')return false;
                $fields=$type==='instagram'?'id,name,username,profile_pic':'id,first_name,last_name,profile_pic';
                $lookup=fn($scopedId)=>zynkoMetaGraph($env)($scopedId,['fields'=>$fields],$token);
            }
            $profile=$lookup($id);
        }catch(RuntimeException $e){return false;}
        if((string)($profile['id']??'')!==$id)return false;
        $name=mb_substr(trim($type==='instagram'?(string)($profile['name']??''):($profile['first_name']??'').' '.($profile['last_name']??'')),0,120);
        $username=$type==='instagram'?trim((string)($profile['username']??'')):'';
        if(!preg_match('/^[A-Za-z0-9._]{1,30}$/D',$username))$username='';
        $label=$name!==''?$name:($username!==''?'@'.$username:'');
        $photo=(string)($profile['profile_pic']??'');
        if(!ChannelSecurity::metaMediaUrl($photo))$photo='';
        if($label===''&&$photo==='')return false;
        $db->beginTransaction();
        try{
            $q=$db->prepare("SELECT name,custom_fields FROM contacts WHERE tenant_id=? AND id=? FOR UPDATE");
            $q->execute([$tid,$identity['contact_id']]);$contact=$q->fetch();
            $old=json_decode($identity['profile_json']?:'{}',true);
            if($contact&&$label!==''&&in_array($contact['name'],[$id,'',$old['provider_name']??null],true)
                &&empty(json_decode($contact['custom_fields']?:'{}',true)['agent_named'])){
                $db->prepare('UPDATE contacts SET name=? WHERE tenant_id=? AND id=?')->execute([$label,$tid,$identity['contact_id']]);
            }
            $db->prepare("UPDATE contact_identities SET profile_json=JSON_SET(COALESCE(profile_json,JSON_OBJECT()),'$.provider_name',?,'$.username',?,'$.photo',?,'$.photo_until',UNIX_TIMESTAMP()+86400,'$.retry_epoch',UNIX_TIMESTAMP()+86400) WHERE tenant_id=? AND id=?")
                ->execute([$label?:($old['provider_name']??''),$username?:($old['username']??''),$photo,...$args]);
            $db->commit();return true;
        }catch(Throwable $e){$db->rollBack();throw $e;}
    }
}
