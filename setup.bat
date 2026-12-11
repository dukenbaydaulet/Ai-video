@echo off
chcp 65001 >nul
setlocal
title AI Video Studio - Орнату
cd /d "%~dp0"

echo ============================================
echo   AI Видео Студия — орнату
echo ============================================

call "%~dp0tools\env.bat" || goto :fail
echo PHP: %PHP%
"%PHP%" -v | findstr /b "PHP"

rem ---- SSL сертификаттар жинағы (OpenAI және Gemini API-ге HTTPS үшін) ----
if not exist "storage\cacert.pem" (
    if exist "%ROOT%..\..\userdata\config\cacert.pem" (
        copy /y "%ROOT%..\..\userdata\config\cacert.pem" "storage\cacert.pem" >nul
    ) else (
        echo cacert.pem жүктелуде...
        powershell -NoProfile -Command "Invoke-WebRequest -UseBasicParsing https://curl.se/ca/cacert.pem -OutFile storage\cacert.pem"
    )
)
call "%~dp0tools\env.bat"

rem ---- Composer (COMPOSER айнымалысын қолданбаймыз: composer оны composer.json жолы деп оқиды) ----
set "COMPOSER_PHAR="
if exist "C:\ProgramData\ComposerSetup\bin\composer.phar" set "COMPOSER_PHAR=C:\ProgramData\ComposerSetup\bin\composer.phar"
if not defined COMPOSER_PHAR if exist "tools\composer.phar" set "COMPOSER_PHAR=tools\composer.phar"
if not defined COMPOSER_PHAR (
    echo Composer жүктелуде...
    "%PHP%" %PHPFLAGS% -r "copy('https://getcomposer.org/download/latest-stable/composer.phar','tools/composer.phar');" || goto :fail
    set "COMPOSER_PHAR=tools\composer.phar"
)

echo.
echo [1/6] PHP тәуелділіктері (composer install)...
"%PHP%" %PHPFLAGS% "%COMPOSER_PHAR%" install --no-interaction --prefer-dist || goto :fail

echo.
echo [2/6] .env баптаулары...
if not exist ".env" copy /y ".env.example" ".env" >nul
findstr /r /c:"^APP_KEY=base64" .env >nul || "%PHP%" %PHPFLAGS% artisan key:generate --force || goto :fail

set "OKEY="
findstr /r /c:"^OPENAI_API_KEY=.." .env >nul
if errorlevel 1 (
    echo.
    echo OpenAI API кілтін енгізіңіз ^(https://platform.openai.com/api-keys^) - мәтін мен суреттер үшін.
    echo Бос қалдырсаңыз - демо-режим қосылады ^(кілтсіз, жалған суреттер мен видео^).
    set /p "OKEY=OPENAI_API_KEY: "
)
set "GKEY="
findstr /r /c:"^GEMINI_API_KEY=.." .env >nul
if errorlevel 1 (
    echo.
    echo Gemini API кілтін енгізіңіз ^(https://aistudio.google.com/apikey^) - тек видео үшін.
    echo OpenAI-да видео жасау жоқ, сондықтан видеоны Gemini жасайды.
    set /p "GKEY=GEMINI_API_KEY: "
)
if defined GKEY "%PHP%" artisan studio:env GEMINI_API_KEY "%GKEY%"
if defined OKEY (
    "%PHP%" artisan studio:env OPENAI_API_KEY "%OKEY%"
    "%PHP%" artisan studio:env STUDIO_FAKE_AI false
) else (
    findstr /r /c:"^OPENAI_API_KEY=.." .env >nul || "%PHP%" artisan studio:env STUDIO_FAKE_AI true
)

echo.
echo [3/6] Деректер қоры (SQLite)...
if not exist "database\database.sqlite" type nul > "database\database.sqlite"
"%PHP%" %PHPFLAGS% artisan migrate --force || goto :fail

echo.
echo [4/6] Қалталар...
if not exist "storage\app\private" mkdir "storage\app\private"
if not exist "storage\framework\cache\data" mkdir "storage\framework\cache\data"
if not exist "storage\framework\sessions" mkdir "storage\framework\sessions"
if not exist "storage\framework\views" mkdir "storage\framework\views"
if not exist "storage\logs" mkdir "storage\logs"

echo.
echo [5/6] JS тәуелділіктері (npm install)...
where npm >nul 2>nul || (echo [ҚАТЕ] Node.js табылмады: https://nodejs.org & goto :fail)
call npm install --no-fund --no-audit || goto :fail

echo.
echo [6/6] Интерфейсті құрастыру (npm run build)...
call npm run build || goto :fail

"%PHP%" %PHPFLAGS% artisan optimize:clear >nul
echo.
echo ============================================
echo   Орнату аяқталды! Енді start.bat іске қосыңыз.
echo ============================================
pause
exit /b 0

:fail
echo.
echo [ҚАТЕ] Орнату тоқтады. Жоғарыдағы хабарламаны қараңыз.
pause
exit /b 1
