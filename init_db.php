<?php
require_once __DIR__ . '/inc/functions.php';

$pdo = get_db();
ensure_schema($pdo);

$totalEleitores = intval($pdo->query('SELECT COUNT(*) FROM eleitores')->fetchColumn());
$totalCandidatos = intval($pdo->query('SELECT COUNT(*) FROM candidatos')->fetchColumn());

echo 'Banco inicializado com sucesso.' . PHP_EOL;
echo 'Eleitores: ' . $totalEleitores . PHP_EOL;
echo 'Candidatos: ' . $totalCandidatos . PHP_EOL;
