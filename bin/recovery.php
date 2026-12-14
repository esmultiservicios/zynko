<?php
declare(strict_types=1);

if(PHP_SAPI!=='cli'){http_response_code(404);exit(2);}
$root=dirname(__DIR__);
require_once $root.'/app/Support/RecoveryMode.php';
require_once $root.'/app/Support/DeploymentWriterGate.php';
require_once $root.'/app/Support/Environment.php';
require_once $root.'/app/Support/DeploymentHealth.php';
require_once $root.'/app/Support/DeploymentMigrations.php';
require_once $root.'/app/Support/ChannelSecurity.php';

$mode=$argv[1]??'';
if(!in_array($mode,['hold','check','resume'],true)||($mode==='resume'&&($argv[2]??'')!=='--validated-restore')){
    fwrite(STDERR,"Uso: php bin/recovery.php hold|check|resume --validated-restore\n");
    exit(2);
}
$path=$root.'/'.ZynkoRecoveryMode::MARKER;
$lockPath=$root.'/'.ZynkoDeploymentWriterGate::LOCK;
$handle=is_link($lockPath)?false:@fopen($lockPath,'c+');
if(!$handle||!flock($handle,LOCK_EX|LOCK_NB)){
    fwrite(STDERR,"Detén los escritores de ZYNKO y vuelve a comprobar.\n");
    exit(2);
}
try {
    if($mode==='hold'){
        if(is_link($path))throw new RuntimeException('marker');
        if(!ZynkoRecoveryMode::active($root)){
            $marker=fopen($path,'x');
            if(!$marker)throw new RuntimeException('marker');
            fclose($marker);
            chmod($path,0600);
        }
        echo "recovery=quarantined\n";
        exit(0);
    }
    if(!ZynkoRecoveryMode::active($root)||!is_file($root.'/storage/installed.lock')){
        throw new RuntimeException('restore_marker');
    }
    $env=parse_ini_file(zynkoEnvFile($root),false,INI_SCANNER_RAW);
    if(!is_array($env)||!preg_match('/^[a-f0-9]{64}$/iD',(string)($env['APP_KEY']??''))){
        throw new RuntimeException('configuration');
    }
    $db=ZynkoDeploymentHealth::database($env);
    ZynkoDeploymentMigrations::verifyManualCoexistence($db);
    $db->exec('START TRANSACTION READ ONLY');
    $counts=[];
    foreach(['tenants','users','contacts','conversations','messages','channels','contact_identities','api_keys',
        'tenant_users','nivo_flows','outbound_campaigns','channel_outbox','meta_coexistence_inbox','channel_event_receipts'] as $table){
        $counts[$table]=(int)$db->query('SELECT COUNT(*) FROM '.$table)->fetchColumn();
    }
    $review=[
        'missing_owner'=>(int)$db->query("SELECT COUNT(*)=0 FROM tenant_users tu JOIN users u ON u.id=tu.user_id
            JOIN tenants t ON t.id=tu.tenant_id WHERE tu.is_owner=1 AND u.status='active'
            AND t.status NOT IN ('closed','suspended')")->fetchColumn(),
        'message_tenant_mismatch'=>(int)$db->query("SELECT COUNT(*) FROM messages m LEFT JOIN conversations c
            ON c.id=m.conversation_id AND c.tenant_id=m.tenant_id WHERE c.id IS NULL")->fetchColumn(),
        'identity_tenant_mismatch'=>(int)$db->query("SELECT COUNT(*) FROM contact_identities ci
            LEFT JOIN contacts ct ON ct.id=ci.contact_id AND ct.tenant_id=ci.tenant_id
            LEFT JOIN channels ch ON ch.id=ci.channel_id AND ch.tenant_id=ci.tenant_id
            WHERE ct.id IS NULL OR ch.id IS NULL")->fetchColumn(),
        'coexistence_checkpoint_mismatch'=>(int)$db->query("SELECT COUNT(*) FROM meta_coexistence_inbox q LEFT JOIN channels c
            ON c.id=q.channel_id AND c.tenant_id=q.tenant_id AND c.external_account_id=q.account_id
            AND c.external_phone_id=q.phone_id WHERE c.id IS NULL
            OR (q.state='queued' AND q.payload_ciphertext IS NULL)")->fetchColumn(),
        'active_campaigns'=>(int)$db->query("SELECT COUNT(*) FROM outbound_campaigns WHERE status IN ('scheduled','running')")->fetchColumn(),
        'unsettled_channel_sends'=>(int)$db->query("SELECT COUNT(*) FROM channel_outbox WHERE state IN ('queued','retrying','sending','uncertain')")->fetchColumn(),
        'unsettled_monitor_mail'=>(int)$db->query("SELECT COUNT(*) FROM infrastructure_monitor_mail WHERE state IN ('queued','sending','uncertain')")->fetchColumn(),
        'pending_nivo_jobs'=>(int)$db->query("SELECT COUNT(*) FROM nivo_flow_jobs WHERE status='pending'")->fetchColumn(),
        'coexistence_sync_enabled'=>(int)ChannelSecurity::enabled($env,'META_COEXISTENCE_INITIAL_SYNC'),
        'channel_credentials_unreadable'=>0,
        'coexistence_payloads_unreadable'=>0,
    ];
    foreach($db->query("SELECT token_ciphertext FROM channels WHERE NULLIF(token_ciphertext,'') IS NOT NULL") as $row){
        if(ZynkoSecrets::open($row['token_ciphertext'],$env,'channel')==='')$review['channel_credentials_unreadable']++;
    }
    foreach($db->query('SELECT payload_ciphertext FROM meta_coexistence_inbox WHERE payload_ciphertext IS NOT NULL') as $row){
        if(ZynkoSecrets::open($row['payload_ciphertext'],$env,'channel')==='')$review['coexistence_payloads_unreadable']++;
    }
    $db->rollBack();
    echo json_encode(['counts'=>$counts,'review'=>$review],JSON_THROW_ON_ERROR).PHP_EOL;
    if(array_sum($review)>0)exit(3);
    if($mode==='resume'){
        if(is_link($path)||!unlink($path))throw new RuntimeException('release_marker');
        echo "recovery=released\n";
    } else {
        echo "recovery=quarantined\n";
    }
    exit(0);
} catch(Throwable $error){
    fwrite(STDERR,"ZYNKO: no se pudo verificar la recuperación (".get_class($error).").\n");
    exit(1);
}
