<?php declare(strict_types=1);

namespace Sprain\Tests\SwissQrBill\DataGroup\Element;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Sprain\SwissQrBill\DataGroup\Element\AdditionalInformation;

final class AdditionalInformationTest extends TestCase
{
    #[DataProvider('messageProvider')]
    public function testMessage(int $numberOfValidations, ?string $value): void
    {
        $additionalInformation = AdditionalInformation::create($value);

        $this->assertSame($numberOfValidations, $additionalInformation->getViolations()->count());
    }

    public static function messageProvider(): array
    {
        return [
            [0, '012345678901234567890123456'],
            [0, null],
            [0, '12345678901234567890123456789012345678901234567890123456789012345678901234567890123456789012345678901234567890123456789012345678901234567890'],
            [1, '123456789012345678901234567890123456789012345678901234567890123456789012345678901234567890123456789012345678901234567890123456789012345678901'], // too long
        ];
    }

    #[DataProvider('billInformationProvider')]
    public function testBillInformation(int $numberOfValidations, ?string $value)
    {
        $additionalInformation = AdditionalInformation::create(null, $value);

        $this->assertSame($numberOfValidations, $additionalInformation->getViolations()->count());
    }

    public static function billInformationProvider(): array
    {
        return [
            [0, '012345678901234567890123456'],
            [0, null],
            [0, '12345678901234567890123456789012345678901234567890123456789012345678901234567890123456789012345678901234567890123456789012345678901234567890'],
            [1, '123456789012345678901234567890123456789012345678901234567890123456789012345678901234567890123456789012345678901234567890123456789012345678901'], // too long
        ];
    }

    #[DataProvider('combinedLengthProvider')]
    public function testCombinedLength(int $numberOfValidations, ?string $message, ?string $billInformation): void
    {
        $additionalInformation = AdditionalInformation::create($message, $billInformation);

        $this->assertSame($numberOfValidations, $additionalInformation->getViolations()->count());
    }

    public static function combinedLengthProvider(): array
    {
        return [
            [0, str_repeat('a', 70), str_repeat('b', 70)],
            [1, str_repeat('a', 70), str_repeat('b', 71)], // too long combined
            [0, str_repeat('ä', 70), str_repeat('ü', 70)], // characters, not bytes
            [1, str_repeat('a', 141), str_repeat('b', 10)], // only reported once
        ];
    }

    public function testFormattedString(): void
    {
        $additionalInformation = AdditionalInformation::create('message');
        $this->assertSame("message", $additionalInformation->getFormattedString());

        $additionalInformation = AdditionalInformation::create('message', 'billInformation');
        $this->assertSame("message\nbillInformation", $additionalInformation->getFormattedString());
    }

    public function testQrCodeData(): void
    {
        $additionalInformation = AdditionalInformation::create('message', 'billInformation');

        $expected = [
            'message',
            AdditionalInformation::TRAILER_EPD,
            'billInformation'
        ];

        $this->assertSame($expected, $additionalInformation->getQrCodeData());
    }
}
