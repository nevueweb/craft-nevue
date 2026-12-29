#!/bin/sh
# Runs in the container. See run.sh.
set -eu
craft=$1
commerce=$2
php -v | head -1

if [ "$craft" = style ]; then
    cp -a /plugin /code && cd /code && rm -rf vendor composer.lock
    composer install --no-interaction --no-progress --quiet
    composer style && composer analyse
    exit
fi

service mariadb start > /dev/null
mariadb -e "create database craft; create user craft@'%' identified by 'craft'; grant all on craft.* to craft@'%'; delete from mysql.global_priv where user=''; flush privileges"

composer create-project --quiet --no-interaction --no-scripts --no-install 'craftcms/craft:5.0.*' /tmp/site
rm -rf /app/web && cp -a /tmp/site/. /app/ && cd /app
composer config repositories.nevue path /plugin
composer config --no-plugins allow-plugins true
composer require --quiet --no-interaction --no-scripts -W "craftcms/cms:$craft" 'nevue/craft-nevue:@dev' ${commerce:+"craftcms/commerce:$commerce"}
composer require --quiet --no-interaction --no-scripts --dev 'phpunit/phpunit:^11.5'
composer show --direct | cut -c 1-60

cat > .env <<X
CRAFT_APP_ID=nevue-tests
CRAFT_SECURITY_KEY=only-for-the-tests-of-the-plugin
CRAFT_DB_DRIVER=mysql
CRAFT_DB_SERVER=127.0.0.1
CRAFT_DB_DATABASE=craft
CRAFT_DB_USER=craft
CRAFT_DB_PASSWORD=craft
CRAFT_ALLOW_ADMIN_CHANGES=true
CRAFT_ENVIRONMENT=production
CRAFT_DEV_MODE=false
PRIMARY_SITE_URL=http://localhost
X
cp .env .env.start
php craft install/craft --interactive=0 --username=admin --email=admin@example.com --password=only-a-test --site-name=Test --site-url=http://localhost --language=en-US > /dev/null
rm -rf templates && cp -a /plugin/tests/site/templates templates
cp /plugin/tests/site/config/nevue.php config/nevue.php
php craft exec 'require "/plugin/tests/site/prepare.php"'
chown -R www-data:www-data /app

NEVUE_LOG=/tmp/nevue.log php -S 127.0.0.1:8001 /plugin/tests/receiver.php > /dev/null 2>&1 &
apache2ctl start
vendor/bin/phpunit --bootstrap vendor/autoload.php --do-not-cache-result --colors=never --testdox /plugin/tests/SiteTest.php
