# OpenEMR WebRTC Telehealth - Installation Guide

Complete installation guide for the WebRTC Telehealth MVP.

## Table of Contents

1. [System Requirements](#system-requirements)
2. [Folder Structure](#folder-structure)
3. [Local Development Setup](#local-development-setup)
4. [Production Deployment](#production-deployment)
5. [Configuration](#configuration)
6. [Troubleshooting](#troubleshooting)
7. [Uninstallation](#uninstallation)

## System Requirements

### Minimum Requirements

- **PHP**: 8.2 or higher
- **MySQL**: 8.0 or higher
- **Node.js**: 18.0 or higher
- **Docker**: 20.10 or higher
- **Docker Compose**: 2.0 or higher
- **RAM**: 4 GB minimum (8 GB recommended)
- **Storage**: 20 GB minimum
- **Network**: Stable internet connection

### Recommended Requirements (Production)

- **PHP**: 8.2+
- **MySQL**: 8.0+
- **Node.js**: 18.0+
- **RAM**: 16 GB
- **Storage**: 100 GB SSD
- **CPU**: 4 cores
- **Network**: 1 Gbps
- **SSL Certificate**: Valid HTTPS certificate
- **Domain Name**: Configured DNS

## Folder Structure

```
openemr/
├── interface/
│   └── modules/
│       └── custom/
│           └── telehealth/
│               ├── api/
│               │   └── telehealth_api.php
│               ├── telehealth.php
│               ├── telehealth.js
│               ├── telehealth.css
│               ├── telehealth_integration.php
│               ├── telehealth_integration.js
│               ├── index.php
│               └── waiting_room.php
├── src/
│   └── Services/
│       └── TelehealthSessionService.php
├── interface/
│   └── modules/
│       └── custom_modules/
│           └── oe-module-webrtc-telehealth/
│               ├── sql/
│               │   ├── install.sql
│               │   └── uninstall.sql
│               ├── moduleConfig.php
│               └── README.md
├── telehealth-server/
│   ├── server.js
│   ├── package.json
│   ├── .env.example
│   ├── Dockerfile
│   └── .gitignore
├── coturn/
│   └── turnserver.conf
├── docker-compose-telehealth.yml
├── nginx.conf
├── docs/
│   ├── AWS_DEPLOYMENT_GUIDE.md
│   ├── TELEHEALTH_TEST_PLAN.md
│   └── TELEHEALTH_INSTALLATION.md
└── README_TELEHEALTH.md
```

## Local Development Setup

### Prerequisites

1. **Install OpenEMR** following the official guide:
   - https://www.open-emr.org/wiki/index.php/OpenEMR_Installation

2. **Install Node.js and npm**:
   ```bash
   # Ubuntu/Debian
   curl -fsSL https://deb.nodesource.com/setup_18.x | sudo -E bash -
   sudo apt-get install -y nodejs
   
   # macOS
   brew install node
   
   # Windows
   # Download from https://nodejs.org/
   ```

3. **Install Docker and Docker Compose**:
   ```bash
   # Ubuntu/Debian
   curl -fsSL https://get.docker.com -o get-docker.sh
   sudo sh get-docker.sh
   sudo usermod -aG docker $USER
   
   # macOS
   brew install docker docker-compose
   
   # Windows
   # Download Docker Desktop from https://www.docker.com/
   ```

### Step 1: Copy Files

```bash
# Navigate to OpenEMR directory
cd /path/to/openemr

# Copy telehealth files to correct locations
cp -r interface/modules/custom/telehealth /path/to/openemr/interface/modules/custom/
cp src/Services/TelehealthSessionService.php /path/to/openemr/src/Services/
cp -r interface/modules/custom_modules/oe-module-webrtc-telehealth /path/to/openemr/interface/modules/custom_modules/
cp -r telehealth-server /path/to/openemr/
cp coturn/turnserver.conf /path/to/openemr/coturn/
cp docker-compose-telehealth.yml /path/to/openemr/
cp nginx.conf /path/to/openemr/
```

### Step 2: Install Database Tables

```bash
# Option 1: Manual SQL execution
mysql -u root -p openemr < interface/modules/custom_modules/oe-module-webrtc-telehealth/sql/install.sql

# Option 2: Through OpenEMR Admin
# Navigate to Administration -> SQL
# Upload and execute install.sql
```

### Step 3: Configure Signaling Server

```bash
cd telehealth-server

# Copy environment template
cp .env.example .env

# Edit environment variables
vim .env
```

Update these values:

```env
NODE_ENV=development
PORT=3001
ALLOWED_ORIGINS=http://localhost:8300,http://localhost:8080
OPENEMR_URL=http://localhost:8300
LOG_LEVEL=debug
```

### Step 4: Install Node.js Dependencies

```bash
cd telehealth-server
npm install
```

### Step 5: Start Signaling Server

```bash
# Development mode (with auto-reload)
npm run dev

# Production mode
npm start
```

### Step 6: Configure TURN Server (Optional for Development)

For local development, public STUN servers are sufficient:

```javascript
// In telehealth.js, ensure this is set:
this.rtcConfig = {
    iceServers: [
        { urls: 'stun:stun.l.google.com:19302' },
        { urls: 'stun:stun1.l.google.com:19302' }
    ]
};
```

### Step 7: Test Installation

1. **Test Signaling Server**:
   ```bash
   curl http://localhost:3001/health
   ```

2. **Test OpenEMR**:
   - Open OpenEMR in browser
   - Log in as admin
   - Create a new appointment
   - Check if telehealth panel appears

## Production Deployment

### Option 1: Docker Deployment (Recommended)

#### Prerequisites

- Docker and Docker Compose installed
- SSL certificates obtained
- Domain name configured
- Firewall configured

#### Steps

1. **Prepare Server**:
   ```bash
   # Update system
   sudo apt update && sudo apt upgrade -y
   
   # Install Docker
   curl -fsSL https://get.docker.com -o get-docker.sh
   sudo sh get-docker.sh
   sudo usermod -aG docker $USER
   
   # Install Docker Compose
   sudo curl -L "https://github.com/docker/compose/releases/latest/download/docker-compose-$(uname -s)-$(uname -m)" -o /usr/local/bin/docker-compose
   sudo chmod +x /usr/local/bin/docker-compose
   ```

2. **Clone Repository**:
   ```bash
   cd /opt
   sudo git clone https://github.com/your-org/openemr.git
   sudo chown -R $USER:$USER openemr
   cd openemr
   ```

3. **Configure Environment**:
   ```bash
   cp .env.example .env
   vim .env
   ```

   Update production values:
   ```env
   NODE_ENV=production
   PORT=3001
   ALLOWED_ORIGINS=https://yourdomain.com
   OPENEMR_URL=https://yourdomain.com
   TURN_SERVER_URL=turn:yourdomain.com:3478
   TURN_USERNAME=turnuser
   TURN_CREDENTIAL=secure_password
   MYSQL_ROOT_PASSWORD=secure_root_password
   MYSQL_PASSWORD=secure_mysql_password
   OE_USER=admin
   OE_PASS=secure_admin_password
   ```

4. **Configure TURN Server**:
   ```bash
   vim coturn/turnserver.conf
   ```
   
   Update:
   - `external-ip=YOUR_SERVER_IP`
   - `user=turnuser:secure_password`

5. **Setup SSL Certificates**:
   ```bash
   sudo mkdir -p ssl
   sudo certbot certonly --standalone -d yourdomain.com
   sudo cp /etc/letsencrypt/live/yourdomain.com/fullchain.pem ssl/
   sudo cp /etc/letsencrypt/live/yourdomain.com/privkey.pem ssl/
   sudo chmod 644 ssl/*.pem
   ```

6. **Update Docker Compose**:
   ```bash
   # Update HOST_IP
   SERVER_IP=$(curl -s http://169.254.169.254/latest/meta-data/public-ipv4)
   sed -i "s/HOST_IP:.*/HOST_IP: ${SERVER_IP}/" docker-compose-telehealth.yml
   ```

7. **Start Services**:
   ```bash
   docker-compose -f docker-compose-telehealth.yml up -d
   ```

8. **Verify Deployment**:
   ```bash
   # Check all services are running
   docker-compose -f docker-compose-telehealth.yml ps
   
   # Check logs
   docker-compose -f docker-compose-telehealth.yml logs -f
   ```

### Option 2: Manual Deployment

#### Prerequisites

- Web server (Apache or Nginx)
- PHP 8.2+
- MySQL 8.0+
- Node.js 18+
- SSL certificate

#### Steps

1. **Install OpenEMR** (if not already installed)

2. **Install Telehealth Files**:
   ```bash
   # Copy files to OpenEMR directory
   cp -r interface/modules/custom/telehealth /var/www/html/interface/modules/custom/
   cp src/Services/TelehealthSessionService.php /var/www/html/src/Services/
   cp -r interface/modules/custom_modules/oe-module-webrtc-telehealth /var/www/html/interface/modules/custom_modules/
   ```

3. **Install Database Tables**:
   ```bash
   mysql -u root -p openemr < /var/www/html/interface/modules/custom_modules/oe-module-webrtc-telehealth/sql/install.sql
   ```

4. **Install and Configure Signaling Server**:
   ```bash
   cd /opt
   sudo git clone https://github.com/your-org/openemr.git
   cd openemr/telehealth-server
   npm install --production
   cp .env.example .env
   vim .env
   ```

5. **Start Signaling Server**:
   ```bash
   # Using PM2 for production
   sudo npm install -g pm2
   pm2 start server.js --name telehealth-signaling
   pm2 startup
   pm2 save
   ```

6. **Configure Nginx**:
   ```bash
   sudo cp nginx.conf /etc/nginx/nginx.conf
   sudo nginx -t
   sudo systemctl reload nginx
   ```

7. **Configure TURN Server**:
   ```bash
   sudo apt install coturn -y
   sudo cp coturn/turnserver.conf /etc/turnserver.conf
   sudo sed -i 's/#TURNSERVER_ENABLED=1/TURNSERVER_ENABLED=1/' /etc/default/coturn
   sudo systemctl enable coturn
   sudo systemctl start coturn
   ```

## Configuration

### OpenEMR Configuration

Add to OpenEMR global settings (Administration -> Globals):

```php
// Signaling Server URL
$GLOBALS['signaling_server_url'] = 'https://yourdomain.com';

// TURN Server Configuration
$GLOBALS['turn_server_url'] = 'turn:yourdomain.com:3478';
$GLOBALS['turn_username'] = 'turnuser';
$GLOBALS['turn_credential'] = 'secure_password';
```

### Signaling Server Configuration

Edit `telehealth-server/.env`:

```env
NODE_ENV=production
PORT=3001
ALLOWED_ORIGINS=https://yourdomain.com,https://www.yourdomain.com
OPENEMR_URL=https://yourdomain.com
LOG_LEVEL=info
```

### TURN Server Configuration

Edit `coturn/turnserver.conf`:

```conf
listening-port=3478
tls-listening-port=5349
external-ip=YOUR_SERVER_IP
realm=openemr.telehealth
server-name=turn.yourdomain.com
lt-cred-mech
user=turnuser:secure_password
```

### Nginx Configuration

Key settings in `nginx.conf`:

```nginx
# Upstream servers
upstream openemr_backend {
    server localhost:80;  # or openemr container
}

upstream telehealth_signaling {
    server localhost:3001;  # or signaling container
}

# WebSocket support
location /socket.io/ {
    proxy_pass http://telehealth_signaling/socket.io/;
    proxy_http_version 1.1;
    proxy_set_header Upgrade $http_upgrade;
    proxy_set_header Connection "upgrade";
}
```

## Troubleshooting

### Issue: Signaling Server Not Starting

**Symptoms**: Cannot connect to signaling server

**Solutions**:
1. Check if Node.js is installed: `node --version`
2. Check if dependencies are installed: `npm list`
3. Check port availability: `netstat -an | grep 3001`
4. Check logs: `npm start` (development) or `pm2 logs telehealth-signaling` (production)
5. Verify environment variables are set correctly

### Issue: Video Not Working

**Symptoms**: Video/audio not displaying in browser

**Solutions**:
1. Check browser console for errors
2. Verify camera/microphone permissions
3. Check signaling server logs
4. Verify TURN server is accessible
5. Test with different browser
6. Check network firewall settings
7. Verify STUN/TURN server configuration

### Issue: TURN Server Not Working

**Symptoms**: WebRTC connection fails through NAT

**Solutions**:
1. Check TURN server status: `sudo systemctl status coturn`
2. Check TURN server logs: `sudo journalctl -u coturn -f`
3. Verify external IP is correct
4. Check firewall allows TURN ports
5. Test TURN server: `turnutils_uclient -v -u turnuser -w password yourdomain.com`
6. Verify credentials are correct

### Issue: Database Connection Error

**Symptoms**: Cannot connect to MySQL database

**Solutions**:
1. Check MySQL is running: `sudo systemctl status mysql`
2. Check MySQL logs: `sudo tail -f /var/log/mysql/error.log`
3. Verify database credentials in `.env`
4. Check database exists: `mysql -u root -p -e "SHOW DATABASES;"`
5. Check MySQL user permissions
6. Verify firewall allows MySQL connections

### Issue: SSL Certificate Issues

**Symptoms**: HTTPS not working, certificate errors

**Solutions**:
1. Check certificate validity: `sudo certbot certificates`
2. Verify certificate paths in Nginx config
3. Check Nginx SSL configuration
4. Renew certificate: `sudo certbot renew`
5. Restart Nginx after renewal
6. Verify domain DNS is correct

### Issue: High CPU Usage

**Symptoms**: Server CPU usage is high

**Solutions**:
1. Check processes: `top` or `htop`
2. Check Docker container resource usage: `docker stats`
3. Optimize video quality settings
4. Increase server resources if needed
5. Check for memory leaks in signaling server
6. Implement connection limits

### Issue: Memory Issues

**Symptoms**: Out of memory errors, crashes

**Solutions**:
1. Check memory usage: `free -h`
2. Increase swap space
3. Optimize MySQL memory settings
4. Limit Docker container memory
5. Restart services periodically
6. Monitor memory usage

## Uninstallation

### Remove Telehealth Files

```bash
# Remove custom module
rm -rf interface/modules/custom/telehealth
rm -rf interface/modules/custom_modules/oe-module-webrtc-telehealth

# Remove service file
rm -f src/Services/TelehealthSessionService.php
```

### Remove Database Tables

```bash
# Execute uninstall script
mysql -u root -p openemr < interface/modules/custom_modules/oe-module-webrtc-telehealth/sql/uninstall.sql

# Or manually
mysql -u root -p openemr
DROP TABLE IF EXISTS telehealth_session_tokens;
DROP TABLE IF EXISTS telehealth_participants;
DROP TABLE IF EXISTS telehealth_sessions;
DELETE FROM openemr_postcalendar_categories WHERE pc_constant_id = 'webrtc_telehealth';
```

### Stop Signaling Server

```bash
# If using PM2
pm2 stop telehealth-signaling
pm2 delete telehealth-signaling

# If using Docker
docker-compose -f docker-compose-telehealth.yml down
```

### Remove TURN Server

```bash
sudo systemctl stop coturn
sudo systemctl disable coturn
sudo apt remove coturn -y
sudo rm /etc/turnserver.conf
```

### Remove Docker Services

```bash
docker-compose -f docker-compose-telehealth.yml down -v
docker system prune -a
```

## Verification After Installation

### 1. Check Database Tables

```sql
SHOW TABLES LIKE 'telehealth%';
DESCRIBE telehealth_sessions;
DESCRIBE telehealth_participants;
DESCRIBE telehealth_session_tokens;
```

### 2. Check Signaling Server

```bash
curl http://localhost:3001/health
```

Expected response:
```json
{
  "status": "healthy",
  "timestamp": "2024-01-01T00:00:00.000Z",
  "activeRooms": 0,
  "connectedClients": 0
}
```

### 3. Check TURN Server

```bash
turnutils_uclient -v -u turnuser -w password yourdomain.com
```

### 4. Test OpenEMR Integration

1. Log in to OpenEMR
2. Create a new appointment
3. Verify telehealth panel appears
4. Create telehealth session
5. Verify session is created in database

### 5. Test Video Call

1. Provider launches virtual visit
2. Patient joins via waiting room URL
3. Verify video/audio works
4. Test all controls (mute, camera, end call)

## Maintenance

### Regular Tasks

**Daily**:
- Check service status
- Review error logs
- Monitor system resources

**Weekly**:
- Database backups
- Check disk space
- Review security logs
- Update dependencies

**Monthly**:
- SSL certificate renewal check
- System updates
- Performance review
- Security audit

### Backup Strategy

```bash
# Database backup
docker-compose exec mysql mysqldump -u root -p openemr > backup_$(date +%Y%m%d).sql

# Files backup
tar -czf telehealth_files_$(date +%Y%m%d).tar.gz \
  interface/modules/custom/telehealth \
  src/Services/TelehealthSessionService.php \
  interface/modules/custom_modules/oe-module-webrtc-telehealth

# Configuration backup
tar -czf telehealth_config_$(date +%Y%m%d).tar.gz \
  telehealth-server/.env \
  nginx.conf \
  coturn/turnserver.conf
```

## Support

For issues or questions:
- OpenEMR Community: https://community.open-emr.org
- GitHub Issues: https://github.com/openemr/openemr/issues
- Documentation: https://www.open-emr.org/wiki

---

Installation Guide Version: 1.0.0
Last Updated: 2026-06-11
