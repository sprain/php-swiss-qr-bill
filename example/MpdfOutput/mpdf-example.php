<?php declare(strict_types=1);

use Mpdf\Mpdf;
use Sprain\SwissQrBill\PaymentPart\Output\DisplayOptions;
use Sprain\SwissQrBill\PaymentPart\Output\MpdfOutput\MpdfOutput;

require __DIR__ . '/../../vendor/autoload.php';

// 1. Let's load the base example to define the qr bill contents
require __DIR__ . '/../example.php';

// 2. Create an mPDF instance (or use an existing one from your project)
$mpdf = new Mpdf(['format' => 'A4']);
$mpdf->AddPage();

// 3. Create a full payment part for mPDF
$output = new MpdfOutput($qrBill, 'en', $mpdf);

// By default, Helvetica is used as a PDF core font: it is not embedded, but provided by the PDF viewer, and only
// supports the characters of Windows-1252.
// To support other characters, embed a font file instead: register a TrueType font allowed by the style guide
// (Helvetica, Arial, Frutiger or Liberation Sans) with mPDF and pass its family name:
// $mpdf = new Mpdf([
//     'format' => 'A4',
//     'fontDir' => [__DIR__ . '/fonts'],
//     'fontdata' => [
//         'liberationsans' => ['R' => 'LiberationSans-Regular.ttf', 'B' => 'LiberationSans-Bold.ttf'],
//     ],
// ]);
// $output = new MpdfOutput($qrBill, 'en', $mpdf, font: 'liberationsans');

// 4. Optional, set layout options
$displayOptions = new DisplayOptions();
$displayOptions
    ->setPrintable(false) // true to remove lines for printing on a perforated stationery
    ->setDisplayTextDownArrows(false) // true to show arrows next to separation text, if shown
    ->setDisplayScissors(false) // true to show scissors instead of separation text
    ->setPositionScissorsAtBottom(false) // true to place scissors at the bottom, if shown
;

// 5. Generate the output
$output
    ->setDisplayOptions($displayOptions)
    ->getPaymentPart();

// 6. For demo purposes, let's save the generated example in a file
$examplePath = __DIR__ . "/mpdf_example.pdf";
$mpdf->Output($examplePath, 'F');

print "PDF example created here : " . $examplePath;
