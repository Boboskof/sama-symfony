#!/bin/bash

# Script bash pour installer le scheduler Symfony comme service systemd
# Usage: sudo ./install-scheduler-linux.sh

set -e

# Configuration par défaut (modifier selon votre installation)
APP_PATH="${APP_PATH:-/var/www/sama_symfony}"
APP_USER="${APP_USER:-www-data}"
SERVICE_NAME="sama-scheduler"
SERVICE_FILE="/etc/systemd/system/${SERVICE_NAME}.service"

# Couleurs pour les messages
RED='\033[0;31m'
GREEN='\033[0;32m'
YELLOW='\033[1;33m'
CYAN='\033[0;36m'
NC='\033[0m' # No Color

echo -e "${CYAN}=== Installation du Scheduler Symfony pour SAMA ===${NC}"
echo ""

# Vérifier que le script est exécuté en tant que root
if [ "$EUID" -ne 0 ]; then 
    echo -e "${RED}❌ Ce script doit être exécuté en tant que root (sudo)${NC}"
    exit 1
fi

# Vérifier que PHP est installé
if ! command -v php &> /dev/null; then
    echo -e "${RED}❌ PHP n'est pas installé ou n'est pas dans le PATH${NC}"
    exit 1
fi

PHP_PATH=$(which php)
echo -e "${GREEN}PHP trouvé : ${PHP_PATH}${NC}"

# Vérifier que l'application existe
if [ ! -d "$APP_PATH" ]; then
    echo -e "${RED}❌ Le chemin de l'application n'existe pas : $APP_PATH${NC}"
    echo -e "${YELLOW}   Utilisez APP_PATH=/chemin/vers/app pour spécifier le chemin${NC}"
    exit 1
fi

# Vérifier que l'utilisateur existe
if ! id "$APP_USER" &>/dev/null; then
    echo -e "${RED}❌ L'utilisateur $APP_USER n'existe pas${NC}"
    echo -e "${YELLOW}   Utilisez APP_USER=nom_utilisateur pour spécifier l'utilisateur${NC}"
    exit 1
fi

echo ""
echo -e "${GREEN}Configuration :${NC}"
echo "  PHP : $PHP_PATH"
echo "  Application : $APP_PATH"
echo "  Utilisateur : $APP_USER"
echo "  Service : $SERVICE_NAME"
echo ""

# Vérifier si le service existe déjà
if systemctl list-unit-files | grep -q "^${SERVICE_NAME}.service"; then
    echo -e "${YELLOW}⚠️  Le service $SERVICE_NAME existe déjà.${NC}"
    read -p "Voulez-vous le supprimer et le recréer ? (O/N) " -n 1 -r
    echo
    if [[ $REPLY =~ ^[Oo]$ ]]; then
        echo "Arrêt et suppression du service existant..."
        systemctl stop "$SERVICE_NAME" 2>/dev/null || true
        systemctl disable "$SERVICE_NAME" 2>/dev/null || true
        rm -f "$SERVICE_FILE"
        systemctl daemon-reload
    else
        echo "Installation annulée."
        exit 0
    fi
fi

# Créer le fichier de service systemd
echo "Création du fichier de service..."
cat > "$SERVICE_FILE" <<EOF
[Unit]
Description=SAMA Symfony Scheduler
After=network.target

[Service]
Type=simple
User=$APP_USER
WorkingDirectory=$APP_PATH
ExecStart=$PHP_PATH bin/console scheduler:run
Restart=always
RestartSec=10
StandardOutput=append:$APP_PATH/var/log/scheduler.log
StandardError=append:$APP_PATH/var/log/scheduler-error.log

# Sécurité
NoNewPrivileges=true
PrivateTmp=true

[Install]
WantedBy=multi-user.target
EOF

# Créer les répertoires de logs si nécessaire
mkdir -p "$APP_PATH/var/log"
chown -R "$APP_USER:$APP_USER" "$APP_PATH/var/log"

# Recharger systemd
echo "Rechargement de systemd..."
systemctl daemon-reload

# Activer le service
echo "Activation du service..."
systemctl enable "$SERVICE_NAME"

echo -e "${GREEN}✅ Service installé avec succès !${NC}"
echo ""

# Proposer de démarrer le service
read -p "Voulez-vous démarrer le service maintenant ? (O/N) " -n 1 -r
echo
if [[ $REPLY =~ ^[Oo]$ ]]; then
    echo "Démarrage du service..."
    systemctl start "$SERVICE_NAME"
    sleep 2
    
    if systemctl is-active --quiet "$SERVICE_NAME"; then
        echo -e "${GREEN}✅ Service démarré avec succès !${NC}"
    else
        echo -e "${YELLOW}⚠️  Le service n'a pas pu démarrer. Vérifiez les logs :${NC}"
        echo "   journalctl -u $SERVICE_NAME -n 50"
        echo "   $APP_PATH/var/log/scheduler-error.log"
    fi
fi

echo ""
echo -e "${CYAN}=== Commandes utiles ===${NC}"
echo "  Démarrer : sudo systemctl start $SERVICE_NAME"
echo "  Arrêter : sudo systemctl stop $SERVICE_NAME"
echo "  Redémarrer : sudo systemctl restart $SERVICE_NAME"
echo "  Statut : sudo systemctl status $SERVICE_NAME"
echo "  Logs (journalctl) : sudo journalctl -u $SERVICE_NAME -f"
echo "  Logs (fichier) : tail -f $APP_PATH/var/log/scheduler.log"
echo ""










