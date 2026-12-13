#!/usr/bin/env bash
#
# Teste de fumaça (smoke test) da Gestão de Funcionários, sem depender de jq.
# Cria um funcionário de teste e o exclui no fim: o banco fica como estava.
# Uso: ./scripts/smoke-test.sh
# Variáveis opcionais: API_URL (padrão http://localhost:8081),
#                      FRONTEND_URL (padrão http://localhost:8080)

set -euo pipefail

API_URL="${API_URL:-http://localhost:8081}"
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
  curl -s -o /dev/null -w '%{http_code}' "$@"
}

echo "== 1. Health check da API =="
status=$(status_http "$API_URL/health")
verificar_status 'GET /health' '200' "$status"

echo "== 2. Frontend servido pelo Apache =="
status=$(status_http "$FRONTEND_URL/")
verificar_status 'GET / (frontend)' '200' "$status"

echo "== 3. CORS no preflight =="
cabecalho=$(curl -s -o /dev/null -D - -X OPTIONS "$API_URL/funcionarios" \
  -H 'Origin: http://localhost:8080' \
  -H 'Access-Control-Request-Method: POST' | tr -d '\r' | grep -i '^access-control-allow-origin:' || true)
verificar_status 'Header Access-Control-Allow-Origin' \
  'access-control-allow-origin: http://localhost:8080' \
  "$(echo "$cabecalho" | tr '[:upper:]' '[:lower:]')"

echo "== 4. Cadastro (POST) =="
cpf=$(gerar_cpf_valido)
email="fumaca.$cpf@empresa.com.br"
payload=$(printf '{"nome":"Maria da Silva","cpf":"%s","rg":"12.345.678-9","data_nascimento":"1990-05-10","email":"%s","telefone":"(31) 98765-4321","salario":"4500.50","data_admissao":"2020-01-15"}' "$cpf" "$email")

resposta=$(curl -s -w '\n%{http_code}' -X POST "$API_URL/funcionarios" \
  -H 'Content-Type: application/json' -d "$payload")
status=$(echo "$resposta" | tail -n 1)
corpo=$(echo "$resposta" | sed '$d')
verificar_status 'POST /funcionarios' '201' "$status"

id=$(printf '%s' "$corpo" | sed -n 's/.*"id":\([0-9]*\).*/\1/p')
if [ -n "$id" ]; then
  echo "  [OK]   id retornado: $id"
else
  echo "  [FALHA] resposta sem id: $corpo"
  falhas=$((falhas + 1))
  exit 1
fi

echo "== 5. CPF duplicado deve ser rejeitado =="
status=$(status_http -X POST "$API_URL/funcionarios" -H 'Content-Type: application/json' -d "$payload")
verificar_status 'POST /funcionarios (CPF repetido)' '422' "$status"

echo "== 6. CPF inválido deve ser rejeitado =="
status=$(status_http -X POST "$API_URL/funcionarios" -H 'Content-Type: application/json' \
  -d '{"nome":"Joao Souza","cpf":"111.111.111-11","rg":"MG-1234567","data_nascimento":"1990-05-10","email":"joao@empresa.com.br","telefone":"(31) 98765-4321","salario":"3000","data_admissao":"2020-01-15"}')
verificar_status 'POST /funcionarios (CPF inválido)' '422' "$status"

echo "== 7. Listagem, busca e filtro (GET) =="
status=$(status_http "$API_URL/funcionarios")
verificar_status 'GET /funcionarios' '200' "$status"

total=$(curl -s "$API_URL/funcionarios?busca=$cpf" | sed -n 's/.*"total":\([0-9]*\).*/\1/p')
verificar_status "GET /funcionarios?busca=$cpf (total)" '1' "$total"

status=$(status_http "$API_URL/funcionarios?situacao=invalida")
verificar_status 'GET /funcionarios?situacao=invalida' '422' "$status"

status=$(status_http "$API_URL/funcionarios/$id")
verificar_status "GET /funcionarios/$id" '200' "$status"

echo "== 8. Atualização (PUT) =="
atualizado=$(printf '{"nome":"Maria da Silva Santos","cpf":"%s","rg":"12.345.678-9","data_nascimento":"1990-05-10","email":"%s","telefone":"(31) 98765-4321","salario":"4800","data_admissao":"2020-01-15","situacao":"afastado"}' "$cpf" "$email")
resposta=$(curl -s -w '\n%{http_code}' -X PUT "$API_URL/funcionarios/$id" \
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

echo "== 9. Remoção (DELETE) =="
status=$(status_http -X DELETE "$API_URL/funcionarios/$id")
verificar_status "DELETE /funcionarios/$id" '204' "$status"

status=$(status_http -X DELETE "$API_URL/funcionarios/$id")
verificar_status "DELETE /funcionarios/$id (já removido)" '404' "$status"

status=$(status_http "$API_URL/funcionarios/$id")
verificar_status "GET /funcionarios/$id após exclusão" '404' "$status"

echo "== 10. Método não permitido (405 + Allow) =="
cabecalhos=$(curl -s -o /dev/null -D - -X PATCH "$API_URL/funcionarios" \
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

echo "== 11. Rota inexistente =="
status=$(status_http "$API_URL/nao-existe")
verificar_status 'GET /nao-existe' '404' "$status"

if [ "$falhas" -gt 0 ]; then
  echo
  echo "Resultado: $falhas verificação(ões) com falha."
  exit 1
fi

echo
echo "Resultado: todas as verificações passaram."
