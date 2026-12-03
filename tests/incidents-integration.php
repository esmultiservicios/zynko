<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/Services/IncidentCenter.php';
$dsn=getenv('ZYNKO_TEST_DSN');
if(!$dsn){echo "SKIP define ZYNKO_TEST_DSN para la prueba MySQL aislada.\n";exit;}
$p=new PDO($dsn,getenv('ZYNKO_TEST_DB_USER')?:'root',getenv('ZYNKO_TEST_DB_PASS')?:'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
if(!str_ends_with((string)$p->query('SELECT DATABASE()')->fetchColumn(),'_lab'))throw new RuntimeException('Usa una base aislada.');
function assertIncident(bool $ok,string $message):void {if(!$ok)throw new RuntimeException($message);echo "OK $message\n";}
function id(PDO $p,string $sql,array $parameters):int {$p->prepare($sql)->execute($parameters);return (int)$p->lastInsertId();}
$uuid=static fn()=>substr(bin2hex(random_bytes(20)),0,36);
$tenant=id($p,"INSERT INTO tenants(uuid,name,slug,status) VALUES(?,?,?,'active')",[$uuid(),'Incidencias laboratorio',$uuid()]);
$other=id($p,"INSERT INTO tenants(uuid,name,slug,status) VALUES(?,?,?,'active')",[$uuid(),'Segunda empresa laboratorio',$uuid()]);
$actor=id($p,"INSERT INTO users(uuid,name,email,password_hash,status) VALUES(?,?,?,?,'active')",[$uuid(),'Agente laboratorio',$uuid().'@example.invalid',password_hash('Prueba aislada',PASSWORD_ARGON2ID)]);
$p->prepare("INSERT INTO tenant_users(tenant_id,user_id,role_code) VALUES(?,?,'owner')")->execute([$tenant,$actor]);
$contact=id($p,'INSERT INTO contacts(tenant_id,uuid,name) VALUES(?,?,?)',[$tenant,$uuid(),'Contacto de prueba']);
$conversation=id($p,'INSERT INTO conversations(tenant_id,uuid,channel_id,contact_id) VALUES(?,?,?,?)',[$tenant,$uuid(),1,$contact]);
$center=new IncidentCenter($p,$tenant);
$center->saveService(['product'=>'IZZY','name'=>'Reportes','confirmed_state'=>'operational']);
$center->saveService(['product'=>'IZZY','name'=>'Facturación','confirmed_state'=>'operational']);
$services=array_column($center->services(),null,'name');
$incident=['title'=>'Reportes de IZZY afectados','severity'=>'high','state'=>'confirmed','owner_id'=>$actor,'started_at'=>'2026-12-02T10:00','customer_message'=>'Los reportes presentan una interrupción parcial. La facturación sigue operativa.','diagnosis'=>'Detalle interno de prueba','impacts'=>[$services['Reportes']['id']=>'partial',$services['Facturación']['id']=>'operational']];
$id=$center->save($incident,$actor);
$services=array_column($center->services(),null,'name');
assertIncident($services['Reportes']['active_impact']==='partial'&&$services['Facturación']['active_impact']===null&&$services['Facturación']['confirmed_state']==='operational','impacto parcial por servicio');
assertIncident((new IncidentCenter($p,$other))->list([])===[],'aislamiento del listado');
assertIncident($center->customerReply($conversation,'Problema con IZZY y reportes')['message']===$incident['customer_message'],'respuesta autorizada y vínculo automático');
assertIncident($center->customerReply($conversation,'Problema con facturación de IZZY')===null,'facturación operativa fuera de alerta');
assertIncident((int)$center->list(['state'=>'confirmed'])[0]['conversations']===1,'vínculo auditable');
$center->save(array_replace($incident,['incident_id'=>$id,'state'=>'resolved']),$actor);
assertIncident($center->customerReply($conversation,'Problema con IZZY y reportes')===null,'resolución deja de generar aviso');
assertIncident(count($center->history($id))===3,'historial de alta, vínculo y resolución');
