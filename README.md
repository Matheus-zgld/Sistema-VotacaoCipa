# Sistema de Votação (versão sanitizada para repositório público)

Este projeto foi preparado para publicação no GitHub sem dados sensíveis.

## O que foi removido/sanitizado
- Credenciais reais de banco e administração.
- Segredos fixos de produção.
- Arquivos locais com dados e histórico de execução.

## Segurança para uso em produção
Antes de publicar ou subir em servidor, configure variáveis de ambiente com valores próprios:

- `APP_BASE_URL`
- `DB_TYPE` (`mysql` ou `sqlite`)
- `DB_HOST`
- `DB_PORT`
- `DB_NAME`
- `DB_USER`
- `DB_PASS`
- `VOTE_HASH_SECRET`
- `ADMIN_USER`
- `ADMIN_PASS`

## Execução básica
1. Configure o PHP com as extensões PDO necessárias (`pdo_mysql` para MySQL ou `pdo_sqlite` para SQLite).
2. Ajuste as variáveis de ambiente.
3. Abra `init_db.php` uma vez para criar as tabelas.
4. Acesse `index.php` para votação e `admin_login.php` para administração.

## Boas práticas para manter o repositório público
- Nunca versionar bancos locais (`*.db`) nem logs (`*.log`).
- Nunca manter senha real dentro de arquivo de código.
- Alterar `VOTE_HASH_SECRET` em cada ambiente.
- Usar senha forte para usuário admin.

## Observação
Esta versão é voltada a estudo e demonstração técnica. Faça revisão de segurança antes de uso em ambiente produtivo.
