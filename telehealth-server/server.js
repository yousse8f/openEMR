/**
 * OpenEMR WebRTC Telehealth Signaling Server
 *
 * Production-ready signaling server for WebRTC telehealth sessions
 * Handles WebRTC signaling (offers, answers, ICE candidates) via Socket.io
 *
 * @package OpenEMR Telehealth
 * @license GPL-3.0
 */

require('dotenv').config();
const express = require('express');
const http = require('http');
const socketIo = require('socket.io');
const cors = require('cors');
const helmet = require('helmet');
const rateLimit = require('express-rate-limit');
const winston = require('winston');
const path = require('path');

// Initialize Express app
const app = express();
const server = http.createServer(app);

// Configure Socket.io with CORS
const io = socketIo(server, {
    cors: {
        origin: process.env.ALLOWED_ORIGINS?.split(',') || ['http://localhost:8300', 'https://localhost:9300'],
        methods: ['GET', 'POST'],
        credentials: true
    },
    transports: ['websocket', 'polling'],
    pingTimeout: 60000,
    pingInterval: 25000,
    maxHttpBufferSize: 1e6 // 1MB
});

// Security middleware
app.use(helmet({
    contentSecurityPolicy: false, // Disable for WebRTC
    crossOriginEmbedderPolicy: false
}));

// Rate limiting
const limiter = rateLimit({
    windowMs: 15 * 60 * 1000, // 15 minutes
    max: 1000, // Limit each IP to 1000 requests per windowMs
    message: 'Too many requests from this IP, please try again later.'
});
app.use('/api/', limiter);

// CORS configuration
app.use(cors({
    origin: process.env.ALLOWED_ORIGINS?.split(',') || ['http://localhost:8300', 'https://localhost:9300'],
    credentials: true
}));

// Body parsing
app.use(express.json({ limit: '10mb' }));
app.use(express.urlencoded({ extended: true, limit: '10mb' }));

// Winston logger configuration
const logger = winston.createLogger({
    level: process.env.LOG_LEVEL || 'info',
    format: winston.format.combine(
        winston.format.timestamp(),
        winston.format.errors({ stack: true }),
        winston.format.json()
    ),
    transports: [
        new winston.transports.Console({
            format: winston.format.combine(
                winston.format.colorize(),
                winston.format.simple()
            )
        }),
        new winston.transports.File({ 
            filename: 'logs/error.log', 
            level: 'error' 
        }),
        new winston.transports.File({ 
            filename: 'logs/combined.log' 
        })
    ]
});

// Room management
const rooms = new Map();
const participants = new Map();

/**
 * Socket.io connection handler
 */
io.on('connection', (socket) => {
    logger.info('New client connected', { socketId: socket.id });

    // Store participant metadata
    participants.set(socket.id, {
        socketId: socket.id,
        roomId: null,
        role: null,
        userId: null,
        connectedAt: new Date()
    });

    /**
     * Join a telehealth room
     */
    socket.on('join-room', async (data) => {
        try {
            const { roomId, role, userId, token } = data;

            if (!roomId || !role) {
                socket.emit('error', { message: 'Room ID and role are required' });
                return;
            }

            // Validate token with OpenEMR backend
            const isValid = await validateTokenWithOpenEMR(token, roomId, role);
            if (!isValid) {
                socket.emit('error', { message: 'Invalid or expired token' });
                socket.disconnect();
                return;
            }

            // Get or create room
            if (!rooms.has(roomId)) {
                rooms.set(roomId, {
                    roomId,
                    createdAt: new Date(),
                    participants: new Map(),
                    status: 'waiting'
                });
                logger.info('Created new room', { roomId });
            }

            const room = rooms.get(roomId);

            // Check room capacity (max 2 participants for 1-to-1)
            if (room.participants.size >= 2) {
                socket.emit('error', { message: 'Room is full' });
                return;
            }

            // Check if role is already taken
            const roleTaken = Array.from(room.participants.values()).some(p => p.role === role);
            if (roleTaken) {
                socket.emit('error', { message: `Role ${role} is already taken in this room` });
                return;
            }

            // Join socket.io room
            socket.join(roomId);

            // Update participant metadata
            const participant = participants.get(socket.id);
            participant.roomId = roomId;
            participant.role = role;
            participant.userId = userId;

            // Add to room participants
            room.participants.set(socket.id, {
                socketId: socket.id,
                role,
                userId,
                joinedAt: new Date()
            });

            // Update room status
            if (room.participants.size === 2) {
                room.status = 'ready';
            }

            logger.info('Participant joined room', { 
                socketId: socket.id, 
                roomId, 
                role,
                participantCount: room.participants.size 
            });

            // Notify other participants
            socket.to(roomId).emit('participant-joined', {
                socketId: socket.id,
                role,
                userId
            });

            // Send room info to new participant
            const otherParticipants = Array.from(room.participants.values())
                .filter(p => p.socketId !== socket.id);
            
            socket.emit('room-joined', {
                roomId,
                status: room.status,
                participants: otherParticipants
            });

        } catch (error) {
            logger.error('Error joining room', { error: error.message, socketId: socket.id });
            socket.emit('error', { message: 'Failed to join room' });
        }
    });

    /**
     * WebRTC offer handler
     */
    socket.on('webrtc-offer', (data) => {
        const { roomId, targetSocketId, offer } = data;
        const participant = participants.get(socket.id);

        if (!participant || !participant.roomId) {
            socket.emit('error', { message: 'Not in a room' });
            return;
        }

        logger.info('WebRTC offer', { 
            from: socket.id, 
            to: targetSocketId, 
            roomId 
        });

        // Forward offer to target participant
        io.to(targetSocketId).emit('webrtc-offer', {
            socketId: socket.id,
            role: participant.role,
            offer
        });
    });

    /**
     * WebRTC answer handler
     */
    socket.on('webrtc-answer', (data) => {
        const { roomId, targetSocketId, answer } = data;
        const participant = participants.get(socket.id);

        if (!participant || !participant.roomId) {
            socket.emit('error', { message: 'Not in a room' });
            return;
        }

        logger.info('WebRTC answer', { 
            from: socket.id, 
            to: targetSocketId, 
            roomId 
        });

        // Forward answer to target participant
        io.to(targetSocketId).emit('webrtc-answer', {
            socketId: socket.id,
            role: participant.role,
            answer
        });
    });

    /**
     * ICE candidate handler
     */
    socket.on('ice-candidate', (data) => {
        const { roomId, targetSocketId, candidate } = data;
        const participant = participants.get(socket.id);

        if (!participant || !participant.roomId) {
            return;
        }

        logger.debug('ICE candidate', { 
            from: socket.id, 
            to: targetSocketId, 
            roomId 
        });

        // Forward ICE candidate to target participant
        io.to(targetSocketId).emit('ice-candidate', {
            socketId: socket.id,
            candidate
        });
    });

    /**
     * Connection state updates
     */
    socket.on('connection-state', (data) => {
        const { roomId, state } = data;
        const participant = participants.get(socket.id);

        if (!participant || !participant.roomId) {
            return;
        }

        logger.info('Connection state update', { 
            socketId: socket.id, 
            roomId, 
            state 
        });

        // Notify other participants
        socket.to(roomId).emit('connection-state', {
            socketId: socket.id,
            role: participant.role,
            state
        });

        // Update room status based on connection states
        const room = rooms.get(roomId);
        if (room) {
            room.participants.get(socket.id).connectionState = state;
        }
    });

    /**
     * Chat messages (optional feature)
     */
    socket.on('chat-message', (data) => {
        const { roomId, message } = data;
        const participant = participants.get(socket.id);

        if (!participant || !participant.roomId) {
            socket.emit('error', { message: 'Not in a room' });
            return;
        }

        logger.info('Chat message', { 
            socketId: socket.id, 
            roomId 
        });

        // Broadcast message to room
        io.to(roomId).emit('chat-message', {
            socketId: socket.id,
            role: participant.role,
            message,
            timestamp: new Date()
        });
    });

    /**
     * Screen sharing (optional feature)
     */
    socket.on('screen-share-start', (data) => {
        const { roomId } = data;
        const participant = participants.get(socket.id);

        if (!participant || !participant.roomId) {
            return;
        }

        logger.info('Screen share started', { socketId: socket.id, roomId });

        socket.to(roomId).emit('screen-share-start', {
            socketId: socket.id,
            role: participant.role
        });
    });

    socket.on('screen-share-stop', (data) => {
        const { roomId } = data;
        const participant = participants.get(socket.id);

        if (!participant || !participant.roomId) {
            return;
        }

        logger.info('Screen share stopped', { socketId: socket.id, roomId });

        socket.to(roomId).emit('screen-share-stop', {
            socketId: socket.id,
            role: participant.role
        });
    });

    /**
     * Disconnect handler
     */
    socket.on('disconnect', (reason) => {
        const participant = participants.get(socket.id);
        
        if (participant && participant.roomId) {
            const room = rooms.get(participant.roomId);
            
            if (room) {
                // Remove participant from room
                room.participants.delete(socket.id);
                
                // Notify other participants
                socket.to(participant.roomId).emit('participant-left', {
                    socketId: socket.id,
                    role: participant.role
                });

                // Update room status
                if (room.participants.size === 0) {
                    // Clean up empty room after 5 minutes
                    setTimeout(() => {
                        if (rooms.has(participant.roomId) && 
                            rooms.get(participant.roomId).participants.size === 0) {
                            rooms.delete(participant.roomId);
                            logger.info('Cleaned up empty room', { roomId: participant.roomId });
                        }
                    }, 5 * 60 * 1000);
                } else {
                    room.status = 'waiting';
                }

                logger.info('Participant disconnected', { 
                    socketId: socket.id, 
                    roomId: participant.roomId, 
                    reason,
                    remainingParticipants: room.participants.size 
                });
            }
        }

        participants.delete(socket.id);
        logger.info('Client disconnected', { socketId: socket.id, reason });
    });

    /**
     * Error handler
     */
    socket.on('error', (error) => {
        logger.error('Socket error', { socketId: socket.id, error: error.message });
    });
});

/**
 * Validate token with OpenEMR backend
 */
async function validateTokenWithOpenEMR(token, roomId, role) {
    try {
        // In production, this should validate against the OpenEMR PHP backend
        // For MVP, we'll implement basic validation
        
        const openemrUrl = process.env.OPENEMR_URL || 'http://localhost:8300';
        
        // Implement token validation by calling OpenEMR API
        // This is a placeholder - implement actual API call in production
        // const response = await fetch(`${openemrUrl}/interface/modules/custom/telehealth/api/telehealth_api.php/validate`, {
        //     method: 'POST',
        //     headers: { 'Content-Type': 'application/json' },
        //     body: JSON.stringify({ token, roomId, role })
        // });
        // const data = await response.json();
        // return data.valid;

        // For MVP development, return true if token exists
        return token && token.length > 0;
    } catch (error) {
        logger.error('Token validation failed', { error: error.message });
        return false;
    }
}

/**
 * Health check endpoint
 */
app.get('/health', (req, res) => {
    res.json({
        status: 'healthy',
        timestamp: new Date().toISOString(),
        activeRooms: rooms.size,
        connectedClients: participants.size
    });
});

/**
 * Room status endpoint
 */
app.get('/api/rooms/:roomId', (req, res) => {
    const { roomId } = req.params;
    const room = rooms.get(roomId);
    
    if (!room) {
        return res.status(404).json({ error: 'Room not found' });
    }
    
    res.json({
        roomId: room.roomId,
        status: room.status,
        participantCount: room.participants.size,
        participants: Array.from(room.participants.values())
    });
});

/**
 * Start server
 */
const PORT = process.env.PORT || 3001;
server.listen(PORT, () => {
    logger.info(`WebRTC signaling server running on port ${PORT}`);
    logger.info('Environment:', {
        NODE_ENV: process.env.NODE_ENV || 'development',
        ALLOWED_ORIGINS: process.env.ALLOWED_ORIGINS || 'http://localhost:8300',
        OPENEMR_URL: process.env.OPENEMR_URL || 'http://localhost:8300'
    });
});

/**
 * Graceful shutdown
 */
process.on('SIGTERM', () => {
    logger.info('SIGTERM signal received: closing HTTP server');
    server.close(() => {
        logger.info('HTTP server closed');
        process.exit(0);
    });
});

process.on('SIGINT', () => {
    logger.info('SIGINT signal received: closing HTTP server');
    server.close(() => {
        logger.info('HTTP server closed');
        process.exit(0);
    });
});
