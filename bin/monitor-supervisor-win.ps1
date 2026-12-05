param([Parameter(Mandatory=$true)][string]$ConfigPath)
$ErrorActionPreference='Stop'
$config=Get-Content -Raw -LiteralPath $ConfigPath | ConvertFrom-Json
foreach($url in @($config.publicUrl,$config.heartbeatUrl)){
    if($url -notmatch '^https://'){throw 'El supervisor requiere HTTPS.'}
}
if($config.agentId -cnotmatch '^[a-z0-9_-]{1,64}$'){throw 'Identificador inválido.'}
$agentKey=(Import-Clixml -LiteralPath $config.agentCredentialPath).GetNetworkCredential().Password
if($agentKey -cnotmatch '^[a-f0-9]{64}$'){throw 'Credencial inválida.'}
$statePath=$config.statePath
$state=if(Test-Path -LiteralPath $statePath){Get-Content -Raw -LiteralPath $statePath | ConvertFrom-Json}else{[pscustomobject]@{lastAlert='up'; failures=0}}
$failures=@()
try{
    $response=Invoke-WebRequest -Uri $config.publicUrl -Method Get -MaximumRedirection 0 -TimeoutSec 8 -UseBasicParsing
    if($response.StatusCode -ne 200){$failures+='Plataforma: HTTP distinto de 200'}
}catch{$failures+='Plataforma: destino inaccesible'}
$stamp=[DateTimeOffset]::UtcNow.ToUnixTimeSeconds().ToString()
$mac=[System.Security.Cryptography.HMACSHA256]::new([Text.Encoding]::UTF8.GetBytes($agentKey))
try{
    $hash=$mac.ComputeHash([Text.Encoding]::UTF8.GetBytes("GET`n$($config.agentId)`n$stamp`n"))
    $signature=[BitConverter]::ToString($hash).Replace('-','').ToLowerInvariant()
}finally{$mac.Dispose()}
$headers=@{'X-Zynko-Agent'=$config.agentId;'X-Zynko-Timestamp'=$stamp;'X-Zynko-Signature'=$signature}
try{
    $heartbeat=Invoke-RestMethod -Uri $config.heartbeatUrl -Method Get -Headers $headers -MaximumRedirection 0 -TimeoutSec 8
    if(!$heartbeat.ok){$failures+='Cron: heartbeat no vigente'}
}catch{$failures+='Cron: endpoint o heartbeat no disponible'}
if($failures.Count){$state.failures++}else{$state.failures=0}
$next=if($state.failures -ge 2){'down'}elseif($failures.Count){$state.lastAlert}else{'up'}
if($next -ne $state.lastAlert){
    $relay=[System.Net.Mail.SmtpClient]::new($config.smtpHost,[int]$config.smtpPort)
    $message=[System.Net.Mail.MailMessage]::new($config.from,$config.to)
    try{
        $relay.EnableSsl=$true
        $relay.Timeout=8000
        $relay.Credentials=(Import-Clixml -LiteralPath $config.smtpCredentialPath).GetNetworkCredential()
        $message.Subject=if($next -eq 'down'){'ZYNKO · Alerta desde WIN01'}else{'ZYNKO · Recuperación observada desde WIN01'}
        $message.Body=if($failures.Count){$failures -join [Environment]::NewLine}else{'La plataforma y el heartbeat volvieron a responder.'}
        $relay.Send($message)
        $state.lastAlert=$next
    }finally{$message.Dispose();$relay.Dispose()}
}
$temp=$statePath+'.pending'
$state | ConvertTo-Json -Compress | Set-Content -LiteralPath $temp -Encoding UTF8
Move-Item -LiteralPath $temp -Destination $statePath -Force
if($failures.Count){exit 1}
