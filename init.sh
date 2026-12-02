#!/bin/bash
set -e
export EASYRSA_BATCH=1
export EASYRSA_REQ_CN="$DOMAIN"

# Initial Initialization (only if a complete PKI does not yet exist)
if [ ! -f /etc/openvpn/pki/ta.key ]; then
  echo ">>> Initialize OpenVPN für $DOMAIN (DH generation takes a few minutes)"
  find /etc/openvpn -mindepth 1 -delete
  ovpn_genconfig -u "udp://$DOMAIN" -N
  easyrsa init-pki
  easyrsa build-ca nopass
  easyrsa gen-dh
  easyrsa build-server-full "$DOMAIN" nopass
  easyrsa gen-crl
  openvpn --genkey --secret /etc/openvpn/pki/ta.key
fi

# Create Client Profiles
mkdir -p /clients
IFS=',' read -ra ENTRIES <<< "$CLIENTS"
for entry in "${ENTRIES[@]}"; do
  entry="$(echo "$entry" | xargs)"          # Trim spaces
  [ -z "$entry" ] && continue

  name="${entry%%:*}"
  pass=""
  [[ "$entry" == *:* ]] && pass="${entry#*:}"

  if [ ! -f "/etc/openvpn/pki/issued/$name.crt" ]; then
    if [ -n "$pass" ]; then
      echo ">>> Create Client $name (with password)"
      easyrsa --passout="pass:$pass" build-client-full "$name"
    else
      echo ">>> Create Client $name (without password)"
      easyrsa build-client-full "$name" nopass
    fi
  fi

  ovpn_getclient "$name" > "/clients/$name.ovpn"
  chmod 600 "/clients/$name.ovpn"
done

echo ">>> Finish"
