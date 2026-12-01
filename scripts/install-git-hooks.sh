#!/usr/bin/env bash
# هوک‌های پروژه (.githooks) را نصب می‌کند؛ هم وقتی git مستقیم از .git/hooks می‌خواند
# و هم وقتی core.hooksPath به پوشهٔ dispatcher دیگری (مثل Cursor) اشاره می‌کند.
set -euo pipefail

ROOT="$(git rev-parse --show-toplevel)"
# مسیر واقعی .git/hooks (نه core.hooksPath)
GIT_HOOKS="$(cd "$(git rev-parse --git-common-dir)" && pwd)/hooks"
HOOKS_PATH="$(git config --get core.hooksPath || true)"

mkdir -p "$GIT_HOOKS"
for hook in "$ROOT"/.githooks/*; do
  name="$(basename "$hook")"
  ln -sf "$hook" "$GIT_HOOKS/$name"
  echo "installed $GIT_HOOKS/$name"
  # dispatcher ای مثل Cursor فقط هوک‌هایی را اجرا می‌کند که در پوشهٔ خودش اسم دارند
  # و بعد هوک اصلی را از .git/hooks صدا می‌زند.
  if [ -n "$HOOKS_PATH" ] && [ -x "$HOOKS_PATH/.dispatcher" ] && [ ! -e "$HOOKS_PATH/$name" ]; then
    ln -s .dispatcher "$HOOKS_PATH/$name"
    echo "linked $HOOKS_PATH/$name -> .dispatcher"
  fi
done
