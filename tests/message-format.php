<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit;
require_once 'app/Support/MessageFormat.php';
require_once 'app/Services/ChannelTemplateComponents.php';
function same(string $actual,string $expected):void{
    if($actual!==$expected)throw new LogicException('Unexpected message conversion at line '.debug_backtrace()[0]['line']);
}
$sample="**Hola** *Omar* _bien_ ~~ahora~~ 😊\n- uno\n1. dos\n> cita\n`a*b`";
same(MessageFormat::encode($sample,'whatsapp'),"*Hola* *Omar* _bien_ ~ahora~ 😊\n- uno\n1. dos\n> cita\n`a*b`");
foreach(['messenger','instagram','telegram'] as $channel)same(MessageFormat::encode($sample,$channel),"Hola Omar bien ahora 😊\n• uno\n1. dos\n> cita\na*b");
same(MessageFormat::html('2*3*4 5 * 6 \\*literal\\* <p>'),'2*3*4 5 * 6 *literal* &lt;p&gt;');
same(MessageFormat::html('`**code**` **sí**'),'<code>**code**</code> <strong>sí</strong>');
same(ChannelTemplateComponents::build('**Hola** {{1}}',['QA'])[0]['text'],'*Hola* {{1}}');
echo "OK channel formatting, math, escapes, markup, code, template\n";

if(getenv('ZYNKO_ENV_FILE')&&is_file('storage/installed.lock')&&basename(getcwd())==='app-copy'){
    require_once 'app/Support/DeploymentHealth.php';
    require_once 'app/Services/ChannelProviderGateway.php';
    require_once 'app/Services/ChannelWebhookEvents.php';
    $env=parse_ini_file(getenv('ZYNKO_ENV_FILE'),false,INI_SCANNER_RAW);
    if($env['DB_HOST']!=='127.0.0.1'||!preg_match('/^zynko_inbox_[a-f0-9]{12}_lab$/D',$env['DB_DATABASE'])
        ||!str_contains(file_get_contents('app/Services/ChannelProviderGateway.php'),"'qa'=>\$payload"))exit(2);
    $db=ZynkoDeploymentHealth::database($env);
    $gateway=new ChannelProviderGateway($db,getcwd());
    $send=new ReflectionMethod($gateway,'sendPart');
    foreach(['whatsapp','messenger','telegram','instagram'] as $type){
        $ch=['id'=>1,'tenant_id'=>1,'external_phone_id'=>'100000002','type'=>$type,'adapt_text'=>true,'token_ciphertext'=>ChannelSecurity::encrypt('qa-placeholder',$env)];
        $out=$send->invoke($gateway,$ch,[],'meta_cloud','15555550102','😊 **QA** _hola_',null)['qa'];
        if($type==='whatsapp'){
            same($out['text']['body'],'😊 *QA* _hola_');
            $event=ChannelWebhookEvents::whatsapp(['id'=>'wamid.qa','type'=>'text','text'=>$out['text']],'15555550102','QA');
            same(MessageFormat::html($event['text']),'😊 <strong>QA</strong> <em>hola</em>');
        }elseif($type==='telegram'){
            same($out['text'],'😊 QA hola');
            same((string)$out['entities'][0]['offset'],'3');
        }else{
            same($out['message']['text'],'😊 QA hola');
            $out['message']['mid']='qa';
            $events=ChannelWebhookEvents::meta(['object'=>$type==='messenger'?'page':'instagram','entry'=>[['id'=>'100000002','messaging'=>[['sender'=>['id'=>'123'],'message'=>$out['message']]]]]]);
            same($events[0]['events'][0]['text'],'😊 QA hola');
        }
    }
    echo "OK local provider payloads and synthetic incoming events\n";
}
