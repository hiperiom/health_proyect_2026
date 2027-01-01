import {
    OpenVidu,
    type ConnectionEvent,
    type Publisher,
    type Session,
    type SignalEvent,
    type StreamEvent,
    type Subscriber,
} from 'openvidu-browser';
import { getCurrentAppName } from '@/composables/useAppName';
import type {
    MediaPermissionError,
    OpenViduConnectionPayload,
    RemotePeerPresence,
    RoomChatMessage,
} from '@/types/telemedicine';

function getCookie(name: string): string | null {
    if (typeof document === 'undefined') {
        return null;
    }

    const match = document.cookie
        .split('; ')
        .find((row) => row.startsWith(`${name}=`));

    return match ? decodeURIComponent(match.split('=').slice(1).join('=')) : null;
}

/**
 * Real-time JSON fetch wrapper for Laravel 13 CSRF-protected AJAX endpoints.
 * Never triggers an Inertia navigation or page reload so the OpenVidu
 * MediaStream stays completely uninterrupted.
 */
export async function telemedicineJsonRequest<T>(
    url: string,
    method: 'POST' | 'PATCH' | 'DELETE',
    body?: Record<string, unknown>,
): Promise<T> {
    const xsrfToken = getCookie('XSRF-TOKEN');
    const metaCsrf =
        typeof document !== 'undefined'
            ? document
                  .querySelector('meta[name="csrf-token"]')
                  ?.getAttribute('content')
            : null;

    const headers: Record<string, string> = {
        Accept: 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
    };

    if (body !== undefined) {
        headers['Content-Type'] = 'application/json';
    }
    if (xsrfToken) {
        headers['X-XSRF-TOKEN'] = xsrfToken;
    } else if (metaCsrf) {
        headers['X-CSRF-TOKEN'] = metaCsrf;
    }

    const response = await fetch(url, {
        method,
        credentials: 'same-origin',
        headers,
        body: body !== undefined ? JSON.stringify(body) : undefined,
    });

    const data = await response.json().catch(() => ({}));

    if (!response.ok) {
        const firstValidationError =
            data?.errors && typeof data.errors === 'object'
                ? Object.values(data.errors as Record<string, string[]>)[0]?.[0]
                : null;
        throw new Error(
            firstValidationError ||
                data?.message ||
                `Error del servidor (${response.status})`,
        );
    }

    return data as T;
}

/**
 * Classifies browser getUserMedia / getDisplayMedia errors into actionable Spanish guidance.
 */
export function classifyMediaError(error: unknown): MediaPermissionError {
    const name =
        error && typeof error === 'object' && 'name' in error
            ? String((error as { name: string }).name)
            : '';

    if (
        typeof window !== 'undefined' &&
        !window.isSecureContext &&
        window.location.hostname !== 'localhost' &&
        window.location.hostname !== '127.0.0.1'
    ) {
        return {
            code: 'SecurityError',
            title: 'Se requiere conexión segura (HTTPS)',
            description:
                'El navegador bloquea el acceso a cámara y micrófono fuera de HTTPS o localhost.',
            recoverySteps: [
                `Accede a ${getCurrentAppName()} mediante HTTPS con certificado válido.`,
                'Puedes continuar documentando la consulta en el panel clínico lateral.',
            ],
        };
    }

    if (name === 'NotAllowedError' || name === 'PermissionDeniedError') {
        return {
            code: 'NotAllowedError',
            title: 'Permiso de cámara o micrófono denegado',
            description:
                'El navegador rechazó el acceso a tus dispositivos de audio/video.',
            recoverySteps: [
                'Haz clic en el ícono de candado o cámara en la barra de direcciones del navegador.',
                'Cambia Cámara y Micrófono a "Permitir" y presiona "Reintentar dispositivos".',
            ],
        };
    }

    if (name === 'NotFoundError' || name === 'DevicesNotFoundError') {
        return {
            code: 'NotFoundError',
            title: 'No se detectó cámara ni micrófono',
            description:
                'Tu equipo no reporta dispositivos multimedia conectados o habilitados.',
            recoverySteps: [
                'Verifica que la cámara web o auriculares estén conectados correctamente.',
                'Puedes continuar la consulta en modo sin cámara y documentar en el panel clínico.',
            ],
        };
    }

    if (name === 'NotReadableError' || name === 'TrackStartError') {
        return {
            code: 'NotReadableError',
            title: 'Cámara o micrófono en uso por otra aplicación',
            description:
                'Otra pestaña o programa (Zoom, Meet, Teams) está bloqueando el hardware.',
            recoverySteps: [
                'Cierra otras aplicaciones que usen la cámara o el micrófono.',
                'Haz clic en "Reintentar dispositivos" para retomar la señal.',
            ],
        };
    }

    return {
        code: 'Unknown',
        title: 'No se pudo iniciar audio/video local',
        description:
            'El navegador no pudo inicializar los dispositivos multimedia solicitados.',
        recoverySteps: [
            'Comprueba los permisos del navegador y vuelve a intentarlo.',
            'El panel clínico lateral sigue 100% operativo para guardar notas, récipes y órdenes.',
        ],
    };
}

export async function requestLocalMediaStream(options: {
    video: boolean;
    audio: boolean;
}): Promise<MediaStream> {
    if (
        typeof navigator === 'undefined' ||
        !navigator.mediaDevices ||
        typeof navigator.mediaDevices.getUserMedia !== 'function'
    ) {
        const err = new Error('MediaDevices API no disponible');
        err.name = 'NotFoundError';
        throw err;
    }

    return navigator.mediaDevices.getUserMedia({
        video: options.video
            ? {
                  width: { ideal: 1280 },
                  height: { ideal: 720 },
                  facingMode: 'user',
              }
            : false,
        audio: options.audio
            ? {
                  echoCancellation: true,
                  noiseSuppression: true,
              }
            : false,
    });
}

export async function requestScreenShareStream(): Promise<MediaStream> {
    if (
        typeof navigator === 'undefined' ||
        !navigator.mediaDevices ||
        typeof navigator.mediaDevices.getDisplayMedia !== 'function'
    ) {
        const err = new Error('Compartir pantalla no está soportado en este navegador');
        err.name = 'NotFoundError';
        throw err;
    }

    return navigator.mediaDevices.getDisplayMedia({
        video: { frameRate: { ideal: 15, max: 30 } },
        audio: false,
    });
}

/**
 * Rewrites an OpenVidu v2 connection token URL to target the current page origin
 * (`wss://host` or `ws://host`) so traffic flows through the Nginx `/openvidu`
 * WebSocket proxy without mixed-content or self-signed certificate errors.
 */
export function normalizeOpenViduTokenForBrowser(rawToken: string): string {
    if (typeof window === 'undefined') {
        return rawToken;
    }

    try {
        const parsed = new URL(rawToken);
        const wsProtocol =
            window.location.protocol === 'https:' ? 'wss:' : 'ws:';

        return `${wsProtocol}//${window.location.host}${parsed.search}`;
    } catch {
        return rawToken;
    }
}

function parseOpenViduConnectionData(
    connectionId: string,
    rawData: string | undefined,
): RemotePeerPresence {
    let name = 'Participante';
    let role: 'doctor' | 'guest' = 'guest';

    if (rawData) {
        const fragments = rawData.split('%/%');

        for (const fragment of fragments) {
            const trimmed = fragment.trim();

            if (!trimmed) {
                continue;
            }

            try {
                const parsed = JSON.parse(trimmed) as {
                    name?: unknown;
                    role?: unknown;
                };

                if (typeof parsed.name === 'string' && parsed.name.trim()) {
                    name = parsed.name.trim();
                }

                if (parsed.role === 'doctor') {
                    role = 'doctor';
                } else if (
                    parsed.role === 'guest' ||
                    parsed.role === 'patient'
                ) {
                    role = 'guest';
                }
            } catch {
                // ignore malformed metadata fragment
            }
        }
    }

    return {
        peerId: connectionId,
        role,
        name,
        hasVideo: false,
        hasAudio: false,
        isScreenSharing: false,
    };
}

/**
 * Real OpenVidu v2 browser SDK handle (`openvidu-browser`).
 * Manages WebRTC signaling, publisher/subscriber streams, presence,
 * chat signals, and session-status events over the Nginx `/openvidu` proxy.
 */
export class OpenViduSessionHandle {
    private ov: OpenVidu | null = null;
    private session: Session | null = null;
    private publisher: Publisher | null = null;
    private subscribers = new Map<string, Subscriber>();
    private remotePeers = new Map<string, RemotePeerPresence>();
    private activeVideoTrackId: string | null = null;
    private activeAudioTrackId: string | null = null;
    private publisherHasVideo = false;
    private publisherHasAudio = false;
    private pendingStream: MediaStream | null = null;
    private connected = false;
    private syncInFlight: Promise<void> = Promise.resolve();
    private selfParticipant: { role: 'doctor' | 'guest'; name: string } = {
        role: 'guest',
        name: 'Participante',
    };

    isConnected(): boolean {
        return this.connected && this.session !== null;
    }

    async connect(
        connection: OpenViduConnectionPayload,
        participant: { role: 'doctor' | 'guest'; name: string },
        callbacks: {
            onStateChange: (
                state: 'connected' | 'local_preview' | 'disconnected',
                detail: string,
            ) => void;
            onRemotePeerChange?: (peer: RemotePeerPresence | null) => void;
            onRemoteStream?: (stream: MediaStream | null) => void;
            onChatMessage?: (message: RoomChatMessage) => void;
            onSessionStatus?: (status: 'active' | 'completed') => void;
        },
        initialStream: MediaStream | null = null,
    ): Promise<boolean> {
        this.disconnect();
        this.selfParticipant = participant;
        this.pendingStream = initialStream;

        if (connection.mode !== 'openvidu' || !connection.token) {
            callbacks.onStateChange(
                'local_preview',
                connection.warning ||
                    'Sala en modo de prueba local (servidor de videollamada no configurado).',
            );

            return false;
        }

        const ov = new OpenVidu();
        ov.enableProdMode();
        const session = ov.initSession();

        this.ov = ov;
        this.session = session;

        const emitPrimaryRemotePeer = (): void => {
            const first = this.remotePeers.values().next().value ?? null;
            callbacks.onRemotePeerChange?.(first);
        };

        session.on('connectionCreated', (event: ConnectionEvent) => {
            const cid = event.connection.connectionId;

            if (cid === session.connection?.connectionId) {
                return;
            }

            const peer = parseOpenViduConnectionData(
                cid,
                event.connection.data,
            );
            this.remotePeers.set(cid, peer);
            emitPrimaryRemotePeer();
        });

        session.on('connectionDestroyed', (event: ConnectionEvent) => {
            const cid = event.connection.connectionId;

            if (!this.remotePeers.has(cid)) {
                return;
            }

            this.remotePeers.delete(cid);
            this.subscribers.delete(cid);

            if (this.subscribers.size === 0) {
                callbacks.onRemoteStream?.(null);
            }

            emitPrimaryRemotePeer();
        });

        session.on('streamCreated', (event: StreamEvent) => {
            const cid = event.stream.connection.connectionId;

            if (cid === session.connection?.connectionId) {
                return;
            }

            const subscriber = session.subscribe(event.stream, undefined);
            this.subscribers.set(cid, subscriber);

            const peer =
                this.remotePeers.get(cid) ??
                parseOpenViduConnectionData(cid, event.stream.connection.data);
            peer.hasVideo = event.stream.hasVideo;
            peer.hasAudio = event.stream.hasAudio;
            this.remotePeers.set(cid, peer);
            emitPrimaryRemotePeer();

            subscriber.on('streamPlaying', () => {
                callbacks.onRemoteStream?.(
                    subscriber.stream.getMediaStream(),
                );
            });

            // Immediately surface stream if media tracks are already populated.
            try {
                const mediaStream = subscriber.stream.getMediaStream();

                if (mediaStream && mediaStream.getTracks().length > 0) {
                    callbacks.onRemoteStream?.(mediaStream);
                }
            } catch {
                // streamPlaying will fire once media arrives
            }
        });

        session.on('streamDestroyed', (event: StreamEvent) => {
            const cid = event.stream.connection.connectionId;
            this.subscribers.delete(cid);

            const peer = this.remotePeers.get(cid);

            if (peer) {
                peer.hasVideo = false;
                peer.hasAudio = false;
                this.remotePeers.set(cid, peer);
                emitPrimaryRemotePeer();
            }

            if (this.subscribers.size === 0) {
                callbacks.onRemoteStream?.(null);
            }
        });

        session.on('signal:chat', (event: SignalEvent) => {
            if (event.from?.connectionId === session.connection?.connectionId) {
                return;
            }

            if (!event.data) {
                return;
            }

            try {
                const message = JSON.parse(event.data) as RoomChatMessage;

                if (message && typeof message.text === 'string') {
                    callbacks.onChatMessage?.(message);
                }
            } catch {
                // ignore malformed chat payload
            }
        });

        session.on('signal:session-status', (event: SignalEvent) => {
            if (event.from?.connectionId === session.connection?.connectionId) {
                return;
            }

            if (event.data === 'active' || event.data === 'completed') {
                callbacks.onSessionStatus?.(event.data);
            }
        });

        session.on('sessionDisconnected', () => {
            this.connected = false;
        });

        try {
            const browserToken = normalizeOpenViduTokenForBrowser(
                connection.token,
            );
            await session.connect(
                browserToken,
                JSON.stringify({
                    name: participant.name,
                    role: participant.role,
                }),
            );

            this.connected = true;
            callbacks.onStateChange(
                'connected',
                `Conectado a OpenVidu (${connection.session_id})`,
            );

            if (this.pendingStream) {
                await this.syncOutboundStream(this.pendingStream);
            }

            return true;
        } catch {
            this.disconnect();
            callbacks.onStateChange(
                'local_preview',
                'No se pudo establecer enlace WebRTC con OpenVidu. Continuando en vista previa local.',
            );

            return false;
        }
    }

    async syncOutboundStream(stream: MediaStream | null): Promise<void> {
        this.pendingStream = stream;

        this.syncInFlight = this.syncInFlight
            .then(async () => {
                if (!this.isConnected() || !this.session || !this.ov) {
                    return;
                }

                const targetStream = this.pendingStream;
                const videoTrack =
                    targetStream
                        ?.getVideoTracks()
                        .find((t) => t.readyState === 'live') ?? null;
                const audioTrack =
                    targetStream
                        ?.getAudioTracks()
                        .find((t) => t.readyState === 'live') ?? null;

                const wantVideo = videoTrack !== null;
                const wantAudio = audioTrack !== null;

                if (!wantVideo && !wantAudio) {
                    if (this.publisher) {
                        try {
                            await this.session.unpublish(this.publisher);
                        } catch {
                            // ignore
                        }
                        this.publisher = null;
                        this.activeVideoTrackId = null;
                        this.activeAudioTrackId = null;
                        this.publisherHasVideo = false;
                        this.publisherHasAudio = false;
                    }

                    return;
                }

                if (
                    this.publisher &&
                    this.publisherHasVideo === wantVideo &&
                    this.publisherHasAudio === wantAudio
                ) {
                    if (
                        videoTrack &&
                        videoTrack.id !== this.activeVideoTrackId
                    ) {
                        await this.publisher.replaceTrack(videoTrack);
                        this.activeVideoTrackId = videoTrack.id;
                    }

                    if (
                        audioTrack &&
                        audioTrack.id !== this.activeAudioTrackId
                    ) {
                        await this.publisher.replaceTrack(audioTrack);
                        this.activeAudioTrackId = audioTrack.id;
                    }

                    if (videoTrack) {
                        void this.publisher.publishVideo(videoTrack.enabled);
                    }

                    if (audioTrack) {
                        this.publisher.publishAudio(audioTrack.enabled);
                    }

                    return;
                }

                if (this.publisher) {
                    try {
                        await this.session.unpublish(this.publisher);
                    } catch {
                        // ignore
                    }
                    this.publisher = null;
                }

                const publisher = await this.ov.initPublisherAsync(undefined, {
                    videoSource: videoTrack ?? false,
                    audioSource: audioTrack ?? false,
                    publishAudio: Boolean(audioTrack?.enabled),
                    publishVideo: Boolean(videoTrack?.enabled),
                    mirror: false,
                });

                await this.session.publish(publisher);
                this.publisher = publisher;
                this.activeVideoTrackId = videoTrack?.id ?? null;
                this.activeAudioTrackId = audioTrack?.id ?? null;
                this.publisherHasVideo = wantVideo;
                this.publisherHasAudio = wantAudio;
            })
            .catch(() => {
                // Keep session alive even if track replacement fails transiently
            });

        await this.syncInFlight;
    }

    setAudioEnabled(enabled: boolean): void {
        if (this.publisher && this.publisherHasAudio) {
            this.publisher.publishAudio(enabled);
        }
    }

    setVideoEnabled(enabled: boolean): void {
        if (this.publisher && this.publisherHasVideo) {
            void this.publisher.publishVideo(enabled);
        }
    }

    sendChatMessage(
        text: string,
        senderName?: string,
        senderRole?: 'doctor' | 'guest',
    ): RoomChatMessage | null {
        if (!this.isConnected() || !this.session) {
            return null;
        }

        const msg: RoomChatMessage = {
            id: `msg-${Date.now()}-${Math.random().toString(36).slice(2, 7)}`,
            senderName: senderName ?? this.selfParticipant.name,
            senderRole: senderRole ?? this.selfParticipant.role,
            text,
            sentAt: new Date().toLocaleTimeString('es-VE', {
                hour: '2-digit',
                minute: '2-digit',
            }),
        };

        void this.session
            .signal({
                type: 'chat',
                data: JSON.stringify(msg),
            })
            .catch(() => {
                // ignore signal send failures
            });

        return msg;
    }

    broadcastSessionStatus(status: 'active' | 'completed'): void {
        if (!this.isConnected() || !this.session) {
            return;
        }

        void this.session
            .signal({
                type: 'session-status',
                data: status,
            })
            .catch(() => {
                // ignore signal send failures
            });
    }

    disconnect(): void {
        this.connected = false;
        this.publisher = null;
        this.activeVideoTrackId = null;
        this.activeAudioTrackId = null;
        this.publisherHasVideo = false;
        this.publisherHasAudio = false;
        this.subscribers.clear();
        this.remotePeers.clear();

        if (this.session) {
            try {
                this.session.disconnect();
            } catch {
                // ignore
            }
            this.session = null;
        }

        this.ov = null;
    }
}

type BridgeMessage =
    | {
          type: 'hello' | 'welcome' | 'state-update';
          peer: RemotePeerPresence;
          targetPeerId?: string;
      }
    | {
          type: 'bye';
          peerId: string;
      }
    | {
          type: 'session-status';
          peerId: string;
          status: 'active' | 'completed';
      }
    | {
          type: 'chat-message';
          peerId: string;
          message: RoomChatMessage;
      }
    | {
          type: 'rtc-offer';
          peerId: string;
          targetPeerId: string;
          sdp: RTCSessionDescriptionInit;
      }
    | {
          type: 'rtc-answer';
          peerId: string;
          targetPeerId: string;
          sdp: RTCSessionDescriptionInit;
      }
    | {
          type: 'rtc-ice';
          peerId: string;
          targetPeerId: string;
          candidate: RTCIceCandidateInit;
      };

/**
 * Real-time two-tab WebRTC P2P + presence bridge using BroadcastChannel.
 * Enables live doctor <-> patient/guest video, audio, screen-share, chat,
 * and session-status testing across two tabs in the same browser even
 * before an external OpenVidu Server is attached.
 */
export class LocalRoomPeerBridge {
    private channel: BroadcastChannel | null = null;
    private peerConnection: RTCPeerConnection | null = null;
    private remotePeerId: string | null = null;
    private localStream: MediaStream | null = null;
    private heartbeatTimer: ReturnType<typeof setInterval> | null = null;
    private selfPresence: RemotePeerPresence;
    private beforeUnloadHandler: (() => void) | null = null;

    private callbacks: {
        onPeerChange: (peer: RemotePeerPresence | null) => void;
        onRemoteStream: (stream: MediaStream | null) => void;
        onSessionStatus?: (status: 'active' | 'completed') => void;
        onChatMessage?: (message: RoomChatMessage) => void;
    };

    constructor(
        private readonly roomId: string,
        role: 'doctor' | 'guest',
        name: string,
        callbacks: {
            onPeerChange: (peer: RemotePeerPresence | null) => void;
            onRemoteStream: (stream: MediaStream | null) => void;
            onSessionStatus?: (status: 'active' | 'completed') => void;
            onChatMessage?: (message: RoomChatMessage) => void;
        },
    ) {
        this.selfPresence = {
            peerId: `${role}-${Math.random().toString(36).slice(2, 9)}`,
            role,
            name,
            hasVideo: false,
            hasAudio: false,
            isScreenSharing: false,
        };
        this.callbacks = callbacks;
    }

    start(): void {
        if (typeof window === 'undefined' || typeof BroadcastChannel === 'undefined') {
            return;
        }

        this.stop();
        this.channel = new BroadcastChannel(`medicalapp-telemedicine-${this.roomId}`);
        this.channel.onmessage = (event: MessageEvent<BridgeMessage>) => {
            void this.handleMessage(event.data);
        };

        this.post({ type: 'hello', peer: this.selfPresence });

        this.heartbeatTimer = setInterval(() => {
            this.post({ type: 'state-update', peer: this.selfPresence });
        }, 4000);

        this.beforeUnloadHandler = () => {
            this.post({ type: 'bye', peerId: this.selfPresence.peerId });
        };
        window.addEventListener('beforeunload', this.beforeUnloadHandler);
    }

    updateSelf(patch: Partial<Omit<RemotePeerPresence, 'peerId' | 'role'>>): void {
        this.selfPresence = {
            ...this.selfPresence,
            ...patch,
        };
        this.post({ type: 'state-update', peer: this.selfPresence });
    }

    setOutboundStream(stream: MediaStream | null): void {
        this.localStream = stream;
        if (this.remotePeerId) {
            void this.syncTracksAndNegotiate();
        }
    }

    broadcastSessionStatus(status: 'active' | 'completed'): void {
        this.post({
            type: 'session-status',
            peerId: this.selfPresence.peerId,
            status,
        });
    }

    sendChatMessage(text: string): RoomChatMessage {
        const message: RoomChatMessage = {
            id: `msg-${Date.now()}-${Math.random().toString(36).slice(2, 6)}`,
            senderName: this.selfPresence.name,
            senderRole: this.selfPresence.role,
            text: text.trim(),
            sentAt: new Date().toLocaleTimeString('es-VE', {
                hour: '2-digit',
                minute: '2-digit',
            }),
        };

        this.post({
            type: 'chat-message',
            peerId: this.selfPresence.peerId,
            message,
        });

        return message;
    }

    stop(): void {
        if (this.heartbeatTimer) {
            clearInterval(this.heartbeatTimer);
            this.heartbeatTimer = null;
        }
        if (this.beforeUnloadHandler && typeof window !== 'undefined') {
            window.removeEventListener('beforeunload', this.beforeUnloadHandler);
            this.beforeUnloadHandler = null;
        }
        if (this.channel) {
            this.post({ type: 'bye', peerId: this.selfPresence.peerId });
            try {
                this.channel.close();
            } catch {
                // ignore
            }
            this.channel = null;
        }
        this.closePeerConnection();
        this.remotePeerId = null;
        this.callbacks.onPeerChange(null);
        this.callbacks.onRemoteStream(null);
    }

    private post(message: BridgeMessage): void {
        try {
            this.channel?.postMessage(message);
        } catch {
            // ignore
        }
    }

    private closePeerConnection(): void {
        if (this.peerConnection) {
            try {
                this.peerConnection.close();
            } catch {
                // ignore
            }
            this.peerConnection = null;
        }
    }

    private ensurePeerConnection(targetPeerId: string): RTCPeerConnection | null {
        if (typeof RTCPeerConnection === 'undefined') {
            return null;
        }

        if (this.peerConnection && this.remotePeerId === targetPeerId) {
            return this.peerConnection;
        }

        this.closePeerConnection();
        this.remotePeerId = targetPeerId;

        const pc = new RTCPeerConnection({
            iceServers: [{ urls: 'stun:stun.l.google.com:19302' }],
        });

        pc.onicecandidate = (event) => {
            if (event.candidate && this.remotePeerId) {
                this.post({
                    type: 'rtc-ice',
                    peerId: this.selfPresence.peerId,
                    targetPeerId: this.remotePeerId,
                    candidate: event.candidate.toJSON(),
                });
            }
        };

        pc.ontrack = (event) => {
            const [stream] = event.streams;
            if (stream) {
                this.callbacks.onRemoteStream(stream);
            }
        };

        pc.onconnectionstatechange = () => {
            if (
                pc.connectionState === 'failed' ||
                pc.connectionState === 'disconnected' ||
                pc.connectionState === 'closed'
            ) {
                this.callbacks.onRemoteStream(null);
            }
        };

        this.attachLocalTracksTo(pc);
        this.peerConnection = pc;

        return pc;
    }

    private attachLocalTracksTo(pc: RTCPeerConnection): void {
        const existingSenders = pc.getSenders();
        for (const sender of existingSenders) {
            try {
                pc.removeTrack(sender);
            } catch {
                // ignore
            }
        }

        if (!this.localStream) {
            return;
        }

        for (const track of this.localStream.getTracks()) {
            try {
                pc.addTrack(track, this.localStream);
            } catch {
                // ignore
            }
        }
    }

    private async syncTracksAndNegotiate(): Promise<void> {
        if (!this.remotePeerId) {
            return;
        }

        const pc = this.ensurePeerConnection(this.remotePeerId);
        if (!pc) {
            return;
        }

        this.attachLocalTracksTo(pc);

        // Negotiate when we have tracks or we are the doctor initiator
        if (this.selfPresence.role === 'doctor' || this.localStream) {
            try {
                const offer = await pc.createOffer({
                    offerToReceiveAudio: true,
                    offerToReceiveVideo: true,
                });
                await pc.setLocalDescription(offer);
                this.post({
                    type: 'rtc-offer',
                    peerId: this.selfPresence.peerId,
                    targetPeerId: this.remotePeerId,
                    sdp: offer,
                });
            } catch {
                // WebRTC negotiation failed in headless/no-media browser; presence bridge stays active
            }
        }
    }

    private async handleMessage(msg: BridgeMessage): Promise<void> {
        if (!msg) {
            return;
        }

        if (msg.type === 'hello') {
            if (msg.peer.peerId === this.selfPresence.peerId) {
                return;
            }
            if (msg.peer.role === this.selfPresence.role) {
                return;
            }

            this.remotePeerId = msg.peer.peerId;
            this.callbacks.onPeerChange(msg.peer);
            this.post({
                type: 'welcome',
                peer: this.selfPresence,
                targetPeerId: msg.peer.peerId,
            });

            if (this.selfPresence.role === 'doctor') {
                await this.syncTracksAndNegotiate();
            }
            return;
        }

        if (msg.type === 'welcome' || msg.type === 'state-update') {
            if (msg.peer.peerId === this.selfPresence.peerId) {
                return;
            }
            if (msg.peer.role === this.selfPresence.role) {
                return;
            }

            const isNewPeer = this.remotePeerId !== msg.peer.peerId;
            this.remotePeerId = msg.peer.peerId;
            this.callbacks.onPeerChange(msg.peer);

            if (isNewPeer && this.selfPresence.role === 'doctor') {
                await this.syncTracksAndNegotiate();
            }
            return;
        }

        if (msg.type === 'bye') {
            if (msg.peerId === this.remotePeerId) {
                this.closePeerConnection();
                this.remotePeerId = null;
                this.callbacks.onPeerChange(null);
                this.callbacks.onRemoteStream(null);
            }
            return;
        }

        if (msg.type === 'session-status') {
            if (msg.peerId !== this.selfPresence.peerId) {
                this.callbacks.onSessionStatus?.(msg.status);
            }
            return;
        }

        if (msg.type === 'chat-message') {
            if (msg.peerId !== this.selfPresence.peerId) {
                this.callbacks.onChatMessage?.(msg.message);
            }
            return;
        }

        if (msg.type === 'rtc-offer') {
            if (msg.targetPeerId !== this.selfPresence.peerId) {
                return;
            }

            const pc = this.ensurePeerConnection(msg.peerId);
            if (!pc) {
                return;
            }

            try {
                await pc.setRemoteDescription(new RTCSessionDescription(msg.sdp));
                const answer = await pc.createAnswer();
                await pc.setLocalDescription(answer);
                this.post({
                    type: 'rtc-answer',
                    peerId: this.selfPresence.peerId,
                    targetPeerId: msg.peerId,
                    sdp: answer,
                });
            } catch {
                // ignore WebRTC race
            }
            return;
        }

        if (msg.type === 'rtc-answer') {
            if (msg.targetPeerId !== this.selfPresence.peerId || !this.peerConnection) {
                return;
            }

            try {
                await this.peerConnection.setRemoteDescription(
                    new RTCSessionDescription(msg.sdp),
                );
            } catch {
                // ignore
            }
            return;
        }

        if (msg.type === 'rtc-ice') {
            if (msg.targetPeerId !== this.selfPresence.peerId || !this.peerConnection) {
                return;
            }

            try {
                await this.peerConnection.addIceCandidate(
                    new RTCIceCandidate(msg.candidate),
                );
            } catch {
                // ignore
            }
        }
    }
}
