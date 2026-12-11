@echo off
setlocal DisableDelayedExpansion
cd /d "%~dp0.."
title ZYNKO WebSocket
set "ZYNKO_RUN_PHP="
for /f "delims=" %%I in ('php -r "require 'app/Support/RuntimeRequirements.php'; $env=parse_ini_file(zynkoEnvFile(getcwd()),false,INI_SCANNER_RAW); if(is_array($env)) echo ZynkoRuntimeRequirements::cliBinary($env);"') do set "ZYNKO_RUN_PHP=%%I"
if not defined ZYNKO_RUN_PHP (
  echo No se pudo resolver el PHP CLI de ZYNKO. Revisa la configuracion externa.
  exit /b 1
)
"%ZYNKO_RUN_PHP%" websocket\server.php
set "ZYNKO_EXIT=%ERRORLEVEL%"
pause
exit /b %ZYNKO_EXIT%
