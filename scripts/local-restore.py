#!/usr/bin/env python3
"""Restore a verified backup only into the isolated, empty local Docker database."""
import argparse
import hashlib
import json
import os
from pathlib import Path
import re
import shutil
import subprocess

os.umask(0o077)
project = Path(__file__).resolve().parents[1]
parser = argparse.ArgumentParser(description=__doc__)
parser.add_argument("--source", type=Path, required=True)
parser.add_argument("--backup", type=Path, required=True)
args = parser.parse_args()
source, backup = args.source.resolve(), args.backup.resolve()
if not (source / ".env.local-docker").is_file():
    parser.error("Initialize the separate local checkout first")
environment = dict(os.environ, APP_SOURCE=str(source))
compose = [str(project / "scripts/local-compose.sh")]
mysql = compose + ["exec", "-T", "db", "sh", "-c",
                   'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" exec mysql --protocol=socket -u root --batch --skip-column-names kit_local']

def query(sql):
    result = subprocess.run(mysql, input=sql, env=environment, text=True,
                            capture_output=True, check=True)
    return result.stdout.strip()

if query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE();") != "0":
    parser.error("Local database is not empty; nothing has been overwritten")
for folder in ["storage/app/public", "storage/app/private"]:
    if any(p.is_file() and p.name != ".gitignore" for p in (source / folder).rglob("*")):
        parser.error("Local uploads are not empty; use a separate restore checkout")
subprocess.run(["sha256sum", "-c", "--quiet", "LOCAL-SHA256SUMS"], cwd=backup, check=True)
snapshot = json.loads((backup / "SNAPSHOT.json").read_text())
dump = backup / snapshot["sql_dump"]
sql = dump.read_text()
if re.search(r"^(?:CREATE DATABASE|USE |SET @@GLOBAL|CREATE USER)", sql, re.M):
    parser.error("Database-level statements require manual inspection")
tables = dict.fromkeys(re.findall(r"^CREATE TABLE `([A-Za-z0-9_]+)`", sql, re.M), 0)
for line in sql.splitlines():
    match = re.match(r"INSERT INTO `([A-Za-z0-9_]+)`.*? VALUES ", line)
    if not match:
        continue
    quoted = escaped = False
    depth = 0
    for char in line[match.end():]:
        if escaped:
            escaped = False
        elif quoted and char == "\\":
            escaped = True
        elif char == "'":
            quoted = not quoted
        elif not quoted and char == "(":
            if depth == 0:
                tables[match[1]] += 1
            depth += 1
        elif not quoted and char == ")":
            depth -= 1
assert len(tables) == snapshot.get("sql_tables", 33) == 33
log = source / "storage/logs/local-restore-import.log"
with dump.open("rb") as data, log.open("wb") as errors:
    result = subprocess.run(mysql, stdin=data, stdout=errors, stderr=errors, env=environment)
if result.returncode:
    raise SystemExit("Local SQL import failed; inspect private log: " + str(log))
checks = " UNION ALL ".join(f"SELECT '{table}',COUNT(*) FROM `{table}`" for table in tables) + ";"
actual = {row.split("\t")[0]: int(row.split("\t")[1]) for row in query(checks).splitlines()}
assert actual == tables, "Restored row counts differ from the SQL backup"
assert int(query("SELECT COUNT(*) FROM migrations;")) == 52
copied = 0
for backup_dir, target_dir in [("uploads-public", "storage/app/public"), ("uploads-private", "storage/app/private")]:
    for file in (backup / backup_dir).rglob("*"):
        if not file.is_file():
            continue
        assert not file.is_symlink()
        target = source / target_dir / file.relative_to(backup / backup_dir)
        target.parent.mkdir(mode=0o755, parents=True, exist_ok=True)
        shutil.copyfile(file, target)
        target.chmod(0o644 if backup_dir == "uploads-public" else 0o600)
        assert hashlib.sha256(file.read_bytes()).digest() == hashlib.sha256(target.read_bytes()).digest()
        copied += 1
link = source / "public/storage"
if not link.is_symlink():
    assert not link.exists()
    link.symlink_to("../storage/app/public")
report = {"database": "kit_local", "tables": len(tables), "row_counts": actual,
          "applied_migrations": 52, "uploads_copied_and_verified": copied,
          "source_backup": snapshot["server_snapshot"], "production_access": False}
path = source / "storage/logs/local-restore-report.json"
path.write_text(json.dumps(report, indent=2))
print(json.dumps({k: v for k, v in report.items() if k != "row_counts"}, indent=2))
