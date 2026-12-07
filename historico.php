<?php
declare(strict_types=1);

require __DIR__ . '/inc/app.php';
require __DIR__ . '/inc/visual.php';

$pdo = db();

$dias = $pdo->query(<<<SQL
    SELECT c.id, c.data, c.finalizado_em,
        SUM(r.status = 'ok') AS ok,
        SUM(r.status = 'falha') AS falha,
        SUM(r.status = 'na') AS na,
        SUM(r.status = 'pendente') AS pendente,
        COUNT(r.id) AS total
    FROM checklists c LEFT JOIN resultados r ON r.checklist_id = c.id
    GROUP BY c.id
    ORDER BY c.data DESC
    LIMIT 90
SQL)->fetchAll();

$desde = date('Y-m-d', strtotime('-30 days'));
$st = $pdo->prepare(<<<SQL
    SELECT r.equipamento, r.descricao, COUNT(*) AS vezes, MAX(c.data) AS ultima
    FROM resultados r JOIN checklists c ON c.id = r.checklist_id
    WHERE r.status = 'falha' AND c.data >= ?
    GROUP BY r.equipamento, r.descricao
    ORDER BY vezes DESC, ultima DESC
    LIMIT 10
SQL);
$st->execute([$desde]);
$recorrentes = $st->fetchAll();

cabecalho('Histórico', 'historico.php');
?>
<div class="titulo-pag">
  <div>
    <h1>Histórico</h1>
    <p>Os últimos 90 dias de checklist. Clique no dia para ver o que foi verificado.</p>
  </div>
</div>

<div class="hist-grade">
<section class="cartao" aria-labelledby="dias-titulo">
  <h2 id="dias-titulo">Dias</h2>
  <?php if (!$dias): ?>
    <p class="eq-info">Nenhum checklist ainda. O primeiro é criado quando você abre a tela Hoje.</p>
  <?php else: ?>
    <div class="rolagem">
      <table class="tabela">
        <thead><tr><th>Dia</th><th class="num">OK</th><th class="num">Falhas</th><th class="num">N/A</th><th class="num">Pendentes</th><th class="num">Finalizado</th></tr></thead>
        <tbody>
          <?php foreach ($dias as $d): ?>
            <tr>
              <td><a href="index.php?data=<?= h($d['data']) ?>"><?= h(data_extenso($d['data'])) ?></a></td>
              <td class="num<?= $d['ok'] ? ' st-texto-ok' : ' zero' ?>"><?= (int) $d['ok'] ?></td>
              <td class="num<?= $d['falha'] ? ' st-texto-falha' : ' zero' ?>"><?= (int) $d['falha'] ?></td>
              <td class="num<?= $d['na'] ? '' : ' zero' ?>"><?= (int) $d['na'] ?></td>
              <td class="num<?= $d['pendente'] ? ' st-texto-pend' : ' zero' ?>"><?= (int) $d['pendente'] ?></td>
              <td class="num"><?= $d['finalizado_em'] ? h(hora($d['finalizado_em'])) : '<span class="zero">—</span>' ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</section>

<section class="cartao" aria-labelledby="rec-titulo">
  <h2 id="rec-titulo">Falhas que mais se repetem</h2>
  <p class="eq-info">Últimos 30 dias</p>
  <?php if (!$recorrentes): ?>
    <p class="vazio-filtro">Nenhuma falha registrada nos últimos 30 dias.</p>
  <?php else: ?>
    <div class="rolagem">
      <table class="tabela">
        <thead><tr><th>Equipamento e verificação</th><th class="num">Vezes</th><th class="num">Última</th></tr></thead>
        <tbody>
          <?php foreach ($recorrentes as $f): ?>
            <tr>
              <td><?= h($f['equipamento']) ?><br><span class="sub"><?= h($f['descricao']) ?></span></td>
              <td class="num st-texto-falha"><?= (int) $f['vezes'] ?></td>
              <td class="num"><a href="index.php?data=<?= h($f['ultima']) ?>"><?= h(data_curta($f['ultima'])) ?></a></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</section>
</div>
<?php rodape();
