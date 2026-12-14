<?php
final class MessengerLink
{
    private const SCOPES=['pages_messaging','pages_manage_metadata','pages_show_list','pages_read_engagement'];
    private const FIELDS=['messages','message_echoes','messaging_postbacks','message_deliveries','message_reads'];

    public static function ready(array $cfg):bool
    {
        return ($cfg['META_MESSENGER_LOGIN_ENABLED']??'')==='1'&&ctype_digit((string)($cfg['META_APP_ID']??''))
            &&!empty($cfg['META_APP_SECRET'])&&preg_match('~^https://[a-z0-9.-]+(?::[0-9]+)?/?$~iD',$cfg['APP_URL']??'');
    }
    private static function redirect(array $cfg):string
    {
        return rtrim($cfg['APP_URL'],'/').'/?action=messenger_callback';
    }
    public static function begin(array $cfg,array $owner,int $channel):string
    {
        $state=bin2hex(random_bytes(32));
        $_SESSION['messenger_link']=['owner'=>$owner,'state'=>$state,'until'=>time()+600,'channel'=>$channel];
        return 'https://www.facebook.com/'.ChannelSecurity::version($cfg,'v27.0').'/dialog/oauth?'.http_build_query([
            'client_id'=>$cfg['META_APP_ID'],'redirect_uri'=>self::redirect($cfg),'state'=>$state,
            'response_type'=>'code','scope'=>implode(',',self::SCOPES)
        ],'','&',PHP_QUERY_RFC3986);
    }
    private static function take(array $owner):array
    {
        $flow=$_SESSION['messenger_link']??[];unset($_SESSION['messenger_link']);
        if(($flow['owner']??null)!==$owner||$flow['until']<=time())throw new RuntimeException();
        return $flow;
    }
    public static function callback(callable $graph,array $cfg,array $owner,array $input):void
    {
        $flow=self::take($owner);
        if(empty($flow['state'])||!hash_equals($flow['state'],(string)($input['state']??''))||empty($input['code'])||isset($input['error']))throw new RuntimeException();
        $auth=['client_id'=>$cfg['META_APP_ID'],'client_secret'=>$cfg['META_APP_SECRET']];
        $short=$graph('oauth/access_token',$auth+['redirect_uri'=>self::redirect($cfg),'code'=>$input['code']]);
        if(empty($short['access_token']))throw new RuntimeException();
        $long=$graph('oauth/access_token',$auth+['grant_type'=>'fb_exchange_token','fb_exchange_token'=>$short['access_token']]);
        $token=$long['access_token']??'';
        if(!$token)throw new RuntimeException();
        $pages=[];$query=['fields'=>'id,name,access_token,tasks','limit'=>100,'appsecret_proof'=>hash_hmac('sha256',$token,$cfg['META_APP_SECRET'])];
        for($i=0;$i<10;$i++){
            $batch=$graph('me/accounts',$query,$token);
            foreach($batch['data']??[] as $page){
                if(empty($page['access_token'])||!ctype_digit((string)$page['id']))continue;
                $pages[$page['id']]=['name'=>$page['name'],'token'=>ChannelSecurity::encrypt($page['access_token'],$cfg)];
            }
            if(empty($batch['paging']['next'])||empty($batch['paging']['cursors']['after']))break;
            $query['after']=$batch['paging']['cursors']['after'];
        }
        if(!$pages)throw new RuntimeException();
        unset($flow['state']);
        $_SESSION['messenger_link']=$flow+['pages'=>$pages];
    }
    public static function connect(PDO $db,callable $graph,array $cfg,array $owner,string $id):int
    {
        $flow=self::take($owner);$tenant=$owner[0];
        if(!ctype_digit($id)||empty($flow['pages'][$id]))throw new RuntimeException();
        $page=$flow['pages'][$id];$token=ChannelSecurity::secret($page['token'],$cfg);
        if(!$token)throw new RuntimeException();
        $proof=['appsecret_proof'=>hash_hmac('sha256',$token,$cfg['META_APP_SECRET'])];
        $check=$graph('debug_token',['input_token'=>$token],$cfg['META_APP_ID'].'|'.$cfg['META_APP_SECRET'])['data']??[];
        if(empty($check['is_valid'])||(string)$check['app_id']!==$cfg['META_APP_ID']||array_diff(['pages_messaging','pages_manage_metadata'],$check['scopes']??[])
            ||(string)($graph('me',$proof+['fields'=>'id'],$token)['id']??'')!==$id)throw new RuntimeException();
        $expiry=array_filter([(int)($check['expires_at']??0),(int)($check['data_access_expires_at']??0)]);
        if($expiry&&min($expiry)<=time())throw new RuntimeException();
        if(!zynkoChannelCatalogAvailable($db,'messenger'))throw new RuntimeException();
        $db->beginTransaction();
        $held=false;
        try{
            $db->prepare('SELECT id FROM tenants WHERE id=? FOR UPDATE')->execute([$tenant]);
            $held=(bool)$db->query("SELECT GET_LOCK('zynko_channel_assets',10)")->fetchColumn();
            if(!$held)throw new RuntimeException();
            $q=$db->prepare("SELECT * FROM channels WHERE type='messenger' AND (external_account_id=? OR external_phone_id=?) FOR UPDATE");
            $q->execute([$id,$id]);$rows=$q->fetchAll();$row=$rows[0]??null;
            $channel=(int)($row['id']??0);
            if(count($rows)>1||$channel!==$flow['channel']||($row&&((int)$row['tenant_id']!==$tenant||ChannelSecurity::asset($row)!==$id)))throw new RuntimeException();
            zynkoPlanRequireConnection($db,$tenant,zynkoPlanContext($db,$tenant),'messenger',$channel);
            $settings=$row?ChannelSecurity::settings($row):['attention_mode'=>'human'];
            if(!empty($settings['meta_app_secret_ciphertext'])&&!hash_equals(ChannelSecurity::metaSecret($row,$cfg),$cfg['META_APP_SECRET']))throw new RuntimeException();
            if(empty($graph($id.'/subscribed_apps',$proof,$token,'POST',['subscribed_fields'=>self::FIELDS])['success']))throw new RuntimeException();
            $verified=false;
            foreach($graph($id.'/subscribed_apps',$proof+['fields'=>'id,subscribed_fields'],$token)['data']??[] as $app){
                if((string)$app['id']===$cfg['META_APP_ID']&&!array_diff(self::FIELDS,$app['subscribed_fields']??[]))$verified=true;
            }
            if(!$verified)throw new RuntimeException();
            $settings['meta_app_id']=$cfg['META_APP_ID'];$settings['webhook_subscribed']=true;
            $params=[$page['token'],$expiry?date('Y-m-d H:i:s',min($expiry)):null,json_encode($settings,JSON_THROW_ON_ERROR)];
            if($row){
                $db->prepare("UPDATE channels SET token_ciphertext=?,token_expires_at=?,settings_json=?,status='connected' WHERE tenant_id=? AND id=?")->execute([...$params,$tenant,$channel]);
            }else{
                $db->prepare("INSERT INTO channels(token_ciphertext,token_expires_at,settings_json,tenant_id,uuid,type,name,external_account_id,status) VALUES(?,?,?,?,?,'messenger',?,?,'connected')")
                   ->execute([...$params,$tenant,uuid4(),mb_substr($page['name'],0,120),$id]);
                $channel=(int)$db->lastInsertId();
            }
            $db->commit();return $channel;
        }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
        finally{if($held)$db->query("SELECT RELEASE_LOCK('zynko_channel_assets')");}
    }
}
