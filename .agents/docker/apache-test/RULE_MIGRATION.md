# .htaccess to Server Config Rule Migration Table

All tracked `.htaccess` files (`git ls-files '*.htaccess' '*htaccess'`) have been migrated into [arsita-absen_qr.conf](arsita-absen_qr.conf) and [windows-xampp-arsita.conf.example](windows-xampp-arsita.conf.example) with `AllowOverride None`.

| Legacy Source | Legacy Rule | New Location in Server Config |
| --- | --- | --- |
| `.htaccess` #1 | `RewriteCond %{HTTP:Authorization} ^(.*)` / `E=HTTP_AUTHORIZATION:%1` | `<Directory "<WEB_ROOT>">` rewrite block |
| `.htaccess` #2 & `uploads/foto_profile/.htaccess` | `Options -Indexes` | Root `<Directory>`, `uploads|assets` `<DirectoryMatch>` (`-Indexes -ExecCGI -Includes`) |
| `.htaccess` #3 | `<FilesMatch>` blocking dotfiles, `.env`, `.git`, `composer.*`, `package.json`, `phpunit.xml`, `latest_*.txt`, `*.zip|sql|md|log|bak|xls|xlsx` | Root `<Directory>` `<FilesMatch>` merged with case-insensitive script/config extensions (`php*`, `phtml`, `phar`, `phps`, `cgi`, `pl`, `user.ini`, `htaccess`) |
| `.htaccess` #4 | `RewriteRule` blocking `application`, `system`, `vendor`, `tests`, `database`, `.claude`, `.agents`, `uploads/slipgaji`, `latest_*.txt`, sensitive extensions | Both `<Directory>` `RewriteRule`s, `<DirectoryMatch>` `Require all denied`, and `<LocationMatch>` backstop |
| `.htaccess` #5 | `RewriteRule ^client_web/(.*)$ client_web/$1 [L]` | Root `<Directory>` rewrite block (PHP execution blocked outside the 3 `download-slip*` entry points) |
| `.htaccess` #6 | `<LimitExcept GET POST PUT DELETE> Require all denied </LimitExcept>` | Root `<Directory>` `<LimitExcept>` |
| `.htaccess` #7 | Query string SQLi/XSS filter | Root `<Directory>` `RewriteCond %{QUERY_STRING}` rules |
| `.htaccess` #8 | Security headers (`X-Frame-Options`, `X-Content-Type-Options`, `X-XSS-Protection`, `Referrer-Policy`, `Strict-Transport-Security ... env=HTTPS`, `Content-Security-Policy-Report-Only`) | Root `<Directory>` `<IfModule mod_headers.c>` |
| `.htaccess` #9 | `php_value upload_max_filesize 10M`, `post_max_size 10M`, `max_execution_time 60`, `max_input_time 60` | Allowed `<FilesMatch "^(?i:index\.php)$">` + `<If "%{REQUEST_FILENAME} =~ ...">` allowlist block (document `php.ini` fallback for FastCGI) |
| `.htaccess` #10 | `RewriteCond !-f` / `!-d` -> `index.php/$1 [L]` | Root `<Directory>` with `RewriteBase /absen_qr/` |
| `.agents/.htaccess`, `application/.htaccess`, `database/.htaccess`, `system/.htaccess`, `tests/.htaccess`, `uploads/slipgaji/.htaccess` | `Require all denied` / `Deny from all` | `<DirectoryMatch "^<WEB_ROOT>/(?i:application|system|vendor|tests|database|\.claude|\.agents|uploads/slipgaji)(/|$)"> Require all denied` + `<LocationMatch>` |
| `uploads/foto_profile/.htaccess` | `Options -Indexes` + deny `.php*`, `.phtml`, `.phar`, `.cgi`, `.pl`, etc. | `<DirectoryMatch "^<WEB_ROOT>/(?i:uploads|assets)(/|$)">` static-only enforcement + root `<FilesMatch>` |
| Handler hardening (beyond `.htaccess`) | Default PHP handler disabled globally; CGI disabled; `.htaccess` ignored via `AllowOverride None` | `RemoveHandler`/`RemoveType`, `SetHandler default-handler`, explicit 4-file `<FilesMatch "^(?i:index\.php)$">` + `<If "%{REQUEST_FILENAME} =~ ...">` allowlist only |
