<?php

namespace App\Services\Telemedicine;

use App\Contracts\OpenViduServiceInterface;
use App\Models\TelemedicineSession;
use App\Models\User;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class OpenViduService implements OpenViduServiceInterface
{
    public function ensureSession(TelemedicineSession $session): array
    {
        $sessionId = $session->openvidu_session_id;
        $config = $this->resolveConfig();

        if (! $config['configured']) {
            return [
                'session_id' => $sessionId,
                'mode' => 'local_preview',
                'server_configured' => false,
                'warning' => 'OPENVIDU_URL / OPENVIDU_SECRET no configurados. Operando en modo vista previa WebRTC local.',
            ];
        }

        try {
            $response = $this->httpClient($config)->post('/openvidu/api/sessions', [
                'customSessionId' => $sessionId,
            ]);

            if ($response->successful() || $response->status() === 409) {
                $resolvedId = $response->json('id') ?: $sessionId;

                return [
                    'session_id' => (string) $resolvedId,
                    'mode' => 'openvidu',
                    'server_configured' => true,
                    'warning' => null,
                ];
            }

            Log::warning('OpenVidu session creation returned unexpected status', [
                'session_id' => $sessionId,
                'status' => $response->status(),
            ]);

            return [
                'session_id' => $sessionId,
                'mode' => 'local_preview',
                'server_configured' => true,
                'warning' => 'OpenVidu Server respondió con estado HTTP '.$response->status().'. Usando vista previa local.',
            ];
        } catch (Throwable $exception) {
            Log::warning('OpenVidu session creation failed', [
                'session_id' => $sessionId,
                'error' => $exception->getMessage(),
            ]);

            return [
                'session_id' => $sessionId,
                'mode' => 'local_preview',
                'server_configured' => true,
                'warning' => 'No se pudo contactar a OpenVidu Server. Usando vista previa local de cámara y micrófono.',
            ];
        }
    }

    public function createConnectionToken(
        TelemedicineSession $session,
        User $participant,
        string $participantRole,
    ): array {
        $ensured = $this->ensureSession($session);
        $config = $this->resolveConfig();

        if ($ensured['mode'] !== 'openvidu' || ! $config['configured']) {
            return [
                'session_id' => $ensured['session_id'],
                'connection_id' => null,
                'token' => null,
                'role' => 'PUBLISHER',
                'mode' => 'local_preview',
                'server_url' => $config['url'] !== '' ? $config['url'] : null,
                'server_configured' => $ensured['server_configured'],
                'warning' => $ensured['warning'],
            ];
        }

        try {
            $serverData = json_encode([
                'userId' => $participant->id,
                'name' => $participant->name,
                'role' => $participantRole,
                'consultationCode' => $session->code,
            ], JSON_THROW_ON_ERROR);

            $response = $this->httpClient($config)->post(
                '/openvidu/api/sessions/'.rawurlencode($ensured['session_id']).'/connection',
                [
                    'type' => 'WEBRTC',
                    'role' => 'PUBLISHER',
                    'data' => $serverData,
                ],
            );

            if ($response->successful()) {
                return [
                    'session_id' => $ensured['session_id'],
                    'connection_id' => $response->json('id') ? (string) $response->json('id') : null,
                    'token' => $response->json('token') ? (string) $response->json('token') : null,
                    'role' => 'PUBLISHER',
                    'mode' => 'openvidu',
                    'server_url' => $config['url'],
                    'server_configured' => true,
                    'warning' => null,
                ];
            }

            Log::warning('OpenVidu connection token creation returned unexpected status', [
                'session_id' => $ensured['session_id'],
                'status' => $response->status(),
            ]);

            return [
                'session_id' => $ensured['session_id'],
                'connection_id' => null,
                'token' => null,
                'role' => 'PUBLISHER',
                'mode' => 'local_preview',
                'server_url' => $config['url'],
                'server_configured' => true,
                'warning' => 'No se pudo emitir token en OpenVidu (HTTP '.$response->status().'). Usando vista previa local.',
            ];
        } catch (Throwable $exception) {
            Log::warning('OpenVidu connection token creation failed', [
                'session_id' => $ensured['session_id'],
                'error' => $exception->getMessage(),
            ]);

            return [
                'session_id' => $ensured['session_id'],
                'connection_id' => null,
                'token' => null,
                'role' => 'PUBLISHER',
                'mode' => 'local_preview',
                'server_url' => $config['url'] !== '' ? $config['url'] : null,
                'server_configured' => true,
                'warning' => 'Error de conexión con OpenVidu Server. Usando vista previa local.',
            ];
        }
    }

    public function createGuestConnectionToken(
        TelemedicineSession $session,
        string $guestName,
    ): array {
        $guestUser = new User([
            'name' => trim($guestName) !== '' ? trim($guestName) : 'Paciente Invitado',
        ]);
        $guestUser->id = 0;

        return $this->createConnectionToken($session, $guestUser, 'guest');
    }

    public function closeSession(TelemedicineSession $session): bool
    {
        $config = $this->resolveConfig();

        if (! $config['configured']) {
            return false;
        }

        try {
            $response = $this->httpClient($config)->delete(
                '/openvidu/api/sessions/'.rawurlencode($session->openvidu_session_id),
            );

            return $response->successful() || $response->status() === 404;
        } catch (Throwable $exception) {
            Log::warning('OpenVidu session close failed', [
                'session_id' => $session->openvidu_session_id,
                'error' => $exception->getMessage(),
            ]);

            return false;
        }
    }

    /**
     * @return array{url: string, secret: string, verify_ssl: bool, timeout: int, configured: bool}
     */
    protected function resolveConfig(): array
    {
        $url = rtrim((string) config('services.openvidu.url', ''), '/');
        $secret = (string) config('services.openvidu.secret', '');
        $verifySsl = (bool) config('services.openvidu.verify_ssl', true);
        $timeout = max(2, (int) config('services.openvidu.timeout', 8));

        return [
            'url' => $url,
            'secret' => $secret,
            'verify_ssl' => $verifySsl,
            'timeout' => $timeout,
            'configured' => $url !== '' && $secret !== '',
        ];
    }

    /**
     * @param  array{url: string, secret: string, verify_ssl: bool, timeout: int, configured: bool}  $config
     */
    protected function httpClient(array $config): PendingRequest
    {
        return Http::baseUrl($config['url'])
            ->withBasicAuth('OPENVIDUAPP', $config['secret'])
            ->acceptJson()
            ->asJson()
            ->timeout($config['timeout'])
            ->withOptions(['verify' => $config['verify_ssl']]);
    }
}
