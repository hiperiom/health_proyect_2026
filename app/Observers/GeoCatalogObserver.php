<?php

namespace App\Observers;

use App\Contracts\GeoCatalogCacheInterface;
use App\Models\Municipality;
use App\Models\Parish;
use App\Models\State;
use Illuminate\Database\Eloquent\Model;

class GeoCatalogObserver
{
    public function __construct(
        protected GeoCatalogCacheInterface $cache,
    ) {}

    public function saved(Model $model): void
    {
        $this->invalidate($model);
    }

    public function deleted(Model $model): void
    {
        $this->invalidate($model);
    }

    public function restored(Model $model): void
    {
        $this->invalidate($model);
    }

    protected function invalidate(Model $model): void
    {
        if ($model instanceof State) {
            $this->cache->forgetStates();

            return;
        }

        if ($model instanceof Municipality) {
            $currentStateId = $model->state_id !== null ? (int) $model->state_id : null;
            $this->cache->forgetMunicipalities($currentStateId);

            if ($model->wasChanged('state_id')) {
                $originalStateId = $model->getOriginal('state_id');
                if ($originalStateId !== null && (int) $originalStateId !== $currentStateId) {
                    $this->cache->forgetMunicipalities((int) $originalStateId);
                }
            }

            return;
        }

        if ($model instanceof Parish) {
            $currentMunicipalityId = (int) $model->municipality_id;
            $this->cache->forgetParishes($currentMunicipalityId);

            if ($model->wasChanged('municipality_id')) {
                $originalMunicipalityId = $model->getOriginal('municipality_id');
                if ($originalMunicipalityId !== null && (int) $originalMunicipalityId !== $currentMunicipalityId) {
                    $this->cache->forgetParishes((int) $originalMunicipalityId);
                }
            }
        }
    }
}
