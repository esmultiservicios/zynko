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
        if(($identity['type']??'')!=='messenger'||!ctype_digit($identity['external_id'])||!zynkoPlanAllowsChannel(zynkoPlanContext($db,$tid),'messenger'))return false;
        $q=$db->prepare("SELECT * FROM channels WHERE tenant_id=? AND id=? AND type='messenger' AND status='connected'");
        $q->execute([$tid,$identity['channel_id']]);$ch=$q->fetch();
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
                $lookup=fn($psid)=>zynkoMetaGraph($env)($psid,['fields'=>'first_name,last_name,profile_pic'],$token);
            }
            $profile=$lookup($id);
        }catch(RuntimeException $e){return false;}
        if((string)($profile['id']??'')!==$id)return false;
        $name=mb_substr(trim(($profile['first_name']??'').' '.($profile['last_name']??'')),0,120);
        $photo=(string)($profile['profile_pic']??'');
        if(!ChannelSecurity::metaMediaUrl($photo))$photo='';
        if($name===''&&$photo==='')return false;
        $db->beginTransaction();
        try{
            $q=$db->prepare("SELECT name,custom_fields FROM contacts WHERE tenant_id=? AND id=? FOR UPDATE");
            $q->execute([$tid,$identity['contact_id']]);$contact=$q->fetch();
            $old=json_decode($identity['profile_json']?:'{}',true);
            if($contact&&$name!==''&&in_array($contact['name'],[$id,'',$old['provider_name']??null],true)
                &&empty(json_decode($contact['custom_fields']?:'{}',true)['agent_named'])){
                $db->prepare('UPDATE contacts SET name=? WHERE tenant_id=? AND id=?')->execute([$name,$tid,$identity['contact_id']]);
            }
            $db->prepare("UPDATE contact_identities SET profile_json=JSON_SET(COALESCE(profile_json,JSON_OBJECT()),'$.provider_name',?,'$.photo',?,'$.photo_until',UNIX_TIMESTAMP()+86400,'$.retry_epoch',UNIX_TIMESTAMP()+86400) WHERE tenant_id=? AND id=?")
                ->execute([$name,$photo,...$args]);
            $db->commit();return true;
        }catch(Throwable $e){$db->rollBack();throw $e;}
    }
}
