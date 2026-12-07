<?php declare(strict_types=1);

namespace Sprain\Tests\SwissQrBill\PaymentPart\Output\TcPdfOutput;

trait TraitTcPdfVersion
{
    /**
     * The reference files are created with TCPDF 6, and some tests inspect its internal
     * state. TCPDF 7 creates different PDF content and keeps its state elsewhere.
     */
    private function skipUnlessTcPdf6(): void
    {
        if (!$this->isTcPdf6()) {
            $this->markTestSkipped('Requires TCPDF 6');
        }
    }

    private function skipUnlessTcPdf7(): void
    {
        if ($this->isTcPdf6()) {
            $this->markTestSkipped('Requires TCPDF 7');
        }
    }

    private function isTcPdf6(): bool
    {
        return method_exists(\TCPDF::class, 'getGraphicVars');
    }
}
