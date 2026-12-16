<?php
declare(strict_types=1);
$env=parse_ini_file((string)getenv('ZYNKO_ENV_FILE'),false,INI_SCANNER_RAW);
if(($env['DB_HOST']??'')!=='127.0.0.1'||!preg_match('/^zynko_inbox_[a-f0-9]{12}_lab$/D',$env['DB_DATABASE']??'')){
    http_response_code(404);exit;
}
session_start();
if($_SERVER['REQUEST_METHOD']==='GET'){
    $_SESSION['qa_widget_messages']=[['id'=>1,'direction'=>'out','sender_type'=>'bot','body'=>'Respuesta anterior']];
    unset($_SESSION['qa_widget_reply'],$_SESSION['qa_widget_polls']);
    echo '<!doctype html><meta charset="UTF-8"><div><script src="nivo-widget.js" data-zynko-key="qa-private" data-zynko-session-endpoint="_qa_nivo_presence.php"></script></div>';
    exit;
}
header('Content-Type: application/json');
$messages=&$_SESSION['qa_widget_messages'];
$action=$_POST['action']??'';
if($action==='send'){
    $body=(string)($_POST['body']??'');
    $messages[]=['id'=>count($messages)+1,'direction'=>'in','sender_type'=>'contact','body'=>$body];
    $reply=['id'=>count($messages)+1,'direction'=>'out','sender_type'=>'bot','body'=>'Respuesta nueva para '.$body];
    if($body==='inmediata')$messages[]=$reply;
    elseif($body==='diferida'){$_SESSION['qa_widget_reply']=$reply;$_SESSION['qa_widget_polls']=0;}
}
if($action==='messages'&&isset($_SESSION['qa_widget_reply'])){
    if(++$_SESSION['qa_widget_polls']===2){$messages[]=$_SESSION['qa_widget_reply'];unset($_SESSION['qa_widget_reply']);}
}
echo json_encode(['ok'=>true,'data'=>['conversation_id'=>1,'messages'=>$messages,
    'widget'=>['enabled'=>true,'display_mode'=>'open','experience'=>['delivery_status'=>true,'offline_send_guard'=>false,'typing_delay_ms'=>1,'sound_human_reply'=>false]]]],JSON_THROW_ON_ERROR);
