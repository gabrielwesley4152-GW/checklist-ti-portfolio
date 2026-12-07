<?php
declare(strict_types=1);

require __DIR__ . '/inc/app.php';
require __DIR__ . '/inc/testes.php';
require __DIR__ . '/inc/visual.php';

$pdo = db();

function equipamento(int $id): ?array
{
    $st = db()->prepare('SELECT * FROM equipamentos WHERE id = ?');
    $st->execute([$id]);
    return uma_linha($st);
}

function verificacao(int $id): ?array
{
    $st = db()->prepare('SELECT * FROM verificacoes WHERE id = ?');
    $st->execute([$id]);
    return uma_linha($st);
}

function proxima_ordem(string $sql, array $params = []): int
{
    $st = db()->prepare($sql);
    $st->execute($params);
    return (int) $st->fetchColumn() + 10;
}

function volta(string $msg, ?int $ancora = null, string $extra = ''): never
{
    // Veio do botão Editar da tela Hoje: depois de salvar, volta para lá.
    if (($_POST['voltar'] ?? '') === 'hoje' && $msg === 'salvo') {
        redirecionar('index.php');
    }
    if (($_POST['voltar'] ?? '') === 'hoje') {
        $extra .= '&voltar=hoje';
    }
    redirecionar('cadastro.php?msg=' . urlencode($msg) . $extra . ($ancora ? '#eq-' . $ancora : ''));
}

/* ---------- Ações (POST) ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $acao = $_POST['acao'] ?? '';
    $id = (int) ($_POST['id'] ?? 0);

    switch ($acao) {
        case 'salvar_eq': {
            $nome = trim((string) ($_POST['nome'] ?? ''));
            $tipo = (string) ($_POST['tipo'] ?? 'outro');
            $host = trim((string) ($_POST['host'] ?? ''));
            $local = trim((string) ($_POST['local'] ?? ''));
            $obs = trim((string) ($_POST['obs'] ?? ''));
            $ordemTxt = trim((string) ($_POST['ordem'] ?? ''));
            $acessos = $host === '' ? '' : implode(',', array_intersect(array_keys(ACESSOS), (array) ($_POST['acessos'] ?? [])));
            if ($nome === '' || !isset(TIPOS[$tipo])) {
                volta('erro_campos', null, $id ? "&editar_eq={$id}" : '');
            }
            if ($host !== '' && !host_valido($host)) {
                volta('erro_ip', null, $id ? "&editar_eq={$id}" : '');
            }
            if ($id) {
                $ordem = $ordemTxt !== '' ? (int) $ordemTxt : (int) (equipamento($id)['ordem'] ?? 0);
                $pdo->prepare('UPDATE equipamentos SET nome = ?, tipo = ?, host = ?, local = ?, obs = ?, ordem = ?, acessos = ? WHERE id = ?')
                    ->execute([$nome, $tipo, $host, $local, $obs, $ordem, $acessos, $id]);
                volta('salvo', $id);
            }
            $ordem = $ordemTxt !== '' ? (int) $ordemTxt : proxima_ordem('SELECT COALESCE(MAX(ordem), 0) FROM equipamentos');
            $pdo->prepare('INSERT INTO equipamentos (nome, tipo, host, local, obs, ordem, acessos) VALUES (?, ?, ?, ?, ?, ?, ?)')
                ->execute([$nome, $tipo, $host, $local, $obs, $ordem, $acessos]);
            $novoId = (int) $pdo->lastInsertId();
            if (!empty($_POST['sugestoes']) && isset(SUGESTOES[$tipo])) {
                $ins = $pdo->prepare('INSERT INTO verificacoes (equipamento_id, modo, descricao, porta, ordem) VALUES (?, ?, ?, ?, ?)');
                foreach (SUGESTOES[$tipo] as $i => [$modo, $desc, $porta]) {
                    // Sem IP não dá para pingar: só entram as sugestões manuais.
                    if ($host === '' && $modo !== 'manual') {
                        continue;
                    }
                    $ins->execute([$novoId, $modo, $desc, $porta, ($i + 1) * 10]);
                }
            }
            volta('salvo', $novoId);
        }
        case 'ativo_eq':
            $pdo->prepare('UPDATE equipamentos SET ativo = 1 - ativo WHERE id = ?')->execute([$id]);
            volta('salvo', $id);
        case 'excluir_eq':
            $pdo->prepare('DELETE FROM equipamentos WHERE id = ?')->execute([$id]);
            volta('excluido');

        case 'salvar_ve': {
            $eqId = (int) ($_POST['equipamento_id'] ?? 0);
            $eq = equipamento($eqId);
            $modo = (string) ($_POST['modo'] ?? '');
            $desc = trim((string) ($_POST['descricao'] ?? ''));
            $portaTxt = trim((string) ($_POST['porta'] ?? ''));
            $url = trim((string) ($_POST['url'] ?? ''));
            $ordemTxt = trim((string) ($_POST['ordem'] ?? ''));
            $extra = $id ? "&editar_ve={$id}" : '';
            if (!$eq || !isset(MODOS[$modo])) {
                volta('erro_campos', $eqId ?: null, $extra);
            }
            if (in_array($modo, ['ping', 'porta'], true) && $eq['host'] === '') {
                volta('erro_host', $eqId, $extra);
            }
            $porta = null;
            if ($modo === 'porta') {
                $porta = (int) $portaTxt;
                if ($porta < 1 || $porta > 65535) {
                    volta('erro_porta', $eqId, $extra);
                }
            }
            if ($modo === 'http') {
                if ($url !== '' && (!preg_match('#^https?://#i', $url) || !filter_var($url, FILTER_VALIDATE_URL))) {
                    volta('erro_url', $eqId, $extra);
                }
                if ($url === '' && $eq['host'] === '') {
                    volta('erro_host', $eqId, $extra);
                }
            } else {
                $url = '';
            }
            if ($desc === '') {
                $desc = match ($modo) {
                    'ping' => 'Responde ao ping',
                    'porta' => "Porta {$porta} respondendo",
                    'http' => 'Página web abrindo',
                    default => '',
                };
                if ($desc === '') {
                    volta('erro_campos', $eqId, $extra);
                }
            }
            if ($id) {
                $ordem = $ordemTxt !== '' ? (int) $ordemTxt : (int) (verificacao($id)['ordem'] ?? 0);
                $pdo->prepare('UPDATE verificacoes SET equipamento_id = ?, descricao = ?, modo = ?, porta = ?, url = ?, ordem = ? WHERE id = ?')
                    ->execute([$eqId, $desc, $modo, $porta, $url, $ordem, $id]);
            } else {
                $ordem = $ordemTxt !== '' ? (int) $ordemTxt : proxima_ordem('SELECT COALESCE(MAX(ordem), 0) FROM verificacoes WHERE equipamento_id = ?', [$eqId]);
                $pdo->prepare('INSERT INTO verificacoes (equipamento_id, descricao, modo, porta, url, ordem) VALUES (?, ?, ?, ?, ?, ?)')
                    ->execute([$eqId, $desc, $modo, $porta, $url, $ordem]);
            }
            volta('salvo', $eqId);
        }
        case 'ativo_ve': {
            $v = verificacao($id);
            $pdo->prepare('UPDATE verificacoes SET ativo = 1 - ativo WHERE id = ?')->execute([$id]);
            volta('salvo', $v ? (int) $v['equipamento_id'] : null);
        }
        case 'excluir_ve': {
            $v = verificacao($id);
            $pdo->prepare('DELETE FROM verificacoes WHERE id = ?')->execute([$id]);
            volta('excluido', $v ? (int) $v['equipamento_id'] : null);
        }
    }
    volta('erro_campos');
}

/* ---------- Tela ---------- */
$equipamentos = $pdo->query('SELECT * FROM equipamentos ORDER BY ordem, nome')->fetchAll();
$porEq = [];
foreach ($pdo->query('SELECT * FROM verificacoes ORDER BY ordem, id')->fetchAll() as $v) {
    $porEq[$v['equipamento_id']][] = $v;
}
$editEq = isset($_GET['editar_eq']) ? equipamento((int) $_GET['editar_eq']) : null;
$voltarHoje = ($_GET['voltar'] ?? '') === 'hoje' && $editEq !== null;
$editVe = isset($_GET['editar_ve']) ? verificacao((int) $_GET['editar_ve']) : null;

function campos_verificacao(?array $v, array $equipamentos, int $eqId): void
{
    $modo = $v['modo'] ?? 'ping';
    ?>
    <div class="form-grade">
      <?php if ($v): ?>
        <label class="campo">Equipamento
          <select name="equipamento_id">
            <?php foreach ($equipamentos as $e): ?>
              <option value="<?= (int) $e['id'] ?>"<?= (int) $e['id'] === $eqId ? ' selected' : '' ?>><?= h($e['nome']) ?></option>
            <?php endforeach; ?>
          </select>
        </label>
      <?php else: ?>
        <input type="hidden" name="equipamento_id" value="<?= $eqId ?>">
      <?php endif; ?>
      <label class="campo">Tipo de teste
        <select name="modo" class="sel-modo">
          <?php foreach (MODOS as $k => $rot): ?>
            <option value="<?= $k ?>"<?= $k === $modo ? ' selected' : '' ?>><?= h($rot) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <label class="campo campo-largo">O que verificar
        <input type="text" name="descricao" value="<?= h($v['descricao'] ?? '') ?>" maxlength="200" placeholder="Ex.: Todas as câmeras com imagem">
      </label>
      <label class="campo so-porta">Porta
        <input type="number" name="porta" min="1" max="65535" value="<?= h(isset($v['porta']) ? (string) $v['porta'] : '') ?>" placeholder="Ex.: 80, 445, 3389">
      </label>
      <label class="campo campo-largo so-http">URL <small>(vazio = http://IP do equipamento)</small>
        <input type="url" name="url" value="<?= h($v['url'] ?? '') ?>" placeholder="http://192.168.0.100">
      </label>
      <label class="campo">Ordem <small>(menor aparece antes)</small>
        <input type="number" name="ordem" value="<?= h(isset($v['ordem']) ? (string) $v['ordem'] : '') ?>" placeholder="automática">
      </label>
    </div>
    <?php
}

cabecalho('Cadastro', 'cadastro.php');
?>
<div class="titulo-pag">
  <div>
    <h1>Cadastro</h1>
    <p>Equipamentos e o que testar em cada um. Mudanças entram no checklist de hoje na hora.</p>
  </div>
  <a class="btn btn-prim" href="#novo-eq">Novo equipamento</a>
</div>
<?php aviso_flash(); ?>

<?php if ($editVe):
    $eqDoVe = (int) $editVe['equipamento_id']; ?>
  <section class="cartao" id="form-edit-ve">
    <h2>Editar verificação</h2>
    <form method="post" class="form-verif">
      <input type="hidden" name="acao" value="salvar_ve">
      <input type="hidden" name="id" value="<?= (int) $editVe['id'] ?>">
      <?php campos_verificacao($editVe, $equipamentos, $eqDoVe); ?>
      <div class="form-acoes">
        <button class="btn btn-prim">Salvar</button>
        <a class="btn" href="cadastro.php#eq-<?= $eqDoVe ?>">Cancelar</a>
      </div>
    </form>
  </section>
<?php endif; ?>

<?php foreach ($equipamentos as $e):
    $eid = (int) $e['id'];
    $verifs = $porEq[$eid] ?? []; ?>
  <section class="cartao<?= $e['ativo'] ? '' : ' inativo' ?>" id="eq-<?= $eid ?>">
    <div class="eq-cab">
      <h2><?= h($e['nome']) ?></h2>
      <span class="tag"><?= h(TIPOS[$e['tipo']] ?? $e['tipo']) ?></span>
      <?php if (!$e['ativo']): ?><span class="tag">Desativado</span><?php endif; ?>
      <div class="direita">
        <a class="ctl" href="cadastro.php?editar_eq=<?= $eid ?>#novo-eq">Editar</a>
        <form method="post">
          <input type="hidden" name="acao" value="ativo_eq"><input type="hidden" name="id" value="<?= $eid ?>">
          <button class="ctl"><?= $e['ativo'] ? 'Desativar' : 'Ativar' ?></button>
        </form>
        <form method="post" data-confirma="Excluir &quot;<?= h($e['nome']) ?>&quot; e todas as verificações dele? O histórico dos dias passados continua guardado.">
          <input type="hidden" name="acao" value="excluir_eq"><input type="hidden" name="id" value="<?= $eid ?>">
          <button class="ctl ctl-perigo">Excluir</button>
        </form>
      </div>
    </div>
    <p class="eq-info">
      <?= $e['host'] !== '' ? '<code>' . h($e['host']) . '</code>' : 'Sem IP' ?>
      <?= $e['local'] !== '' ? ' · ' . h($e['local']) : '' ?>
      <?= $e['obs'] !== '' ? ' · ' . h($e['obs']) : '' ?>
    </p>
    <?php if (acessos_de($e)): ?><div class="eq-acessos"><?= botoes_acesso($e) ?></div><?php endif; ?>

    <?php if ($verifs): ?>
      <div class="rolagem">
        <table class="tabela">
          <thead><tr><th>O que verificar</th><th>Teste</th><th class="num">Ordem</th><th></th></tr></thead>
          <tbody>
            <?php foreach ($verifs as $v): ?>
              <tr class="<?= $v['ativo'] ? '' : 'inativo' ?>">
                <td><?= h($v['descricao']) ?><?= $v['ativo'] ? '' : ' <span class="tag">desativada</span>' ?></td>
                <td><?= h(MODOS[$v['modo']]) ?><?= $v['modo'] === 'porta' ? ' ' . (int) $v['porta'] : '' ?><?= $v['modo'] === 'http' ? ' <code>' . h($v['url'] ?: 'http://' . $e['host'] . '/') . '</code>' : '' ?></td>
                <td class="num"><?= (int) $v['ordem'] ?></td>
                <td class="acoes-td">
                  <a class="txt" href="cadastro.php?editar_ve=<?= (int) $v['id'] ?>">Editar</a>
                  <form method="post">
                    <input type="hidden" name="acao" value="ativo_ve"><input type="hidden" name="id" value="<?= (int) $v['id'] ?>">
                    <button class="txt"><?= $v['ativo'] ? 'Desativar' : 'Ativar' ?></button>
                  </form>
                  <form method="post" data-confirma="Excluir a verificação &quot;<?= h($v['descricao']) ?>&quot;?">
                    <input type="hidden" name="acao" value="excluir_ve"><input type="hidden" name="id" value="<?= (int) $v['id'] ?>">
                    <button class="txt txt-perigo">Excluir</button>
                  </form>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php else: ?>
      <p class="eq-info">Nenhuma verificação ainda.</p>
    <?php endif; ?>

    <details class="add-verif"<?= $verifs ? '' : ' open' ?>>
      <summary>Adicionar verificação</summary>
      <form method="post" class="form-verif">
        <input type="hidden" name="acao" value="salvar_ve">
        <?php campos_verificacao(null, $equipamentos, $eid); ?>
        <div class="form-acoes"><button class="btn btn-prim">Adicionar</button></div>
      </form>
    </details>
  </section>
<?php endforeach; ?>

<section class="cartao" id="novo-eq">
  <h2><?= $editEq ? 'Editar equipamento' : 'Novo equipamento' ?></h2>
  <form method="post">
    <input type="hidden" name="acao" value="salvar_eq">
    <?php if ($editEq): ?><input type="hidden" name="id" value="<?= (int) $editEq['id'] ?>"><?php endif; ?>
    <?php if ($voltarHoje): ?><input type="hidden" name="voltar" value="hoje"><?php endif; ?>
    <div class="form-grade">
      <label class="campo">Nome
        <input type="text" name="nome" required maxlength="100" value="<?= h($editEq['nome'] ?? '') ?>" placeholder="Ex.: DVR Galpão">
      </label>
      <label class="campo">Tipo
        <select name="tipo">
          <?php foreach (TIPOS as $k => $rot): ?>
            <option value="<?= $k ?>"<?= ($editEq['tipo'] ?? 'servidor') === $k ? ' selected' : '' ?>><?= h($rot) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <label class="campo">IP ou nome na rede
        <input type="text" name="host" maxlength="253" value="<?= h($editEq['host'] ?? '') ?>" placeholder="192.168.0.100">
      </label>
      <label class="campo">Local
        <input type="text" name="local" maxlength="100" value="<?= h($editEq['local'] ?? '') ?>" placeholder="Ex.: Portaria">
      </label>
      <label class="campo campo-largo">Observação
        <input type="text" name="obs" maxlength="300" value="<?= h($editEq['obs'] ?? '') ?>" placeholder="Ex.: usuário admin, 8 câmeras">
      </label>
      <fieldset class="campo campo-largo acessos-campo">
        <legend>Como você acessa <small>(vira botão no checklist; precisa de IP)</small></legend>
        <?php $marcados = $editEq ? explode(',', (string) $editEq['acessos']) : []; ?>
        <?php foreach (ACESSOS as $k => $rot): ?>
          <label class="check"><input type="checkbox" name="acessos[]" value="<?= $k ?>"<?= in_array($k, $marcados, true) ? ' checked' : '' ?>> <?= h($rot) ?></label>
        <?php endforeach; ?>
      </fieldset>
      <label class="campo">Ordem <small>(menor aparece antes)</small>
        <input type="number" name="ordem" value="<?= h(isset($editEq['ordem']) ? (string) $editEq['ordem'] : '') ?>" placeholder="automática">
      </label>
    </div>
    <?php if (!$editEq): ?>
      <label class="check" style="margin-top:12px"><input type="checkbox" name="sugestoes" value="1" checked> Já criar as verificações sugeridas para o tipo (ex.: DVR ganha ping, porta 80, câmeras com imagem, gravação)</label>
    <?php endif; ?>
    <div class="form-acoes">
      <button class="btn btn-prim"><?= $editEq ? 'Salvar' : 'Cadastrar' ?></button>
      <?php if ($editEq): ?><a class="btn" href="<?= $voltarHoje ? 'index.php' : 'cadastro.php#eq-' . (int) $editEq['id'] ?>">Cancelar</a><?php endif; ?>
    </div>
  </form>
</section>

<script>
  // Confirmação antes de excluir.
  document.querySelectorAll('form[data-confirma]').forEach((f) => {
    f.addEventListener('submit', (ev) => { if (!confirm(f.dataset.confirma)) ev.preventDefault(); });
  });
  // Mostra Porta/URL só quando o tipo de teste usa.
  document.querySelectorAll('.form-verif').forEach((f) => {
    const sel = f.querySelector('.sel-modo');
    const ajustar = () => {
      f.querySelector('.so-porta').hidden = sel.value !== 'porta';
      f.querySelector('.so-http').hidden = sel.value !== 'http';
    };
    sel.addEventListener('change', ajustar);
    ajustar();
  });
</script>
<?php rodape(['atalhos.js']);
