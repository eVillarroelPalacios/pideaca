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
echo [1/7] Tests backend...
C:\xampp\php\php.exe vendor/phpunit/phpunit/phpunit --log-junit qa/logs/junit.xml > qa/logs/phpunit.log 2>&1
echo [2/7] Tests PIN + disputas...
C:\xampp\php\php.exe vendor/phpunit/phpunit/phpunit --filter OrderDisputePinTest --log-junit qa/logs/junit-pin.xml > qa/logs/phpunit-pin.log 2>&1
if errorlevel 1 (
  echo La puerta PIN + disputas quedo en ROJO. Revisa qa/logs/phpunit-pin.log.
  del qa\logs\.lock
  pause
  exit /b 1
)
echo [3/7] Tests Soporte + regresiones (consultas, hilo, email a visitantes, asignacion a asistentes, login secundario, password, campana, propuestas, portada, origen de pago y panel cliente)...
C:\xampp\php\php.exe vendor/phpunit/phpunit/phpunit --filter "ContactInquiriesTest|ContactSupportMineTest|ContactSupportUserAssignmentTest|SecondaryLoginTest|UserPasswordUpdateTest|NotificationBellTest|QuoteProposalNotificationTest|MarketOrderPaymentGateTest|ProviderDistanceGeocodingTest|PublicHomeTest|ProviderRatingRecalcTest|PaymentOriginTest|ClientPanelTest" --log-junit qa/logs/junit-soporte.xml > qa/logs/phpunit-soporte.log 2>&1
if errorlevel 1 (
  echo La puerta Soporte quedo en ROJO. Revisa qa/logs/phpunit-soporte.log.
  del qa\logs\.lock
  pause
  exit /b 1
)
echo [4/7] App movil (tipos + lint)...
if not exist mobile\package.json goto qa_mobile_skip
cd mobile
call npx tsc --noEmit > ..\qa\logs\tsc.log 2>&1
if errorlevel 1 (
  echo La puerta movil tsc quedo en ROJO. Revisa qa/logs/tsc.log.
  cd ..
  del qa\logs\.lock
  pause
  exit /b 1
)
echo OK > ..\qa\logs\tsc.status
call npx expo lint > ..\qa\logs\lint.log 2>&1
cd ..
goto qa_mobile_done
:qa_mobile_skip
echo SKIP: carpeta mobile eliminada del repo, puerta omitida.
echo SKIP: carpeta mobile eliminada del repo, puerta omitida. > qa\logs\tsc.log
echo SKIP > qa\logs\tsc.status
echo SKIP: carpeta mobile eliminada del repo, puerta omitida. > qa\logs\lint.log
:qa_mobile_done
echo [5/7] Sintaxis JS + vistas Blade...
call node --check public\js\dashboard-app.js > qa\logs\js.log 2>&1
if errorlevel 1 (
  echo La puerta JS quedo en ROJO. Revisa qa/logs/js.log.
  del qa\logs\.lock
  pause
  exit /b 1
)
call node --check public\js\dashboard-help.js >> qa\logs\js.log 2>&1
if errorlevel 1 (
  echo La puerta JS quedo en ROJO. Revisa qa/logs/js.log.
  del qa\logs\.lock
  pause
  exit /b 1
)
call node --check public\js\dashboard-notifications.js >> qa\logs\js.log 2>&1
if errorlevel 1 (
  echo La puerta JS quedo en ROJO. Revisa qa/logs/js.log.
  del qa\logs\.lock
  pause
  exit /b 1
)
C:\xampp\php\php.exe artisan view:cache > qa\logs\blade.log 2>&1
if errorlevel 1 (
  echo La puerta Blade quedo en ROJO. Revisa qa/logs/blade.log.
  del qa\logs\.lock
  pause
  exit /b 1
)
C:\xampp\php\php.exe artisan view:clear >> qa\logs\blade.log 2>&1
echo [6/7] Barrido humo del navegador...
cd qa
call npx playwright test smoke.spec.ts > logs/smoke.log 2>&1
echo [7/7] Reporte...
node report.js
del ..\qa\logs\.lock
start logs/report.html
echo Listo. Revisa el reporte en tu navegador.
