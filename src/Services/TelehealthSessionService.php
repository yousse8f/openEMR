<?php

declare(strict_types=1);

/**
 * OpenEMR Telehealth Session Service
 *
 * @package   OpenEMR Services
 * @link      https://www.open-emr.org
 * @license   https://github.com/openemr/openemr/blob/master/LICENSE GNU General Public License 3
 */

namespace OpenEMR\Services;

use OpenEMR\Common\Database\QueryUtils;
use OpenEMR\Common\Uuid\UuidRegistry;
use OpenEMR\Core\OEGlobalsBag;

/**
 * TelehealthSessionService
 *
 * Manages WebRTC telehealth sessions, participants, and access tokens
 */
class TelehealthSessionService
{
    /**
     * Session status constants
     */
    public const STATUS_SCHEDULED = 'scheduled';
    public const STATUS_WAITING = 'waiting';
    public const STATUS_ACTIVE = 'active';
    public const STATUS_ENDED = 'ended';
    public const STATUS_CANCELLED = 'cancelled';

    /**
     * Participant role constants
     */
    public const ROLE_PROVIDER = 'provider';
    public const ROLE_PATIENT = 'patient';

    /**
     * Connection status constants
     */
    public const CONNECTION_CONNECTING = 'connecting';
    public const CONNECTION_CONNECTED = 'connected';
    public const CONNECTION_DISCONNECTED = 'disconnected';
    public const CONNECTION_RECONNECTING = 'reconnecting';

    /**
     * Token expiration time (2 hours)
     */
    private const TOKEN_EXPIRY_HOURS = 2;

    /**
     * Create a new telehealth session for an appointment
     *
     * @param int $appointmentId The appointment ID
     * @param int $providerId The provider user ID
     * @param int $patientId The patient ID
     * @return array Session data with room_id
     * @throws \Exception If session creation fails
     */
    public function createSession(int $appointmentId, int $providerId, int $patientId): array
    {
        $roomId = $this->generateRoomId();
        
        $sql = "INSERT INTO telehealth_sessions 
                (appointment_id, room_id, provider_id, patient_id, status, created_at)
                VALUES (?, ?, ?, ?, ?, NOW())";
        
        $binds = [
            $appointmentId,
            $roomId,
            $providerId,
            $patientId,
            self::STATUS_SCHEDULED
        ];
        
        $result = QueryUtils::sqlStatementThrowException($sql, $binds);
        
        if (!$result) {
            throw new \Exception('Failed to create telehealth session');
        }
        
        $sessionId = (int) QueryUtils::dbInsertId();
        
        return $this->getSessionById($sessionId);
    }

    /**
     * Get session by ID
     *
     * @param int $sessionId The session ID
     * @return array|null Session data or null if not found
     */
    public function getSessionById(int $sessionId): ?array
    {
        $sql = "SELECT * FROM telehealth_sessions WHERE id = ?";
        $result = QueryUtils::sqlStatement($sql, [$sessionId]);
        
        $session = QueryUtils::fetchArray($result);
        
        return $session ?: null;
    }

    /**
     * Get session by appointment ID
     *
     * @param int $appointmentId The appointment ID
     * @return array|null Session data or null if not found
     */
    public function getSessionByAppointmentId(int $appointmentId): ?array
    {
        $sql = "SELECT * FROM telehealth_sessions WHERE appointment_id = ?";
        $result = QueryUtils::sqlStatement($sql, [$appointmentId]);
        
        $session = QueryUtils::fetchArray($result);
        
        return $session ?: null;
    }

    /**
     * Get session by room ID
     *
     * @param string $roomId The room ID
     * @return array|null Session data or null if not found
     */
    public function getSessionByRoomId(string $roomId): ?array
    {
        $sql = "SELECT * FROM telehealth_sessions WHERE room_id = ?";
        $result = QueryUtils::sqlStatement($sql, [$roomId]);
        
        $session = QueryUtils::fetchArray($result);
        
        return $session ?: null;
    }

    /**
     * Update session status
     *
     * @param int $sessionId The session ID
     * @param string $status The new status
     * @return bool True if successful
     */
    public function updateSessionStatus(int $sessionId, string $status): bool
    {
        $sql = "UPDATE telehealth_sessions SET status = ?";
        
        if ($status === self::STATUS_ACTIVE) {
            $sql .= ", started_at = NOW()";
        } elseif ($status === self::STATUS_ENDED) {
            $sql .= ", ended_at = NOW()";
        }
        
        $sql .= " WHERE id = ?";
        
        $result = QueryUtils::sqlStatement($sql, [$status, $sessionId]);
        
        return $result !== false;
    }

    /**
     * Update participant join time
     *
     * @param int $sessionId The session ID
     * @param string $role The participant role (provider/patient)
     * @return bool True if successful
     */
    public function updateParticipantJoinTime(int $sessionId, string $role): bool
    {
        $column = $role === self::ROLE_PROVIDER ? 'provider_join_time' : 'patient_join_time';
        
        $sql = "UPDATE telehealth_sessions SET $column = NOW() WHERE id = ?";
        $result = QueryUtils::sqlStatement($sql, [$sessionId]);
        
        return $result !== false;
    }

    /**
     * Update participant last communication time
     *
     * @param int $sessionId The session ID
     * @param string $role The participant role (provider/patient)
     * @return bool True if successful
     */
    public function updateParticipantHeartbeat(int $sessionId, string $role): bool
    {
        $column = $role === self::ROLE_PROVIDER ? 'provider_last_update' : 'patient_last_update';
        
        $sql = "UPDATE telehealth_sessions SET $column = NOW() WHERE id = ?";
        $result = QueryUtils::sqlStatement($sql, [$sessionId]);
        
        return $result !== false;
    }

    /**
     * Add or update participant in a session
     *
     * @param int $sessionId The session ID
     * @param int|null $userId The user ID (for providers)
     * @param int|null $patientId The patient ID (for patients)
     * @param string $role The participant role
     * @param bool $joining Whether the participant is joining or leaving
     * @return bool True if successful
     */
    public function updateParticipant(int $sessionId, ?int $userId, ?int $patientId, string $role, bool $joining = true): bool
    {
        $existingSql = "SELECT id FROM telehealth_participants 
                        WHERE session_id = ? AND role = ?";
        
        $binds = [$sessionId, $role];
        if ($userId !== null) {
            $existingSql .= " AND user_id = ?";
            $binds[] = $userId;
        } else {
            $existingSql .= " AND patient_id = ?";
            $binds[] = $patientId;
        }
        
        $existingResult = QueryUtils::sqlStatement($existingSql, $binds);
        $existing = QueryUtils::fetchArray($existingResult);
        
        if ($existing) {
            // Update existing participant
            $updateSql = "UPDATE telehealth_participants SET ";
            $updateBinds = [];
            
            if ($joining) {
                $updateSql .= "join_time = NOW(), leave_time = NULL, connection_status = ?";
                $updateBinds[] = self::STATUS_ACTIVE;
            } else {
                $updateSql .= "leave_time = NOW(), connection_status = ?";
                $updateBinds[] = self::CONNECTION_DISCONNECTED;
            }
            
            $updateSql .= ", last_heartbeat = NOW() WHERE id = ?";
            $updateBinds[] = $existing['id'];
            
            $result = QueryUtils::sqlStatement($updateSql, $updateBinds);
        } else {
            // Insert new participant
            $insertSql = "INSERT INTO telehealth_participants 
                         (session_id, user_id, patient_id, role, join_time, connection_status, last_heartbeat)
                         VALUES (?, ?, ?, ?, ?, ?, NOW())";
            
            $insertBinds = [
                $sessionId,
                $userId,
                $patientId,
                $role,
                self::CONNECTION_CONNECTING
            ];
            
            if ($joining) {
                $insertSql = str_replace('join_time, connection_status', 'join_time, connection_status', $insertSql);
            }
            
            $result = QueryUtils::sqlStatement($insertSql, $insertBinds);
        }
        
        return $result !== false;
    }

    /**
     * Update participant connection status
     *
     * @param int $sessionId The session ID
     * @param string $role The participant role
     * @param string $connectionStatus The connection status
     * @param string|null $iceState The ICE connection state
     * @return bool True if successful
     */
    public function updateParticipantConnectionStatus(int $sessionId, string $role, string $connectionStatus, ?string $iceState = null): bool
    {
        $sql = "UPDATE telehealth_participants 
                SET connection_status = ?, last_heartbeat = NOW() ";
        
        if ($iceState !== null) {
            $sql .= ", ice_connection_state = ?";
        }
        
        $sql .= " WHERE session_id = ? AND role = ?";
        
        $binds = [$connectionStatus];
        if ($iceState !== null) {
            $binds[] = $iceState;
        }
        $binds[] = $sessionId;
        $binds[] = $role;
        
        $result = QueryUtils::sqlStatement($sql, $binds);
        
        return $result !== false;
    }

    /**
     * Get participants for a session
     *
     * @param int $sessionId The session ID
     * @return array Array of participant data
     */
    public function getSessionParticipants(int $sessionId): array
    {
        $sql = "SELECT * FROM telehealth_participants WHERE session_id = ?";
        $result = QueryUtils::sqlStatement($sql, [$sessionId]);
        
        $participants = [];
        while ($row = QueryUtils::fetchArray($result)) {
            $participants[] = $row;
        }
        
        return $participants;
    }

    /**
     * Generate a secure access token for a session
     *
     * @param int $sessionId The session ID
     * @param string $role The participant role
     * @return string The generated token
     */
    public function generateToken(int $sessionId, string $role): string
    {
        $token = bin2hex(random_bytes(32));
        
        $expiryDate = date('Y-m-d H:i:s', strtotime('+' . self::TOKEN_EXPIRY_HOURS . ' hours'));
        
        $sql = "INSERT INTO telehealth_session_tokens 
                (session_id, token, role, expires_at, created_at)
                VALUES (?, ?, ?, ?, NOW())";
        
        QueryUtils::sqlStatement($sql, [$sessionId, $token, $role, $expiryDate]);
        
        return $token;
    }

    /**
     * Validate a token and return session data
     *
     * @param string $token The token to validate
     * @param string $expectedRole The expected role
     * @return array|null Session data if token is valid, null otherwise
     */
    public function validateToken(string $token, string $expectedRole): ?array
    {
        $sql = "SELECT t.*, s.* 
                FROM telehealth_session_tokens t
                INNER JOIN telehealth_sessions s ON t.session_id = s.id
                WHERE t.token = ? 
                AND t.role = ? 
                AND t.used = 0 
                AND t.expires_at > NOW()";
        
        $result = QueryUtils::sqlStatement($sql, [$token, $expectedRole]);
        $data = QueryUtils::fetchArray($result);
        
        if ($data) {
            // Mark token as used
            $updateSql = "UPDATE telehealth_session_tokens SET used = 1 WHERE token = ?";
            QueryUtils::sqlStatement($updateSql, [$token]);
        }
        
        return $data ?: null;
    }

    /**
     * Clean up expired tokens
     *
     * @return int Number of tokens cleaned up
     */
    public function cleanupExpiredTokens(): int
    {
        $sql = "DELETE FROM telehealth_session_tokens WHERE expires_at < NOW()";
        QueryUtils::sqlStatement($sql);
        
        return (int) QueryUtils::dbAffectedRows();
    }

    /**
     * Generate a unique room ID
     *
     * @return string Unique room identifier
     */
    private function generateRoomId(): string
    {
        do {
            $roomId = strtolower(bin2hex(random_bytes(16)));
            $existing = $this->getSessionByRoomId($roomId);
        } while ($existing !== null);
        
        return $roomId;
    }

    /**
     * Check if a session is active and valid for joining
     *
     * @param int $sessionId The session ID
     * @return bool True if session can be joined
     */
    public function canJoinSession(int $sessionId): bool
    {
        $session = $this->getSessionById($sessionId);
        
        if (!$session) {
            return false;
        }
        
        // Can join if scheduled, waiting, or active
        return in_array($session['status'], [
            self::STATUS_SCHEDULED,
            self::STATUS_WAITING,
            self::STATUS_ACTIVE
        ]);
    }
}
