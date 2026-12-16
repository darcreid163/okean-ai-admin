"""Lexical review inventory, not a vulnerability detector. No source excerpts."""
import pathlib
import re
import subprocess
from collections import Counter

rules = {
    "dynamic-eval": r"\beval\s*\(",
    "shell-execution": r"\b(?:shell_exec|exec|system|passthru|proc_open|popen)\s*\(",
    "deserialization": r"\b(?:unserialize|maybe_unserialize)\s*\(",
    "sql-review": r"\$wpdb\s*->\s*(?:query|get_results|get_row|get_var|get_col)\s*\(",
    "http-review": r"\b(?:wp_remote_get|wp_remote_post|wp_remote_request|curl_exec)\s*\(",
    "filesystem-review": r"\b(?:file_put_contents|fopen|unlink|rename|copy)\s*\(",
    "request-input": r"\$_(?:GET|POST|REQUEST|FILES)\b",
    "rest-route-review": r"\bregister_rest_route\s*\(",
}
paths = subprocess.check_output(["git", "ls-files", "-z"]).decode().split("\0")
counts = Counter()
scanned = 0
for name in paths:
    p = pathlib.Path(name)
    if p.suffix.lower() != ".php" or any(x in {"tests", "vendor", "fixtures"} for x in p.parts):
        continue
    if not (name == "okean-ai-admin.php" or name == "uninstall.php" or name.startswith(("includes/", "wp-ai-admin-cloud/"))):
        continue
    if p.is_symlink():
        raise SystemExit("Unexpected PHP symlink")
    scanned += 1
    for line_no, line in enumerate(p.read_text(encoding="utf-8").splitlines(), 1):
        for rule, pattern in rules.items():
            if re.search(pattern, line, re.I):
                counts[rule] += 1
                print(f"{rule}: {name}:{line_no}")
print("PHP files reviewed:", scanned)
for rule in rules:
    print(rule, counts[rule])
if not scanned:
    raise SystemExit("No PHP files reviewed")
print("Inventory only: matches require manual triage; zero matches do not establish security.")
