<?php
declare(strict_types=1);

/*
 * Testes automáticos. Cada função devolve:
 *   ['status' => 'ok'|'falha', 'detalhe' => string, 'latencia_ms' => ?int]
 */

function host_valido(string $host): bool
{
    if (filter_var($host, FILTER_VALIDATE_IP)) {
        return true;
    }
    return (bool) preg_match('/^(?=.{1,253}$)[A-Za-z0-9]([A-Za-z0-9-]{0,62}[A-Za-z0-9])?(\.[A-Za-z0-9]([A-Za-z0-9-]{0,62}[A-Za-z0-9])?)*$/', $host);
}

/** Mensagens do Windows vêm em CP850/Windows-1252; garante UTF-8 para o JSON. */
function utf8(string $s): string
{
    if (mb_check_encoding($s, 'UTF-8')) {
        return $s;
    }
    $conv = @iconv('CP850', 'UTF-8//IGNORE', $s);
    return $conv !== false ? $conv : mb_convert_encoding($s, 'UTF-8', 'Windows-1252');
}

function resultado_teste(string $status, string $detalhe, ?int $latencia = null): array
{
    return ['status' => $status, 'detalhe' => $detalhe, 'latencia_ms' => $latencia];
}

function testar_ping(string $host): array
{
    if ($host === '' || !host_valido($host)) {
        return resultado_teste('falha', 'Equipamento sem IP/host válido no cadastro');
    }
    $windows = PHP_OS_FAMILY === 'Windows';
    $cmd = $windows
        ? 'ping -n 2 -w 1000 ' . escapeshellarg($host)
        : 'ping -c 2 -W 1 ' . escapeshellarg($host);
    $saida = [];
    exec($cmd . ' 2>&1', $saida);
    $texto = utf8(implode("\n", $saida));

    // "TTL=" só aparece em resposta real (o "Host de destino inacessível" não tem),
    // e é igual em qualquer idioma do Windows.
    $respostas = preg_match_all('/TTL=/i', $texto);
    if ($respostas > 0) {
        preg_match_all('/(?:tempo|time)\s*([=<])\s*(\d+(?:[.,]\d+)?)\s*ms/i', $texto, $m, PREG_SET_ORDER);
        $tempos = array_map(fn($x) => $x[1] === '<' ? 0.0 : (float) str_replace(',', '.', $x[2]), $m);
        $media = $tempos ? (int) round(array_sum($tempos) / count($tempos)) : null;
        $detalhe = $respostas >= 2 ? 'Respondeu' : "Respondeu {$respostas} de 2";
        return resultado_teste('ok', $detalhe, $media);
    }
    if (preg_match('/n[ãa]o p[ôo]de encontrar|could not find|unknown host/i', $texto)) {
        return resultado_teste('falha', 'Nome não encontrado (DNS)');
    }
    if (preg_match('/inacess[íi]vel|unreachable/i', $texto)) {
        return resultado_teste('falha', 'Host de destino inacessível');
    }
    return resultado_teste('falha', 'Sem resposta ao ping');
}

function testar_porta(string $host, int $porta): array
{
    if ($host === '' || !host_valido($host)) {
        return resultado_teste('falha', 'Equipamento sem IP/host válido no cadastro');
    }
    if ($porta < 1 || $porta > 65535) {
        return resultado_teste('falha', 'Porta inválida no cadastro');
    }
    $inicio = microtime(true);
    $sock = @fsockopen($host, $porta, $errno, $errstr, 3.0);
    $ms = (int) round((microtime(true) - $inicio) * 1000);
    if ($sock) {
        fclose($sock);
        return resultado_teste('ok', "Porta {$porta} aberta", $ms);
    }
    $motivo = $errstr !== '' ? utf8($errstr) : 'sem resposta';
    if ($errno === 10061 || $errno === 111) {
        $motivo = 'conexão recusada';
    } elseif ($errno === 10060 || $errno === 110) {
        $motivo = 'tempo esgotado';
    }
    return resultado_teste('falha', "Porta {$porta} fechada ({$motivo})", null);
}

function testar_http(string $url): array
{
    if (!preg_match('#^https?://#i', $url) || !filter_var($url, FILTER_VALIDATE_URL)) {
        return resultado_teste('falha', 'URL inválida no cadastro');
    }
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS => 3,
        CURLOPT_CONNECTTIMEOUT => 4,
        CURLOPT_TIMEOUT => 8,
        // DVRs e servidores internos costumam ter certificado próprio.
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_SSL_VERIFYHOST => 0,
        CURLOPT_USERAGENT => 'ChecklistTI/1.0',
        CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
    ]);
    curl_exec($ch);
    $codigo = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $ms = (int) round(curl_getinfo($ch, CURLINFO_TOTAL_TIME) * 1000);
    $erro = curl_error($ch);
    curl_close($ch);

    if ($codigo === 0) {
        return resultado_teste('falha', 'Não abriu: ' . ($erro !== '' ? utf8($erro) : 'sem resposta'));
    }
    if ($codigo >= 200 && $codigo < 400) {
        return resultado_teste('ok', "Abriu (HTTP {$codigo})", $ms);
    }
    if ($codigo === 401 || $codigo === 403) {
        // Página respondeu e pediu login: o equipamento está no ar.
        return resultado_teste('ok', "Respondeu pedindo login (HTTP {$codigo})", $ms);
    }
    return resultado_teste('falha', "Respondeu com erro HTTP {$codigo}", $ms);
}

/** Roda o teste de uma verificação cadastrada. */
function executar_teste(array $verificacao, string $host): array
{
    return match ($verificacao['modo']) {
        'ping'  => testar_ping($host),
        'porta' => testar_porta($host, (int) $verificacao['porta']),
        'http'  => testar_http(trim((string) $verificacao['url']) !== '' ? (string) $verificacao['url'] : "http://{$host}/"),
        default => resultado_teste('falha', 'Verificação manual não tem teste automático'),
    };
}
