<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Contracts\AppointmentLifecycleServiceInterface;
use Illuminate\Console\Command;

class ExpireUnconfirmedAppointmentsCommand extends Command
{
    /**
     * @var string
     */
    protected $signature = 'appointments:expire-unconfirmed';

    /**
     * @var string
     */
    protected $description = 'Expira automáticamente citas vencidas en cualquier estado activo que no llegaron a Finalizada.';

    public function handle(AppointmentLifecycleServiceInterface $lifecycleService): int
    {
        $expired = $lifecycleService->expireUnconfirmedBookings();

        $this->info("Se expiraron {$expired} cita(s) vencidas sin finalizar.");

        return self::SUCCESS;
    }
}
