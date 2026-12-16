<?php
// Synthetic scanner fixture only. Never load or execute.
class ScannerFixture {
    const MAX_DEPTH=128;
    function examples($raw) {
        // ruleid: wpai-php-dynamic-eval
        eval($raw);
        // ruleid: wpai-php-shell-execution
        shell_exec($raw);
        // ruleid: wpai-php-unserialize
        unserialize($raw);
        // ruleid: wpai-php-unserialize
        unserialize($raw, array('allowed_classes'=>true,'max_depth'=>self::MAX_DEPTH));
        // ruleid: wpai-php-unserialize
        unserialize($raw, array('allowed_classes'=>false));
        // ruleid: wpai-php-unserialize-bounded-review
        // ok: wpai-php-unserialize
        unserialize($raw, array('allowed_classes'=>false,'max_depth'=>self::MAX_DEPTH));
        // ok: wpai-php-shell-execution
        $this->pdo->exec('SELECT 1');
        // ok: wpai-php-unserialize
        json_decode($raw,true,32);
    }
}
