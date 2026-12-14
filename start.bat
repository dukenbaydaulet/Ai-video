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

"%PHP%" %PHPFLAGS% artisan migrate --force >nul

rem studio:work үзілген жұмыстарды өзі қалпына келтіреді. Worker бұрыннан жұмыс істеп тұрса, бұл терезе бірден жабылады.
rem Терезе жабылып қалса да, жоба беті ашық тұрғанда worker автоматты түрде қайта іске қосылады.
echo Queue worker іске қосылуда...
start "AI Studio - Queue worker" cmd /c ""%PHP%" %PHPFLAGS% artisan studio:work || pause"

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
