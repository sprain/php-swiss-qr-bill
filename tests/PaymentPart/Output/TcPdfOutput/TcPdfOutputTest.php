<?php declare(strict_types=1);

namespace Sprain\Tests\SwissQrBill\PaymentPart\Output\TcPdfOutput;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Sprain\SwissQrBill\DataGroup\Element\AdditionalInformation;
use Sprain\SwissQrBill\DataGroup\Element\StructuredAddress;
use Sprain\SwissQrBill\Exception\InvalidTcPdfImageFormat;
use Sprain\Tests\SwissQrBill\QrBillTestDataRepository;
use Sprain\SwissQrBill\PaymentPart\Output\DisplayOptions;
use Sprain\SwissQrBill\PaymentPart\Output\TcPdfOutput\TcPdfOutput;
use Sprain\SwissQrBill\QrBill;
use Sprain\SwissQrBill\QrCode\QrCode;
use Sprain\Tests\SwissQrBill\TraitValidQrBillsProvider;

final class TcPdfOutputTest extends TestCase
{
    use TraitValidQrBillsProvider;
    use TraitTcPdfVersion;

    #[DataProvider('validQrBillsProvider')]
    public function testValidQrBills(string $name, QrBill $qrBill): void
    {
        $this->skipUnlessTcPdf6();

        $variations = [
            [
                'layout' => (new DisplayOptions())->setPrintable(false),
                'format' => QrCode::FILE_FORMAT_SVG,
                'file' => __DIR__ . '/../../../TestData/TcPdfOutput/' . $name . '.svg.pdf'
            ],
            [
                'layout' => (new DisplayOptions())->setPrintable(true),
                'format' => QrCode::FILE_FORMAT_SVG,
                'file' => __DIR__ . '/../../../TestData/TcPdfOutput/' . $name . '.svg.print.pdf'
            ],
            [
                'layout' => (new DisplayOptions())->setPrintable(false)->setDisplayScissors(true),
                'format' => QrCode::FILE_FORMAT_SVG,
                'file' => __DIR__ . '/../../../TestData/TcPdfOutput/' . $name . '.svg.scissors.pdf'
            ],
            [
                'layout' => (new DisplayOptions())->setPrintable(false)->setDisplayScissors(true)->setPositionScissorsAtBottom(true),
                'format' => QrCode::FILE_FORMAT_SVG,
                'file' => __DIR__ . '/../../../TestData/TcPdfOutput/' . $name . '.svg.scissorsdown.pdf'
            ],
            [
                'layout' => (new DisplayOptions())->setPrintable(false)->setDisplayTextDownArrows(true),
                'format' => QrCode::FILE_FORMAT_SVG,
                'file' => __DIR__ . '/../../../TestData/TcPdfOutput/' . $name . '.svg.textarrows.pdf'
            ],
            /* PNGs do not create the same output in all environments
            [
                'printable' => false,
                'format' => QrCode::FILE_FORMAT_PNG,
                'file' => __DIR__ . '/../../../TestData/TcPdfOutput/' . $name . '.png.pdf'
            ],
            [
                'printable' => true,
                'format' => QrCode::FILE_FORMAT_PNG,
                'file' => __DIR__ . '/../../../TestData/TcPdfOutput/' . $name . '.png.print.pdf'
            ]
            */
        ];

        foreach ($variations as $variation) {
            $file = $variation['file'];

            $tcPdf = new \TCPDF('P', 'mm', 'A4', true, 'ISO-8859-1');
            $tcPdf->setPrintHeader(false);
            $tcPdf->setPrintFooter(false);
            $tcPdf->AddPage();

            $output = (new TcPdfOutput($qrBill, 'en', $tcPdf));
            $output
                ->setDisplayOptions($variation['layout'])
                ->setQrCodeImageFormat($variation['format'])
                ->getPaymentPart();

            if ($this->regenerateReferenceFiles) {
                $tcPdf->Output($file, 'F');
            }

            $contents = $this->getActualPdfContents($tcPdf->Output($file, 'S'));

            $this->assertNotNull($contents);
            $this->assertSame($this->getActualPdfContents(file_get_contents($file)), $contents);
        }
    }

    public function testOffset(): void
    {
        $this->skipUnlessTcPdf6();

        $qrBill = (new QrBillTestDataRepository())->getQrBillFullSet();

        $variations = [
            'scissors' => (new DisplayOptions())->setPrintable(false)->setDisplayScissors(true),
            'scissorsdown' => (new DisplayOptions())->setPrintable(false)->setDisplayScissors(true)->setPositionScissorsAtBottom(true),
            'textarrows' => (new DisplayOptions())->setPrintable(false)->setDisplayTextDownArrows(true),
        ];

        foreach ($variations as $suffix => $layout) {
            $file = __DIR__ . '/../../../TestData/TcPdfOutput/qr-full-set.offset.' . $suffix . '.svg.pdf';

            $tcPdf = new \TCPDF('P', 'mm', 'A4', true, 'ISO-8859-1');
            $tcPdf->setPrintHeader(false);
            $tcPdf->setPrintFooter(false);
            $tcPdf->AddPage();

            (new TcPdfOutput($qrBill, 'en', $tcPdf, 10, -20))
                ->setDisplayOptions($layout)
                ->setQrCodeImageFormat(QrCode::FILE_FORMAT_SVG)
                ->getPaymentPart();

            if ($this->regenerateReferenceFiles) {
                $tcPdf->Output($file, 'F');
            }

            $contents = $this->getActualPdfContents($tcPdf->Output($file, 'S'));

            $this->assertNotNull($contents);
            $this->assertSame($this->getActualPdfContents(file_get_contents($file)), $contents);
        }
    }

    public function testUtf8SpecialChars(): void
    {
        $this->skipUnlessTcPdf6();

        $file = __DIR__ . '/../../../TestData/TcPdfOutput/qr-utf8.svg.pdf';

        $qrBill = (new QrBillTestDataRepository())->createQrBill([
            'header',
            'creditorInformationQrIban',
            'creditor',
            'paymentAmountInformation',
            'paymentReferenceQr',
            'utf8SpecialCharsUltimateDebtor'
        ]);

        $tcPdf = new \TCPDF('P', 'mm', 'A4', true, 'ISO-8859-1');
        $tcPdf->setPrintHeader(false);
        $tcPdf->setPrintFooter(false);
        $tcPdf->AddPage();

        $output = (new TcPdfOutput($qrBill, 'en', $tcPdf));
        $output
            ->setDisplayOptions((new DisplayOptions())->setPrintable(true))
            ->setQrCodeImageFormat(QrCode::FILE_FORMAT_SVG)
            ->getPaymentPart();

        if ($this->regenerateReferenceFiles) {
            $tcPdf->Output($file, 'F');
        }

        $contents = $this->getActualPdfContents($tcPdf->Output($file, 'S'));

        $this->assertNotNull($contents);
        $this->assertSame($this->getActualPdfContents(file_get_contents($file)), $contents);
    }

    /**
     * @see https://github.com/sprain/php-swiss-qr-bill/issues/273
     */
    public function testOutputIsIndependentOfDocumentState(): void
    {
        $this->skipUnlessTcPdf6();

        $qrBill = (new QrBillTestDataRepository())->getQrBillFullSet();
        $layout = (new DisplayOptions())->setPrintable(false)->setDisplayScissors(true);

        $defaultTcPdf = $this->instantiateTcPdf();
        $defaultTcPdf->SetFont('courier', 'IU', 20);
        $expectedContent = $this->getAddedPageContent($defaultTcPdf, new TcPdfOutput($qrBill, 'en', $defaultTcPdf), $layout);

        $tcPdf = $this->instantiateTcPdf();
        $tcPdf->SetFont('courier', 'IU', 20);
        $tcPdf->SetTextColor(255, 0, 0);
        $tcPdf->SetDrawColor(0, 0, 255);
        $tcPdf->SetFillColor(0, 255, 0);
        $tcPdf->SetLineStyle(['width' => 1.5, 'cap' => 'round', 'dash' => '2,1']);
        $tcPdf->setCellHeightRatio(2);
        $tcPdf->setCellPaddings(5, 4, 3, 2);
        $tcPdf->setCellMargins(1, 2, 3, 4);
        $tcPdf->setFontSpacing(1);
        $tcPdf->setFontStretching(150);
        $tcPdf->setTextRenderingMode(1);
        $tcPdf->setAlpha(0.5);
        $tcPdf->setRTL(true, false);
        $tcPdf->SetAutoPageBreak(true, 30);
        $stateBefore = $this->getTcPdfState($tcPdf);

        $content = $this->getAddedPageContent($tcPdf, new TcPdfOutput($qrBill, 'en', $tcPdf), $layout);

        $this->assertSame($expectedContent, $content);
        $this->assertSame($stateBefore, $this->getTcPdfState($tcPdf));
    }

    /**
     * Runs with TCPDF 6 and TCPDF 7.
     *
     * @see https://github.com/sprain/php-swiss-qr-bill/issues/311
     */
    public function testDocumentStateIsRestored(): void
    {
        $qrBill = (new QrBillTestDataRepository())->getQrBillFullSet();

        $tcPdf = $this->instantiateTcPdf();
        $tcPdf->SetFont('courier', 'B', 20);
        $tcPdf->SetLineWidth(1.5);
        $tcPdf->setCellHeightRatio(2);
        $tcPdf->setCellPaddings(5, 4, 3, 2);
        $tcPdf->setCellMargins(1, 2, 3, 4);
        $tcPdf->setFontSpacing(1);
        $tcPdf->setFontStretching(150);
        $tcPdf->setTextShadow(['enabled' => true, 'depth_w' => 1, 'depth_h' => 1, 'color' => [255, 0, 0], 'opacity' => 0.5, 'blend_mode' => 'Normal']);
        $tcPdf->setRTL(true, false);
        $tcPdf->SetAutoPageBreak(true, 30);
        $stateBefore = $this->getPublicTcPdfState($tcPdf);

        (new TcPdfOutput($qrBill, 'en', $tcPdf))
            ->setDisplayOptions((new DisplayOptions())->setPrintable(false)->setDisplayScissors(true))
            ->getPaymentPart();

        $this->assertSame($stateBefore, $this->getPublicTcPdfState($tcPdf));
        $this->assertNotNull($this->getActualPdfContents($tcPdf->Output('', 'S')));
    }

    /**
     * @see https://github.com/sprain/php-swiss-qr-bill/issues/311
     */
    public function testDefaultQrCodeImageFormat(): void
    {
        $output = new TcPdfOutput((new QrBillTestDataRepository())->getQrBillFullSet(), 'en', $this->instantiateTcPdf());

        $this->assertSame(
            $this->supportsSvg() ? QrCode::FILE_FORMAT_SVG : QrCode::FILE_FORMAT_PNG,
            $output->getQrCodeImageFormat()
        );
    }

    /**
     * @see https://github.com/sprain/php-swiss-qr-bill/issues/311
     */
    public function testSvgIsNotSupportedWithTcPdf7AndOldTcLibPdf(): void
    {
        if ($this->supportsSvg()) {
            $this->markTestSkipped('Requires TCPDF 7 with tc-lib-pdf < 8.91.0');
        }

        $output = new TcPdfOutput((new QrBillTestDataRepository())->getQrBillFullSet(), 'en', $this->instantiateTcPdf());

        $this->expectException(InvalidTcPdfImageFormat::class);
        $output->setQrCodeImageFormat(QrCode::FILE_FORMAT_SVG);
    }

    /**
     * With SVG, the QR code is drawn as vectors and the Swiss cross is embedded as an image,
     * which TCPDF 7 omits with tc-lib-pdf before 8.91.0. With PNG, the Swiss cross is part of
     * the image of the QR code.
     *
     * @see https://github.com/tecnickcom/tc-lib-pdf/issues/342
     */
    #[DataProvider('qrCodeImageFormatProvider')]
    public function testSwissCrossIsRendered(string $format): void
    {
        if (QrCode::FILE_FORMAT_SVG === $format && !$this->supportsSvg()) {
            $this->markTestSkipped('Requires TCPDF 6, or TCPDF 7 with tc-lib-pdf >= 8.91.0');
        }

        $qrBill = (new QrBillTestDataRepository())->getQrBillFullSet();
        $tcPdf = $this->instantiateTcPdf();
        (new TcPdfOutput($qrBill, 'en', $tcPdf))->setQrCodeImageFormat($format)->getPaymentPart();

        $expectedImage = QrCode::FILE_FORMAT_SVG === $format
            ? (string) file_get_contents(__DIR__ . '/../../../../assets/swiss-cross.optimized.png')
            : $qrBill->getQrCode()->getAsString(QrCode::FILE_FORMAT_PNG);
        [$width, $height] = (array) getimagesizefromstring($expectedImage);

        $this->assertSame([$width . 'x' . $height], $this->getImageSizes($tcPdf->Output('', 'S')));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function qrCodeImageFormatProvider(): array
    {
        return [
            'svg' => [QrCode::FILE_FORMAT_SVG],
            'png' => [QrCode::FILE_FORMAT_PNG],
        ];
    }

    /**
     * Returns the sizes of the images embedded in the PDF, e.g. ['166x166'].
     *
     * @return list<string>
     */
    private function getImageSizes(string $pdf): array
    {
        preg_match_all('~/Subtype\s*/Image.*?/Width\s+(\d+)\s*/Height\s+(\d+)~s', $pdf, $matches, PREG_SET_ORDER);

        return array_map(fn (array $match): string => $match[1] . 'x' . $match[2], $matches);
    }

    public function testTcPdf6IsDeprecated(): void
    {
        // TCPDF 6.11 triggers its own deprecation when it is instantiated
        $tcPdf = $this->instantiateTcPdf();

        $deprecations = [];
        set_error_handler(function (int $level, string $message) use (&$deprecations): bool {
            $deprecations[] = $message;

            return true;
        }, E_USER_DEPRECATED);

        try {
            new TcPdfOutput((new QrBillTestDataRepository())->getQrBillFullSet(), 'en', $tcPdf);
        } finally {
            restore_error_handler();
        }

        if ($this->isTcPdf6()) {
            $this->assertCount(1, $deprecations);
            $this->assertStringContainsString('TCPDF 6 is deprecated', $deprecations[0]);
        } else {
            $this->assertSame([], $deprecations);
        }
    }

    private function instantiateTcPdf(): \TCPDF
    {
        $tcPdf = new \TCPDF('P', 'mm', 'A4', true, 'ISO-8859-1');
        $tcPdf->setPrintHeader(false);
        $tcPdf->setPrintFooter(false);
        $tcPdf->AddPage();

        return $tcPdf;
    }

    public function testTextIsPrintedUnchanged(): void
    {
        $this->skipUnlessTcPdf6();

        $qrBill = (new QrBillTestDataRepository())->getQrBillFullSet();
        $qrBill->setCreditor(StructuredAddress::createWithStreet('Kontext.ch AG', 'Rue examplaire', '22a', '1000', 'Lausanne', 'CH'));
        $qrBill->setAdditionalInformation(AdditionalInformation::create('Siehe Vertragstext.'));

        $tcPdf = $this->instantiateTcPdf();
        $content = $this->getAddedPageContent($tcPdf, new TcPdfOutput($qrBill, 'en', $tcPdf), new DisplayOptions());

        // The creditor is part of the receipt and the payment part
        $this->assertSame(2, substr_count($content, '(Kontext.ch AG)'));
        $this->assertSame(1, substr_count($content, '(Siehe Vertragstext.)'));

        // Titles are still translated
        $this->assertSame(1, substr_count($content, '(Additional information)'));
        $this->assertSame(2, substr_count($content, '(Reference)'));
    }

    /**
     * Returns the content which the output added to the current page.
     */
    private function getAddedPageContent(\TCPDF $tcPdf, TcPdfOutput $output, DisplayOptions $layout): string
    {
        $getPage = \Closure::bind(fn (): string => $this->getPageBuffer($this->page), $tcPdf, $tcPdf::class);
        $before = strlen($getPage());

        $output->setDisplayOptions($layout)->setQrCodeImageFormat(QrCode::FILE_FORMAT_SVG)->getPaymentPart();
        $content = substr($getPage(), $before);

        // Ignore the restoration of the document's state after the payment part, which differs by design
        $content = substr($content, 0, (int) strrpos($content, "\nQ\n") + 3);

        // Ignore the reset of a transparency set in the document, which adds a graphics state
        return (string) preg_replace('/^\/GS\d+ gs\n/m', '', $content);
    }

    /**
     * @return array<string, mixed>
     */
    private function getTcPdfState(\TCPDF $tcPdf): array
    {
        return \Closure::bind(fn (): array => [
            // The position of the cursor is not restored
            'graphicVars' => array_diff_key($this->getGraphicVars(), array_flip(['x', 'y', 'lasth'])),
            'font' => [$this->CurrentFont['fontkey'] ?? null, $this->FontSize],
            'strokeColor' => $this->strokecolor,
            'textShadow' => $this->txtshadow,
            'rtl' => $this->rtl,
        ], $tcPdf, $tcPdf::class)();
    }

    /**
     * @return array<string, mixed>
     */
    private function getPublicTcPdfState(\TCPDF $tcPdf): array
    {
        return [
            'font' => [$tcPdf->getFontFamily(), $tcPdf->getFontStyle(), $tcPdf->getFontSizePt()],
            'lineWidth' => $tcPdf->GetLineWidth(),
            'cellHeightRatio' => $tcPdf->getCellHeightRatio(),
            'cellPaddings' => $tcPdf->getCellPaddings(),
            'cellMargins' => $tcPdf->getCellMargins(),
            'fontSpacing' => $tcPdf->getFontSpacing(),
            'fontStretching' => $tcPdf->getFontStretching(),
            'textShadow' => $tcPdf->getTextShadow(),
            'rtl' => $tcPdf->getRTL(),
            'autoPageBreak' => [$tcPdf->getAutoPageBreak(), $tcPdf->getBreakMargin()],
        ];
    }

    private function getActualPdfContents(string $fileContents): ?string
    {
        // Extract actual pdf content and ignore all meta data which may differ in different versions of TcPdf
        $pattern = '/stream(.*?)endstream/s';
        preg_match($pattern, $fileContents, $matches);

        return $matches[1] ?? null;
    }
}
