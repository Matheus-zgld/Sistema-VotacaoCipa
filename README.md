# Sistema de Votação

Aplicação web para condução de processos de votação internos de forma simples, com registro de votos, painel administrativo e acompanhamento da apuração.

## Propósito

O projeto foi criado para facilitar votações organizacionais com uma interface direta para o eleitor e uma área administrativa para gestão do processo.

## Funcionalidades principais

- Identificação do eleitor por dados cadastrais.
- Registro de voto com controle para evitar duplicidade.
- Cadastro e gerenciamento de candidatos.
- Painel administrativo com indicadores de participação.
- Apuração com ranking de candidatos por quantidade de votos.
- Logs de eventos para apoio à auditoria do processo.

## Perfis de uso

- **Eleitor:** acessa a página de votação, se identifica e registra seu voto.
- **Administrador:** gerencia candidatos, acompanha participação e consulta resultados.

## Fluxo geral

1. Eleitores e candidatos são disponibilizados no sistema.
2. O eleitor se identifica e seleciona um candidato.
3. O voto é registrado e o eleitor fica marcado como já votou.
4. A administração acompanha a evolução da votação e a apuração.

## Tecnologias

- PHP
- Banco de dados relacional (MySQL ou SQLite, conforme ambiente)
- Interface web responsiva

## Observação

Este repositório representa uma base funcional de sistema de votação e pode ser adaptado para diferentes cenários institucionais.
