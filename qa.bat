@echo off
REM QA PideAca: corre backend + barrido de navegador y abre el reporte.
REM Requiere XAMPP (Apache + Postgres) en marcha.
set QA_EMAIL=qa.robot@pideaca.com
set QA_PASSWORD=QaRobot2026!
cd /d %~dp0
if exist qa\logs\.lock (
  echo Ya hay una corrida QA en curso. Espera a que termine.
  pause
  exit /b 1
)
echo running > qa\logs\.lock
echo [1/5] Tests backend...
C:\xampp\php\php.exe vendor/phpunit/phpunit/phpunit --log-junit qa/logs/junit.xml > qa/logs/phpunit.log 2>&1
echo [2/5] Tests PIN + disputas...
C:\xampp\php\php.exe vendor/phpunit/phpunit/phpunit --filter OrderDisputePinTest --log-junit qa/logs/junit-pin.xml > qa/logs/phpunit-pin.log 2>&1
if errorlevel 1 (
  echo La puerta PIN + disputas quedo en ROJO. Revisa qa/logs/phpunit-pin.log.
  del qa\logs\.lock
  pause
  exit /b 1
)
echo [3/5] App movil (tipos + lint)...
cd mobile
call npx tsc --noEmit > ..\qa\logs\tsc.log 2>&1
if errorlevel 1 (
  echo La puerta movil (tsc) quedo en ROJO. Revisa qa/logs/tsc.log.
  cd ..
  del qa\logs\.lock
  pause
  exit /b 1
)
echo OK > ..\qa\logs\tsc.status
call npx expo lint > ..\qa\logs\lint.log 2>&1
echo [4/5] Barrido humo del navegador...
cd ..\qa
call npx playwright test > logs/smoke.log 2>&1
echo [5/5] Reporte...
node report.js
del ..\qa\logs\.lock
start logs/report.html
echo Listo. Revisa el reporte en tu navegador.
