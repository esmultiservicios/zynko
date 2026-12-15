<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
$root=dirname(__DIR__);
require_once $root.'/app/Support/DeploymentWriterGate.php';
ZynkoDeploymentWriterGate::enter($root);
require_once $root.'/app/Support/Environment.php';
require_once $root.'/app/Support/MaintenanceMode.php';
require_once $root.'/app/Support/DeploymentHealth.php';
require_once $root.'/app/Services/ChannelProviderGateway.php';
require_once $root.'/app/Services/NotificationService.php';
require_once $root.'/app/Support/InboxFollowup.php';
if(!is_file($root.'/storage/installed.lock')||ZynkoMaintenanceMode::active($root))exit(2);
try{
    $env=parse_ini_file(zynkoEnvFile($root),false,INI_SCANNER_RAW);
    $db=ZynkoDeploymentHealth::database($env);
    if(in_array('--seed-replies',$argv,true)){
        $tenant=(int)($env['ZYNKO_PLATFORM_TENANT_ID']??0);
        if(!zynkoInstitutional($db,$tenant))throw new DomainException('Institutional binding required');
        $replies=[
            'bienvenida'=>['Bienvenida comercial',"👋 ¡Hola! Bienvenido a **ES MULTISERVICIOS**.\n\nSerá un gusto atenderle. ¿En qué podemos ayudarle hoy? 😊"],
            'sistemas'=>['Nuestros sistemas',"Contamos con soluciones especializadas para su negocio:\n\n🧾 **IZZY:** Facturación y gestión empresarial.\n🏥 **CAMI:** Gestión de servicios de salud.\n💬 **ZYNKO:** Comunicación y atención omnicanal.\n🤖 **NIVO IA:** Asistencia inteligente y automatización.\n\n¿Cuál de nuestras soluciones le interesa?"],
            'izzy'=>['Información de IZZY',"🧾 **IZZY** es nuestro sistema de facturación y gestión empresarial. También contamos con una modalidad POS para restaurantes.\n\n¿A qué tipo de negocio se dedica y qué procesos necesita administrar?"],
            'cami'=>['Información de CAMI',"🏥 **CAMI** está diseñado para facilitar la gestión de servicios de salud.\n\n¿Su negocio es una clínica, laboratorio u otro establecimiento de salud? Con gusto revisaremos sus necesidades."],
            'zynko'=>['Información de ZYNKO y NIVO',"💬 **ZYNKO** centraliza la atención al cliente mediante canales compatibles.\n\n🤖 **NIVO IA** permite incorporar asistencia inteligente y automatización según la configuración contratada.\n\n¿Qué canales utiliza actualmente para atender a sus clientes?"],
            'planes'=>['Planes y precios',"Con mucho gusto le ayudaremos a seleccionar el plan que mejor se adapte a su negocio. 😊\n\n**¿Cuántas personas utilizarán el sistema y qué funcionalidades necesitan?**"],
            'demo'=>['Demostración personalizada',"Con gusto podemos coordinar una **demostración personalizada** para mostrarle cómo funcionaría el sistema en su negocio.\n\n¿Qué día y horario le resultan convenientes?"],
            'revisar'=>['Revisar solicitud',"Gracias por compartirnos esta información. 😊\n\nPermítame revisar su solicitud para brindarle una **respuesta precisa y adecuada a sus necesidades**."],
            'seguimiento'=>['Seguimiento comercial',"¡Hola! Espero que se encuentre muy bien. 😊\n\nMe gustaría dar seguimiento a nuestra conversación anterior y saber si tiene alguna consulta adicional sobre nuestra propuesta.\n\nEstamos a su disposición."],
            'gracias'=>['Agradecimiento y despedida',"💚 Muchas gracias por confiar en **ES MULTISERVICIOS**.\n\nHa sido un gusto atenderle. Si necesita información adicional, asesoría o soporte, estamos para servirle.\n\n**¡Que tenga un excelente día!**"]
        ];
        $db->beginTransaction();
        $q=$db->prepare("INSERT INTO quick_replies(tenant_id,shortcut,title,body) SELECT ?,?,?,? FROM DUAL WHERE NOT EXISTS(SELECT 1 FROM quick_replies WHERE tenant_id=? AND shortcut IN (?,?))");
        $count=0;
        foreach($replies as $key=>[$title,$body]){
            $q->execute([$tenant,$key,$title,$body,$tenant,$key,'/'.$key]);
            $count+=$q->rowCount();
        }
        $db->commit();
        echo "inserted=$count\n";
        exit;
    }
    InboxFollowup::run($db,$root);
}catch(Throwable $e){fwrite(STDERR,'Followups: '.get_class($e).' '.$e->getLine().PHP_EOL);exit(1);}
