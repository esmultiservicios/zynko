param([Parameter(Mandatory=$true)][string]$ConfigPath)
$ErrorActionPreference='Stop'
$config=Get-Content -Raw -LiteralPath $ConfigPath | ConvertFrom-Json
if($config.url -notmatch '^https://' -or $config.id -notmatch '^[a-z0-9_-]{1,64}$'){
    throw 'El agente requiere HTTPS y un identificador válido.'
}
$key=(Import-Clixml -LiteralPath $config.credentialPath).GetNetworkCredential().Password
if($key -cnotmatch '^[a-f0-9]{64}$'){throw 'Credencial del agente inválida.'}
$disk=Get-PSDrive -Name $config.drive -PSProvider FileSystem
$values=@{
    disk_free_bytes=[int64]$disk.Free
    disk_total_bytes=[int64]($disk.Free+$disk.Used)
}
try{
    $memory=Get-CimInstance Win32_OperatingSystem
    $values.memory_free_bytes=[int64]$memory.FreePhysicalMemory*1024
    $values.memory_total_bytes=[int64]$memory.TotalVisibleMemorySize*1024
    $loads=@(Get-CimInstance Win32_Processor -Property LoadPercentage |
        Where-Object {$null -ne $_.LoadPercentage} | Select-Object -ExpandProperty LoadPercentage)
    if($loads.Count){$values.cpu_percent=[int][Math]::Round(($loads | Measure-Object -Average).Average)}
}catch{
    Write-Output 'Métricas CIM no disponibles bajo esta cuenta.'
}
if($config.serviceName){
    $services=@(Get-Service -Name $config.serviceName -ErrorAction SilentlyContinue |
        Where-Object {$_.Name -eq $config.serviceName})
    $values.service_running=[int]($services.Count -eq 1 -and $services[0].Status -eq 'Running')
}
if($config.taskName -and $config.taskPath){
    try{
        $task=Get-ScheduledTask -TaskName $config.taskName -TaskPath $config.taskPath |
            Where-Object {$_.TaskName -eq $config.taskName -and $_.TaskPath -eq $config.taskPath} |
            Select-Object -First 1
        if($task){
            $info=$task | Get-ScheduledTaskInfo
            $values.task_running=[int]($task.State -eq 'Running')
            if($info.LastRunTime.Year -gt 2000){
                $values.task_last_ok=[int]($info.LastTaskResult -eq 0)
                $values.task_last_run_age_seconds=[int64][Math]::Max(0,([DateTime]::UtcNow-$info.LastRunTime.ToUniversalTime()).TotalSeconds)
            }
        }
    }catch{
        Write-Output 'La tarea configurada no es verificable bajo esta cuenta.'
    }
}
if($config.pingAddress){
    $address=[System.Net.IPAddress]::None
    if([System.Net.IPAddress]::TryParse($config.pingAddress,[ref]$address)){
        $ping=[System.Net.NetworkInformation.Ping]::new()
        try{
            $values.icmp_reachable=[int]($ping.Send($address,850).Status -eq [System.Net.NetworkInformation.IPStatus]::Success)
        }catch [System.Net.NetworkInformation.PingException]{
            Write-Output 'ICMP no está disponible bajo esta cuenta.'
        }finally{$ping.Dispose()}
    }
}
if($config.backupMarker -and (Test-Path -LiteralPath $config.backupMarker -PathType Leaf)){
    $file=Get-Item -LiteralPath $config.backupMarker
    $values.backup_age_seconds=[int64][Math]::Max(0,([DateTime]::UtcNow-$file.LastWriteTimeUtc).TotalSeconds)
}
if($config.restoreMarker -and (Test-Path -LiteralPath $config.restoreMarker -PathType Leaf)){
    $file=Get-Item -LiteralPath $config.restoreMarker
    $values.restore_age_seconds=[int64][Math]::Max(0,([DateTime]::UtcNow-$file.LastWriteTimeUtc).TotalSeconds)
}
$stamp=[DateTimeOffset]::UtcNow.ToUnixTimeSeconds().ToString()
$body=$values | ConvertTo-Json -Compress
$mac=[System.Security.Cryptography.HMACSHA256]::new([Text.Encoding]::UTF8.GetBytes($key))
try{
    $hash=$mac.ComputeHash([Text.Encoding]::UTF8.GetBytes("POST`n$($config.id)`n$stamp`n$body"))
    $signature=[BitConverter]::ToString($hash).Replace('-','').ToLowerInvariant()
}finally{$mac.Dispose()}
$headers=@{'X-Zynko-Agent'=$config.id;'X-Zynko-Timestamp'=$stamp;'X-Zynko-Signature'=$signature}
$response=Invoke-WebRequest -Uri $config.url -Method Post -Headers $headers -Body $body -ContentType 'application/json' -MaximumRedirection 0 -TimeoutSec 8 -UseBasicParsing
Write-Output "ZYNKO agent HTTP $($response.StatusCode)"
