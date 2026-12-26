<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Tests\TestCase;

class MailConfigurationTest extends TestCase
{
    public function test_brevo_smtp_uses_supported_scheme_and_tls_options(): void
    {
        $smtp = config('mail.mailers.smtp');

        $this->assertSame('smtp', $smtp['transport']);
        $this->assertSame('smtp-relay.brevo.com', $smtp['host']);
        $this->assertSame(587, (int) $smtp['port']);
        $this->assertSame('smtp', $smtp['scheme']);
        $this->assertTrue((bool) $smtp['auto_tls']);
        $this->assertTrue((bool) $smtp['require_tls']);
    }

    public function test_brevo_smtp_uses_environment_credentials_and_sender(): void
    {
        $previous = [];
        foreach (['BREVO_SMTP_LOGIN', 'BREVO_SMTP_KEY', 'BREVO_SENDER_EMAIL'] as $name) {
            $previous[$name] = getenv($name);
            putenv($name.'=test-value');
            $_ENV[$name] = 'test-value';
            $_SERVER[$name] = 'test-value';
        }

        try {
            $mail = require base_path('config/mail.php');

            $this->assertSame('test-value', $mail['mailers']['smtp']['username']);
            $this->assertSame('test-value', $mail['mailers']['smtp']['password']);
            $this->assertSame('test-value', $mail['from']['address']);
        } finally {
            foreach ($previous as $name => $value) {
                if ($value === false) {
                    putenv($name);
                    unset($_ENV[$name], $_SERVER[$name]);
                } else {
                    putenv($name.'='.$value);
                    $_ENV[$name] = $value;
                    $_SERVER[$name] = $value;
                }
            }
        }
    }

    public function test_smtp_test_command_reports_missing_credentials(): void
    {
        app()->detectEnvironment(fn (): string => 'local');

        $previous = [];
        foreach (['BREVO_SMTP_LOGIN', 'BREVO_SMTP_KEY', 'BREVO_SENDER_EMAIL'] as $name) {
            $previous[$name] = getenv($name);
            putenv($name);
            unset($_ENV[$name], $_SERVER[$name]);
        }

        try {
            $exitCode = Artisan::call('mail:test-smtp', [
                'recipient' => 'smtp-check@example.test',
            ]);
            $output = Artisan::output();

            $this->assertSame(1, $exitCode);
            $this->assertStringContainsString('Missing required environment variable', $output);
            $this->assertStringContainsString('BREVO_SMTP_LOGIN', $output);
            $this->assertStringContainsString('BREVO_SMTP_KEY', $output);
            $this->assertStringContainsString('BREVO_SENDER_EMAIL', $output);
        } finally {
            foreach ($previous as $name => $value) {
                if ($value === false) {
                    putenv($name);
                    unset($_ENV[$name], $_SERVER[$name]);
                } else {
                    putenv($name.'='.$value);
                    $_ENV[$name] = $value;
                    $_SERVER[$name] = $value;
                }
            }
        }
    }

    public function test_smtp_test_command_reports_exception_safely(): void
    {
        app()->detectEnvironment(fn (): string => 'local');

        $previous = [];
        foreach (['BREVO_SMTP_LOGIN', 'BREVO_SMTP_KEY', 'BREVO_SENDER_EMAIL'] as $name) {
            $previous[$name] = getenv($name);
            putenv($name.'=test-secret');
            $_ENV[$name] = 'test-secret';
            $_SERVER[$name] = 'test-secret';
        }

        $mailer = \Mockery::mock();
        $mailer->shouldReceive('raw')
            ->once()
            ->andThrow(new RuntimeException('Authentication failed for test-secret'));

        Mail::shouldReceive('mailer')
            ->once()
            ->with('smtp')
            ->andReturn($mailer);

        try {
            $exitCode = Artisan::call('mail:test-smtp', [
                'recipient' => 'smtp-check@example.test',
            ]);
            $output = Artisan::output();

            $this->assertSame(1, $exitCode);
            $this->assertStringContainsString('RuntimeException', $output);
            $this->assertStringContainsString('Safe message:', $output);
            $this->assertStringContainsString('[REDACTED]', $output);
            $this->assertStringNotContainsString('test-secret', $output);
        } finally {
            foreach ($previous as $name => $value) {
                if ($value === false) {
                    putenv($name);
                    unset($_ENV[$name], $_SERVER[$name]);
                } else {
                    putenv($name.'='.$value);
                    $_ENV[$name] = $value;
                    $_SERVER[$name] = $value;
                }
            }
        }
    }
}
