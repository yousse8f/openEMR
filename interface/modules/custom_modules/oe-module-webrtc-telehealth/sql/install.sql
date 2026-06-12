-- WebRTC Telehealth Module Database Schema
-- This schema supports 1-to-1 video consultations between providers and patients

#IfNotTable telehealth_sessions
CREATE TABLE IF NOT EXISTS `telehealth_sessions` (
    `id` BIGINT(20) NOT NULL AUTO_INCREMENT,
    `appointment_id` INT(11) UNSIGNED NOT NULL COMMENT 'Foreign key reference to openemr_postcalendar_events.pc_eid',
    `room_id` VARCHAR(64) NOT NULL COMMENT 'Unique room identifier for WebRTC session',
    `provider_id` BIGINT(20) NOT NULL COMMENT 'Foreign key reference to users.id',
    `patient_id` BIGINT(20) NOT NULL COMMENT 'Foreign key reference to patient_data.pid',
    `status` ENUM('scheduled', 'waiting', 'active', 'ended', 'cancelled') NOT NULL DEFAULT 'scheduled' COMMENT 'Current session status',
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'Session creation timestamp',
    `started_at` DATETIME DEFAULT NULL COMMENT 'Session start timestamp',
    `ended_at` DATETIME DEFAULT NULL COMMENT 'Session end timestamp',
    `provider_join_time` DATETIME DEFAULT NULL COMMENT 'Provider join timestamp',
    `patient_join_time` DATETIME DEFAULT NULL COMMENT 'Patient join timestamp',
    `provider_last_update` DATETIME DEFAULT NULL COMMENT 'Last provider communication',
    `patient_last_update` DATETIME DEFAULT NULL COMMENT 'Last patient communication',
    PRIMARY KEY (`id`),
    UNIQUE KEY `idx_room_id` (`room_id`),
    KEY `idx_appointment_id` (`appointment_id`),
    KEY `idx_provider_id` (`provider_id`),
    KEY `idx_patient_id` (`patient_id`),
    KEY `idx_status` (`status`),
    KEY `idx_created_at` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='WebRTC telehealth session management';
#EndIf

#IfNotTable telehealth_participants
CREATE TABLE IF NOT EXISTS `telehealth_participants` (
    `id` BIGINT(20) NOT NULL AUTO_INCREMENT,
    `session_id` BIGINT(20) NOT NULL COMMENT 'Foreign key reference to telehealth_sessions.id',
    `user_id` BIGINT(20) DEFAULT NULL COMMENT 'Foreign key reference to users.id (for providers)',
    `patient_id` BIGINT(20) DEFAULT NULL COMMENT 'Foreign key reference to patient_data.pid (for patients)',
    `role` ENUM('provider', 'patient') NOT NULL COMMENT 'Participant role',
    `join_time` DATETIME DEFAULT NULL COMMENT 'Participant join timestamp',
    `leave_time` DATETIME DEFAULT NULL COMMENT 'Participant leave timestamp',
    `connection_status` ENUM('connecting', 'connected', 'disconnected', 'reconnecting') DEFAULT 'connecting' COMMENT 'WebRTC connection status',
    `ice_connection_state` VARCHAR(32) DEFAULT NULL COMMENT 'ICE connection state',
    `last_heartbeat` DATETIME DEFAULT NULL COMMENT 'Last heartbeat timestamp for connection monitoring',
    PRIMARY KEY (`id`),
    KEY `idx_session_id` (`session_id`),
    KEY `idx_user_id` (`user_id`),
    KEY `idx_patient_id` (`patient_id`),
    KEY `idx_role` (`role`),
    CONSTRAINT `fk_telehealth_participants_session` FOREIGN KEY (`session_id`) REFERENCES `telehealth_sessions` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='WebRTC telehealth participant tracking';
#EndIf

#IfNotTable telehealth_session_tokens
CREATE TABLE IF NOT EXISTS `telehealth_session_tokens` (
    `id` BIGINT(20) NOT NULL AUTO_INCREMENT,
    `session_id` BIGINT(20) NOT NULL COMMENT 'Foreign key reference to telehealth_sessions.id',
    `token` VARCHAR(255) NOT NULL COMMENT 'Secure access token',
    `role` ENUM('provider', 'patient') NOT NULL COMMENT 'Token role',
    `expires_at` DATETIME NOT NULL COMMENT 'Token expiration timestamp',
    `used` TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'Whether token has been used',
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'Token creation timestamp',
    PRIMARY KEY (`id`),
    UNIQUE KEY `idx_token` (`token`),
    KEY `idx_session_id` (`session_id`),
    KEY `idx_expires_at` (`expires_at`),
    CONSTRAINT `fk_telehealth_session_tokens_session` FOREIGN KEY (`session_id`) REFERENCES `telehealth_sessions` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='WebRTC telehealth secure access tokens';
#EndIf

#IfNotRow openemr_postcalendar_categories pc_constant_id webrtc_telehealth
INSERT INTO `openemr_postcalendar_categories` (
    `pc_constant_id`, `pc_catname`, `pc_catcolor`, `pc_catdesc`,
    `pc_recurrtype`, `pc_enddate`, `pc_recurrspec`, `pc_recurrfreq`, `pc_duration`,
    `pc_end_date_flag`, `pc_end_date_type`, `pc_end_date_freq`, `pc_end_all_day`,
    `pc_dailylimit`, `pc_cattype`, `pc_active`, `pc_seq`, `aco_spec`
)
VALUES (
    'webrtc_telehealth', 'WebRTC Telehealth', '#4CAF50',
    'WebRTC Video Telehealth Appointment', '0', NULL,
    'a:5:{s:17:"event_repeat_freq";s:1:"0";s:22:"event_repeat_freq_type";s:1:"0";s:19:"event_repeat_on_num";s:1:"1";s:19:"event_repeat_on_day";s:1:"0";s:20:"event_repeat_on_freq";s:1:"0";}',
    '0', '1800', '0', NULL, '0', '0', '0', 0, '1', '15', 'encounters|notes'
);
#EndIf

#IfMissingColumn telehealth_sessions provider_join_time
ALTER TABLE `telehealth_sessions` ADD COLUMN `provider_join_time` DATETIME DEFAULT NULL COMMENT 'Provider join timestamp' AFTER `ended_at`;
ALTER TABLE `telehealth_sessions` ADD COLUMN `patient_join_time` DATETIME DEFAULT NULL COMMENT 'Patient join timestamp' AFTER `provider_join_time`;
ALTER TABLE `telehealth_sessions` ADD COLUMN `provider_last_update` DATETIME DEFAULT NULL COMMENT 'Last provider communication' AFTER `patient_join_time`;
ALTER TABLE `telehealth_sessions` ADD COLUMN `patient_last_update` DATETIME DEFAULT NULL COMMENT 'Last patient communication' AFTER `provider_last_update`;
#EndIf
