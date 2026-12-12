<?php declare(strict_types=1);

namespace Sprain\SwissQrBill\PaymentPart\Output\MpdfOutput;

use Mpdf\Mpdf;
use Sprain\SwissQrBill\Exception\InvalidMpdfImageFormat;
use Sprain\SwissQrBill\PaymentPart\Output\AbstractOutput;
use Sprain\SwissQrBill\PaymentPart\Output\Element\FurtherInformation;
use Sprain\SwissQrBill\PaymentPart\Output\Element\OutputElementInterface;
use Sprain\SwissQrBill\PaymentPart\Output\Element\Placeholder;
use Sprain\SwissQrBill\PaymentPart\Output\Element\Text;
use Sprain\SwissQrBill\PaymentPart\Output\Element\Title;
use Sprain\SwissQrBill\PaymentPart\Output\LineStyle;
use Sprain\SwissQrBill\PaymentPart\Translation\Translation;
use Sprain\SwissQrBill\QrBill;
use Sprain\SwissQrBill\QrCode\QrCode;

/**
 * Renders the payment part into an mPDF document.
 *
 * By default, Helvetica is used as a PDF core font: it is not embedded, but provided by the PDF viewer. Like with
 * FpdfOutput and TcPdfOutput, the text is then limited to the characters of Windows-1252, other characters are
 * replaced by "?".
 *
 * To support other characters, embed a font file: register a TrueType font with mPDF and pass its family name as
 * $font. The text may then contain all characters of this font. The Style Guide QR-bill only allows Helvetica, Arial,
 * Frutiger and Liberation Sans. mPDF does not ship any of them, so make sure to register one of these fonts.
 *
 * Limitations:
 * - SVG is not supported as QR code image format.
 * - A custom font can not be used if mPDF only uses core fonts (mode "c"). An UnsupportedFontException is thrown.
 * - The payment part is drawn in the coordinate system of the page. Transformations which are active while the
 *   payment part is added, e.g. a rotation set with Mpdf::Rotate(), are applied to it as well.
 */
final class MpdfOutput extends AbstractOutput
{
    // mPDF
    private const BORDER = 0;
    private const ALIGN_LEFT = 'L';
    private const ALIGN_RIGHT = 'R';
    private const ALIGN_CENTER = 'C';
    private const FONT_CORE = 'chelvetica';
    private const FONT_UNICODE = 'czapfdingbats';
    private const FONT_UNICODE_CHAR_SCISSORS = '"';
    private const FONT_UNICODE_CHAR_DOWN_ARROW = 't';
    private const ENCODING_CORE_FONTS = 'windows-1252';
    private const ENCODING_UNICODE = 'UTF-8';

    // Positioning
    private const CURRENCY_AMOUNT_Y = 259.3;
    private const AMOUNT_LINE_SPACING = 1.2;
    private const AMOUNT_LINE_SPACING_RCPT = 0.6;
    private const LEFT_PART_X = 4;
    private const RIGHT_PART_X = 66;
    private const RIGHT_PART_X_INFO = 117;
    private const TITLE_Y = 195.2;

    // Font size
    private const FONT_SIZE_MAIN_TITLE = 11;
    private const FONT_SIZE_TITLE_RECEIPT = 6;
    private const FONT_SIZE_RECEIPT = 8;
    private const FONT_SIZE_TITLE_PAYMENT_PART = 8;
    private const FONT_SIZE_PAYMENT_PART = 10;
    private const FONT_SIZE_FURTHER_INFORMATION = 7;
    private const FONT_SIZE_SCISSORS = 14;
    private const FONT_SIZE_DOWN_ARROW = 10;

    // Line spacing
    private const LINE_SPACING_RECEIPT = 3.4;
    private const LINE_SPACING_PAYMENT_PART = 4.8;

    // Margins in mm, as FPDF uses them by default
    private const PAGE_MARGIN = 10;
    private const CELL_MARGIN = 1;

    // Settings of mPDF which are changed while rendering and restored afterwards
    private const MPDF_STATE_PROPERTIES = [
        'FontFamily', 'FontStyle', 'FontSizePt', 'FontSize', 'usingCoreFont', 'mb_enc', 'textvar', 'charspacing', 'ws',
        'currentfontfamily', 'currentfontstyle', 'currentfontsize',
        'LineWidth', 'DrawColor', 'FillColor', 'TextColor', 'ColorFlag', 'cMarginL', 'cMarginR', 'lMargin', 'rMargin',
        'autoPageBreak', 'bMargin', 'PageBreakTrigger',
    ];

    private float $amountLS = 0;

    public function __construct(
        QrBill $qrBill,
        string $language,
        private readonly Mpdf $mpdf,
        private readonly float $offsetX = 0,
        private readonly float $offsetY = 0,
        private readonly ?string $font = null
    ) {
        parent::__construct($qrBill, $language);
        $this->setQrCodeImageFormat(QrCode::FILE_FORMAT_PNG);
    }

    public function getPaymentPart(): ?string
    {
        $retainedState = $this->getDocumentState();
        $this->setUpDocument();

        try {
            $this->addSeparatorContentIfNotPrintable();

            $this->addInformationContentReceipt();
            $this->addCurrencyContentReceipt();
            $this->addAmountContentReceipt();

            $this->addSwissQrCodeImage();
            $this->addInformationContent();
            $this->addCurrencyContent();
            $this->addAmountContent();
            $this->addFurtherInformationContent();
        } finally {
            $this->restoreDocument($retainedState);
        }

        return null;
    }

    public function setQrCodeImageFormat(string $fileExtension): static
    {
        if (QrCode::FILE_FORMAT_SVG === $fileExtension) {
            throw new InvalidMpdfImageFormat('SVG images are not supported by MpdfOutput.');
        }

        $this->qrCodeImageFormat = $fileExtension;

        return $this;
    }

    /**
     * @return array<string, mixed>
     */
    private function getDocumentState(): array
    {
        $state = [];
        foreach (self::MPDF_STATE_PROPERTIES as $property) {
            $state[$property] = $this->mpdf->$property;
        }

        // Settings mPDF has written to the page last
        $state['pageoutput'] = $this->mpdf->pageoutput[$this->mpdf->page] ?? null;
        $state['CurrentFont'] = $this->mpdf->CurrentFont;

        return $state;
    }

    /**
     * Sets everything the layout relies on, independent of how the document has been set up.
     */
    private function setUpDocument(): void
    {
        // Save the graphics state of the page, to restore it afterwards
        $this->mpdf->_out('q');

        // Make mPDF write every setting, also if the user has set the same before
        unset($this->mpdf->pageoutput[$this->mpdf->page]);
        $this->mpdf->FontFamily = '';

        $this->mpdf->SetAutoPageBreak(false);
        $this->mpdf->SetDash();
        $this->mpdf->ws = 0;
        $this->mpdf->charspacing = 0;
        $this->mpdf->textvar = 0;
        $this->mpdf->_out('0 Tw 0 Tc');

        $this->mpdf->lMargin = self::PAGE_MARGIN;
        $this->mpdf->rMargin = self::PAGE_MARGIN;
        $this->mpdf->cMarginL = self::CELL_MARGIN;
        $this->mpdf->cMarginR = self::CELL_MARGIN;

        $this->mpdf->SetTextColor(0);
        $this->mpdf->SetDrawColor(0);
        $this->mpdf->SetFillColor(0);

        // mPDF converts the text to the encoding of core fonts, if its encoding is set accordingly
        $this->mpdf->mb_enc = null === $this->font ? self::ENCODING_CORE_FONTS : self::ENCODING_UNICODE;
    }

    /**
     * @param array<string, mixed> $state
     */
    private function restoreDocument(array $state): void
    {
        $this->mpdf->_out('Q');

        foreach (self::MPDF_STATE_PROPERTIES as $property) {
            $this->mpdf->$property = $state[$property];
        }

        if (null === $state['pageoutput']) {
            unset($this->mpdf->pageoutput[$this->mpdf->page]);
        } else {
            $this->mpdf->pageoutput[$this->mpdf->page] = $state['pageoutput'];
        }

        // mPDF keeps the current font as a reference into its list of fonts, e.g. to collect the characters to embed
        $fontKey = $state['FontFamily'] . $state['FontStyle'];
        if (isset($this->mpdf->fonts[$fontKey])) {
            $this->mpdf->CurrentFont = &$this->mpdf->fonts[$fontKey];
        } else {
            $this->mpdf->CurrentFont = $state['CurrentFont'];
        }
    }

    private function addSwissQrCodeImage(): void
    {
        // mPDF reads data URIs itself, so this also works without allow_url_fopen
        $this->mpdf->Image(
            $this->getQrCode()->getDataUri($this->getQrCodeImageFormat()),
            67 + $this->offsetX,
            209.5 + $this->offsetY,
            46,
            46,
            'png'
        );
    }

    private function addInformationContentReceipt(): void
    {
        // Title
        $this->setFont('B', self::FONT_SIZE_MAIN_TITLE);
        $this->setXY(self::LEFT_PART_X, self::TITLE_Y);
        $this->multiCell(0, 7, Translation::get('receipt', $this->language));

        // Elements
        $this->setY(204);
        foreach ($this->getInformationElementsOfReceipt() as $receiptInformationElement) {
            $this->setX(self::LEFT_PART_X);
            $this->setContentElement($receiptInformationElement, true);
        }

        // Acceptance section
        $this->setFont('B', self::FONT_SIZE_TITLE_RECEIPT);
        $this->setXY(self::LEFT_PART_X, 274.3);
        $this->mpdf->Cell(54, 0, $this->encodeForCurrentFont(Translation::get('acceptancePoint', $this->language)), self::BORDER, 0, self::ALIGN_RIGHT);
    }

    private function addInformationContent(): void
    {
        // Title
        $this->setFont('B', self::FONT_SIZE_MAIN_TITLE);
        $this->setXY(self::RIGHT_PART_X, self::TITLE_Y);
        $this->multiCell(48, 7, Translation::get('paymentPart', $this->language));

        // Elements
        $this->setY(197.3);
        foreach ($this->getInformationElements() as $informationElement) {
            $this->setX(self::RIGHT_PART_X_INFO);
            $this->setContentElement($informationElement, false);
        }
    }

    private function addCurrencyContentReceipt(): void
    {
        $this->setY(self::CURRENCY_AMOUNT_Y);
        foreach ($this->getCurrencyElements() as $receiptCurrencyElement) {
            $this->amountLS = self::AMOUNT_LINE_SPACING_RCPT;
            $this->setX(self::LEFT_PART_X);
            $this->setContentElement($receiptCurrencyElement, true);
            $this->amountLS = 0;
        }
    }

    private function addAmountContentReceipt(): void
    {
        $this->setY(self::CURRENCY_AMOUNT_Y);
        foreach ($this->getAmountElementsReceipt() as $receiptAmountElement) {
            $this->amountLS = self::AMOUNT_LINE_SPACING_RCPT;
            $this->setX(16);
            $this->setContentElement($receiptAmountElement, true);
            $this->amountLS = 0;
        }
    }

    private function addCurrencyContent(): void
    {
        $this->setY(self::CURRENCY_AMOUNT_Y);
        foreach ($this->getCurrencyElements() as $currencyElement) {
            $this->amountLS = self::AMOUNT_LINE_SPACING;
            $this->setX(self::RIGHT_PART_X);
            $this->setContentElement($currencyElement, false);
            $this->amountLS = 0;
        }
    }

    private function addAmountContent(): void
    {
        $this->setY(self::CURRENCY_AMOUNT_Y);
        foreach ($this->getAmountElements() as $amountElement) {
            $this->amountLS = self::AMOUNT_LINE_SPACING;
            $this->setX(80);
            $this->setContentElement($amountElement, false);
            $this->amountLS = 0;
        }
    }

    private function addFurtherInformationContent(): void
    {
        $this->setXY(self::RIGHT_PART_X, 286);

        foreach ($this->getFurtherInformationElements() as $furtherInformationElement) {
            $this->setX(self::RIGHT_PART_X);
            $this->setContentElement($furtherInformationElement, false);
        }
    }

    private function addSeparatorContentIfNotPrintable(): void
    {
        $layout = $this->getDisplayOptions();
        if ($layout->isPrintable()) {
            return;
        }

        if ($layout->getLineStyle() !== LineStyle::NONE) {
            $this->mpdf->SetLineWidth(0.1);
            if ($layout->getLineStyle() === LineStyle::DASHED) {
                $this->mpdf->SetDash(0.6, 0.6);
            }
            $this->mpdf->Line(2 + $this->offsetX, 193 + $this->offsetY, 208 + $this->offsetX, 193 + $this->offsetY);
            $this->mpdf->Line(62 + $this->offsetX, 193 + $this->offsetY, 62 + $this->offsetX, 296 + $this->offsetY);
            $this->mpdf->SetDash();
        }

        if ($layout->isDisplayScissors()) {
            $this->mpdf->SetFont(self::FONT_UNICODE, '', self::FONT_SIZE_SCISSORS);

            // horizontal scissors
            $this->setXY(2 + 5, 193 + 0.2);
            $this->mpdf->Cell(1, 0, self::FONT_UNICODE_CHAR_SCISSORS, 0, 0, self::ALIGN_CENTER);

            // vertical scissors
            if ($layout->isPositionScissorsAtBottom()) {
                $this->addRotatedText(62 + 1.7, 193 + 90, self::FONT_UNICODE_CHAR_SCISSORS, 90);
            } else {
                $this->addRotatedText(62 - 1.7, 193 + 4, self::FONT_UNICODE_CHAR_SCISSORS, -90);
            }
        }

        if ($layout->isDisplayText()) {
            $this->setFont('', self::FONT_SIZE_FURTHER_INFORMATION);
            $y = 189.6;
            $this->setXY(5, $y);
            $separateText = Translation::get('separate', $this->language);
            $this->multiCell($this->mpdf->w - 10, 0, $separateText, self::BORDER, self::ALIGN_CENTER);

            if ($layout->isDisplayTextDownArrows()) {
                $textWidth = $this->mpdf->GetStringWidth($this->encodeForCurrentFont($separateText));
                $arrowMargin = 3;
                $yoffset = 0.6;
                $this->mpdf->SetFont(self::FONT_UNICODE, '', self::FONT_SIZE_DOWN_ARROW);

                $arrows = str_pad('', 3, self::FONT_UNICODE_CHAR_DOWN_ARROW);

                $xstart = ($this->mpdf->w / 2) + $this->offsetX - ($textWidth / 2);
                $this->mpdf->SetXY($xstart - $arrowMargin, $y + $this->offsetY - $yoffset);
                $this->mpdf->Cell(3, 1, $arrows, 0, 0, self::ALIGN_RIGHT);

                $xstart = ($this->mpdf->w / 2) + $this->offsetX + ($textWidth / 2);
                $this->mpdf->SetXY($xstart, $y + $this->offsetY - $yoffset);
                $this->mpdf->Cell(3, 1, $arrows, 0, 0, self::ALIGN_LEFT);
            }
        }
    }

    /**
     * Places the baseline of the text at $x/$y, rotated around this point.
     * Mpdf::Rotate() is not used, as it would end a rotation set by the user.
     */
    private function addRotatedText(float $x, float $y, string $text, float $angle): void
    {
        $x += $this->offsetX;
        $y += $this->offsetY;

        $radians = $angle * M_PI / 180;
        $cos = cos($radians);
        $sin = sin($radians);
        $cx = $x * Mpdf::SCALE;
        $cy = ($this->mpdf->h - $y) * Mpdf::SCALE;

        $this->mpdf->_out(sprintf('q %.5F %.5F %.5F %.5F %.3F %.3F cm 1 0 0 1 %.3F %.3F cm', $cos, $sin, -$sin, $cos, $cx, $cy, -$cx, -$cy));
        $this->mpdf->Text($x, $y, $text);
        $this->mpdf->_out('Q');
    }

    private function setContentElement(OutputElementInterface $element, bool $isReceiptPart): void
    {
        if ($element instanceof FurtherInformation) {
            $this->setFurtherInformationElement($element);
        }

        if ($element instanceof Title) {
            $this->setTitleElement($element, $isReceiptPart);
        }

        if ($element instanceof Text) {
            $this->setTextElement($element, $isReceiptPart);
        }

        if ($element instanceof Placeholder) {
            $this->setPlaceholderElement($element);
        }
    }

    private function setTitleElement(Title $element, bool $isReceiptPart): void
    {
        $this->setFont('B', $isReceiptPart ? self::FONT_SIZE_TITLE_RECEIPT : self::FONT_SIZE_TITLE_PAYMENT_PART);
        $this->multiCell(
            0,
            2.8,
            Translation::get(str_replace('text.', '', $element->getTitle()), $this->language)
        );
        $this->mpdf->Ln($this->amountLS);
    }

    private function setTextElement(Text $element, bool $isReceiptPart): void
    {
        $this->setFont('', $isReceiptPart ? self::FONT_SIZE_RECEIPT : self::FONT_SIZE_PAYMENT_PART);
        $this->multiCell(
            $isReceiptPart ? 54 : 0,
            $isReceiptPart ? 3.3 : 4,
            str_replace('text.', '', $element->getText()),
            self::BORDER,
            self::ALIGN_LEFT
        );
        $this->mpdf->Ln($isReceiptPart ? self::LINE_SPACING_RECEIPT : self::LINE_SPACING_PAYMENT_PART);
    }

    private function setFurtherInformationElement(FurtherInformation $element): void
    {
        $this->setFont('', self::FONT_SIZE_FURTHER_INFORMATION);
        $this->multiCell(
            0,
            4,
            $element->getText(),
            self::BORDER,
            self::ALIGN_LEFT
        );
    }

    private function setPlaceholderElement(Placeholder $element): void
    {
        $type = $element->getType();

        switch ($type) {
            case Placeholder::PLACEHOLDER_TYPE_AMOUNT['type']:
                $y = $this->mpdf->y + 1;
                $x = $this->mpdf->x - 2;
                break;
            case Placeholder::PLACEHOLDER_TYPE_AMOUNT_RECEIPT['type']:
                $y = $this->mpdf->y - 2;
                $x = $this->mpdf->x + 11;
                break;
            case Placeholder::PLACEHOLDER_TYPE_PAYABLE_BY['type']:
            case Placeholder::PLACEHOLDER_TYPE_PAYABLE_BY_RECEIPT['type']:
            default:
                $y = $this->mpdf->y + 1;
                $x = $this->mpdf->x + 1;
        }

        $this->mpdf->Image(
            $element->getFile(Placeholder::FILE_TYPE_PNG),
            $x,
            $y,
            $element->getWidth(),
            $element->getHeight()
        );
    }

    private function multiCell(float $w, float $h, string $text, int $border = self::BORDER, string $align = self::ALIGN_LEFT): void
    {
        // mPDF fails on empty text with fonts using OpenType layout features, while there is nothing to draw anyway
        if ('' === $text) {
            $this->mpdf->Ln($h);

            return;
        }

        $this->mpdf->MultiCell($w, $h, $text, $border, $align);
    }

    private function setFont(string $style, float $size): void
    {
        $this->mpdf->SetFont($this->font ?? self::FONT_CORE, $style, $size);

        // In its core-fonts-only mode, mPDF silently replaces other fonts with a core font
        if (null !== $this->font && $this->mpdf->usingCoreFont) {
            throw new UnsupportedFontException(sprintf('The font "%s" can not be embedded by this mPDF instance.', $this->font));
        }
    }

    /**
     * Unlike MultiCell(), Cell() and GetStringWidth() of mPDF expect text in the encoding of the current font.
     */
    private function encodeForCurrentFont(string $text): string
    {
        if (!$this->mpdf->usingCoreFont) {
            return $text;
        }

        return mb_convert_encoding($text, self::ENCODING_CORE_FONTS, 'UTF-8') ?: '';
    }

    private function setX(float $x): void
    {
        $this->mpdf->SetX($x + $this->offsetX);
    }

    private function setY(float $y): void
    {
        $this->mpdf->SetY($y + $this->offsetY);
    }

    private function setXY(float $x, float $y): void
    {
        $this->mpdf->SetXY($x + $this->offsetX, $y + $this->offsetY);
    }
}
