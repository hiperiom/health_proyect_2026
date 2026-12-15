<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Laravel\Fortify\Features;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    /**
     * @return array<class-string, class-string>
     */
    protected function setUpTraits(): array
    {
        $defaultConnection = (string) config('database.default');
        $activeDatabase = (string) config("database.connections.{$defaultConnection}.database");

        if ($activeDatabase === 'medicalapp') {
            throw new RuntimeException(
                'Refusing to run tests against the development database [medicalapp]. Check phpunit.xml.'
            );
        }

        return parent::setUpTraits();
    }

    protected function skipUnlessFortifyHas(string $feature, ?string $message = null): void
    {
        if (! Features::enabled($feature)) {
            $this->markTestSkipped($message ?? "Fortify feature [{$feature}] is not enabled.");
        }
    }
}
