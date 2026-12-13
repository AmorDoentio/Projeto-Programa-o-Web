# Gestão de Funcionários

Sistema web de RH para cadastrar, consultar e desligar funcionários, organizados em departamentos e
cargos, com o registro de férias e afastamentos. Trabalho da disciplina de
Programação Web.

**Sem frameworks.** Apenas Apache, PHP 8.3, JavaScript (módulos ES nativos), HTML, CSS, MariaDB e Docker.
Nada de Laravel, React, Composer ou `npm install`.

> Estado atual: **concluído (8 de 8 fases)**. Os defeitos do projeto original foram corrigidos (Fase 1), o cadastro
> genérico de pessoas virou o cadastro de funcionários (Fase 2), entraram departamentos e cargos com
> faixa salarial (Fase 3), o registro de férias e afastamentos (Fase 4), o login com perfis de acesso
> (Fase 5), o novo visual com menu lateral e painel (Fase 6) e os dados de demonstração com um acesso
> de cada perfil (Fase 7), com verificação final (Fase 8). Depois, o banco passou de SQLite para
> MariaDB, com as mesmas tabelas, regras e dados de demonstração. Ver [Roteiro](#9-roteiro).

---

## 1. Como executar

Pré-requisitos: Docker e Docker Compose.

```bash
docker compose up --build
```

Aguarde o backend ficar `healthy` e acesse **<http://localhost:8080>**.

### Acessos de demonstração

Na primeira subida o banco já vem preenchido: 5 departamentos, 7 cargos, 20 funcionários fictícios
(17 ativos, 1 afastado e 2 desligados), férias e afastamentos marcados em relação à data de hoje (há
sempre alguém ausente, algo agendado e histórico concluído) e um acesso de cada perfil:

| Perfil      | E-mail                       | Senha            | Quem é                                     |
| ----------- | ---------------------------- | ---------------- | ------------------------------------------ |
| RH          | `admin@empresa.com.br`       | `Admin1234`      | administrador inicial, sem cadastro        |
| RH          | `rh@empresa.com.br`          | `Rh12345678`     | Juliana Prates, coordenadora de RH         |
| Gestor      | `gestor@empresa.com.br`      | `Gestor123`      | Ricardo Almeida, gerente de Tecnologia     |
| Funcionário | `funcionario@empresa.com.br` | `Funcionario123` | Beatriz Fontes, desenvolvedora (equipe do Ricardo) |

Entre com cada um para ver o que cada perfil enxerga (tabela de perfis na seção 2).

### Roteiro rápido de avaliação

1. Entre como **RH** (`admin@empresa.com.br`): o Painel mostra ativos, ausentes hoje, agendadas,
   desligados e os ativos por departamento.
2. Em **Funcionários**, busque "andre" (acha "André", sem acento) ou parte de um CPF, filtre por departamento e mude de página.
   Cadastre um funcionário com salário fora da faixa do cargo: a API recusa e explica.
3. Desligue um funcionário: ele continua na lista (filtro "Desligados"), sem poder ser editado.
4. Em **Férias e afastamentos**, tente registrar um período que se sobrepõe a outro: recusado.
5. Saia e entre como **Gestor** (`gestor@empresa.com.br`): só vê a própria equipe em detalhe, sem
   salário nem CPF, e registra férias só da equipe.
6. Entre como **Funcionário** (`funcionario@empresa.com.br`): vê os próprios dados completos em
   "Meus dados" e, dos colegas, só nome, contato, departamento e cargo.
7. Diminua a janela (ou abra no celular): o menu vira gaveta e as tabelas viram cartões. Os mesmos acessos
aparecem no log do backend (`docker compose logs backend`).

Os dados de demonstração só entram num banco **sem nenhum departamento e nenhum funcionário**; nunca
se misturam com dados já cadastrados. Para começar vazio, só com o administrador:

```bash
DADOS_DEMO=0 docker compose up --build
```

O administrador inicial é criado quando não há nenhum usuário. Para usar outras credenciais:

```bash
ADMIN_EMAIL=rh@minhaempresa.com.br ADMIN_SENHA='OutraSenha123' docker compose up --build
```

Para voltar ao estado inicial (apaga tudo e recarrega a demonstração):

```bash
docker compose down -v && docker compose up --build
```

```bash
docker compose down          # para, mantendo o banco (volume)
docker compose down -v       # para e apaga o banco
docker compose logs -f backend
```

| Camada        | Tecnologia                                 | Endereço                                  |
| ------------- | ------------------------------------------ | ----------------------------------------- |
| Frontend      | Apache `httpd:2.4-alpine` + HTML/CSS/JS    | http://localhost:8080                     |
| API           | Apache + PHP 8.3 (`php:8.3-apache`)        | http://localhost:8080/api (pelo proxy) e http://localhost:8081 |
| Banco         | MariaDB 11.4 (`mariadb:11.4`) via PDO, no volume `db-data` | interno (serviço `db`, porta 3306 não publicada) |

O navegador fala só com o frontend: o Apache do frontend encaminha `/api/*` para o container da API
(`frontend/docker/app.conf`). Por isso o sistema funciona em qualquer endereço ou porta e não depende
de CORS.

---

## 2. O que o sistema faz

- **Painel** (tela inicial): números do dia e listas de quem está ausente hoje e das próximas férias.
  O RH vê a empresa inteira (com os ativos por departamento e atalhos), o gestor vê a equipe dele e o
  funcionário vê as próprias férias.
- **Visual**: menu lateral com ícones; no celular ele vira uma gaveta (botão ☰, fecha com Esc ou ao
  escolher uma tela) e as tabelas viram cartões empilhados, sem rolagem para o lado.
- **Cadastro de funcionários**: nome, CPF, RG, data de nascimento, e-mail, telefone, departamento,
  cargo, data de admissão, salário e situação (ativo ou afastado).
- **Listagem** com busca por nome (sem diferenciar acentos nem maiúsculas: "jose" acha "José") ou por
  CPF (com ou sem máscara), filtros por situação, departamento e cargo, e paginação de 10 em 10.
- **Departamentos** (nome e descrição) e **cargos** (nome e faixa salarial), cada um na sua aba, com
  a contagem de funcionários ativos. O nome é único (sem diferenciar maiúsculas).
- **Faixa salarial**: o salário do funcionário precisa estar dentro da faixa do cargo. A faixa não pode
  ser estreitada de um jeito que deixe um funcionário ativo ou afastado de fora (`409`).
- **Férias e afastamentos** (aba própria): férias, licença médica, licença-maternidade,
  licença-paternidade e outros afastamentos, com período, dias e situação (agendada, em andamento ou
  concluída). A lista de funcionários mostra quem está ausente hoje ("De férias até 20/12/2026").
- **Exclusão protegida**: departamento ou cargo com funcionário vinculado não é excluído (`409`), nem
  quando o vínculo é de um desligado, que fica no histórico. O banco também impede (`ON DELETE RESTRICT`).
- **Desligamento**: registra a data e muda a situação para "desligado". O cadastro **não é apagado**:
  fica como histórico e não pode mais ser alterado nem excluído.
- **Exclusão**: só para um cadastro feito por engano, e nunca de um funcionário desligado.
- **Login e perfis**: cada acesso tem um perfil. As regras valem na API; a tela só esconde o que o
  perfil não usa.

| O que                          | RH                 | Gestor                                        | Funcionário                         |
| ------------------------------ | ------------------ | --------------------------------------------- | ----------------------------------- |
| Telas                          | todas + Usuários   | Funcionários e Férias                         | Funcionários e Férias               |
| Próprio cadastro               | completo           | completo ("Meus dados")                       | completo ("Meus dados")             |
| Colegas do mesmo departamento  | completo           | dados profissionais (sem CPF, RG, nascimento e salário) | nome, e-mail, telefone, departamento e cargo |
| Demais funcionários            | completo           | nome, e-mail, telefone, departamento e cargo  | nome, e-mail, telefone, departamento e cargo |
| Desligados                     | sim                | não                                           | não                                 |
| Faixa salarial dos cargos      | sim                | não                                           | não                                 |
| Cadastrar/alterar funcionários, departamentos e cargos | sim | não                          | não                                 |
| Férias e afastamentos          | todos              | registra os da equipe (menos os próprios); consulta os seus | só consulta os seus     |
| Usuários (acessos)             | cria, altera, desativa, exclui | não                               | não                                 |

  O gestor é o gestor do departamento do funcionário ligado ao acesso dele. Todo acesso de gestor
  ou funcionário fica ligado a um funcionário (um acesso por funcionário); o RH pode não ter cadastro.

### Regras de validação

As mesmas regras e mensagens existem no navegador (`frontend/public/js/validador.js`) e na API
(`backend/src/Domain/FuncionarioValidator.php` e `CadastroValidator.php`), que é a fonte da verdade.

| Campo             | Regra                                                                           |
| ----------------- | ------------------------------------------------------------------------------- |
| `nome`            | 3 a 120 caracteres; letras, espaço, apóstrofo, ponto e hífen                    |
| `cpf`             | 11 dígitos com verificadores válidos, **único**; aceita máscara                 |
| `rg`              | 4 a 20 caracteres (letras, números, `.`, `/`, `-`), com pelo menos um número   |
| `data_nascimento` | data real (AAAA-MM-DD), a partir de 1900, não futura                            |
| `email`           | formato válido, até 254 caracteres, **único** (sem diferenciar maiúsculas)      |
| `telefone`        | DDD + número (10 ou 11 dígitos); celular começa com 9; aceita `(31) 98765-4321` |
| `departamento_id` | obrigatório; precisa existir                                                    |
| `cargo_id`        | obrigatório; precisa existir                                                    |
| `salario`         | maior que zero, até R$ 1.000.000,00, duas casas decimais, **dentro da faixa do cargo** |
| `data_admissao`   | data real, não futura; o funcionário precisa ter **14 anos** na admissão        |
| `situacao`        | `ativo` (padrão) ou `afastado`; `desligado` só pelo desligamento                |
| `data_desligamento` | não futura e não anterior à admissão                                          |

Férias e afastamentos (`AusenciaValidator.php` e `AusenciaService.php`):

| Regra | Mensagem/efeito |
| ----- | --------------- |
| `tipo`: `ferias`, `licenca_medica`, `licenca_maternidade`, `licenca_paternidade` ou `outro` | 422 |
| `data_inicio` e `data_fim`: datas reais; o fim não antes do início (as duas pontas contam) | 422 |
| Férias: **no máximo 30 dias** por período; afastamentos: até 365 dias por registro | 422 |
| Início no máximo um ano à frente de hoje (barra datas digitadas erradas) | 422 |
| **Não começa antes da admissão** | 422 em `data_inicio` |
| **Não se sobrepõe** a outra ausência do mesmo funcionário | 422 em `data_inicio`, citando a outra |
| **Funcionário desligado não recebe** novas ausências, e as dele não podem ser alteradas | 409 `funcionario_desligado` |
| A admissão não pode passar a ser posterior à primeira ausência | 422 em `data_admissao` |
| O desligamento não pode ser antes do fim de uma ausência registrada | 422 em `data_desligamento` |

Departamento: `nome` de 2 a 80 caracteres (letras, números, espaço e `& / . , ( ) ' -`), único;
`descricao` opcional, até 255. Cargo: `nome` com a mesma regra; `salario_minimo` e `salario_maximo`
com as regras do salário, e o máximo não pode ser menor que o mínimo.

No formulário, o salário pode ser digitado como no Brasil (`4.500,50`); o navegador envia `4500.50`.
No banco ele fica em **centavos inteiros**, sem erro de arredondamento.

---

## 3. API

Pelo proxy: `http://localhost:8080/api`. Direto: `http://localhost:8081`.

| Método   | Rota                                  | Descrição                          | Sucesso |
| -------- | ------------------------------------- | ---------------------------------- | ------- |
| `GET`    | `/health`                             | Verificação de saúde               | `200`   |
| `GET`    | `/funcionarios`                       | Lista (busca, filtro e paginação)  | `200`   |
| `GET`    | `/funcionarios/{id}`                  | Busca um funcionário               | `200`   |
| `POST`   | `/funcionarios`                       | Cadastra                           | `201`   |
| `PUT`    | `/funcionarios/{id}`                  | Atualiza                           | `200`   |
| `POST`   | `/funcionarios/{id}/desligamento`     | Desliga, com a data                | `200`   |
| `DELETE` | `/funcionarios/{id}`                  | Exclui cadastro feito por engano   | `204`   |
| `GET`    | `/departamentos`                      | Lista, com `funcionarios_ativos`   | `200`   |
| `GET`    | `/departamentos/{id}`                 | Busca um departamento              | `200`   |
| `POST`   | `/departamentos`                      | Cadastra (`nome`, `descricao`)     | `201`   |
| `PUT`    | `/departamentos/{id}`                 | Atualiza                           | `200`   |
| `DELETE` | `/departamentos/{id}`                 | Exclui, se não houver vínculo      | `204`   |
| `GET`    | `/cargos`                             | Lista, com `funcionarios_ativos`   | `200`   |
| `GET`    | `/cargos/{id}`                        | Busca um cargo                     | `200`   |
| `POST`   | `/cargos`                             | Cadastra (`nome`, `salario_minimo`, `salario_maximo`) | `201` |
| `PUT`    | `/cargos/{id}`                        | Atualiza                           | `200`   |
| `DELETE` | `/cargos/{id}`                        | Exclui, se não houver vínculo      | `204`   |
| `GET`    | `/funcionarios/{id}/ausencias`        | Férias e afastamentos do funcionário | `200` |
| `POST`   | `/funcionarios/{id}/ausencias`        | Registra (`tipo`, `data_inicio`, `data_fim`, `observacao`) | `201` |
| `GET`    | `/ausencias`                          | Todas, com filtros e paginação     | `200`   |
| `GET`    | `/ausencias/{id}`                     | Busca uma ausência                 | `200`   |
| `PUT`    | `/ausencias/{id}`                     | Atualiza (o funcionário não muda)  | `200`   |
| `DELETE` | `/ausencias/{id}`                     | Exclui                             | `204`   |
| `GET`    | `/painel`                             | Resumo da tela inicial, no recorte do perfil | `200` |
| `POST`   | `/auth/login`                         | Entra (`email`, `senha`); devolve o usuário e grava o cookie | `200` |
| `POST`   | `/auth/logout`                        | Sai (apaga a sessão e o cookie)    | `204`   |
| `GET`    | `/auth/me`                            | Usuário da sessão                  | `200`   |
| `PUT`    | `/auth/senha`                         | Troca a própria senha (`senha_atual`, `nova_senha`) | `204` |
| `GET`    | `/usuarios`                           | Lista os acessos (só RH)           | `200`   |
| `GET`    | `/usuarios/{id}`                      | Busca um acesso (só RH)            | `200`   |
| `POST`   | `/usuarios`                           | Cria (`email`, `perfil`, `funcionario_id`, `senha`, `ativo`) | `201` |
| `PUT`    | `/usuarios/{id}`                      | Altera (senha vazia mantém a atual) | `200`  |
| `DELETE` | `/usuarios/{id}`                      | Exclui (não o próprio acesso)      | `204`   |

Fora `/health` e `/auth/login`, toda rota exige sessão: sem ela a resposta é `401 nao_autenticado`;
com um perfil sem permissão, `403 acesso_negado`. Na listagem de funcionários, cada item traz `visao`
(`completa`, `profissional` ou `diretorio`), que diz quais campos vieram (ver a tabela de perfis).

**Sessão**: o login devolve o cookie `sessao` com `HttpOnly` (o JavaScript não lê o token),
`SameSite=Strict` (outro site não consegue usá-lo) e `Secure` quando o acesso é por HTTPS. Vale 8 horas.
O banco guarda só o hash SHA-256 do token, e a senha com `password_hash` (bcrypt). Depois de 5 tentativas
erradas para o mesmo e-mail em 15 minutos, o login responde `429` até o intervalo passar. Trocar a senha
encerra as outras sessões do mesmo acesso.

Parâmetros da listagem de funcionários: `busca`, `situacao` (`ativo`, `afastado`, `desligado`),
`departamento_id`, `cargo_id`, `pagina` (a partir de 1) e `por_pagina` (1 a 100, padrão 10).
No cadastro, o funcionário recebe `departamento_id` e `cargo_id`; na resposta, `departamento` e `cargo`
vêm como `{ "id", "nome" }`, e `ausencia_atual` traz a férias ou afastamento em andamento hoje (ou `null`).

Parâmetros de `/ausencias`: `funcionario_id`, `tipo`, `situacao` (`atuais` = em andamento ou agendadas,
`em_andamento`, `agendada`, `concluida`), `pagina` e `por_pagina` (padrão 20). Cada item traz
`funcionario` (`id`, `nome`, `desligado`), `tipo`, `tipo_rotulo`, `data_inicio`, `data_fim`, `dias`,
`situacao` (calculada em relação a hoje) e `observacao`.

`GET /painel` devolve `escopo` (`empresa` para o RH, `equipe` para o gestor, `pessoal` para o
funcionário), `contagens` (ativos, afastados, ausentes hoje, agendadas e, só para o RH, desligados),
`por_departamento` (só RH), `ausentes_hoje` e `proximas_ausencias` (até 5 cada). Sem salário.

```json
{
  "data": [
    {
      "id": 1,
      "nome": "José da Silva",
      "cpf": "52998224725",
      "rg": "MG-12.345.678",
      "data_nascimento": "1990-05-10",
      "email": "jose@empresa.com.br",
      "telefone": "31987654321",
      "departamento": { "id": 1, "nome": "Tecnologia" },
      "cargo": { "id": 1, "nome": "Analista" },
      "salario": 4500.5,
      "data_admissao": "2020-01-15",
      "situacao": "ativo",
      "data_desligamento": null,
      "ausencia_atual": { "id": 3, "tipo": "ferias", "tipo_rotulo": "Férias", "data_inicio": "2026-12-11", "data_fim": "2026-12-20" }
    }
  ],
  "meta": { "total": 1, "pagina": 1, "por_pagina": 10, "total_paginas": 1 }
}
```

### Erros

```json
{
  "error": {
    "code": "validation_error",
    "message": "Existem campos inválidos na requisição.",
    "fields": { "email": "Já existe um funcionário cadastrado com este e-mail." }
  }
}
```

| Status | Código                                   | Quando acontece                                         |
| ------ | ---------------------------------------- | ------------------------------------------------------- |
| `400`  | `invalid_json`                           | JSON malformado ou corpo que não é objeto               |
| `404`  | `not_found`, `route_not_found`           | funcionário ou rota inexistente                         |
| `405`  | `method_not_allowed`                     | verbo não aceito na rota (responde `Allow`)             |
| `409`  | `funcionario_desligado`                  | alterar, excluir ou desligar de novo um desligado       |
| `409`  | `cpf_conflict`, `email_conflict`         | `UNIQUE` do banco recusou (corrida entre dois pedidos)  |
| `409`  | `departamento_em_uso`, `cargo_em_uso`    | excluir departamento ou cargo com funcionário vinculado |
| `409`  | `faixa_salarial_em_uso`                  | nova faixa deixaria funcionário ativo/afastado de fora  |
| `409`  | `ausencia_sobreposta`                    | o gatilho do banco recusou períodos sobrepostos (corrida) |
| `415`  | `unsupported_media_type`                 | corpo sem `Content-Type: application/json`              |
| `422`  | `validation_error`                       | campos ou parâmetros de listagem inválidos              |
| `500`  | `internal_error`                         | erro inesperado (detalhes só no log do container)       |

### Exemplos com curl

Os pedidos precisam da sessão: entre primeiro e guarde o cookie num arquivo (`-c`), depois envie-o
em cada chamada (`-b`).

```bash
curl -c sessao.txt -X POST http://localhost:8080/api/auth/login \
  -H 'Content-Type: application/json' -d '{"email":"admin@empresa.com.br","senha":"Admin1234"}'

alias api='curl -b sessao.txt'

api -X POST http://localhost:8080/api/departamentos \
  -H 'Content-Type: application/json' -d '{"nome":"Tecnologia","descricao":"Sistemas e suporte"}'

api -X POST http://localhost:8080/api/cargos \
  -H 'Content-Type: application/json' -d '{"nome":"Analista","salario_minimo":"3000","salario_maximo":"6000"}'

api 'http://localhost:8080/api/funcionarios?busca=jose&situacao=ativo&departamento_id=1'

api -X POST http://localhost:8080/api/funcionarios \
  -H 'Content-Type: application/json' \
  -d '{"nome":"José da Silva","cpf":"529.982.247-25","rg":"MG-12.345.678","data_nascimento":"1990-05-10",
       "email":"jose@empresa.com.br","telefone":"(31) 98765-4321","departamento_id":1,"cargo_id":1,
       "salario":"4500.50","data_admissao":"2020-01-15"}'

api -X POST http://localhost:8080/api/funcionarios/1/ausencias \
  -H 'Content-Type: application/json' -d '{"tipo":"ferias","data_inicio":"2027-01-04","data_fim":"2027-01-18"}'

api 'http://localhost:8080/api/ausencias?situacao=atuais'

api -X POST http://localhost:8080/api/funcionarios/1/desligamento \
  -H 'Content-Type: application/json' -d '{"data_desligamento":"2024-03-31"}'
```

---

## 4. Banco de dados

**MariaDB 11.4** (compatível com MySQL), num container próprio (`db`) com os dados no volume
`db-data`. A API acessa o banco só com **PDO e prepared statements reais** (`pdo_mysql`, sem emulação).
As tabelas usam InnoDB e `utf8mb4_unicode_ci`. A conexão vem das variáveis `DB_HOST`, `DB_PORT`,
`DB_NAME`, `DB_USER` e `DB_PASSWORD` (já definidas no `docker-compose.yml`) e liga o modo estrito do SQL.

O esquema é criado por **migrações** numeradas em `backend/database/migrations/`. Na subida do
container, `bin/init-db.php` espera o MariaDB aceitar conexões (até 30 s), aplica as migrações que
faltam e registra cada uma na tabela `migracoes`, então subir de novo não repete nada.

| Migração                      | Tabelas                                   |
| ----------------------------- | ----------------------------------------- |
| `001_departamentos_cargos.sql` | `departamentos`, `cargos`                |
| `002_funcionarios.sql`        | `funcionarios`                            |
| `003_ausencias.sql`           | `ausencias` + 2 gatilhos                  |
| `004_usuarios.sql`            | `usuarios`, `sessoes`, `falhas_de_login`  |

Além da validação na API, o banco garante: CPF e e-mail únicos, salário maior que zero, situação válida,
desligado sempre com data de desligamento (e só desligado), e desligamento não anterior à admissão.

`departamentos` e `cargos` têm nome único (sem diferenciar maiúsculas nem acentos, pelo collation) e
faixa com máximo ≥ mínimo > 0. O funcionário tem `departamento_id` e `cargo_id` obrigatórios, com chave
estrangeira `ON DELETE RESTRICT`.

`ausencias` é ligada ao funcionário com `ON DELETE CASCADE` (só um cadastro feito por engano pode ser
excluído, e leva as ausências junto; desligado não pode ser excluído). O banco repete as regras
essenciais: fim não anterior ao início, férias de no máximo 30 dias (`CHECK`) e **dois gatilhos**
(`BEFORE INSERT` e `BEFORE UPDATE`) que recusam períodos sobrepostos do mesmo funcionário com
`SIGNAL SQLSTATE '23000'`, inclusive em dois pedidos simultâneos.

`usuarios` (e-mail único, perfil, funcionário ligado, ativo), `sessoes` (só o hash do token, com
validade) e `falhas_de_login` (para o bloqueio depois de 5 tentativas).

Para abrir o banco no terminal:

```bash
docker compose exec db mariadb -ugestao -pgestao123 gestao_funcionarios
```

**Dados de demonstração** (`src/Database/DadosDeDemonstracao.php`): carregados por `bin/init-db.php`
quando `DADOS_DEMO=1` e o banco não tem departamentos nem funcionários, numa única transação. Passam
pelos mesmos serviços da API, então obedecem a todas as regras (CPF válido, faixa do cargo, férias sem
sobreposição...). Nomes, e-mails e telefones são inventados; os CPFs são gerados por uma sequência com
dígitos verificadores calculados, só para passar na validação.

---

## 5. Estrutura

```
.
├── docker-compose.yml          # aplicação + perfil "testes"
├── backend/
│   ├── bin/init-db.php         # migrações, administrador inicial e dados de demonstração na subida
│   ├── database/migrations/    # 001_departamentos_cargos, 002_funcionarios, 003_ausencias, 004_usuarios (MariaDB)
│   ├── docker/                 # vhost do Apache, php.ini, entrypoint, base extra dos testes
│   ├── public/index.php        # único ponto de entrada da API
│   ├── src/
│   │   ├── Bootstrap.php       # monta as dependências (composition root)
│   │   ├── Routes.php          # tabela de rotas
│   │   ├── Controller/         # HTTP <-> serviço
│   │   ├── Service/            # regras de negócio (únicos, desligamento, faixa, vínculos, ausências, login, usuários)
│   │   ├── Domain/             # Funcionario, Departamento, Cargo, Ausencia, Usuario, Perfil, Acesso, Senha, Dinheiro, Cpf, Data
│   │   ├── Repository/         # interface, implementação PDO, filtro e página
│   │   ├── Database/           # conexão PDO, Migrator e dados de demonstração
│   │   ├── Http/               # Request, Response, Router, Cors, ErrorHandler, Presenter
│   │   └── Exception/          # erros de domínio, sem HTTP
│   └── tests/                  # suítes sem PHPUnit
├── frontend/
│   ├── docker/app.conf         # proxy /api -> backend
│   ├── public/
│   │   ├── index.html
│   │   ├── css/style.css
│   │   └── js/
│   │       ├── api.js          # cliente HTTP (fetch injetável)
│   │       ├── validador.js    # mesmas regras da API
│   │       ├── formatos.js     # telefone, datas, dinheiro
│   │       ├── cpf.js
│   │       ├── perfil.js       # o que cada perfil vê na tela (a API é quem decide)
│   │       ├── ui/             # menu, painel, formulário, tabela, filtros, desligamento, cadastros, ausências, sessão
│   │       └── app.js          # orquestração
│   └── tests/                  # suíte do navegador, rodada no Node
└── scripts/smoke-test.sh       # teste de fumaça com curl
```

---

## 6. Testes

```bash
docker compose --profile testes build                      # uma vez (e depois de atualizar o código)
docker compose --profile testes run --rm unidade           # backend: unidade, contrato, migrações e banco
docker compose --profile testes run --rm testes            # backend: API HTTP num container só de teste
docker compose --profile testes run --rm frontend-testes   # frontend: validação, formatos, cliente HTTP
./scripts/smoke-test.sh                                    # com a aplicação no ar
```

Ou direto na máquina, com `php` (com `pdo_mysql`), `node` e um MariaDB numa base de teste (a suíte
de unidade apaga e recria as tabelas, por isso recusa uma base sem "test" no nome):

```bash
DB_HOST=127.0.0.1 DB_USER=gestao DB_PASSWORD=gestao123 DB_NAME=gestao_testes php backend/tests/unidade.php
APP_URL=http://localhost:8081 php backend/tests/rodar.php
cd frontend && node tests/rodar.js
```

| Suíte            | Casos | O que cobre |
| ---------------- | ----: | ----------- |
| Unidade (PHP)    | 377   | CPF, validação de cada campo, serviço, filtros, migrações e regras do banco (tabelas, InnoDB, `CHECK`, chaves estrangeiras, gatilhos), departamentos e cargos (nome único, faixa, exclusão bloqueada), férias e afastamentos (limites, admissão, sobreposição, gatilhos do banco, desligado), login e perfis (senha, sessão, bloqueio por tentativas, visões por perfil, usuários), dados de demonstração, erros e o contrato do repositório rodado no MariaDB e num dublê em memória |
| HTTP (PHP)       | 147   | CRUD, duplicados, busca/filtros/paginação, desligamento e 409, departamentos e cargos (faixa, em uso), férias e afastamentos (regras, filtros, desligamento), login, cookie, 401/403/429, o que cada perfil recebe e o painel de cada perfil, protocolo (404, 405, 415, CORS, HEAD, OPTIONS, Location atrás do proxy) |
| Frontend (Node)  | 267   | as mesmas regras de validação do backend (inclusive a faixa do cargo, as das ausências e a de senha), máscaras, formatos, cliente HTTP (cookie e aviso de sessão perdida), menu, telas, indicadores do painel e o que cada perfil vê |

Os testes usam um MariaDB só deles (`db-testes`, com os dados em memória, `tmpfs`): a suíte de unidade
usa a base `gestao_testes` e a HTTP roda contra o serviço `backend-testes`, na base
`gestao_testes_http`, porque ela desliga funcionários, e desligado não pode ser apagado. O banco de
demonstração nunca recebe dados de teste. Para limpar depois: `docker compose --profile testes down -v`.

---

## 7. Decisões de projeto

- **Camadas explícitas** (Controller → Service → Repository) e um único tradutor de exceções em JSON
  (`Http/ErrorHandler`).
- **Desligar não é excluir**: o histórico do funcionário é preservado, como exige um sistema de RH.
  Pelo mesmo motivo, um departamento ou cargo usado por um desligado não pode ser excluído.
- **Ausência é um período fechado** (as duas pontas contam como dias) e a situação dela (agendada, em
  andamento, concluída) é calculada na hora, em relação a hoje, em vez de guardada e ficar velha.
- **A situação do funcionário continua manual** (ativo ou afastado): registrar uma licença não muda o
  cadastro sozinho. A lista mostra, ao lado da situação, quem está ausente hoje.
- **A faixa salarial é do cargo** e é conferida nos dois sentidos: ao salvar o funcionário e ao mudar
  a faixa. Desligados não prendem a faixa, porque o salário deles é histórico.
- **Dinheiro em centavos inteiros** no banco; o salário digitado como texto vira centavos sem passar
  por ponto flutuante.
- **Busca sem acento**: uma coluna `nome_busca` guarda o nome em minúsculas e sem acentos, então a
  busca não depende do collation do banco (o `%` e o `_` digitados são escapados no `LIKE`).
- **MariaDB em vez de SQLite** (mudança pedida depois da Fase 8): banco em servidor próprio, com
  usuário e senha, chaves estrangeiras e `CHECK` sempre ativos e gatilhos com `SIGNAL`. As camadas não
  mudaram: só os repositórios PDO, a conexão e as migrações foram adaptados.
- **"Hoje" injetável** no validador (PHP e JS), para que as regras de data sejam testáveis.
- **`textContent` em vez de `innerHTML`** ao montar a tabela: evita XSS.
- **Permissão decidida na API, não na tela**: o salário e os documentos nem saem do servidor para
  quem não pode vê-los (`visao` no JSON). Esconder uma coluna no navegador não protegeria nada.
- **Sessão em cookie `HttpOnly`** em vez de token no `localStorage`: um script injetado na página não
  consegue ler a sessão. O front e a API ficam na mesma origem (proxy `/api`), então o cookie
  `SameSite=Strict` basta e não é preciso CORS com credenciais.
- **Busca com espera de 300 ms** e descarte de respostas antigas: digitar rápido não gera uma
  requisição por tecla nem desenha uma lista desatualizada.

---

## 8. Limitações atuais

- Não há "esqueci minha senha" por e-mail: o RH define uma nova senha na tela de Usuários.
- A senha inicial do RH (`Admin1234`) é conhecida: troque-a no primeiro acesso.
- As senhas de demonstração estão neste README: servem para avaliar o sistema, não para produção.
  Com `DADOS_DEMO=0`, cadastre um departamento e um cargo antes do primeiro funcionário.
- Use apenas dados fictícios (LGPD).
- A senha do banco (`gestao123`) é de desenvolvimento: fora da avaliação, defina `DB_SENHA` e
  `DB_SENHA_ROOT` (por exemplo num `.env`) antes de subir.
- O "hoje" do sistema segue o fuso de São Paulo (`date.timezone` em `backend/docker/php.ini`).

---

## Verificação final (Fase 8)

Feita sobre o código deste repositório:

| Item                                                     | Resultado |
| -------------------------------------------------------- | --------- |
| `docker compose up --build` num ambiente limpo           | sobe o MariaDB, cria as tabelas, carrega a demonstração e fica `healthy` |
| Reiniciar com `docker compose down` + `up`               | o banco continua, sem duplicar a demonstração |
| Suítes no Docker (`unidade`, `testes`, `frontend-testes`) | todas passam |
| Teste de fumaça (`scripts/smoke-test.sh`)                | passa |
| Navegador (Chrome): os três perfis, computador, tablet e celular | sem erro no console, sem rolagem lateral |
| XSS                                                      | só `textContent` no JavaScript (nenhum `innerHTML`); CSP `default-src 'self'` no Apache |
| SQL injection                                            | só prepared statements; trechos fixos montados no código, nunca vindos do pedido |
| Sessão                                                   | cookie `HttpOnly` + `SameSite=Strict`, token só como hash, 429 após 5 erros |
| Erros                                                    | `display_errors=Off`; a API responde JSON sem detalhes internos |
| Salário e documentos                                     | filtrados na API conforme o perfil (testado por HTTP) |

---

## 9. Roteiro

| Fase | Conteúdo                                                                 | Estado     |
| ---- | ------------------------------------------------------------------------ | ---------- |
| 1    | Correção dos 12 defeitos do projeto original, cada um com teste          | concluída  |
| 2    | Pessoa vira Funcionário, migrações, busca, paginação e desligamento      | concluída  |
| 3    | Departamentos e cargos (faixa salarial)                                  | concluída  |
| 4    | Férias e afastamentos                                                    | concluída  |
| 5    | Login e perfis de acesso (proteção do salário)                           | concluída  |
| 6    | Novo visual: menu lateral, painel e telas responsivas                    | concluída  |
| 7    | Docker final, funcionários fictícios carregados automaticamente, README  | concluída  |
| 8    | Verificação final                                                        | concluída  |
| +    | Banco migrado de SQLite para MariaDB, com os mesmos dados de demonstração | concluída  |
