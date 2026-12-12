<?php declare(strict_types=1);

namespace Sprain\Tests\SwissQrBill\PaymentPart\Output\MpdfOutput;

use Mpdf\Mpdf;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Sprain\SwissQrBill\Exception\InvalidMpdfImageFormat;
use Sprain\SwissQrBill\PaymentPart\Output\DisplayOptions;
use Sprain\SwissQrBill\PaymentPart\Output\MpdfOutput\MpdfOutput;
use Sprain\SwissQrBill\PaymentPart\Output\MpdfOutput\UnsupportedFontException;
use Sprain\SwissQrBill\QrBill;
use Sprain\SwissQrBill\QrCode\QrCode;
use Sprain\Tests\SwissQrBill\QrBillTestDataRepository;
use Sprain\Tests\SwissQrBill\TraitValidQrBillsProvider;

final class MpdfOutputTest extends TestCase
{
    use TraitValidQrBillsProvider;

    private const TEST_DATA_DIR = __DIR__ . '/../../../TestData/MpdfOutput/';

    #[DataProvider('validQrBillsProvider')]
    public function testValidQrBills(string $name, QrBill $qrBill): void
    {
        $variations = [
            '' => (new DisplayOptions())->setPrintable(false),
            '.print' => (new DisplayOptions())->setPrintable(true),
            '.scissors' => (new DisplayOptions())->setPrintable(false)->setDisplayScissors(true),
            '.scissorsdown' => (new DisplayOptions())->setPrintable(false)->setDisplayScissors(true)->setPositionScissorsAtBottom(true),
            '.textarrows' => (new DisplayOptions())->setPrintable(false)->setDisplayTextDownArrows(true),
        ];

        foreach ($variations as $suffix => $layout) {
            $mpdf = $this->instantiateMpdf();
            (new MpdfOutput($qrBill, 'en', $mpdf))
                ->setDisplayOptions($layout)
                ->getPaymentPart();

            $this->assertSameAsReferenceFile($mpdf, self::TEST_DATA_DIR . $name . $suffix . '.pdf');
        }
    }

    public function testLanguages(): void
    {
        $qrBill = (new QrBillTestDataRepository())->getQrBillFullSet();

        foreach (['de', 'fr', 'it', 'rm', 'en'] as $language) {
            $mpdf = $this->instantiateMpdf();
            (new MpdfOutput($qrBill, $language, $mpdf))
                ->setDisplayOptions((new DisplayOptions())->setPrintable(false)->setDisplayTextDownArrows(true))
                ->getPaymentPart();

            $this->assertSameAsReferenceFile($mpdf, self::TEST_DATA_DIR . 'qr-full-set.' . $language . '.pdf');
        }
    }

    public function testUtf8SpecialCharsWithCoreFont(): void
    {
        $mpdf = $this->instantiateMpdf();
        (new MpdfOutput($this->getUtf8QrBill(), 'en', $mpdf))
            ->setDisplayOptions((new DisplayOptions())->setPrintable(true))
            ->getPaymentPart();

        $this->assertSameAsReferenceFile($mpdf, self::TEST_DATA_DIR . 'qr-utf8.pdf');
    }

    public function testUtf8SpecialCharsWithCustomFont(): void
    {
        // A font shipped with mPDF, which is not allowed by the style guide, but sufficient to test the font handling
        $mpdf = $this->instantiateMpdf();
        (new MpdfOutput($this->getUtf8QrBill(), 'en', $mpdf, font: 'dejavusans'))
            ->setDisplayOptions((new DisplayOptions())->setPrintable(false)->setDisplayScissors(true)->setDisplayTextDownArrows(true))
            ->getPaymentPart();

        $this->assertSameAsReferenceFile($mpdf, self::TEST_DATA_DIR . 'qr-utf8.custom-font.pdf');
    }

    public function testOffset(): void
    {
        $qrBill = (new QrBillTestDataRepository())->getQrBillFullSet();

        $variations = [
            'scissors' => (new DisplayOptions())->setPrintable(false)->setDisplayScissors(true),
            'scissorsdown' => (new DisplayOptions())->setPrintable(false)->setDisplayScissors(true)->setPositionScissorsAtBottom(true),
            'textarrows' => (new DisplayOptions())->setPrintable(false)->setDisplayTextDownArrows(true),
        ];

        foreach ($variations as $suffix => $layout) {
            $mpdf = $this->instantiateMpdf();
            (new MpdfOutput($qrBill, 'en', $mpdf, 10, -20))
                ->setDisplayOptions($layout)
                ->getPaymentPart();

            $this->assertSameAsReferenceFile($mpdf, self::TEST_DATA_DIR . 'qr-full-set.offset.' . $suffix . '.pdf');
        }
    }

    public function testItThrowsSvgNotSupportedException(): void
    {
        $this->expectException(InvalidMpdfImageFormat::class);

        $mpdf = $this->instantiateMpdf();
        (new MpdfOutput((new QrBillTestDataRepository())->getQrBillFullSet(), 'en', $mpdf))
            ->setQrCodeImageFormat(QrCode::FILE_FORMAT_SVG);
    }

    public function testItThrowsUnsupportedFontExceptionInCoreFontsMode(): void
    {
        $mpdf = $this->instantiateMpdf(['mode' => 'c']);
        $stateBefore = $this->getMpdfState($mpdf);

        try {
            (new MpdfOutput((new QrBillTestDataRepository())->getQrBillFullSet(), 'en', $mpdf, font: 'dejavusans'))
                ->getPaymentPart();
            $this->fail('No exception thrown');
        } catch (UnsupportedFontException) {
            // The document must be restored, also if an error occurs
            $this->assertSame($stateBefore, $this->getMpdfState($mpdf));
        }
    }

    public function testOutputIsIndependentOfDocumentState(): void
    {
        $qrBill = (new QrBillTestDataRepository())->getQrBillFullSet();
        $layout = (new DisplayOptions())->setPrintable(false)->setDisplayScissors(true)->setDisplayTextDownArrows(true);

        // The font is set in both documents, as mPDF numbers the fonts in the order they are added
        $defaultMpdf = $this->instantiateMpdf();
        $defaultMpdf->SetFont('dejavuserif', 'BI', 20);
        $expectedContent = $this->getAddedPageContent($defaultMpdf, new MpdfOutput($qrBill, 'en', $defaultMpdf), $layout);

        $mpdf = $this->instantiateMpdf();
        $this->changeDocumentState($mpdf);
        $content = $this->getAddedPageContent($mpdf, new MpdfOutput($qrBill, 'en', $mpdf), $layout);

        $this->assertSame($expectedContent, $content);
    }

    public function testOutputIsIndependentOfSettingsEqualToItsOwn(): void
    {
        $qrBill = (new QrBillTestDataRepository())->getQrBillFullSet();
        $layout = (new DisplayOptions())->setPrintable(false)->setDisplayScissors(true);

        $defaultMpdf = $this->instantiateMpdf();
        $defaultMpdf->SetFont('czapfdingbats', '', 20);
        $expectedContent = $this->getAddedPageContent($defaultMpdf, new MpdfOutput($qrBill, 'en', $defaultMpdf), $layout);

        // mPDF does not write settings which equal the ones written last, but the output must not rely on them
        $mpdf = $this->instantiateMpdf();
        $mpdf->SetFont('czapfdingbats', '', 14);
        $mpdf->SetLineWidth(0.1);
        $mpdf->SetDash(0.6, 0.6);
        $content = $this->getAddedPageContent($mpdf, new MpdfOutput($qrBill, 'en', $mpdf), $layout);

        $this->assertSame($expectedContent, $content);
    }

    public function testDocumentStateIsRestored(): void
    {
        $qrBill = (new QrBillTestDataRepository())->getQrBillFullSet();

        foreach ([null, 'dejavusans'] as $font) {
            $mpdf = $this->instantiateMpdf();
            $this->changeDocumentState($mpdf);
            $stateBefore = $this->getMpdfState($mpdf);
            $pageContent = $mpdf->pages[$mpdf->page];

            (new MpdfOutput($qrBill, 'en', $mpdf, font: $font))
                ->setDisplayOptions((new DisplayOptions())->setPrintable(false)->setDisplayScissors(true)->setDisplayTextDownArrows(true))
                ->getPaymentPart();

            $this->assertSame($stateBefore, $this->getMpdfState($mpdf));

            // The current font is still the one in the list of fonts, so mPDF embeds the characters used later on
            $fontKey = $mpdf->FontFamily . $mpdf->FontStyle;
            $mpdf->fonts[$fontKey]['probe'] = true;
            $this->assertArrayHasKey('probe', $mpdf->CurrentFont);

            // The graphics state is saved and restored around the added content
            $addedContent = substr($mpdf->pages[$mpdf->page], strlen($pageContent));
            $this->assertStringStartsWith("q\n", $addedContent);
            $this->assertStringEndsWith("\nQ\n", $addedContent);
        }
    }

    public function testContentAddedAfterwardsIsUnaffected(): void
    {
        $expectedMpdf = $this->instantiateMpdf();
        $this->changeDocumentState($expectedMpdf);
        $expectedContent = $this->getContentAddedByUser($expectedMpdf);

        $mpdf = $this->instantiateMpdf();
        $this->changeDocumentState($mpdf);
        (new MpdfOutput((new QrBillTestDataRepository())->getQrBillFullSet(), 'en', $mpdf))
            ->setDisplayOptions((new DisplayOptions())->setPrintable(false)->setDisplayScissors(true))
            ->getPaymentPart();
        $content = $this->getContentAddedByUser($mpdf);

        $this->assertSame($expectedContent, $content);
    }

    private function getContentAddedByUser(Mpdf $mpdf): string
    {
        $before = strlen($mpdf->pages[$mpdf->page]);

        $mpdf->SetXY(30, 40);
        $mpdf->Cell(100, 10, 'After äöü', 1, 1, 'L', true);
        $mpdf->MultiCell(0, 10, 'A longer text, which is wrapped at the right margin of the page, as set by the user.');
        $mpdf->Line(30, 80, 100, 80);
        $mpdf->SetLineWidth(0.5);
        $mpdf->SetFontSize(12);
        $mpdf->Cell(100, 10, 'Smaller');

        return substr($mpdf->pages[$mpdf->page], $before);
    }

    private function changeDocumentState(Mpdf $mpdf): void
    {
        $mpdf->SetFont('dejavuserif', 'BI', 20);
        $mpdf->SetTextColor(255, 0, 0);
        $mpdf->SetDrawColor(0, 0, 255);
        $mpdf->SetFillColor(0, 255, 0);
        $mpdf->SetLineWidth(1.5);
        $mpdf->SetDash(2, 1);
        $mpdf->SetAutoPageBreak(true, 30);
        $mpdf->SetLeftMargin(30);
        $mpdf->SetRightMargin(40);
        $mpdf->cMarginL = 3;
        $mpdf->cMarginR = 4;
        $mpdf->ws = 2;
        $mpdf->charspacing = 1;
    }

    /**
     * Returns the content which the output added to the current page.
     */
    private function getAddedPageContent(Mpdf $mpdf, MpdfOutput $output, DisplayOptions $layout): string
    {
        $before = strlen($mpdf->pages[$mpdf->page]);

        $output->setDisplayOptions($layout)->getPaymentPart();

        return substr($mpdf->pages[$mpdf->page], $before);
    }

    /**
     * @return array<string, mixed>
     */
    private function getMpdfState(Mpdf $mpdf): array
    {
        return [
            'font' => [$mpdf->FontFamily, $mpdf->FontStyle, $mpdf->FontSizePt, $mpdf->FontSize, $mpdf->usingCoreFont, $mpdf->CurrentFont['name'] ?? null],
            'encoding' => $mpdf->mb_enc,
            'text' => [$mpdf->textvar, $mpdf->charspacing, $mpdf->ws],
            'lineWidth' => $mpdf->LineWidth,
            'colors' => [$mpdf->DrawColor, $mpdf->FillColor, $mpdf->TextColor, $mpdf->ColorFlag],
            'margins' => [$mpdf->lMargin, $mpdf->rMargin, $mpdf->cMarginL, $mpdf->cMarginR],
            'pageBreak' => [$mpdf->autoPageBreak, $mpdf->bMargin, $mpdf->PageBreakTrigger],
            'angle' => $mpdf->angle,
            'pageOutput' => $mpdf->pageoutput[$mpdf->page] ?? null,
        ];
    }

    private function getUtf8QrBill(): QrBill
    {
        return (new QrBillTestDataRepository())->createQrBill([
            'header',
            'creditorInformationQrIban',
            'creditor',
            'paymentAmountInformation',
            'paymentReferenceQr',
            'utf8SpecialCharsUltimateDebtor'
        ]);
    }

    /**
     * @param array<string, mixed> $config
     */
    private function instantiateMpdf(array $config = []): Mpdf
    {
        $mpdf = new Mpdf($config + ['format' => 'A4', 'tempDir' => sys_get_temp_dir() . '/mpdf']);
        $mpdf->AddPage();

        return $mpdf;
    }

    private function assertSameAsReferenceFile(Mpdf $mpdf, string $file): void
    {
        $output = $mpdf->Output('', 'S');

        if ($this->regenerateReferenceFiles) {
            file_put_contents($file, $output);
        }

        $contents = $this->getActualPdfContents($output);

        $this->assertNotNull($contents);
        $this->assertSame($this->getActualPdfContents((string) file_get_contents($file)), $contents, basename($file));
    }

    /**
     * Extracts the content of the page, and ignores all meta data and embedded files, which may differ in different
     * versions of mPDF. The content is uncompressed, as the compressed data may differ in different environments.
     */
    private function getActualPdfContents(string $fileContents): ?string
    {
        if (!preg_match('/stream\r?\n(.*?)\r?\nendstream/s', $fileContents, $matches)) {
            return null;
        }

        return @gzuncompress($matches[1]) ?: $matches[1];
    }
}
