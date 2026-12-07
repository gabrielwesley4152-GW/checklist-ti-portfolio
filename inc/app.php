<?php
declare(strict_types=1);

date_default_timezone_set('America/Sao_Paulo');

const DB_PATH = __DIR__ . '/../data/checklist.sqlite';

const TIPOS = [
    'servidor'   => 'Servidor',
    'dvr'        => 'DVR / NVR',
    'tv'         => 'TV das câmeras',
    'rede'       => 'Switch / Roteador',
    'link'       => 'Link de internet',
    'sistema'    => 'Sistema / Serviço',
    'impressora' => 'Impressora',
    'rotina'     => 'Rotina (sem equipamento)',
    'outro'      => 'Outro',
];

const MODOS = [
    'ping'   => 'Ping',
    'porta'  => 'Porta TCP',
    'http'   => 'Página web',
    'manual' => 'Manual',
];

/** Como o técnico entra no equipamento. Viram botões no checklist. */
const ACESSOS = [
    'rdp'    => 'Área de trabalho remota',
    'vnc'    => 'TightVNC',
    'winscp' => 'WinSCP',
    'web'    => 'Página web',
];

const STATUS = [
    'pendente' => 'Pendente',
    'ok'       => 'OK',
    'falha'    => 'Falha',
    'na'       => 'N/A',
];

/** Verificações sugeridas quando um equipamento novo é cadastrado. [modo, descrição, porta] */
const SUGESTOES = [
    'servidor' => [
        ['ping', 'Responde ao ping', null],
        ['manual', 'Espaço em disco acima de 15% livre', null],
        ['manual', 'Serviços principais rodando', null],
        ['manual', 'Backup da noite concluído', null],
    ],
    'dvr' => [
        ['ping', 'Responde ao ping', null],
        ['porta', 'Acesso web do DVR', 80],
        ['manual', 'Todas as câmeras com imagem', null],
        ['manual', 'Gravando (conferir HD e última gravação)', null],
        ['manual', 'Data e hora corretas', null],
    ],
    'tv' => [
        ['porta', 'TightVNC respondendo', 5900],
        ['manual', 'Mostrando as câmeras', null],
    ],
    'rede' => [
        ['ping', 'Responde ao ping', null],
    ],
    'link' => [
        ['ping', 'Responde ao ping', null],
        ['manual', 'Velocidade normal (teste de velocidade)', null],
    ],
    'sistema' => [
        ['manual', 'Sistema abrindo normalmente', null],
    ],
    'impressora' => [
        ['ping', 'Responde ao ping', null],
        ['manual', 'Toner e papel ok', null],
    ],
];

function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }
    $dir = dirname(DB_PATH);
    if (!is_dir($dir)) {
        mkdir($dir, 0775, true);
    }
    $novo = !file_exists(DB_PATH);
    $pdo = new PDO('sqlite:' . DB_PATH, null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    $pdo->exec('PRAGMA busy_timeout = 8000');
    // WAL deixa os testes em paralelo gravarem sem travar. Fica salvo no arquivo,
    // então só é ligado uma vez (ligar a cada requisição causava "database is locked").
    if (strtolower((string) $pdo->query('PRAGMA journal_mode')->fetchColumn()) !== 'wal') {
        $pdo->exec('PRAGMA journal_mode = WAL');
    }
    $pdo->exec('PRAGMA foreign_keys = ON');
    criar_tabelas($pdo);
    if ($novo) {
        semear($pdo);
    }
    return $pdo;
}

function criar_tabelas(PDO $pdo): void
{
    $pdo->exec(<<<SQL
        CREATE TABLE IF NOT EXISTS equipamentos (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            nome TEXT NOT NULL,
            tipo TEXT NOT NULL DEFAULT 'servidor',
            host TEXT NOT NULL DEFAULT '',
            local TEXT NOT NULL DEFAULT '',
            obs TEXT NOT NULL DEFAULT '',
            ordem INTEGER NOT NULL DEFAULT 0,
            ativo INTEGER NOT NULL DEFAULT 1
        );
        CREATE TABLE IF NOT EXISTS verificacoes (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            equipamento_id INTEGER NOT NULL REFERENCES equipamentos(id) ON DELETE CASCADE,
            descricao TEXT NOT NULL,
            modo TEXT NOT NULL CHECK (modo IN ('ping','porta','http','manual')),
            porta INTEGER,
            url TEXT NOT NULL DEFAULT '',
            ordem INTEGER NOT NULL DEFAULT 0,
            ativo INTEGER NOT NULL DEFAULT 1
        );
        CREATE TABLE IF NOT EXISTS checklists (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            data TEXT NOT NULL UNIQUE,
            criado_em TEXT NOT NULL,
            finalizado_em TEXT,
            obs TEXT NOT NULL DEFAULT ''
        );
        -- Cada linha guarda uma cópia do nome/descrição para o histórico não mudar
        -- quando o cadastro for editado ou apagado depois.
        CREATE TABLE IF NOT EXISTS resultados (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            checklist_id INTEGER NOT NULL REFERENCES checklists(id) ON DELETE CASCADE,
            verificacao_id INTEGER REFERENCES verificacoes(id) ON DELETE SET NULL,
            equipamento_id INTEGER,
            equipamento TEXT NOT NULL,
            tipo TEXT NOT NULL,
            host TEXT NOT NULL DEFAULT '',
            grupo_ordem INTEGER NOT NULL DEFAULT 0,
            item_ordem INTEGER NOT NULL DEFAULT 0,
            descricao TEXT NOT NULL,
            modo TEXT NOT NULL,
            alvo TEXT NOT NULL DEFAULT '',
            status TEXT NOT NULL DEFAULT 'pendente',
            detalhe TEXT NOT NULL DEFAULT '',
            latencia_ms INTEGER,
            obs TEXT NOT NULL DEFAULT '',
            verificado_em TEXT,
            UNIQUE (checklist_id, verificacao_id)
        );
        CREATE INDEX IF NOT EXISTS idx_resultados_checklist ON resultados(checklist_id);
        CREATE INDEX IF NOT EXISTS idx_verificacoes_equip ON verificacoes(equipamento_id);
    SQL);

    // Coluna adicionada depois da primeira versão.
    $cols = array_column($pdo->query('PRAGMA table_info(equipamentos)')->fetchAll(), 'name');
    if (!in_array('acessos', $cols, true)) {
        try {
            $pdo->exec("ALTER TABLE equipamentos ADD COLUMN acessos TEXT NOT NULL DEFAULT ''");
        } catch (PDOException $e) {
            // Outra requisição criou a coluna ao mesmo tempo.
            if (!str_contains($e->getMessage(), 'duplicate column')) {
                throw $e;
            }
        }
    }
}

/** Dados de exemplo para a primeira abertura. Tudo pode ser editado ou apagado em Cadastro. */
function semear(PDO $pdo): void
{
    $cameras = [
        ['manual', 'Todas as câmeras com imagem', null, ''],
        ['manual', 'Gravando (conferir HD e última gravação)', null, ''],
        ['manual', 'Data e hora corretas', null, ''],
    ];
    $exemplos = [
        ['Internet', 'link', '8.8.8.8', 'Link principal', [
            ['ping', 'Responde ao ping (Google DNS)', null, ''],
            ['http', 'Navegação funcionando', null, 'https://www.google.com'],
        ]],
        ['Servidor AD', 'servidor', '192.168.11.4', 'Windows Server', [
            ['ping', 'Responde ao ping', null, ''],
            ['porta', 'Active Directory (LDAP)', 389, ''],
            ['porta', 'DNS', 53, ''],
            ['porta', 'Área de trabalho remota (RDP)', 3389, ''],
        ], 'rdp'],
        ['Servidor de arquivos', 'servidor', '192.168.11.6', 'Windows Server', [
            ['ping', 'Responde ao ping', null, ''],
            ['porta', 'Compartilhamento de arquivos (SMB)', 445, ''],
            ['porta', 'Área de trabalho remota (RDP)', 3389, ''],
            ['manual', 'Espaço em disco acima de 15% livre', null, ''],
        ], 'rdp'],
        ['Servidor de aplicações', 'servidor', '192.168.10.8', 'Windows Server', [
            ['ping', 'Responde ao ping', null, ''],
            ['porta', 'Área de trabalho remota (RDP)', 3389, ''],
            ['porta', 'TightVNC respondendo', 5900, ''],
            ['manual', 'Sistema de controle de acesso abrindo normalmente', null, ''],
            ['manual', 'Supervisório abrindo normalmente', null, ''],
        ], 'rdp,vnc'],
        ['Servidor do ERP', 'servidor', '192.168.20.76', 'Windows Server', [
            ['ping', 'Responde ao ping', null, ''],
            ['porta', 'Área de trabalho remota (RDP)', 3389, ''],
            ['manual', 'ERP abrindo normalmente', null, ''],
        ], 'rdp'],
        ['Controle do refeitório', 'sistema', '192.168.10.197', '', [
            ['ping', 'Responde ao ping', null, ''],
            ['porta', 'Acesso SSH (WinSCP)', 22, ''],
            ['http', 'Página do sistema abrindo', null, ''],
            ['manual', 'Sistema do refeitório funcionando', null, ''],
        ], 'winscp,web'],
        ['Sistema de denúncias', 'servidor', '192.168.12.137', 'Linux Ubuntu', [
            ['ping', 'Responde ao ping', null, ''],
            ['porta', 'Acesso SSH (WinSCP)', 22, ''],
            ['porta', 'Servidor web', 80, ''],
            ['manual', 'Sistema de denúncias abrindo normalmente', null, ''],
        ], 'winscp,web'],
        // NVR .20 não responde a ping (ICMP bloqueado): testado pela porta de serviço Intelbras.
        ['NVR 192.168.11.20', 'dvr', '192.168.11.20', 'Intelbras', array_merge([
            ['porta', 'Serviço do NVR (Intelbras)', 37777, ''],
            ['http', 'Acesso web do NVR', null, ''],
        ], $cameras), 'web'],
        ['NVR 192.168.11.21', 'dvr', '192.168.11.21', 'Intelbras', array_merge([
            ['ping', 'Responde ao ping', null, ''],
            ['porta', 'Serviço do NVR (Intelbras)', 37777, ''],
        ], $cameras)],
        ['NVR 192.168.11.24', 'dvr', '192.168.11.24', 'Intelbras', array_merge([
            ['ping', 'Responde ao ping', null, ''],
            ['porta', 'Serviço do NVR (Intelbras)', 37777, ''],
            ['http', 'Acesso web do NVR', null, ''],
        ], $cameras), 'web'],
        // IPs das TVs podem mudar: conferir no sistema de chamados e corrigir pelo botão Editar.
        ['TV das câmeras 1', 'tv', '192.168.10.159', '', [
            ['porta', 'TightVNC respondendo', 5900, ''],
            ['manual', 'Mostrando as câmeras', null, ''],
        ], 'vnc'],
        ['TV das câmeras 2', 'tv', '192.168.11.115', '', [
            ['porta', 'TightVNC respondendo', 5900, ''],
            ['manual', 'Mostrando as câmeras', null, ''],
        ], 'vnc'],
        ['TV das câmeras 3', 'tv', '192.168.10.203', '', [
            ['porta', 'TightVNC respondendo', 5900, ''],
            ['manual', 'Mostrando as câmeras', null, ''],
        ], 'vnc'],
        ['Sistema de chamados', 'sistema', '', '', [
            ['manual', 'Verificar pontos críticos e outros alertas', null, ''],
            ['manual', 'Conferir se o IP de alguma TV das câmeras mudou', null, ''],
        ]],
        ['Monitoramento de câmeras', 'sistema', '', '', [
            ['manual', 'Testar as câmeras pelo software de monitoramento', null, ''],
        ]],
    ];
    $insEq = $pdo->prepare('INSERT INTO equipamentos (nome, tipo, host, local, ordem, acessos) VALUES (?, ?, ?, ?, ?, ?)');
    $insVe = $pdo->prepare('INSERT INTO verificacoes (equipamento_id, modo, descricao, porta, url, ordem) VALUES (?, ?, ?, ?, ?, ?)');
    foreach ($exemplos as $i => $ex) {
        [$nome, $tipo, $host, $local, $verifs] = $ex;
        $insEq->execute([$nome, $tipo, $host, $local, ($i + 1) * 10, $ex[5] ?? '']);
        $eqId = (int) $pdo->lastInsertId();
        foreach ($verifs as $j => [$modo, $desc, $porta, $url]) {
            $insVe->execute([$eqId, $modo, $desc, $porta, $url, ($j + 1) * 10]);
        }
    }
}

/**
 * Lê uma linha e fecha o cursor. Sem isso a leitura fica aberta e a gravação
 * seguinte na mesma conexão dá "database is locked" quando há testes em paralelo.
 */
function uma_linha(PDOStatement $st): ?array
{
    $r = $st->fetch();
    $st->closeCursor();
    return $r ?: null;
}

/** Lista de acessos válidos de um equipamento (só se tiver IP). */
function acessos_de(array $eq): array
{
    if (($eq['host'] ?? '') === '') {
        return [];
    }
    return array_values(array_intersect(array_keys(ACESSOS), explode(',', (string) ($eq['acessos'] ?? ''))));
}

function h(?string $s): string
{
    return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
}

function hoje(): string
{
    return date('Y-m-d');
}

function agora(): string
{
    return date('Y-m-d H:i:s');
}

function data_valida(?string $d): bool
{
    if (!is_string($d) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $d)) {
        return false;
    }
    [$a, $m, $dia] = array_map('intval', explode('-', $d));
    return checkdate($m, $dia, $a);
}

function data_extenso(string $data): string
{
    $dias = ['domingo', 'segunda-feira', 'terça-feira', 'quarta-feira', 'quinta-feira', 'sexta-feira', 'sábado'];
    $meses = ['janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'];
    $t = strtotime($data);
    return ucfirst($dias[(int) date('w', $t)]) . ', ' . (int) date('j', $t) . ' de ' . $meses[(int) date('n', $t) - 1] . ' de ' . date('Y', $t);
}

function data_curta(string $data): string
{
    return date('d/m/Y', strtotime($data));
}

function hora(?string $dt): string
{
    return $dt ? date('H:i', strtotime($dt)) : '';
}

/** Texto do alvo mostrado na linha (ex.: "porta 445", a URL testada). */
function alvo_verificacao(array $v): string
{
    return match ($v['modo']) {
        'porta' => 'porta ' . (int) $v['porta'],
        'http'  => (string) $v['url'],
        default => '',
    };
}

function checklist_por_data(string $data): ?array
{
    $st = db()->prepare('SELECT * FROM checklists WHERE data = ?');
    $st->execute([$data]);
    return uma_linha($st);
}

/**
 * Abre (ou cria) o checklist de hoje e acerta com o cadastro atual:
 * entram as verificações novas, saem as pendentes que foram desativadas
 * e nomes/descrições editados são atualizados.
 */
function checklist_de_hoje(): array
{
    $pdo = db();
    $data = hoje();
    $pdo->prepare('INSERT OR IGNORE INTO checklists (data, criado_em) VALUES (?, ?)')->execute([$data, agora()]);
    $ck = checklist_por_data($data);
    sincronizar_checklist((int) $ck['id']);
    return $ck;
}

function sincronizar_checklist(int $checklistId): void
{
    $pdo = db();
    $ativas = $pdo->query(<<<SQL
        SELECT v.*, e.id AS eq_id, e.nome AS eq_nome, e.tipo AS eq_tipo, e.host AS eq_host, e.ordem AS eq_ordem
        FROM verificacoes v JOIN equipamentos e ON e.id = v.equipamento_id
        WHERE v.ativo = 1 AND e.ativo = 1
    SQL)->fetchAll();

    $pdo->beginTransaction();
    try {
        // Sai do dia o que foi desativado/apagado e ainda não tinha sido verificado.
        $ids = array_map(fn($v) => (int) $v['id'], $ativas);
        $sqlDel = 'DELETE FROM resultados WHERE checklist_id = ? AND status = \'pendente\'';
        if ($ids) {
            $sqlDel .= ' AND (verificacao_id IS NULL OR verificacao_id NOT IN (' . implode(',', $ids) . '))';
        }
        $pdo->prepare($sqlDel)->execute([$checklistId]);

        $ins = $pdo->prepare(<<<SQL
            INSERT INTO resultados (checklist_id, verificacao_id, equipamento_id, equipamento, tipo, host, grupo_ordem, item_ordem, descricao, modo, alvo)
            VALUES (:c, :v, :eid, :eq, :tipo, :host, :go, :io, :desc, :modo, :alvo)
            ON CONFLICT (checklist_id, verificacao_id) DO UPDATE SET
                equipamento_id = excluded.equipamento_id, equipamento = excluded.equipamento, tipo = excluded.tipo,
                host = excluded.host, grupo_ordem = excluded.grupo_ordem, item_ordem = excluded.item_ordem,
                descricao = excluded.descricao, modo = excluded.modo, alvo = excluded.alvo
        SQL);
        foreach ($ativas as $v) {
            $ins->execute([
                ':c' => $checklistId, ':v' => $v['id'], ':eid' => $v['eq_id'], ':eq' => $v['eq_nome'],
                ':tipo' => $v['eq_tipo'], ':host' => $v['eq_host'], ':go' => $v['eq_ordem'], ':io' => $v['ordem'],
                ':desc' => $v['descricao'], ':modo' => $v['modo'], ':alvo' => alvo_verificacao($v),
            ]);
        }
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

function resultados_do_checklist(int $checklistId): array
{
    $st = db()->prepare('SELECT * FROM resultados WHERE checklist_id = ? ORDER BY grupo_ordem, equipamento, equipamento_id, item_ordem, id');
    $st->execute([$checklistId]);
    return $st->fetchAll();
}

function resultado(int $id): ?array
{
    $st = db()->prepare('SELECT * FROM resultados WHERE id = ?');
    $st->execute([$id]);
    return uma_linha($st);
}

function contagem(array $resultados): array
{
    $c = ['ok' => 0, 'falha' => 0, 'na' => 0, 'pendente' => 0];
    foreach ($resultados as $r) {
        $c[$r['status']] = ($c[$r['status']] ?? 0) + 1;
    }
    return $c;
}

function redirecionar(string $url): never
{
    header('Location: ' . $url, true, 303);
    exit;
}
