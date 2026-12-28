<#
  fetch-runtimes.ps1 — baixa e prepara os runtimes empacotados no aplicativo.

  Resultado em desktop\resources\:
    php\     PHP NTS x64 oficial (windows.php.net), somente as extensões usadas,
             mais vcruntime140.dll e vcruntime140_1.dll (runtime VC++ exigido pelo PHP)

  O PHP (VS17) precisa do runtime do Visual C++. Para não exigir o VC++ Redistributable instalado,
  as duas DLLs são extraídas do pacote embeddable oficial do Python (python.org), que as redistribui.
  Nenhum outro arquivo do Python é copiado: o aplicativo não usa Python.

  Integridade:
    - PHP: SHA-256 publicado em releases.json do php.net (HTTPS).
    - Python embeddable: SHA-256 fixado abaixo; as DLLs extraídas precisam ter assinatura
      Authenticode válida da Microsoft.
  Execute novamente para atualizar; o download é ignorado se o arquivo já existir com o hash correto.
#>
param(
    [string]$PhpBranch     = '8.5',
    [string]$PythonVersion = '3.13.17',   # última 3.13 com pacote embeddable (3.13.18+ são só código-fonte)
    [string]$PythonSha256  = ''      # vazio = usa o valor de $KnownPythonHashes
)
$ErrorActionPreference = 'Stop'
$ProgressPreference    = 'SilentlyContinue'
[Net.ServicePointManager]::SecurityProtocol = [Net.SecurityProtocolType]::Tls12

# SHA-256 publicados por python.org (https://www.python.org/api/v2/downloads/release_file/?release=<id>)
$KnownPythonHashes = @{
    '3.13.14' = '90B4E5B9898B72D744650524BFF92377C367F44BD5FBD09E3148656C080AD907'
    '3.13.17' = '9E35319BFFEDAB8B36AD44D8F377CB4F1733BCEC257A0B6D04D94F01486DDB38'
}

$root      = Split-Path -Parent $PSScriptRoot           # desktop\
$resources = Join-Path $root 'resources'
$cache     = Join-Path $root '.cache'
New-Item -ItemType Directory -Force $resources, $cache | Out-Null

function Get-Verified([string]$url, [string]$file, [string]$sha) {
    if ((Test-Path $file) -and $sha -and ((Get-FileHash $file -Algorithm SHA256).Hash -ieq $sha)) {
        Write-Host "  em cache: $(Split-Path -Leaf $file)"; return
    }
    Write-Host "  baixando $url"
    Invoke-WebRequest -UseBasicParsing -Uri $url -OutFile $file
    $actual = (Get-FileHash $file -Algorithm SHA256).Hash
    if ($sha -and $actual -ine $sha) {
        Remove-Item $file -Force
        throw "SHA-256 inválido para $(Split-Path -Leaf $file): esperado $sha, obtido $actual"
    }
    if (-not $sha) { Write-Warning "Sem hash de referência para $(Split-Path -Leaf $file). SHA-256 obtido: $actual" }
}

# ── PHP ──────────────────────────────────────────────────────────────
Write-Host "PHP $PhpBranch (NTS x64)"
$rel  = Invoke-RestMethod -UseBasicParsing 'https://downloads.php.net/~windows/releases/releases.json'
$info = $rel.$PhpBranch.'nts-vs17-x64'.zip
if (-not $info) { throw "Ramo PHP $PhpBranch não encontrado em releases.json" }
$phpZip = Join-Path $cache $info.path
Get-Verified "https://downloads.php.net/~windows/releases/$($info.path)" $phpZip $info.sha256

$phpDir = Join-Path $resources 'php'
if (Test-Path $phpDir) { Remove-Item $phpDir -Recurse -Force }
$tmp = Join-Path $cache 'php_extract'
if (Test-Path $tmp) { Remove-Item $tmp -Recurse -Force }
Expand-Archive $phpZip $tmp
New-Item -ItemType Directory -Force $phpDir, (Join-Path $phpDir 'ext') | Out-Null
# Binários e DLLs de dependência da raiz (libcrypto, libssl, libsqlite3, ...)
# Lista explícita: só o necessário para pdo_sqlite, pdo_mysql, mbstring, openssl e ffi.
foreach ($f in 'php.exe', 'php-win.exe', 'php8.dll', 'libcrypto-3-x64.dll', 'libssl-3-x64.dll', 'libsqlite3.dll') {
    $p = Join-Path $tmp $f
    if (-not (Test-Path $p)) { throw "Arquivo esperado ausente no pacote do PHP: $f" }
    Copy-Item $p $phpDir
}
Copy-Item (Join-Path $tmp 'license.txt') $phpDir -ErrorAction SilentlyContinue
# Somente as extensões usadas pela aplicação
foreach ($e in 'pdo_sqlite', 'pdo_mysql', 'mbstring', 'openssl', 'ffi', 'opcache') {
    $f = Join-Path $tmp "ext\php_$e.dll"
    if (Test-Path $f) { Copy-Item $f (Join-Path $phpDir 'ext') }
}
Copy-Item (Join-Path $root 'php\php.ini') $phpDir
Remove-Item $tmp -Recurse -Force
$phpVersion = $rel.$PhpBranch.version
Write-Host "  PHP $phpVersion pronto em $phpDir"

# ── Runtime VC++ (do Python embeddable oficial) ─────────────────────
Write-Host "Runtime VC++ (de python-$PythonVersion-embed-amd64.zip)"
$pyZip = Join-Path $cache "python-$PythonVersion-embed-amd64.zip"
$sha = if ($PythonSha256) { $PythonSha256 } elseif ($KnownPythonHashes[$PythonVersion] -notlike 'PREENCHER*') { $KnownPythonHashes[$PythonVersion] } else { '' }
Get-Verified "https://www.python.org/ftp/python/$PythonVersion/python-$PythonVersion-embed-amd64.zip" $pyZip $sha
$pyTmp = Join-Path $cache 'py_extract'
if (Test-Path $pyTmp) { Remove-Item $pyTmp -Recurse -Force }
Expand-Archive $pyZip $pyTmp
# Pasta antiga da ponte de impressão do LaundryProduction (não deve ir para o pacote)
$oldPy = Join-Path $resources 'python'
if (Test-Path $oldPy) { Remove-Item $oldPy -Recurse -Force }
foreach ($dll in 'vcruntime140.dll', 'vcruntime140_1.dll') {
    $src = Join-Path $pyTmp $dll
    if (-not (Test-Path $src)) { throw "$dll ausente no pacote do Python" }
    $sig = Get-AuthenticodeSignature $src
    if ($sig.Status -ne 'Valid' -or $sig.SignerCertificate.Subject -notmatch 'Microsoft Corporation') {
        throw "Assinatura Authenticode inesperada em ${dll}: $($sig.Status) $($sig.SignerCertificate.Subject)"
    }
    Copy-Item $src $phpDir -Force
}
Remove-Item $pyTmp -Recurse -Force
Write-Host "  vcruntime140.dll e vcruntime140_1.dll (assinadas pela Microsoft) copiadas para $phpDir"

# Manifesto de versões (incluído no pacote)
@{
    php    = @{ version = $phpVersion; file = $info.path; sha256 = $info.sha256 }
    vcruntime = @{ origem = "python-$PythonVersion-embed-amd64.zip"; sha256 = (Get-FileHash $pyZip -Algorithm SHA256).Hash }
    generated_at = (Get-Date).ToString('s')
} | ConvertTo-Json -Depth 4 | Set-Content -Encoding utf8 (Join-Path $resources 'runtimes.json')

& (Join-Path $phpDir 'php.exe') -n -d "extension_dir=$phpDir\ext" -d extension=pdo_sqlite -d extension=mbstring -d extension=pdo_mysql -d extension=ffi -r "echo 'Verificacao PHP: ', PHP_VERSION, ' sqlite=', extension_loaded('pdo_sqlite') ? 'ok':'FALTA', ' mysql=', extension_loaded('pdo_mysql') ? 'ok':'FALTA', ' ffi=', extension_loaded('ffi') ? 'ok':'FALTA', PHP_EOL;"
if ($LASTEXITCODE -ne 0) { throw 'O PHP empacotado não executou.' }
Write-Host 'Runtimes prontos.'
