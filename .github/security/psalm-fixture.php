<?php
// Synthetic scanner fixture only; never included in a release package.
declare(strict_types=1);
function unsafeFixture(): void {
    echo (string)($_GET['fixture'] ?? '');
}
function safeFixture(): void {
    echo htmlspecialchars((string)($_GET['fixture'] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
unsafeFixture();
safeFixture();
