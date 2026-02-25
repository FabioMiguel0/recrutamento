#!/usr/bin/env bash
set -euo pipefail

API_BASE_URL="${API_BASE_URL:-http://localhost:8000/api}"
ADMIN_EMAIL="${ADMIN_EMAIL:-admin@darcan.com}"
ADMIN_PASSWORD="${ADMIN_PASSWORD:-123456}"

require_cmd() {
  command -v "$1" >/dev/null 2>&1 || {
    echo "Comando obrigatório não encontrado: $1" >&2
    exit 1
  }
}

require_cmd curl
require_cmd php

json_get() {
  local path="$1"
  php -r '
    $data = json_decode(stream_get_contents(STDIN), true);
    if (!is_array($data)) { exit(2); }
    $path = $argv[1];
    $cur = $data;
    foreach (explode(".", $path) as $part) {
      if ($part === "") { continue; }
      if (!is_array($cur) || !array_key_exists($part, $cur)) { exit(3); }
      $cur = $cur[$part];
    }
    if (is_array($cur)) { echo json_encode($cur); } else { echo (string) $cur; }
  ' "$path"
}

request_json() {
  local method="$1"
  local url="$2"
  local body="${3:-}"
  local auth="${4:-}"

  local tmp
  tmp="$(mktemp)"

  local curl_args=(
    -sS -X "$method" "$url"
    -H "Content-Type: application/json"
    -o "$tmp"
    -w "%{http_code}"
  )
  if [[ -n "$auth" ]]; then
    curl_args+=(-H "Authorization: Bearer $auth")
  fi
  if [[ -n "$body" ]]; then
    curl_args+=(-d "$body")
  fi

  local status
  status="$(curl "${curl_args[@]}")"
  local response
  response="$(cat "$tmp")"
  rm -f "$tmp"

  printf "%s\n%s\n" "$status" "$response"
}

HTTP_STATUS=""
HTTP_BODY=""
call_api() {
  local raw
  raw="$(request_json "$1" "$2" "${3:-}" "${4:-}")"
  HTTP_STATUS="${raw%%$'\n'*}"
  HTTP_BODY="${raw#*$'\n'}"
}

assert_status() {
  local got="$1"
  local expected="$2"
  local response="$3"
  if [[ "$got" != "$expected" ]]; then
    echo "Falha HTTP: esperado=$expected recebido=$got" >&2
    echo "Resposta: $response" >&2
    exit 1
  fi
}

echo "==> 1) Login ADMIN"
call_api "POST" "$API_BASE_URL/login.php" "{\"mode\":\"LOGIN\",\"email\":\"$ADMIN_EMAIL\",\"password\":\"$ADMIN_PASSWORD\"}"
assert_status "$HTTP_STATUS" "200" "$HTTP_BODY"
admin_token="$(printf "%s" "$HTTP_BODY" | json_get "token")"
if [[ -z "$admin_token" ]]; then
  echo "Token ADMIN ausente." >&2
  exit 1
fi

echo "==> 2) Registro CANDIDATO"
rand="$(date +%s)"
candidate_email="candidate_${rand}@darcan.local"
candidate_password="123456"
register_payload="{\"mode\":\"REGISTER\",\"name\":\"Candidate ${rand}\",\"email\":\"$candidate_email\",\"password\":\"$candidate_password\",\"phone\":\"923000000\"}"
call_api "POST" "$API_BASE_URL/login.php" "$register_payload"
assert_status "$HTTP_STATUS" "201" "$HTTP_BODY"
candidate_token="$(printf "%s" "$HTTP_BODY" | json_get "token")"
candidate_id="$(printf "%s" "$HTTP_BODY" | json_get "user.id")"
if [[ -z "$candidate_token" || -z "$candidate_id" ]]; then
  echo "Token/ID de candidato ausente." >&2
  exit 1
fi

echo "==> 3) Criar TESTE (ADMIN)"
test_payload='{"title":"Teste API","timeLimitMinutes":20,"minPassScore":60,"questions":[{"id":"q-api-1","text":"2+2=4?","type":"TRUE_FALSE","correctAnswer":"true","points":10}]}'
call_api "POST" "$API_BASE_URL/tests.php" "$test_payload" "$admin_token"
assert_status "$HTTP_STATUS" "201" "$HTTP_BODY"
test_id="$(printf "%s" "$HTTP_BODY" | json_get "test.id")"

echo "==> 4) Editar TESTE (ADMIN)"
update_test_payload="{\"id\":\"$test_id\",\"title\":\"Teste API Atualizado\",\"timeLimitMinutes\":25,\"minPassScore\":70,\"questions\":[{\"id\":\"q-api-1\",\"text\":\"2+2=4?\",\"type\":\"TRUE_FALSE\",\"correctAnswer\":\"true\",\"points\":10}]}"
call_api "PUT" "$API_BASE_URL/tests.php" "$update_test_payload" "$admin_token"
assert_status "$HTTP_STATUS" "200" "$HTTP_BODY"

echo "==> 5) Criar VAGA (ADMIN)"
job_payload="{\"title\":\"Vaga API $rand\",\"department\":\"TI\",\"description\":\"Fluxo automático\",\"status\":\"OPEN\",\"testId\":\"$test_id\"}"
call_api "POST" "$API_BASE_URL/jobs.php" "$job_payload" "$admin_token"
assert_status "$HTTP_STATUS" "201" "$HTTP_BODY"
job_id="$(printf "%s" "$HTTP_BODY" | json_get "job.id")"

echo "==> 6) Candidatar-se (CANDIDATO)"
# PDF base64 mínimo para validar upload.
pdf_data_url='data:application/pdf;base64,JVBERi0xLjQKJcK1wrYKCjEgMCBvYmoKPDwvVHlwZS9DYXRhbG9nL1BhZ2VzIDIgMCBSPj4KZW5kb2JqCjIgMCBvYmoKPDwvVHlwZS9QYWdlcy9Db3VudCAwPj4KZW5kb2JqCnhyZWYKMCAzCjAwMDAwMDAwMDAgNjU1MzUgZiAKMDAwMDAwMDAxNSAwMDAwMCBuIAowMDAwMDAwMDY0IDAwMDAwIG4gIAp0cmFpbGVyCjw8L1NpemUgMy9Sb290IDEgMCBSPj4Kc3RhcnR4cmVmCjEwMgolJUVPRgo='
application_payload="{\"jobId\":\"$job_id\",\"candidateId\":\"$candidate_id\",\"cvUrl\":\"$pdf_data_url\"}"
call_api "POST" "$API_BASE_URL/applications.php" "$application_payload" "$candidate_token"
assert_status "$HTTP_STATUS" "201" "$HTTP_BODY"
application_id="$(printf "%s" "$HTTP_BODY" | json_get "application.id")"

echo "==> 7) Aprovar documentos (ADMIN)"
approve_payload="{\"id\":\"$application_id\",\"status\":\"DOCUMENTS_APPROVED\"}"
call_api "PATCH" "$API_BASE_URL/applications.php" "$approve_payload" "$admin_token"
assert_status "$HTTP_STATUS" "200" "$HTTP_BODY"
current_status="$(printf "%s" "$HTTP_BODY" | json_get "application.status")"
if [[ "$current_status" != "DOCUMENTS_APPROVED" ]]; then
  echo "Status inesperado após aprovação documental: $current_status" >&2
  exit 1
fi

echo "==> 8) Eliminar candidatura (ADMIN)"
call_api "DELETE" "$API_BASE_URL/applications.php?id=$application_id" "" "$admin_token"
assert_status "$HTTP_STATUS" "200" "$HTTP_BODY"

echo "==> 9) Eliminar TESTE (ADMIN)"
call_api "DELETE" "$API_BASE_URL/tests.php?id=$test_id" "" "$admin_token"
assert_status "$HTTP_STATUS" "200" "$HTTP_BODY"

echo "==> 10) Logout ADMIN e validar token revogado"
call_api "POST" "$API_BASE_URL/logout.php" "{}" "$admin_token"
assert_status "$HTTP_STATUS" "200" "$HTTP_BODY"

call_api "GET" "$API_BASE_URL/logs.php?limit=1" "" "$admin_token"
assert_status "$HTTP_STATUS" "401" "$HTTP_BODY"

echo "==> SUCESSO: fluxos críticos passaram."
