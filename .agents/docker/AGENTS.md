# Docker: instructions for AI agents

Read this before any Docker task: `/init`, "set up Docker for this project", "run the
project", "the container does not work", or any change under `.agents/docker/`.

## The rule

**Every change to the Docker setup must be cross-platform. Do not make it work only on
your machine or your user's machine. Make it work for everyone who clones this repository.**

The team may use Windows (PowerShell, cmd, Git Bash), macOS (Intel and Apple Silicon) or
Linux (with or without SELinux).

## Setting it up

Run from the project root. [README.md](README.md) has the logins and all other commands.

1. Check that `docker compose version` reports v2 or later.
2. `docker compose -f .agents/docker/compose.yaml up -d --build`
3. Check that `ps` shows `db` healthy and `nginx` and `php` up, and that
   http://localhost:8088/index.php/admin/login answers 200.

No config file has to be created: a fresh clone runs as it is.

- If `.agents/docker/compose.local.yaml` exists, add it with a second `-f` in every command.
  It holds that machine's own overrides: never commit, edit or delete it unasked.
- Ask before `down -v`: it erases the local database and uploads.
- Never run the application outside Docker; its own config points at real systems.

## Keeping it cross-platform

- A one-off task is a Compose service with `profiles: [tools]`, run with
  `docker compose run --rm <name>`. No host scripts (`.sh`, `.ps1`, `.bat`) and no
  `docker run -v "$PWD/..."`.
- Settings come from `.agents/docker/.env`, not from shell variables, whose syntax differs.
  Add each new setting to `.env.example`.
- Compose paths are relative and use forward slashes. No absolute paths, user names or IP
  addresses in tracked files.
- Files read inside containers use LF. Cover a new one in `.agents/.gitattributes`.
- Images need both `linux/amd64` and `linux/arm64`. Pin version tags.
- File names are case-sensitive: match them exactly, even if your disk does not care.
- A container that writes into the project hands the file back to its owner (see `dummy-data`).
- A service with bind mounts keeps `security_opt: ["label=disable"]`.
- Nothing may depend on an ignored or untracked file.
- Ports stay on `127.0.0.1`. The network is reached only through `compose.lan.yaml`.

## Before saying it works

Test a fresh clone, not the working folder, under its own project name so the user's
containers and data are untouched:

1. `git clone -c core.autocrlf=true <repository> <temporary folder>` (imitates a Windows checkout).
2. In that folder, set `APP_PORT` to a free port in `.agents/docker/.env`.
3. `docker compose -p arsita-test -f .agents/docker/compose.yaml up -d --build`, then test.
4. `docker compose -p arsita-test -f .agents/docker/compose.yaml down -v`

Report which operating systems you really tested. Do not claim the others.
