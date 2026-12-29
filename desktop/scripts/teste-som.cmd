@echo off
rem Abre o LaundryExpedicao com UMA rota de teste a 3 minutos do limite, para ouvir a sirene e a voz.
rem Usa dados proprios (pasta data ao lado deste arquivo), recriados a cada vez. Nao fala com o banco central.
chcp 65001 >nul
cd /d "%~dp0"
tasklist /fi "imagename eq LaundryExpedicao.exe" | find /i "LaundryExpedicao.exe" >nul && (
  echo O LaundryExpedicao esta aberto. Feche pelo botao Sair e abra este teste de novo.
  pause
  exit /b 1
)
if exist data rmdir /s /q data
php\php.exe -c php\php.ini -d extension_dir="%~dp0php\ext" app\tests\ui\semear-farol.php "%~dp0data" som || (pause & exit /b 1)
start "" LaundryExpedicao.exe
