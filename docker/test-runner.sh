#!/bin/sh
set -eu

cd /var/www/html

php -r '
$host = getenv("DATABASE_HOST") ?: "database";
$rootPassword = getenv("MYSQL_ROOT_PASSWORD") ?: "root";
$database = getenv("MYSQL_DATABASE") ?: "medialink";
$testDatabase = $database."_test";
$appUser = getenv("MYSQL_USER") ?: "medialink";
$pdo = new PDO("mysql:host=".$host.";charset=utf8mb4", "root", $rootPassword, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$quotedDatabase = "`".str_replace("`", "``", $testDatabase)."`";
$quotedUser = $pdo->quote($appUser);
$pdo->exec("CREATE DATABASE IF NOT EXISTS ".$quotedDatabase." CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
$pdo->exec("GRANT ALL PRIVILEGES ON ".$quotedDatabase.".* TO ".$quotedUser."@\x27%\x27");
'

php bin/console doctrine:migrations:migrate --env=test --no-interaction
exec php vendor/bin/phpunit --configuration phpunit.dist.xml
