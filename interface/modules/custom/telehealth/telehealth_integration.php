<?php

declare(strict_types=1);

/**
 * OpenEMR Telehealth Integration Helper
 *
 * Provides functions to integrate telehealth into appointment pages
 *
 * @package   OpenEMR Modules
 * @link      https://www.open-emr.org
 * @license   https://github.com/openemr/openemr/blob/master/LICENSE GNU General Public License 3
 */

require_once(__DIR__ . '/../../../../src/Services/TelehealthSessionService.php');

use OpenEMR\Services\TelehealthSessionService;

/**
 * Get telehealth session data for an appointment
 */
function getTelehealthSessionData(int $appointmentId): ?array
{
    $telehealthService = new TelehealthSessionService();
    $session = $telehealthService->getSessionByAppointmentId($appointmentId);
    
    if (!$session) {
        return null;
    }
    
    // Generate patient join URL
    $patientToken = $telehealthService->generateToken($session['id'], 'patient');
    $webroot = $GLOBALS['webroot'] ?? '/openemr';
    $patientJoinUrl = $webroot . '/interface/modules/custom/telehealth/telehealth.php?room_id=' . urlencode($session['room_id']) . '&token=' . urlencode($patientToken) . '&role=patient';
    
    return [
        'session' => $session,
        'patient_join_url' => $patientJoinUrl
    ];
}

/**
 * Render telehealth session panel for appointment page
 */
function renderTelehealthSessionPanel(?int $appointmentId = null, string $webroot = '/openemr'): void
{
    if (!$appointmentId) {
        echo '<div class="alert alert-info">' . xlt('Save the appointment first to enable telehealth features.') . '</div>';
        return;
    }
    
    $telehealthData = getTelehealthSessionData($appointmentId);
    
    if (!$telehealthData) {
        ?>
        <div class="alert alert-warning">
            <?php echo xlt('No telehealth session created yet.'); ?>
        </div>
        <button type="button" class="btn btn-primary" id="create_telehealth_session" data-appointment-id="<?php echo attr($appointmentId); ?>">
            <?php echo xla('Create Telehealth Session'); ?>
        </button>
        <?php
        return;
    }
    
    $session = $telehealthData['session'];
    $patientJoinUrl = $telehealthData['patient_join_url'];
    $telehealthStatus = $session['status'];
    
    ?>
    <div class="row">
        <div class="col-md-6">
            <p>
                <strong><?php echo xlt('Session Status'); ?>:</strong>
                <span class="badge badge-<?php 
                    echo match($telehealthStatus) {
                        'scheduled' => 'primary',
                        'waiting' => 'warning',
                        'active' => 'success',
                        'ended' => 'secondary',
                        'cancelled' => 'danger',
                        default => 'info'
                    };
                ?>">
                    <?php echo xlt(ucfirst($telehealthStatus)); ?>
                </span>
            </p>
            <p><strong><?php echo xlt('Room ID'); ?>:</strong> <?php echo text($session['room_id']); ?></p>
            <p><strong><?php echo xlt('Created At'); ?>:</strong> <?php echo text($session['created_at']); ?></p>
            <?php if ($session['started_at']): ?>
                <p><strong><?php echo xlt('Started At'); ?>:</strong> <?php echo text($session['started_at']); ?></p>
            <?php endif; ?>
            <?php if ($session['ended_at']): ?>
                <p><strong><?php echo xlt('Ended At'); ?>:</strong> <?php echo text($session['ended_at']); ?></p>
            <?php endif; ?>
        </div>
        <div class="col-md-6">
            <p><strong><?php echo xlt('Patient Join URL'); ?>:</strong></p>
            <div class="input-group mb-2">
                <input type="text" class="form-control" id="patient_join_url" value="<?php echo attr($patientJoinUrl); ?>" readonly>
                <div class="input-group-append">
                    <button class="btn btn-outline-secondary" type="button" onclick="copyPatientUrl()">
                        <?php echo xla('Copy'); ?>
                    </button>
                </div>
            </div>
            <button type="button" class="btn btn-info btn-sm" onclick="sendPatientInvitation()">
                <?php echo xla('Send Patient Invitation'); ?>
            </button>
        </div>
    </div>
    <hr>
    <div class="participant-status">
        <p><strong><?php echo xlt('Provider Status'); ?>:</strong> 
            <span class="badge badge-<?php echo $session['provider_join_time'] ? 'success' : 'secondary'; ?>">
                <?php echo $session['provider_join_time'] ? xlt('Joined') : xlt('Not Joined'); ?>
            </span>
        </p>
        <p><strong><?php echo xlt('Patient Status'); ?>:</strong> 
            <span class="badge badge-<?php echo $session['patient_join_time'] ? 'success' : 'secondary'; ?>">
                <?php echo $session['patient_join_time'] ? xlt('Joined') : xlt('Not Joined'); ?>
            </span>
        </p>
    </div>
    <?php
}

/**
 * Render telehealth launch button
 */
function renderTelehealthLaunchButton(?int $appointmentId = null): void
{
    if (!$appointmentId) {
        return;
    }
    
    $telehealthData = getTelehealthSessionData($appointmentId);
    
    if (!$telehealthData) {
        return;
    }
    
    $session = $telehealthData['session'];
    $webroot = $GLOBALS['webroot'] ?? '/openemr';
    $providerToken = (new TelehealthSessionService())->generateToken($session['id'], 'provider');
    $providerUrl = $webroot . '/interface/modules/custom/telehealth/telehealth.php?appointment_id=' . $appointmentId . '&token=' . urlencode($providerToken) . '&role=provider';
    
    ?>
    <button class="col-sm mx-sm-2 my-2 my-sm-auto btn btn-success" onclick="window.open('<?php echo attr($providerUrl); ?>', '_blank')">
        <?php echo xla('Launch Virtual Visit'); ?>
    </button>
    <?php
}
