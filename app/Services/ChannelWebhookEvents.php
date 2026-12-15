<?php
declare(strict_types=1);
require_once __DIR__.'/../Support/ChannelSecurity.php';
require_once __DIR__.'/../Support/InboxLocation.php';

/** Normalize provider events without assigning a tenant from an untrusted URL. */
final class ChannelWebhookEvents
{
    /** Each batch has an asset id and independent events; history never triggers automation. */
    public static function meta(array $payload): array
    {
        $out=[];$object=(string)($payload['object']??'');
        foreach(($payload['entry']??[]) as $e){
            if(!is_array($e))continue;$account=(string)($e['id']??'');
            if(in_array($object,['page','instagram'],true)){
                $type=$object==='page'?'messenger':'instagram';$events=[];
                $envelope=[];
                foreach(['messaging','standby'] as $stream){
                    foreach((array)($e[$stream]??[]) as $event){
                        if(is_array($event))$envelope[]=[$event,$stream==='standby'];
                    }
                }
                foreach($envelope as [$m,$passive]){
                    if($type==='messenger'){
                        foreach(['pass_thread_control','take_thread_control','request_thread_control'] as $handover){
                            if(isset($m[$handover]))$events[]=['kind'=>'handover','handover'=>$handover];
                        }
                    }
                    $msg=$m['message']??[];$echo=!empty($msg['is_echo']);$from=(string)($m[$echo?'recipient':'sender']['id']??'');
                    $seconds=intdiv((int)($m['timestamp']??0),1000);
                    if($type==='messenger'&&isset($m['postback'])){
                        $post=$m['postback'];
                        $title=trim((string)($post['title']??''));
                        $key=$post['mid']??($seconds?'pb:'.hash('sha256',json_encode([$from,$m['timestamp'],$post],JSON_THROW_ON_ERROR)):'');
                        if($title===''&&!empty($post['payload']))$title='[Postback]';
                        if($title!=='')$events[]=self::message($from,$title,(string)$key,'',false,[],$seconds,'postback')+['passive'=>$passive||$title==='[Postback]'];
                    }
                    if(isset($msg['mid'])){$text=(string)($msg['text']??'');$media=[];foreach($msg['attachments']??[] as $a){$f=['provider_type'=>(string)($a['type']??'attachment'),'name'=>(string)($a['type']??'Adjunto')];$url=(string)($a['payload']['url']??'');if(ChannelSecurity::metaMediaUrl($url))$f['source_url']=$url;$media[]=$f;}if($text===''&&$media)$text='['.implode(', ',array_column($media,'name')).']';if($text!=='')$events[]=self::message($from,$text,(string)$msg['mid'],'',$echo,$media,$seconds)+['passive'=>$passive,'reply_to'=>(string)($msg['reply_to']['mid']??'')];}
                    foreach(($m['delivery']['mids']??[]) as $id)$events[]=['kind'=>'status','external'=>(string)$id,'status'=>'delivered','timestamp'=>$seconds,'from'=>(string)($m['sender']['id']??'')];if(!empty($m['read']['mid']))$events[]=['kind'=>'status','external'=>(string)$m['read']['mid'],'status'=>'read','timestamp'=>$seconds,'from'=>(string)($m['sender']['id']??'')];if(!empty($m['read']['watermark']))$events[]=['kind'=>'watermark','status'=>'read','timestamp'=>$seconds,'from'=>(string)($m['sender']['id']??''),'watermark'=>(int)$m['read']['watermark']];
                }
                foreach($e['changes']??[] as $c){$v=$c['value']??[];if(in_array($c['field']??'',['comments','feed'],true)&&!empty($v['id'])){$from=(string)($v['from']['id']??$v['sender_id']??'');$text=(string)($v['message']??$v['text']??'');if($from!==''&&$text!=='')$events[]=['kind'=>'comment','from'=>$from,'text'=>$text,'external'=>(string)$v['id'],'name'=>(string)($v['from']['username']??$v['from']['name']??'')];}}
                $out[]=['type'=>$type,'asset'=>$account,'account'=>'','events'=>$events];continue;
            }
            if($object!=='whatsapp_business_account')continue;
            foreach($e['changes']??[] as $c){if(!is_array($c))continue;$v=$c['value']??[];$field=(string)($c['field']??'');$phone=(string)($v['metadata']['phone_number_id']??'');if($field==='message_template_status_update'){if($account!==''&&!empty($v['message_template_id']))$out[]=['type'=>'whatsapp_template','asset'=>'','account'=>$account,'events'=>[['kind'=>'template_status','external'=>(string)$v['message_template_id'],'name'=>(string)($v['message_template_name']??''),'language'=>(string)($v['message_template_language']??''),'status'=>(string)($v['event']??'')]]];continue;}if($phone==='')continue;$events=[];
                if($field==='messages'||$field==='smb_message_echoes'){
                    $echo=$field==='smb_message_echoes';$names=[];$handles=[];foreach($v['contacts']??[] as $p){
                        $key=self::peer((string)($p['wa_id']??''),(string)($p['user_id']??''));
                        if($key!=='')$handles[$key]=(string)($p['profile']['username']??$p['username']??'');
                        if($key!=='')$names[$key]=(string)($p['profile']['name']??$p['profile']['username']??$p['username']??'');
                    }
                    foreach(($echo?($v['message_echoes']??$v['messages']??[]):($v['messages']??[])) as $m){
                        if(!is_array($m))continue;
                        $peer=(string)($m[$echo?'to':'from']??'');
                        $from=self::peer($peer,(string)($m[$echo?'to_user_id':'from_user_id']??''));
                        $ev=self::whatsapp($m,$from,$names[$from]??(string)($m['username']??''),$echo);
                        if($ev)$ev['username']=$handles[$from]??(string)($m['username']??'');
                        if($ev)$ev['bsuid']=self::peer('',(string)($m[$echo?'to_user_id':'from_user_id']??''));
                        $events[]=$ev?:['kind'=>(int)($m['errors'][0]['code']??0)===131060?'coexistence_unsupported':'unsupported'];
                    }
                    if(!$echo)foreach($v['statuses']??[] as $st){$state=(string)($st['status']??'');if(in_array($state,['sent','delivered','read','failed'],true))$events[]=['kind'=>'status','external'=>(string)($st['id']??''),'status'=>$state,'from'=>(string)($st['recipient_id']??''),'error_code'=>(int)($st['errors'][0]['code']??0),'timestamp'=>(int)($st['timestamp']??0)];}
                }elseif($field==='history'){
                    foreach($v['history']??[] as $h){
                        foreach($h['errors']??[] as $error){
                            if((int)($error['code']??0)===2593109)$events[]=['kind'=>'coexistence_history_declined'];
                        }
                        foreach($h['threads']??[] as $thread){
                            $context=$thread['context']??[];
                            $business=preg_replace('/\D/','',(string)($v['metadata']['display_phone_number']??''));
                            foreach($thread['messages']??[] as $m){
                                $sender=preg_replace('/\D/','',(string)($m['from']??''));
                                $echo=$business!==''&&$sender===$business;
                                $contact=self::peer((string)($thread['id']??$context['wa_id']??''),
                                    (string)($context['user_id']??$m[$echo?'to_user_id':'from_user_id']??''));
                                $ev=self::whatsapp($m,$contact,(string)($context['username']??''),$echo);
                                if($ev){$ev['historical']=true;$ev['bsuid']=self::peer('',(string)($context['user_id']??$m[$echo?'to_user_id':'from_user_id']??''));$events[]=$ev;}
                            }
                        }
                        $metadata=$h['metadata']??[];
                        if(is_int($metadata['progress']??null)&&$metadata['progress']>=0&&$metadata['progress']<=100
                            && in_array($metadata['phase']??null,[0,1,2],true)&&is_int($metadata['chunk_order']??null)){
                            $events[]=['kind'=>'coexistence_progress','phase'=>$metadata['phase'],
                                'chunk'=>$metadata['chunk_order'],'progress'=>$metadata['progress']];
                        }
                    }
                }elseif($field==='smb_app_state_sync'){
                    // Only explicitly shared contacts; unknown event shapes are deliberately ignored.
                    foreach($v['state_sync']??[] as $st){
                        $action=$st['action']??'';
                        if(($st['type']??'')!=='contact'||!in_array($action,['add','remove'],true))continue;
                        $p=$st['contact']??[];
                        $id=self::peer((string)($p['phone_number']??$p['wa_id']??''),(string)($p['user_id']??''));
                        if($id!=='')$events[]=['kind'=>'contact','from'=>$id,'bsuid'=>self::peer('',(string)($p['user_id']??'')),
                            'name'=>(string)($p['full_name']??$p['first_name']??$p['username']??''),
                            'username'=>(string)($p['username']??''),'contact_action'=>$action,
                            'timestamp'=>(int)($st['metadata']['timestamp']??0)];
                    }
                }
                if(!$events&&!in_array($field,['messages','smb_message_echoes','history','smb_app_state_sync'],true))$events[]=['kind'=>'unsupported'];
                $out[]=['type'=>'whatsapp','asset'=>$phone,'account'=>$account,'topic'=>$field,'events'=>$events];
            }
        }
        return $out;
    }
    /** Account-level events may arrive without metadata.phone_number_id. */
    public static function coexistenceLifecycle(array $payload): array
    {
        if (($payload['object'] ?? '') !== 'whatsapp_business_account') return [];
        $out = [];
        foreach ($payload['entry'] ?? [] as $entry) {
            $account = (string)($entry['id'] ?? '');
            $time = (int)($entry['time'] ?? 0);
            if ($time <= 0 || $time > time()+300 || !preg_match('/^[0-9]{5,30}$/D', $account)) continue;
            foreach ($entry['changes'] ?? [] as $change) {
                if (($change['field'] ?? '') !== 'account_update') continue;
                $value = $change['value'] ?? [];
                $event = (string)($value['event'] ?? '');
                if (!in_array($event, ['PARTNER_REMOVED','ACCOUNT_OFFBOARDED','ACCOUNT_RECONNECTED'], true)) continue;
                $info = $value['disconnection_info'] ?? [];
                $reason = (string)($info['reason'] ?? '');
                $initiator = (string)($info['initiated_by'] ?? '');
                $waba=(string)($value['waba_info']['waba_id']??$account);
                if(!preg_match('/^[0-9]{5,30}$/D',$waba))continue;
                $out[] = ['account'=>$waba,'topic'=>'account_update','events'=>[[
                    'event'=>$event,'time'=>$time,
                    'reason'=>preg_match('/^[A-Z0-9_]{1,100}$/D',$reason)?$reason:'',
                    'initiated_by'=>in_array($initiator,['SYSTEM','USER'],true)?$initiator:'',
                ]]];
            }
        }
        return $out;
    }
    private static function peer(string $phone, string $bsuid): string
    {
        if (preg_match('/^\+?[0-9]{5,20}$/D',$phone)) return ltrim($phone,'+');
        return preg_match('/^[A-Za-z0-9._:-]{1,180}$/D',$bsuid) ? 'bsuid:'.$bsuid : '';
    }
    public static function whatsapp(array $m,string $from,string $name,bool $echo=false): ?array
    {
        $type=(string)($m['type']??'text');$text='';$media=[];$location=null;
        if(in_array($type,['edit','revoke'],true)){
            $target=(string)($m[$type]['original_message_id']??'');
            $stamp=(int)($m['timestamp']??0);
            if(!str_starts_with($target,'wamid.')||strlen($target)>190||$from===''||$stamp<=0||$stamp>time()+300)return null;
            $content=$m['edit']['message']??[];
            if($type==='edit'){
                $value=$content[$content['type']??'']??[];
                $text=$value['body']??$value['caption']??null;
                if(!is_string($text))return null;
            }
            return ['kind'=>'coexistence_mutation','target'=>$target,'from'=>$from,'echo'=>$echo,
                'change'=>$type,'text'=>$text,'timestamp'=>$stamp];
        }
        if($type==='text')$text=(string)($m['text']['body']??'');
        elseif($type==='button')$text=(string)($m['button']['text']??$m['button']['payload']??'');
        elseif($type==='interactive'){$i=$m['interactive']??[];$text=(string)($i['button_reply']['title']??$i['list_reply']['title']??$i['button_reply']['id']??$i['list_reply']['id']??'[Respuesta interactiva]');}
        elseif(in_array($type,['image','audio','video','document','sticker'],true)){$p=$m[$type]??[];$text=(string)($p['caption']??'');$media[]=['provider_type'=>$type,'provider_id'=>(string)($p['id']??''),'name'=>(string)($p['filename']??$type),'mime'=>(string)($p['mime_type']??'')];if($text==='')$text='['.$type.']';}
        elseif($type==='location'){
            $location=InboxLocation::fixed($m['location']??null);
            $text='[Ubicación compartida]';
        }
        elseif($type==='live_location'||($type==='unsupported'&&($m['unsupported']['type']??null)==='live_location')){
            $type='live_location';
            $text='[Ubicación en tiempo real]';
        }
        elseif($type==='unsupported'&&($m['unsupported']['type']??null)==='location'){
            $type='location_unsupported';
            $text='[Ubicación no compatible]';
        }
        elseif($type==='contacts')$text='[Contacto compartido]';
        elseif($type==='media_placeholder')$text='[Adjunto histórico no disponible]';
        elseif($type==='reaction'){
            if(!is_array($m['reaction']??null)||!is_string($m['reaction']['emoji']??null))return null;
            $text='[Reacción] '.mb_substr($m['reaction']['emoji'],0,32);
        }
        elseif($type==='unsupported'||$type==='system'||$type==='unknown')return null;
        else $text='['.$type.']';
        if($from===''||trim($text)===''||empty($m['id']))return null;
        $event=self::message($from,$text,(string)$m['id'],$name,$echo,$media,(int)($m['timestamp']??0),$type);$event['reply_to']=(string)($m['context']['id']??'');
        if($type==='reaction'){
            $target=(string)($m['reaction']['message_id']??'');
            $event['reply_to']=strlen($target)<=512?$target:'';
            $event['passive']=true;
        }
        if($location!==null)$event['location']=$location;
        return $event;
    }
    public static function message(string $from,string $text,string $external,string $name='',bool $echo=false,array $media=[],int $timestamp=0,string $type='text'): array
    {return ['kind'=>'message','from'=>$from,'text'=>$text,'external'=>$external,'name'=>$name,'echo'=>$echo,'media'=>$media,'timestamp'=>$timestamp,'message_type'=>$type];}
}
