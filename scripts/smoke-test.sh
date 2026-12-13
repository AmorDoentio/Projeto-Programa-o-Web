#!/usr/bin/env bash
#
# Teste de fumaça (smoke test) da Gestão de Funcionários, sem depender de jq.
# Cria um departamento, um cargo e um funcionário de teste (com férias) e exclui
# tudo no fim: o banco fica como estava.
# Uso: ./scripts/smoke-test.sh
# Variáveis opcionais: API_URL (padrão http://localhost:8081),
#                      ADMIN_EMAIL e ADMIN_SENHA (primeiro acesso do RH),
#                      FRONTEND_URL (padrão http://localhost:8080)

set -euo pipefail

API_URL="${API_URL:-http://localhost:8081}"
ADMIN_EMAIL="${ADMIN_EMAIL:-admin@empresa.com.br}"
ADMIN_SENHA="${ADMIN_SENHA:-Admin1234}"

# O cookie da sessão fica num arquivo temporário, apagado na saída.
jar=$(mktemp)
trap 'rm -f "$jar"' EXIT
FRONTEND_URL="${FRONTEND_URL:-http://localhost:8080}"

falhas=0

verificar_status() {
  local descricao="$1" esperado="$2" obtido="$3"

  if [ "$obtido" = "$esperado" ]; then
    printf '  [OK]   %s (HTTP %s)\n' "$descricao" "$obtido"
  else
    printf '  [FALHA] %s: esperado HTTP %s, obtido %s\n' "$descricao" "$esperado" "$obtido"
    falhas=$((falhas + 1))
  fi
}

calcular_digito() {
  local numeros="$1" peso=$((${#1} + 1)) soma=0 digito resto

  for ((indice = 0; indice < ${#numeros}; indice++)); do
    digito=${numeros:indice:1}
    soma=$((soma + digito * peso))
    peso=$((peso - 1))
  done

  resto=$((soma % 11))
  if [ "$resto" -lt 2 ]; then echo 0; else echo $((11 - resto)); fi
}

gerar_cpf_valido() {
  local base cpf
  base=$(printf '%09d' $((RANDOM * 32768 + RANDOM)) | cut -c1-9)
  cpf="${base}$(calcular_digito "$base")"
  cpf="${cpf}$(calcular_digito "$cpf")"
  echo "$cpf"
}

status_http() {
  curl -s -b "$jar" -c "$jar" -o /dev/null -w '%{http_code}' "$@"
}

echo "== 1. Health check da API =="
status=$(status_http "$API_URL/health")
verificar_status 'GET /health' '200' "$status"

echo "== 2. Frontend servido pelo Apache =="
status=$(status_http "$FRONTEND_URL/")
verificar_status 'GET / (frontend)' '200' "$status"

echo "== 3. CORS no preflight =="
cabecalho=$(curl -s -b "$jar" -c "$jar" -o /dev/null -D - -X OPTIONS "$API_URL/funcionarios" \
  -H 'Origin: http://localhost:8080' \
  -H 'Access-Control-Request-Method: POST' | tr -d '\r' | grep -i '^access-control-allow-origin:' || true)
verificar_status 'Header Access-Control-Allow-Origin' \
  'access-control-allow-origin: http://localhost:8080' \
  "$(echo "$cabecalho" | tr '[:upper:]' '[:lower:]')"

# O primeiro "id" de "data" (o do próprio recurso), com ou sem "visao" antes.
extrair_id() {
  printf '%s' "$1" | sed -n 's/^{"data":{\("visao":"[a-z]*",\)\{0,1\}"id":\([0-9]*\).*/\2/p'
}

echo "== 3b. Login do RH =="
status=$(status_http "$API_URL/funcionarios")
verificar_status 'GET /funcionarios sem login' '401' "$status"

status=$(status_http -X POST "$API_URL/auth/login" -H 'Content-Type: application/json' \
  -d "{\"email\":\"$ADMIN_EMAIL\",\"senha\":\"$ADMIN_SENHA\"}")
verificar_status 'POST /auth/login' '200' "$status"

echo "== 4. Departamento e cargo de teste =="
marca="Fumaca $RANDOM$RANDOM"
resposta=$(curl -s -b "$jar" -c "$jar" -w '\n%{http_code}' -X POST "$API_URL/departamentos" \
  -H 'Content-Type: application/json' -d "{\"nome\":\"Depto $marca\"}")
verificar_status 'POST /departamentos' '201' "$(echo "$resposta" | tail -n 1)"
departamento_id=$(extrair_id "$(echo "$resposta" | sed '$d')")

resposta=$(curl -s -b "$jar" -c "$jar" -w '\n%{http_code}' -X POST "$API_URL/cargos" \
  -H 'Content-Type: application/json' \
  -d "{\"nome\":\"Cargo $marca\",\"salario_minimo\":\"3000\",\"salario_maximo\":\"6000\"}")
verificar_status 'POST /cargos' '201' "$(echo "$resposta" | tail -n 1)"
cargo_id=$(extrair_id "$(echo "$resposta" | sed '$d')")

if [ -z "$departamento_id" ] || [ -z "$cargo_id" ]; then
  echo '  [FALHA] não consegui criar o departamento e o cargo de teste'
  exit 1
fi

status=$(status_http -X POST "$API_URL/departamentos" -H 'Content-Type: application/json' \
  -d "{\"nome\":\"DEPTO $marca\"}")
verificar_status 'POST /departamentos (nome repetido)' '422' "$status"

echo "== 5. Cadastro de funcionário (POST) =="
cpf=$(gerar_cpf_valido)
email="fumaca.$cpf@empresa.com.br"
payload=$(printf '{"nome":"Maria da Silva","cpf":"%s","rg":"12.345.678-9","data_nascimento":"1990-05-10","email":"%s","telefone":"(31) 98765-4321","departamento_id":%s,"cargo_id":%s,"salario":"4500.50","data_admissao":"2020-01-15"}' "$cpf" "$email" "$departamento_id" "$cargo_id")

resposta=$(curl -s -b "$jar" -c "$jar" -w '\n%{http_code}' -X POST "$API_URL/funcionarios" \
  -H 'Content-Type: application/json' -d "$payload")
status=$(echo "$resposta" | tail -n 1)
corpo=$(echo "$resposta" | sed '$d')
verificar_status 'POST /funcionarios' '201' "$status"

id=$(extrair_id "$corpo")
if [ -n "$id" ]; then
  echo "  [OK]   id retornado: $id"
else
  echo "  [FALHA] resposta sem id: $corpo"
  falhas=$((falhas + 1))
  exit 1
fi

echo "== 6. CPF duplicado e salário fora da faixa devem ser rejeitados =="
status=$(status_http -X POST "$API_URL/funcionarios" -H 'Content-Type: application/json' -d "$payload")
verificar_status 'POST /funcionarios (CPF repetido)' '422' "$status"

fora_da_faixa=$(printf '%s' "$payload" | sed "s/$cpf/$(gerar_cpf_valido)/; s/fumaca\./outro./; s/\"4500.50\"/\"9000\"/")
status=$(status_http -X POST "$API_URL/funcionarios" -H 'Content-Type: application/json' -d "$fora_da_faixa")
verificar_status 'POST /funcionarios (salário fora da faixa do cargo)' '422' "$status"

status=$(status_http -X DELETE "$API_URL/departamentos/$departamento_id")
verificar_status "DELETE /departamentos/$departamento_id (com funcionário)" '409' "$status"

echo "== 6b. Férias (não se sobrepõem, no máximo 30 dias) =="
ferias='{"tipo":"ferias","data_inicio":"2021-01-04","data_fim":"2021-01-18"}'
status=$(status_http -X POST "$API_URL/funcionarios/$id/ausencias" -H 'Content-Type: application/json' -d "$ferias")
verificar_status "POST /funcionarios/$id/ausencias" '201' "$status"

status=$(status_http -X POST "$API_URL/funcionarios/$id/ausencias" -H 'Content-Type: application/json' -d "$ferias")
verificar_status "POST /funcionarios/$id/ausencias (período sobreposto)" '422' "$status"

status=$(status_http -X POST "$API_URL/funcionarios/$id/ausencias" -H 'Content-Type: application/json' \
  -d '{"tipo":"ferias","data_inicio":"2021-03-01","data_fim":"2021-03-31"}')
verificar_status "POST /funcionarios/$id/ausencias (31 dias de férias)" '422' "$status"

status=$(status_http "$API_URL/funcionarios/$id/ausencias")
verificar_status "GET /funcionarios/$id/ausencias" '200' "$status"

echo "== 7. CPF inválido deve ser rejeitado =="
status=$(status_http -X POST "$API_URL/funcionarios" -H 'Content-Type: application/json' \
  -d '{"nome":"Joao Souza","cpf":"111.111.111-11","rg":"MG-1234567","data_nascimento":"1990-05-10","email":"joao@empresa.com.br","telefone":"(31) 98765-4321","departamento_id":'"$departamento_id"',"cargo_id":'"$cargo_id"',"salario":"3000","data_admissao":"2020-01-15"}')
verificar_status 'POST /funcionarios (CPF inválido)' '422' "$status"

echo "== 8. Listagem, busca e filtro (GET) =="
status=$(status_http "$API_URL/funcionarios")
verificar_status 'GET /funcionarios' '200' "$status"

total=$(curl -s -b "$jar" -c "$jar" "$API_URL/funcionarios?busca=$cpf" | sed -n 's/.*"total":\([0-9]*\).*/\1/p')
verificar_status "GET /funcionarios?busca=$cpf (total)" '1' "$total"

status=$(status_http "$API_URL/funcionarios?situacao=invalida")
verificar_status 'GET /funcionarios?situacao=invalida' '422' "$status"

status=$(status_http "$API_URL/funcionarios/$id")
verificar_status "GET /funcionarios/$id" '200' "$status"

echo "== 9. Atualização (PUT) =="
atualizado=$(printf '{"nome":"Maria da Silva Santos","cpf":"%s","rg":"12.345.678-9","data_nascimento":"1990-05-10","email":"%s","telefone":"(31) 98765-4321","departamento_id":%s,"cargo_id":%s,"salario":"4800","data_admissao":"2020-01-15","situacao":"afastado"}' "$cpf" "$email" "$departamento_id" "$cargo_id")
resposta=$(curl -s -b "$jar" -c "$jar" -w '\n%{http_code}' -X PUT "$API_URL/funcionarios/$id" \
  -H 'Content-Type: application/json' -d "$atualizado")
status=$(echo "$resposta" | tail -n 1)
corpo=$(echo "$resposta" | sed '$d')
verificar_status "PUT /funcionarios/$id" '200' "$status"

if printf '%s' "$corpo" | grep -q 'Maria da Silva Santos'; then
  echo '  [OK]   nome atualizado na resposta'
else
  echo "  [FALHA] nome não atualizado: $corpo"
  falhas=$((falhas + 1))
fi

status=$(status_http -X PUT "$API_URL/funcionarios/$id" \
  -H 'Content-Type: application/json' -d "$atualizado")
verificar_status "PUT /funcionarios/$id (mesmos dados)" '200' "$status"

status=$(status_http -X PUT "$API_URL/funcionarios/999999" \
  -H 'Content-Type: application/json' -d "$atualizado")
verificar_status 'PUT /funcionarios/999999 (id inexistente)' '404' "$status"

echo "== 10. Remoção (DELETE) =="
status=$(status_http -X DELETE "$API_URL/funcionarios/$id")
verificar_status "DELETE /funcionarios/$id" '204' "$status"

status=$(status_http -X DELETE "$API_URL/funcionarios/$id")
verificar_status "DELETE /funcionarios/$id (já removido)" '404' "$status"

status=$(status_http "$API_URL/funcionarios/$id")
verificar_status "GET /funcionarios/$id após exclusão" '404' "$status"

status=$(status_http -X DELETE "$API_URL/departamentos/$departamento_id")
verificar_status "DELETE /departamentos/$departamento_id (sem vínculos)" '204' "$status"

status=$(status_http -X DELETE "$API_URL/cargos/$cargo_id")
verificar_status "DELETE /cargos/$cargo_id (sem vínculos)" '204' "$status"

echo "== 11. Método não permitido (405 + Allow) =="
cabecalhos=$(curl -s -b "$jar" -c "$jar" -o /dev/null -D - -X PATCH "$API_URL/funcionarios" \
  -H 'Content-Type: application/json' -d '{}' | tr -d '\r')
status=$(printf '%s\n' "$cabecalhos" | head -n 1 | awk '{print $2}')
verificar_status 'PATCH /funcionarios' '405' "$status"

allow=$(printf '%s\n' "$cabecalhos" | grep -i '^allow:' | sed 's/^[Aa]llow: *//' || true)
if printf '%s' "$allow" | grep -q 'GET' && printf '%s' "$allow" | grep -q 'POST'; then
  echo "  [OK]   cabeçalho Allow: $allow"
else
  echo "  [FALHA] cabeçalho Allow ausente ou incompleto: $allow"
  falhas=$((falhas + 1))
fi

echo "== 12. Rota inexistente =="
status=$(status_http "$API_URL/nao-existe")
verificar_status 'GET /nao-existe' '404' "$status"

if [ "$falhas" -gt 0 ]; then
  echo
  echo "Resultado: $falhas verificação(ões) com falha."
  exit 1
fi

echo
echo "Resultado: todas as verificações passaram."
