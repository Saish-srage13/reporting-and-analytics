# Server Installation Guide - Reporting Service

This guide documents the complete setup process for deploying the Reporting Service on a fresh Ubuntu 22.04 server.

## Prerequisites

- Ubuntu 22.04 server
- Root or sudo access
- Public IP address with port 80 accessible (check Security Groups/Firewall)

## Step 1: System Updates

```bash
sudo apt update
sudo apt upgrade -y
```

## Step 2: Timezone Configuration

```bash
export DEBIAN_FRONTEND=noninteractive
sudo apt-get install -y gnupg tzdata
echo "UTC" | sudo tee /etc/timezone
sudo dpkg-reconfigure -f noninteractive tzdata
```

## Step 3: Add PHP 8.4 Repository

```bash
sudo apt-get install -y software-properties-common
sudo add-apt-repository ppa:ondrej/php -y
sudo apt-get update
```

## Step 4: Install PHP 8.4 and Extensions

```bash
sudo apt-get install -y curl zip unzip git supervisor sqlite3 imagemagick vim \
  nginx php8.4-fpm php8.4-cli \
  php8.4-pgsql php8.4-sqlite3 php8.4-gd \
  php8.4-curl php8.4-memcached \
  php8.4-imap php8.4-mysql php8.4-mbstring \
  php8.4-xml php8.4-zip php8.4-bcmath php8.4-soap \
  php8.4-intl php8.4-readline php8.4-xdebug php8.4-imagick \
  php8.4-msgpack php8.4-igbinary
```

## Step 5: Create PHP-FPM Run Directory and Configure Nginx

```bash
sudo mkdir -p /run/php
echo "daemon off;" | sudo tee -a /etc/nginx/nginx.conf
```

## Step 6: Install PHP Development Tools

```bash
sudo apt-get update
sudo apt-get install -y php8.4-dev php-pear
```

## Step 7: Install php-xml

```bash
sudo apt-get install -y php-xml
```

## Step 8: Install librdkafka Development Library

```bash
sudo apt-get install -y librdkafka-dev
```

## Step 9: Install rdkafka PHP Extension

```bash
sudo pecl install rdkafka
```

After installation, enable the extension:

```bash
# Enable for PHP-FPM
echo "extension=rdkafka.so" | sudo tee /etc/php/8.4/fpm/conf.d/20-rdkafka.ini

# Enable for PHP-CLI
echo "extension=rdkafka.so" | sudo tee /etc/php/8.4/cli/conf.d/20-rdkafka.ini

# Restart PHP-FPM
sudo systemctl restart php8.4-fpm
```

## Step 10: Install Composer

```bash
sudo curl --silent --show-error https://getcomposer.org/installer | sudo php -- --install-dir=/usr/local/bin --filename=composer --2
sudo chmod +x /usr/local/bin/composer
```

Verify installation:
```bash
composer --version
```

## Step 11: Clean Up

```bash
sudo apt-get -y autoremove
sudo apt-get clean
sudo rm -rf /var/lib/apt/lists/* /tmp/* /var/tmp/*
```

## Step 12: Verify Installation

Run these commands to verify all components are installed:

```bash
# Check PHP version
php -v
php8.4 -v

# Check PHP-FPM
php-fpm8.4 -v
sudo systemctl status php8.4-fpm

# Check all PHP extensions
php -m | grep -E "(pgsql|sqlite3|gd|curl|memcached|imap|mysql|mbstring|xml|zip|bcmath|soap|intl|readline|xdebug|imagick|msgpack|igbinary|rdkafka)"

# Check Nginx
nginx -v
sudo systemctl status nginx

# Check Supervisor
supervisord -v
sudo systemctl status supervisor

# Check Composer
composer --version

# Check rdkafka extension
php -m | grep rdkafka
php --ri rdkafka
```

## Step 13: Deploy Application Code

1. Clone or upload your application code to `/var/www/html/reporting-service`

2. Set proper ownership:
```bash
sudo chown -R www-data:www-data /var/www/html/reporting-service
```

3. Fix Git ownership issue (if needed):
```bash
sudo git config --global --add safe.directory /var/www/html/reporting-service
```

4. Install Composer dependencies:
```bash
cd /var/www/html/reporting-service
sudo -u www-data composer install --no-dev --optimize-autoloader
```

5. Set proper permissions:
```bash
sudo chmod -R 755 /var/www/html/reporting-service
sudo chmod -R 775 /var/www/html/reporting-service/storage
sudo chmod -R 775 /var/www/html/reporting-service/bootstrap/cache
```

## Step 14: Configure Nginx

Edit `/etc/nginx/sites-available/default`:

```nginx
server {
	listen 80 default_server;
	listen [::]:80 default_server;

	root /var/www/html/reporting-service/public;

	index index.html index.htm index.php;

	server_name _;

	charset utf-8;

	location = /favicon.ico { 
		log_not_found off; 
		access_log off; 
	}
	
	location = /robots.txt { 
		log_not_found off; 
		access_log off; 
	}

	location / {
		try_files $uri $uri/ /index.php$is_args$args;
	}

	location ~ \.php$ {
		include snippets/fastcgi-php.conf;
		fastcgi_pass unix:/run/php/php8.4-fpm.sock;
	}

	error_page 404 /index.php;

	client_max_body_size 100M;

	location ~ /\.ht {
		deny all;
	}
}
```

**Important changes from default:**
- Line 28: Change `root` to `/var/www/html/reporting-service/public`
- Line 30: Change `index` to include `index.php`
- After line 32: Add `charset utf-8;`
- Lines 34-40: Replace `try_files` with Laravel pattern
- Lines 42-50: Uncomment PHP block and change to `php8.4-fpm.sock`
- Add `error_page 404 /index.php;`
- Add `client_max_body_size 100M;`
- Add favicon and robots.txt locations

Test and reload Nginx:
```bash
sudo nginx -t
sudo systemctl reload nginx
```

## Step 15: Configure Laravel Application

1. Create `.env` file:
```bash
cd /var/www/html/reporting-service
sudo -u www-data cp .env.example .env
sudo chmod 640 .env
```

2. Edit `.env` file with your configuration:
- Database credentials
- Kafka configuration
- App URL
- Other environment variables

3. Generate application key:
```bash
sudo -u www-data php artisan key:generate
```

4. Run database migrations:
```bash
sudo -u www-data php artisan migrate
```

5. Optimize Laravel (optional but recommended):
```bash
sudo -u www-data php artisan config:cache
sudo -u www-data php artisan route:cache
sudo -u www-data php artisan view:cache
```

## Step 16: Start and Enable Services

```bash
sudo systemctl enable nginx
sudo systemctl enable php8.4-fpm
sudo systemctl enable supervisor

sudo systemctl start nginx
sudo systemctl start php8.4-fpm
sudo systemctl start supervisor
```

## Step 17: Configure Firewall (Optional)

If UFW is active, allow HTTP traffic:

```bash
sudo ufw allow 80/tcp
sudo ufw allow 'Nginx Full'
sudo ufw status
```

**Important:** If using AWS EC2, ensure Security Group allows inbound traffic on port 80 from your IP or 0.0.0.0/0.

## Step 18: Verify Setup

1. Check services are running:
```bash
sudo systemctl status nginx
sudo systemctl status php8.4-fpm
```

2. Check port 80 is listening:
```bash
sudo netstat -tlnp | grep :80
# or
sudo ss -tlnp | grep :80
```

3. Test locally:
```bash
curl http://localhost
curl http://127.0.0.1
```

4. Check PHP-FPM socket:
```bash
ls -la /run/php/php8.4-fpm.sock
```

5. Test from browser using your server's public IP

## Troubleshooting

### Check Nginx Logs

```bash
# Error logs
sudo tail -f /var/log/nginx/error.log

# Access logs
sudo tail -f /var/log/nginx/access.log

# Last 50 lines
sudo tail -n 50 /var/log/nginx/error.log
```

### Check Laravel Logs

```bash
sudo tail -f /var/www/html/reporting-service/storage/logs/laravel.log
```

### Common Issues

1. **Permission errors:**
   ```bash
   sudo chown -R www-data:www-data /var/www/html/reporting-service
   sudo chmod -R 775 /var/www/html/reporting-service/storage
   sudo chmod -R 775 /var/www/html/reporting-service/bootstrap/cache
   ```

2. **PHP-FPM not running:**
   ```bash
   sudo systemctl restart php8.4-fpm
   sudo systemctl status php8.4-fpm
   ```

3. **Nginx configuration errors:**
   ```bash
   sudo nginx -t
   ```

4. **rdkafka extension not loaded:**
   ```bash
   php -m | grep rdkafka
   # If not found, reinstall:
   sudo pecl install rdkafka
   echo "extension=rdkafka.so" | sudo tee /etc/php/8.4/fpm/conf.d/20-rdkafka.ini
   echo "extension=rdkafka.so" | sudo tee /etc/php/8.4/cli/conf.d/20-rdkafka.ini
   sudo systemctl restart php8.4-fpm
   ```

5. **Cannot access from public IP:**
   - Check firewall: `sudo ufw status`
   - Check Security Groups (AWS)
   - Verify services are running
   - Check nginx error logs

## File Permissions Summary

```bash
# Application files
sudo chown -R www-data:www-data /var/www/html/reporting-service
sudo chmod -R 755 /var/www/html/reporting-service

# Writable directories
sudo chmod -R 775 /var/www/html/reporting-service/storage
sudo chmod -R 775 /var/www/html/reporting-service/bootstrap/cache

# .env file
sudo chmod 640 /var/www/html/reporting-service/.env
```

## Additional Notes

- The application root is: `/var/www/html/reporting-service`
- The public directory is: `/var/www/html/reporting-service/public`
- PHP-FPM socket: `/run/php/php8.4-fpm.sock`
- Nginx config: `/etc/nginx/sites-available/default`
- PHP-FPM config: `/etc/php/8.4/fpm/php-fpm.conf`
- Logs: `/var/log/nginx/` and `/var/www/html/reporting-service/storage/logs/`