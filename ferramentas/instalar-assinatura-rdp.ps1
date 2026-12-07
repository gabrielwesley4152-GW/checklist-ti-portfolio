# Faz o Checklist TI entregar arquivos .rdp ASSINADOS, para o Windows reconhecer o publicador
# "Checklist TI" em vez de mostrar "Cuidado: conexão remota desconhecida".
#
# Rode como administrador NO PC QUE SERVE O CHECKLIST (o do XAMPP):
#   powershell -ExecutionPolicy Bypass -File instalar-assinatura-rdp.ps1
#
# O que faz:
#  1. Cria um certificado "Checklist TI - RDP" no repositório do computador (só este PC tem a chave).
#  2. Confia nele neste PC (Autoridades Raiz e Editores Confiáveis) e o registra como publicador
#     confiável de .rdp (política TrustedCertThumbprints).
#  3. Grava a impressão digital SHA-256 em data\rdp-sha256.txt; o acesso.php usa o rdpsign com ela.
# Qualquer outro .rdp sem essa assinatura continua mostrando o aviso normal.
#
# Para desfazer: apague o certificado "Checklist TI - RDP" em certlm.msc (Pessoal, Raiz, Editores
# Confiáveis), o valor TrustedCertThumbprints e o arquivo data\rdp-sha256.txt.
param([string]$Checklist = 'C:\xampp\htdocs\checklist-ti')

$ErrorActionPreference = 'Stop'
$nome = 'Checklist TI - RDP'

$cert = Get-ChildItem Cert:\LocalMachine\My | Where-Object { $_.Subject -eq "CN=$nome" -and $_.NotAfter -gt (Get-Date).AddDays(30) } | Select-Object -First 1
if (-not $cert) {
    $cert = New-SelfSignedCertificate -Subject "CN=$nome" -FriendlyName $nome `
        -CertStoreLocation Cert:\LocalMachine\My -KeyUsage DigitalSignature `
        -TextExtension @('2.5.29.37={text}1.3.6.1.5.5.7.3.1') -KeyExportPolicy NonExportable `
        -HashAlgorithm SHA256 -NotAfter (Get-Date).AddYears(10)
}

# Confiança só neste PC.
foreach ($loja in 'Root', 'TrustedPublisher') {
    $st = New-Object System.Security.Cryptography.X509Certificates.X509Store $loja, 'LocalMachine'
    $st.Open('ReadWrite')
    $pub = New-Object System.Security.Cryptography.X509Certificates.X509Certificate2 (, $cert.RawData)
    $st.Add($pub)
    $st.Close()
}

# Publicador confiável de .rdp (mantém outros que já existirem).
$chave = 'HKLM:\SOFTWARE\Policies\Microsoft\Windows NT\Terminal Services'
New-Item -Path $chave -Force | Out-Null
$atual = (Get-ItemProperty -Path $chave -Name TrustedCertThumbprints -ErrorAction SilentlyContinue).TrustedCertThumbprints
$lista = @("$atual".Split(',') | Where-Object { $_ }) + $cert.Thumbprint | Sort-Object -Unique
Set-ItemProperty -Path $chave -Name TrustedCertThumbprints -Value ($lista -join ',')

# Impressão para o rdpsign. Apesar da opção se chamar /sha256, o rdpsign do Windows 11
# localiza o certificado pela impressão SHA-1 (a "Thumbprint" comum); com o SHA-256 dá 0x80092004.
New-Item -ItemType Directory -Force (Join-Path $Checklist 'data') | Out-Null
[IO.File]::WriteAllText((Join-Path $Checklist 'data\rdp-sha256.txt'), $cert.Thumbprint)

Write-Output "Certificado: $($cert.Thumbprint)"
