/**
 * DigiLearn Virtual Classroom Master App
 * Glues Alpine.js UI, Fabric Whiteboard, WebRTC MediaEngine, and Laravel Echo together.
 */

import { VirtualWhiteboard } from './whiteboard.js';
import { ClassroomMediaEngine } from './webrtc.js';

export function virtualClassroom(config = {}) {
    return {
        roomId: config.roomId || '',
        currentUser: config.user || {},
        isTutor: !!config.isTutor,
        topic: config.topic || 'Interactive Session',
        gradeLevel: config.gradeLevel || 'General',
        isLocked: !!config.isLocked,
        isEnded: !!config.isEnded,
        leaveRedirectUrl: config.leaveRedirectUrl || '/dashboard',
        iceServers: Array.isArray(config.iceServers) ? config.iceServers : [],
        whiteboardState: config.whiteboardState || null,
        startedAt: config.startedAt || null,

        // Classroom stage & drawer state
        activeStage: 'whiteboard', // 'whiteboard', 'video-grid', 'screen-share'
        isSidebarOpen: true,
        activeSidebarTab: 'chat', // 'chat', 'participants', 'materials', 'math'
        connectionStatus: 'connecting', // 'connecting', 'connected', 'offline'
        mediaNotice: '',
        sessionElapsed: '00:00',
        timerHandle: null,

        // Media state
        isAudioMuted: false,
        isVideoMuted: false,
        isScreenSharing: false,
        remotePresenterId: null,
        isHandRaised: false,
        mutedAudioUsers: {},
        mutedVideoUsers: {},

        // Whiteboard state
        activeWhiteboardTool: 'pen',
        whiteboardColor: '#2677B8',
        whiteboardWidth: 3,
        pdfCurrentPage: 1,
        pdfTotalPages: 1,
        hasPdfLoaded: false,

        // Participants, streams & chat
        participants: [],
        remoteStreams: {}, // keyed by userId
        messages: Array.isArray(config.initialMessages) ? config.initialMessages : [],
        newMessage: '',
        raisedHands: [],
        showChatEmojiPicker: false,
        showReactionPicker: false,
        activeEmojiCategory: 'classroom',
        floatingReactions: [],
        lastReactionSentAt: 0,
        emojiCategories: {
            classroom: ['👏', '👍', '❤️', '🎉', '🙌', '💡', '🔥', '✅', '❓', '✋', '🤩', '💯'],
            expressions: ['😊', '😄', '😅', '🤔', '🧐', '😮', '🥳', '😎', '🙏', '🤝', '👀', '💪'],
            study: ['📚', '📝', '✏️', '🎓', '📐', '🧮', '🔬', '🧪', '💻', '🧠', '⭐', '🏆'],
        },
        quickReactions: ['👏', '👍', '❤️', '🎉', '💡', '❓'],

        // Math formula helper
        mathInput: '\\frac{-b \\pm \\sqrt{b^2 - 4ac}}{2a}',
        mathPreviewHtml: '',

        // Materials state
        uploadedMaterials: Array.isArray(config.initialMaterials) ? config.initialMaterials : [],
        isUploadingMaterial: false,

        // Engine instances
        whiteboard: null,
        mediaEngine: null,
        joinedChannel: null,

        get remoteParticipants() {
            const seen = new Set();
            return this.participants.filter((p) => {
                if (Number(p.id) === Number(this.currentUser.id) || seen.has(p.id)) {
                    return false;
                }
                seen.add(p.id);
                return true;
            });
        },

        async init() {
            this.startSessionTimer();
            this.updateMathPreview();
            this.scrollChatToBottom();

            if (this.isEnded) {
                this.connectionStatus = 'offline';
                return;
            }

            this.initWhiteboard();
            await this.initMedia();
            this.initEcho();

            window.addEventListener('beforeunload', () => {
                this.notifyLeaveBeacon();
            });
        },

        startSessionTimer() {
            const startMs = this.startedAt ? Date.parse(this.startedAt) : Date.now();
            const updateTimer = () => {
                const elapsedSec = Math.max(0, Math.floor((Date.now() - startMs) / 1000));
                const hrs = Math.floor(elapsedSec / 3600);
                const mins = Math.floor((elapsedSec % 3600) / 60);
                const secs = elapsedSec % 60;
                const pad = (n) => String(n).padStart(2, '0');
                this.sessionElapsed = hrs > 0
                    ? `${pad(hrs)}:${pad(mins)}:${pad(secs)}`
                    : `${pad(mins)}:${pad(secs)}`;
            };
            updateTimer();
            this.timerHandle = setInterval(updateTimer, 1000);
        },

        initWhiteboard() {
            if (typeof fabric === 'undefined' && window.fabric) {
                window.fabric = fabric;
            }

            this.whiteboard = new VirtualWhiteboard('whiteboard-canvas', {
                roomId: this.roomId,
                userId: this.currentUser.id,
                userName: this.currentUser.name,
                isTutor: this.isTutor,
                initialState: this.whiteboardState,
                onSync: (action, data, snapshot) => this.broadcastWhiteboardAction(action, data, snapshot),
                onPageChange: (page, total, hasPdf) => {
                    this.pdfCurrentPage = page;
                    this.pdfTotalPages = total;
                    this.hasPdfLoaded = hasPdf;
                },
            });
        },

        async initMedia() {
            this.mediaEngine = new ClassroomMediaEngine({
                roomId: this.roomId,
                userId: this.currentUser.id,
                userName: this.currentUser.name,
                iceServers: this.iceServers,
                onStreamAdded: (remoteUserId, stream) => this.handleRemoteStreamAdded(remoteUserId, stream),
                onStreamRemoved: (remoteUserId) => this.handleRemoteStreamRemoved(remoteUserId),
                onSignal: (type, payload, targetUserId) => this.sendSignal(type, payload, targetUserId),
                onScreenShareEnded: () => {
                    this.isScreenSharing = false;
                    const screenVideo = document.getElementById('screen-video-feed');
                    if (screenVideo) screenVideo.srcObject = null;
                    if (this.activeStage === 'screen-share') {
                        this.setStage('whiteboard');
                    }
                },
                onMediaError: (err) => {
                    this.mediaNotice = err.message || 'Could not access microphone/camera. You can still view and chat.';
                },
            });

            await this.mediaEngine.refreshIceServers();
            await this.retryLocalMedia();
        },

        async retryLocalMedia() {
            if (!this.mediaEngine) return;
            this.mediaNotice = '';
            try {
                await this.mediaEngine.startLocalMedia('local-video-preview');
                this.isAudioMuted = this.mediaEngine.isAudioMuted;
                this.isVideoMuted = this.mediaEngine.isVideoMuted;
            } catch (e) {
                this.isAudioMuted = true;
                this.isVideoMuted = true;
            }
        },

        initEcho() {
            if (!window.Echo) {
                this.connectionStatus = 'offline';
                console.warn('Laravel Echo is not loaded on window.');
                return;
            }

            this.connectionStatus = 'connecting';
            this.joinedChannel = window.Echo.join(`classroom.${this.roomId}`)
                .here((users) => {
                    this.connectionStatus = 'connected';
                    this.participants = users;
                    users.forEach((user) => {
                        if (Number(user.id) !== Number(this.currentUser.id)) {
                            const amInitiator = Number(this.currentUser.id) > Number(user.id);
                            this.mediaEngine.createPeerConnection(user.id, amInitiator);
                        }
                    });
                    this.$nextTick(() => this.attachAllRemoteStreams());
                })
                .joining((user) => {
                    if (!this.participants.some(p => Number(p.id) === Number(user.id))) {
                        this.participants.push(user);
                    }
                    this.addSystemMessage(`${user.name} joined the classroom.`);
                    const amInitiator = Number(this.currentUser.id) > Number(user.id);
                    this.mediaEngine.createPeerConnection(user.id, amInitiator);
                    this.$nextTick(() => this.attachAllRemoteStreams());
                })
                .leaving((user) => {
                    this.participants = this.participants.filter((p) => Number(p.id) !== Number(user.id));
                    this.raisedHands = this.raisedHands.filter((u) => Number(u.id) !== Number(user.id));
                    this.addSystemMessage(`${user.name} left the classroom.`);
                    this.handleRemoteStreamRemoved(user.id);
                    if (this.mediaEngine) {
                        this.mediaEngine.closePeerConnection(user.id);
                    }
                    if (Number(this.remotePresenterId) === Number(user.id)) {
                        this.remotePresenterId = null;
                    }
                })
                .error((err) => {
                    console.error('Presence channel error:', err);
                    this.connectionStatus = 'offline';
                })
                .listen('.classroom.signal', (e) => {
                    this.handleIncomingSignal(e);
                })
                .listen('.classroom.message', (e) => {
                    if (!this.messages.some(m => String(m.id) === String(e.message.id))) {
                        this.messages.push(e.message);
                        this.scrollChatToBottom();
                    }
                })
                .listen('.classroom.whiteboard', (e) => {
                    if (this.whiteboard) {
                        this.whiteboard.handleRemoteAction(e.action, e.data);
                    }
                });
        },

        // Stage Switcher
        setStage(stage) {
            this.activeStage = stage;
            if (stage === 'whiteboard' && this.whiteboard) {
                setTimeout(() => this.whiteboard.resizeCanvas(), 100);
            } else if (stage === 'video-grid') {
                this.$nextTick(() => {
                    if (this.mediaEngine) {
                        this.mediaEngine.attachLocalVideo('local-video-preview');
                    }
                    this.attachAllRemoteStreams();
                });
            } else if (stage === 'screen-share') {
                this.$nextTick(() => this.attachPresenterScreenStream());
            }
        },

        // Whiteboard Tool Actions
        selectTool(tool) {
            this.activeWhiteboardTool = tool;
            if (this.whiteboard) this.whiteboard.setTool(tool);
        },

        setWhiteboardColor(color) {
            this.whiteboardColor = color;
            if (this.whiteboard) this.whiteboard.setColor(color);
        },

        setWhiteboardWidth(width) {
            this.whiteboardWidth = width;
            if (this.whiteboard) this.whiteboard.setWidth(width);
        },

        clearWhiteboard() {
            if (confirm('Are you sure you want to clear the whiteboard for all participants?')) {
                if (this.whiteboard) this.whiteboard.clearCanvas(true);
            }
        },

        undoWhiteboard() {
            if (this.whiteboard) this.whiteboard.undo();
        },

        redoWhiteboard() {
            if (this.whiteboard) this.whiteboard.redo();
        },

        prevPdfPage() {
            if (this.whiteboard) this.whiteboard.prevPdfPage();
        },

        nextPdfPage() {
            if (this.whiteboard) this.whiteboard.nextPdfPage();
        },

        // Math Formula Tool
        updateMathPreview() {
            if (window.katex && this.mathInput.trim()) {
                try {
                    this.mathPreviewHtml = window.katex.renderToString(this.mathInput, {
                        displayMode: true,
                        throwOnError: false,
                    });
                } catch (e) {
                    this.mathPreviewHtml = `<span style="color: red;">Invalid LaTeX: ${e.message}</span>`;
                }
            }
        },

        insertMathOntoWhiteboard() {
            if (!this.mathInput.trim()) return;
            if (this.whiteboard) {
                this.whiteboard.insertMathFormula(this.mathInput);
                this.setStage('whiteboard');
            }
        },

        // Material Upload (PDF / Slides)
        async uploadMaterial(event) {
            const file = event.target.files[0];
            if (!file) return;

            const formData = new FormData();
            formData.append('file', file);

            this.isUploadingMaterial = true;
            try {
                const response = await fetch(`/api/classroom/${this.roomId}/upload-material`, {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                    },
                    body: formData,
                });
                const res = await response.json();
                if (res.status === 'success') {
                    this.uploadedMaterials.push(res.material || res);
                    if (res.mime === 'application/pdf' && this.whiteboard) {
                        await this.whiteboard.loadPdf(res.url, true, 1);
                        this.setStage('whiteboard');
                    }
                }
            } catch (err) {
                console.error('Upload failed:', err);
                alert('Upload failed. Please check the file size and format.');
            } finally {
                this.isUploadingMaterial = false;
                event.target.value = '';
            }
        },

        async openMaterialOnBoard(mat) {
            if (mat.mime === 'application/pdf' && this.whiteboard) {
                await this.whiteboard.loadPdf(mat.url, true, 1);
                this.setStage('whiteboard');
            } else {
                window.open(mat.url, '_blank');
            }
        },

        // WebRTC Media Controls
        toggleAudio() {
            if (this.mediaEngine) {
                this.isAudioMuted = this.mediaEngine.toggleAudio();
                this.sendSignal('mic-toggle', { muted: this.isAudioMuted });
            }
        },

        toggleVideo() {
            if (this.mediaEngine) {
                this.isVideoMuted = this.mediaEngine.toggleVideo();
                this.sendSignal('camera-toggle', { muted: this.isVideoMuted });
            }
        },

        async toggleScreenShare() {
            if (!this.mediaEngine) return;
            this.isScreenSharing = await this.mediaEngine.toggleScreenShare('screen-video-feed');
            if (this.isScreenSharing) {
                this.remotePresenterId = null;
                this.setStage('screen-share');
            } else {
                const screenVideo = document.getElementById('screen-video-feed');
                if (screenVideo) screenVideo.srcObject = null;
                this.setStage('whiteboard');
            }
        },

        toggleHandRaise() {
            this.isHandRaised = !this.isHandRaised;
            this.sendSignal('hand-raise', {
                raised: this.isHandRaised,
                userId: this.currentUser.id,
                userName: this.currentUser.name,
            });
            if (this.isHandRaised) {
                this.addSystemMessage(`${this.currentUser.name} raised their hand.`);
            }
        },

        hasRaisedHand(userId) {
            return this.raisedHands.some(u => Number(u.id) === Number(userId));
        },

        isUserAudioMuted(userId) {
            return !!this.mutedAudioUsers[userId];
        },

        isUserVideoMuted(userId) {
            return !!this.mutedVideoUsers[userId];
        },

        // Host Moderation Actions
        muteParticipant(userId) {
            if (!this.isTutor) return;
            this.sendSignal('mute-request', { reason: 'host_mute' }, Number(userId));
            this.addSystemMessage('Mute request sent to participant.');
        },

        muteAllParticipants() {
            if (!this.isTutor) return;
            this.sendSignal('mute-all', { reason: 'host_mute_all' });
            this.addSystemMessage('Requested all participants to mute microphones.');
        },

        kickParticipant(user) {
            if (!this.isTutor) return;
            if (!confirm(`Remove ${user.name} from this classroom session?`)) return;
            this.sendSignal('kick-user', { userId: Number(user.id) }, Number(user.id));
            this.participants = this.participants.filter(p => Number(p.id) !== Number(user.id));
            this.handleRemoteStreamRemoved(user.id);
            if (this.mediaEngine) this.mediaEngine.closePeerConnection(user.id);
        },

        async toggleRoomLock() {
            if (!this.isTutor) return;
            try {
                const response = await fetch(`/api/classroom/${this.roomId}/lock`, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                    },
                    body: JSON.stringify({ is_locked: !this.isLocked }),
                });
                const res = await response.json();
                if (res.status === 'success') {
                    this.isLocked = !!res.is_locked;
                    this.addSystemMessage(this.isLocked ? 'Classroom locked by host.' : 'Classroom unlocked for entry.');
                }
            } catch (e) {
                console.error('Could not toggle room lock:', e);
            }
        },

        copyInviteLink() {
            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(window.location.href).then(() => {
                    this.addSystemMessage('Classroom invite link copied to clipboard.');
                });
            }
        },

        async endSessionForAll() {
            if (!this.isTutor) return;
            if (!confirm('End this live classroom session for everyone?')) return;

            try {
                const response = await fetch(`/api/classroom/${this.roomId}/end`, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                    },
                });
                const res = await response.json();
                this.isEnded = true;
                if (this.mediaEngine) this.mediaEngine.cleanup();
                if (res.redirect) {
                    window.location.href = res.redirect;
                }
            } catch (e) {
                console.error('Could not end classroom session:', e);
            }
        },

        toggleChatEmojiPicker() {
            this.showChatEmojiPicker = !this.showChatEmojiPicker;
            if (this.showChatEmojiPicker) {
                this.showReactionPicker = false;
            }
        },

        toggleReactionPicker() {
            this.showReactionPicker = !this.showReactionPicker;
            if (this.showReactionPicker) {
                this.showChatEmojiPicker = false;
            }
        },

        insertEmojiToChat(emoji) {
            const input = this.$refs?.chatInput;
            if (input && typeof input.selectionStart === 'number') {
                const start = input.selectionStart;
                const end = input.selectionEnd ?? start;
                const current = this.newMessage || '';
                this.newMessage = current.slice(0, start) + emoji + current.slice(end);
                this.$nextTick(() => {
                    const cursorPos = start + emoji.length;
                    input.focus();
                    input.setSelectionRange(cursorPos, cursorPos);
                });
            } else {
                this.newMessage = (this.newMessage || '') + emoji;
            }
        },

        isEmojiOnlyMessage(text) {
            if (!text) return false;
            const stripped = String(text).replace(/\s+/g, '');
            if (!stripped) return false;
            return /^(?:[\p{Emoji_Presentation}\p{Extended_Pictographic}\uFE0F\u200D]){1,3}$/u.test(stripped);
        },

        sendQuickReaction(emoji) {
            const now = Date.now();
            if (now - this.lastReactionSentAt < 350) return;
            this.lastReactionSentAt = now;

            this.spawnFloatingReaction(emoji, this.currentUser.name || 'You');
            this.sendSignal('reaction', { emoji });
        },

        spawnFloatingReaction(emoji, senderName) {
            if (!emoji) return;
            const id = 'rx-' + Date.now() + '-' + Math.random().toString(36).slice(2, 7);
            const offsetPct = 10 + Math.floor(Math.random() * 68);

            if (this.floatingReactions.length >= 16) {
                this.floatingReactions.shift();
            }

            this.floatingReactions.push({
                id,
                emoji,
                senderName: senderName || 'Participant',
                offsetPct,
            });

            setTimeout(() => {
                this.floatingReactions = this.floatingReactions.filter((item) => item.id !== id);
            }, 2100);
        },

        // Chat Actions
        async sendMessage() {
            if (!this.newMessage.trim()) return;

            this.showChatEmojiPicker = false;
            const msgText = this.newMessage.trim();
            this.newMessage = '';

            try {
                const response = await fetch(`/api/classroom/${this.roomId}/message`, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                    },
                    body: JSON.stringify({ message: msgText }),
                });
                const res = await response.json();
                if (res.status === 'success' && res.message && !this.messages.some(m => String(m.id) === String(res.message.id))) {
                    this.messages.push(res.message);
                    this.scrollChatToBottom();
                }
            } catch (err) {
                console.error('Failed to send message:', err);
            }
        },

        addSystemMessage(text) {
            this.messages.push({
                id: 'sys-' + Math.random().toString(36).substring(2, 9),
                is_system: true,
                content: text,
                created_at: new Date().toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' }),
            });
            this.scrollChatToBottom();
        },

        scrollChatToBottom() {
            setTimeout(() => {
                const el = document.getElementById('chat-messages-container');
                if (el) el.scrollTop = el.scrollHeight;
            }, 50);
        },

        // Signal Dispatcher & Handler
        async sendSignal(type, payload, targetUserId = null) {
            try {
                await fetch(`/api/classroom/${this.roomId}/signal`, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                    },
                    body: JSON.stringify({
                        type: type,
                        payload: payload,
                        targetUserId: targetUserId,
                    }),
                });
            } catch (e) {
                console.error('Signaling error:', e);
            }
        },

        async broadcastWhiteboardAction(action, data, snapshot = null) {
            try {
                await fetch(`/api/classroom/${this.roomId}/whiteboard`, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                    },
                    body: JSON.stringify({
                        action: action,
                        data: data,
                        snapshot: snapshot,
                    }),
                });
            } catch (e) {
                console.error('Whiteboard sync error:', e);
            }
        },

        handleIncomingSignal(e) {
            if (e.targetUserId && Number(e.targetUserId) !== Number(this.currentUser.id)) {
                return;
            }

            const senderId = Number(e.sender.id);
            if (senderId === Number(this.currentUser.id) && e.type !== 'session-ended') {
                return;
            }

            if (e.type === 'offer') {
                this.mediaEngine.handleOffer(senderId, e.payload.sdp);
            } else if (e.type === 'answer') {
                this.mediaEngine.handleAnswer(senderId, e.payload.sdp);
            } else if (e.type === 'ice-candidate') {
                this.mediaEngine.handleIceCandidate(senderId, e.payload.candidate);
            } else if (e.type === 'mic-toggle') {
                this.mutedAudioUsers[senderId] = !!e.payload?.muted;
            } else if (e.type === 'camera-toggle') {
                this.mutedVideoUsers[senderId] = !!e.payload?.muted;
            } else if (e.type === 'mute-request' || e.type === 'mute-all') {
                if (this.mediaEngine && (!this.isTutor || e.type === 'mute-request')) {
                    this.isAudioMuted = this.mediaEngine.setAudioMuted(true);
                    this.sendSignal('mic-toggle', { muted: true });
                    this.addSystemMessage('Your microphone was muted by the host.');
                }
            } else if (e.type === 'kick-user') {
                if (this.mediaEngine) this.mediaEngine.cleanup();
                alert('You have been removed from this classroom session by the host.');
                window.location.href = this.leaveRedirectUrl;
            } else if (e.type === 'room-lock') {
                this.isLocked = !!e.payload?.is_locked;
                this.addSystemMessage(this.isLocked ? 'Room locked by host.' : 'Room unlocked by host.');
            } else if (e.type === 'session-ended') {
                this.isEnded = true;
                if (this.mediaEngine) this.mediaEngine.cleanup();
                this.addSystemMessage('The host has ended this classroom session.');
            } else if (e.type === 'material-uploaded' && e.payload?.material) {
                const mat = e.payload.material;
                if (!this.uploadedMaterials.some(m => m.url === mat.url)) {
                    this.uploadedMaterials.push(mat);
                    this.addSystemMessage(`${e.sender.name} shared ${mat.filename}.`);
                }
            } else if (e.type === 'hand-raise') {
                if (e.payload?.raised) {
                    if (!this.hasRaisedHand(senderId)) {
                        this.raisedHands.push(e.sender);
                    }
                    this.addSystemMessage(`${e.sender.name} raised their hand.`);
                } else {
                    this.raisedHands = this.raisedHands.filter(u => Number(u.id) !== senderId);
                }
            } else if (e.type === 'reaction' && e.payload?.emoji) {
                this.spawnFloatingReaction(String(e.payload.emoji).slice(0, 16), e.sender?.name || 'Participant');
            } else if (e.type === 'screen-share-start') {
                this.remotePresenterId = senderId;
                this.setStage('screen-share');
                this.addSystemMessage(`${e.sender.name} started sharing screen.`);
            } else if (e.type === 'screen-share-stop') {
                if (Number(this.remotePresenterId) === senderId) {
                    this.remotePresenterId = null;
                    const screenVideo = document.getElementById('screen-video-feed');
                    if (screenVideo && !this.isScreenSharing) screenVideo.srcObject = null;
                }
                this.setStage('whiteboard');
                this.addSystemMessage(`${e.sender.name} stopped sharing screen.`);
            }
        },

        handleRemoteStreamAdded(remoteUserId, stream) {
            this.remoteStreams = {
                ...this.remoteStreams,
                [Number(remoteUserId)]: stream,
            };
            this.$nextTick(() => {
                this.attachAllRemoteStreams();
                this.attachPresenterScreenStream();
            });
        },

        handleRemoteStreamRemoved(remoteUserId) {
            const updated = { ...this.remoteStreams };
            delete updated[Number(remoteUserId)];
            this.remoteStreams = updated;
        },

        attachAllRemoteStreams() {
            for (const [id, stream] of Object.entries(this.remoteStreams)) {
                const video = document.getElementById(`peer-video-${id}`);
                if (video && video.srcObject !== stream) {
                    video.srcObject = stream;
                    video.play().catch(() => {});
                }
            }
        },

        attachPresenterScreenStream() {
            const screenVideo = document.getElementById('screen-video-feed');
            if (!screenVideo) return;

            if (this.isScreenSharing && this.mediaEngine?.screenStream) {
                screenVideo.srcObject = this.mediaEngine.screenStream;
                screenVideo.play().catch(() => {});
            } else if (this.remotePresenterId && this.remoteStreams[this.remotePresenterId]) {
                screenVideo.srcObject = this.remoteStreams[this.remotePresenterId];
                screenVideo.play().catch(() => {});
            }
        },

        notifyLeaveBeacon() {
            const token = document.querySelector('meta[name="csrf-token"]')?.content || '';
            if (navigator.sendBeacon) {
                const formData = new FormData();
                formData.append('_token', token);
                navigator.sendBeacon(`/api/classroom/${this.roomId}/leave`, formData);
            }
        },

        async leaveClassroom() {
            if (!confirm('Are you sure you want to leave the virtual classroom?')) return;
            if (this.timerHandle) clearInterval(this.timerHandle);
            if (this.mediaEngine) this.mediaEngine.cleanup();
            try {
                await fetch(`/api/classroom/${this.roomId}/leave`, {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                    },
                });
            } catch (e) {
                // Continue navigation cleanly
            }
            window.location.href = this.leaveRedirectUrl;
        },
    };
}

window.virtualClassroom = virtualClassroom;

if (window.Alpine) {
    window.Alpine.data('virtualClassroom', virtualClassroom);
} else {
    document.addEventListener('alpine:init', () => {
        if (window.Alpine) {
            window.Alpine.data('virtualClassroom', virtualClassroom);
        }
    });
}
