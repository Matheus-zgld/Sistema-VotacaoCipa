# Deploy no cPanel (MySQL) - pronto para copiar e colar

## 1) O que já foi ajustado no código
- `config.php` agora usa **MySQL como padrão** (`DB_TYPE = mysql`).
- `config.php` também aceita variáveis de ambiente (`DB_HOST`, `DB_USER`, `DB_PASS`, `DB_NAME`, `DB_PORT`).
- Na primeira execução, `ensure_schema()` cria as tabelas automaticamente.
- Se existir `votacao.db`/`funcionarios.db`, o sistema tenta migrar dados para MySQL automaticamente.

## 2) Passo a passo no cPanel
1. Crie o banco MySQL no cPanel.
2. Crie um usuário MySQL e vincule ao banco com **ALL PRIVILEGES**.
3. Faça upload de todos os arquivos para a pasta do site.
4. Edite `config.php` (se necessário) com os dados do banco:

```php
define('DB_HOST', cfg_env('DB_HOST', 'localhost'));
define('DB_USER', cfg_env('DB_USER', 'SEU_USUARIO_MYSQL'));
define('DB_PASS', cfg_env('DB_PASS', 'SUA_SENHA_MYSQL'));
define('DB_NAME', cfg_env('DB_NAME', 'SEU_BANCO_MYSQL'));
define('DB_PORT', intval(cfg_env('DB_PORT', '3306')));
```

5. Acesse uma vez: `https://SEU_DOMINIO/init_db.php`
6. Se aparecer “Banco inicializado com sucesso”, está ok.

## 3) Sobre phpMyAdmin (sua dúvida)
Sim, você consegue alterar dados pelo phpMyAdmin no cPanel e a interface web reflete isso na hora (na próxima atualização da página).

### Tabelas principais
- `candidatos`: candidatos e status ativo/inativo.
- `eleitores`: controle de quem já votou (`ja_votou`) e `data_voto`.
- `votos`: cada voto registrado.

### Atenção importante
Para manter consistência, **não altere só uma tabela isolada**.
Exemplo: se apagar votos de um eleitor, também ajuste `eleitores.ja_votou = 0` para ele voltar a poder votar.

## 4) SQL úteis para administração rápida

### Ver ranking de votos
```sql
SELECT c.nome_completo, c.matricula, COUNT(v.id) AS total_votos
FROM candidatos c
LEFT JOIN votos v ON v.candidato_id = c.id
WHERE c.ativo = 1
GROUP BY c.id, c.nome_completo, c.matricula
ORDER BY total_votos DESC, c.nome_completo;
```

### Resetar votação de um eleitor por matrícula (permitir votar novamente)
```sql
UPDATE eleitores
SET ja_votou = 0,
    data_voto = NULL
WHERE matricula = 'MATRICULA_AQUI';
```

> Observação: isso não apaga votos já contabilizados no candidato. Se também quiser remover voto(s), execute o ajuste na tabela `votos` conforme sua regra de auditoria.

### Desativar um candidato
```sql
UPDATE candidatos
SET ativo = 0
WHERE matricula = 'MATRICULA_CANDIDATO';
```

## 5) Checklist final de produção
- `DB_TYPE` em `mysql`.
- Credenciais do MySQL corretas.
- `VOTE_HASH_SECRET` alterado para um segredo forte e único.
- `init_db.php` executado com sucesso.
- Login admin funcionando.
- Votação e painel refletindo dados do MySQL.
