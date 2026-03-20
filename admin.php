<?php
require_once __DIR__ . '/inc/functions.php';

$pdo = get_db();
ensure_schema($pdo);
admin_require_auth();

$totalEleitores = intval($pdo->query('SELECT COUNT(*) FROM eleitores')->fetchColumn());
$totalVotaram = intval($pdo->query('SELECT COUNT(*) FROM eleitores WHERE ja_votou = 1')->fetchColumn());
$totalPendentes = $totalEleitores - $totalVotaram;
$totalCandidatos = intval($pdo->query('SELECT COUNT(*) FROM candidatos WHERE ativo = 1')->fetchColumn());

$resultados = [];
try {
    if (mysql_supports_votos_ajuste($pdo)) {
        $resultados = $pdo->query('SELECT c.nome_completo, c.matricula, c.votos_ajuste, (COUNT(v.id) + c.votos_ajuste) AS total_votos FROM candidatos c LEFT JOIN votos v ON v.candidato_id = c.id WHERE c.ativo = 1 GROUP BY c.id, c.nome_completo, c.matricula, c.votos_ajuste ORDER BY total_votos DESC, c.nome_completo')->fetchAll(PDO::FETCH_ASSOC);
    } else {
        $resultados = $pdo->query('SELECT c.nome_completo, c.matricula, 0 AS votos_ajuste, COUNT(v.id) AS total_votos FROM candidatos c LEFT JOIN votos v ON v.candidato_id = c.id WHERE c.ativo = 1 GROUP BY c.id, c.nome_completo, c.matricula ORDER BY total_votos DESC, c.nome_completo')->fetchAll(PDO::FETCH_ASSOC);
    }
} catch (Throwable $e) {
    $resultados = [];
}
$logs = [];
try {
    $logs = $pdo->query('SELECT created_at, `action`, actor_type, actor_id, details FROM event_logs ORDER BY id DESC LIMIT 12')->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    $logs = [];
}

function render_content() {
    global $totalEleitores, $totalVotaram, $totalPendentes, $totalCandidatos, $resultados, $logs;
    ?>
    <h2>📊 Painel Admin - Votação</h2>
    <p>Usuário: <strong><?= htmlspecialchars($_SESSION['admin_user']) ?></strong></p>

    <div class="btn-group" style="margin-bottom:20px; text-align:center; display:flex; flex-wrap:wrap; justify-content:center; gap:10px;">
        <a href="admin_candidatos.php" class="theme-btn">Gerenciar Candidatos</a>
        <a href="admin_logs.php" class="theme-btn">Ver Logs de Votação</a>
        <a href="admin_logout.php" class="theme-btn" style="background:#dc3545;color:#fff;">Sair</a>
    </div>

    <div style="display:flex; flex-wrap:wrap; gap:12px; margin-bottom:20px;">
        <div style="flex:1; min-width:180px; background:#f7f9fc; border-radius:10px; padding:14px; text-align:center;"><h3><?= $totalEleitores ?></h3><p>Total Eleitores</p></div>
        <div style="flex:1; min-width:180px; background:#f7f9fc; border-radius:10px; padding:14px; text-align:center;"><h3 style="color:#28a745"><?= $totalVotaram ?></h3><p>Já Votaram</p></div>
        <div style="flex:1; min-width:180px; background:#f7f9fc; border-radius:10px; padding:14px; text-align:center;"><h3 style="color:#dc3545"><?= $totalPendentes ?></h3><p>Não Votaram</p></div>
        <div style="flex:1; min-width:180px; background:#f7f9fc; border-radius:10px; padding:14px; text-align:center;"><h3><?= $totalCandidatos ?></h3><p>Candidatos Ativos</p></div>
    </div>

    <h3>🧾 Apuração</h3>
    <div class="table-wrap">
        <table class="responsive-table">
            <thead><tr><th>Candidato</th><th>Matrícula</th><th>Votos</th></tr></thead>
            <tbody>
            <?php if (empty($resultados)): ?>
                <tr><td colspan="3">Nenhum candidato ativo cadastrado.</td></tr>
            <?php else: ?>
                <?php foreach ($resultados as $row): ?>
                <tr>
                    <td data-label="Candidato"><?= htmlspecialchars($row['nome_completo']) ?></td>
                    <td data-label="Matrícula"><?= htmlspecialchars($row['matricula']) ?></td>
                    <td data-label="Votos"><strong><?= intval($row['total_votos']) ?></strong></td>
                </tr>
                <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>

    <h3 style="margin-top:22px;">📜 Últimos Logs</h3>
    <div class="table-wrap">
        <table class="responsive-table">
            <thead><tr><th>Data/Hora</th><th>Ação</th><th>Tipo</th><th>Identificador</th><th>Detalhes</th></tr></thead>
            <tbody>
            <?php if (empty($logs)): ?>
                <tr><td colspan="5">Nenhum log disponível.</td></tr>
            <?php else: ?>
                <?php foreach ($logs as $log): ?>
                <tr>
                    <td data-label="Data/Hora"><?= htmlspecialchars($log['created_at']) ?></td>
                    <td data-label="Ação"><?= htmlspecialchars($log['action']) ?></td>
                    <td data-label="Tipo"><?= htmlspecialchars($log['actor_type']) ?></td>
                    <td data-label="Identificador"><?= htmlspecialchars($log['actor_id']) ?></td>
                    <td data-label="Detalhes"><?= htmlspecialchars($log['details']) ?></td>
                </tr>
                <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
    <?php
}

include __DIR__ . '/templates/base.php';
