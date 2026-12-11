<?php

namespace App\Service;

use Dompdf\Dompdf;
use Dompdf\Options;

final class GeneratorPdfRaportu
{
    public function utworz(string $html): string
    {
        $opcje = new Options();
        $opcje->set('defaultFont', 'DejaVu Sans');
        $opcje->set('isRemoteEnabled', false);
        $opcje->set('isHtml5ParserEnabled', true);
        $opcje->set('chroot', dirname(__DIR__, 2));

        $dokument = new Dompdf($opcje);
        $dokument->loadHtml($html, 'UTF-8');
        $dokument->setPaper('A4');
        $dokument->render();

        return $dokument->output();
    }
}
