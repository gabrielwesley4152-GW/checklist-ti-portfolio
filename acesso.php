<?php
declare(strict_types=1);

/*
 * Gera um arquivo .rdp para abrir a Área de trabalho remota do equipamento.
 * O Windows abre .rdp direto no mstsc. Entra direto com a senha salva no Windows para cada IP (cmdkey /add:TERMSRV/<IP>).
 */

require __DIR__ . '/inc/app.php';

$st = db()->prepare('SELECT * FROM equipamentos WHERE id = ?');
$st->execute([(int) ($_GET['id'] ?? 0)]);
$eq = uma_linha($st);

if (!$eq || !in_array('rdp', acessos_de($eq), true)) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Equipamento sem acesso remoto cadastrado.';
    exit;
}

$nomeArquivo = trim((string) preg_replace('/[^A-Za-z0-9._-]+/', '-', (string) iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $eq['nome'])), '-') ?: 'acesso';

$linhas = [
    'full address:s:' . $eq['host'],
    // Entra direto com a senha salva no Windows (TERMSRV/<IP>, gravada pelo 'Lembrar-me' ou pelo cmdkey).
    // Sem senha salva para o IP, o mstsc tenta o login do Windows e o servidor recusa (Motivo 7943).
    'prompt for credentials:i:0',
    'screen mode id:i:2',
    'use multimon:i:0',
    'redirectclipboard:i:1',
];

$conteudo = implode("\r\n", $linhas) . "\r\n";

// Assina o .rdp com o certificado "Checklist TI - RDP" (ferramentas/instalar-assinatura-rdp.ps1),
// para o Windows mostrar o publicador conhecido em vez de "conexão remota desconhecida".
// Sem o certificado, ou se o rdpsign falhar, entrega o arquivo sem assinatura (abre do mesmo jeito).
$assinado = false;
$impressao = @file_get_contents(__DIR__ . '/data/rdp-sha256.txt');
// Impressão SHA-1 do certificado: o rdpsign /sha256 localiza por ela (ver instalar-assinatura-rdp.ps1).
if ($impressao !== false && preg_match('/^[A-F0-9]{40}$/', trim($impressao))) {
    $tmp = tempnam(sys_get_temp_dir(), 'rdp');
    $arq = $tmp . '.rdp';
    rename($tmp, $arq);
    file_put_contents($arq, $conteudo);
    $rdpsign = getenv('SystemRoot') . '\\System32\\rdpsign.exe';
    exec('"' . $rdpsign . '" /sha256 ' . trim($impressao) . ' ' . escapeshellarg($arq) . ' 2>&1', $saida, $codigo);
    if ($codigo === 0) {
        $conteudo = (string) file_get_contents($arq);
        $assinado = true;
    } else {
        error_log('checklist-ti: rdpsign falhou (' . $codigo . '): ' . implode(' ', $saida));
    }
    @unlink($arq);
}

header('Content-Type: application/x-rdp');
header('Content-Disposition: attachment; filename="' . $nomeArquivo . '.rdp"');
header('Cache-Control: no-store');
header('X-Rdp-Assinado: ' . ($assinado ? 'sim' : 'nao'));
echo $conteudo;
