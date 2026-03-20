<?php
require_once __DIR__ . '/../config.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function get_db() {
    $drivers = PDO::getAvailableDrivers();
    $targetDriver = DB_TYPE === 'mysql' ? 'mysql' : 'sqlite';

    if (!in_array($targetDriver, $drivers, true)) {
        $available = empty($drivers) ? 'nenhum' : implode(', ', $drivers);
        $requiredExt = $targetDriver === 'mysql' ? 'pdo_mysql' : 'pdo_sqlite + sqlite3';
        throw new RuntimeException('Driver PDO ausente para "' . DB_TYPE . '". Ative a extensão ' . $requiredExt . ' no php.ini. Drivers disponíveis: ' . $available . '.');
    }

    if (DB_TYPE === 'mysql') {
        $dsn = 'mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . DB_NAME . ';charset=utf8mb4';
        $pdo = new PDO($dsn, DB_USER, DB_PASS);
    } else {
        $pdo = new PDO('sqlite:' . DB_PATH);
    }
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    return $pdo;
}

function normalize_cpf($cpf) {
    return preg_replace('/\D/', '', (string)$cpf);
}

function validate_cpf($cpf) {
    $cpf = normalize_cpf($cpf);
    if (strlen($cpf) !== 11) {
        return false;
    }
    if (preg_match('/^(\d)\1{10}$/', $cpf)) {
        return false;
    }

    $calc = function ($digits) {
        $sum = 0;
        $len = strlen($digits);
        for ($i = 0; $i < $len; $i++) {
            $sum += intval($digits[$i]) * ($len + 1 - $i);
        }
        $rest = $sum % 11;
        return ($rest < 2) ? 0 : (11 - $rest);
    };

    $d1 = $calc(substr($cpf, 0, 9));
    $d2 = $calc(substr($cpf, 0, 10));

    return intval($cpf[9]) === $d1 && intval($cpf[10]) === $d2;
}

function now_expr() {
    return DB_TYPE === 'mysql' ? 'NOW()' : "datetime('now')";
}

function now_brasilia() {
    $dt = new DateTime('now', new DateTimeZone('America/Sao_Paulo'));
    return $dt->format('Y-m-d H:i:s');
}

function sqlite_table_exists(PDO $pdo, $tableName) {
    $st = $pdo->prepare("SELECT 1 FROM sqlite_master WHERE type='table' AND name = ? LIMIT 1");
    $st->execute([$tableName]);
    return (bool)$st->fetchColumn();
}

function sqlite_table_columns(PDO $pdo, $tableName) {
    $st = $pdo->query('PRAGMA table_info(' . $tableName . ')');
    $cols = $st->fetchAll(PDO::FETCH_ASSOC);
    return array_map(function ($col) { return $col['name']; }, $cols);
}

function mysql_column_exists(PDO $pdo, $tableName, $columnName) {
    if (DB_TYPE !== 'mysql') {
        return false;
    }

    $safeTable = str_replace('`', '', (string)$tableName);
    $safeColumn = str_replace('`', '', (string)$columnName);
    $stmt = $pdo->query("SHOW COLUMNS FROM `{$safeTable}` LIKE " . $pdo->quote($safeColumn));
    return (bool)$stmt->fetch(PDO::FETCH_ASSOC);
}

function mysql_add_column_if_missing(PDO $pdo, $tableName, $columnName, $columnSql) {
    if (DB_TYPE !== 'mysql') {
        return;
    }

    try {
        if (mysql_column_exists($pdo, $tableName, $columnName)) {
            return;
        }

        $safeTable = str_replace('`', '', (string)$tableName);
        $safeColumn = str_replace('`', '', (string)$columnName);
        $pdo->exec("ALTER TABLE `{$safeTable}` ADD COLUMN `{$safeColumn}` {$columnSql}");
    } catch (Throwable $e) {
    }
}

function mysql_supports_votos_ajuste(PDO $pdo) {
    return DB_TYPE === 'mysql' && mysql_column_exists($pdo, 'candidatos', 'votos_ajuste');
}

function insert_eleitor_from_row(PDO $pdo, $matricula, $nome, $cpf, $jaVotou = 0, $dataVoto = null) {
    $matricula = trim((string)$matricula);
    $nome = trim((string)$nome);
    $cpf = normalize_cpf($cpf);
    $jaVotou = intval($jaVotou) === 1 ? 1 : 0;
    $dataVoto = trim((string)$dataVoto);
    if ($dataVoto === '') {
        $dataVoto = null;
    }

    if ($matricula === '' || $nome === '' || strlen($cpf) !== 11) {
        return false;
    }

    if (DB_TYPE === 'sqlite') {
        $ins = $pdo->prepare('INSERT OR IGNORE INTO eleitores (matricula, nome_completo, cpf, ja_votou, data_voto) VALUES (?, ?, ?, ?, ?)');
    } else {
        $ins = $pdo->prepare('INSERT IGNORE INTO eleitores (matricula, nome_completo, cpf, ja_votou, data_voto) VALUES (?, ?, ?, ?, ?)');
    }
    $ins->execute([$matricula, $nome, $cpf, $jaVotou, $dataVoto]);
    return $ins->rowCount() > 0;
}

function migrate_eleitores_from_sqlite_funcionarios(PDO $targetPdo, PDO $sourcePdo) {
    if (!sqlite_table_exists($sourcePdo, 'funcionarios')) {
        return 0;
    }

    $columns = sqlite_table_columns($sourcePdo, 'funcionarios');
    $hasBrindeStatus = in_array('brinde_status', $columns, true);
    $hasDataResgate = in_array('data_resgate', $columns, true);

    $select = 'SELECT matricula, nome_completo, cpf';
    if ($hasBrindeStatus) {
        $select .= ', brinde_status';
    }
    if ($hasDataResgate) {
        $select .= ', data_resgate';
    }
    $select .= ' FROM funcionarios WHERE matricula IS NOT NULL AND cpf IS NOT NULL';

    $rows = $sourcePdo->query($select)->fetchAll(PDO::FETCH_ASSOC);
    $inserted = 0;
    foreach ($rows as $row) {
        $jaVotou = $hasBrindeStatus ? intval($row['brinde_status']) : 0;
        $dataVoto = $hasDataResgate ? $row['data_resgate'] : null;
        if (insert_eleitor_from_row($targetPdo, $row['matricula'], $row['nome_completo'], $row['cpf'], $jaVotou, $dataVoto)) {
            $inserted++;
        }
    }
    return $inserted;
}

function insert_candidato_from_row(PDO $pdo, $matricula, $nome, $ativo = 1) {
    $matricula = trim((string)$matricula);
    $nome = trim((string)$nome);
    $ativo = intval($ativo) === 1 ? 1 : 0;

    if ($matricula === '' || $nome === '') {
        return false;
    }

    if (DB_TYPE === 'sqlite') {
        $ins = $pdo->prepare('INSERT OR IGNORE INTO candidatos (matricula, nome_completo, ativo) VALUES (?, ?, ?)');
    } else {
        $ins = $pdo->prepare('INSERT IGNORE INTO candidatos (matricula, nome_completo, ativo) VALUES (?, ?, ?)');
    }
    $ins->execute([$matricula, $nome, $ativo]);
    return $ins->rowCount() > 0;
}

function migrate_app_from_sqlite(PDO $targetPdo, PDO $sourcePdo) {
    $migrated = [
        'eleitores' => 0,
        'candidatos' => 0,
        'votos' => 0,
        'logs' => 0
    ];

    if (sqlite_table_exists($sourcePdo, 'candidatos')) {
        $rows = $sourcePdo->query('SELECT matricula, nome_completo, ativo FROM candidatos')->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as $row) {
            if (insert_candidato_from_row($targetPdo, $row['matricula'], $row['nome_completo'], $row['ativo'])) {
                $migrated['candidatos']++;
            }
        }
    }

    if (sqlite_table_exists($sourcePdo, 'eleitores')) {
        $rows = $sourcePdo->query('SELECT matricula, nome_completo, cpf, ja_votou, data_voto FROM eleitores')->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as $row) {
            if (insert_eleitor_from_row($targetPdo, $row['matricula'], $row['nome_completo'], $row['cpf'], $row['ja_votou'], $row['data_voto'])) {
                $migrated['eleitores']++;
            }
        }
    }

    if (sqlite_table_exists($sourcePdo, 'votos') && sqlite_table_exists($sourcePdo, 'candidatos')) {
        $voteRows = $sourcePdo->query('SELECT v.hash_votante, v.created_at, c.matricula FROM votos v INNER JOIN candidatos c ON c.id = v.candidato_id')->fetchAll(PDO::FETCH_ASSOC);
        $lookupTarget = $targetPdo->prepare('SELECT id FROM candidatos WHERE matricula = ? LIMIT 1');
        $insertVote = $targetPdo->prepare('INSERT INTO votos (candidato_id, hash_votante, created_at) VALUES (?, ?, ?)');

        foreach ($voteRows as $voteRow) {
            $lookupTarget->execute([$voteRow['matricula']]);
            $targetCandidateId = $lookupTarget->fetchColumn();
            if (!$targetCandidateId) {
                continue;
            }

            $createdAt = trim((string)$voteRow['created_at']);
            if ($createdAt === '') {
                $createdAt = now_brasilia();
            }
            $insertVote->execute([intval($targetCandidateId), (string)$voteRow['hash_votante'], $createdAt]);
            $migrated['votos']++;
        }
    }

    if (sqlite_table_exists($sourcePdo, 'event_logs')) {
        $rows = $sourcePdo->query('SELECT actor_type, actor_id, `action`, details, remote_addr, user_agent, created_at FROM event_logs')->fetchAll(PDO::FETCH_ASSOC);
        $ins = $targetPdo->prepare('INSERT INTO event_logs (actor_type, actor_id, `action`, details, remote_addr, user_agent, created_at) VALUES (?, ?, ?, ?, ?, ?, ?)');

        foreach ($rows as $row) {
            $createdAt = trim((string)$row['created_at']);
            if ($createdAt === '') {
                $createdAt = now_brasilia();
            }

            $ins->execute([
                (string)$row['actor_type'],
                (string)$row['actor_id'],
                (string)$row['action'],
                (string)$row['details'],
                (string)$row['remote_addr'],
                substr((string)$row['user_agent'], 0, 255),
                $createdAt
            ]);
            $migrated['logs']++;
        }
    }

    return $migrated;
}

function seed_default_eleitores_base(PDO $pdo) {
    $base = [
        ['100001', 'ELEITOR TESTE 1', '52998224725'],
        ['100002', 'ELEITOR TESTE 2', '11144477735'],
        ['100003', 'ELEITOR TESTE 3', '98765432100'],
        ['100004', 'ELEITOR TESTE 4', '12345678909'],
        ['100005', 'ELEITOR TESTE 5', '39053344705']
    ];

    $inserted = 0;
    foreach ($base as $item) {
        if (insert_eleitor_from_row($pdo, $item[0], $item[1], $item[2], 0, null)) {
            $inserted++;
        }
    }
    return $inserted;
}

function ensure_schema(PDO $pdo) {
    if (DB_TYPE === 'mysql') {
        $pdo->exec("CREATE TABLE IF NOT EXISTS admins (
            id INT AUTO_INCREMENT PRIMARY KEY,
            username VARCHAR(100) NOT NULL UNIQUE,
            password_hash VARCHAR(255) NOT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP
        )");

        $pdo->exec("CREATE TABLE IF NOT EXISTS eleitores (
            id INT AUTO_INCREMENT PRIMARY KEY,
            matricula VARCHAR(50) NOT NULL UNIQUE,
            nome_completo VARCHAR(255) NOT NULL,
            cpf VARCHAR(20) NOT NULL UNIQUE,
            ja_votou TINYINT(1) NOT NULL DEFAULT 0,
            data_voto DATETIME NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_eleitor_nome (nome_completo),
            INDEX idx_eleitor_votou (ja_votou)
        )");

        $pdo->exec("CREATE TABLE IF NOT EXISTS candidatos (
            id INT AUTO_INCREMENT PRIMARY KEY,
            matricula VARCHAR(50) NOT NULL UNIQUE,
            nome_completo VARCHAR(255) NOT NULL,
            ativo TINYINT(1) NOT NULL DEFAULT 1,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_candidato_nome (nome_completo),
            INDEX idx_candidato_ativo (ativo)
        )");

        $pdo->exec("CREATE TABLE IF NOT EXISTS votos (
            id INT AUTO_INCREMENT PRIMARY KEY,
            candidato_id INT NOT NULL,
            hash_votante VARCHAR(64) NOT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_voto_candidato (candidato_id),
            INDEX idx_voto_hash (hash_votante),
            CONSTRAINT fk_voto_candidato FOREIGN KEY (candidato_id) REFERENCES candidatos(id)
        )");

        $pdo->exec("CREATE TABLE IF NOT EXISTS event_logs (
            id INT AUTO_INCREMENT PRIMARY KEY,
            actor_type VARCHAR(30) NOT NULL,
            actor_id VARCHAR(120) DEFAULT '',
            `action` VARCHAR(80) NOT NULL,
            details TEXT,
            remote_addr VARCHAR(80) DEFAULT '',
            user_agent VARCHAR(255) DEFAULT '',
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_logs_action (`action`),
            INDEX idx_logs_date (created_at)
        )");

        mysql_add_column_if_missing($pdo, 'candidatos', 'matricula', "VARCHAR(50) NOT NULL DEFAULT ''");
        mysql_add_column_if_missing($pdo, 'candidatos', 'nome_completo', "VARCHAR(255) NOT NULL DEFAULT ''");
        mysql_add_column_if_missing($pdo, 'candidatos', 'ativo', 'TINYINT(1) NOT NULL DEFAULT 1');
        mysql_add_column_if_missing($pdo, 'candidatos', 'created_at', 'DATETIME DEFAULT CURRENT_TIMESTAMP');
        mysql_add_column_if_missing($pdo, 'candidatos', 'votos_ajuste', 'INT NOT NULL DEFAULT 0');

        mysql_add_column_if_missing($pdo, 'event_logs', 'actor_type', "VARCHAR(30) NOT NULL DEFAULT ''");
        mysql_add_column_if_missing($pdo, 'event_logs', 'action', "VARCHAR(80) NOT NULL DEFAULT ''");
        mysql_add_column_if_missing($pdo, 'event_logs', 'actor_id', "VARCHAR(120) DEFAULT ''");
        mysql_add_column_if_missing($pdo, 'event_logs', 'details', 'TEXT NULL');
        mysql_add_column_if_missing($pdo, 'event_logs', 'remote_addr', "VARCHAR(80) DEFAULT ''");
        mysql_add_column_if_missing($pdo, 'event_logs', 'user_agent', "VARCHAR(255) DEFAULT ''");
        mysql_add_column_if_missing($pdo, 'event_logs', 'created_at', 'DATETIME DEFAULT CURRENT_TIMESTAMP');
    } else {
        $pdo->exec("CREATE TABLE IF NOT EXISTS admins (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            username TEXT NOT NULL UNIQUE,
            password_hash TEXT NOT NULL,
            created_at TEXT DEFAULT (datetime('now'))
        )");

        $pdo->exec("CREATE TABLE IF NOT EXISTS eleitores (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            matricula TEXT NOT NULL UNIQUE,
            nome_completo TEXT NOT NULL,
            cpf TEXT NOT NULL UNIQUE,
            ja_votou INTEGER NOT NULL DEFAULT 0,
            data_voto TEXT NULL,
            created_at TEXT DEFAULT (datetime('now'))
        )");

        $pdo->exec("CREATE TABLE IF NOT EXISTS candidatos (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            matricula TEXT NOT NULL UNIQUE,
            nome_completo TEXT NOT NULL,
            ativo INTEGER NOT NULL DEFAULT 1,
            created_at TEXT DEFAULT (datetime('now'))
        )");

        $pdo->exec("CREATE TABLE IF NOT EXISTS votos (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            candidato_id INTEGER NOT NULL,
            hash_votante TEXT NOT NULL,
            created_at TEXT DEFAULT (datetime('now')),
            FOREIGN KEY (candidato_id) REFERENCES candidatos(id)
        )");

        $pdo->exec("CREATE TABLE IF NOT EXISTS event_logs (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            actor_type TEXT NOT NULL,
            actor_id TEXT DEFAULT '',
            `action` TEXT NOT NULL,
            details TEXT,
            remote_addr TEXT DEFAULT '',
            user_agent TEXT DEFAULT '',
            created_at TEXT DEFAULT (datetime('now'))
        )");
    }

    global $ADMIN_USERS;
    foreach ($ADMIN_USERS as $username => $password) {
        $stmt = $pdo->prepare('SELECT id, password_hash FROM admins WHERE username = ?');
        $stmt->execute([$username]);
        $adminRow = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($adminRow && !empty($adminRow['id'])) {
            if (!password_verify((string)$password, (string)$adminRow['password_hash'])) {
                $newHash = password_hash($password, PASSWORD_DEFAULT);
                $upd = $pdo->prepare('UPDATE admins SET password_hash = ? WHERE id = ?');
                $upd->execute([$newHash, intval($adminRow['id'])]);
            }
            continue;
        }

        $hash = password_hash($password, PASSWORD_DEFAULT);
        $ins = $pdo->prepare('INSERT INTO admins (username, password_hash) VALUES (?, ?)');
        $ins->execute([$username, $hash]);
    }

    $countEleitores = intval($pdo->query('SELECT COUNT(*) FROM eleitores')->fetchColumn());
    $countCandidatos = intval($pdo->query('SELECT COUNT(*) FROM candidatos')->fetchColumn());
    $countVotos = intval($pdo->query('SELECT COUNT(*) FROM votos')->fetchColumn());

    if ($countEleitores === 0 && $countCandidatos === 0 && $countVotos === 0) {
        $migrated = 0;

        if (DB_TYPE === 'sqlite') {
            if (sqlite_table_exists($pdo, 'funcionarios')) {
                $migrated += migrate_eleitores_from_sqlite_funcionarios($pdo, $pdo);
            }

            if ($migrated === 0) {
                $legacyPath = BASE_PATH . '/funcionarios.db';
                if (file_exists($legacyPath)) {
                    $legacyPdo = new PDO('sqlite:' . $legacyPath);
                    $legacyPdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
                    $migrated += migrate_eleitores_from_sqlite_funcionarios($pdo, $legacyPdo);
                }
            }
        } elseif (DB_TYPE === 'mysql') {
            $sqliteSources = [
                BASE_PATH . '/votacao.db',
                BASE_PATH . '/funcionarios.db'
            ];

            foreach ($sqliteSources as $sourcePath) {
                if (!file_exists($sourcePath)) {
                    continue;
                }

                try {
                    $sourcePdo = new PDO('sqlite:' . $sourcePath);
                    $sourcePdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

                    if ($sourcePath === BASE_PATH . '/funcionarios.db') {
                        $migrated += migrate_eleitores_from_sqlite_funcionarios($pdo, $sourcePdo);
                    } else {
                        $appMigrated = migrate_app_from_sqlite($pdo, $sourcePdo);
                        $migrated += intval($appMigrated['eleitores']) + intval($appMigrated['candidatos']) + intval($appMigrated['votos']);
                    }
                } catch (Throwable $e) {
                }

                if ($migrated > 0) {
                    break;
                }
            }
        }

        if ($migrated === 0) {
            seed_default_eleitores_base($pdo);
        }
    }
}

function log_event(PDO $pdo, $actorType, $actorId, $action, $details = '') {
    $remote = '';
    if (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
        $remote = trim(explode(',', $_SERVER['HTTP_X_FORWARDED_FOR'])[0]);
    } elseif (!empty($_SERVER['REMOTE_ADDR'])) {
        $remote = $_SERVER['REMOTE_ADDR'];
    }
    $ua = !empty($_SERVER['HTTP_USER_AGENT']) ? substr($_SERVER['HTTP_USER_AGENT'], 0, 255) : '';

    $sql = 'INSERT INTO event_logs (actor_type, actor_id, `action`, details, remote_addr, user_agent, created_at) VALUES (?, ?, ?, ?, ?, ?, ?)';
    $stmt = $pdo->prepare($sql);
    $stmt->execute([(string)$actorType, (string)$actorId, (string)$action, (string)$details, (string)$remote, (string)$ua, now_brasilia()]);
}

function format_cpf($cpf) {
    $cpf = normalize_cpf($cpf);
    if (strlen($cpf) !== 11) {
        return $cpf;
    }
    return substr($cpf, 0, 3) . '.' . substr($cpf, 3, 3) . '.' . substr($cpf, 6, 3) . '-' . substr($cpf, 9, 2);
}

function admin_is_authenticated() {
    return !empty($_SESSION['admin_user']);
}

function admin_require_auth() {
    if (!admin_is_authenticated()) {
        header('Location: admin_login.php');
        exit;
    }
}

function admin_login(PDO $pdo, $username, $password) {
    $stmt = $pdo->prepare('SELECT id, username, password_hash FROM admins WHERE username = ? LIMIT 1');
    $stmt->execute([trim((string)$username)]);
    $admin = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$admin || !password_verify((string)$password, $admin['password_hash'])) {
        return false;
    }

    $_SESSION['admin_user'] = $admin['username'];
    $_SESSION['admin_id'] = $admin['id'];
    return true;
}

function find_eleitor_by_identifier(PDO $pdo, $identifierType, $cpf, $matricula) {
    if ($identifierType === 'cpf') {
        $cpfClean = normalize_cpf($cpf);
        if (!validate_cpf($cpfClean)) {
            return [null, 'CPF inválido'];
        }
        $stmt = $pdo->prepare('SELECT * FROM eleitores WHERE cpf = ? LIMIT 1');
        $stmt->execute([$cpfClean]);
    } else {
        $matricula = trim((string)$matricula);
        if ($matricula === '') {
            return [null, 'Informe a matrícula'];
        }
        $stmt = $pdo->prepare('SELECT * FROM eleitores WHERE matricula = ? LIMIT 1');
        $stmt->execute([$matricula]);
    }

    $eleitor = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$eleitor) {
        return [null, 'Eleitor não encontrado'];
    }

    return [$eleitor, ''];
}

function cast_vote(PDO $pdo, $eleitorId, $candidatoId) {
    $pdo->beginTransaction();
    try {
        $stEleitor = $pdo->prepare('SELECT id, cpf, matricula, ja_votou FROM eleitores WHERE id = ? LIMIT 1');
        $stEleitor->execute([intval($eleitorId)]);
        $eleitor = $stEleitor->fetch(PDO::FETCH_ASSOC);
        if (!$eleitor) {
            $pdo->rollBack();
            return [false, 'Eleitor inválido.'];
        }
        if (intval($eleitor['ja_votou']) === 1) {
            $pdo->rollBack();
            return [false, 'Seu voto já foi registrado anteriormente.'];
        }

        $stCandidato = $pdo->prepare('SELECT id FROM candidatos WHERE id = ? AND ativo = 1 LIMIT 1');
        $stCandidato->execute([intval($candidatoId)]);
        if (!$stCandidato->fetchColumn()) {
            $pdo->rollBack();
            return [false, 'Candidato inválido ou inativo.'];
        }

        $up = $pdo->prepare('UPDATE eleitores SET ja_votou = 1, data_voto = ? WHERE id = ? AND ja_votou = 0');
        $up->execute([now_brasilia(), intval($eleitorId)]);
        if ($up->rowCount() !== 1) {
            $pdo->rollBack();
            return [false, 'Não foi possível registrar o voto.'];
        }

        $hashVotante = hash('sha256', $eleitor['id'] . '|' . normalize_cpf($eleitor['cpf']) . '|' . VOTE_HASH_SECRET);
        $ins = $pdo->prepare('INSERT INTO votos (candidato_id, hash_votante, created_at) VALUES (?, ?, ?)');
        $ins->execute([intval($candidatoId), $hashVotante, now_brasilia()]);

        $pdo->commit();
        return [true, substr($hashVotante, 0, 12)];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        return [false, 'Erro ao registrar voto.'];
    }
}

?>
