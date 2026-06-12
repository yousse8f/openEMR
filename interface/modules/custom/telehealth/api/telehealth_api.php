<?php

declare(strict_types=1);

/**
 * OpenEMR Telehealth API Controller
 *
 * Handles REST API endpoints for telehealth session management
 *
 * @package   OpenEMR Modules
 * @link      https://www.open-emr.org
 * @license   https://github.com/openemr/openemr/blob/master/LICENSE GNU General Public License 3
 */

$sessionAllowWrite = true;
require_once(__DIR__ . '/../../../../globals.php');
require_once(__DIR__ . '/../../../../src/Services/TelehealthSessionService.php');

use OpenEMR\Common\Acl\AclMain;
use OpenEMR\Common\Acl\AccessDeniedHelper;
use OpenEMR\Common\Database\QueryUtils;
use OpenEMR\Common\Logging\SystemLogger;
use OpenEMR\Common\Session\SessionWrapperFactory;
use OpenEMR\Services\TelehealthSessionService;
use OpenEMR\Core\Header;

header('Content-Type: application/json');

// Get the request method
$method = $_SERVER['REQUEST_METHOD'];
$requestUri = $_SERVER['REQUEST_URI'];
$path = parse_url($requestUri, PHP_URL_PATH);

// Extract path parts
$pathParts = explode('/', trim($path, '/'));
$apiIndex = array_search('telehealth_api.php', $pathParts);
if ($apiIndex === false) {
    http_response_code(404);
    echo json_encode(['error' => 'API endpoint not found']);
    exit;
}

$action = $pathParts[$apiIndex + 1] ?? '';
$param = $pathParts[$apiIndex + 2] ?? null;

$session = SessionWrapperFactory::getInstance()->getActiveSession();
$telehealthService = new TelehealthSessionService();
$logger = new SystemLogger();

try {
    switch ($method) {
        case 'GET':
            handleGet($action, $param, $telehealthService, $session, $logger);
            break;
        case 'POST':
            handlePost($action, $param, $telehealthService, $session, $logger);
            break;
        case 'PUT':
            handlePut($action, $param, $telehealthService, $session, $logger);
            break;
        case 'DELETE':
            handleDelete($action, $param, $telehealthService, $session, $logger);
            break;
        default:
            http_response_code(405);
            echo json_encode(['error' => 'Method not allowed']);
            break;
    }
} catch (\Exception $e) {
    $logger->error('Telehealth API error: ' . $e->getMessage(), [
        'action' => $action,
        'exception' => $e
    ]);
    http_response_code(500);
    echo json_encode(['error' => 'Internal server error']);
}

/**
 * Handle GET requests
 */
function handleGet(string $action, ?string $param, TelehealthSessionService $service, $session, SystemLogger $logger)
{
    switch ($action) {
        case 'session':
            if (!$param) {
                http_response_code(400);
                echo json_encode(['error' => 'Session ID required']);
                return;
            }
            $sessionData = $service->getSessionById((int)$param);
            if (!$sessionData) {
                http_response_code(404);
                echo json_encode(['error' => 'Session not found']);
                return;
            }
            // Check ACL
            if (!canAccessSession($sessionData, $session)) {
                http_response_code(403);
                echo json_encode(['error' => 'Access denied']);
                return;
            }
            echo json_encode($sessionData);
            break;

        case 'appointment':
            if (!$param) {
                http_response_code(400);
                echo json_encode(['error' => 'Appointment ID required']);
                return;
            }
            $sessionData = $service->getSessionByAppointmentId((int)$param);
            if (!$sessionData) {
                http_response_code(404);
                echo json_encode(['error' => 'Session not found']);
                return;
            }
            if (!canAccessSession($sessionData, $session)) {
                http_response_code(403);
                echo json_encode(['error' => 'Access denied']);
                return;
            }
            echo json_encode($sessionData);
            break;

        case 'room':
            if (!$param) {
                http_response_code(400);
                echo json_encode(['error' => 'Room ID required']);
                return;
            }
            $sessionData = $service->getSessionByRoomId($param);
            if (!$sessionData) {
                http_response_code(404);
                echo json_encode(['error' => 'Session not found']);
                return;
            }
            // For public room access, we'll validate token separately
            echo json_encode([
                'room_id' => $sessionData['room_id'],
                'status' => $sessionData['status']
            ]);
            break;

        case 'participants':
            if (!$param) {
                http_response_code(400);
                echo json_encode(['error' => 'Session ID required']);
                return;
            }
            $sessionData = $service->getSessionById((int)$param);
            if (!$sessionData) {
                http_response_code(404);
                echo json_encode(['error' => 'Session not found']);
                return;
            }
            if (!canAccessSession($sessionData, $session)) {
                http_response_code(403);
                echo json_encode(['error' => 'Access denied']);
                return;
            }
            $participants = $service->getSessionParticipants((int)$param);
            echo json_encode(['participants' => $participants]);
            break;

        default:
            http_response_code(404);
            echo json_encode(['error' => 'Endpoint not found']);
            break;
    }
}

/**
 * Handle POST requests
 */
function handlePost(string $action, ?string $param, TelehealthSessionService $service, $session, SystemLogger $logger)
{
    $input = json_decode(file_get_contents('php://input'), true);
    
    switch ($action) {
        case 'session':
            // Check ACL for creating sessions
            if (!AclMain::aclCheckCore('patients', 'appt', '', ['write', 'wsome'])) {
                http_response_code(403);
                echo json_encode(['error' => 'Access denied']);
                return;
            }
            
            if (!$input['appointment_id'] || !$input['provider_id'] || !$input['patient_id']) {
                http_response_code(400);
                echo json_encode(['error' => 'Missing required fields']);
                return;
            }
            
            $sessionData = $service->createSession(
                (int)$input['appointment_id'],
                (int)$input['provider_id'],
                (int)$input['patient_id']
            );
            
            echo json_encode($sessionData);
            break;

        case 'token':
            if (!$param) {
                http_response_code(400);
                echo json_encode(['error' => 'Session ID required']);
                return;
            }
            
            $sessionData = $service->getSessionById((int)$param);
            if (!$sessionData) {
                http_response_code(404);
                echo json_encode(['error' => 'Session not found']);
                return;
            }
            
            if (!canAccessSession($sessionData, $session)) {
                http_response_code(403);
                echo json_encode(['error' => 'Access denied']);
                return;
            }
            
            $role = $input['role'] ?? ($sessionData['provider_id'] == $_SESSION['authUserID'] ? 'provider' : 'patient');
            $token = $service->generateToken((int)$param, $role);
            
            echo json_encode(['token' => $token, 'role' => $role]);
            break;

        case 'join':
            // Token-based join for public access
            if (!$input['token']) {
                http_response_code(400);
                echo json_encode(['error' => 'Token required']);
                return;
            }
            
            $role = $input['role'] ?? 'patient';
            $sessionData = $service->validateToken($input['token'], $role);
            
            if (!$sessionData) {
                http_response_code(401);
                echo json_encode(['error' => 'Invalid or expired token']);
                return;
            }
            
            // Update participant
            $userId = $role === 'provider' ? (int)$sessionData['provider_id'] : null;
            $patientId = $role === 'patient' ? (int)$sessionData['patient_id'] : null;
            $service->updateParticipant((int)$sessionData['id'], $userId, $patientId, $role, true);
            
            echo json_encode([
                'room_id' => $sessionData['room_id'],
                'session_id' => $sessionData['id'],
                'role' => $role
            ]);
            break;

        default:
            http_response_code(404);
            echo json_encode(['error' => 'Endpoint not found']);
            break;
    }
}

/**
 * Handle PUT requests
 */
function handlePut(string $action, ?string $param, TelehealthSessionService $service, $session, SystemLogger $logger)
{
    $input = json_decode(file_get_contents('php://input'), true);
    
    switch ($action) {
        case 'session':
            if (!$param) {
                http_response_code(400);
                echo json_encode(['error' => 'Session ID required']);
                return;
            }
            
            $sessionData = $service->getSessionById((int)$param);
            if (!$sessionData) {
                http_response_code(404);
                echo json_encode(['error' => 'Session not found']);
                return;
            }
            
            if (!canAccessSession($sessionData, $session)) {
                http_response_code(403);
                echo json_encode(['error' => 'Access denied']);
                return;
            }
            
            if (isset($input['status'])) {
                $service->updateSessionStatus((int)$param, $input['status']);
            }
            
            echo json_encode(['success' => true]);
            break;

        case 'heartbeat':
            if (!$param) {
                http_response_code(400);
                echo json_encode(['error' => 'Session ID required']);
                return;
            }
            
            $role = $input['role'] ?? 'provider';
            $service->updateParticipantHeartbeat((int)$param, $role);
            
            echo json_encode(['success' => true]);
            break;

        case 'connection':
            if (!$param) {
                http_response_code(400);
                echo json_encode(['error' => 'Session ID required']);
                return;
            }
            
            $role = $input['role'] ?? 'provider';
            $status = $input['status'] ?? 'connecting';
            $iceState = $input['ice_state'] ?? null;
            $service->updateParticipantConnectionStatus((int)$param, $role, $status, $iceState);
            
            echo json_encode(['success' => true]);
            break;

        default:
            http_response_code(404);
            echo json_encode(['error' => 'Endpoint not found']);
            break;
    }
}

/**
 * Handle DELETE requests
 */
function handleDelete(string $action, ?string $param, TelehealthSessionService $service, $session, SystemLogger $logger)
{
    $input = json_decode(file_get_contents('php://input'), true);
    
    switch ($action) {
        case 'leave':
            if (!$param) {
                http_response_code(400);
                echo json_encode(['error' => 'Session ID required']);
                return;
            }
            
            $role = $input['role'] ?? 'provider';
            
            $sessionData = $service->getSessionById((int)$param);
            if (!$sessionData) {
                http_response_code(404);
                echo json_encode(['error' => 'Session not found']);
                return;
            }
            
            $userId = $role === 'provider' ? (int)$sessionData['provider_id'] : null;
            $patientId = $role === 'patient' ? (int)$sessionData['patient_id'] : null;
            $service->updateParticipant((int)$param, $userId, $patientId, $role, false);
            
            // Check if both participants have left
            $participants = $service->getSessionParticipants((int)$param);
            $allLeft = true;
            foreach ($participants as $participant) {
                if ($participant['leave_time'] === null) {
                    $allLeft = false;
                    break;
                }
            }
            
            if ($allLeft) {
                $service->updateSessionStatus((int)$param, TelehealthSessionService::STATUS_ENDED);
            }
            
            echo json_encode(['success' => true]);
            break;

        default:
            http_response_code(404);
            echo json_encode(['error' => 'Endpoint not found']);
            break;
    }
}

/**
 * Check if current user can access the session
 */
function canAccessSession(array $sessionData, $session): bool
{
    $userId = $_SESSION['authUserID'] ?? null;
    $patientId = $_SESSION['pid'] ?? null;
    
    // Providers can access their own sessions
    if ($userId && (int)$sessionData['provider_id'] === (int)$userId) {
        return true;
    }
    
    // Patients can access their own sessions
    if ($patientId && (int)$sessionData['patient_id'] === (int)$patientId) {
        return true;
    }
    
    // Admins can access all sessions
    if (AclMain::aclCheckCore('admin', 'super')) {
        return true;
    }
    
    return false;
}
