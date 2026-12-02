#!/bin/bash
set -e
export EASYRSA_BATCH=1
export EASYRSA_REQ_CN="$DOMAIN"

# Erstinitialisierung (nur wenn noch keine vollständige PKI existiert)
if [ ! -f /etc/openvpn/pki/ta.key ]; then
  echo ">>> Initialisiere OpenVPN für $DOMAIN (DH-Generierung dauert ein paar Minuten)"
  find /etc/openvpn -mindepth 1 -delete
  ovpn_genconfig -u "udp://$DOMAIN" -N
  easyrsa init-pki
  easyrsa build-ca nopass
  easyrsa gen-dh
  easyrsa build-server-full "$DOMAIN" nopass
  easyrsa gen-crl
  openvpn --genkey --secret /etc/openvpn/pki/ta.key
fi

# Client-Profile erzeugen
mkdir -p /clients
IFS=',' read -ra ENTRIES <<< "$CLIENTS"
for entry in "${ENTRIES[@]}"; do
  entry="$(echo "$entry" | xargs)"          # Leerzeichen trimmen
  [ -z "$entry" ] && continue

  name="${entry%%:*}"
  pass=""
  [[ "$entry" == *:* ]] && pass="${entry#*:}"

  if [ ! -f "/etc/openvpn/pki/issued/$name.crt" ]; then
    if [ -n "$pass" ]; then
      echo ">>> Erstelle Client $name (mit Passwort)"
      easyrsa --passout="pass:$pass" build-client-full "$name"
    else
      echo ">>> Erstelle Client $name (ohne Passwort)"
      easyrsa build-client-full "$name" nopass
    fi
  fi

  ovpn_getclient "$name" > "/clients/$name.ovpn"
  chmod 600 "/clients/$name.ovpn"
done

echo ">>> Fertig"