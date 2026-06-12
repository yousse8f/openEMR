<?php

declare(strict_types=1);

/**
 * OpenEMR Telehealth Video Interface
 *
 * Main video consultation interface for WebRTC telehealth
 *
 * @package   OpenEMR Modules
 * @link      https://www.open-emr.org
 * @license   https://github.com/openemr/openemr/blob/master/LICENSE GNU General Public License 3
 */

$sessionAllowWrite = true;
require_once(__DIR__ . '/../../globals.php');
require_once(__DIR__ . '/../../../../src/Services/TelehealthSessionService.php');

use OpenEMR\Common\Acl\AclMain;
use OpenEMR\Common\Acl\AccessDeniedHelper;
use OpenEMR\Common\Session\SessionWrapperFactory;
use OpenEMR\Services\TelehealthSessionService;
use OpenEMR\Core\Header;

// Get parameters
$roomId = $_GET['room_id'] ?? null;
$token = $_GET['token'] ?? null;
$appointmentId = $_GET['appointment_id'] ?? null;

$session = SessionWrapperFactory::getInstance()->getActiveSession();
$telehealthService = new TelehealthSessionService();

// Validate session and token
$sessionData = null;
$userRole = null;
$errorMessage = null;

if ($token && $roomId) {
    // Token-based access (for patients)
    $sessionData = $telehealthService->getSessionByRoomId($roomId);
    if (!$sessionData) {
        $errorMessage = 'Invalid room ID';
    } else {
        // Validate token
        $role = $_GET['role'] ?? 'patient';
        $validatedData = $telehealthService->validateToken($token, $role);
        if (!$validatedData) {
            $errorMessage = 'Invalid or expired token';
        } else {
            $sessionData = $validatedData;
            $userRole = $role;
        }
    }
} elseif ($appointmentId) {
    // Provider access via appointment
    if (!AclMain::aclCheckCore('patients', 'appt', '', ['write', 'wsome'])) {
        AccessDeniedHelper::denyWithTemplate("ACL check failed for telehealth", xl("Telehealth Access"));
    }
    
    $sessionData = $telehealthService->getSessionByAppointmentId((int)$appointmentId);
    if (!$sessionData) {
        // Create new session
        $userId = $_SESSION['authUserID'];
        // Get patient ID from appointment
        $sql = "SELECT pc_pid FROM openemr_postcalendar_events WHERE pc_eid = ?";
        $result = QueryUtils::sqlStatement($sql, [$appointmentId]);
        $appt = QueryUtils::fetchArray($result);
        
        if ($appt) {
            $sessionData = $telehealthService->createSession(
                (int)$appointmentId,
                (int)$userId,
                (int)$appt['pc_pid']
            );
            $userRole = 'provider';
        } else {
            $errorMessage = 'Appointment not found';
        }
    } else {
        $userRole = 'provider';
    }
} else {
    $errorMessage = 'Missing required parameters';
}

// Get participant info
$providerName = '';
$patientName = '';
$appointmentTime = '';

if ($sessionData) {
    // Get provider name
    $sql = "SELECT fname, lname FROM users WHERE id = ?";
    $result = QueryUtils::sqlStatement($sql, [$sessionData['provider_id']]);
    $provider = QueryUtils::fetchArray($result);
    if ($provider) {
        $providerName = $provider['fname'] . ' ' . $provider['lname'];
    }
    
    // Get patient name
    $sql = "SELECT fname, lname FROM patient_data WHERE pid = ?";
    $result = QueryUtils::sqlStatement($sql, [$sessionData['patient_id']]);
    $patient = QueryUtils::fetchArray($result);
    if ($patient) {
        $patientName = $patient['fname'] . ' ' . $patient['lname'];
    }
    
    // Get appointment time
    $sql = "SELECT pc_eventDate, pc_startTime FROM openemr_postcalendar_events WHERE pc_eid = ?";
    $result = QueryUtils::sqlStatement($sql, [$sessionData['appointment_id']]);
    $appt = QueryUtils::fetchArray($result);
    if ($appt) {
        $appointmentTime = $appt['pc_eventDate'] . ' ' . $appt['pc_startTime'];
    }
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Telehealth Video Consultation</title>
    <?php Header::setupHeader(['common']); ?>
    <link rel="stylesheet" href="<?php echo $webroot ?>/interface/modules/custom/telehealth/telehealth.css">
</head>
<body>
    <?php if ($errorMessage): ?>
        <div class="telehealth-error">
            <div class="error-container">
                <h2><?php echo xlt('Access Error'); ?></h2>
                <p><?php echo xlt($errorMessage); ?></p>
                <a href="<?php echo $webroot ?>/" class="btn btn-primary"><?php echo xlt('Return to OpenEMR'); ?></a>
            </div>
        </div>
    <?php else: ?>
        <div class="telehealth-container">
            <!-- Header -->
            <div class="telehealth-header">
                <div class="header-info">
                    <h1><?php echo xlt('Telehealth Consultation'); ?></h1>
                    <div class="session-info">
                        <div class="info-item">
                            <span class="label"><?php echo xlt('Provider'); ?>:</span>
                            <span class="value"><?php echo text($providerName); ?></span>
                        </div>
                        <div class="info-item">
                            <span class="label"><?php echo xlt('Patient'); ?>:</span>
                            <span class="value"><?php echo text($patientName); ?></span>
                        </div>
                        <div class="info-item">
                            <span class="label"><?php echo xlt('Appointment Time'); ?>:</span>
                            <span class="value"><?php echo text($appointmentTime); ?></span>
                        </div>
                    </div>
                </div>
                <div class="header-status">
                    <span class="status-indicator" id="connectionStatus">
                        <span class="status-dot"></span>
                        <span class="status-text"><?php echo xlt('Connecting...'); ?></span>
                    </span>
                </div>
            </div>

            <!-- Waiting Room -->
            <div class="waiting-room" id="waitingRoom">
                <div class="waiting-content">
                    <div class="waiting-icon">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <circle cx="12" cy="12" r="10"></circle>
                            <polyline points="12 6 12 12 16 14"></polyline>
                        </svg>
                    </div>
                    <h2><?php echo xlt('Waiting Room'); ?></h2>
                    <p id="waitingMessage"><?php echo xlt('Please wait while the other participant joins...'); ?></p>
                    <div class="waiting-participants" id="waitingParticipants"></div>
                </div>
            </div>

            <!-- Video Area -->
            <div class="video-container" id="videoContainer" style="display: none;">
                <div class="video-grid">
                    <!-- Remote Video -->
                    <div class="video-wrapper remote-video">
                        <video id="remoteVideo" autoplay playsinline></video>
                        <div class="video-label">
                            <span id="remoteLabel"><?php echo $userRole === 'provider' ? xlt('Patient') : xlt('Provider'); ?></span>
                        </div>
                        <div class="video-status" id="remoteVideoStatus">
                            <?php echo xlt('Disconnected'); ?>
                        </div>
                    </div>
                    
                    <!-- Local Video -->
                    <div class="video-wrapper local-video">
                        <video id="localVideo" autoplay playsinline muted></video>
                        <div class="video-label">
                            <span id="localLabel"><?php echo $userRole === 'provider' ? xlt('You (Provider)') : xlt('You (Patient)'); ?></span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Controls -->
            <div class="telehealth-controls" id="controls">
                <button class="control-btn" id="toggleMic" title="<?php echo xlt('Toggle Microphone'); ?>">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M12 1a3 3 0 0 0-3 3v8a3 3 0 0 0 6 0V4a3 3 0 0 0-3-3z"></path>
                        <path d="M19 10v2a7 7 0 0 1-14 0v-2"></path>
                        <line x1="12" y1="19" x2="12" y2="23"></line>
                        <line x1="8" y1="23" x2="16" y2="23"></line>
                    </svg>
                </button>
                
                <button class="control-btn" id="toggleCamera" title="<?php echo xlt('Toggle Camera'); ?>">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M23 7l-7 5 7 5V7z"></path>
                        <rect x="1" y="5" width="15" height="14" rx="2" ry="2"></rect>
                    </svg>
                </button>
                
                <button class="control-btn btn-danger" id="endCall" title="<?php echo xlt('End Call'); ?>">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M10.68 13.31a16 16 0 0 0 3.41 2.6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7 2 2 0 0 1 1.72 2v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.42 19.42 0 0 1-3.33-2.67m-2.67-3.34a19.79 19.79 0 0 1-3.07-8.63A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91"></path>
                        <line x1="23" y1="1" x2="1" y2="23"></line>
                    </svg>
                </button>
                
                <button class="control-btn" id="toggleScreen" title="<?php echo xlt('Share Screen'); ?>">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <rect x="2" y="3" width="20" height="14" rx="2" ry="2"></rect>
                        <line x1="8" y1="21" x2="16" y2="21"></line>
                        <line x1="12" y1="17" x2="12" y2="21"></line>
                    </svg>
                </button>
            </div>

            <!-- Chat Panel (Optional) -->
            <div class="chat-panel" id="chatPanel">
                <div class="chat-header">
                    <h3><?php echo xlt('Chat'); ?></h3>
                    <button class="close-chat" id="closeChat">×</button>
                </div>
                <div class="chat-messages" id="chatMessages"></div>
                <div class="chat-input">
                    <input type="text" id="chatInput" placeholder="<?php echo xlt('Type a message...'); ?>">
                    <button id="sendChat"><?php echo xlt('Send'); ?></button>
                </div>
            </div>
        </div>

        <!-- Hidden data for JavaScript -->
        <script>
            window.telehealthConfig = {
                roomId: '<?php echo js_escape($sessionData['room_id'] ?? ''); ?>',
                sessionId: '<?php echo js_escape($sessionData['id'] ?? ''); ?>',
                role: '<?php echo js_escape($userRole); ?>',
                signalingUrl: '<?php echo js_escape($GLOBALS['signaling_server_url'] ?? 'http://localhost:3001'); ?>',
                token: '<?php echo js_escape($token ?? ''); ?>',
                turnServer: {
                    url: '<?php echo js_escape($GLOBALS['turn_server_url'] ?? ''); ?>',
                    username: '<?php echo js_escape($GLOBALS['turn_username'] ?? ''); ?>',
                    credential: '<?php echo js_escape($GLOBALS['turn_credential'] ?? ''); ?>'
                }
            };
        </script>
        <script src="<?php echo $webroot ?>/interface/modules/custom/telehealth/telehealth.js"></script>
    <?php endif; ?>
</body>
</html>
