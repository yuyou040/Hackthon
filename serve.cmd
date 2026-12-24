@echo off
chcp 65001 >nul
setlocal
set PORT=8090
if not "%~1"=="" set PORT=%~1

if not exist "%~dp0php.ini" (
  copy /y "%~dp0php.ini.example" "%~dp0php.ini" >nul
  echo [提示] 已从 php.ini.example 生成 php.ini
  echo        请把里面的 extension_dir 改成你机器上 PHP 的 ext 目录，
  echo        否则 pdo_sqlite 加载不了，页面会报 "could not find driver"。
  echo.
)

echo AI 任务流程助手 (PHP) - http://127.0.0.1:%PORT%
echo 说明：8080 常被 IIS / 其他服务占用，默认用 8090；换端口用 serve.cmd 8091
php -c "%~dp0php.ini" -S 127.0.0.1:%PORT% -t "%~dp0public" "%~dp0public\router.php"
endlocal