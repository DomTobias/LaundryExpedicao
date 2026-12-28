@echo off
title Print Bridge - Laundry Production
cd /d "%~dp0"

echo Verificando dependencias...
python -m pip install pywin32 pyusb python-escpos --quiet

echo Iniciando servidor de impressao...
python server.py
pause
