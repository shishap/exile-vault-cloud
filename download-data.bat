@echo off
title Exile Vault Cloud - download item data
set PHP=C:\xampp\php\php.exe
if not exist "%PHP%" (
  echo XAMPP was not found in C:\xampp. Install XAMPP first.
  pause
  exit /b 1
)
echo This downloads item data and pictures, about 45 MB. It can take a few minutes.
echo Apache and MySQL must be running in the XAMPP Control Panel.
echo.
echo [1/2] Unique items from poe2db.tw ...
"%PHP%" "%~dp0app\import_uniques.php"
if errorlevel 1 goto failed
echo.
echo [2/2] Pictures of ordinary items from RePoE ...
"%PHP%" "%~dp0app\import_pictures.php"
if errorlevel 1 goto failed
echo.
echo Done. You can close this window.
pause
exit /b 0
:failed
echo.
echo Something went wrong. Check that MySQL is running and that you are online, then run this file again.
pause
exit /b 1
