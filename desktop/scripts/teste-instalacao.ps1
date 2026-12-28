<#
  teste-instalacao.ps1 — confere que instalar e desinstalar o LaundryExpedição
  NÃO altera o LaundryProduction instalado no mesmo computador.

  Rode num PowerShell COMO ADMINISTRADOR (o instalador é por máquina):
    powershell -ExecutionPolicy Bypass -File desktop\scripts\teste-instalacao.ps1

  Passos: retrato do LaundryProduction → instala em silêncio → confere o LaundryExpedição
          → retrato → desinstala em silêncio → retrato → compara.
  Retrato = hash de todos os arquivos da pasta de instalação, chave de desinstalação no
  registro, atalhos e lista (tamanho + data) da pasta de dados em %LOCALAPPDATA%.
  Não abre o LaundryProduction e não mexe nos dados dele.
#>
param([string]$Setup = (Join-Path (Split-Path -Parent $PSScriptRoot) 'dist\LaundryExpedicao-Setup.exe'))
$ErrorActionPreference = 'Stop'

$admin = ([Security.Principal.WindowsPrincipal][Security.Principal.WindowsIdentity]::GetCurrent()).IsInRole([Security.Principal.WindowsBuiltInRole]::Administrator)
if (-not $admin) { throw 'Rode este script num PowerShell como administrador.' }
if (-not (Test-Path $Setup)) { throw "Instalador não encontrado: $Setup (rode build.ps1)" }

function Get-Retrato {
    $r = [ordered]@{}
    $inst = 'C:\Program Files\LaundryProduction'
    if (Test-Path $inst) {
        Get-ChildItem $inst -Recurse -File | ForEach-Object { $r["arquivo:" + $_.FullName.Substring($inst.Length)] = (Get-FileHash $_.FullName -Algorithm SHA256).Hash }
    }
    foreach ($k in 'HKLM:\Software\Microsoft\Windows\CurrentVersion\Uninstall\LaundryProduction',
                   'HKCU:\Software\Microsoft\Windows\CurrentVersion\Uninstall\LaundryProduction',
                   'HKLM:\Software\LaundryProduction', 'HKCU:\Software\LaundryProduction') {
        if (Test-Path $k) {
            (Get-ItemProperty $k).PSObject.Properties | Where-Object { $_.Name -notlike 'PS*' } |
                ForEach-Object { $r["registro:$k\$($_.Name)"] = [string]$_.Value }
        }
    }
    foreach ($d in "$env:ProgramData\Microsoft\Windows\Start Menu\Programs", "$env:APPDATA\Microsoft\Windows\Start Menu\Programs",
                   "$env:PUBLIC\Desktop", [Environment]::GetFolderPath('Desktop')) {
        Get-ChildItem $d -Filter '*LaundryProduction*' -Recurse -ErrorAction SilentlyContinue |
            ForEach-Object { $r["atalho:" + $_.FullName] = (Get-FileHash $_.FullName -Algorithm SHA256).Hash }
    }
    $dados = Join-Path $env:LOCALAPPDATA 'LaundryProduction'
    if (Test-Path $dados) {
        Get-ChildItem $dados -Recurse -File -ErrorAction SilentlyContinue |
            ForEach-Object { $r["dados:" + $_.FullName.Substring($dados.Length)] = "$($_.Length) $($_.LastWriteTimeUtc.ToString('o'))" }
    }
    return $r
}
function Compare-Retrato($a, $b, $etapa) {
    $dif = @()
    foreach ($k in (@($a.Keys) + @($b.Keys) | Sort-Object -Unique)) {
        if ($a[$k] -ne $b[$k]) { $dif += "  $k`n    antes: $($a[$k])`n    depois: $($b[$k])" }
    }
    if ($dif) {
        # Arquivos de dados mudam se o LaundryProduction estiver aberto: avisar sem misturar com o resto.
        Write-Host "[$etapa] DIFERENÇAS no LaundryProduction:" -ForegroundColor Red; $dif | ForEach-Object { Write-Host $_ }
        return $false
    }
    Write-Host "[$etapa] LaundryProduction inalterado ($($a.Count) itens conferidos)." -ForegroundColor Green
    return $true
}

if (Get-Process LaundryProduction -ErrorAction SilentlyContinue) {
    Write-Warning 'O LaundryProduction está aberto: os arquivos de dados dele podem mudar sozinhos durante o teste. Feche-o para um resultado limpo.'
}
$antes = Get-Retrato
Write-Host "Retrato inicial: $($antes.Count) itens."

Write-Host 'Instalando LaundryExpedição em silêncio…'
$p = Start-Process $Setup -ArgumentList '/S' -Wait -PassThru
if ($p.ExitCode -ne 0) { throw "Instalador saiu com código $($p.ExitCode)" }
$instE = 'C:\Program Files\LaundryExpedicao'
$okInst = (Test-Path "$instE\LaundryExpedicao.exe") -and (Test-Path "$instE\php\php.exe") -and (Test-Path "$instE\php\vcruntime140.dll") -and -not (Test-Path "$instE\python")
Write-Host "LaundryExpedição instalado em $instE (exe, PHP, VC++ e sem Python): $okInst" -ForegroundColor ($(if ($okInst) { 'Green' } else { 'Red' }))
$r1 = Compare-Retrato $antes (Get-Retrato) 'depois de instalar'

Write-Host 'Desinstalando LaundryExpedição em silêncio…'
$un = Join-Path $instE 'uninstall.exe'
$p = Start-Process $un -ArgumentList '/S' -Wait -PassThru
Start-Sleep -Seconds 3   # o desinstalador NSIS se copia para %TEMP% e termina em segundo plano
$okUn = -not (Test-Path "$instE\LaundryExpedicao.exe")
Write-Host "LaundryExpedição removido: $okUn" -ForegroundColor ($(if ($okUn) { 'Green' } else { 'Red' }))
$r2 = Compare-Retrato $antes (Get-Retrato) 'depois de desinstalar'

if ($okInst -and $okUn -and $r1 -and $r2) { Write-Host "`nRESULTADO: aprovado." -ForegroundColor Green; exit 0 }
Write-Host "`nRESULTADO: reprovado." -ForegroundColor Red; exit 1
