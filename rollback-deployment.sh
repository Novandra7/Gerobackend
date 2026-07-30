#!/bin/bash

################################################################################
# 🔄 ROLLBACK SCRIPT FOR GEROBAKS PRODUCTION SERVER
################################################################################
#
# Usage:
#   1. SSH to server: ssh user@gerobaks.dumeg.com
#   2. Run: ./rollback-deployment.sh [COMMIT_HASH]
#
# Example:
#   ./rollback-deployment.sh abc1234
#   or just run without args to rollback to previous commit
#
################################################################################

# Colors
RED='\033[0;31m'
GREEN='\033[0;32m'
YELLOW='\033[1;33m'
BLUE='\033[0;34m'
NC='\033[0m'

# Configuration
BACKEND_PATH="/var/www/html/backend"
PHP_FPM_SERVICE="php8.2-fpm"
WEB_SERVER="nginx"

echo -e "${RED}╔════════════════════════════════════════════════════════════════╗${NC}"
echo -e "${RED}║                                                                ║${NC}"
echo -e "${RED}║          ⚠️  ROLLBACK DEPLOYMENT                              ║${NC}"
echo -e "${RED}║                                                                ║${NC}"
echo -e "${RED}╚════════════════════════════════════════════════════════════════╝${NC}"
echo ""

# Navigate to backend
cd $BACKEND_PATH

# Show current commit
CURRENT_COMMIT=$(git log -1 --oneline)
echo -e "${YELLOW}Current version:${NC} $CURRENT_COMMIT"
echo ""

# Show recent commits
echo -e "${YELLOW}Recent commits:${NC}"
git log --oneline -5
echo ""

# Get target commit
if [ -z "$1" ]; then
    echo -e "${YELLOW}Enter commit hash to rollback to (or press Enter for previous):${NC}"
    read -r TARGET_COMMIT
    if [ -z "$TARGET_COMMIT" ]; then
        TARGET_COMMIT="HEAD~1"
    fi
else
    TARGET_COMMIT="$1"
fi

# Confirm rollback
echo ""
echo -e "${RED}⚠️  WARNING: This will rollback to: $TARGET_COMMIT${NC}"
echo -e "${YELLOW}Continue? (yes/no):${NC}"
read -r confirmation

if [ "$confirmation" != "yes" ]; then
    echo -e "${GREEN}Rollback cancelled${NC}"
    exit 0
fi

echo ""
echo -e "${BLUE}Starting rollback...${NC}"
echo ""

# Step 1: Rollback code
echo -e "${YELLOW}[1/7]${NC} Rolling back code..."
git reset --hard $TARGET_COMMIT
if [ $? -eq 0 ]; then
    echo -e "${GREEN}✓${NC} Code rolled back"
else
    echo -e "${RED}✗${NC} Failed to rollback code"
    exit 1
fi

# Step 2: Reinstall dependencies
echo -e "${YELLOW}[2/7]${NC} Reinstalling dependencies..."
composer install --no-dev --optimize-autoloader --no-interaction > /dev/null 2>&1
echo -e "${GREEN}✓${NC} Dependencies reinstalled"

# Step 3: Rollback migration (ask user)
echo -e "${YELLOW}[3/7]${NC} Rollback database migration? (y/n)"
read -r rollback_migration
if [ "$rollback_migration" = "y" ]; then
    echo "How many migration steps to rollback?"
    read -r steps
    php artisan migrate:rollback --step=$steps --force
    echo -e "${GREEN}✓${NC} Migrations rolled back"
else
    echo -e "${YELLOW}⚠${NC} Skipping migration rollback"
fi

# Step 4: Clear caches
echo -e "${YELLOW}[4/7]${NC} Clearing caches..."
php artisan cache:clear > /dev/null 2>&1
php artisan config:clear > /dev/null 2>&1
php artisan route:clear > /dev/null 2>&1
php artisan view:clear > /dev/null 2>&1
echo -e "${GREEN}✓${NC} Caches cleared"

# Step 5: Optimize
echo -e "${YELLOW}[5/7]${NC} Optimizing..."
php artisan config:cache > /dev/null 2>&1
php artisan route:cache > /dev/null 2>&1
php artisan view:cache > /dev/null 2>&1
echo -e "${GREEN}✓${NC} Optimized"

# Step 6: Fix permissions
echo -e "${YELLOW}[6/7]${NC} Fixing permissions..."
sudo chown -R www-data:www-data storage bootstrap/cache
sudo chmod -R 775 storage bootstrap/cache
echo -e "${GREEN}✓${NC} Permissions fixed"

# Step 7: Restart services
echo -e "${YELLOW}[7/7]${NC} Restarting services..."
sudo systemctl restart $PHP_FPM_SERVICE
sudo systemctl reload $WEB_SERVER
echo -e "${GREEN}✓${NC} Services restarted"

# Test API
echo ""
echo -e "${BLUE}Testing API...${NC}"
HTTP_CODE=$(curl -s -o /dev/null -w "%{http_code}" https://gerobaks.dumeg.com/api)
if [ "$HTTP_CODE" = "200" ] || [ "$HTTP_CODE" = "401" ]; then
    echo -e "${GREEN}✓${NC} API responding (HTTP $HTTP_CODE)"
else
    echo -e "${RED}✗${NC} API issue (HTTP $HTTP_CODE)"
fi

# Summary
echo ""
echo -e "${GREEN}╔════════════════════════════════════════════════════════════════╗${NC}"
echo -e "${GREEN}║                                                                ║${NC}"
echo -e "${GREEN}║          ✅ ROLLBACK COMPLETED                                 ║${NC}"
echo -e "${GREEN}║                                                                ║${NC}"
echo -e "${GREEN}╚════════════════════════════════════════════════════════════════╝${NC}"
echo ""
echo -e "${YELLOW}From:${NC} $CURRENT_COMMIT"
echo -e "${YELLOW}To:${NC}   $(git log -1 --oneline)"
echo ""
echo -e "${GREEN}Rollback completed at:${NC} $(date '+%Y-%m-%d %H:%M:%S')"
echo ""
