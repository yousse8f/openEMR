/**
 * OpenEMR Telehealth Integration JavaScript
 *
 * Handles telehealth session creation and UI interactions on appointment pages
 *
 * @package OpenEMR Modules
 * @license GPL-3.0
 */

// Create telehealth session
document.getElementById('create_telehealth_session')?.addEventListener('click', async function() {
    const appointmentId = this.getAttribute('data-appointment-id');
    
    if (!appointmentId) {
        alert('Appointment ID not found');
        return;
    }
    
    try {
        const response = await fetch(`/interface/modules/custom/telehealth/api/telehealth_api.php/session`, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
            },
            body: JSON.stringify({
                appointment_id: appointmentId,
                provider_id: getCurrentUserId(),
                patient_id: getPatientIdFromAppointment(appointmentId)
            })
        });
        
        if (!response.ok) {
            throw new Error('Failed to create telehealth session');
        }
        
        const session = await response.json();
        
        // Reload page to show the session
        location.reload();
        
    } catch (error) {
        console.error('Error creating telehealth session:', error);
        alert('Failed to create telehealth session: ' + error.message);
    }
});

// Copy patient URL to clipboard
function copyPatientUrl() {
    const urlInput = document.getElementById('patient_join_url');
    
    if (urlInput) {
        urlInput.select();
        urlInput.setSelectionRange(0, 99999); // For mobile devices
        
        navigator.clipboard.writeText(urlInput.value).then(() => {
            alert('Patient URL copied to clipboard');
        }).catch(err => {
            console.error('Failed to copy:', err);
            alert('Failed to copy URL to clipboard');
        });
    }
}

// Send patient invitation (placeholder - implement email/SMS integration)
function sendPatientInvitation() {
    const urlInput = document.getElementById('patient_join_url');
    const patientUrl = urlInput ? urlInput.value : '';
    
    // This is a placeholder - implement actual email/SMS sending
    // You can integrate with OpenEMR's existing notification system
    
    alert('Patient invitation functionality - implement email/SMS integration here.\n\nURL: ' + patientUrl);
    
    // Example implementation:
    // - Send email using OpenEMR's mail functions
    // - Send SMS using OpenEMR's SMS gateway integration
    // - Add notification to patient portal
}

// Launch telehealth session
function launchTelehealthSession() {
    // This function is called from the PHP-generated button
    // The actual URL is set in the button's onclick attribute
}

// Helper function to get current user ID
function getCurrentUserId() {
    // This should be available from OpenEMR's session
    // You may need to pass this from PHP or access via global variable
    return window.authUserID || null;
}

// Helper function to get patient ID from appointment
async function getPatientIdFromAppointment(appointmentId) {
    try {
        const response = await fetch(`/interface/main/calendar/get_patient_id.php?eid=${appointmentId}`);
        const data = await response.json();
        return data.patient_id;
    } catch (error) {
        console.error('Error getting patient ID:', error);
        return null;
    }
}

// Initialize when DOM is ready
document.addEventListener('DOMContentLoaded', function() {
    console.log('Telehealth integration loaded');
});
