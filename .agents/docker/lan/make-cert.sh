#!/bin/sh
# Makes an HTTPS certificate for one IP address. Run from the project root:
#   docker run --rm -v "${PWD}/.agents/docker/lan:/lan" alpine:3.22 sh /lan/make-cert.sh 192.168.1.10
set -eu
IP="${1:?usage: make-cert.sh <this computer's LAN IP>}"
command -v openssl >/dev/null || apk add -q openssl
umask 077
tmp=$(mktemp -d)
cd "$tmp"

openssl req -x509 -newkey rsa:2048 -nodes -sha256 -days 397 -keyout ca.key -out ca.crt \
  -subj "/CN=ARSITA local test CA $IP" \
  -addext "basicConstraints=critical,CA:TRUE,pathlen:0" -addext "keyUsage=critical,keyCertSign,cRLSign"
openssl req -newkey rsa:2048 -nodes -keyout server.key -out server.csr -subj "/CN=$IP"
printf 'subjectAltName=IP:%s\nextendedKeyUsage=serverAuth\nkeyUsage=critical,digitalSignature,keyEncipherment\nbasicConstraints=CA:FALSE\n' "$IP" > ext
openssl x509 -req -in server.csr -CA ca.crt -CAkey ca.key -CAcreateserial -sha256 -days 397 -extfile ext -out server.crt

mkdir -p /lan/certs
cp ca.crt server.crt server.key /lan/certs/
chmod 644 /lan/certs/*.crt
chown -R "$(stat -c %u:%g /lan)" /lan/certs
# The CA key is destroyed, so a phone that trusts this CA cannot be given other certificates.
rm -rf "$tmp"
echo "certificate ready for $IP"
