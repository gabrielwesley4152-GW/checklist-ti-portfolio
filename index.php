<?php
declare(strict_types=1);

require __DIR__ . '/inc/app.php';
require __DIR__ . '/inc/visual.php';

$data = $_GET['data'] ?? hoje();
if (!data_valida($data) || $data > hoje()) {
    $data = hoje();
}
$ehHoje = $data === hoje();
$ck = $ehHoje ? checklist_de_hoje() : checklist_por_data($data);

if (!$ck) {
    cabecalho(data_curta($data), 'historico.php');
    ?>
    <header class="titulo">
      <div>
        <h1><?= h(data_extenso($data)) ?></h1>
        <p class="achado">Não há checklist registrado neste dia. <a href="historico.php">Voltar ao histórico</a></p>
      </div>
    </header>
    <?php
    rodape();
    exit;
}

$resultados = resultados_do_checklist((int) $ck['id']);
$c = contagem($resultados);
$total = count($resultados);
$feitos = $total - $c['pendente'];
$temAuto = $ehHoje && array_filter($resultados, fn($r) => $r['modo'] !== 'manual' && $r['verificacao_id'] !== null);

// Hora da última rodada de testes automáticos.
$ultimoTeste = null;
foreach ($resultados as $r) {
    if ($r['modo'] !== 'manual' && $r['verificado_em'] && $r['verificado_em'] > (string) $ultimoTeste) {
        $ultimoTeste = $r['verificado_em'];
    }
}

// Cadastro atual: botões de acesso e Editar usam o IP de agora, não o do dia.
$equipamentos = array_column(db()->query('SELECT * FROM equipamentos')->fetchAll(), null, 'id');

$grupos = [];
foreach ($resultados as $r) {
    $chave = ($r['equipamento_id'] ?? 0) . '|' . $r['equipamento'];
    $grupos[$chave] ??= ['id' => (int) ($r['equipamento_id'] ?? 0), 'nome' => $r['equipamento'], 'tipo' => $r['tipo'], 'host' => $r['host'], 'itens' => []];
    $grupos[$chave]['itens'][] = $r;
}
$grupos = array_values($grupos);

/** A frase que responde "o que precisa de atenção?". O app.js monta a mesma frase ao vivo. */
function achado(array $resultados, array $c): string
{
    $falhas = array_values(array_filter($resultados, fn($r) => $r['status'] === 'falha'));
    if ($falhas) {
        $nomes = array_map(fn($r) => $r['equipamento'] . ' (' . $r['descricao'] . ')', array_slice($falhas, 0, 2));
        $resto = count($falhas) - count($nomes);
        $txt = (count($falhas) === 1 ? '1 falha: ' : count($falhas) . ' falhas: ') . implode(', ', $nomes);
        return $txt . ($resto > 0 ? " e mais {$resto}" : '') . '.';
    }
    if ($c['pendente'] > 0) {
        return 'Nenhuma falha até agora. ' . ($c['pendente'] === 1 ? 'Falta 1 item.' : "Faltam {$c['pendente']} itens.");
    }
    return 'Tudo verificado, nenhuma falha.';
}

cabecalho($ehHoje ? 'Hoje' : data_curta($data), $ehHoje ? 'index.php' : 'historico.php', $ehHoje ? $c['pendente'] : null);
?>
<div class="dia" data-checklist="<?= (int) $ck['id'] ?>">
  <header class="titulo">
    <div>
      <h1><?= $ehHoje ? 'Hoje' : 'Checklist de ' . h(data_curta($data)) ?></h1>
      <p class="data"><?= h(data_extenso($data)) ?><span id="finalizado"<?= $ck['finalizado_em'] ? '' : ' hidden' ?>> · finalizado às <span><?= h(hora($ck['finalizado_em'])) ?></span></span></p>
      <p class="achado<?= $c['falha'] ? ' tem-falha' : '' ?>" id="achado" aria-live="polite"><?= h(achado($resultados, $c)) ?></p>
    </div>
    <div class="titulo-acoes">
      <button type="button" class="btn btn-sec" id="finalizar" data-finalizado="<?= $ck['finalizado_em'] ? '1' : '0' ?>"><?= $ck['finalizado_em'] ? 'Reabrir dia' : 'Finalizar dia' ?></button>
      <?php if ($temAuto): ?>
        <button type="button" class="btn btn-prim" id="rodar-todos"<?= $ultimoTeste ? '' : ' data-rodar-ao-abrir="1"' ?>><?= icone(ICO_TESTAR) ?><span>Rodar testes</span></button>
      <?php endif; ?>
    </div>
  </header>

  <?php if (!$grupos): ?>
    <div class="painel vazio-bloco">
      <p>Nenhuma verificação cadastrada ainda.</p>
      <a class="btn btn-prim" href="cadastro.php">Cadastrar equipamentos</a>
    </div>
  <?php else: ?>

  <!-- Indicadores do dia -->
  <section class="kpis" aria-label="Resumo do dia">
    <div class="kpi kpi-prog">
      <div class="kpi-topo"><span class="kpi-rot">Andamento</span><span class="kpi-meta num" id="ultimo-teste"><?= $ultimoTeste ? 'Testes às ' . h(hora($ultimoTeste)) : 'Testes ainda não rodaram' ?></span></div>
      <p class="kpi-num num"><span data-conta="pct"><?= $total ? (int) round($feitos / $total * 100) : 0 ?></span><small>%</small></p>
      <div class="barra" role="progressbar" aria-label="Itens verificados" aria-valuemin="0" aria-valuemax="<?= $total ?>" aria-valuenow="<?= $feitos ?>">
        <span class="barra-ok" style="width: <?= $total ? $c['ok'] / $total * 100 : 0 ?>%"></span><span class="barra-na" style="width: <?= $total ? $c['na'] / $total * 100 : 0 ?>%"></span><span class="barra-falha" style="width: <?= $total ? $c['falha'] / $total * 100 : 0 ?>%"></span>
      </div>
      <p class="kpi-sub num"><span data-conta="feitos"><?= $feitos ?></span> de <?= $total ?> itens verificados</p>
    </div>
    <button type="button" class="kpi kpi-ok" data-filtro-atalho="ok"><span class="kpi-rot"><?= icone(ICO_STATUS['ok']) ?>OK</span><span class="kpi-num num" data-conta="ok"><?= $c['ok'] ?></span><span class="kpi-sub">funcionando</span></button>
    <button type="button" class="kpi kpi-falha" data-filtro-atalho="falha"><span class="kpi-rot"><?= icone(ICO_STATUS['falha']) ?>Falhas</span><span class="kpi-num num" data-conta="falha"><?= $c['falha'] ?></span><span class="kpi-sub">precisam de atenção</span></button>
    <button type="button" class="kpi kpi-pend" data-filtro-atalho="pendente"><span class="kpi-rot"><?= icone('<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>') ?>Pendentes</span><span class="kpi-num num" data-conta="pendente"><?= $c['pendente'] ?></span><span class="kpi-sub">faltam verificar</span></button>
  </section>

  <p class="filtro-ativo" id="filtro-ativo" hidden><span></span> <button type="button" class="txt" id="mostrar-todos">Mostrar todos</button></p>

  <div class="grupos">
    <?php foreach ($grupos as $i => $g):
        $eq = $equipamentos[$g['id']] ?? null; ?>
      <section class="painel grupo" id="g<?= $i ?>" data-tipo="<?= h($g['tipo']) ?>" aria-labelledby="g<?= $i ?>-nome">
        <header class="grupo-cab">
          <span class="grupo-ico"><?= icone(ICONES_TIPO[$g['tipo']] ?? ICONES_TIPO['outro']) ?></span>
          <div class="grupo-id">
            <h2 id="g<?= $i ?>-nome"><?= h($g['nome']) ?></h2>
            <p class="grupo-sub"><?php if ($g['host'] !== ''): ?><code class="host"><?= h($g['host']) ?></code> · <?php endif; ?><?= h(TIPOS[$g['tipo']] ?? $g['tipo']) ?></p>
          </div>
          <span class="grupo-badge" data-badge></span>
          <?php if ($eq): ?>
            <details class="menu">
              <summary class="ib" title="Acessar ou editar" aria-label="Opções de <?= h($g['nome']) ?>"><?= icone('<circle cx="5" cy="12" r="1.3"/><circle cx="12" cy="12" r="1.3"/><circle cx="19" cy="12" r="1.3"/>') ?></summary>
              <div class="menu-lista">
                <?= botoes_acesso($eq) ?>
                <a class="ctl" href="cadastro.php?editar_eq=<?= (int) $g['id'] ?>&amp;voltar=hoje#novo-eq">Editar equipamento</a>
              </div>
            </details>
          <?php endif; ?>
        </header>
        <?php
        $autos = array_filter($g['itens'], fn($r) => $r['modo'] !== 'manual');
        $manuais = array_filter($g['itens'], fn($r) => $r['modo'] === 'manual');
        ?>
        <?php if ($autos): ?>
          <ul class="selos" aria-label="Testes automáticos">
            <?php foreach ($autos as $r) echo render_linha($r); ?>
          </ul>
        <?php endif; ?>
        <?php if ($manuais): ?>
          <ul class="linhas">
            <?php foreach ($manuais as $r) echo render_linha($r); ?>
          </ul>
        <?php endif; ?>
      </section>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>

  <section class="painel anotacoes" aria-labelledby="obs-dia-titulo">
    <div class="anot-cab">
      <h2 id="obs-dia-titulo"><label for="obs-dia">Anotações do dia</label></h2>
      <span class="salvo" id="obs-dia-salvo" hidden>Salvo</span>
    </div>
    <textarea id="obs-dia" rows="3" maxlength="5000" placeholder="Ocorrências, chamados abertos, o que ficou para depois"><?= h($ck['obs']) ?></textarea>
  </section>
</div>
<?php rodape(['atalhos.js', 'app.js']);
