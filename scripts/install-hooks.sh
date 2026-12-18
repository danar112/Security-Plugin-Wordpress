#!/usr/bin/env bash
set -euo pipefail

ROOT="$(git rev-parse --show-toplevel)"
git -C "$ROOT" config core.hooksPath githooks
echo "Git hooks terpasang: core.hooksPath=githooks"
