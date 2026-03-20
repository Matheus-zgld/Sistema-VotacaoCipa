<?php
require_once __DIR__ . '/inc/functions.php';

$q = isset($_GET['q']) ? trim($_GET['q']) : '';
$error = '';
$pdo = null;

try {
    $pdo = get_db();
    ensure_schema($pdo);
    admin_require_auth();
} catch (Exception $e) {
    $error = 'Erro de banco de dados. Verifique configuração/permissões do MySQL e tente novamente.';
}

$logs = [];
if ($pdo) {
    $sql = 'SELECT l.created_at, l.actor_id, l.details, e.nome_completo AS eleitor_nome
            FROM event_logs l
            LEFT JOIN eleitores e ON e.matricula = l.actor_id
            WHERE l.`action` = ?';
    $params = ['VOTO_REGISTRADO'];

    if ($q !== '') {
        $sql .= ' AND (LOWER(l.actor_id) LIKE ? OR LOWER(l.details) LIKE ? OR LOWER(e.nome_completo) LIKE ?)';
        $qLike = '%' . strtolower($q) . '%';
        $params[] = $qLike;
        $params[] = $qLike;
        $params[] = $qLike;
    }
    $sql .= ' ORDER BY l.id DESC LIMIT 500';

    try {
        $st = $pdo->prepare($sql);
        $st->execute($params);
        $logs = $st->fetchAll(PDO::FETCH_ASSOC);
    } catch (Exception $e) {
        $error = 'Erro ao carregar logs de votação. Verifique a tabela event_logs no MySQL.';
    }
}

$missingMatriculas = [];
foreach ($logs as $log) {
    if (empty($log['eleitor_nome']) && !empty($log['actor_id'])) {
        $missingMatriculas[$log['actor_id']] = true;
    }
}

$legacyNames = [];
if ($pdo && !empty($missingMatriculas)) {
    $legacyDb = BASE_PATH . '/funcionarios.db';
    if (file_exists($legacyDb)) {
        try {
            $legacyPdo = new PDO('sqlite:' . $legacyDb);
            $legacyPdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            $marks = implode(',', array_fill(0, count($missingMatriculas), '?'));
            $legacyStmt = $legacyPdo->prepare('SELECT matricula, nome_completo FROM funcionarios WHERE matricula IN (' . $marks . ')');
            $legacyStmt->execute(array_keys($missingMatriculas));
            foreach ($legacyStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $legacyNames[$row['matricula']] = $row['nome_completo'];
            }
        } catch (Exception $e) {
        }
    }
}

function render_content() {
    global $q, $logs, $legacyNames, $error;
    ?>
    <h2>📜 Logs do Sistema</h2>
    <div class="btn-group" style="margin-bottom:20px; text-align:center;">
        <a href="admin.php" class="theme-btn">← Voltar ao Painel</a>
    </div>

    <form method="GET" class="form-inline" style="margin-bottom:12px;">
        <input type="text" name="q" value="<?= htmlspecialchars($q) ?>" placeholder="Buscar por matrícula ou protocolo">
        <button type="submit" class="theme-btn">Filtrar</button>
    </form>

    <?php if ($error): ?><p class="error"><?= htmlspecialchars($error) ?></p><?php endif; ?>

    <div class="table-wrap">
        <table class="responsive-table">
            <thead><tr><th>Data/Hora</th><th>Nome</th><th>Matrícula</th><th>Protocolo</th></tr></thead>
            <tbody>
            <?php if (empty($logs)): ?>
                <tr><td colspan="4">Nenhum voto registrado.</td></tr>
            <?php else: ?>
                <?php foreach ($logs as $log): ?>
                <?php
                    $nome = isset($log['eleitor_nome']) ? $log['eleitor_nome'] : '';
                    if ($nome === '' && !empty($log['actor_id']) && isset($legacyNames[$log['actor_id']])) {
                        $nome = $legacyNames[$log['actor_id']];
                    }
                    $protocolo = $log['details'];
                    if (strpos($protocolo, 'Protocolo ') === 0) {
                        $protocolo = substr($protocolo, 10);
                    }
                ?>
                <tr>
                    <td data-label="Data/Hora"><?= htmlspecialchars($log['created_at']) ?></td>
                    <td data-label="Nome"><?= htmlspecialchars($nome !== '' ? $nome : '-') ?></td>
                    <td data-label="Matrícula"><?= htmlspecialchars($log['actor_id']) ?></td>
                    <td data-label="Protocolo"><?= htmlspecialchars($protocolo) ?></td>
                </tr>
                <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
    <?php
}

include __DIR__ . '/templates/base.php';
