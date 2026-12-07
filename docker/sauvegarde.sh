#!/usr/bin/env bash
#
# Sauvegarde de la production : la base MySQL (dump compressé) et les pièces jointes (photos, justificatifs,
# documents, formulaires et attestations de congé). À lancer depuis le dossier du projet, sur le serveur,
# par cron par exemple chaque nuit :
#
#   30 1 * * * cd /chemin/gestionPersonnel && ./docker/sauvegarde.sh >> "$HOME/sauvegarde.log" 2>&1
#
# Variables facultatives :
#   SAUVEGARDE_DOSSIER   Où écrire les sauvegardes (défaut : $HOME/sauvegardes-gestion-personnel).
#   SAUVEGARDE_JOURS     Combien de jours garder les sauvegardes (défaut : 14). Celles du 1er de chaque mois
#                        sont gardées un an.
#   SAUVEGARDE_DISTANT   Copie vers une autre machine avec rsync, par exemple utilisateur@hote:/sauvegardes/gp.
#                        À renseigner : une sauvegarde qui reste sur la machine perdue ne sert à rien. Rien n'est
#                        supprimé là-bas : le nettoyage de la copie distante est à votre charge.
#   FICHIER_COMPOSE      Fichier compose (défaut : docker-compose.prod.yml).
#   FICHIER_ENV          Fichier de variables (défaut : .env.production).
#
# Les fichiers produits contiennent des données du personnel : droits réservés au propriétaire (umask 077),
# à ne jamais envoyer par e-mail ni ajouter au dépôt.
#
# Restauration (pile démarrée) :
#   dc="docker compose -f docker-compose.prod.yml --env-file .env.production"
#   zcat gestion_personnel-AAAA-MM-JJ_HHMM.sql.gz | $dc exec -T mysql sh -c 'mysql -uroot -p"$MYSQL_ROOT_PASSWORD" --default-character-set=utf8mb4 "$MYSQL_DATABASE"'
#   $dc exec -T app tar -xzf - -C /var/www/html/storage < pieces-jointes-AAAA-MM-JJ_HHMM.tar.gz
#   $dc exec app chown -R www-data:www-data /var/www/html/storage

set -euo pipefail
umask 077

cd "$(dirname "$0")/.."

FICHIER_COMPOSE="${FICHIER_COMPOSE:-docker-compose.prod.yml}"
FICHIER_ENV="${FICHIER_ENV:-.env.production}"
DOSSIER="${SAUVEGARDE_DOSSIER:-$HOME/sauvegardes-gestion-personnel}"
JOURS="${SAUVEGARDE_JOURS:-14}"

if [ ! -f "$FICHIER_ENV" ]; then
    echo "Fichier de variables introuvable : $FICHIER_ENV (lancer le script depuis le dossier du projet)" >&2
    exit 2
fi

dc() {
    docker compose -f "$FICHIER_COMPOSE" --env-file "$FICHIER_ENV" "$@"
}

horodatage="$(date +%F_%H%M)"
base="$DOSSIER/gestion_personnel-$horodatage.sql.gz"
pieces="$DOSSIER/pieces-jointes-$horodatage.tar.gz"

mkdir -p "$DOSSIER"

# Un échec ne laisse jamais de fichier à moitié écrit, qu'on prendrait pour une sauvegarde.
terminer() {
    local code=$?
    if [ "$code" -ne 0 ]; then
        rm -f "$base.partiel" "$pieces.partiel"
        echo "[$(date '+%F %T')] SAUVEGARDE ÉCHOUÉE (code $code)" >&2
    fi
}
trap terminer EXIT

echo "[$(date '+%F %T')] Base de données…"
dc exec -T mysql sh -c 'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" mysqldump -uroot --single-transaction --routines --triggers --no-tablespaces --default-character-set=utf8mb4 "$MYSQL_DATABASE"' | gzip > "$base.partiel"
gzip -t "$base.partiel"
if ! zcat "$base.partiel" | tail -n 3 | grep -q "Dump completed"; then
    echo "Le dump de la base est incomplet." >&2
    exit 1
fi
mv "$base.partiel" "$base"

echo "[$(date '+%F %T')] Pièces jointes…"
dc exec -T app tar -czf - -C /var/www/html/storage --exclude=app/private/livewire-tmp app > "$pieces.partiel"
gzip -t "$pieces.partiel"
mv "$pieces.partiel" "$pieces"

# Nettoyage : au-delà de SAUVEGARDE_JOURS, sauf les sauvegardes du 1er du mois (un an).
find "$DOSSIER" -maxdepth 1 -type f \( -name 'gestion_personnel-*.sql.gz' -o -name 'pieces-jointes-*.tar.gz' \) -mtime "+$JOURS" -print0 |
    while IFS= read -r -d '' ancienne; do
        case "$(basename "$ancienne")" in
            *-[0-9][0-9][0-9][0-9]-[0-9][0-9]-01_*)
                if [ -n "$(find "$ancienne" -mtime -366)" ]; then
                    continue
                fi
                ;;
        esac
        rm -f "$ancienne"
    done

if [ -n "${SAUVEGARDE_DISTANT:-}" ]; then
    echo "[$(date '+%F %T')] Copie vers $SAUVEGARDE_DISTANT…"
    if ! command -v rsync > /dev/null; then
        echo "rsync n'est pas installé : la copie distante est impossible." >&2
        exit 1
    fi
    rsync -a "$DOSSIER/" "$SAUVEGARDE_DISTANT/"
fi

echo "[$(date '+%F %T')] Terminé : $(basename "$base") ($(du -h "$base" | cut -f1)), $(basename "$pieces") ($(du -h "$pieces" | cut -f1))"
