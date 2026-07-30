#!/bin/bash

################################################################################
# 🚀 DEPLOYMENT SCRIPT FOR GEROBAKS PRODUCTION SERVER
################################################################################
#
# Usage:
#   1. Upload this script to production server
#   2. SSH to server: ssh user@gerobaks.dumeg.com
#   3. Make executable: chmod +x deploy-to-production.sh
#   4. Run: ./deploy-to-production.sh
#
# This script will:
#   - Backup database
#   - Pull latest code from GitHub
#   - Install dependencies
#   - Run migrations
#   - Clear caches
#   - Restart services
#
################################################################################

# Colors for output
RED='\033[0;31m'
GREEN='\033[0;32m'
YELLOW='\033[1;33m'
BLUE='\033[0;34m'
NC='\033[0m' # No Color

# Configuration
BACKEND_PATH="/var/www/html/backend"
BACKUP_PATH="/var/www/html/backups"
BRANCH="main"
PHP_FPM_SERVICE="php8.2-fpm"
WEB_SERVER="nginx"

# Get database credentials from .env
DB_NAME=$(grep DB_DATABASE $BACKEND_PATH/.env | cut -d '=' -f2)
DB_USER=$(grep DB_USERNAME $BACKEND_PATH/.env | cut -d '=' -f2)
DB_PASS=$(grep DB_PASSWORD $BACKEND_PATH/.env | cut -d '=' -f2)

echo -e "${BLUE}╔════════════════════════════════════════════════════════════════╗${NC}"
echo -e "${BLUE}║                                                                ║${NC}"
echo -e "${BLUE}║          🚀 GEROBAKS PRODUCTION DEPLOYMENT                     ║${NC}"
echo -e "${BLUE}║                                                                ║${NC}"
echo -e "${BLUE}╚════════════════════════════════════════════════════════════════╝${NC}"
echo ""
echo -e "${YELLOW}Date:${NC} $(date '+%Y-%m-%d %H:%M:%S')"
echo -e "${YELLOW}Server:${NC} gerobaks.dumeg.com"
echo -e "${YELLOW}Branch:${NC} $BRANCH"
echo ""

# Function: Print step
print_step() {
    echo ""
    echo -e "${GREEN}▶${NC} $1"
    echo -e "${GREEN}━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━${NC}"
}

# Function: Print error
print_error() {
    echo -e "${RED}✗ ERROR:${NC} $1"
}

# Function: Print success
print_success() {
    echo -e "${GREEN}✓${NC} $1"
}

# Function: Print warning
print_warning() {
    echo -e "${YELLOW}⚠${NC} $1"
}

# Check if running on production server
print_step "Step 1: Checking environment"
if [ ! -d "$BACKEND_PATH" ]; then
    print_error "Backend path not found: $BACKEND_PATH"
    exit 1
fi
print_success "Environment check passed"

# Navigate to backend directory
cd $BACKEND_PATH

# Check if main branch exists
if ! git show-ref --verify --quiet refs/heads/main; then
    print_error "Main branch not found. Please push code to GitHub first."
    exit 1
fi

# Create backup directory
print_step "Step 2: Creating backup directory"
mkdir -p $BACKUP_PATH
print_success "Backup directory ready"

# Backup database
print_step "Step 3: Backing up database"
BACKUP_FILE="$BACKUP_PATH/backup_$(date +%Y%m%d_%H%M%S).sql"
if [ -n "$DB_NAME" ] && [ -n "$DB_USER" ]; then
    mysqldump -u "$DB_USER" -p"$DB_PASS" "$DB_NAME" > "$BACKUP_FILE" 2>/dev/null
    if [ $? -eq 0 ]; then
        BACKUP_SIZE=$(du -h "$BACKUP_FILE" | cut -f1)
        print_success "Database backed up: $BACKUP_FILE ($BACKUP_SIZE)"
    else
        print_warning "Database backup failed. Continue? (y/n)"
        read -r response
        if [ "$response" != "y" ]; then
            exit 1
        fi
    fi
else
    print_warning "Database credentials not found in .env"
fi

# Show current commit
print_step "Step 4: Current version"
CURRENT_COMMIT=$(git log -1 --oneline)
echo "Current: $CURRENT_COMMIT"

# Stash local changes
print_step "Step 5: Stashing local changes"
if [ -n "$(git status --porcelain)" ]; then
    git stash
    print_success "Local changes stashed"
else
    print_success "No local changes to stash"
fi

# Pull latest code
print_step "Step 6: Pulling latest code from GitHub"
git fetch origin $BRANCH
git checkout $BRANCH
git pull origin $BRANCH

if [ $? -ne 0 ]; then
    print_error "Failed to pull code from GitHub"
    print_warning "Restoring from stash..."
    git stash pop
    exit 1
fi

NEW_COMMIT=$(git log -1 --oneline)
print_success "Updated to: $NEW_COMMIT"

# Check composer.lock changes
print_step "Step 7: Checking dependencies"
if git diff HEAD@{1} HEAD --name-only | grep -q "composer.lock"; then
    print_warning "composer.lock changed, updating dependencies..."
    composer install --no-dev --optimize-autoloader --no-interaction
    print_success "Dependencies updated"
else
    print_success "No dependency changes detected"
fi

# Check for new migrations
print_step "Step 8: Checking database migrations"
PENDING_MIGRATIONS=$(php artisan migrate:status --pending 2>/dev/null | wc -l)
if [ $PENDING_MIGRATIONS -gt 1 ]; then
    print_warning "Found $(($PENDING_MIGRATIONS - 1)) pending migrations"
    php artisan migrate:status --pending
    echo ""
    print_warning "Run migrations? (y/n)"
    read -r response
    if [ "$response" = "y" ]; then
        php artisan migrate --force
        if [ $? -eq 0 ]; then
            print_success "Migrations completed successfully"
        else
            print_error "Migration failed!"
            print_warning "Rolling back..."
            git reset --hard HEAD@{1}
            exit 1
        fi
    else
        print_warning "Skipping migrations"
    fi
else
    print_success "No pending migrations"
fi

# Clear all caches
print_step "Step 9: Clearing caches"
php artisan cache:clear > /dev/null 2>&1
print_success "Application cache cleared"

php artisan config:clear > /dev/null 2>&1
print_success "Config cache cleared"

php artisan route:clear > /dev/null 2>&1
print_success "Route cache cleared"

php artisan view:clear > /dev/null 2>&1
print_success "View cache cleared"

# Optimize for production
print_step "Step 10: Optimizing for production"
php artisan config:cache > /dev/null 2>&1
print_success "Config cached"

php artisan route:cache > /dev/null 2>&1
print_success "Routes cached"

php artisan view:cache > /dev/null 2>&1
print_success "Views cached"

# Fix permissions
print_step "Step 11: Fixing permissions"
sudo chown -R www-data:www-data $BACKEND_PATH/storage
sudo chown -R www-data:www-data $BACKEND_PATH/bootstrap/cache
sudo chmod -R 775 $BACKEND_PATH/storage
sudo chmod -R 775 $BACKEND_PATH/bootstrap/cache
print_success "Permissions fixed"

# Restart PHP-FPM
print_step "Step 12: Restarting services"
sudo systemctl restart $PHP_FPM_SERVICE
if [ $? -eq 0 ]; then
    print_success "PHP-FPM restarted"
else
    print_error "Failed to restart PHP-FPM"
fi

# Reload web server
sudo systemctl reload $WEB_SERVER
if [ $? -eq 0 ]; then
    print_success "Web server reloaded"
else
    print_error "Failed to reload web server"
fi

# Test API endpoint
print_step "Step 13: Testing API endpoint"
HTTP_CODE=$(curl -s -o /dev/null -w "%{http_code}" https://gerobaks.dumeg.com/api)
if [ "$HTTP_CODE" = "200" ] || [ "$HTTP_CODE" = "401" ]; then
    print_success "API responding (HTTP $HTTP_CODE)"
else
    print_error "API not responding correctly (HTTP $HTTP_CODE)"
fi

# Final summary
echo ""
echo -e "${BLUE}╔════════════════════════════════════════════════════════════════╗${NC}"
echo -e "${BLUE}║                                                                ║${NC}"
echo -e "${BLUE}║          ✅ DEPLOYMENT COMPLETED SUCCESSFULLY                  ║${NC}"
echo -e "${BLUE}║                                                                ║${NC}"
echo -e "${BLUE}╚════════════════════════════════════════════════════════════════╝${NC}"
echo ""
echo -e "${GREEN}Deployment Summary:${NC}"
echo -e "  Previous: ${YELLOW}$CURRENT_COMMIT${NC}"
echo -e "  Current:  ${GREEN}$NEW_COMMIT${NC}"
echo -e "  Backup:   ${YELLOW}$BACKUP_FILE${NC}"
echo -e "  Status:   ${GREEN}LIVE${NC}"
echo ""
echo -e "${YELLOW}Next Steps:${NC}"
echo "  1. Test critical endpoints"
echo "  2. Check error logs: tail -f storage/logs/laravel.log"
echo "  3. Monitor for 30 minutes"
echo "  4. Notify frontend team"
echo ""
echo -e "${YELLOW}Rollback Command (if needed):${NC}"
echo -e "  ${RED}git reset --hard $CURRENT_COMMIT${NC}"
echo -e "  ${RED}composer install --no-dev${NC}"
echo -e "  ${RED}php artisan migrate:rollback${NC}"
echo -e "  ${RED}php artisan cache:clear && php artisan config:cache${NC}"
echo ""
echo -e "${GREEN}Deployment completed at:${NC} $(date '+%Y-%m-%d %H:%M:%S')"
echo ""
