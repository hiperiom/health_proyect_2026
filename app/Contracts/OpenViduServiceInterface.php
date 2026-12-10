<?php

namespace App\Contracts;

use App\Models\TelemedicineSession;
use App\Models\User;

interface OpenViduServiceInterface
{
    /**
     * Ensure an OpenVidu session exists on OpenVidu Server and return its sessionId.
     *
     * @return array{
     *     session_id: string,
     *     mode: 'openvidu'|'local_preview',
     *     server_configured: bool,
     *     warning: string|null
     * }
     */
    public function ensureSession(TelemedicineSession $session): array;

    /**
     * Generate an OpenVidu WebRTC connection token for an authorized participant.
     *
     * @return array{
     *     session_id: string,
     *     connection_id: string|null,
     *     token: string|null,
     *     role: 'PUBLISHER'|'SUBSCRIBER',
     *     mode: 'openvidu'|'local_preview',
     *     server_url: string|null,
     *     server_configured: bool,
     *     warning: string|null
     * }
     */
    public function createConnectionToken(TelemedicineSession $session, User $participant, string $participantRole): array;

    /**
     * Generate an OpenVidu WebRTC connection token for an invited guest / patient joining by secure link.
     *
     * @return array{
     *     session_id: string,
     *     connection_id: string|null,
     *     token: string|null,
     *     role: 'PUBLISHER'|'SUBSCRIBER',
     *     mode: 'openvidu'|'local_preview',
     *     server_url: string|null,
     *     server_configured: bool,
     *     warning: string|null
     * }
     */
    public function createGuestConnectionToken(TelemedicineSession $session, string $guestName): array;

    /**
     * Gracefully close a session on OpenVidu Server when a consultation ends.
     */
    public function closeSession(TelemedicineSession $session): bool;
}
