#!/usr/bin/env bash
# Whizzonby local development helper (Docker Compose). Works in Git Bash, WSL2, macOS and Linux.
#   ./infrastructure/scripts/dev.sh <command>
set -euo pipefail
cd "$(dirname "$0")/../.."

dc() { docker compose "$@"; }
art() { dc exec backend php artisan "$@"; }

case "${1:-help}" in
  setup)
    [ -f .env ] || cp .env.example .env
    [ -f apps/backend/.env ] || cp apps/backend/.env.example apps/backend/.env
    dc build
    dc up -d postgres redis mailpit minio minio-init
    dc run --rm backend composer install
    dc run --rm backend php artisan key:generate
    dc up -d
    art migrate --seed
    echo "Done. Create your administrator with: $0 admin"
    ;;
  up)       dc up -d ;;
  down)     dc down ;;
  migrate)  art migrate ;;
  seed)     art db:seed --class=DevelopmentSeeder ;;
  admin)    art whizzonby:create-admin ;;
  test)
    art test
    dc exec web pnpm test
    ;;
  e2e)      dc exec web pnpm test:e2e ;;
  logs)     dc logs -f --tail=200 "${@:2}" ;;
  reset)
    read -r -p "This deletes ALL local development data (database, Redis, MinIO). Continue? [y/N] " ok
    [ "$ok" = "y" ] || exit 1
    dc down -v
    dc up -d
    art migrate:fresh --seed
    ;;
  *)
    echo "Usage: $0 {setup|up|down|migrate|seed|admin|test|e2e|logs [service]|reset}"
    ;;
esac
