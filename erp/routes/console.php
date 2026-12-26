<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Mail;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('mail:test-smtp {recipient}', function (string $recipient) {
    if (! app()->environment('local')) {
        $this->error('This command is restricted to the local environment.');

        return self::FAILURE;
    }

    if (! filter_var($recipient, FILTER_VALIDATE_EMAIL)) {
        $this->error('Provide a valid test recipient email address.');

        return self::FAILURE;
    }

    $missing = [];
    foreach (['BREVO_SMTP_LOGIN', 'BREVO_SMTP_KEY', 'BREVO_SENDER_EMAIL'] as $name) {
        if (! is_string(env($name)) || trim(env($name)) === '') {
            $missing[] = $name;
        }
    }

    if ($missing !== []) {
        $this->error('Missing required environment variable(s): '.implode(', ', $missing));

        return self::FAILURE;
    }

    try {
        Mail::mailer('smtp')->raw(
            'This is a Laravel SMTP test email from the ERP application.',
            fn ($message) => $message->to($recipient)->subject('ERP SMTP Test'),
        );
    } catch (Throwable $exception) {
        $message = $exception->getMessage();
        $sensitiveValues = [
            env('BREVO_SMTP_LOGIN'),
            env('BREVO_SMTP_KEY'),
            env('BREVO_SENDER_EMAIL'),
        ];

        foreach ($sensitiveValues as $sensitiveValue) {
            if (is_string($sensitiveValue) && $sensitiveValue !== '') {
                $message = str_ireplace($sensitiveValue, '[REDACTED]', $message);
            }
        }

        $message = preg_replace(
            '/(?i)(password|token|smtp key|smtp password)\s*[:=]\s*[^\s]+/',
            '$1=[REDACTED]',
            $message,
        ) ?? $message;

        $this->error('SMTP test email failed.');
        $this->error('Exception: '.get_class($exception));
        $this->error('Safe message: '.($message === '' ? 'No exception message was provided.' : $message));

        return self::FAILURE;
    }

    $this->info('SMTP test email handed to the Laravel mailer successfully.');

    return self::SUCCESS;
})->purpose('Send a test email through configured SMTP (local environment only)');
