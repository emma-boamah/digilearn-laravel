/**
 * DigiLearn WebRTC Streaming & Media Engine
 * Manages camera, microphone, screen sharing, peer connections, ICE/TURN configuration, and resilient signaling.
 */

export class ClassroomMediaEngine {
    constructor(options = {}) {
        this.roomId = options.roomId;
        this.userId = Number(options.userId || 0);
        this.userName = options.userName || 'Participant';
        this.onStreamAdded = options.onStreamAdded || null;
        this.onStreamRemoved = options.onStreamRemoved || null;
        this.onSignal = options.onSignal || null;
        this.onScreenShareEnded = options.onScreenShareEnded || null;
        this.onMediaError = options.onMediaError || null;

        this.localStream = null;
        this.screenStream = null;
        this.peerConnections = {}; // Keyed by remote user ID
        this.pendingCandidates = {}; // Queued ICE candidates before remoteDescription is set
        this.makingOffer = {}; // Track offer creation per peer for glare prevention

        this.isAudioMuted = false;
        this.isVideoMuted = false;
        this.isScreenSharing = false;

        this.iceServers = Array.isArray(options.iceServers) && options.iceServers.length > 0
            ? options.iceServers
            : [
                { urls: 'stun:stun.l.google.com:19302' },
                { urls: 'stun:stun1.l.google.com:19302' },
                { urls: 'stun:stun2.l.google.com:19302' },
            ];
    }

    /**
     * Fetch fresh ICE (STUN + TURN) servers from backend API.
     */
    async refreshIceServers() {
        if (!this.roomId) return this.iceServers;
        try {
            const response = await fetch(`/api/classroom/${this.roomId}/ice-servers`, {
                headers: { Accept: 'application/json' },
            });
            if (response.ok) {
                const data = await response.json();
                if (Array.isArray(data.iceServers) && data.iceServers.length > 0) {
                    this.iceServers = data.iceServers;
                }
            }
        } catch (err) {
            console.warn('Could not refresh ICE servers, using defaults:', err);
        }
        return this.iceServers;
    }

    /**
     * Initialize local user media (Webcam + Mic), with audio-only & receive-only fallbacks.
     */
    async startLocalMedia(videoElementId) {
        if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
            const err = new Error('Camera and microphone access requires a secure browser context (HTTPS or localhost).');
            if (this.onMediaError) this.onMediaError(err);
            throw err;
        }

        try {
            this.localStream = await navigator.mediaDevices.getUserMedia({
                video: {
                    width: { ideal: 1280 },
                    height: { ideal: 720 },
                    facingMode: 'user',
                },
                audio: {
                    echoCancellation: true,
                    noiseSuppression: true,
                    autoGainControl: true,
                },
            });
            this.isVideoMuted = false;
            this.isAudioMuted = false;
        } catch (fullErr) {
            // Fallback to audio-only if webcam is unavailable or denied
            try {
                this.localStream = await navigator.mediaDevices.getUserMedia({
                    video: false,
                    audio: {
                        echoCancellation: true,
                        noiseSuppression: true,
                        autoGainControl: true,
                    },
                });
                this.isVideoMuted = true;
                this.isAudioMuted = false;
                if (this.onMediaError) {
                    this.onMediaError(new Error('Camera unavailable — joined in audio-only mode.'));
                }
            } catch (audioErr) {
                this.localStream = null;
                this.isVideoMuted = true;
                this.isAudioMuted = true;
                if (this.onMediaError) {
                    this.onMediaError(audioErr);
                }
                throw audioErr;
            }
        }

        this.attachLocalVideo(videoElementId);
        this.syncLocalTracksToPeers();

        return this.localStream;
    }

    attachLocalVideo(videoElementId) {
        const localVideo = document.getElementById(videoElementId);
        if (localVideo && this.localStream) {
            localVideo.srcObject = this.localStream;
            localVideo.muted = true;
            localVideo.play().catch(e => console.warn('Local play autoplay warning:', e));
        }
    }

    syncLocalTracksToPeers() {
        if (!this.localStream) return;

        for (const peerId in this.peerConnections) {
            const pc = this.peerConnections[peerId];
            let needsNegotiation = false;

            this.localStream.getTracks().forEach((track) => {
                const existingSender = pc.getSenders().find(s => s.track && s.track.kind === track.kind);
                if (existingSender) {
                    if (!this.isScreenSharing || track.kind !== 'video') {
                        existingSender.replaceTrack(track);
                    }
                } else {
                    pc.addTrack(track, this.localStream);
                    needsNegotiation = true;
                }
            });

            if (needsNegotiation) {
                this.createOffer(peerId);
            }
        }
    }

    toggleAudio() {
        if (!this.localStream) return this.isAudioMuted;
        const audioTracks = this.localStream.getAudioTracks();
        if (audioTracks.length > 0) {
            this.isAudioMuted = !this.isAudioMuted;
            audioTracks.forEach(t => { t.enabled = !this.isAudioMuted; });
        }
        return this.isAudioMuted;
    }

    setAudioMuted(muted) {
        this.isAudioMuted = Boolean(muted);
        if (this.localStream) {
            this.localStream.getAudioTracks().forEach(t => { t.enabled = !this.isAudioMuted; });
        }
        return this.isAudioMuted;
    }

    toggleVideo() {
        if (!this.localStream) return this.isVideoMuted;
        const videoTracks = this.localStream.getVideoTracks();
        if (videoTracks.length > 0) {
            this.isVideoMuted = !this.isVideoMuted;
            videoTracks.forEach(t => { t.enabled = !this.isVideoMuted; });
        }
        return this.isVideoMuted;
    }

    /**
     * Start / Stop Screen Sharing
     */
    async toggleScreenShare(screenVideoElementId) {
        if (this.isScreenSharing) {
            this.stopScreenShare();
            return false;
        }

        try {
            this.screenStream = await navigator.mediaDevices.getDisplayMedia({
                video: { cursor: 'always' },
                audio: false,
            });

            this.isScreenSharing = true;
            const screenTrack = this.screenStream.getVideoTracks()[0];

            screenTrack.onended = () => {
                this.stopScreenShare();
                if (this.onScreenShareEnded) {
                    this.onScreenShareEnded();
                }
            };

            const screenVideo = document.getElementById(screenVideoElementId);
            if (screenVideo) {
                screenVideo.srcObject = this.screenStream;
                screenVideo.play().catch(() => {});
            }

            // Replace video track or add & renegotiate when user had no webcam
            for (const peerId in this.peerConnections) {
                const pc = this.peerConnections[peerId];
                const videoSender = pc.getSenders().find(s => s.track && s.track.kind === 'video');
                if (videoSender) {
                    await videoSender.replaceTrack(screenTrack);
                } else {
                    pc.addTrack(screenTrack, this.screenStream);
                    await this.createOffer(peerId);
                }
            }

            if (this.onSignal) {
                this.onSignal('screen-share-start', { userId: this.userId });
            }

            return true;
        } catch (err) {
            console.error('Screen sharing error or cancelled:', err);
            return false;
        }
    }

    stopScreenShare() {
        if (!this.isScreenSharing && !this.screenStream) return;

        if (this.screenStream) {
            this.screenStream.getTracks().forEach(track => track.stop());
            this.screenStream = null;
        }
        this.isScreenSharing = false;

        const webcamTrack = this.localStream ? this.localStream.getVideoTracks()[0] : null;
        for (const peerId in this.peerConnections) {
            const pc = this.peerConnections[peerId];
            const videoSender = pc.getSenders().find(s => s.track && s.track.kind === 'video');
            if (videoSender) {
                if (webcamTrack) {
                    videoSender.replaceTrack(webcamTrack).catch(() => {});
                } else {
                    try {
                        pc.removeTrack(videoSender);
                        this.createOffer(peerId);
                    } catch (e) {
                        // Ignore cleanup error
                    }
                }
            }
        }

        if (this.onSignal) {
            this.onSignal('screen-share-stop', { userId: this.userId });
        }
    }

    /**
     * Create Peer Connection for a participant (supports receive-only when camera/mic unavailable).
     */
    createPeerConnection(remoteUserId, isInitiator = false) {
        const key = String(remoteUserId);
        if (this.peerConnections[key]) {
            return this.peerConnections[key];
        }

        const pc = new RTCPeerConnection({ iceServers: this.iceServers });
        this.pendingCandidates[key] = this.pendingCandidates[key] || [];

        const hasLocalAudio = this.localStream && this.localStream.getAudioTracks().length > 0;
        const hasLocalVideo = this.localStream && this.localStream.getVideoTracks().length > 0;

        if (this.localStream) {
            this.localStream.getTracks().forEach(track => {
                pc.addTrack(track, this.localStream);
            });
        }

        // Ensure receive-only transceivers exist if local stream lacks audio/video
        if (!hasLocalAudio) {
            pc.addTransceiver('audio', { direction: 'recvonly' });
        }
        if (!hasLocalVideo && !this.isScreenSharing) {
            pc.addTransceiver('video', { direction: 'recvonly' });
        }

        if (this.isScreenSharing && this.screenStream) {
            const screenTrack = this.screenStream.getVideoTracks()[0];
            const videoSender = pc.getSenders().find(s => s.track && s.track.kind === 'video');
            if (videoSender && screenTrack) {
                videoSender.replaceTrack(screenTrack).catch(() => {});
            } else if (screenTrack) {
                pc.addTrack(screenTrack, this.screenStream);
            }
        }

        pc.ontrack = (event) => {
            const stream = event.streams && event.streams[0]
                ? event.streams[0]
                : new MediaStream([event.track]);
            if (this.onStreamAdded) {
                this.onStreamAdded(Number(remoteUserId), stream);
            }
        };

        pc.onicecandidate = (event) => {
            if (event.candidate && this.onSignal) {
                this.onSignal('ice-candidate', {
                    candidate: event.candidate,
                    targetUserId: Number(remoteUserId),
                }, Number(remoteUserId));
            }
        };

        pc.oniceconnectionstatechange = () => {
            if (pc.iceConnectionState === 'failed' && typeof pc.restartIce === 'function') {
                pc.restartIce();
            }
        };

        pc.onconnectionstatechange = () => {
            if (pc.connectionState === 'failed' || pc.connectionState === 'closed') {
                if (this.onStreamRemoved) {
                    this.onStreamRemoved(Number(remoteUserId));
                }
                delete this.peerConnections[key];
                delete this.pendingCandidates[key];
            }
        };

        this.peerConnections[key] = pc;

        if (isInitiator) {
            this.createOffer(Number(remoteUserId));
        }

        return pc;
    }

    async createOffer(remoteUserId) {
        const key = String(remoteUserId);
        const pc = this.peerConnections[key];
        if (!pc) return;

        try {
            this.makingOffer[key] = true;
            const offer = await pc.createOffer();
            await pc.setLocalDescription(offer);

            if (this.onSignal) {
                this.onSignal('offer', {
                    sdp: pc.localDescription,
                    targetUserId: Number(remoteUserId),
                }, Number(remoteUserId));
            }
        } catch (err) {
            console.error('Error creating offer:', err);
        } finally {
            this.makingOffer[key] = false;
        }
    }

    async handleOffer(remoteUserId, sdp) {
        const key = String(remoteUserId);
        let pc = this.peerConnections[key];
        if (!pc) {
            pc = this.createPeerConnection(Number(remoteUserId), false);
        }

        const isPolite = this.userId < Number(remoteUserId);
        const offerCollision = this.makingOffer[key] || pc.signalingState !== 'stable';

        if (offerCollision && !isPolite) {
            return;
        }

        try {
            if (offerCollision && isPolite) {
                await pc.setLocalDescription({ type: 'rollback' });
            }
            await pc.setRemoteDescription(new RTCSessionDescription(sdp));
            await this.flushPendingCandidates(key);

            const answer = await pc.createAnswer();
            await pc.setLocalDescription(answer);

            if (this.onSignal) {
                this.onSignal('answer', {
                    sdp: pc.localDescription,
                    targetUserId: Number(remoteUserId),
                }, Number(remoteUserId));
            }
        } catch (err) {
            console.error('Error handling offer:', err);
        }
    }

    async handleAnswer(remoteUserId, sdp) {
        const key = String(remoteUserId);
        const pc = this.peerConnections[key];
        if (!pc) return;

        try {
            if (pc.signalingState === 'have-local-offer') {
                await pc.setRemoteDescription(new RTCSessionDescription(sdp));
                await this.flushPendingCandidates(key);
            }
        } catch (err) {
            console.error('Error handling answer:', err);
        }
    }

    async handleIceCandidate(remoteUserId, candidate) {
        const key = String(remoteUserId);
        let pc = this.peerConnections[key];
        if (!pc) {
            pc = this.createPeerConnection(Number(remoteUserId), false);
        }

        if (!candidate) return;

        if (!pc.remoteDescription || !pc.remoteDescription.type) {
            this.pendingCandidates[key] = this.pendingCandidates[key] || [];
            this.pendingCandidates[key].push(candidate);
            return;
        }

        try {
            await pc.addIceCandidate(new RTCIceCandidate(candidate));
        } catch (err) {
            console.error('Error adding ICE candidate:', err);
        }
    }

    async flushPendingCandidates(key) {
        const pc = this.peerConnections[key];
        const queued = this.pendingCandidates[key] || [];
        this.pendingCandidates[key] = [];

        for (const candidate of queued) {
            try {
                await pc.addIceCandidate(new RTCIceCandidate(candidate));
            } catch (err) {
                console.warn('Error flushing queued ICE candidate:', err);
            }
        }
    }

    closePeerConnection(remoteUserId) {
        const key = String(remoteUserId);
        if (this.peerConnections[key]) {
            this.peerConnections[key].close();
            delete this.peerConnections[key];
        }
        delete this.pendingCandidates[key];
        delete this.makingOffer[key];
    }

    cleanup() {
        if (this.localStream) {
            this.localStream.getTracks().forEach(t => t.stop());
            this.localStream = null;
        }
        if (this.screenStream) {
            this.screenStream.getTracks().forEach(t => t.stop());
            this.screenStream = null;
        }
        for (const peerId in this.peerConnections) {
            this.peerConnections[peerId].close();
        }
        this.peerConnections = {};
        this.pendingCandidates = {};
        this.makingOffer = {};
    }
}
