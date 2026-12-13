<?php
// CLI helper: php tools/hash_password.php "new-password"
// Then run: UPDATE users SET password_hash='<output>' WHERE username='admin';
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
echo password_hash($argv[1] ?? '', PASSWORD_DEFAULT), PHP_EOL;
