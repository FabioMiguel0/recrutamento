# Estrutura do Sistema (para apresentacao na escola)

Este projeto tem **frontend (React + HTML/CSS/JS)** e **backend (PHP + MySQL)**.

## 1. Parte HTML
Arquivo principal do HTML:
- `darcan-recruitment/index.html`

O que os alunos podem alterar aqui:
- Titulo da pagina: `<title>`
- Importacoes externas (ex: Tailwind CDN, Google Fonts)
- Onde o React monta a interface: `<div id="root"></div>`

## 2. Parte CSS
Arquivo CSS global:
- `darcan-recruitment/index.css`

O que os alunos podem alterar aqui:
- Fonte principal do site (`body { font-family: ... }`)
- Cores de classes globais (`.bg-light-green`, `.text-light-green`)
- Estilos do scroll (`.custom-scrollbar`)

Observacao: a maior parte do estilo do sistema esta **nas classes do React** (Tailwind). 

## 3. Parte React (Frontend)
Arquivos React principais:
- `darcan-recruitment/App.tsx` (orquestra todo o sistema)
- `darcan-recruitment/index.tsx` (ponto de entrada do React)
- `darcan-recruitment/views/*` (telas: vagas, candidatos, testes, etc.)
- `darcan-recruitment/components/*` (componentes reutilizaveis)

O que os alunos podem alterar aqui:
- Textos dos botoes e labels.
- Fluxos de telas (ex: login -> dashboard).
- Componentes visuais (cards, tabelas, modais).

## 4. Parte JavaScript/TypeScript (Logica do Frontend)
Arquivos de logica:
- `darcan-recruitment/api.ts` (chamadas para o backend PHP)
- `darcan-recruitment/types.ts` (tipos de dados e enums)

O que os alunos podem alterar aqui:
- Endpoints do backend.
- Tipos de dados (ex: adicionar campos).

## 5. Parte PHP (Backend)
APIs principais:
- `public/api/login.php` (login e token)
- `public/api/jobs.php` (vagas)
- `public/api/tests.php` (testes)
- `public/api/applications.php` (candidaturas)

Configuracao da base:
- `app/config/Database.php`
- `app/.env`

O que os alunos podem alterar aqui:
- Regras de negocio (validacoes, fluxos)
- Campos que vao para a base de dados

## 6. Parte MySQL (Base de Dados)
Schema e tabelas principais:
- `users`
- `jobs`
- `applications`
- `online_tests`
- `online_test_questions`
- `application_documents`

Como explicar:
- O PHP grava e le dados destas tabelas.
- O React apenas mostra dados recebidos do PHP.

---

Resumo rapido para explicar em sala:
1. **HTML**: estrutura basica e onde o React entra.
2. **CSS**: estilos globais.
3. **React**: telas e interacao do utilizador.
4. **API (PHP)**: regras de negocio e banco de dados.
5. **MySQL**: onde tudo e guardado.
