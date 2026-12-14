<?php
declare(strict_types=1);

function zynkoJsonSessionRequest(): bool
{
  return isset($_SERVER['HTTP_X_ZYNKO_SESSION_CONTEXT'])
    ||($_SERVER['HTTP_X_ZYNKO_AJAX']??'')==='1'
    ||strtolower($_SERVER['HTTP_X_REQUESTED_WITH']??'')==='xmlhttprequest'
    ||isset($_SERVER['HTTP_X_ZYNKO_INBOX_LIST'], $_GET['page'])
    ||isset($_SERVER['HTTP_X_ZYNKO_INBOX_NAV'])
    ||isset($_GET['realtime_ticket'])||isset($_GET['session_status']);
}

function zynkoSessionProblem(int $status,string $code,string $es,string $en): never
{
  http_response_code($status);
  header('Cache-Control: no-store, private');
  header('Content-Type: application/json; charset=utf-8');
  header('X-ZYNKO-Error: '.$code);
  echo json_encode(['ok'=>false,'code'=>$code,'message'=>function_exists('zynkoLanguage')&&zynkoLanguage()==='en'?$en:$es],JSON_UNESCAPED_UNICODE);
  exit;
}

function zynkoSessionContext(): string
{
  $user=$_SESSION['user']??null;
  return $user?hash('sha256',session_id().':'.(int)$user['tenant_id'].':'.(int)$user['id']):'';
}

function zynkoSessionRemaining(): int
{
  $now=time();
  return max(0,min((int)($_SESSION['zynko_last_activity']??$now)+AccountSecurity::SESSION_IDLE_SECONDS,
    (int)($_SESSION['zynko_login_at']??$now)+43200)-$now);
}

