<?php

declare(strict_types=1);

namespace App\Models\Concerns;

use App\Exceptions\ImmutableClinicalRecordException;
use Illuminate\Database\Eloquent\Model;

trait ClinicallyImmutable
{
    private bool $systemTransitionAllowed = false;

    public static function bootClinicallyImmutable(): void
    {
        static::updating(static function (Model $model): void {
            /** @var self $model */
            if ($model->allowImmutableCheckBypass()) {
                return;
            }

            if (method_exists($model, 'immutableProtectedAttributes')) {
                /** @var list<string> $protected */
                $protected = $model->immutableProtectedAttributes();
                foreach ($protected as $attr) {
                    if ($model->isDirty($attr) && $model->getOriginal($attr) !== null) {
                        throw new ImmutableClinicalRecordException(
                            "El identificador o vínculo clínico '{$attr}' es inmutable y no puede modificarse."
                        );
                    }
                }
            }

            $originalSignedAt = $model->getOriginal('signed_at');
            if ($originalSignedAt !== null) {
                $allowedFields = method_exists($model, 'systemTransitionAllowedAttributes')
                    ? $model->systemTransitionAllowedAttributes()
                    : [];

                $dirtyKeys = array_keys($model->getDirty());
                $disallowed = array_diff($dirtyKeys, array_merge($allowedFields, ['updated_at']));

                if ($disallowed !== [] || ! $model->systemTransitionAllowed) {
                    throw new ImmutableClinicalRecordException;
                }
            }
        });

        static::deleting(static function (Model $model): void {
            /** @var self $model */
            if (method_exists($model, 'neverDeletable') && $model->neverDeletable()) {
                throw new ImmutableClinicalRecordException(
                    'Por integridad médico-legal, este registro de historia clínica no puede ser eliminado.'
                );
            }

            if ($model->getOriginal('signed_at') !== null) {
                throw new ImmutableClinicalRecordException(
                    'No se puede eliminar un registro clínico firmado. Registra una adenda de anulación si fue ingresado por error.'
                );
            }
        });
    }

    public function allowSystemTransition(): static
    {
        $this->systemTransitionAllowed = true;

        return $this;
    }

    protected function allowImmutableCheckBypass(): bool
    {
        return false;
    }

    /**
     * @param  array<string, mixed>  $canonicalPayload
     */
    public static function computeSignatureHash(array $canonicalPayload): string
    {
        ksort($canonicalPayload);

        return hash(
            'sha256',
            json_encode($canonicalPayload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)
        );
    }

    /**
     * @return list<string>
     */
    protected function systemTransitionAllowedAttributes(): array
    {
        return ['status'];
    }

    protected function neverDeletable(): bool
    {
        return false;
    }
}
