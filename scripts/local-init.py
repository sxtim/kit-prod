#!/usr/bin/env python3
"""Create independent local credentials without reading production settings."""
import argparse
import base64
import os
from pathlib import Path
import secrets

parser = argparse.ArgumentParser(description=__doc__)
parser.add_argument("--source", type=Path, required=True)
parser.add_argument("--port", type=int, default=8590)
args = parser.parse_args()
source = args.source.resolve()
if not (source / "composer.lock").is_file() or not 1024 <= args.port <= 65535:
    parser.error("Use a project checkout and a local port between 1024 and 65535")
if (source / ".env.local-docker").exists():
    parser.error("Local configuration already exists; it has not been overwritten")
if (source / ".env").exists():
    parser.error("Existing .env has not been changed; use a separate clean checkout")
os.umask(0o077)
key = "base64:" + base64.b64encode(secrets.token_bytes(32)).decode()
password = secrets.token_hex(24)
root_password = secrets.token_hex(24)
(source / ".env.local-docker").write_text(
    f"LOCAL_APP_KEY={key}\nLOCAL_DB_PASSWORD={password}\n"
    f"LOCAL_DB_ROOT_PASSWORD={root_password}\nLOCAL_HTTP_PORT={args.port}\n"
    f"LOCAL_UID={os.getuid()}\nLOCAL_GID={os.getgid()}\n"
)
settings = (source / ".env.example").read_text()
settings = settings.replace("APP_KEY=\n", f"APP_KEY={key}\n")
settings = settings.replace("DB_PASSWORD=\n", f"DB_PASSWORD={password}\n")
settings = settings.replace("DB_HOST=127.0.0.1", "DB_HOST=db")
settings = settings.replace("http://127.0.0.1:8000", f"http://127.0.0.1:{args.port}")
(source / ".env").write_text(settings)
for path in ["storage/logs", "storage/framework/cache/data", "storage/framework/cache/composer",
             "storage/framework/sessions", "storage/framework/views", "storage/app/public",
             "storage/app/private", "bootstrap/cache"]:
    (source / path).mkdir(parents=True, exist_ok=True)
print("Created local configuration with independent secrets:", source)
