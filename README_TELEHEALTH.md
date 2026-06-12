# OpenEMR WebRTC Telehealth MVP

Complete 1-to-1 WebRTC Telehealth solution fully integrated with OpenEMR.

## Overview

This project implements a production-ready WebRTC telehealth system for OpenEMR, enabling secure video consultations between healthcare providers and patients. The system includes:

- **WebRTC Video Conferencing**: Real-time video and audio communication
- **Signaling Server**: Node.js/Socket.io-based signaling for WebRTC
- **TURN/STUN Support**: NAT traversal for reliable connections
- **Patient Waiting Room**: Secure patient admission workflow
- **OpenEMR Integration**: Seamless integration with appointment system
- **Token-Based Security**: Secure access control with time-limited tokens
- **Docker Deployment**: Containerized deployment for easy setup
- **AWS Ready**: Complete AWS deployment guide

## Features

### Provider Features
- Launch virtual visits directly from appointment page
- Generate secure patient join URLs
- Admit patients from waiting room
- Control video/audio during consultation
- Screen sharing capability
- In-call text chat
- Session status tracking
- Multi-provider support (extensible)

### Patient Features
- Join via secure URL without login
- Professional waiting room experience
- Automatic admission when provider ready
- Intuitive video interface
- Mobile-friendly design
- Screen sharing support
- Text messaging

### Technical Features
- WebRTC 1.0 compliant
- Socket.io signaling
- STUN/TURN server support
- HTTPS enforcement
- Token-based authentication
- Session expiration
- Connection recovery
- Ice candidate handling
- Cross-browser compatibility
- Mobile responsive

## Architecture

```
┌─────────────────────────────────────────────────────────────┐
│                         Client Layer                         │
├─────────────────┬─────────────────┬───────────────────────────┤
│  Provider Browser│  Patient Browser│   Mobile Applications     │
│  (Chrome/Firefox)│  (Chrome/Firefox)│   (iOS/Android)          │
└────────┬────────┴────────┬────────┴────────────┬──────────────┘
         │                 │                     │
         └─────────────────┴─────────────────────┘
                           │
                    HTTPS/WSS
                           │
┌─────────────────────────────────────────────────────────────┐
│                      Presentation Layer                       │
├─────────────────────────────────────────────────────────────┤
│  Nginx Reverse Proxy (SSL Termination, WebSocket Support)    │
└─────────────────────────────────────────────────────────────┘
                           │
┌──────────────────────────┬──────────────────────────────────┐
│  Application Layer        │  Signaling Layer                │
├──────────────────────────┼──────────────────────────────────┤
│  OpenEMR (PHP)           │  Node.js Signaling Server       │
│  - Telehealth Service    │  - Socket.io Rooms              │
│  - REST API              │  - WebRTC Offer/Answer          │
│  - Session Management    │  - ICE Candidate Exchange       │
└─────────────┬────────────┴──────────────────────────────────┘
              │
┌─────────────┴───────────────────────────────────────────────┐
│                    Data Layer                                 │
├─────────────────────────────────────────────────────────────┤
│  MySQL Database                                               │
│  - telehealth_sessions                                      │
│  - telehealth_participants                                   │
│  - telehealth_session_tokens                                 │
└─────────────────────────────────────────────────────────────┘
                           │
┌─────────────────────────────────────────────────────────────┐
│                 Infrastructure Layer                           │
├─────────────────────────────────────────────────────────────┤
│  TURN/STUN Server (Coturn)                                  │
│  - NAT Traversal                                             │
│  - Relay Services                                            │
│  - TLS Support                                               │
└─────────────────────────────────────────────────────────────┘
```

## Technology Stack

### Backend
- **PHP 8.2+**: OpenEMR integration
- **MySQL 8.0+**: Session data storage
- **Node.js 18+**: Signaling server
- **Socket.io 4+**: Real-time communication
- **Express.js**: Web server framework

### Frontend
- **Vanilla JavaScript**: WebRTC client
- **WebRTC API**: Video/audio communication
- **CSS3**: Responsive styling
- **HTML5**: Modern web standards

### Infrastructure
- **Docker**: Containerization
- **Docker Compose**: Orchestration
- **Nginx**: Reverse proxy
- **Coturn**: TURN/STUN server
- **Certbot**: SSL certificate management

## Quick Start

### Local Development

1. **Prerequisites**
   ```bash
   - OpenEMR installed
   - Node.js 18+
   - MySQL 8.0+
   - PHP 8.2+
   ```

2. **Install Database Tables**
   ```bash
   mysql -u root -p openemr < interface/modules/custom_modules/oe-module-webrtc-telehealth/sql/install.sql
   ```

3. **Install Signaling Server**
   ```bash
   cd telehealth-server
   npm install
   cp .env.example .env
   npm start
   ```

4. **Test**
   - Open OpenEMR
   - Create appointment
   - Click "Launch Virtual Visit"

### Docker Deployment

1. **Start Services**
   ```bash
   docker-compose -f docker-compose-telehealth.yml up -d
   ```

2. **Configure SSL**
   ```bash
   sudo certbot certonly --nginx -d yourdomain.com
   sudo cp /etc/letsencrypt/live/yourdomain.com/*.pem ssl/
   docker-compose -f docker-compose-telehealth.yml restart nginx
   ```

3. **Access**
   - OpenEMR: https://yourdomain.com
   - Signaling: https://yourdomain.com/health

### AWS Deployment

See complete guide: [docs/AWS_DEPLOYMENT_GUIDE.md](docs/AWS_DEPLOYMENT_GUIDE.md)

## Documentation

- [Installation Guide](docs/TELEHEALTH_INSTALLATION.md) - Complete setup instructions
- [AWS Deployment Guide](docs/AWS_DEPLOYMENT_GUIDE.md) - AWS EC2 deployment
- [Test Plan](docs/TELEHEALTH_TEST_PLAN.md) - Comprehensive testing strategy
- [OpenEMR Documentation](https://www.open-emr.org/wiki/index.php/OpenEMR_Documentation)

## File Structure

```
openemr/
├── interface/modules/custom/telehealth/          # Telehealth frontend
│   ├── api/telehealth_api.php                   # REST API
│   ├── telehealth.php                          # Video interface
│   ├── telehealth.js                           # WebRTC client
│   ├── telehealth.css                          # Styling
│   ├── telehealth_integration.php               # Integration helper
│   ├── telehealth_integration.js                # Integration JS
│   ├── index.php                               # Router
│   └── waiting_room.php                        # Waiting room
├── src/Services/TelehealthSessionService.php    # Session management
├── interface/modules/custom_modules/oe-module-webrtc-telehealth/
│   └── sql/install.sql                         # Database schema
├── telehealth-server/                          # Signaling server
│   ├── server.js                               # Main server
│   ├── package.json                            # Dependencies
│   ├── Dockerfile                              # Container build
│   └── .env.example                            # Environment template
├── coturn/turnserver.conf                      # TURN server config
├── docker-compose-telehealth.yml               # Docker orchestration
└── nginx.conf                                  # Reverse proxy config
```

## Configuration

### Environment Variables

```env
# Server Configuration
NODE_ENV=production
PORT=3001

# CORS Configuration
ALLOWED_ORIGINS=https://yourdomain.com

# OpenEMR Backend
OPENEMR_URL=https://yourdomain.com

# TURN/STUN Server
TURN_SERVER_URL=turn:yourdomain.com:3478
TURN_USERNAME=turnuser
TURN_CREDENTIAL=secure_password
STUN_SERVER_URL=stun:yourdomain.com:3478

# Database
MYSQL_ROOT_PASSWORD=secure_password
MYSQL_USER=openemr
MYSQL_PASSWORD=secure_password
MYSQL_DATABASE=openemr
```

### OpenEMR Globals

Add to OpenEMR global settings:

```php
$GLOBALS['signaling_server_url'] = 'https://yourdomain.com';
$GLOBALS['turn_server_url'] = 'turn:yourdomain.com:3478';
$GLOBALS['turn_username'] = 'turnuser';
$GLOBALS['turn_credential'] = 'secure_password';
```

## API Endpoints

### Sessions
- `POST /api/session` - Create telehealth session
- `GET /api/session/:id` - Get session by ID
- `GET /api/appointment/:id` - Get session by appointment
- `GET /api/room/:id` - Get session by room ID
- `PUT /api/session/:id` - Update session status

### Tokens
- `POST /api/token/:id` - Generate access token
- `POST /api/join` - Join session with token

### Participants
- `GET /api/participants/:id` - Get session participants
- `PUT /api/heartbeat` - Update participant heartbeat
- `PUT /api/connection` - Update connection status
- `DELETE /api/leave` - Leave session

## Socket.io Events

### Client → Server
- `join-room` - Join a telehealth room
- `webrtc-offer` - Send WebRTC offer
- `webrtc-answer` - Send WebRTC answer
- `ice-candidate` - Send ICE candidate
- `connection-state` - Update connection state
- `chat-message` - Send chat message
- `screen-share-start` - Start screen sharing
- `screen-share-stop` - Stop screen sharing

### Server → Client
- `room-joined` - Room joined successfully
- `participant-joined` - New participant joined
- `participant-left` - Participant left
- `webrtc-offer` - Receive WebRTC offer
- `webrtc-answer` - Receive WebRTC answer
- `ice-candidate` - Receive ICE candidate
- `connection-state` - Connection state update
- `chat-message` - Receive chat message
- `screen-share-start` - Screen share started
- `screen-share-stop` - Screen share stopped
- `error` - Error message

## Security Features

- **HTTPS Enforcement**: All traffic encrypted
- **Token-Based Authentication**: Time-limited access tokens
- **Session Expiration**: Automatic session timeout
- **Input Sanitization**: All inputs validated and sanitized
- **SQL Injection Protection**: Parameterized queries
- **XSS Protection**: Output encoding
- **CORS Configuration**: Controlled cross-origin access
- **Role-Based Access**: Provider/patient roles enforced

## Performance Considerations

- **Connection Limits**: Configurable max connections
- **Session Cleanup**: Automatic inactive session removal
- **Database Indexing**: Optimized queries
- **Asset Minification**: Reduced file sizes
- **Caching Strategy**: Browser and server caching
- **Load Balancing**: Ready for horizontal scaling
- **Monitoring**: Health checks and logging

## Browser Support

- **Chrome**: 120+ (recommended)
- **Firefox**: 120+ (recommended)
- **Safari**: 17+ (limited WebRTC support)
- **Edge**: 120+ (Chromium-based)
- **Opera**: 105+ (Chromium-based)

## Mobile Support

- **iOS**: Safari 17+, Chrome mobile
- **Android**: Chrome, Firefox
- **Responsive Design**: Mobile-first approach
- **Touch Optimization**: Large touch targets
- **Orientation Support**: Portrait/landscape

## Troubleshooting

### Common Issues

1. **Video Not Working**
   - Check browser permissions
   - Verify signaling server is running
   - Test TURN server connectivity
   - Check network firewall settings

2. **Cannot Join Room**
   - Verify token is valid
   - Check token expiration
   - Verify session exists in database
   - Check signaling server logs

3. **Poor Video Quality**
   - Check bandwidth availability
   - Verify TURN server performance
   - Reduce video resolution
   - Check for network congestion

### Debug Mode

Enable debug logging:

```env
LOG_LEVEL=debug
```

Check logs:
```bash
# Signaling server
docker-compose logs -f telehealth-signaling

# OpenEMR
docker-compose logs -f openemr

# Nginx
docker-compose logs -f nginx
```

## Testing

Run test suite:

```bash
# Unit tests
composer test

# Integration tests
npm test

# E2E tests
npm run test:e2e
```

See [Test Plan](docs/TELEHEALTH_TEST_PLAN.md) for complete testing strategy.

## Backup and Recovery

### Database Backup
```bash
docker-compose exec mysql mysqldump -u root -p openemr > backup.sql
```

### File Backup
```bash
tar -czf telehealth_backup.tar.gz \
  interface/modules/custom/telehealth \
  src/Services/TelehealthSessionService.php
```

### Restore
```bash
docker-compose exec -T mysql mysql -u root -p openemr < backup.sql
tar -xzf telehealth_backup.tar.gz
```

## Monitoring

### Health Check
```bash
curl https://yourdomain.com/health
```

### Metrics
- Active sessions
- Connected clients
- Room occupancy
- Connection duration
- Error rates

## Contributing

Contributions are welcome! Please:

1. Fork the repository
2. Create a feature branch
3. Make your changes
4. Add tests
5. Submit a pull request

## License

This project is licensed under the GPL v3 License, same as OpenEMR.

## Support

- **OpenEMR Community**: https://community.open-emr.org
- **GitHub Issues**: https://github.com/openemr/openemr/issues
- **Documentation**: https://www.open-emr.org/wiki
- **Email**: support@open-emr.org

## Acknowledgments

- OpenEMR Community
- WebRTC Working Group
- Socket.io Team
- Coturn Contributors
- Healthcare IT Professionals

## Version History

### Version 1.0.0 (2026-06-11)
- Initial MVP release
- 1-to-1 video consultations
- Patient waiting room
- Token-based security
- Docker deployment
- AWS deployment guide
- Complete documentation

## Roadmap

### Phase 2 (Future)
- Group consultations (multi-party)
- Recording and archiving
- Integration with EHR data
- Appointment reminders
- SMS notifications
- Patient portal integration

### Phase 3 (Future)
- AI-powered transcription
- Real-time translation
- Medical device integration
- API for third-party integrations
- Advanced analytics
- Mobile apps (iOS/Android)

## Contact

- **Project Lead**: OpenEMR Development Team
- **Email**: dev@open-emr.org
- **Website**: https://www.open-emr.org
- **GitHub**: https://github.com/openemr/openemr

---

**Built with ❤️ for the OpenEMR Community**
