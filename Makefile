.PHONY: up down bash migrate migration-status install build dev watch clean test lint audit help

# Démarrer les conteneurs Docker
up:
	docker compose up -d

# Arrêter les conteneurs Docker
down:
	docker compose down

# Ouvrir un terminal dans le conteneur PHP
bash:
	docker compose exec web bash

# Exécuter les migrations Doctrine
migrate:
	docker compose exec web bin/console doctrine:migrations:migrate

# Afficher le statut des migrations
migration-status:
	docker compose exec web bin/console doctrine:migrations:status

# Installation des dépendances
install:
	cd app && composer install
	cd app && npm install

# Build pour la production
build:
	cd app && npm run build

# Développement
dev:
	cd app && npm run dev

# Watch mode pour le développement
watch:
	cd app && npm run watch

# Nettoyage
clean:
	cd app && rm -rf node_modules vendor var/cache/*

# Tests PHPUnit (base dédiée app_db_test, jamais la base de développement)
test:
	docker compose exec -T db sh -c 'MYSQL_PWD="$$MYSQL_ROOT_PASSWORD" mysql -uroot -e "CREATE DATABASE IF NOT EXISTS \`$${MYSQL_DATABASE}_test\`; GRANT ALL PRIVILEGES ON \`$${MYSQL_DATABASE}_test\`.* TO \"$$MYSQL_USER\"@\"%\";"'
	docker compose exec -T -e APP_ENV=test web vendor/bin/phpunit

# Analyse statique et lint (le style php-cs-fixer est informatif : --dry-run, non bloquant)
lint:
	docker compose exec -T web bin/console lint:yaml config --parse-tags
	docker compose exec -T web bin/console lint:twig templates
	docker compose exec -T web bin/console lint:container
	docker compose exec -T -e APP_ENV=test web bin/console cache:warmup
	docker compose exec -T web vendor/bin/phpstan analyse --memory-limit=1G --no-progress
	-docker compose exec -T web vendor/bin/php-cs-fixer fix --dry-run --diff

# Audit de sécurité des dépendances
audit:
	docker compose exec -T web composer audit --abandoned=report
	-cd app && npm audit --audit-level=high

# Aide
help:
	@echo "Commandes disponibles:"
	@echo "  make up        - Démarre les conteneurs Docker"
	@echo "  make down      - Arrête les conteneurs Docker"
	@echo "  make bash      - Ouvre un terminal dans le conteneur PHP"
	@echo "  make migrate   - Exécute les migrations Doctrine"
	@echo "  make migration-status - Affiche le statut des migrations"
	@echo "  make build     - Build les assets pour la production"
	@echo "  make dev       - Lance le build en mode développement"
	@echo "  make watch     - Lance le build en mode watch"
	@echo "  make clean     - Nettoie les dépendances et le cache"
	@echo "  make test      - Lance PHPUnit sur la base de test dédiée"
	@echo "  make lint      - Lint YAML/Twig/conteneur, PHPStan, php-cs-fixer (dry-run)"
	@echo "  make audit     - Audit de sécurité Composer et npm"
