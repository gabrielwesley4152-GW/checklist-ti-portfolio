# Gera os ícones do app (PNG 192/512 + .ico) a partir do mesmo desenho da marca:
# quadrado arredondado escuro com o "check" em branco.
# Uso: powershell -ExecutionPolicy Bypass -File ferramentas\gerar-icones.ps1
Add-Type -AssemblyName System.Drawing
$raiz = Split-Path $PSScriptRoot -Parent
$dest = Join-Path $raiz 'assets\icones'
New-Item -ItemType Directory -Force $dest | Out-Null

function Novo-Icone([int]$tam, [string]$arquivo) {
    $bmp = New-Object System.Drawing.Bitmap $tam, $tam
    $g = [System.Drawing.Graphics]::FromImage($bmp)
    $g.SmoothingMode = 'AntiAlias'
    $g.Clear([System.Drawing.Color]::Transparent)
    $s = $tam / 24.0
    # Fundo: quadrado de 24 com cantos de raio 5 (mesma proporção do SVG da marca)
    $r = 5 * $s; $d = 2 * $r
    $p = New-Object System.Drawing.Drawing2D.GraphicsPath
    $p.AddArc(0, 0, $d, $d, 180, 90)
    $p.AddArc($tam - $d, 0, $d, $d, 270, 90)
    $p.AddArc($tam - $d, $tam - $d, $d, $d, 0, 90)
    $p.AddArc(0, $tam - $d, $d, $d, 90, 90)
    $p.CloseFigure()
    $g.FillPath((New-Object System.Drawing.SolidBrush ([System.Drawing.Color]::FromArgb(255, 26, 29, 33))), $p)
    # Check: M7 12.5 L10.25 15.75 L17 9
    $caneta = New-Object System.Drawing.Pen ([System.Drawing.Color]::White), (2.2 * $s)
    $caneta.StartCap = 'Round'; $caneta.EndCap = 'Round'; $caneta.LineJoin = 'Round'
    $pts = [System.Drawing.PointF[]]@(
        (New-Object System.Drawing.PointF (7 * $s), (12.5 * $s)),
        (New-Object System.Drawing.PointF (10.25 * $s), (15.75 * $s)),
        (New-Object System.Drawing.PointF (17 * $s), (9 * $s)))
    $g.DrawLines($caneta, $pts)
    $g.Dispose()
    $bmp.Save($arquivo, [System.Drawing.Imaging.ImageFormat]::Png)
    $bmp.Dispose()
}

Novo-Icone 192 (Join-Path $dest 'icone-192.png')
Novo-Icone 512 (Join-Path $dest 'icone-512.png')
$png256 = Join-Path $env:TEMP 'checklist-icone-256.png'
Novo-Icone 256 $png256

# .ico com uma imagem PNG 256x256 embutida (formato aceito pelo Windows Vista+)
$dados = [System.IO.File]::ReadAllBytes($png256)
$ms = New-Object System.IO.MemoryStream
$w = New-Object System.IO.BinaryWriter $ms
$w.Write([uint16]0); $w.Write([uint16]1); $w.Write([uint16]1)          # cabeçalho: 1 imagem
$w.Write([byte]0); $w.Write([byte]0); $w.Write([byte]0); $w.Write([byte]0) # 256x256, sem paleta
$w.Write([uint16]1); $w.Write([uint16]32)                              # planos, bits
$w.Write([uint32]$dados.Length); $w.Write([uint32]22)                  # tamanho, deslocamento
$w.Write($dados); $w.Flush()
[System.IO.File]::WriteAllBytes((Join-Path $dest 'checklist.ico'), $ms.ToArray())
Remove-Item $png256
Write-Output "Icones gerados em $dest"
