<?php
declare(strict_types=1);

require __DIR__ . '/inc/app.php';
require __DIR__ . '/inc/testes.php';
require __DIR__ . '/inc/visual.php';

header('Content-Type: application/json; charset=utf-8');

function responder(array $dados, int $codigo = 200): never
{
    http_response_code($codigo);
    echo json_encode($dados, JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    responder(['erro' => 'Use POST'], 405);
}

$in = json_decode((string) file_get_contents('php://input'), true);
if (!is_array($in)) {
    responder(['erro' => 'JSON inválido'], 400);
}

$acao = (string) ($in['acao'] ?? '');
$pdo = db();

try {
    switch ($acao) {
        case 'testar': {
            $r = resultado((int) ($in['id'] ?? 0)) ?? responder(['erro' => 'Item não encontrado'], 404);
            if ($r['verificacao_id'] === null) {
                responder(['erro' => 'Essa verificação foi removida do cadastro'], 409);
            }
            $st = $pdo->prepare('SELECT v.*, e.host FROM verificacoes v JOIN equipamentos e ON e.id = v.equipamento_id WHERE v.id = ?');
            $st->execute([$r['verificacao_id']]);
            $v = uma_linha($st) ?? responder(['erro' => 'Verificação não encontrada'], 404);
            if ($v['modo'] === 'manual') {
                responder(['erro' => 'Item manual: marque OK, Falha ou N/A'], 400);
            }
            $t = executar_teste($v, (string) $v['host']);
            $pdo->prepare('UPDATE resultados SET status = ?, detalhe = ?, latencia_ms = ?, verificado_em = ? WHERE id = ?')
                ->execute([$t['status'], $t['detalhe'], $t['latencia_ms'], agora(), $r['id']]);
            break;
        }
        case 'marcar': {
            $r = resultado((int) ($in['id'] ?? 0)) ?? responder(['erro' => 'Item não encontrado'], 404);
            $status = (string) ($in['status'] ?? '');
            if (!isset(STATUS[$status])) {
                responder(['erro' => 'Status inválido'], 400);
            }
            // Clicar de novo no mesmo botão desmarca (volta a pendente).
            if ($status === $r['status']) {
                $status = 'pendente';
            }
            $detalhe = $r['modo'] === 'manual' ? '' : $r['detalhe'];
            if ($r['modo'] !== 'manual' && $status !== 'pendente') {
                $detalhe = 'Marcado manualmente';
            }
            $pdo->prepare('UPDATE resultados SET status = ?, detalhe = ?, latencia_ms = NULL, verificado_em = ? WHERE id = ?')
                ->execute([$status, $status === 'pendente' ? '' : $detalhe, $status === 'pendente' ? null : agora(), $r['id']]);
            break;
        }
        case 'obs': {
            $r = resultado((int) ($in['id'] ?? 0)) ?? responder(['erro' => 'Item não encontrado'], 404);
            $obs = mb_substr(trim((string) ($in['obs'] ?? '')), 0, 500);
            $pdo->prepare('UPDATE resultados SET obs = ? WHERE id = ?')->execute([$obs, $r['id']]);
            responder(['ok' => true]);
        }
        case 'obs_dia': {
            $obs = mb_substr(trim((string) ($in['obs'] ?? '')), 0, 5000);
            $pdo->prepare('UPDATE checklists SET obs = ? WHERE id = ?')->execute([$obs, (int) ($in['checklist'] ?? 0)]);
            responder(['ok' => true]);
        }
        case 'finalizar':
        case 'reabrir': {
            $quando = $acao === 'finalizar' ? agora() : null;
            $pdo->prepare('UPDATE checklists SET finalizado_em = ? WHERE id = ?')->execute([$quando, (int) ($in['checklist'] ?? 0)]);
            responder(['ok' => true, 'finalizado_em' => $quando ? hora($quando) : null]);
        }
        default:
            responder(['erro' => 'Ação desconhecida'], 400);
    }
} catch (Throwable $e) {
    error_log('checklist-ti: ' . $e->getMessage());
    responder(['erro' => 'Erro no servidor: ' . $e->getMessage()], 500);
}

$r = resultado((int) $in['id']);
responder(['ok' => true, 'status' => $r['status'], 'html' => render_linha($r)]);
