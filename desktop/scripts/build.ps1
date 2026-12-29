<#
  build.ps1 — gera o executável, o instalador (NSIS) e a versão portátil.

  Pré-requisitos (máquina de build): Rust (MSVC), Visual Studio Build Tools (C++), Node.js.
  Uso:  powershell -ExecutionPolicy Bypass -File desktop\scripts\build.ps1 [-SkipRuntimes]

  Saída em desktop\dist\:
    LaundryExpedicao-Setup.exe                instalador (x64, por máquina, C:\Program Files\LaundryExpedicao)
    LaundryExpedicao-Setup.exe.sha256         hash para conferência/homologação
    LaundryExpedicao-<versão>-portable.zip    versão portátil (dados em .\data)

  Assinatura Authenticode (opcional): defina LE_SIGN_THUMBPRINT com a impressão digital (SHA-1)
  de um certificado de assinatura de código instalado no repositório do Windows. O Tauri assina o
  executável e o instalador com signtool (Windows SDK). Opcional: LE_SIGN_TIMESTAMP_URL.
#>
param([switch]$SkipRuntimes)
$ErrorActionPreference = 'Stop'

$desktop = Split-Path -Parent $PSScriptRoot
$project = Split-Path -Parent $desktop
$build   = Join-Path $desktop 'build\app'
$dist    = Join-Path $desktop 'dist'
$env:Path = "$env:USERPROFILE\.cargo\bin;$env:Path"

$conf    = Get-Content (Join-Path $desktop 'src-tauri\tauri.conf.json') -Raw | ConvertFrom-Json
$version = $conf.version
Write-Host "== LaundryExpedicao $version ==" -ForegroundColor Cyan

# 1. Runtimes (PHP + runtime VC++)
if (-not $SkipRuntimes -or -not (Test-Path (Join-Path $desktop 'resources\php\php.exe')) -or
    -not (Test-Path (Join-Path $desktop 'resources\php\vcruntime140.dll'))) {
    & (Join-Path $PSScriptRoot 'fetch-runtimes.ps1')
}
Copy-Item (Join-Path $desktop 'php\php.ini') (Join-Path $desktop 'resources\php\php.ini') -Force

# 2. Arquivos da aplicação (somente o necessário — sem testes, dados, docs ou credenciais)
Write-Host 'Preparando arquivos da aplicação…'
if (Test-Path $build) { Remove-Item $build -Recurse -Force }
New-Item -ItemType Directory -Force $build | Out-Null
foreach ($d in 'Config', 'Controllers', 'Views', 'Services') {
    Copy-Item (Join-Path $project $d) (Join-Path $build $d) -Recurse
}
New-Item -ItemType Directory -Force (Join-Path $build 'database') | Out-Null
Copy-Item (Join-Path $project 'database\migrations') (Join-Path $build 'database\migrations') -Recurse
Copy-Item (Join-Path $project 'router.php') $build
# Nunca empacotar dados locais ou configuração com credenciais
Get-ChildItem $build -Recurse -Include '*.db', '*.db-wal', '*.db-shm' | Remove-Item -Force
# Dados de exemplo das telas: só para desenvolvimento, nunca no pacote
Get-ChildItem $build -Recurse -Include 'demo*.js' | Remove-Item -Force
if (Test-Path (Join-Path $desktop 'resources\python')) { throw 'resources\python não deve existir: rode fetch-runtimes.ps1 novamente.' }
foreach ($dll in 'vcruntime140.dll', 'vcruntime140_1.dll') {
    if (-not (Test-Path (Join-Path $desktop "resources\php\$dll"))) { throw "$dll ausente em resources\php: o PHP não abriria sem o VC++ instalado." }
}
$cfg = Join-Path $build 'Config\config.json'
if (Test-Path $cfg) {
    $c = Get-Content $cfg -Raw | ConvertFrom-Json
    if ($c.PSObject.Properties.Name -contains 'mysql') { throw 'Config\config.json contém credenciais do MySQL — remova antes de empacotar.' }
}

# 3. Validação de sintaxe PHP de todos os arquivos empacotados
$php = Join-Path $desktop 'resources\php\php.exe'
Get-ChildItem $build -Recurse -Filter *.php | ForEach-Object {
    $r = & $php -n -l $_.FullName 2>&1
    if ($LASTEXITCODE -ne 0) { throw "Erro de sintaxe: $r" }
}

# 4. Build Tauri
Push-Location $desktop
try {
    # stderr de ferramentas nativas não deve ser tratado como erro do PowerShell
    $ErrorActionPreference = 'Continue'
    if (-not (Test-Path 'node_modules')) { npm ci --no-fund --no-audit }
    $tauriArgs = @('tauri', 'build')
    if ($env:LE_SIGN_THUMBPRINT) {
        $signConf = Join-Path $env:TEMP 'le-tauri-sign.json'
        @{ bundle = @{ windows = @{
            certificateThumbprint = $env:LE_SIGN_THUMBPRINT
            digestAlgorithm       = 'sha256'
            timestampUrl          = $(if ($env:LE_SIGN_TIMESTAMP_URL) { $env:LE_SIGN_TIMESTAMP_URL } else { 'http://timestamp.digicert.com' })
        } } } | ConvertTo-Json -Depth 5 | Set-Content -Encoding ascii $signConf
        $tauriArgs += @('--config', $signConf)
        Write-Host 'Assinatura Authenticode habilitada (LE_SIGN_THUMBPRINT).'
    } else {
        Write-Warning 'Build SEM assinatura Authenticode (defina LE_SIGN_THUMBPRINT para assinar).'
    }
    npx @tauriArgs
    $code = $LASTEXITCODE
    $ErrorActionPreference = 'Stop'
    if ($code -ne 0) { throw 'tauri build falhou' }
} finally { Pop-Location }

# 5. Saídas
New-Item -ItemType Directory -Force $dist | Out-Null
$release = Join-Path $desktop 'src-tauri\target\release'
$setup = Get-ChildItem (Join-Path $release 'bundle\nsis') -Filter "*_$($version)_x64-setup.exe" | Sort-Object LastWriteTime -Descending | Select-Object -First 1
if (-not $setup) { throw "Instalador da versão $version não encontrado em bundle\nsis" }
$setupOut = Join-Path $dist 'LaundryExpedicao-Setup.exe'
Copy-Item $setup.FullName $setupOut -Force
$hash = (Get-FileHash $setupOut -Algorithm SHA256).Hash
"$hash  LaundryExpedicao-Setup.exe" | Set-Content -Encoding ascii "$setupOut.sha256"
Write-Host "Instalador: $setupOut" -ForegroundColor Green
Write-Host "SHA-256:    $hash"

# Versão portátil: executável + recursos + portable.flag (dados ficam em .\data)
$pname = "LaundryExpedicao-$version-portable"
$pdir  = Join-Path $dist $pname
if (Test-Path $pdir) { Remove-Item $pdir -Recurse -Force }
New-Item -ItemType Directory -Force $pdir | Out-Null
Copy-Item (Join-Path $release 'LaundryExpedicao.exe') $pdir
Copy-Item (Join-Path $desktop 'resources\php')    (Join-Path $pdir 'php') -Recurse
Copy-Item (Join-Path $desktop 'resources\runtimes.json') $pdir
Copy-Item $build (Join-Path $pdir 'app') -Recurse
Set-Content (Join-Path $pdir 'portable.flag') 'Modo portátil: os dados ficam na pasta data\ ao lado do executável.' -Encoding utf8
@"
LaundryExpedicao $version — versão portátil

1. Extraia esta pasta para um local com permissão de escrita (ex.: C:\LaundryExpedicao).
2. Execute LaundryExpedicao.exe.
3. Os dados (banco SQLite, configurações, backups e logs) ficam em .\data.
   Para atualizar, substitua os arquivos mantendo a pasta data\.
Requisito: Microsoft Edge WebView2 Runtime (já incluso no Windows 10/11 atualizados).
"@ | Set-Content (Join-Path $pdir 'LEIA-ME.txt') -Encoding utf8
$zip = Join-Path $dist "$pname.zip"
if (Test-Path $zip) { Remove-Item $zip -Force }
# Antivírus pode bloquear arquivos recém-copiados por alguns segundos: tenta novamente.
for ($i = 1; $i -le 5; $i++) {
    try { Compress-Archive -Path $pdir -DestinationPath $zip -Force -ErrorAction Stop; break }
    catch { if ($i -eq 5) { throw }; Write-Host "  arquivo em uso, nova tentativa ($i)…"; Start-Sleep -Seconds 3 }
}
Write-Host "Portátil:   $zip" -ForegroundColor Green

# Teste de som: cópia da portátil com uma rota de teste perto do limite (só para a bancada; não vai no instalador nem no zip)
$tdir = Join-Path $dist 'Teste-de-som'
if (Test-Path $tdir) { Remove-Item $tdir -Recurse -Force }
Copy-Item $pdir $tdir -Recurse
New-Item -ItemType Directory -Force (Join-Path $tdir 'app\tests\ui') | Out-Null
Copy-Item (Join-Path $PSScriptRoot '..\..\tests\ui\semear-farol.php') (Join-Path $tdir 'app\tests\ui')
Copy-Item (Join-Path $PSScriptRoot 'teste-som.cmd') (Join-Path $tdir 'Testar som.cmd')
Write-Host "Teste de som: $tdir\Testar som.cmd" -ForegroundColor Green
