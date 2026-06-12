/**
 * OpenEMR Telehealth WebRTC Client
 *
 * Client-side JavaScript for WebRTC video consultations
 * Handles peer connections, media streams, and signaling
 *
 * @package OpenEMR Modules
 * @license GPL-3.0
 */

class TelehealthClient {
    constructor(config) {
        this.config = config;
        this.localStream = null;
        this.remoteStream = null;
        this.peerConnection = null;
        this.socket = null;
        this.screenStream = null;
        this.isMuted = false;
        this.isCameraOff = false;
        this.isScreenSharing = false;
        
        // WebRTC configuration
        this.rtcConfig = {
            iceServers: [
                { urls: 'stun:stun.l.google.com:19302' },
                { urls: 'stun:stun1.l.google.com:19302' }
            ]
        };
        
        // Add TURN server if configured
        if (config.turnServer && config.turnServer.url) {
            this.rtcConfig.iceServers.push({
                urls: config.turnServer.url,
                username: config.turnServer.username,
                credential: config.turnServer.credential
            });
        }
        
        this.initialize();
    }
    
    async initialize() {
        try {
            // Connect to signaling server
            await this.connectToSignalingServer();
            
            // Get local media stream
            await this.getLocalMediaStream();
            
            // Setup UI handlers
            this.setupUIHandlers();
            
            // Join room
            this.joinRoom();
            
        } catch (error) {
            console.error('Initialization error:', error);
            this.showError('Failed to initialize telehealth session: ' + error.message);
        }
    }
    
    async connectToSignalingServer() {
        return new Promise((resolve, reject) => {
            try {
                // Load Socket.io from CDN
                const script = document.createElement('script');
                script.src = this.config.signalingUrl + '/socket.io/socket.io.js';
                script.onload = () => {
                    this.socket = io(this.config.signalingUrl);
                    
                    this.socket.on('connect', () => {
                        console.log('Connected to signaling server');
                        this.updateConnectionStatus('connected');
                        resolve();
                    });
                    
                    this.socket.on('disconnect', (reason) => {
                        console.log('Disconnected from signaling server:', reason);
                        this.updateConnectionStatus('disconnected');
                    });
                    
                    this.socket.on('error', (error) => {
                        console.error('Socket error:', error);
                        this.showError(error.message);
                        reject(error);
                    });
                    
                    // WebRTC signaling handlers
                    this.setupSignalingHandlers();
                };
                
                script.onerror = () => reject(new Error('Failed to load Socket.io'));
                document.head.appendChild(script);
                
            } catch (error) {
                reject(error);
            }
        });
    }
    
    setupSignalingHandlers() {
        // Room joined
        this.socket.on('room-joined', (data) => {
            console.log('Joined room:', data);
            if (data.status === 'ready') {
                this.showVideoContainer();
            }
            this.updateWaitingRoom(data.participants);
        });
        
        // Participant joined
        this.socket.on('participant-joined', (data) => {
            console.log('Participant joined:', data);
            this.updateWaitingRoom([data]);
            
            if (data.socketId !== this.socket.id) {
                this.startPeerConnection(data.socketId);
            }
        });
        
        // Participant left
        this.socket.on('participant-left', (data) => {
            console.log('Participant left:', data);
            this.updateWaitingRoom([], data.socketId);
            
            if (this.peerConnection) {
                this.peerConnection.close();
                this.peerConnection = null;
            }
        });
        
        // WebRTC offer
        this.socket.on('webrtc-offer', async (data) => {
            console.log('Received WebRTC offer from:', data.socketId);
            await this.handleOffer(data);
        });
        
        // WebRTC answer
        this.socket.on('webrtc-answer', async (data) => {
            console.log('Received WebRTC answer from:', data.socketId);
            await this.handleAnswer(data);
        });
        
        // ICE candidate
        this.socket.on('ice-candidate', async (data) => {
            console.log('Received ICE candidate from:', data.socketId);
            await this.handleIceCandidate(data);
        });
        
        // Connection state updates
        this.socket.on('connection-state', (data) => {
            console.log('Connection state update:', data);
            this.updateRemoteVideoStatus(data.state);
        });
        
        // Screen share events
        this.socket.on('screen-share-start', (data) => {
            console.log('Screen share started by:', data.socketId);
            this.handleScreenShareStart(data);
        });
        
        this.socket.on('screen-share-stop', (data) => {
            console.log('Screen share stopped by:', data.socketId);
            this.handleScreenShareStop(data);
        });
        
        // Chat messages
        this.socket.on('chat-message', (data) => {
            console.log('Chat message:', data);
            this.displayChatMessage(data);
        });
    }
    
    async getLocalMediaStream() {
        try {
            const constraints = {
                video: {
                    width: { ideal: 1280 },
                    height: { ideal: 720 },
                    facingMode: 'user'
                },
                audio: {
                    echoCancellation: true,
                    noiseSuppression: true,
                    autoGainControl: true
                }
            };
            
            this.localStream = await navigator.mediaDevices.getUserMedia(constraints);
            document.getElementById('localVideo').srcObject = this.localStream;
            
        } catch (error) {
            console.error('Error getting local media:', error);
            throw new Error('Could not access camera/microphone. Please ensure permissions are granted.');
        }
    }
    
    joinRoom() {
        this.socket.emit('join-room', {
            roomId: this.config.roomId,
            role: this.config.role,
            userId: this.config.sessionId,
            token: this.config.token
        });
    }
    
    async startPeerConnection(targetSocketId) {
        try {
            // Create peer connection
            this.peerConnection = new RTCPeerConnection(this.rtcConfig);
            
            // Add local stream tracks
            this.localStream.getTracks().forEach(track => {
                this.peerConnection.addTrack(track, this.localStream);
            });
            
            // Handle remote stream
            this.peerConnection.ontrack = (event) => {
                console.log('Received remote track');
                const remoteVideo = document.getElementById('remoteVideo');
                
                if (remoteVideo.srcObject !== event.streams[0]) {
                    remoteVideo.srcObject = event.streams[0];
                    this.updateRemoteVideoStatus('connected');
                }
            };
            
            // Handle ICE candidates
            this.peerConnection.onicecandidate = (event) => {
                if (event.candidate) {
                    this.socket.emit('ice-candidate', {
                        roomId: this.config.roomId,
                        targetSocketId: targetSocketId,
                        candidate: event.candidate
                    });
                }
            };
            
            // Handle connection state changes
            this.peerConnection.onconnectionstatechange = () => {
                console.log('Connection state:', this.peerConnection.connectionState);
                this.socket.emit('connection-state', {
                    roomId: this.config.roomId,
                    state: this.peerConnection.connectionState
                });
                
                if (this.peerConnection.connectionState === 'connected') {
                    this.updateRemoteVideoStatus('connected');
                } else if (this.peerConnection.connectionState === 'disconnected') {
                    this.updateRemoteVideoStatus('disconnected');
                }
            };
            
            // Handle ICE connection state
            this.peerConnection.oniceconnectionstatechange = () => {
                console.log('ICE connection state:', this.peerConnection.iceConnectionState);
                this.updateRemoteVideoStatus(this.peerConnection.iceConnectionState);
            };
            
            // Create and send offer
            const offer = await this.peerConnection.createOffer();
            await this.peerConnection.setLocalDescription(offer);
            
            this.socket.emit('webrtc-offer', {
                roomId: this.config.roomId,
                targetSocketId: targetSocketId,
                offer: offer
            });
            
        } catch (error) {
            console.error('Error starting peer connection:', error);
            this.showError('Failed to establish peer connection: ' + error.message);
        }
    }
    
    async handleOffer(data) {
        try {
            if (!this.peerConnection) {
                // Create peer connection if not exists
                this.peerConnection = new RTCPeerConnection(this.rtcConfig);
                
                // Add local stream tracks
                this.localStream.getTracks().forEach(track => {
                    this.peerConnection.addTrack(track, this.localStream);
                });
                
                // Handle remote stream
                this.peerConnection.ontrack = (event) => {
                    const remoteVideo = document.getElementById('remoteVideo');
                    if (remoteVideo.srcObject !== event.streams[0]) {
                        remoteVideo.srcObject = event.streams[0];
                        this.updateRemoteVideoStatus('connected');
                    }
                };
                
                // Handle ICE candidates
                this.peerConnection.onicecandidate = (event) => {
                    if (event.candidate) {
                        this.socket.emit('ice-candidate', {
                            roomId: this.config.roomId,
                            targetSocketId: data.socketId,
                            candidate: event.candidate
                        });
                    }
                };
                
                // Handle connection state changes
                this.peerConnection.onconnectionstatechange = () => {
                    this.socket.emit('connection-state', {
                        roomId: this.config.roomId,
                        state: this.peerConnection.connectionState
                    });
                };
            }
            
            await this.peerConnection.setRemoteDescription(new RTCSessionDescription(data.offer));
            
            const answer = await this.peerConnection.createAnswer();
            await this.peerConnection.setLocalDescription(answer);
            
            this.socket.emit('webrtc-answer', {
                roomId: this.config.roomId,
                targetSocketId: data.socketId,
                answer: answer
            });
            
        } catch (error) {
            console.error('Error handling offer:', error);
        }
    }
    
    async handleAnswer(data) {
        try {
            if (this.peerConnection) {
                await this.peerConnection.setRemoteDescription(new RTCSessionDescription(data.answer));
            }
        } catch (error) {
            console.error('Error handling answer:', error);
        }
    }
    
    async handleIceCandidate(data) {
        try {
            if (this.peerConnection) {
                await this.peerConnection.addIceCandidate(new RTCIceCandidate(data.candidate));
            }
        } catch (error) {
            console.error('Error handling ICE candidate:', error);
        }
    }
    
    setupUIHandlers() {
        // Toggle microphone
        document.getElementById('toggleMic').addEventListener('click', () => {
            this.toggleMicrophone();
        });
        
        // Toggle camera
        document.getElementById('toggleCamera').addEventListener('click', () => {
            this.toggleCamera();
        });
        
        // End call
        document.getElementById('endCall').addEventListener('click', () => {
            this.endCall();
        });
        
        // Screen share
        document.getElementById('toggleScreen').addEventListener('click', () => {
            this.toggleScreenShare();
        });
        
        // Chat
        document.getElementById('sendChat').addEventListener('click', () => {
            this.sendChatMessage();
        });
        
        document.getElementById('chatInput').addEventListener('keypress', (e) => {
            if (e.key === 'Enter') {
                this.sendChatMessage();
            }
        });
        
        document.getElementById('closeChat').addEventListener('click', () => {
            document.getElementById('chatPanel').classList.remove('open');
        });
    }
    
    toggleMicrophone() {
        if (this.localStream) {
            const audioTrack = this.localStream.getAudioTracks()[0];
            if (audioTrack) {
                this.isMuted = !this.isMuted;
                audioTrack.enabled = !this.isMuted;
                
                const btn = document.getElementById('toggleMic');
                btn.classList.toggle('muted', this.isMuted);
            }
        }
    }
    
    toggleCamera() {
        if (this.localStream) {
            const videoTrack = this.localStream.getVideoTracks()[0];
            if (videoTrack) {
                this.isCameraOff = !this.isCameraOff;
                videoTrack.enabled = !this.isCameraOff;
                
                const btn = document.getElementById('toggleCamera');
                btn.classList.toggle('off', this.isCameraOff);
            }
        }
    }
    
    async toggleScreenShare() {
        if (!this.isScreenSharing) {
            try {
                this.screenStream = await navigator.mediaDevices.getDisplayMedia({
                    video: true,
                    audio: false
                });
                
                // Replace video track
                const videoTrack = this.screenStream.getVideoTracks()[0];
                const sender = this.peerConnection.getSenders().find(s => 
                    s.track.kind === 'video'
                );
                
                if (sender) {
                    await sender.replaceTrack(videoTrack);
                }
                
                // Notify other participant
                this.socket.emit('screen-share-start', {
                    roomId: this.config.roomId
                });
                
                this.isScreenSharing = true;
                document.getElementById('toggleScreen').classList.add('active');
                
                // Handle user stopping screen share
                videoTrack.onended = () => {
                    this.stopScreenShare();
                };
                
            } catch (error) {
                console.error('Error starting screen share:', error);
                this.showError('Failed to start screen sharing');
            }
        } else {
            this.stopScreenShare();
        }
    }
    
    stopScreenShare() {
        if (this.screenStream) {
            this.screenStream.getTracks().forEach(track => track.stop());
            
            // Restore camera track
            const videoTrack = this.localStream.getVideoTracks()[0];
            const sender = this.peerConnection.getSenders().find(s => 
                s.track.kind === 'video'
            );
            
            if (sender) {
                sender.replaceTrack(videoTrack);
            }
            
            // Notify other participant
            this.socket.emit('screen-share-stop', {
                roomId: this.config.roomId
            });
            
            this.screenStream = null;
            this.isScreenSharing = false;
            document.getElementById('toggleScreen').classList.remove('active');
        }
    }
    
    handleScreenShareStart(data) {
        // Update UI to show screen share
        const remoteLabel = document.getElementById('remoteLabel');
        remoteLabel.textContent += ' (Sharing Screen)';
    }
    
    handleScreenShareStop(data) {
        // Update UI
        const remoteLabel = document.getElementById('remoteLabel');
        remoteLabel.textContent = remoteLabel.textContent.replace(' (Sharing Screen)', '');
    }
    
    sendChatMessage() {
        const input = document.getElementById('chatInput');
        const message = input.value.trim();
        
        if (message) {
            this.socket.emit('chat-message', {
                roomId: this.config.roomId,
                message: message
            });
            
            input.value = '';
        }
    }
    
    displayChatMessage(data) {
        const messagesContainer = document.getElementById('chatMessages');
        const messageElement = document.createElement('div');
        messageElement.className = 'chat-message';
        messageElement.innerHTML = `
            <span class="message-sender">${data.role}:</span>
            <span class="message-text">${data.message}</span>
        `;
        messagesContainer.appendChild(messageElement);
        messagesContainer.scrollTop = messagesContainer.scrollHeight;
    }
    
    endCall() {
        if (confirm('Are you sure you want to end the call?')) {
            // Stop local stream
            if (this.localStream) {
                this.localStream.getTracks().forEach(track => track.stop());
            }
            
            // Close peer connection
            if (this.peerConnection) {
                this.peerConnection.close();
            }
            
            // Stop screen share if active
            if (this.screenStream) {
                this.screenStream.getTracks().forEach(track => track.stop());
            }
            
            // Notify server
            this.socket.emit('leave', {
                roomId: this.config.roomId,
                role: this.config.role
            });
            
            // Disconnect socket
            this.socket.disconnect();
            
            // Redirect or show end screen
            window.location.href = '/index.php';
        }
    }
    
    updateConnectionStatus(status) {
        const statusElement = document.getElementById('connectionStatus');
        const statusText = statusElement.querySelector('.status-text');
        
        statusElement.className = 'status-indicator ' + status;
        
        const statusMessages = {
            'connecting': 'Connecting...',
            'connected': 'Connected',
            'disconnected': 'Disconnected',
            'failed': 'Connection Failed'
        };
        
        statusText.textContent = statusMessages[status] || status;
    }
    
    updateRemoteVideoStatus(status) {
        const statusElement = document.getElementById('remoteVideoStatus');
        const statusMessages = {
            'connected': 'Connected',
            'disconnected': 'Disconnected',
            'connecting': 'Connecting...',
            'failed': 'Connection Failed',
            'new': 'Waiting for connection...'
        };
        
        statusElement.textContent = statusMessages[status] || status;
    }
    
    updateWaitingRoom(participants, leftSocketId = null) {
        const waitingParticipants = document.getElementById('waitingParticipants');
        
        if (leftSocketId) {
            // Remove participant who left
            const existingParticipant = waitingParticipants.querySelector(`[data-socket-id="${leftSocketId}"]`);
            if (existingParticipant) {
                existingParticipant.remove();
            }
        }
        
        // Add new participants
        participants.forEach(p => {
            if (p.socketId !== this.socket.id) {
                const existingParticipant = waitingParticipants.querySelector(`[data-socket-id="${p.socketId}"]`);
                if (!existingParticipant) {
                    const participantElement = document.createElement('div');
                    participantElement.className = 'waiting-participant';
                    participantElement.setAttribute('data-socket-id', p.socketId);
                    participantElement.textContent = `${p.role} joined`;
                    waitingParticipants.appendChild(participantElement);
                }
            }
        });
        
        // Check if room is ready
        const totalParticipants = waitingParticipants.children.length + 1; // +1 for self
        if (totalParticipants >= 2) {
            setTimeout(() => this.showVideoContainer(), 1000);
        }
    }
    
    showVideoContainer() {
        document.getElementById('waitingRoom').style.display = 'none';
        document.getElementById('videoContainer').style.display = 'block';
    }
    
    showError(message) {
        const errorDiv = document.createElement('div');
        errorDiv.className = 'telehealth-error-toast';
        errorDiv.textContent = message;
        document.body.appendChild(errorDiv);
        
        setTimeout(() => errorDiv.remove(), 5000);
    }
}

// Initialize on page load
document.addEventListener('DOMContentLoaded', () => {
    if (window.telehealthConfig) {
        const client = new TelehealthClient(window.telehealthConfig);
    }
});
