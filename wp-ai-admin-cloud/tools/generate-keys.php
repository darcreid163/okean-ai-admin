<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') { http_response_code(404); exit; }
if ($argc!==3 || !str_starts_with($argv[1],'/') || !str_starts_with($argv[2],'/')) {
    fwrite(STDERR,"Usage: php generate-keys.php /absolute/path/to/wordpress /absolute/private/config-snippet.php\n");
    exit(1);
}
$root=realpath($argv[1]);
$parent=realpath(dirname($argv[2]));
if ($root===false || !is_file($root.DIRECTORY_SEPARATOR.'wp-load.php') || $parent===false || !is_dir($parent)) {
    fwrite(STDERR,"Choose an existing WordPress root and private destination directory.\n");
    exit(1);
}
$rootPrefix=rtrim($root,DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR;
if ($parent===$root || str_starts_with($parent.DIRECTORY_SEPARATOR,$rootPrefix)) {
    fwrite(STDERR,"The private destination must be outside the WordPress root.\n");
    exit(1);
}
$path=$parent.DIRECTORY_SEPARATOR.basename($argv[2]);
if (file_exists($path) || is_link($path)) exit(1);
$pair=sodium_crypto_sign_keypair();
$text="<?php\n// Private keys: add definitions to wp-config.php before loading WordPress. Never commit this file.\n";
$text.="define('WP_AI_CLOUD_VAULT_KEY', '".base64_encode(random_bytes(32))."');\n";
$text.="define('WP_AI_CLOUD_SIGNING_KEY', '".base64_encode(sodium_crypto_sign_secretkey($pair))."');\n";
$text.="define('WP_AI_CLOUD_ENABLED', true);\n";
$old=umask(0077);
$handle=@fopen($path,'x');
umask($old);
if (!$handle) exit(1);
$stat=fstat($handle);
$ok=$stat && (($stat['mode'] & 0777)===0600) && fwrite($handle,$text)===strlen($text) && fflush($handle);
$closed=fclose($handle);
$actual=@lstat($path);
$same=$stat && $actual && $stat['dev']===$actual['dev'] && $stat['ino']===$actual['ino'];
if (!$ok || !$closed || !$same) {
 if ($same) @unlink($path);
 fwrite(STDERR,"Could not securely write private configuration. No values printed.\n");
 exit(1);
}
fwrite(STDOUT,"Created private configuration snippet (0600). Values were not printed.\n");
