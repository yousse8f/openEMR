<?php

declare(strict_types=1);

/**
 * OpenEMR Telehealth Router
 *
 * Routes telehealth URLs to appropriate handlers
 *
 * @package   OpenEMR Modules
 * @link      https://www.open-emr.org
 * @license   https://github.com/openemr/openemr/blob/master/LICENSE GNU General Public License 3
 */

$sessionAllowWrite = true;
require_once(__DIR__ . '/../../globals.php');

$requestUri = $_SERVER['REQUEST_URI'];
$path = parse_url($requestUri, PHP_URL_PATH);

// Extract path components
$pathParts = explode('/', trim($path, '/'));
$telehealthIndex = array_search('telehealth', $pathParts);

if ($telehealthIndex === false) {
    http_response_code(404);
    echo 'Not found';
    exit;
}

$action = $pathParts[$telehealthIndex + 1] ?? 'index';

switch ($action) {
    case 'join':
        // Handle patient join via room URL
        $roomId = $_GET['room_id'] ?? null;
        $token = $_GET['token'] ?? null;
        $role = $_GET['role'] ?? 'patient';
        
        if (!$roomId || !$token) {
            http_response_code(400);
            echo 'Missing required parameters';
            exit;
        }
        
        // Redirect to main telehealth page with parameters
        header('Location: telehealth.php?room_id=' . urlencode($roomId) . '&token=' . urlencode($token) . '&role=' . urlencode($role));
        exit;
        
    case 'waiting':
        // Handle waiting room
        $roomId = $_GET['room_id'] ?? null;
        $token = $_GET['token'] ?? null;
        
        if (!$roomId || !$token) {
            http_response_code(400);
            echo 'Missing required parameters';
            exit;
        }
        
        require_once(__DIR__ . '/waiting_room.php');
        break;
        
    case 'index':
    default:
        // Default landing page
        http_response_code(404);
        echo 'Telehealth module - use specific endpoints';
        break;
}
