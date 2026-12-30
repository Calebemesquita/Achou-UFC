#!/usr/bin/env sh
set -eu

project_dir=$(CDPATH= cd -- "$(dirname -- "$0")/.." && pwd)
cd "$project_dir"

docker compose up --build -d --wait
docker compose --profile demo run --rm seed-demo

cat <<'EOF'

Ambiente de demonstração pronto em http://localhost:8000

Administrador: admin@ufc.br / Admin@123
Aluno:        aluno@alu.ufc.br / Aluno@123

Os dados fictícios são locais e podem ser reaplicados sem duplicar os registros de exemplo.
EOF
