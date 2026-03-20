<?php
require_once __DIR__ . '/inc/functions.php';

$pdo = get_db();
ensure_schema($pdo);

$bg_color = BG_COLOR;
$fg_color = FG_COLOR;
$logo_url = LOGO_URL;

$error = '';
$success = '';
$eleitor = null;

if (isset($_GET['restart']) && $_GET['restart'] === '1') {
    $_SESSION['voter_auth'] = null;
    header('Location: index.php');
    exit;
}

if (empty($_SESSION['voter_auth']) || !is_array($_SESSION['voter_auth'])) {
    $_SESSION['voter_auth'] = null;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $step = isset($_POST['step']) ? $_POST['step'] : 'identify';

    if ($step === 'identify') {
        $identifier = isset($_POST['identifier']) ? $_POST['identifier'] : 'cpf';
        $cpf = isset($_POST['cpf']) ? trim($_POST['cpf']) : '';
        $matricula = isset($_POST['matricula']) ? trim($_POST['matricula']) : '';

        list($eleitorFound, $err) = find_eleitor_by_identifier($pdo, $identifier, $cpf, $matricula);
        if (!$eleitorFound) {
            $error = $err;
        } elseif (intval($eleitorFound['ja_votou']) === 1) {
            $error = 'Seu voto já foi registrado. Obrigado por participar!';
            $_SESSION['voter_auth'] = null;
        } else {
            $_SESSION['voter_auth'] = [
                'id' => intval($eleitorFound['id']),
                'matricula' => $eleitorFound['matricula'],
                'nome' => $eleitorFound['nome_completo']
            ];
        }
    }

    if ($step === 'vote') {
        if (empty($_SESSION['voter_auth']['id'])) {
            $error = 'Sessão expirada. Identifique-se novamente.';
        } else {
            $candidatoId = isset($_POST['candidato_id']) ? intval($_POST['candidato_id']) : 0;
            list($ok, $result) = cast_vote($pdo, intval($_SESSION['voter_auth']['id']), $candidatoId);

            if (!$ok) {
                $error = $result;
            } else {
                $success = 'Voto registrado com sucesso. Protocolo: ' . $result;
                log_event($pdo, 'eleitor', $_SESSION['voter_auth']['matricula'], 'VOTO_REGISTRADO', 'Protocolo ' . $result);
                $_SESSION['voter_auth'] = null;
            }
        }
    }
}

if (!empty($_SESSION['voter_auth']['id'])) {
    $st = $pdo->prepare('SELECT id, nome_completo, matricula, ja_votou FROM eleitores WHERE id = ? LIMIT 1');
    $st->execute([intval($_SESSION['voter_auth']['id'])]);
    $eleitor = $st->fetch(PDO::FETCH_ASSOC);
    if (!$eleitor || intval($eleitor['ja_votou']) === 1) {
        $_SESSION['voter_auth'] = null;
        $eleitor = null;
    }
}

$candidatos = $pdo->query('SELECT id, nome_completo, matricula FROM candidatos WHERE ativo = 1 ORDER BY nome_completo')->fetchAll(PDO::FETCH_ASSOC);

function render_content() {
    global $error, $success, $eleitor, $candidatos;
    ?>
    <h2>🗳️ Sistema de Votação</h2>
    <p>Identifique-se com CPF ou matrícula para acessar a urna.</p>

    <?php if (!empty($error)): ?><p class="error"><?= htmlspecialchars($error) ?></p><?php endif; ?>
    <?php if (!empty($success)): ?><p class="success"><?= htmlspecialchars($success) ?></p><?php endif; ?>

    <?php if (!$eleitor): ?>
    <form method="POST" style="text-align:center; max-width:520px; margin:0 auto;">
        <input type="hidden" name="step" value="identify">

        <div style="text-align:center; margin-bottom:20px;">
            <input type="radio" id="id_cpf" name="identifier" value="cpf" checked style="display:none">
            <input type="radio" id="id_mat" name="identifier" value="matricula" style="display:none">
            <div style="display:inline-block; border-radius:8px; overflow:hidden; box-shadow:0 2px 6px rgba(0,0,0,0.15); background:#fff;">
                <label for="id_cpf" class="toggle-btn" style="padding:12px 30px; cursor:pointer; display:inline-block; background:#000080; color:#FFD700; font-weight:600;">CPF</label>
                <label for="id_mat" class="toggle-btn" style="padding:12px 30px; cursor:pointer; display:inline-block; background:#ffffff; color:#000080; font-weight:600;">Matrícula</label>
            </div>
        </div>

        <div id="cpf-row" style="display:block;">
            <label for="cpf" style="display:block; text-align:left; margin-top:12px; font-weight:600;">CPF</label>
            <input type="text" id="cpf" name="cpf" inputmode="numeric" maxlength="14" placeholder="000.000.000-00">
        </div>

        <div id="mat-row" style="display:none;">
            <label for="matricula" style="display:block; text-align:left; margin-top:12px; font-weight:600;">Matrícula</label>
            <input type="text" id="matricula" name="matricula" placeholder="Digite sua matrícula">
        </div>

        <button type="submit" class="btn-primary" style="margin-top:20px;">Entrar na Urna</button>
    </form>

    <div class="btn-group" style="margin-top:25px; text-align:center;">
        <a href="admin_login.php" class="theme-btn" style="display:inline-block; min-width:220px;">Acesso Admin</a>
    </div>
    <?php else: ?>
    <div style="max-width:860px; margin:0 auto;">
        <div style="text-align:center; margin-bottom:10px;">
            <a href="index.php?restart=1" class="theme-btn" style="display:inline-block; min-width:220px;">← Voltar ao início</a>
        </div>
        <p class="success">Eleitor: <strong><?= htmlspecialchars($eleitor['nome_completo']) ?></strong> (Matrícula <?= htmlspecialchars($eleitor['matricula']) ?>)</p>
        <p style="margin-bottom:14px;">Pesquise por nome ou matrícula do candidato e selecione uma opção.</p>

        <input type="text" id="filtro-candidato" placeholder="Pesquisar candidato por nome ou matrícula" style="margin-bottom:12px;">

        <form method="POST">
            <input type="hidden" name="step" value="vote">
            <div class="table-wrap">
                <table class="responsive-table" id="tabela-candidatos">
                    <thead>
                        <tr><th>Selecionar</th><th>Nome</th><th>Matrícula</th></tr>
                    </thead>
                    <tbody>
                    <?php if (empty($candidatos)): ?>
                        <tr><td colspan="3">Nenhum candidato ativo cadastrado.</td></tr>
                    <?php else: ?>
                        <?php foreach ($candidatos as $cand): ?>
                        <tr data-search="<?= htmlspecialchars(strtolower($cand['nome_completo'] . ' ' . $cand['matricula'])) ?>">
                            <td data-label="Selecionar"><input type="radio" name="candidato_id" value="<?= intval($cand['id']) ?>" required></td>
                            <td data-label="Nome"><?= htmlspecialchars($cand['nome_completo']) ?></td>
                            <td data-label="Matrícula"><?= htmlspecialchars($cand['matricula']) ?></td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <button type="submit" class="btn-primary" style="margin-top:16px;">Confirmar Voto</button>
        </form>
    </div>
    <?php endif; ?>

    <script>
        const btnCpf = document.querySelector('label[for="id_cpf"]');
        const btnMat = document.querySelector('label[for="id_mat"]');
        const radioCpf = document.getElementById('id_cpf');
        const radioMat = document.getElementById('id_mat');
        const cpfRow = document.getElementById('cpf-row');
        const matRow = document.getElementById('mat-row');
        const cpfInput = document.getElementById('cpf');
        const matInput = document.getElementById('matricula');

        function setActive(use) {
            if (!btnCpf || !btnMat || !radioCpf || !radioMat || !cpfRow || !matRow) {
                return;
            }
            if (use === 'cpf') {
                btnCpf.style.background = '#000080';
                btnCpf.style.color = '#FFD700';
                btnMat.style.background = '#ffffff';
                btnMat.style.color = '#000080';
                cpfRow.style.display = 'block';
                matRow.style.display = 'none';
                if (cpfInput) cpfInput.required = true;
                if (matInput) matInput.required = false;
            } else {
                btnMat.style.background = '#000080';
                btnMat.style.color = '#FFD700';
                btnCpf.style.background = '#ffffff';
                btnCpf.style.color = '#000080';
                cpfRow.style.display = 'none';
                matRow.style.display = 'block';
                if (cpfInput) cpfInput.required = false;
                if (matInput) matInput.required = true;
            }
        }

        if (btnCpf && btnMat) {
            btnCpf.addEventListener('click', () => { radioCpf.checked = true; setActive('cpf'); });
            btnMat.addEventListener('click', () => { radioMat.checked = true; setActive('matricula'); });
            setActive('cpf');
        }

        if (cpfInput) {
            cpfInput.addEventListener('input', function() {
                let v = this.value.replace(/\D/g, '');
                if (v.length > 11) v = v.slice(0, 11);
                v = v.replace(/(\d{3})(\d)/, '$1.$2');
                v = v.replace(/(\d{3})(\d)/, '$1.$2');
                v = v.replace(/(\d{3})(\d{1,2})$/, '$1-$2');
                this.value = v;
            });
        }

        const filtro = document.getElementById('filtro-candidato');
        const linhas = document.querySelectorAll('#tabela-candidatos tbody tr[data-search]');
        if (filtro && linhas.length) {
            filtro.addEventListener('input', function() {
                const q = this.value.toLowerCase().trim();
                linhas.forEach((tr) => {
                    const search = tr.getAttribute('data-search') || '';
                    tr.style.display = search.indexOf(q) !== -1 ? '' : 'none';
                });
            });
        }
    </script>
    <?php
}

include __DIR__ . '/templates/base.php';
