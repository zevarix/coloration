#!/usr/bin/env bash
set -euo pipefail

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$ROOT_DIR"

SYNTAX_ONLY=0
if [[ "${1:-}" == "--syntax-only" ]]; then
  SYNTAX_ONLY=1
fi

echo "==> Checking PHP syntax (php -l)"
find src tests -name '*.php' -print0 | xargs -0 -n1 php -l

echo "==> Checking JSON syntax"
for file in composer.json package.json .cspell.json .stylelintrc.json palettes/*.json; do
  python3 -m json.tool "$file" >/dev/null
done

echo "==> Checking JavaScript syntax (node --check)"
node --check js/appearance.js
node --check eslint.config.mjs
node --check playwright.config.mjs
node --check tests/accessibility/smoke.spec.mjs

echo "==> Checking .cspell.json <-> .gitlab-ci.yml _CSPELL_WORDS parity"
python3 - <<'PY'
import json
import re
from pathlib import Path

cspell = sorted(set(json.loads(Path('.cspell.json').read_text())['words']))
gitlab = Path('.gitlab-ci.yml').read_text()
match = re.search(r"_CSPELL_WORDS:\s*'([^']+)'", gitlab)
if not match:
    raise SystemExit('Missing _CSPELL_WORDS in .gitlab-ci.yml')
gitlab_words = sorted(set(match.group(1).split()))
if cspell != gitlab_words:
    raise SystemExit(
        f'CSpell parity mismatch:\n  .cspell.json:   {cspell}\n  .gitlab-ci.yml: {gitlab_words}'
    )
print(f'CSpell parity OK ({len(cspell)} words).')
PY

if [[ "$SYNTAX_ONLY" -eq 1 ]]; then
  echo "Syntax & parity checks passed."
  exit 0
fi

echo "==> Running full Composer quality suite"
composer validate --strict
composer check

echo "==> Running full npm frontend lint suite"
npm run check

echo "All local Coloration parity checks passed."
