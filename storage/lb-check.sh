#!/bin/bash
# MotoTrack load balancer check - READ ONLY. Changes nothing, prints no passwords.
echo "### host: $(hostname)  $(uptime -p)"
echo "--- installed / active"
for b in nginx haproxy traefik caddy keepalived; do command -v $b >/dev/null && echo "$b: $(systemctl is-active $b 2>/dev/null)"; done
nginx -v 2>&1
nginx -V 2>&1 | tr ' ' '\n' | grep -E 'stub_status|realip|vts|geoip'
echo "--- nginx config (relevant lines)"
nginx -T 2>/dev/null | grep -nE 'upstream|proxy_pass|server_name|listen |set_real_ip_from|real_ip_header|log_format|access_log|stub_status|least_conn|ip_hash|^\s*server [0-9a-z]' | head -150
ls /etc/nginx/sites-enabled/ /etc/nginx/conf.d/ 2>/dev/null
echo "--- haproxy"
[ -f /etc/haproxy/haproxy.cfg ] && grep -vE '^\s*#|^\s*$' /etc/haproxy/haproxy.cfg | head -60
echo "--- nginx logs"
ls -la /var/log/nginx/ | head -20
[ -f /var/log/nginx/access.log ] && { wc -l /var/log/nginx/access.log; tail -n 3 /var/log/nginx/access.log | cut -c1-300; }
echo "--- .env (non-secret keys only)"
grep -E '^(SERVER_LABEL|APP_URL|DB_HOST|DB_READ_HOST|REDIS_HOST|REDIS_CACHE_HOST|WORKERS_ENABLED|TRACCAR_ENABLED|CACHE_DRIVER|SESSION_DRIVER)=' /var/www/mototrack/.env 2>/dev/null
echo "--- listening ports"
ss -tlnp | grep -E ':(80|443|8443|8080|8404|9000|9002)\b'
echo "--- firewall"
ufw status 2>/dev/null | head -30
echo
