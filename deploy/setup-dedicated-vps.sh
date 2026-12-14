#!/usr/bin/env bash
# Installer for a VPS that runs only the LMS (Ubuntu 24.04, 4 vCPU / 16 GB). Safe to re-run.
#   HOST=srv123.hstgr.cloud bash setup-dedicated-vps.sh
# One hostname serves both: /api and /admin go to Laravel, everything else to the student app.
# It starts as APP_ENV=staging with mail written to the log and a self-signed certificate: for testing, not for students.
set -euo pipefail
: "${HOST:?Set HOST}"
APP=/var/www/lms
REPO=https://github.com/Hannisiddiqui/mymerchantnavy_lms.git
export DEBIAN_FRONTEND=noninteractive COMPOSER_ALLOW_SUPERUSER=1
[ "$(id -u)" -eq 0 ] || { echo "Run as root"; exit 1; }

apt-get update -q
apt-get install -y -q nginx mysql-server redis-server composer git unzip openssl poppler-utils fonts-dejavu-core python3-venv \
  php8.3-{fpm,cli,mysql,mbstring,xml,curl,zip,gd,intl,bcmath,redis}
if ! command -v node >/dev/null; then # official Node 22, checksum verified
  tmp=$(mktemp -d); url=https://nodejs.org/dist/latest-v22.x
  curl -fsSL "$url/SHASUMS256.txt" -o "$tmp/sums"
  file=$(awk '/linux-x64.tar.xz$/{print $2}' "$tmp/sums")
  curl -fsSL "$url/$file" -o "$tmp/$file"
  (cd "$tmp" && grep " $file\$" sums | sha256sum -c -)
  tar -xJf "$tmp/$file" -C /usr/local --strip-components=1
  rm -rf "$tmp"
fi
[ -x /opt/lms-venv/bin/python ] || { python3 -m venv /opt/lms-venv; /opt/lms-venv/bin/pip install -q pymupdf; }
[ -f /swapfile ] || { fallocate -l 4G /swapfile; chmod 600 /swapfile; mkswap /swapfile; swapon /swapfile; echo '/swapfile none swap sw 0 0' >> /etc/fstab; }

# ---- database ----
CREDS=/root/lms-credentials.txt
[ -f "$CREDS" ] || (umask 077; openssl rand -hex 16 > "$CREDS")
DB_PASS=$(cat "$CREDS")
mysql <<SQL
CREATE DATABASE IF NOT EXISTS mmp_lms CHARACTER SET utf8mb4;
CREATE USER IF NOT EXISTS 'lms'@'127.0.0.1' IDENTIFIED BY '$DB_PASS';
GRANT ALL ON mmp_lms.* TO 'lms'@'127.0.0.1';
SQL
cat > /etc/mysql/mysql.conf.d/zz-lms.cnf <<CNF
[mysqld]
innodb_buffer_pool_size = 4G
max_connections = 300
CNF
systemctl restart mysql

# ---- code + settings ----
[ -d "$APP/.git" ] || git clone -q "$REPO" "$APP"
cd "$APP/backend"
[ -f .env ] || (umask 027; cat > .env <<ENV
APP_NAME="My Merchant Navy"
APP_ENV=staging
APP_DEBUG=false
APP_KEY=base64:$(openssl rand -base64 32)
APP_URL=https://$HOST
STUDENT_APP_URL=https://$HOST
LOG_CHANNEL=stack
LOG_STACK=daily
LOG_LEVEL=warning
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=mmp_lms
DB_USERNAME=lms
DB_PASSWORD=$DB_PASS
REDIS_CLIENT=phpredis
SESSION_DRIVER=redis
SESSION_SECURE_COOKIE=true
CACHE_STORE=redis
QUEUE_CONNECTION=redis
FILESYSTEM_DISK=local
LMS_LOGIN_METHOD=email
OTP_EMAIL_DRIVER=log
MAIL_MAILER=log
MAIL_FROM_ADDRESS="no-reply@mymerchantnavy.com"
LMS_MAX_DEVICES=0
LMS_PYTHON=/opt/lms-venv/bin/python
ENV
)
composer install --no-dev --optimize-autoloader --no-interaction -q
chgrp www-data .env
chown -R www-data:www-data storage bootstrap/cache
php artisan storage:link --force   # as root: www-data cannot write in public/
for c in "migrate --force" config:cache route:cache view:cache filament:optimize; do
  sudo -u www-data php artisan $c
done

cd "$APP/student-app"
printf 'NEXT_PUBLIC_USE_MOCK=false\nNEXT_PUBLIC_LOGIN_METHOD=email\nNEXT_PUBLIC_API_URL=https://%s/api/v1\n' "$HOST" > .env.production
npm ci --no-audit --no-fund
npm run build
chown -R www-data:www-data "$APP/student-app"

# ---- PHP: sized for 4 cores / 16 GB (about 60 MB per worker) ----
sed -i -E 's/^pm = .*/pm = static/; s/^pm\.max_children = .*/pm.max_children = 48/; s/^;?pm\.max_requests = .*/pm.max_requests = 1000/' /etc/php/8.3/fpm/pool.d/www.conf
cat > /etc/php/8.3/fpm/conf.d/99-lms.ini <<INI
memory_limit = 256M
upload_max_filesize = 64M
post_max_size = 64M
max_execution_time = 300
opcache.memory_consumption = 256
opcache.max_accelerated_files = 30000
INI
systemctl restart php8.3-fpm

# ---- services ----
cat > /etc/systemd/system/lms-queue@.service <<UNIT
[Unit]
Description=LMS queue worker %i
After=network.target mysql.service redis-server.service
[Service]
User=www-data
WorkingDirectory=$APP/backend
ExecStart=/usr/bin/php artisan queue:work --sleep=3 --tries=2 --timeout=3600 --max-time=3600
Restart=always
RestartSec=5
[Install]
WantedBy=multi-user.target
UNIT
cat > /etc/systemd/system/lms-student.service <<UNIT
[Unit]
Description=LMS student website
After=network.target
[Service]
User=www-data
WorkingDirectory=$APP/student-app
Environment=NODE_ENV=production
ExecStart=$(command -v node) node_modules/next/dist/bin/next start -p 3010 -H 127.0.0.1
Restart=always
RestartSec=5
[Install]
WantedBy=multi-user.target
UNIT
echo "* * * * * www-data cd $APP/backend && php artisan schedule:run >/dev/null 2>&1" > /etc/cron.d/lms
systemctl daemon-reload
systemctl enable -q --now lms-queue@1 lms-queue@2 lms-student

# ---- nginx ----
mkdir -p /etc/nginx/ssl
[ -f /etc/nginx/ssl/lms.crt ] || openssl req -x509 -newkey rsa:2048 -nodes -days 90 -subj "/CN=$HOST" \
  -keyout /etc/nginx/ssl/lms.key -out /etc/nginx/ssl/lms.crt 2>/dev/null
sed -i -E 's/worker_connections [0-9]+;/worker_connections 8192;/' /etc/nginx/nginx.conf
grep -q worker_rlimit_nofile /etc/nginx/nginx.conf || sed -i '1i worker_rlimit_nofile 20000;' /etc/nginx/nginx.conf
cat > /etc/nginx/sites-available/lms <<NGX
server {
    listen 80;
    server_name $HOST _;
    return 301 https://\$host\$request_uri;
}
server {
    listen 443 ssl http2 backlog=4096;
    server_name $HOST _;
    ssl_certificate /etc/nginx/ssl/lms.crt;
    ssl_certificate_key /etc/nginx/ssl/lms.key;
    root $APP/backend/public;
    client_max_body_size 64M;

    location ~ ^/(api|admin|livewire[^/]*|storage|css|js|fonts|vendor|up)(/|\$) {
        try_files \$uri /index.php?\$query_string;
    }
    location = /index.php {
        fastcgi_pass unix:/run/php/php8.3-fpm.sock;
        fastcgi_param SCRIPT_FILENAME \$realpath_root\$fastcgi_script_name;
        include fastcgi_params;
        fastcgi_read_timeout 300s;
    }
    location /_next/static/ {
        alias $APP/student-app/.next/static/;
        expires 1y;
        add_header Cache-Control "public, immutable";
    }
    location / {
        proxy_pass http://127.0.0.1:3010;
        proxy_http_version 1.1;
        proxy_set_header Host \$host;
        proxy_set_header X-Real-IP \$remote_addr;
        proxy_set_header X-Forwarded-For \$proxy_add_x_forwarded_for;
        proxy_set_header X-Forwarded-Proto https;
    }
    location ~ /\.(?!well-known) { deny all; }
}
NGX
rm -f /etc/nginx/sites-enabled/default
ln -sf /etc/nginx/sites-available/lms /etc/nginx/sites-enabled/lms
nginx -t && systemctl restart nginx

ufw allow 22/tcp >/dev/null && ufw allow 80/tcp >/dev/null && ufw allow 443/tcp >/dev/null && ufw --force enable
echo "SETUP DONE"
