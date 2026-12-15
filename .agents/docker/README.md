# Run locally with Docker

Local development only. The containers listen on `127.0.0.1` and hold fake data.
All logins are listed in `../local-accounts.xlsx` (not in git; the command under **Fake data**
creates it).
A git clone has no secret config files; Docker then loads their `.example` templates.
The setup runs the application code from this repository.

## Requirements

Docker with Compose v2 or later: Docker Desktop (Windows, macOS) or Docker Engine (Linux).
Docker does not run natively on the BSDs; use a Linux VM there.

Every command on this page is the same in PowerShell, cmd, Git Bash, bash and zsh.
AI agents: read [AGENTS.md](AGENTS.md) in this folder first.

## Commands

Run from the project root:

```bash
docker compose -f .agents/docker/compose.yaml up -d --build      # start
docker compose -f .agents/docker/compose.yaml logs -f php        # PHP errors
docker compose -f .agents/docker/compose.yaml restart php        # after adding a config file
docker compose -f .agents/docker/compose.yaml down               # stop, keep data
docker compose -f .agents/docker/compose.yaml down -v            # stop, erase database and uploads
```

Code edits under `application/`, `client_web/` and `assets/` apply on refresh.
To change the port or passwords, copy `.env.example` to `.env` in this folder.
If you keep a `compose.local.yaml` here for your own machine (it is not in git), add
`-f .agents/docker/compose.local.yaml` after `compose.yaml` in every command.

Application code is edited directly. An older change that is still kept apart is copied to `../changes/<same path>`, edited there, and
mounted over the original in `compose.yaml`. After editing the original of such a
file, carry the edit into the copy: the container runs the copy.

## Addresses and logins

| What | Address | Login |
| --- | --- | --- |
| Admin | http://localhost:8088/ | `admin` / `admin123` |
| SIMRS approver | same page | `approver` / `approver123` |
| Employee web app | http://localhost:8088/client_web/ | PIN `123456` (doctor) or `654321` |
| QR screen | http://localhost:8088/index.php/admin/liveqr | admin session |

The first admin login asks you to set up OTP with an authenticator app. The setup
QR image comes from `api.qrserver.com`, as does the live attendance QR, so the
browser needs internet access for those two pages.

## Fake data

A new database loads it automatically (`db/05-dummy-data.sql`). To reload it into
a running one, which replaces only the dummy rows (IDs 101 and up):

```bash
docker compose -f .agents/docker/compose.yaml run --rm load-data
```

Dates are relative to the day of generation. To move them to today, regenerate
the SQL and the Excel file (needs internet), then reload:

```bash
docker compose -f .agents/docker/compose.yaml run --rm dummy-data
docker compose -f .agents/docker/compose.yaml run --rm load-data
```

## iPhone and iPad only

When `force_android_app` is true in `qr_config.php` (default false), the employee web app is blocked on Android and desktop (`client_web/js/platform-gate.js`).
To use it from a computer, open the browser developer tools, turn on device
emulation, pick an **iPhone** preset and reload.

## Test on real phones

Camera and GPS need HTTPS, so there is a second, opt-in listener on your LAN address.
It serves only the employee app and its API; admin pages stay on localhost.

1. Copy `.env.example` to `.env` (if you have not) and set `LAN_IP` to this computer's
   address. Find it with `ipconfig` (Windows), `ipconfig getifaddr en0` (macOS) or
   `ip -4 addr` (Linux).
2. Make the certificate (once per address), then start:

```bash
docker compose -f .agents/docker/compose.yaml -f .agents/docker/compose.lan.yaml run --rm cert
docker compose -f .agents/docker/compose.yaml -f .agents/docker/compose.lan.yaml up -d
```

If Windows or macOS asks about the firewall, allow Docker on private networks.

On the phone, on the same network, open `https://LAN_IP:8443/client_web/` and accept the
certificate warning (Safari: **Show Details > visit this website**). To remove the warning
on iPhone: open `https://LAN_IP:8443/arsita-ca.crt`, install the profile in **Settings**, then
enable it under **General > About > Certificate Trust Settings**.

Show the QR to scan on the computer: <http://localhost:8088/index.php/admin/liveqr>.

Each browser counts as a new device, so one employee works in one browser only. Use
another PIN or reset the device in the admin Device menu.

Turn LAN access off: `docker compose -f .agents/docker/compose.yaml up -d`

## Limits

- The database schema was rebuilt from the code, not dumped from a server. To use
  a real one, replace `db/01-schema.sql` with a `mysqldump --no-data` of the three
  databases and remove `db/02-*.sql` and `db/04-*.sql` if it already has them.
- The SIMRS application is not included, only the tables this app reads.
