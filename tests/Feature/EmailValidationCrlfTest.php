<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Validator;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class EmailValidationCrlfTest extends TestCase
{
    #[DataProvider('crlfEmailPayloads')]
    public function test_default_email_rule_rejects_crlf_injection_payloads(string $payload): void
    {
        $validator = Validator::make(['email' => $payload], ['email' => 'email']);

        $this->assertTrue($validator->fails(), "Expected default email rule to reject CRLF payload: {$payload}");
    }

    public static function crlfEmailPayloads(): array
    {
        return [
            'quoted local-part with CRLF' => ["\"foo\r\nbar\"@example.com"],
            'quoted local-part with Bcc header injection' => ["\"user\r\nBcc: attacker@evil.com\"@example.com"],
            'quoted local-part with LF' => ["\"foo\nbar\"@example.com"],
            'quoted local-part with CR' => ["\"foo\rbar\"@example.com"],
            'trailing CRLF header injection' => ["user@example.com\r\nBcc: attacker@evil.com"],
        ];
    }

    public function test_default_email_rule_accepts_valid_emails(): void
    {
        $validator = Validator::make(['email' => 'client+test@example.com'], ['email' => 'email']);

        $this->assertTrue($validator->passes());
    }
}
