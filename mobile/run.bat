@echo off
REM ===================================================================
REM  Domlur.com - one-click setup and run
REM
REM    run.bat              build and run (auto-detects everything)
REM    run.bat connect      reopen the INSTALLED app - seconds, no rebuild
REM    run.bat usb          force the USB tunnel
REM    run.bat tether       force USB tethering
REM    run.bat wifi         force Wi-Fi
REM    run.bat wifi 192.168.1.5    Wi-Fi with an explicit host IP
REM    run.bat check        run the preflight only, do not launch
REM
REM  Everything lives in ..\tools\launch.ps1 (shared across the monorepo) -
REM  this is just a launcher that works on a double-click without changing
REM  your execution policy.
REM ===================================================================

setlocal
cd /d "%~dp0"

set "ARGS="
if /i "%~1"=="usb"     set "ARGS=-Mode usb"
if /i "%~1"=="tether"  set "ARGS=-Mode tether"
if /i "%~1"=="wifi"    set "ARGS=-Mode wifi"
if /i "%~1"=="check"   set "ARGS=-SkipLaunch"
if /i "%~1"=="connect" set "ARGS=-Connect"
if not "%~2"=="" set "ARGS=%ARGS% -HostIp %~2"

powershell -NoProfile -ExecutionPolicy Bypass -File "%~dp0..\tools\launch.ps1" %ARGS%
set "RC=%ERRORLEVEL%"

REM Keep the window open on failure so the error is readable after a double-click.
if not "%RC%"=="0" pause
exit /b %RC%
