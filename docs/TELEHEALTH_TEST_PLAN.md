# WebRTC Telehealth Test Plan

Comprehensive test plan for OpenEMR WebRTC Telehealth MVP.

## Table of Contents

1. [Test Environment Setup](#test-environment-setup)
2. [Unit Testing](#unit-testing)
3. [Integration Testing](#integration-testing)
4. [End-to-End Testing](#end-to-end-testing)
5. [Performance Testing](#performance-testing)
6. [Security Testing](#security-testing)
7. [Browser Compatibility Testing](#browser-compatibility-testing)
8. [Mobile Testing](#mobile-testing)
9. [Network Conditions Testing](#network-conditions-testing)
10. [User Acceptance Testing](#user-acceptance-testing)

## Test Environment Setup

### Prerequisites

- OpenEMR instance deployed (local or production)
- Node.js signaling server running
- TURN server configured and accessible
- Test browsers: Chrome, Firefox, Safari, Edge
- Test devices: Desktop, tablet, mobile
- Network simulation tools (optional)

### Test Data

- Test user accounts (provider and patient)
- Test appointments created in OpenEMR
- Test video/audio devices (webcam, microphone)

## Unit Testing

### 1. TelehealthSessionService PHP Tests

Test file: `tests/Tests/Services/TelehealthSessionServiceTest.php`

```php
<?php
use PHPUnit\Framework\TestCase;
use OpenEMR\Services\TelehealthSessionService;

class TelehealthSessionServiceTest extends TestCase
{
    private $service;
    
    protected function setUp(): void
    {
        $this->service = new TelehealthSessionService();
    }
    
    public function testCreateSession()
    {
        $session = $this->service->createSession(1, 1, 1);
        $this->assertIsArray($session);
        $this->assertArrayHasKey('room_id', $session);
        $this->assertEquals('scheduled', $session['status']);
    }
    
    public function testGetSessionById()
    {
        $created = $this->service->createSession(1, 1, 1);
        $retrieved = $this->service->getSessionById($created['id']);
        $this->assertEquals($created['id'], $retrieved['id']);
    }
    
    public function testUpdateSessionStatus()
    {
        $session = $this->service->createSession(1, 1, 1);
        $result = $this->service->updateSessionStatus($session['id'], 'active');
        $this->assertTrue($result);
        
        $updated = $this->service->getSessionById($session['id']);
        $this->assertEquals('active', $updated['status']);
    }
    
    public function testGenerateToken()
    {
        $session = $this->service->createSession(1, 1, 1);
        $token = $this->service->generateToken($session['id'], 'provider');
        $this->assertIsString($token);
        $this->assertGreaterThan(32, strlen($token));
    }
    
    public function testValidateToken()
    {
        $session = $this->service->createSession(1, 1, 1);
        $token = $this->service->generateToken($session['id'], 'provider');
        
        $validated = $this->service->validateToken($token, 'provider');
        $this->assertIsArray($validated);
        $this->assertEquals($session['id'], $validated['id']);
    }
}
```

### 2. Signaling Server Tests

Test file: `telehealth-server/tests/signaling.test.js`

```javascript
const io = require('socket.io-client');
const { expect } = require('chai');

describe('Signaling Server', () => {
    let clientSocket;
    
    beforeEach((done) => {
        clientSocket = io('http://localhost:3001');
        clientSocket.on('connect', done);
    });
    
    afterEach(() => {
        clientSocket.disconnect();
    });
    
    it('should connect to server', (done) => {
        expect(clientSocket.connected).to.be.true;
        done();
    });
    
    it('should join room successfully', (done) => {
        clientSocket.emit('join-room', {
            roomId: 'test-room-123',
            role: 'provider',
            userId: 1,
            token: 'valid-token'
        });
        
        clientSocket.on('room-joined', (data) => {
            expect(data.roomId).to.equal('test-room-123');
            done();
        });
    });
    
    it('should handle WebRTC offers', (done) => {
        const offer = { type: 'offer', sdp: 'test-sdp' };
        clientSocket.emit('webrtc-offer', {
            roomId: 'test-room-123',
            targetSocketId: 'target-id',
            offer: offer
        });
        done();
    });
    
    it('should handle ICE candidates', (done) => {
        const candidate = { candidate: 'test-candidate', sdpMid: '0', sdpMLineIndex: 0 };
        clientSocket.emit('ice-candidate', {
            roomId: 'test-room-123',
            targetSocketId: 'target-id',
            candidate: candidate
        });
        done();
    });
});
```

### 3. API Endpoint Tests

Test file: `tests/API/TelehealthApiTest.php`

```php
<?php
use PHPUnit\Framework\TestCase;

class TelehealthApiTest extends TestCase
{
    private $baseUrl = 'http://localhost/interface/modules/custom/telehealth/api/telehealth_api.php';
    
    public function testCreateSession()
    {
        $data = [
            'appointment_id' => 1,
            'provider_id' => 1,
            'patient_id' => 1
        ];
        
        $response = $this->httpPost($this->baseUrl . '/session', $data);
        $this->assertEquals(200, $response['statusCode']);
        $this->assertArrayHasKey('id', json_decode($response['body'], true));
    }
    
    public function testGetSession()
    {
        $response = $this->httpGet($this->baseUrl . '/session/1');
        $this->assertEquals(200, $response['statusCode']);
        $data = json_decode($response['body'], true);
        $this->assertArrayHasKey('room_id', $data);
    }
    
    public function testGenerateToken()
    {
        $data = ['role' => 'provider'];
        $response = $this->httpPost($this->baseUrl . '/token/1', $data);
        $this->assertEquals(200, $response['statusCode']);
        $tokenData = json_decode($response['body'], true);
        $this->assertArrayHasKey('token', $tokenData);
    }
    
    private function httpGet($url)
    {
        // Implementation
    }
    
    private function httpPost($url, $data)
    {
        // Implementation
    }
}
```

## Integration Testing

### 1. Database Integration

**Test Case**: Verify database tables are created correctly

**Steps**:
1. Run SQL installation script
2. Verify tables exist:
   - `telehealth_sessions`
   - `telehealth_participants`
   - `telehealth_session_tokens`
3. Verify table structures match schema
4. Verify foreign key constraints

**Expected Result**: All tables created with correct structure

### 2. OpenEMR Integration

**Test Case**: Verify telehealth integration with appointment system

**Steps**:
1. Log in to OpenEMR as provider
2. Create new appointment
3. Verify telehealth session panel appears
4. Create telehealth session
5. Verify session data stored correctly

**Expected Result**: Telehealth session created and linked to appointment

### 3. Signaling Server Integration

**Test Case**: Verify signaling server communicates with OpenEMR

**Steps**:
1. Start signaling server
2. Create telehealth session in OpenEMR
3. Verify server receives session creation event
4. Verify room is created in signaling server
5. Verify token validation works

**Expected Result**: Signaling server processes events correctly

## End-to-End Testing

### 1. Provider Joins Session

**Test Case**: Provider successfully joins telehealth session

**Steps**:
1. Log in to OpenEMR as provider
2. Navigate to appointment with telehealth session
3. Click "Launch Virtual Visit" button
4. Verify video interface loads
5. Verify camera permission requested
6. Verify local video displays
7. Verify connection status shows "connected"

**Expected Result**: Provider can see themselves in video interface

### 2. Patient Joins Session

**Test Case**: Patient successfully joins via waiting room

**Steps**:
1. Get patient join URL from appointment
2. Open URL in browser (no login required)
3. Verify waiting room loads
4. Verify waiting for provider message
5. Wait for provider to admit
6. Verify redirect to video interface
7. Verify video/audio works

**Expected Result**: Patient can join and participate in video call

### 3. Video Call Between Provider and Patient

**Test Case**: Full video call functionality

**Steps**:
1. Provider launches virtual visit
2. Patient joins via waiting room
3. Both participants see each other's video
4. Both participants hear each other's audio
5. Test mute/unmute functionality
6. Test camera on/off functionality
7. Test screen sharing (if enabled)
8. Test chat functionality
9. End call from provider side
10. Verify session marked as ended

**Expected Result**: Complete video call works as expected

### 4. Session Status Updates

**Test Case**: Verify session status updates correctly

**Steps**:
1. Create telehealth session
2. Verify status = "scheduled"
3. Provider joins → verify status = "waiting"
4. Patient joins → verify status = "active"
5. Provider ends call → verify status = "ended"

**Expected Result**: Session status transitions correctly

## Performance Testing

### 1. Signaling Server Performance

**Test Case**: Handle multiple concurrent connections

**Steps**:
1. Use load testing tool (e.g., Artillery)
2. Simulate 50 concurrent users
3. Monitor server resources
4. Measure response times
5. Check for connection errors

**Expected Result**: Server handles 50+ concurrent users with <100ms response time

**Artillery Config**:
```yaml
config:
  target: "http://localhost:3001"
  phases:
    - duration: 60
      arrivalRate: 10
scenarios:
  - name: "Connect to signaling server"
    engine: socketio
    flow:
      - connect: {}
      - emit:
          channel: "join-room"
          data:
            roomId: "test-room"
            role: "provider"
            userId: 1
            token: "test-token"
      - think: 10
```

### 2. Video Quality Testing

**Test Case**: Verify video quality under various conditions

**Steps**:
1. Test with different resolutions:
   - 720p (1280x720)
   - 1080p (1920x1080)
   - VGA (640x480)
2. Measure bandwidth usage
3. Check for frame drops
4. Verify audio synchronization

**Expected Result**: Acceptable video quality at 720p with ~2Mbps bandwidth

### 3. Database Performance

**Test Case**: Verify database handles telehealth operations

**Steps**:
1. Create 100 concurrent sessions
2. Update session statuses
3. Generate and validate tokens
4. Query session data
5. Measure query execution times

**Expected Result**: All database operations complete within acceptable time limits

## Security Testing

### 1. Authentication Testing

**Test Case**: Verify only authorized users can access sessions

**Steps**:
1. Try to access session without authentication
2. Try to access session with invalid token
3. Try to access session with expired token
4. Try to access other users' sessions

**Expected Result**: All unauthorized access attempts are blocked

### 2. Input Validation Testing

**Test Case**: Verify input sanitization

**Steps**:
1. Try SQL injection in session creation
2. Try XSS in chat messages
3. Try path traversal in file uploads
4. Try malicious WebSocket messages

**Expected Result**: All malicious inputs are sanitized or rejected

### 3. Token Security Testing

**Test Case**: Verify token security

**Steps**:
1. Generate token for session
2. Validate token works correctly
3. Verify token is single-use
4. Verify token expiration
5. Verify token cannot be reused

**Expected Result**: Tokens are secure and work as expected

### 4. HTTPS Enforcement Testing

**Test Case**: Verify HTTPS is enforced

**Steps**:
1. Try to access via HTTP
2. Verify redirect to HTTPS
3. Verify SSL/TLS configuration
4. Check certificate validity

**Expected Result**: All traffic uses HTTPS with valid SSL certificate

## Browser Compatibility Testing

### Test Matrix

| Browser | Version | Video | Audio | Screen Share | Chat |
|---------|---------|-------|-------|--------------|------|
| Chrome | 120+ | ✓ | ✓ | ✓ | ✓ |
| Firefox | 120+ | ✓ | ✓ | ✓ | ✓ |
| Safari | 17+ | ✓ | ✓ | ✓ | ✓ |
| Edge | 120+ | ✓ | ✓ | ✓ | ✓ |
| Opera | 105+ | ✓ | ✓ | ✓ | ✓ |

### Test Cases

#### Chrome Testing
1. Test latest version
2. Test one version behind
3. Test on Windows, macOS, Linux
4. Verify all features work

#### Firefox Testing
1. Test latest version
2. Test ESR version
3. Verify WebRTC compatibility
4. Test add-ons don't interfere

#### Safari Testing
1. Test on macOS
2. Test on iOS
3. Verify permissions model
4. Test mobile-specific behaviors

#### Edge Testing
1. Test Chromium-based Edge
2. Test on Windows 10/11
3. Verify all features work

## Mobile Testing

### iOS Testing

**Devices**: iPhone 12, iPhone 14, iPad Pro

**Test Cases**:
1. Video quality on mobile
2. Audio quality on mobile
3. Touch interactions
4. Screen orientation changes
5. Background handling
6. Low battery handling

### Android Testing

**Devices**: Samsung Galaxy S23, Google Pixel 7

**Test Cases**:
1. Video quality on mobile
2. Audio quality on mobile
3. Chrome browser compatibility
4. Firefox browser compatibility
5. Permission handling
6. Network switching (WiFi to 4G)

## Network Conditions Testing

### Low Bandwidth Testing

**Test Case**: Video call works on slow connections

**Steps**:
1. Use Chrome DevTools to simulate 3G
2. Start video call
3. Verify video degrades gracefully
4. Verify audio remains clear
5. Verify connection remains stable

**Expected Result**: Video call works acceptably on 3G connection

### Network Interruption Testing

**Test Case**: Handle network interruptions

**Steps**:
1. Start video call
2. Disconnect network
3. Verify reconnection attempt
4. Reconnect network
5. Verify session restores

**Expected Result**: Session recovers from network interruption

### Latency Testing

**Test Case**: Verify acceptable latency

**Steps**:
1. Measure audio latency
2. Measure video latency
3. Verify lip-sync
4. Test with various network conditions

**Expected Result**: Latency < 300ms for acceptable experience

## User Acceptance Testing

### Provider User Stories

**Story 1**: As a provider, I want to launch a virtual visit for an appointment

**Acceptance Criteria**:
- [ ] Launch button appears on appointment page
- [ ] Button only appears for saved appointments
- [ ] Clicking button opens video interface
- [ ] Video interface requests camera/mic permissions
- [ ] Provider can see themselves in local video

**Story 2**: As a provider, I want to invite a patient to the session

**Acceptance Criteria**:
- [ ] Patient join URL is generated
- [ ] URL can be copied to clipboard
- [ ] URL is secure (contains token)
- [ ] Patient can use URL to join

**Story 3**: As a provider, I want to control video/audio during call

**Acceptance Criteria**:
- [ ] Can mute/unmute microphone
- [ ] Can turn camera on/off
- [ ] Can share screen
- [ ] Can end call
- [ ] Can send chat messages

### Patient User Stories

**Story 1**: As a patient, I want to join a virtual visit easily

**Acceptance Criteria**:
- [ ] Can join via URL without logging in
- [ ] URL is easy to use (clickable link)
- [ ] Waiting room shows I'm waiting
- [ ] Automatically joins when provider admits me
- [ ] Video interface is intuitive

**Story 2**: As a patient, I want to participate in video call

**Acceptance Criteria**:
- [ ] Can see provider
- [ ] Can hear provider
- [ ] Can be seen by provider
- [ ] Can be heard by provider
- [ ] Can control my video/audio
- [ ] Can end call

## Test Execution

### Test Schedule

| Phase | Duration | Tests |
|-------|----------|-------|
| Unit Testing | 1 week | 15 tests |
| Integration Testing | 1 week | 10 tests |
| E2E Testing | 2 weeks | 20 tests |
| Performance Testing | 1 week | 5 tests |
| Security Testing | 1 week | 10 tests |
| UAT | 2 weeks | 15 scenarios |

### Test Environment

- Development: Local Docker setup
- Staging: AWS EC2 test instance
- Production: AWS EC2 production instance

### Test Reporting

- Daily test execution reports
- Bug tracking in GitHub Issues
- Weekly progress meetings
- Final test summary document

## Automated Testing

### CI/CD Integration

```yaml
# .github/workflows/telehealth-tests.yml
name: Telehealth Tests

on: [push, pull_request]

jobs:
  php-tests:
    runs-on: ubuntu-latest
    steps:
      - uses: actions/checkout@v2
      - name: Run PHP tests
        run: composer test
        working-directory: ./src/Services

  js-tests:
    runs-on: ubuntu-latest
    steps:
      - uses: actions/checkout@v2
      - name: Run JS tests
        run: npm test
        working-directory: ./telehealth-server

  integration-tests:
    runs-on: ubuntu-latest
    services:
      mysql:
        image: mysql:8.0
        env:
          MYSQL_ROOT_PASSWORD: root
          MYSQL_DATABASE: test
    steps:
      - uses: actions/checkout@v2
      - name: Run integration tests
        run: docker-compose -f docker-compose-telehealth.yml up -d && npm run test:integration
```

## Bug Reporting

### Bug Template

```markdown
**Title**: [Brief description]

**Environment**:
- OpenEMR Version:
- Browser:
- OS:
- Network:

**Steps to Reproduce**:
1.
2.
3.

**Expected Result**:
[What should happen]

**Actual Result**:
[What actually happens]

**Screenshots/Videos**:
[If applicable]

**Additional Information**:
[Console logs, error messages, etc.]
```

## Sign-Off

- [ ] All unit tests pass
- [ ] All integration tests pass
- [ ] All E2E tests pass
- [ ] Performance tests meet requirements
- [ ] Security tests pass
- [ ] Browser compatibility verified
- [ ] Mobile testing complete
- [ ] User acceptance criteria met
- [ ] Documentation updated
- [ ] Known issues documented

---

Test Plan Version: 1.0
Last Updated: 2026-06-11
Test Lead: [Your Name]
