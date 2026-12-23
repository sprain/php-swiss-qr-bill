<?php declare(strict_types=1);

namespace Sprain\SwissQrBill\DataGroup\Element;

use Sprain\SwissQrBill\DataGroup\QrCodeableInterface;
use Sprain\SwissQrBill\Validator\SelfValidatableInterface;
use Sprain\SwissQrBill\Validator\SelfValidatableTrait;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;
use Symfony\Component\Validator\Mapping\ClassMetadata;

final class AdditionalInformation implements QrCodeableInterface, SelfValidatableInterface
{
    use SelfValidatableTrait;

    public const TRAILER_EPD = 'EPD';

    /**
     * Applies to the message and the bill information combined.
     */
    private const MAX_LENGTH = 140;

    private function __construct(
        /**
         * Unstructured information can be used to indicate the payment purpose
         * or for additional textual information about payments with a structured reference.
         */
        private ?string $message,
        /**
         * Bill information contains coded information for automated booking of the payment.
         * The data is not forwarded with the payment.
         */
        private ?string $billInformation
    ) {
    }

    public static function create(
        ?string $message,
        ?string $billInformation = null
    ): self {
        return new self($message, $billInformation);
    }

    public function getMessage(): ?string
    {
        return $this->message;
    }

    public function getBillInformation(): ?string
    {
        return $this->billInformation;
    }

    public function getFormattedString(): ?string
    {
        $string = $this->getMessage();
        if ($this->getBillInformation()) {
            $string .= "\n".$this->getBillInformation();
        }

        return $string;
    }

    public function getQrCodeData(): array
    {
        $qrCodeData = [
            $this->getMessage(),
            self::TRAILER_EPD,
        ];

        if ($this->getBillInformation()) {
            $qrCodeData[]= $this->getBillInformation();
        }

        return $qrCodeData;
    }

    public static function loadValidatorMetadata(ClassMetadata $metadata): void
    {
        $metadata->addPropertyConstraints('message', [
            new Assert\Length(
                max: self::MAX_LENGTH
            )
        ]);

        $metadata->addPropertyConstraints('billInformation', [
            new Assert\Length(
                max: self::MAX_LENGTH
            )
        ]);

        $metadata->addConstraint(
            new Assert\Callback('validateCombinedLength')
        );
    }

    public function validateCombinedLength(ExecutionContextInterface $context): void
    {
        $messageLength = mb_strlen((string) $this->message);
        $billInformationLength = mb_strlen((string) $this->billInformation);

        // A single value which is too long is already reported by its own constraint
        if ($messageLength > self::MAX_LENGTH || $billInformationLength > self::MAX_LENGTH) {
            return;
        }

        if ($messageLength + $billInformationLength > self::MAX_LENGTH) {
            $context
                ->buildViolation('The message and the bill information must not exceed {{ limit }} characters combined.')
                ->setParameter('{{ limit }}', (string) self::MAX_LENGTH)
                ->addViolation();
        }
    }
}
