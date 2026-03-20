<?php
require_once __DIR__ . '/inc/functions.php';

$pdo = get_db();
ensure_schema($pdo);

if (admin_is_authenticated()) {
    header('Location: admin.php');
    exit;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = isset($_POST['username']) ? trim($_POST['username']) : '';
    $password = isset($_POST['password']) ? (string)$_POST['password'] : '';

    if (admin_login($pdo, $username, $password)) {
        log_event($pdo, 'admin', $username, 'ADMIN_LOGIN', 'Login efetuado');
        header('Location: admin.php');
        exit;
    }

    $error = 'Usuário ou senha inválidos.';
}

$bg_color = BG_COLOR;
$fg_color = FG_COLOR;
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login Admin - Sistema de Votação</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body {
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Arial, sans-serif;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
            color: #fff;
            background-color: <?= $bg_color ?>;
            background-image: url('./imgs/fundo.png');
            background-size: cover;
            background-position: center center;
            background-repeat: no-repeat;
            background-attachment: fixed;
        }
        .container {
            background: #fff;
            color: #333;
            padding: 40px;
            border-radius: 15px;
            box-shadow: 0 10px 40px rgba(0, 0, 0, 0.3);
            max-width: 420px;
            width: 100%;
        }
        h1 { color: <?= $bg_color ?>; margin-bottom: 8px; font-size: 1.8em; text-align: center; }
        .subtitle { text-align: center; color: #666; margin-bottom: 30px; font-size: 0.95em; }
        .form-group { margin-bottom: 20px; }
        label { display: block; margin-bottom: 8px; font-weight: 600; color: #555; }
        input[type="text"], input[type="password"] {
            width: 100%;
            padding: 12px 15px;
            border: 2px solid #ddd;
            border-radius: 8px;
            font-size: 1em;
        }
        input[type="text"]:focus, input[type="password"]:focus {
            outline: none;
            border-color: <?= $bg_color ?>;
        }
        .btn {
            width: 100%;
            background: <?= $bg_color ?>;
            color: <?= $fg_color ?>;
            padding: 14px;
            border: none;
            border-radius: 10px;
            font-size: 1.05em;
            font-weight: 700;
            cursor: pointer;
        }
        .error {
            background: #fee;
            border: 1px solid #fcc;
            color: #c33;
            padding: 12px;
            border-radius: 8px;
            margin-bottom: 20px;
            text-align: center;
        }
        .back-link { text-align: center; margin-top: 20px; }
        .back-link a { color: <?= $bg_color ?>; text-decoration: none; font-weight: 600; }
    </style>
</head>
<body>
    <div class="container">
        <h1>🔐 Área Admin</h1>
        <p class="subtitle">Sistema de Votação</p>

        <?php if ($error): ?>
            <div class="error"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>

        <form method="POST">
            <div class="form-group">
                <label for="username">Usuário</label>
                <input type="text" id="username" name="username" required autofocus>
            </div>
            <div class="form-group">
                <label for="password">Senha</label>
                <input type="password" id="password" name="password" required>
            </div>
            <button type="submit" class="btn">Entrar</button>
        </form>

        <div class="back-link">
            <a href="index.php">← Voltar para votação</a>
        </div>
    </div>
</body>
</html>
