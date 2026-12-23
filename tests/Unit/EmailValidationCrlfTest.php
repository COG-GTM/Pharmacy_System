<?php

namespace Tests\Unit;

use Illuminate\Support\Facades\Validator;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class EmailValidationCrlfTest extends TestCase
{
    #[DataProvider('crlfEmailPayloads')]
    public function test_default_email_rule_rejects_crlf_injection_payloads(string $email): void
    {
        $validator = Validator::make(['email' => $email], ['email' => 'email']);

        $this->assertTrue($validator->fails(), "Expected email validator to reject payload: {$email}");
    }

    public static function crlfEmailPayloads(): array
    {
        return [
            'quoted local part with CRLF' => ["\"foo\r\nBcc:attacker\"@example.com"],
            'quoted local part with LF' => ["\"foo\nBcc:attacker\"@example.com"],
            'quoted local part with CR' => ["\"foo\rBcc:attacker\"@example.com"],
            'trailing CRLF header injection' => ["victim@example.com\r\nBcc: attacker@evil.com"],
        ];
    }

    public function test_default_email_rule_accepts_valid_email(): void
    {
        $validator = Validator::make(['email' => 'client@example.test'], ['email' => 'email']);

        $this->assertTrue($validator->passes());
    }
}
