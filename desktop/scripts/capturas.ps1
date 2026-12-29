<#
  capturas.ps1 — gera as capturas das telas com os dados de exemplo (?demo=), em 1024x680, 1366x768 e 1920x1080.

  Pré-requisito: servidor de desenvolvimento rodando (dev.ps1 -Browser, ou php -S 127.0.0.1:8098 -t . router.php).
  Uso: powershell -ExecutionPolicy Bypass -File desktop\scripts\capturas.ps1 [-Base http://127.0.0.1:8098] [-Tamanhos 1024x680]
  Saída: docs\capturas\<tamanho>\<nome>.png
#>
param([string]$Base = 'http://127.0.0.1:8098', [string[]]$Tamanhos = @('1024x680', '1366x768', '1920x1080'))
$ErrorActionPreference = 'Stop'
$project = Split-Path -Parent (Split-Path -Parent $PSScriptRoot)
$browser = @("${env:ProgramFiles(x86)}\Microsoft\Edge\Application\msedge.exe", "$env:ProgramFiles\Google\Chrome\Application\chrome.exe") |
    Where-Object { Test-Path $_ } | Select-Object -First 1
if (-not $browser) { throw 'Edge ou Chrome não encontrado.' }

$telas = [ordered]@{
    '01-peso'                = 'demo=1&peso=120,5'
    '02-peso-confirmar'      = 'demo=1&peso=2500&modal=pergunta'
    '03-rotas'               = 'demo=1&peso=120,5&passo=2'
    '04-clientes-20'         = 'demo=1&peso=120,5&passo=3'
    '05-cliente-ja-lancado'  = 'demo=1&peso=120,5&passo=3&modal=ja'
    '06-clientes-erro'       = 'demo=falha&peso=120,5&passo=3&erro=1'
    '07-salvo'               = 'demo=1&passo=4'
    '08-desfazer'            = 'demo=1&passo=4&modal=desfazer'
    '09-sem-internet'        = 'demo=offline&peso=88'
    '10-chame-o-ti'          = 'demo=ti'
    '11-falta-configurar'    = 'demo=config'
    '12-sem-rotas'           = 'demo=semrota'
    '13-madrugada-rotas'     = 'demo=madrugada&peso=60&passo=2'
    '14-rotas-17'            = 'demo=17&peso=120,5&passo=2'
    '15-clientes-25'         = "demo=17&peso=120,5&passo=3&rota=$((Get-Date).ToString('yyyy-MM-dd'))%7C1961011"
    '16-carregando'          = 'demo=carregando'
    '17-nao-abriu-rotas'     = 'demo=falhou'
    '18-falta-mysql'         = 'demo=m-mysql'
    '19-nao-importadas'      = 'demo=m-sem_planta'
    '20-sem-programacao'     = 'demo=m-sem_programacao'
    '21-sair'                = 'demo=1&peso=120,5&modal=sair'
    '22-conflito-erro'       = 'demo=conflito'
    '23-rotas-amanha'        = 'demo=amanha&peso=120,5&passo=2'
}
$faltou = @()
$perfil = Join-Path $env:TEMP "le-capturas-$PID"
# O navegador escreve avisos no stderr: não é erro.
$ErrorActionPreference = 'Continue'
foreach ($tam in $Tamanhos) {
    $w, $h = $tam -split 'x'
    $dir = Join-Path $project "docs\capturas\$tam"
    New-Item -ItemType Directory -Force $dir | Out-Null
    foreach ($nome in $telas.Keys) {
        $out = Join-Path $dir "$nome.png"
        $url = "$Base/home?$($telas[$nome])"
        # Sem --hide-scrollbars: a barra de rolagem faz parte do que o operador vê.
        # O Edge devolve o controle antes de gravar: -Wait espera também os processos filhos.
        $inicio = Get-Date
        Start-Process $browser -Wait -WindowStyle Hidden -ArgumentList '--headless=new', '--force-prefers-reduced-motion', '--disable-gpu', '--force-device-scale-factor=1',
            "`"--user-data-dir=$perfil`"", "--window-size=$w,$h", '--virtual-time-budget=4000', "`"--screenshot=$out`"", "`"$url`""
        if (-not (Test-Path $out) -or (Get-Item $out).LastWriteTime -lt $inicio) { $faltou += "$tam/$nome"; Write-Host "$tam  $nome  NÃO GRAVOU" -ForegroundColor Red; continue }
        Write-Host "$tam  $nome"
    }
}
Remove-Item $perfil -Recurse -Force -ErrorAction SilentlyContinue
if ($faltou) { Write-Host "Não gravadas: $($faltou -join ', ')" -ForegroundColor Red; exit 1 }
