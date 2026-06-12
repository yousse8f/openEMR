<?php

declare(strict_types=1);

/**
 * OpenEMR Telehealth Waiting Room
 *
 * Waiting room interface for patients before the provider admits them
 *
 * @package   OpenEMR Modules
 * @link      https://www.open-emr.org
 * @license   https://github.com/openemr/openemr/blob/master/LICENSE GNU General Public License 3
 */

$sessionAllowWrite = true;
require_once(__DIR__ . '/../../../globals.php');
require_once(__DIR__ . '/../../../../src/Services/TelehealthSessionService.php');

use OpenEMR\Services\TelehealthSessionService;

$roomId = $_GET['room_id'] ?? null;
$token = $_GET['token'] ?? null;

if (!$roomId || !$token) {
    http_response_code(400);
    echo 'Missing required parameters';
    exit;
}

$telehealthService = new TelehealthSessionService();
$sessionData = $telehealthService->validateToken($token, 'patient');

if (!$sessionData) {
    http_response_code(401);
    echo 'Invalid or expired token';
    exit;
}

// Get participant info
$providerName = '';
$patientName = '';

$sql = "SELECT fname, lname FROM users WHERE id = ?";
$result = QueryUtils::sqlStatement($sql, [$sessionData['provider_id']]);
$provider = QueryUtils::fetchArray($result);
if ($provider) {
    $providerName = $provider['fname'] . ' ' . $provider['lname'];
}

$sql = "SELECT fname, lname FROM patient_data WHERE pid = ?";
$result = QueryUtils::sqlStatement($sql, [$sessionData['patient_id']]);
$patient = QueryUtils::fetchArray($result);
if ($patient) {
    $patientName = $patient['fname'] . ' ' . $patient['lname'];
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Telehealth Waiting Room</title>
    <?php Header::setupHeader(['common']); ?>
    <link rel="stylesheet" href="<?php echo $webroot ?>/interface/modules/custom/telehealth/telehealth.css">
    <style>
        .waiting-room-page {
            min-height: 100vh;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            display: flex;
            align-items: center;
            justify-content: center;
        }
        
        .waiting-card {
            background: rgba(255, 255, 255, 0.95);
            border-radius: 20px;
            padding: 3rem;
            max-width: 600px;
            text-align: center;
            box-shadow: 0 20px 60px rgba(0, 0, 0, 0.3);
        }
        
        .waiting-icon {
            margin-bottom: 2rem;
        }
        
        .waiting-icon svg {
            width: 100px;
            height: 100px;
            color: #667eea;
            animation: pulse 2s infinite;
        }
        
        @keyframes pulse {
            0%, 100% {
                transform: scale(1);
                opacity: 1;
            }
            50% {
                transform: scale(1.1);
                opacity: 0.8;
            }
        }
        
        .waiting-card h1 {
            color: #333;
            margin-bottom: 1rem;
            font-size: 2rem;
        }
        
        .waiting-card p {
            color: #666;
            margin-bottom: 2rem;
            font-size: 1.1rem;
        }
        
        .provider-info {
            background: #f8f9fa;
            border-radius: 10px;
            padding: 1.5rem;
            margin-bottom: 2rem;
        }
        
        .provider-info h3 {
            color: #333;
            margin-bottom: 0.5rem;
            font-size: 1.2rem;
        }
        
        .provider-info p {
            color: #666;
            margin: 0;
            font-size: 1rem;
        }
        
        .status-indicator {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            padding: 0.75rem 1.5rem;
            background: #fff3cd;
            color: #856404;
            border-radius: 25px;
            font-weight: 600;
        }
        
        .status-dot {
            width: 10px;
            height: 10px;
            border-radius: 50%;
            background: #ffc107;
            animation: blink 1.5s infinite;
        }
        
        @keyframes blink {
            0%, 100% {
                opacity: 1;
            }
            50% {
                opacity: 0.3;
            }
        }
        
        .btn-join {
            background: #667eea;
            color: white;
            border: none;
            padding: 1rem 2rem;
            border-radius: 10px;
            font-size: 1.1rem;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
        }
        
        .btn-join:hover {
            background: #5568d3;
            transform: translateY(-2px);
        }
        
        .btn-join:disabled {
            background: #ccc;
            cursor: not-allowed;
            transform: none;
        }
    </style>
</head>
<body>
    <div class="waiting-room-page">
        <div class="waiting-card">
            <div class="waiting-icon">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <circle cx="12" cy="12" r="10"></circle>
                    <polyline points="12 6 12 12 16 14"></polyline>
                </svg>
            </div>
            
            <h1><?php echo xlt('Welcome to the Waiting Room'); ?></h1>
            
            <div class="provider-info">
                <h3><?php echo xlt('Your Provider'); ?></h3>
                <p><?php echo text($providerName); ?></p>
            </div>
            
            <p id="status-message">
                <?php echo xlt('Please wait while your provider prepares for the consultation.'); ?>
            </p>
            
            <div class="status-indicator">
                <span class="status-dot"></span>
                <span><?php echo xlt('Waiting for Provider'); ?></span>
            </div>
            
            <div style="margin-top: 2rem;">
                <button class="btn-join" id="join-btn" disabled>
                    <?php echo xla('Join Consultation'); ?>
                </button>
            </div>
        </div>
    </div>
    
    <script>
        // Poll for session status
        const roomId = '<?php echo js_escape($roomId); ?>';
        const token = '<?php echo js_escape($token); ?>';
        
        function checkSessionStatus() {
            fetch(`/interface/modules/custom/telehealth/api/telehealth_api.php/room/${roomId}`)
                .then(response => response.json())
                .then(data => {
                    if (data.status === 'ready' || data.status === 'active') {
                        document.getElementById('status-message').textContent = 
                            '<?php echo xlt('Your provider is ready. You can join the consultation now.'); ?>';
                        document.getElementById('join-btn').disabled = false;
                        
                        // Auto-redirect after 3 seconds
                        setTimeout(() => {
                            window.location.href = `telehealth.php?room_id=${encodeURIComponent(roomId)}&token=${encodeURIComponent(token)}&role=patient`;
                        }, 3000);
                    }
                })
                .catch(error => {
                    console.error('Error checking session status:', error);
                });
        }
        
        // Check status every 5 seconds
        setInterval(checkSessionStatus, 5000);
        
        // Initial check
        checkSessionStatus();
        
        // Manual join button
        document.getElementById('join-btn').addEventListener('click', function() {
            window.location.href = `telehealth.php?room_id=${encodeURIComponent(roomId)}&token=${encodeURIComponent(token)}&role=patient`;
        });
    </script>
</body>
</html>
