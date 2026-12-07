<?php
declare(strict_types=1);

/*
 * Partes visuais compartilhadas (cabeçalho, rodapé, linhas do checklist).
 * Antes se chamava layout.php; o Bitdefender passou a bloquear esse caminho
 * (30/11/2026, depois dos scripts de credencial), então o nome mudou.
 */

const ICONES = [
    // Contorno 24px, traço 2, na cor do texto.
    'index.php' => '<rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/>',
    'historico.php' => '<path d="M3 12a9 9 0 1 0 3-6.7L3 8"/><path d="M3 3v5h5"/><path d="M12 7v5l3 2"/>',
    'cadastro.php' => '<path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4Z"/>',
];

/** Ícone de cada tipo de equipamento (contorno 24px). */
const ICONES_TIPO = [
    'servidor'   => '<rect x="3" y="3" width="18" height="7" rx="2"/><rect x="3" y="14" width="18" height="7" rx="2"/><path d="M7 6.5h.01M7 17.5h.01"/>',
    'dvr'        => '<path d="M15 10l5-3v10l-5-3"/><rect x="2" y="6" width="13" height="12" rx="2"/>',
    'tv'         => '<rect x="2" y="4" width="20" height="13" rx="2"/><path d="M8 21h8M12 17v4"/>',
    'rede'       => '<rect x="9" y="2" width="6" height="6" rx="1"/><rect x="2" y="16" width="6" height="6" rx="1"/><rect x="16" y="16" width="6" height="6" rx="1"/><path d="M5 16v-3h14v3M12 8v5"/>',
    'link'       => '<circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3a14 14 0 0 1 0 18M12 3a14 14 0 0 0 0 18"/>',
    'sistema'    => '<rect x="3" y="4" width="18" height="16" rx="2"/><path d="M3 9h18M7 6.5h.01M10 6.5h.01"/>',
    'impressora' => '<path d="M6 9V3h12v6"/><rect x="3" y="9" width="18" height="8" rx="2"/><path d="M7 14h10v7H7z"/>',
    'rotina'     => '<rect x="5" y="4" width="14" height="17" rx="2"/><path d="M9 2h6v4H9zM9 12l2 2 4-4"/>',
    'outro'      => '<path d="M21 8l-9-5-9 5 9 5 9-5zM3 8v8l9 5 9-5V8"/>',
];

function icone(string $paths, string $classe = 'ico'): string
{
    return '<svg class="' . $classe . '" viewBox="0 0 24 24" aria-hidden="true">' . $paths . '</svg>';
}

const ICO_STATUS = [
    'ok'       => '<path d="m6 12.5 4 4 8-9"/>',
    'falha'    => '<path d="M7 7l10 10M17 7 7 17"/>',
    'na'       => '<path d="M7 12h10"/>',
    'pendente' => '<circle cx="12" cy="12" r="1.2"/>',
];
const ICO_TESTAR = '<path d="M7 4.5v15l12-7.5z"/>';

function cabecalho(string $titulo, string $ativo, ?int $pendentes = null): void
{
    $links = ['index.php' => 'Hoje', 'historico.php' => 'Histórico', 'cadastro.php' => 'Cadastro'];
    ?><!doctype html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= h($titulo) ?> · Checklist TI</title>
<link rel="stylesheet" href="assets/style.css?v=11">
<link rel="manifest" href="manifest.webmanifest">
<link rel="icon" type="image/png" sizes="192x192" href="assets/icones/icone-192.png">
<meta name="theme-color" content="#0b1120">
<script>if ('serviceWorker' in navigator) navigator.serviceWorker.register('sw.js').catch(() => {});</script>
</head>
<body>
<div class="app">
  <aside class="lateral" id="lateral">
    <div class="produto">
      <a class="marca" href="index.php" aria-label="Checklist TI, ir para Hoje">
        <span class="marca-sinal"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m6 12.5 4 4 8-9"/></svg></span>
        <span class="marca-txt"><span class="marca-nome">Checklist TI</span><span class="produto-escopo">Rotina diária · rede 10.100</span></span>
      </a>
      <button type="button" class="menu-botao" id="menu-botao" aria-expanded="false" aria-controls="nav-principal">Menu</button>
    </div>
    <nav class="nav" id="nav-principal" aria-label="Principal">
      <?php foreach ($links as $href => $rotulo): ?>
        <a href="<?= $href ?>"<?= $ativo === $href ? ' aria-current="page"' : '' ?>>
          <?= icone(ICONES[$href]) ?>
          <span><?= $rotulo ?></span>
          <?php if ($href === 'index.php' && $pendentes): ?><span class="nav-conta num" data-conta="nav-pendente" title="Itens pendentes hoje"><?= $pendentes ?></span><?php endif; ?>
        </a>
      <?php endforeach; ?>
    </nav>
  </aside>
  <main class="tela">
<?php
}

function rodape(array $scripts = []): void
{
    echo "  </main>\n</div>\n";
    foreach (array_merge(['shell.js'], $scripts) as $s) {
        echo '<script src="assets/' . h($s) . '?v=9"></script>' . "\n";
    }
    echo "</body>\n</html>\n";
}

function aviso_flash(): void
{
    $msgs = [
        'salvo' => 'Salvo.',
        'excluido' => 'Excluído.',
        'erro_host' => 'Ping e porta precisam de um IP/host no equipamento. Cadastre o IP primeiro.',
        'erro_campos' => 'Preencha os campos obrigatórios.',
        'erro_porta' => 'Informe uma porta entre 1 e 65535.',
        'erro_url' => 'A URL precisa começar com http:// ou https://',
        'erro_ip' => 'IP/host inválido. Use algo como 192.168.0.10 ou servidor01.',
    ];
    $k = $_GET['msg'] ?? '';
    if (isset($msgs[$k])) {
        $classe = str_starts_with($k, 'erro') ? 'flash flash-erro' : 'flash';
        echo '<p class="' . $classe . '" role="status">' . h($msgs[$k]) . '</p>';
    }
}

/**
 * Botões para entrar no equipamento.
 * Área de trabalho remota: arquivo .rdp (acesso.php) aberto pelo próprio mstsc; marcando
 * "Lembrar de mim" na primeira vez, o Windows guarda a senha e as próximas entram direto.
 * VNC (vnc:// + copia IP), WinSCP (sftp://), Web.
 */
function botoes_acesso(?array $eq): string
{
    if (!$eq) {
        return '';
    }
    $host = h($eq['host']);
    $id = (int) $eq['id'];
    $html = '';
    foreach (acessos_de($eq) as $a) {
        $html .= match ($a) {
            'rdp' => "<a class=\"ctl\" href=\"acesso.php?id={$id}\" title=\"Abrir a Área de trabalho remota de {$host}\">Área de trabalho remota</a>",
            // Abre o TightVNC pelo link vnc:// (registrado com ferramentas/instalar-vnc.ps1)
            // e também copia o IP, para PCs onde o link não foi registrado.
            'vnc' => "<a class=\"ctl\" href=\"vnc://{$host}\" data-copiar=\"{$host}\" title=\"Abrir no TightVNC ({$host})\">VNC</a>",
            'winscp' => "<a class=\"ctl\" href=\"sftp://{$host}/\" title=\"Abrir no WinSCP\">WinSCP</a>",
            'web' => "<a class=\"ctl\" href=\"http://{$host}/\" target=\"_blank\" rel=\"noopener\" title=\"Abrir a página em nova aba\">Web</a>",
            default => '',
        };
    }
    return $html;
}

function rotulo_modo(array $r): string
{
    return match ($r['modo']) {
        'ping'  => 'Ping',
        'porta' => ucfirst($r['alvo'] ?: 'porta'),
        'http'  => 'Página web',
        default => 'Manual',
    };
}

/** Nome curto do teste automático, para caber num selo: Ping, Web, RDP, LDAP… */
function rotulo_curto(array $r): string
{
    if ($r['modo'] === 'ping') {
        return 'Ping';
    }
    if ($r['modo'] === 'http') {
        return 'Web';
    }
    $porta = (int) preg_replace('/\D/', '', (string) $r['alvo']);
    $nomes = [21 => 'FTP', 22 => 'SSH', 53 => 'DNS', 80 => 'HTTP', 389 => 'LDAP', 443 => 'HTTPS', 445 => 'SMB',
              1433 => 'SQL Server', 3306 => 'MySQL', 3389 => 'RDP', 5432 => 'PostgreSQL', 5900 => 'VNC'];
    return $nomes[$porta] ?? ($porta ? "Porta {$porta}" : 'Porta');
}

/**
 * Teste automático: um selo pequeno ("✓ Ping"). Os selos de um equipamento ficam todos numa linha.
 * Clicar no selo abre um balão com o detalhe e as opções (mudar resultado, testar de novo, observação).
 */
function render_selo(array $r, array $partes, bool $removida, bool $temObs): string
{
    $id = (int) $r['id'];
    $status = $r['status'];
    $rotulo = rotulo_curto($r);
    $dica = $r['descricao'] . ($partes ? ' — ' . implode(' · ', $partes) : '');
    ob_start(); ?>
<li class="linha selo st-<?= h($status) ?>" data-id="<?= $id ?>" data-status="<?= h($status) ?>" data-auto="<?= $removida ? '0' : '1' ?>">
  <button type="button" class="selo-btn" data-acao="abrir" aria-expanded="false" title="<?= h($dica) ?>">
    <span class="estado"><?= icone(ICO_STATUS[$status] ?? '') ?></span><?= h($rotulo) ?><?= $temObs ? '<i class="selo-nota" title="Tem observação"></i>' : '' ?>
    <span class="sr"><span class="desc"><?= h($r['descricao']) ?></span>: <?= h(STATUS[$status] ?? $status) ?></span>
  </button>
  <div class="mais balao" hidden>
    <p class="balao-tit"><?= h($r['descricao']) ?></p>
    <p class="sub"><?= h(implode(' · ', $partes)) ?></p>
    <div class="balao-acoes">
      <div class="seg" role="group" aria-label="Resultado: <?= h($r['descricao']) ?>">
        <?php foreach (['ok' => 'OK', 'falha' => 'Falha', 'na' => 'N/A'] as $k => $rot): ?>
          <button type="button" class="seg-<?= $k ?><?= $status === $k ? ' on' : '' ?>" data-acao="marcar" data-status="<?= $k ?>" aria-pressed="<?= $status === $k ? 'true' : 'false' ?>"><?= $rot ?></button>
        <?php endforeach; ?>
      </div>
      <?php if (!$removida): ?><button type="button" class="ctl btn-testar" data-acao="testar">Testar de novo</button><?php endif; ?>
    </div>
    <input class="obs" type="text" value="<?= h($r['obs']) ?>" placeholder="Observação (opcional)" aria-label="Observação: <?= h($r['descricao']) ?>" maxlength="500">
  </div>
</li>
<?php
    return (string) ob_get_clean();
}

/** Uma linha do checklist. Usada na página e devolvida pela API depois de cada ação. */
function render_linha(array $r): string
{
    $id = (int) $r['id'];
    $auto = $r['modo'] !== 'manual';
    $status = $r['status'];
    $removida = $r['verificacao_id'] === null;
    $alvoHttp = $r['modo'] === 'http' ? ($r['alvo'] !== '' ? $r['alvo'] : 'http://' . $r['host'] . '/') : '';

    // Sublinha: como é testado e, depois do teste, o que deu.
    // No teste de porta o resultado já diz a porta ("Porta 445 aberta"); aí o rótulo sai.
    $partes = ($r['modo'] === 'porta' && $r['detalhe'] !== '') ? [] : [rotulo_modo($r)];
    if ($r['detalhe'] !== '') {
        $partes[] = $r['detalhe'];
    }
    if ($r['latencia_ms'] !== null) {
        $partes[] = (int) $r['latencia_ms'] . ' ms';
    }
    if ($r['verificado_em']) {
        $partes[] = 'às ' . hora($r['verificado_em']);
    }
    $temObs = trim($r['obs']) !== '';

    if ($auto) {
        return render_selo($r, $partes, $removida, $temObs);
    }

    ob_start(); ?>
<li class="linha st-<?= h($status) ?>" data-id="<?= $id ?>" data-status="<?= h($status) ?>" data-auto="0">
  <span class="estado" title="<?= h(STATUS[$status] ?? $status) ?>"><?= icone(ICO_STATUS[$status] ?? '') ?><span class="sr"><?= h(STATUS[$status] ?? $status) ?></span></span>
  <button type="button" class="item" data-acao="abrir" aria-expanded="false" title="Clique para mais opções">
    <span class="desc"><?= h($r['descricao']) ?></span>
    <span class="sub num"<?= $alvoHttp ? ' title="' . h($alvoHttp) . '"' : '' ?>><?= h(implode(' · ', $partes)) ?></span>
    <span class="obs-txt"<?= $temObs ? '' : ' hidden' ?>><?= h($r['obs']) ?></span>
  </button>
  <?php if ($status === 'pendente'): ?>
    <div class="rapido">
      <button type="button" class="r-ok" data-acao="marcar" data-status="ok"><?= icone(ICO_STATUS['ok']) ?>OK</button>
      <button type="button" class="r-falha" data-acao="marcar" data-status="falha">Falha</button>
    </div>
  <?php endif; ?>
  <div class="mais" hidden>
    <div class="seg" role="group" aria-label="Resultado: <?= h($r['descricao']) ?>">
      <?php foreach (['ok' => 'OK', 'falha' => 'Falha', 'na' => 'N/A'] as $k => $rot): ?>
        <button type="button" class="seg-<?= $k ?><?= $status === $k ? ' on' : '' ?>" data-acao="marcar" data-status="<?= $k ?>" aria-pressed="<?= $status === $k ? 'true' : 'false' ?>"><?= $rot ?></button>
      <?php endforeach; ?>
    </div>
    <input class="obs" type="text" value="<?= h($r['obs']) ?>" placeholder="Observação (opcional)" aria-label="Observação: <?= h($r['descricao']) ?>" maxlength="500">
  </div>
</li>
<?php
    return (string) ob_get_clean();
}
