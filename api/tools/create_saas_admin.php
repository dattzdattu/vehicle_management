<?php
// Command line only:  php tools/create_saas_admin.php "Infipre Admin" 9999999999 superadmin@vaahan.com "StrongPassword"
if (PHP_SAPI !== 'cli') exit;
require __DIR__ . '/../config/config.php';
require __DIR__ . '/../includes/helpers.php';
require __DIR__ . '/../includes/db.php';

if ($argc !== 5 || strlen($argv[4]) < 8) {
    exit("Usage: php tools/create_saas_admin.php \"Name\" mobile email password(min 8)\n");
}

$name = $argv[1];
$mobile = $argv[2];
$email = strtolower($argv[3]);
$password = $argv[4];

db_execute(
    "INSERT INTO users (organization_id, name, mobile, email, password_hash, role_id)
     SELECT NULL, ?, ?, ?, ?, id FROM roles WHERE code = 'saas_admin'",
    'ssss',
    array($name, $mobile, $email, password_hash($password, PASSWORD_DEFAULT))
);
echo "Infipre SaaS Super Admin created\n";

