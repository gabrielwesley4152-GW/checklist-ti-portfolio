# Abre o TightVNC Viewer a partir de um link vnc://IP[:porta]
# Registrado no Windows pelo instalar-vnc.ps1 (só para o usuário atual).
param([string]$Url = '')

$viewer = 'C:\Program Files\TightVNC\tvnviewer.exe'

# Aceita só vnc://host ou vnc://host:porta. Qualquer outra coisa é ignorada,
# para um link estranho de alguma página não virar comando.
if ($Url -notmatch '^vnc://(?<host>[A-Za-z0-9.-]{1,253})(:(?<porta>\d{1,5}))?/?$') {
    exit 1
}
$alvo = $Matches['host']
if ($Matches['porta']) {
    $porta = [int]$Matches['porta']
    if ($porta -lt 1 -or $porta -gt 65535) { exit 1 }
    $alvo = "${alvo}::$porta"
}

Start-Process -FilePath $viewer -ArgumentList $alvo
