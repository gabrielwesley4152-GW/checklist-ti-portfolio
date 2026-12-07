# Faz os links vnc:// abrirem o TightVNC Viewer (só para o usuário atual, sem admin).
# Rode uma vez em cada PC onde for usar o Checklist TI:
#   powershell -ExecutionPolicy Bypass -File instalar-vnc.ps1
# Para desfazer: Remove-Item -Recurse HKCU:\Software\Classes\vnc

$destino = Join-Path $env:LOCALAPPDATA 'ChecklistTI'
New-Item -ItemType Directory -Force $destino | Out-Null
Copy-Item (Join-Path $PSScriptRoot 'abrir-vnc.ps1') (Join-Path $destino 'abrir-vnc.ps1') -Force
$script = Join-Path $destino 'abrir-vnc.ps1'

$raiz = 'HKCU:\Software\Classes\vnc'
New-Item -Path "$raiz\shell\open\command" -Force | Out-Null
Set-ItemProperty -Path $raiz -Name '(default)' -Value 'URL:VNC (TightVNC)'
Set-ItemProperty -Path $raiz -Name 'URL Protocol' -Value ''
Set-ItemProperty -Path "$raiz\shell\open\command" -Name '(default)' `
    -Value "powershell.exe -NoProfile -ExecutionPolicy Bypass -WindowStyle Hidden -File `"$script`" `"%1`""

Write-Output "Link vnc:// registrado. Script em $script"
