-- WebRTC Telehealth Module Uninstall Script
-- Removes all telehealth-related tables and data

-- Drop foreign key constraints first
ALTER TABLE `telehealth_participants` DROP FOREIGN KEY IF EXISTS `fk_telehealth_participants_session`;
ALTER TABLE `telehealth_session_tokens` DROP FOREIGN KEY IF EXISTS `fk_telehealth_session_tokens_session`;

-- Drop tables
DROP TABLE IF EXISTS `telehealth_session_tokens`;
DROP TABLE IF EXISTS `telehealth_participants`;
DROP TABLE IF EXISTS `telehealth_sessions`;

-- Remove calendar category
DELETE FROM `openemr_postcalendar_categories` WHERE `pc_constant_id` = 'webrtc_telehealth';
