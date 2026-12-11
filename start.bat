@echo off
chcp 65001 >nul
setlocal
title AI Video Studio
cd /d "%~dp0"

call "%~dp0tools\env.bat" || (pause & exit /b 1)

if not exist "vendor\autoload.php" goto :needsetup
if not exist ".env" goto :needsetup
if not exist "public\build\manifest.json" goto :needsetup

set "PORT=8000"
if not "%~1"=="" set "PORT=%~1"

echo Үзілген жұмыстарды қалпына келтіру...
"%PHP%" %PHPFLAGS% artisan migrate --force >nul
"%PHP%" %PHPFLAGS% artisan studio:recover

echo Queue worker іске қосылуда...
start "AI Studio - Queue worker" cmd /k ""%PHP%" %PHPFLAGS% artisan queue:work --timeout=1800 --tries=10 --sleep=2 --memory=2048"

echo Веб-сервер іске қосылуда: http://127.0.0.1:%PORT%
start "AI Studio - Server" cmd /k ""%PHP%" %PHPFLAGS% -S 127.0.0.1:%PORT% -t public tools\server.php"

timeout /t 3 /nobreak >nul
start "" "http://127.0.0.1:%PORT%"
echo.
echo Студия ашылды. Жұмысты тоқтату үшін "Queue worker" және "Server" терезелерін жабыңыз.
echo Қайта іске қосқанда жұмыс тоқтаған жерінен жалғасады.
timeout /t 8 >nul
exit /b 0

:needsetup
echo Жоба әлі орнатылмаған. Алдымен setup.bat іске қосыңыз.
pause
exit /b 1
