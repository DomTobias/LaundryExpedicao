<#
  dev.ps1 — executa a aplicação em modo de desenvolvimento, sem empacotar.

  Opção A (recomendada): janela desktop real com o código do projeto
      powershell -ExecutionPolicy Bypass -File desktop\scripts\dev.ps1
  Opção B: somente os serviços, para abrir no navegador (http://127.0.0.1:8080/home)
      powershell -ExecutionPolicy Bypass -File desktop\scripts\dev.ps1 -Browser

  Dados de desenvolvimento ficam em <projeto>\data (fora do controle de versão).
#>
param([switch]$Browser, [int]$Port = 8080)
$ErrorActionPreference = 'Stop'
$desktop = Split-Path -Parent $PSScriptRoot
$project = Split-Path -Parent $desktop
$env:LP_DATA_DIR = Join-Path $project 'data'
$env:Path = "$env:USERPROFILE\.cargo\bin;$env:Path"
New-Item -ItemType Directory -Force $env:LP_DATA_DIR | Out-Null

if (-not $Browser) {
    if (-not (Test-Path (Join-Path $desktop 'resources\php\php.exe'))) { & (Join-Path $PSScriptRoot 'fetch-runtimes.ps1') }
    $env:LP_RES_DIR = Join-Path $desktop 'resources'
    $env:LP_APP_DIR = $project          # usa o código do projeto diretamente
    Push-Location $desktop
    try {
        if (-not (Test-Path 'node_modules')) { npm install --no-fund --no-audit }
        New-Item -ItemType Directory -Force (Join-Path $desktop 'build\app') | Out-Null
        npx tauri dev
    } finally { Pop-Location }
    return
}

# Modo navegador: PHP + sincronização + impressão como processos comuns
$php = Join-Path $desktop 'resources\php\php.exe'
if (-not (Test-Path $php)) { $php = 'php' }
$ini = Join-Path $desktop 'php\php.ini'
$ext = Join-Path $desktop 'resources\php\ext'
$phpArgs = if (Test-Path $ext) { @('-c', $ini, '-d', "extension_dir=$ext") } else { @() }
$py = Join-Path $desktop 'resources\python\python.exe'
if (-not (Test-Path $py)) { $py = 'python' }

$procs = @(
    Start-Process $php -ArgumentList ($phpArgs + @('-S', "127.0.0.1:$Port", '-t', $project, (Join-Path $project 'router.php'))) -PassThru -NoNewWindow
    Start-Process $php -ArgumentList ($phpArgs + @((Join-Path $project 'Services\Sync\worker.php'))) -PassThru -NoNewWindow
    Start-Process $py -ArgumentList @('-I', (Join-Path $project 'print-bridge\server.py'), '--port', '3131', '--data-dir', $env:LP_DATA_DIR) -PassThru -NoNewWindow
)
Write-Host "Aplicação em http://127.0.0.1:$Port/home  (Ctrl+C para encerrar)" -ForegroundColor Green
try { Wait-Process -Id $procs[0].Id } finally { $procs | ForEach-Object { Stop-Process -Id $_.Id -Force -ErrorAction SilentlyContinue } }
