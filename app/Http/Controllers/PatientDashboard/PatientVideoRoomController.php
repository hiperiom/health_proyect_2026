<?php

namespace App\Http\Controllers\PatientDashboard;

use App\Contracts\OpenViduServiceInterface;
use App\Contracts\PatientDocumentServiceInterface;
use App\Contracts\TelemedicineServiceInterface;
use App\Enums\AppointmentBookingStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\PatientDashboard\UploadVideoRoomDocumentRequest;
use App\Models\AppointmentBooking;
use App\Models\PatientDocument;
use App\Models\TelemedicineSession;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PatientVideoRoomController extends Controller
{
    public function __construct(
        private readonly TelemedicineServiceInterface $telemedicineService,
        private readonly OpenViduServiceInterface $openViduService,
        private readonly PatientDocumentServiceInterface $documentsService,
    ) {}

    public function state(Request $request, AppointmentBooking $booking): JsonResponse
    {
        Gate::authorize('accessPatientVideoRoom', [TelemedicineSession::class, $booking]);

        if (! $booking->isVideoRoomJoinable()) {
            return $this->unavailableResponse($booking);
        }

        $session = $this->telemedicineService->ensureJoinableSessionForBooking($booking);
        $session->loadMissing(['doctor.usersProfile:id,user_id,photo_path', 'patient:id,name']);
        $booking->loadMissing(['patient:id,name']);

        $beneficiary = $booking->patient ?? $request->user();
        $attachments = $this->documentsService
            ->listForBooking($booking)
            ->map(fn (PatientDocument $document): array => $this->serializeAttachment($booking, $document))
            ->values()
            ->all();

        $doctorName = $session->doctor->name ?? $booking->doctor_name ?? 'Médico asignado';
        $doctorPhoto = $session->doctor?->usersProfile?->first()?->photo_url;
        $scheduledAt = $this->formatSessionDate($session->getAttribute('scheduled_at'));
        $startedAt = $this->formatSessionDate($session->getAttribute('started_at'));
        $authUser = $request->user();

        return response()->json([
            'session' => [
                'id' => $session->id,
                'code' => $session->code,
                'booking_id' => $booking->id,
                'booking_code' => $booking->code,
                'openvidu_session_id' => $session->openvidu_session_id,
                'specialty_name' => $session->specialty_name,
                'reason' => $session->reason,
                'status' => $session->status,
                'scheduled_at' => $scheduledAt,
                'started_at' => $startedAt,
                'doctor' => [
                    'id' => $session->doctor?->id,
                    'name' => $doctorName,
                    'last_name' => $this->extractDoctorLastName($doctorName),
                    'photo_url' => $doctorPhoto,
                ],
                'patient' => [
                    'id' => $session->patient->id ?? $booking->patient_user_id,
                    'name' => $session->patient->name ?? $booking->patient->name ?? ($authUser instanceof User ? $authUser->name : 'Paciente'),
                ],
            ],
            'attachments' => $attachments,
            'prescriptions' => $session->prescriptions ?? [],
            'lab_orders' => $session->lab_orders ?? [],
            'certificates' => $session->certificates ?? [],
            'openvidu_configured' => (string) config('services.openvidu.url', '') !== ''
                && (string) config('services.openvidu.secret', '') !== '',
            'storage_quota' => $beneficiary instanceof User
                ? $this->documentsService->storageUsageForPatient($beneficiary)
                : null,
        ])->withHeaders([
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function token(Request $request, AppointmentBooking $booking): JsonResponse
    {
        Gate::authorize('accessPatientVideoRoom', [TelemedicineSession::class, $booking]);

        if (! $booking->isVideoRoomJoinable()) {
            return $this->unavailableResponse($booking);
        }

        /** @var User $user */
        $user = $request->user();
        $session = $this->telemedicineService->ensureJoinableSessionForBooking($booking);
        $connection = $this->openViduService->createConnectionToken($session, $user, 'patient');

        return response()->json([
            'connection' => $connection,
            'participant_role' => 'patient',
            'session_status' => $session->status,
        ])->withHeaders([
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function uploadDocument(UploadVideoRoomDocumentRequest $request, AppointmentBooking $booking): JsonResponse
    {
        if (! $booking->isVideoRoomJoinable()) {
            return $this->unavailableResponse($booking);
        }

        /** @var User $actor */
        $actor = $request->user();
        $booking->loadMissing('patient');
        $beneficiary = $booking->patient ?? $actor;

        /** @var UploadedFile $file */
        $file = $request->file('file');
        $rawDescription = trim((string) ($request->validated('description') ?? ''));
        $fallbackDescription = pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME);
        $description = $rawDescription !== ''
            ? $rawDescription
            : Str::limit(trim(str_replace(['_', '-'], ' ', $fallbackDescription)) ?: 'Estudio médico', 255, '');

        $documentDate = (string) ($request->validated('document_date') ?: now()->toDateString());

        $document = $this->documentsService->storeForPatient(
            patient: $beneficiary,
            data: [
                'description' => $description,
                'document_date' => $documentDate,
            ],
            file: $file,
            booking: $booking,
            actor: $actor,
        );

        return response()->json([
            'document' => $this->serializeAttachment($booking, $document),
            'storage_quota' => $this->documentsService->storageUsageForPatient($beneficiary),
        ], 201)->withHeaders([
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function previewDocument(
        Request $request,
        AppointmentBooking $booking,
        PatientDocument $document,
    ): StreamedResponse {
        Gate::authorize('accessPatientVideoRoom', [TelemedicineSession::class, $booking]);
        $this->ensureDocumentBelongsToBooking($booking, $document);

        $disk = $document->disk ?: 'local';

        abort_unless(
            $document->stored_path !== '' && Storage::disk($disk)->exists($document->stored_path),
            404,
            'El archivo solicitado no se encuentra disponible.',
        );

        $mimeType = $this->resolveResponseMimeType($document);
        $safeName = $this->resolveSafeFilename($document->original_name, $mimeType);

        return Storage::disk($disk)->response($document->stored_path, $safeName, [
            'Content-Type' => $mimeType,
            'Content-Disposition' => 'inline; filename="'.$safeName.'"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function downloadDocument(
        Request $request,
        AppointmentBooking $booking,
        PatientDocument $document,
    ): StreamedResponse {
        Gate::authorize('accessPatientVideoRoom', [TelemedicineSession::class, $booking]);
        $this->ensureDocumentBelongsToBooking($booking, $document);

        $disk = $document->disk ?: 'local';

        abort_unless(
            $document->stored_path !== '' && Storage::disk($disk)->exists($document->stored_path),
            404,
            'El archivo solicitado no se encuentra disponible.',
        );

        $mimeType = $this->resolveResponseMimeType($document);
        $safeName = $this->resolveSafeFilename($document->original_name, $mimeType);

        return Storage::disk($disk)->download($document->stored_path, $safeName, [
            'Content-Type' => $mimeType,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /**
     * @return array{
     *     id: int,
     *     description: string,
     *     original_name: string,
     *     mime_type: string,
     *     file_kind: 'pdf'|'image',
     *     size_bytes: int,
     *     size_formatted: string,
     *     document_date: string|null,
     *     uploaded_at: string|null,
     *     preview_url: string,
     *     download_url: string
     * }
     */
    private function serializeAttachment(AppointmentBooking $booking, PatientDocument $document): array
    {
        $mimeType = $this->resolveResponseMimeType($document);
        $isImage = str_starts_with($mimeType, 'image/');

        return [
            'id' => (int) $document->id,
            'description' => (string) $document->description,
            'original_name' => (string) $document->original_name,
            'mime_type' => $mimeType,
            'file_kind' => $isImage ? 'image' : 'pdf',
            'size_bytes' => (int) $document->size_bytes,
            'size_formatted' => $this->documentsService->formatBytes((int) $document->size_bytes),
            'document_date' => $document->document_date?->format('Y-m-d'),
            'uploaded_at' => $document->created_at?->format('h:i A'),
            'preview_url' => route('patient-dashboard.appointments.video-room.documents.preview', [
                'booking' => $booking->id,
                'document' => $document->id,
            ], false),
            'download_url' => route('patient-dashboard.appointments.video-room.documents.download', [
                'booking' => $booking->id,
                'document' => $document->id,
            ], false),
        ];
    }

    private function unavailableResponse(AppointmentBooking $booking): JsonResponse
    {
        $message = $booking->statusEnum() === AppointmentBookingStatus::PendingConfirmation
            ? 'Tu videoconsulta aún está pendiente de confirmación. Podrás entrar a la sala en cuanto sea confirmada.'
            : 'Esta videoconsulta ya no se encuentra disponible para ingresar a la sala.';

        return response()->json([
            'message' => $message,
        ], 409)->withHeaders([
            'Cache-Control' => 'private, no-store',
        ]);
    }

    private function ensureDocumentBelongsToBooking(AppointmentBooking $booking, PatientDocument $document): void
    {
        abort_unless((int) $document->patient_user_id === (int) $booking->patient_user_id, 403);

        $isLinked = (int) $document->appointment_booking_id === (int) $booking->id
            || $document->attachedBookings()->where('appointment_bookings.id', $booking->id)->exists();

        abort_unless($isLinked, 404);
    }

    private function formatSessionDate(mixed $value): ?string
    {
        if ($value instanceof CarbonInterface) {
            return $value->format('d/m/Y h:i A');
        }

        if (is_string($value) && trim($value) !== '') {
            return Carbon::parse($value)->format('d/m/Y h:i A');
        }

        return null;
    }

    private function extractDoctorLastName(string $fullName): string
    {
        $cleaned = trim((string) preg_replace('/^(Dr\.?|Dra\.?)\s+/i', '', trim($fullName)));

        if ($cleaned === '') {
            return 'médico';
        }

        $parts = preg_split('/\s+/', $cleaned) ?: [];

        return $parts[count($parts) - 1] ?? $cleaned;
    }

    private function resolveResponseMimeType(PatientDocument $document): string
    {
        $mime = strtolower(trim((string) $document->mime_type));

        return match ($mime) {
            'image/jpeg', 'image/jpg' => 'image/jpeg',
            'image/png' => 'image/png',
            default => 'application/pdf',
        };
    }

    private function resolveSafeFilename(string $filename, string $mimeType): string
    {
        $defaultExt = match ($mimeType) {
            'image/jpeg' => '.jpg',
            'image/png' => '.png',
            default => '.pdf',
        };

        $sanitized = preg_replace('/[^A-Za-z0-9._\- ]+/', '_', basename(trim($filename))) ?: 'estudio'.$defaultExt;
        $lower = strtolower($sanitized);
        $validExtensions = match ($mimeType) {
            'image/jpeg' => ['.jpg', '.jpeg'],
            'image/png' => ['.png'],
            default => ['.pdf'],
        };

        $hasValidExtension = false;
        foreach ($validExtensions as $ext) {
            if (str_ends_with($lower, $ext)) {
                $hasValidExtension = true;
                break;
            }
        }

        return $hasValidExtension ? $sanitized : $sanitized.$defaultExt;
    }
}
