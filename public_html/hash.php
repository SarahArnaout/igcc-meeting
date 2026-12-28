<?php
declare(strict_types=1);
// Maintenance utility only. Never expose password hashing or a preset password on a web URL.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
if (count($argv) !== 1) {
    fwrite(STDERR,"Provide the password via STDIN, not command-line arguments.\n");
    exit(1);
}
$password = fgets(STDIN);
if ($password === false) {
    fwrite(STDERR,"No password provided.\n");
    exit(1);
}
$password = rtrim($password,"\r\n");
if ($password === '' || strlen($password) > 1024) {
    fwrite(STDERR,"Invalid password length.\n");
    exit(1);
}
echo password_hash($password,PASSWORD_DEFAULT),PHP_EOL;
