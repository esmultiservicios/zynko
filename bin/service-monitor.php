#!/usr/bin/env php
<?php

declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__.'/../app/Support/DeploymentWriterGate.php';
$coexistenceOnly=in_array('--coexistence-only',$argv,true);
ZynkoDeploymentWriterGate::enter(dirname(__DIR__),!$coexistenceOnly&&!in_array('--functional-only',$argv,true));
require_once __DIR__ . '/../app/Support/Environment.php';


$root = dirname(__DIR__);
$env = @parse_ini_file(zynkoEnvFile($root), false, INI_SCANNER_RAW) ?: [];
if (!is_file($root . '/storage/installed.lock')) { fwrite(STDERR, "ZYNKO no está instalado.\n"); exit(2); }
require_once $root.'/app/Support/MaintenanceMode.php';
if (ZynkoMaintenanceMode::active($root) && !in_array('--functional-only', $argv, true)) {
    echo "Monitor pausado durante mantenimiento.\n";
    exit(0);
}
$dsn = 'mysql:host=' . ($env['DB_HOST'] ?? '127.0.0.1') . ';port=' . ($env['DB_PORT'] ?? 3306) . ';dbname=' . ($env['DB_DATABASE'] ?? 'zynko') . ';charset=utf8mb4';
try {
    $pdo = new PDO($dsn, $env['DB_USERNAME'] ?? 'root', $env['DB_PASSWORD'] ?? '', [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
    $pdo->exec('SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci');
    if($coexistenceOnly){
        require_once $root.'/app/Services/MetaCoexistenceInbox.php';
        foreach($argv as $argument){
            if(!str_starts_with($argument,'--resume-batch='))continue;
            $id=substr($argument,strlen('--resume-batch='));
            if(!preg_match('/^[1-9][0-9]{0,18}$/D',$id))exit(2);
            $resume=$pdo->prepare("UPDATE meta_coexistence_inbox q JOIN channels ch
                ON ch.id=q.channel_id AND ch.tenant_id=q.tenant_id
                AND ch.external_account_id=q.account_id AND ch.external_phone_id=q.phone_id
                JOIN tenants t ON t.id=ch.tenant_id
                SET q.state='queued',q.attempts=0,q.available_at=UTC_TIMESTAMP()
                WHERE q.id=? AND q.state='blocked' AND q.payload_ciphertext IS NOT NULL
                AND ch.type='whatsapp' AND t.status NOT IN ('closed','suspended')
                AND JSON_UNQUOTE(JSON_EXTRACT(ch.settings_json,'$.provider_mode'))='meta_coexistence'");
            $resume->execute([$id]);
            if($resume->rowCount()!==1){
                fwrite(STDERR,"Lote bloqueado no disponible para reanudar.\n");
                exit(2);
            }
        }
        $result=(new MetaCoexistenceInbox($pdo,$root,$env))->run();
        echo json_encode($result?:['busy'=>true],JSON_THROW_ON_ERROR).PHP_EOL;
        exit(!$result||$result['retried']||$result['blocked']?1:0);
    }
    require_once $root.'/app/Support/Plan.php';
    $tenantId = zynkoPlatformTenantId($pdo);
    if ($tenantId <= 0) throw new RuntimeException('No existe empresa principal para monitoreo.');
    require_once $root . '/app/Services/ServiceMonitor.php';
    $monitor = new ZynkoServiceMonitor($pdo, $root, $env, $tenantId);
    if(in_array('--functional-only',$argv,true)){
        $checks=$monitor->functionalChecks();
        echo json_encode($checks,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR).PHP_EOL;
        foreach($checks as $check)if(!in_array($check['status'],['up','inactive'],true))exit(1);
        exit(0);
    }
    $result = $monitor->run(true, true);
    if($result['skipped']){
        echo "ZYNKO_MONITOR_SKIPPED busy\n";
        exit(0);
    }
    try {
        require_once $root.'/app/Services/MetaCoexistenceInbox.php';
        (new MetaCoexistenceInbox($pdo,$root,$env))->run();
    } catch (Throwable $error) {
        error_log('ZYNKO coexistence inbox worker: '.get_class($error));
    }
    $infrastructureOk=true;
    try{
        require_once $root.'/app/Services/InfrastructureMonitor.php';
        $infrastructure=new ZynkoInfrastructureMonitor($pdo,$env,$tenantId,$root);
        $infrastructure->runDue(true);
    }catch(Throwable $error){
        $infrastructureOk=false;
        error_log('ZYNKO infrastructure monitor: '.get_class($error));
    }
    if($infrastructureOk&&file_put_contents($root.'/storage/service-monitor.heartbeat',gmdate('c').PHP_EOL,LOCK_EX)===false){
        error_log('ZYNKO: no se pudo registrar el heartbeat del monitor.');
    }
    try { require_once $root.'/app/Support/ChannelSchema.php'; require_once $root.'/app/Services/ChannelProviderGateway.php'; ChannelSchema::ensure($pdo); (new ChannelProviderGateway($pdo,$root))->processQueue(5); } catch (Throwable $e) { error_log('ZYNKO channel queue monitor: '.get_class($e)); }
    try{
        require_once $root.'/app/Services/EmailApi.php';
        $mailApi=new NotificationService($pdo,$root);
        EmailApi::work($pdo,$env,$mailApi->dispatchEmailApi(...));
    }catch(Throwable $e){error_log('ZYNKO Email API: '.get_class($e));}
    try {require_once $root.'/app/Services/IntegrationWebhooks.php';(new IntegrationWebhooks($pdo,$env,$root))->run();}
    catch(Throwable $e){error_log('ZYNKO outgoing webhooks: '.get_class($e));}
    try {
        require_once $root.'/app/Services/AccountWhatsAppFactor.php';
        AccountWhatsAppFactor::clean($pdo);
    }catch(Throwable $error){error_log('ZYNKO account challenge cleanup: '.get_class($error));}
    try {
        require_once $root.'/app/Support/InboxSendMedia.php';
        InboxSendMedia::cleanUploads($pdo,$root);
    }catch(Throwable $error){error_log('ZYNKO inbox upload cleanup: '.get_class($error));}
    try {require_once $root.'/app/Services/ChannelMetrics.php';require_once $root.'/app/Services/ChannelXOAuth.php';ChannelMetrics::markExpired($pdo);(new ChannelXOAuth($pdo,$root))->poll(3);} catch (Throwable $e) {error_log('ZYNKO channel authorization monitor: '.get_class($e));}
    if($infrastructureOk){
        try{$infrastructure->deliverPending();}
        catch(Throwable $error){error_log('ZYNKO infrastructure mail: '.get_class($error));}
    }
    if(!$infrastructureOk){fwrite(STDERR,'ZYNKO_MONITOR_ERROR InfrastructureMonitor'.PHP_EOL);exit(1);}
    if($result['alerts']===false){fwrite(STDERR,"ZYNKO_MONITOR_ERROR AdministrativeAlert\n");exit(1);}
    echo 'ZYNKO_MONITOR_OK ' . json_encode($result['counts'], JSON_UNESCAPED_UNICODE) . ' ' . $result['checked_at'] . PHP_EOL;
    exit(0);
} catch (Throwable $e) {
    fwrite(STDERR, 'ZYNKO_MONITOR_ERROR ' . get_class($e) . PHP_EOL);
    exit(1);
}
