# Cria o atalho "Checklist TI" na Area de Trabalho e no Menu Iniciar.
# Ele abre o checklist em janela propria (sem abas nem barra de endereco), como um programa.
# Uso: powershell -ExecutionPolicy Bypass -File ferramentas\instalar-atalho.ps1 [-Url http://servidor/checklist-ti/]
param([string]$Url = 'http://localhost/checklist-ti/')

$edge = @(
    "${env:ProgramFiles(x86)}\Microsoft\Edge\Application\msedge.exe",
    "$env:ProgramFiles\Microsoft\Edge\Application\msedge.exe"
) | Where-Object { Test-Path $_ } | Select-Object -First 1
if (-not $edge) { throw 'Microsoft Edge nao encontrado.' }

# O icone fica numa pasta local, para o atalho nao depender do XAMPP.
$pasta = Join-Path $env:LOCALAPPDATA 'ChecklistTI'
New-Item -ItemType Directory -Force $pasta | Out-Null
$ico = Join-Path $pasta 'checklist.ico'
Copy-Item (Join-Path (Split-Path $PSScriptRoot -Parent) 'assets\icones\checklist.ico') $ico -Force

$shell = New-Object -ComObject WScript.Shell
$destinos = @(
    [Environment]::GetFolderPath('Desktop'),
    [Environment]::GetFolderPath('Programs')
)
foreach ($d in $destinos) {
    $lnk = $shell.CreateShortcut((Join-Path $d 'Checklist TI.lnk'))
    $lnk.TargetPath = $edge
    $lnk.Arguments = "--app=$Url --window-size=1280,860"
    $lnk.IconLocation = "$ico,0"
    $lnk.Description = 'Checklist diario de TI'
    $lnk.Save()
    Write-Output "Atalho criado: $(Join-Path $d 'Checklist TI.lnk')"
}
