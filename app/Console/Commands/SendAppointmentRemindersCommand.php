<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Contracts\AppointmentNotificationServiceInterface;
use Illuminate\Console\Command;

class SendAppointmentRemindersCommand extends Command
{
    /**
     * @var string
     */
    protected $signature = 'appointments:send-reminders';

    /**
     * @var string
     */
    protected $description = 'Envía recordatorios idempotentes de citas confirmadas a las 48h y 24h previas.';

    public function handle(AppointmentNotificationServiceInterface $notificationService): int
    {
        $result = $notificationService->sendUpcomingReminders();

        $this->info("Recordatorios enviados: {$result['sent_48h']} de 48h, {$result['sent_24h']} de 24h.");

        return self::SUCCESS;
    }
}
