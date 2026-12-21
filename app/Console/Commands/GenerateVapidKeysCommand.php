<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Base64Url\Base64Url;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Minishlink\WebPush\VAPID;
use RuntimeException;

class GenerateVapidKeysCommand extends Command
{
    /**
     * @var string
     */
    protected $signature = 'notifications:generate-vapid-keys {--write : Escribe las claves en .env si aún no existen}';

    /**
     * @var string
     */
    protected $description = 'Genera un par de claves VAPID para notificaciones Web Push (PWA).';

    public function handle(): int
    {
        $defaultSubject = $this->resolveDefaultSubject();
        $keys = $this->createVapidKeys($defaultSubject);
        $publicKey = $keys['publicKey'];
        $privateKey = $keys['privateKey'];

        $this->line('VAPID_SUBJECT='.$defaultSubject);
        $this->line('VAPID_PUBLIC_KEY='.$publicKey);
        $this->line('VAPID_PRIVATE_KEY='.$privateKey);

        if (! $this->option('write')) {
            return self::SUCCESS;
        }

        $envPath = base_path('.env');

        if (! File::exists($envPath)) {
            $this->warn('No se encontró el archivo .env; copia las claves manualmente.');

            return self::SUCCESS;
        }

        $contents = File::get($envPath);
        $updates = [
            'VAPID_SUBJECT' => $defaultSubject,
            'VAPID_PUBLIC_KEY' => $publicKey,
            'VAPID_PRIVATE_KEY' => $privateKey,
        ];

        $written = [];
        $skipped = [];

        foreach ($updates as $key => $value) {
            if (preg_match('/^'.preg_quote($key, '/').'=(.*)$/m', $contents, $matches) === 1) {
                $existing = trim($matches[1], " \t\n\r\0\x0B\"'");

                if ($existing !== '') {
                    $skipped[] = $key;

                    continue;
                }

                $contents = (string) preg_replace(
                    '/^'.preg_quote($key, '/').'=.*$/m',
                    "{$key}={$value}",
                    $contents,
                    1,
                );
                $written[] = $key;

                continue;
            }

            $separator = str_ends_with($contents, "\n") || $contents === '' ? '' : PHP_EOL;
            $contents .= "{$separator}{$key}={$value}".PHP_EOL;
            $written[] = $key;
        }

        if ($written !== []) {
            File::put($envPath, $contents);
            $this->info('Claves escritas en .env: '.implode(', ', $written));
        }

        if ($skipped !== []) {
            $this->info('Se conservaron claves ya definidas en .env: '.implode(', ', $skipped));
        }

        return self::SUCCESS;
    }

    /**
     * @return array{publicKey: string, privateKey: string}
     */
    private function createVapidKeys(string $subject): array
    {
        try {
            /** @var array{publicKey: string, privateKey: string} $keys */
            $keys = VAPID::createVapidKeys();

            return $keys;
        } catch (\Throwable) {
            return $this->createVapidKeysWithOpenSslConfig($subject);
        }
    }

    /**
     * @return array{publicKey: string, privateKey: string}
     */
    private function createVapidKeysWithOpenSslConfig(string $subject): array
    {
        $options = [
            'curve_name' => 'prime256v1',
            'private_key_type' => OPENSSL_KEYTYPE_EC,
        ];

        $opensslConfig = $this->resolveOpenSslConfigPath();

        if ($opensslConfig !== null) {
            $options['config'] = $opensslConfig;
        }

        $key = openssl_pkey_new($options);

        if ($key === false) {
            throw new RuntimeException('No se pudo generar el par de claves EC P-256 mediante OpenSSL: '.(openssl_error_string() ?: 'error desconocido'));
        }

        $details = openssl_pkey_get_details($key);

        if (! is_array($details) || ! isset($details['ec']['x'], $details['ec']['y'], $details['ec']['d'])) {
            throw new RuntimeException('No se pudieron extraer los componentes EC de la clave VAPID.');
        }

        $x = str_pad((string) $details['ec']['x'], 32, "\x00", STR_PAD_LEFT);
        $y = str_pad((string) $details['ec']['y'], 32, "\x00", STR_PAD_LEFT);
        $d = str_pad((string) $details['ec']['d'], 32, "\x00", STR_PAD_LEFT);

        $publicKey = Base64Url::encode("\x04".$x.$y);
        $privateKey = Base64Url::encode($d);

        VAPID::validate([
            'subject' => $subject,
            'publicKey' => $publicKey,
            'privateKey' => $privateKey,
        ]);

        return [
            'publicKey' => $publicKey,
            'privateKey' => $privateKey,
        ];
    }

    private function resolveDefaultSubject(): string
    {
        $appUrl = trim((string) config('app.url', ''));

        if (str_starts_with(strtolower($appUrl), 'https://')) {
            return $appUrl;
        }

        return 'mailto:soporte@medicaraguaney.local';
    }

    private function resolveOpenSslConfigPath(): ?string
    {
        $envConfig = getenv('OPENSSL_CONF');

        if (is_string($envConfig) && $envConfig !== '' && is_file($envConfig)) {
            return $envConfig;
        }

        $candidate = dirname(PHP_BINARY).DIRECTORY_SEPARATOR.'extras'.DIRECTORY_SEPARATOR.'ssl'.DIRECTORY_SEPARATOR.'openssl.cnf';

        return is_file($candidate) ? $candidate : null;
    }
}
