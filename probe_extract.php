<?php

require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();

use App\Services\Extraction\PdfTextExtractor;
use App\Services\Extraction\RequestPdfParser;
use Illuminate\Contracts\Console\Kernel;

$files = [
    'req' => 'C:/Users/admad/AppData/Local/hermes/attachments/064. P1_REQUISTION_FORM (TN-26-064-E) STORE ENGINE.pdf',
    'spb' => 'C:/Users/admad/AppData/Local/hermes/attachments/spb_half_letter_ptindosamudrama_261203114033.pdf',
];
$parser = new RequestPdfParser;

foreach ($files as $key => $file) {
    echo "================ $key ================\n";
    foreach (['table' => true, 'layout' => false] as $mode => $useTable) {
        $ex = new PdfTextExtractor(null, $useTable);
        try {
            $text = $ex->extract($file);
        } catch (Throwable $e) {
            echo "ERR $mode: ".$e->getMessage()."\n";

            continue;
        }
        $lines = explode("\n", $text);
        echo "--- MODE $mode (".count($lines)." lines) ---\n";
        foreach ($lines as $i => $l) {
            $len = strlen(rtrim($l, "\r"));
            if ($len > 0) {
                echo str_pad((string) ($i + 1), 3, ' ', STR_PAD_LEFT).'|'.str_replace("\f", '<FF>', rtrim($l, "\r"))."|\n";
            }
        }
        try {
            $res = $parser->parse($text);
            echo 'PARSED doc_type='.var_export($res['doc_type'], true).' items='.count($res['items'])."\n";
            echo 'HEADER='.json_encode($res['header'])."\n";
            foreach ($res['items'] as $it) {
                echo "  #{$it['line_no']} code={$it['item_code']} qty={$it['quantity']} unit={$it['unit']} rob={$it['rob_qty']} name={$it['name_raw']} spec={$it['spec']}\n";
            }
        } catch (Throwable $e) {
            echo 'PARSE ERR: '.$e->getMessage()."\n";
        }
    }
}
