# AWS Deployment Guide for OpenEMR WebRTC Telehealth

Complete guide for deploying OpenEMR with WebRTC Telehealth to AWS EC2.

## Prerequisites

- AWS Account with appropriate permissions
- Ubuntu 22.04 LTS EC2 instance (recommended: t3.medium or larger)
- Domain name with DNS configured
- SSL certificate (Let's Encrypt recommended)

## Table of Contents

1. [EC2 Instance Setup](#ec2-instance-setup)
2. [Security Group Configuration](#security-group-configuration)
3. [Server Initial Setup](#server-initial-setup)
4. [Docker Installation](#docker-installation)
5. [Application Deployment](#application-deployment)
6. [SSL Certificate Setup](#ssl-certificate-setup)
7. [TURN Server Configuration](#turn-server-configuration)
8. [Nginx Configuration](#nginx-configuration)
9. [Service Management](#service-management)
10. [Testing](#testing)
11. [Monitoring and Maintenance](#monitoring-and-maintenance)

## EC2 Instance Setup

### 1. Launch EC2 Instance

1. Go to AWS Console → EC2 → Launch Instance
2. Choose:
   - Name: `openemr-telehealth`
   - OS: Ubuntu Server 22.04 LTS
   - Instance Type: `t3.medium` (minimum for production)
   - Key Pair: Create/select your SSH key
3. Network Settings:
   - VPC: Default or your VPC
   - Subnet: Public subnet
   - Auto-assign Public IP: Enable
   - Security Group: Create new (see next section)
4. Storage: 50 GB GP3 (adjust based on needs)
5. Launch instance

### 2. Security Group Configuration

Create security group with these rules:

#### Inbound Rules:
- **SSH** (Port 22): Your IP address
- **HTTP** (Port 80): 0.0.0.0/0
- **HTTPS** (Port 443): 0.0.0.0/0
- **Custom UDP** (Port 3478): 0.0.0.0/0 (TURN/STUN)
- **Custom TCP** (Port 3478): 0.0.0.0/0 (TURN/STUN)
- **Custom UDP** (Port 5349): 0.0.0.0/0 (TURN/TLS)
- **Custom TCP** (Port 5349): 0.0.0.0/0 (TURN/TLS)
- **Custom UDP** (Port 49152-65535): 0.0.0.0/0 (TURN relay ports)

#### Outbound Rules:
- All traffic: 0.0.0.0/0

### 3. Allocate Elastic IP (Optional but Recommended)

1. EC2 → Elastic IPs → Allocate Elastic IP
2. Associate with your EC2 instance
3. Update DNS A record to point to this IP

## Server Initial Setup

### 1. Connect to Server

```bash
ssh -i your-key.pem ubuntu@your-instance-ip
```

### 2. Update System

```bash
sudo apt update && sudo apt upgrade -y
sudo apt install -y curl wget git vim htop net-tools
```

### 3. Set Hostname

```bash
sudo hostnamectl set-hostname openemr-telehealth
echo "127.0.1.1 openemr-telehealth" | sudo tee -a /etc/hosts
```

### 4. Configure Timezone

```bash
sudo timedatectl set-timezone UTC
```

### 5. Set Swap File (for MySQL)

```bash
sudo fallocate -l 2G /swapfile
sudo chmod 600 /swapfile
sudo mkswap /swapfile
sudo swapon /swapfile
echo '/swapfile none swap sw 0 0' | sudo tee -a /etc/fstab
sudo sysctl vm.swappiness=10
```

### 6. Increase File Limits

```bash
echo "* soft nofile 65536" | sudo tee -a /etc/security/limits.conf
echo "* hard nofile 65536" | sudo tee -a /etc/security/limits.conf
```

## Docker Installation

### 1. Install Docker

```bash
curl -fsSL https://get.docker.com -o get-docker.sh
sudo sh get-docker.sh
sudo usermod -aG docker ubuntu
```

### 2. Install Docker Compose

```bash
sudo curl -L "https://github.com/docker/compose/releases/latest/download/docker-compose-$(uname -s)-$(uname -m)" -o /usr/local/bin/docker-compose
sudo chmod +x /usr/local/bin/docker-compose
docker-compose version
```

### 3. Configure Docker

```bash
sudo mkdir -p /etc/docker
cat <<EOF | sudo tee /etc/docker/daemon.json
{
  "log-driver": "json-file",
  "log-opts": {
    "max-size": "10m",
    "max-file": "3"
  },
  "storage-driver": "overlay2"
}
EOF
sudo systemctl restart docker
```

## Application Deployment

### 1. Clone Repository

```bash
cd /opt
sudo git clone https://github.com/your-org/openemr.git
sudo chown -R ubuntu:ubuntu openemr
cd openemr
```

### 2. Configure Environment Variables

```bash
cp .env.example .env
vim .env
```

Update these values:

```env
# Server Configuration
NODE_ENV=production
PORT=3001

# CORS Configuration
ALLOWED_ORIGINS=https://yourdomain.com

# OpenEMR Backend Configuration
OPENEMR_URL=https://yourdomain.com

# TURN/STUN Server Configuration
TURN_SERVER_URL=turn:yourdomain.com:3478
TURN_USERNAME=turnuser
TURN_CREDENTIAL=your_secure_password
STUN_SERVER_URL=stun:yourdomain.com:3478

# MySQL Configuration
MYSQL_ROOT_PASSWORD=your_secure_root_password
MYSQL_USER=openemr
MYSQL_PASSWORD=your_secure_mysql_password
MYSQL_DATABASE=openemr

# OpenEMR Configuration
OE_USER=admin
OE_PASS=your_secure_admin_password
```

### 3. Update TURN Server Configuration

```bash
vim coturn/turnserver.conf
```

Replace:
- `YOUR_SERVER_IP` with your EC2 instance public IP
- `turnuser:turnpassword` with secure credentials

### 4. Get Server IP

```bash
SERVER_IP=$(curl -s http://169.254.169.254/latest/meta-data/public-ipv4)
echo $SERVER_IP
```

Update docker-compose.yml:

```bash
sed -i "s/HOST_IP:.*/HOST_IP: ${SERVER_IP}/" docker-compose-telehealth.yml
```

### 5. Create SSL Directory

```bash
sudo mkdir -p ssl
sudo chmod 755 ssl
```

### 6. Start Services

```bash
docker-compose -f docker-compose-telehealth.yml up -d
```

### 7. Check Status

```bash
docker-compose -f docker-compose-telehealth.yml ps
docker-compose -f docker-compose-telehealth.yml logs -f
```

## SSL Certificate Setup

### 1. Install Certbot

```bash
sudo apt install certbot python3-certbot-nginx -y
```

### 2. Obtain SSL Certificate

```bash
sudo certbot certonly --nginx -d yourdomain.com -d www.yourdomain.com
```

Follow the prompts. The certificate will be saved to `/etc/letsencrypt/live/yourdomain.com/`

### 3. Copy Certificates to SSL Directory

```bash
sudo cp /etc/letsencrypt/live/yourdomain.com/fullchain.pem ssl/
sudo cp /etc/letsencrypt/live/yourdomain.com/privkey.pem ssl/
sudo chmod 644 ssl/fullchain.pem ssl/privkey.pem
```

### 4. Restart Nginx

```bash
docker-compose -f docker-compose-telehealth.yml restart nginx
```

### 5. Setup Auto-Renewal

```bash
sudo certbot renew --dry-run
echo "0 3 * * * root certbot renew --quiet --post-hook 'docker-compose -f /opt/openemr/docker-compose-telehealth.yml restart nginx'" | sudo tee -a /etc/crontab
```

## TURN Server Configuration

### 1. Install Coturn (Alternative to Docker)

If you prefer to run TURN server outside Docker:

```bash
sudo apt install coturn -y
```

### 2. Configure Coturn

```bash
sudo vim /etc/turnserver.conf
```

Use the configuration from `coturn/turnserver.conf` but update paths and credentials.

### 3. Enable Coturn Service

```bash
sudo sed -i 's/#TURNSERVER_ENABLED=1/TURNSERVER_ENABLED=1/' /etc/default/coturn
sudo systemctl enable coturn
sudo systemctl start coturn
sudo systemctl status coturn
```

### 4. Test TURN Server

```bash
turnutils_uclient -v -u turnuser -w turnpassword yourdomain.com
```

## Nginx Configuration

The Nginx configuration is already included in `nginx.conf`. Ensure it's mounted correctly in docker-compose.yml.

### 1. Test Nginx Configuration

```bash
docker-compose -f docker-compose-telehealth.yml exec nginx nginx -t
```

### 2. Reload Nginx

```bash
docker-compose -f docker-compose-telehealth.yml exec nginx nginx -s reload
```

## Service Management

### 1. View Logs

```bash
# All services
docker-compose -f docker-compose-telehealth.yml logs -f

# Specific service
docker-compose -f docker-compose-telehealth.yml logs -f telehealth-signaling
docker-compose -f docker-compose-telehealth.yml logs -f openemr
```

### 2. Restart Services

```bash
# All services
docker-compose -f docker-compose-telehealth.yml restart

# Specific service
docker-compose -f dockercompose-telehealth.yml restart telehealth-signaling
```

### 3. Update Application

```bash
cd /opt/openemr
git pull
docker-compose -f docker-compose-telehealth.yml up -d --build
```

### 4. Backup

```bash
# Database backup
docker-compose -f docker-compose-telehealth.yml exec mysql mysqldump -u root -p openemr > backup_$(date +%Y%m%d).sql

# Files backup
tar -czf openemr_files_$(date +%Y%m%d).tar.gz interface/modules/custom/telehealth
```

### 5. Restore

```bash
# Restore database
docker-compose -f docker-compose-telehealth.yml exec -T mysql mysql -u root -p openemr < backup_20240101.sql

# Restore files
tar -xzf openemr_files_20240101.tar.gz
```

## Testing

### 1. Test OpenEMR Access

```bash
curl -I https://yourdomain.com
```

Expected: 200 OK response

### 2. Test Signaling Server

```bash
curl https://yourdomain.com/health
```

Expected: JSON response with health status

### 3. Test TURN Server

```bash
turnutils_uclient -v -u turnuser -w turnpassword yourdomain.com
```

Expected: Successful connection test

### 4. Test WebRTC

1. Log in to OpenEMR as admin
2. Create an appointment
3. Click "Launch Virtual Visit"
4. Verify video/audio works
5. Test patient access via waiting room URL

## Monitoring and Maintenance

### 1. System Monitoring

Install monitoring tools:

```bash
sudo apt install htop iotop nethogs -y
```

### 2. Docker Monitoring

```bash
docker stats
docker ps -a
```

### 3. Log Monitoring

```bash
# Application logs
docker-compose -f docker-compose-telehealth.yml logs --tail=100 -f

# System logs
sudo journalctl -f
sudo tail -f /var/log/syslog
```

### 4. Disk Space Monitoring

```bash
df -h
docker system df
docker system prune -a
```

### 5. Database Maintenance

```bash
# Optimize database
docker-compose -f docker-compose-telehealth.yml exec mysql mysql -u root -p -e "OPTIMIZE TABLE openemr.*"
```

### 6. Security Updates

```bash
sudo apt update && sudo apt upgrade -y
docker-compose -f docker-compose-telehealth.yml pull
docker-compose -f docker-compose-telehealth.yml up -d
```

### 7. Firewall Rules (UFW)

```bash
sudo ufw allow 22/tcp
sudo ufw allow 80/tcp
sudo ufw allow 443/tcp
sudo ufw allow 3478/tcp
sudo ufw allow 3478/udp
sudo ufw allow 5349/tcp
sudo ufw allow 5349/udp
sudo ufw allow 49152:65535/udp
sudo ufw enable
```

## Troubleshooting

### OpenEMR Not Accessible

1. Check container status:
```bash
docker-compose -f docker-compose-telehealth.yml ps
```

2. Check logs:
```bash
docker-compose -f docker-compose-telehealth.yml logs openemr
```

3. Check MySQL connection:
```bash
docker-compose -f docker-compose-telehealth.yml exec mysql mysql -u root -p
```

### Video Not Working

1. Check signaling server:
```bash
docker-compose -f docker-compose-telehealth.yml logs telehealth-signaling
```

2. Check TURN server:
```bash
sudo systemctl status coturn
```

3. Verify firewall rules allow TURN ports

### SSL Certificate Issues

1. Check certificate expiration:
```bash
sudo certbot certificates
```

2. Renew manually:
```bash
sudo certbot renew --force-renewal
```

3. Restart Nginx after renewal:
```bash
docker-compose -f docker-compose-telehealth.yml restart nginx
```

### Performance Issues

1. Check resource usage:
```bash
htop
docker stats
```

2. Check disk space:
```bash
df -h
docker system df
```

3. Increase instance size if needed

## Cost Optimization

### 1. Use Reserved Instances

- Purchase EC2 reserved instances for production
- Save up to 75% compared to on-demand pricing

### 2. Use S3 for File Storage

- Move static files to S3 with CloudFront CDN
- Reduce EC2 storage costs

### 3. Use CloudWatch Free Tier

- Enable basic monitoring
- Set up alarms for critical metrics

### 4. Schedule Stop/Start (for non-production)

```bash
# Stop at night (10 PM)
0 22 * * * root docker-compose -f /opt/openemr/docker-compose-telehealth.yml stop

# Start in morning (8 AM)
0 8 * * * root docker-compose -f /opt/openemr/docker-compose-telehealth.yml start
```

## Security Best Practices

1. **Regular Updates**: Keep OS and packages updated
2. **Strong Passwords**: Use complex passwords for all services
3. **SSH Security**: Disable password authentication, use keys only
4. **Firewall**: Configure security groups and UFW properly
5. **SSL/TLS**: Always use HTTPS in production
6. **Backup**: Regular database and file backups
7. **Monitoring**: Set up alerts for suspicious activity
8. **Access Control**: Limit SSH access to specific IPs
9. **Secrets Management**: Use AWS Secrets Manager or similar
10. **Audit Logs**: Enable CloudTrail for AWS API auditing

## Support

For issues or questions:
- OpenEMR Community: https://community.open-emr.org
- AWS Support: https://aws.amazon.com/support
- WebRTC Documentation: https://webrtc.org

## Appendix

### Useful Commands

```bash
# Check port usage
sudo netstat -tulpn

# Check processes
ps aux

# Check memory
free -h

# Check CPU
top

# Check disk I/O
iostat -x 1

# Check network
iftop

# Docker cleanup
docker system prune -a --volumes
```

### Configuration Files Locations

- Docker Compose: `/opt/openemr/docker-compose-telehealth.yml`
- Nginx Config: `/opt/openemr/nginx.conf`
- TURN Config: `/opt/openemr/coturn/turnserver.conf`
- SSL Certificates: `/opt/openemrssl/`
- Application Files: `/opt/openemr/interface/modules/custom/telehealth/`

---

Last Updated: 2026-06-11
Version: 1.0.0
