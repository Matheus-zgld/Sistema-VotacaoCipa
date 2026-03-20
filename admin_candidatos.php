<?php
require_once __DIR__ . '/inc/functions.php';

$error = '';
$success = '';
$q = isset($_GET['q']) ? trim($_GET['q']) : '';
$pdo = null;

try {
    $pdo = get_db();
    ensure_schema($pdo);
    admin_require_auth();
} catch (Exception $e) {
    $error = 'Erro de banco de dados. Verifique configuração/permissões do MySQL e tente novamente.';
}

if ($pdo && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $acao = isset($_POST['acao']) ? trim($_POST['acao']) : 'create';

    if ($acao === 'toggle') {
        try {
            $id = isset($_POST['id']) ? intval($_POST['id']) : 0;
            $novo = isset($_POST['novo_status']) ? intval($_POST['novo_status']) : 1;
            $upd = $pdo->prepare('UPDATE candidatos SET ativo = ? WHERE id = ?');
            $upd->execute([$novo, $id]);
            $success = 'Status do candidato atualizado.';
            log_event($pdo, 'admin', $_SESSION['admin_user'], 'CANDIDATO_STATUS', 'ID ' . $id . ' => ' . $novo);
        } catch (Exception $e) {
            $error = 'Erro ao atualizar status do candidato.';
        }
    } else {
        $nome = isset($_POST['nome_completo']) ? trim((string)$_POST['nome_completo']) : '';
        $matricula = isset($_POST['matricula']) ? trim((string)$_POST['matricula']) : '';
        if ($nome === '' || $matricula === '') {
            $error = 'Nome e matrícula são obrigatórios.';
        } else {
            try {
                $stmt = $pdo->prepare('INSERT INTO candidatos (matricula, nome_completo, ativo) VALUES (?, ?, 1)');
                $stmt->execute([$matricula, $nome]);
                $success = 'Candidato cadastrado com sucesso.';
                log_event($pdo, 'admin', $_SESSION['admin_user'], 'CANDIDATO_CADASTRADO', $matricula . ' - ' . $nome);
            } catch (Exception $e) {
                $error = 'Não foi possível cadastrar (matrícula já existe).';
            }
        }
    }
}

$candidatos = [];
if ($pdo) {
    $hasVotosAjuste = mysql_supports_votos_ajuste($pdo);
    if ($hasVotosAjuste) {
        $sql = 'SELECT c.id, c.nome_completo, c.matricula, c.ativo, c.votos_ajuste, (COUNT(v.id) + c.votos_ajuste) AS total_votos FROM candidatos c LEFT JOIN votos v ON v.candidato_id = c.id';
    } else {
        $sql = 'SELECT c.id, c.nome_completo, c.matricula, c.ativo, 0 AS votos_ajuste, COUNT(v.id) AS total_votos FROM candidatos c LEFT JOIN votos v ON v.candidato_id = c.id';
    }
    $params = [];
    if ($q !== '') {
        $sql .= ' WHERE LOWER(c.nome_completo) LIKE ? OR LOWER(c.matricula) LIKE ?';
        $qLike = '%' . strtolower($q) . '%';
        $params = [$qLike, $qLike];
    }
    if ($hasVotosAjuste) {
        $sql .= ' GROUP BY c.id, c.nome_completo, c.matricula, c.ativo, c.votos_ajuste';
    } else {
        $sql .= ' GROUP BY c.id, c.nome_completo, c.matricula, c.ativo';
    }
    $sql .= ' ORDER BY c.ativo DESC, total_votos DESC, c.nome_completo';

    try {
        $st = $pdo->prepare($sql);
        $st->execute($params);
        $candidatos = $st->fetchAll(PDO::FETCH_ASSOC);
    } catch (Exception $e) {
        if ($error === '') {
            $error = 'Erro ao carregar lista de candidatos. Verifique a estrutura da tabela no MySQL.';
        }
    }
}

function render_content() {
    global $error, $success, $q, $candidatos;
    ?>
    <h2>🏁 Gerenciar Candidatos</h2>
    <div class="btn-group" style="margin-bottom:20px; text-align:center;">
        <a href="admin.php" class="theme-btn">← Voltar ao Painel</a>
    </div>

    <?php if ($error): ?><p class="error"><?= htmlspecialchars($error) ?></p><?php endif; ?>
    <?php if ($success): ?><p class="success"><?= htmlspecialchars($success) ?></p><?php endif; ?>

    <h3>Cadastrar Candidato</h3>
    <form method="POST" style="max-width:680px; margin:0 auto 20px auto;">
        <input type="hidden" name="acao" value="create">
        <label>Nome completo</label>
        <input type="text" name="nome_completo" required>
        <label>Matrícula</label>
        <input type="text" name="matricula" required>
        <button type="submit" class="btn-primary" style="margin-top:12px;">Cadastrar Candidato</button>
    </form>

    <h3>Lista de Candidatos</h3>
    <form method="GET" class="form-inline" style="margin-bottom:12px;">
        <input type="text" name="q" value="<?= htmlspecialchars($q) ?>" placeholder="Buscar por nome ou matrícula">
        <button type="submit" class="theme-btn">Filtrar</button>
    </form>

    <div class="table-wrap">
        <table class="responsive-table">
            <thead><tr><th>Nome</th><th>Matrícula</th><th>Votos</th><th>Status</th><th>Ação</th></tr></thead>
            <tbody>
            <?php if (empty($candidatos)): ?>
                <tr><td colspan="5">Nenhum candidato encontrado.</td></tr>
            <?php else: ?>
                <?php foreach ($candidatos as $cand): ?>
                <tr>
                    <td data-label="Nome"><?= htmlspecialchars($cand['nome_completo']) ?></td>
                    <td data-label="Matrícula"><?= htmlspecialchars($cand['matricula']) ?></td>
                    <td data-label="Votos"><strong><?= intval($cand['total_votos']) ?></strong></td>
                    <td data-label="Status"><?= intval($cand['ativo']) === 1 ? '<span class="badge-resgatado">Ativo</span>' : '<span class="badge-pendente">Inativo</span>' ?></td>
                    <td data-label="Ação">
                        <form method="POST" style="margin:0;">
                            <input type="hidden" name="acao" value="toggle">
                            <input type="hidden" name="id" value="<?= intval($cand['id']) ?>">
                            <input type="hidden" name="novo_status" value="<?= intval($cand['ativo']) === 1 ? 0 : 1 ?>">
                            <button type="submit" class="theme-btn" style="padding:8px 12px; margin:0; font-size:13px;">
                                <?= intval($cand['ativo']) === 1 ? 'Desativar' : 'Ativar' ?>
                            </button>
                        </form>
                    </td>
                </tr>
                <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
    <?php
}

include __DIR__ . '/templates/base.php';
