@echo off
rem ---- PHP 8.2+ табу (OSPanel немесе PATH) ----
for %%I in ("%~dp0..") do set "ROOT=%%~fI\"
set "PHP="
if defined PHP_BIN if exist "%PHP_BIN%" set "PHP=%PHP_BIN%"
for %%V in (8.5 8.4 8.3 8.2) do (
    if not defined PHP if exist "%ROOT%..\..\modules\php\PHP_%%V\php.exe" set "PHP=%ROOT%..\..\modules\php\PHP_%%V\php.exe"
)
for %%D in (C D E) do for %%V in (8.4 8.3 8.2) do (
    if not defined PHP if exist "%%D:\OSPanel\modules\php\PHP_%%V\php.exe" set "PHP=%%D:\OSPanel\modules\php\PHP_%%V\php.exe"
    if not defined PHP if exist "%%D:\OSPanel2\modules\php\PHP_%%V\php.exe" set "PHP=%%D:\OSPanel2\modules\php\PHP_%%V\php.exe"
)
if not defined PHP (
    where php >nul 2>nul && php -r "exit(version_compare(PHP_VERSION,'8.2','<')?1:0);" && set "PHP=php"
)
if not defined PHP (
    echo [ҚАТЕ] PHP 8.2+ табылмады. OSPanel-де PHP 8.3 орнатыңыз немесе PHP_BIN айнымалысын көрсетіңіз.
    exit /b 1
)
set "CA=%ROOT%storage\cacert.pem"
set PHPFLAGS=-d memory_limit=2048M -d max_execution_time=0 -d upload_max_filesize=20M -d post_max_size=4096M -d max_file_uploads=1000
if exist "%CA%" set PHPFLAGS=%PHPFLAGS% -d curl.cainfo="%CA%" -d openssl.cafile="%CA%"
exit /b 0
