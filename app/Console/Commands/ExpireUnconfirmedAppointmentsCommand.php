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
    protected $description = 'Expira automáticamente citas en estado Por confirmar cuya fecha de consulta ya venció.';

    public function handle(AppointmentLifecycleServiceInterface $lifecycleService): int
    {
        $expired = $lifecycleService->expireUnconfirmedBookings();

        $this->info("Se expiraron {$expired} cita(s) sin confirmación previa.");

        return self::SUCCESS;
    }
}
