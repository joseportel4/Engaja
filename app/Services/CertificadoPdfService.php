<?php

namespace App\Services;

use App\Models\Certificado;
use Spatie\Browsershot\Browsershot;
use Spatie\LaravelPdf\Facades\Pdf;
use Spatie\LaravelPdf\PdfBuilder;

class CertificadoPdfService
{
    /**
     * Monta o PdfBuilder do certificado com a configuração de página compartilhada
     * pelos pontos de download/zip/preview do Engaja e do Cartas.
     *
     * `preferCSSPageSize` alinha a folha do PDF ao `@page` do CSS (A4 paisagem,
     * 297x210mm). Sem isso o Puppeteer gera a folha alguns décimos de mm maior que
     * a área pintada, deixando uma faixa branca fina nas bordas do certificado.
     */
    public function gerar(Certificado $certificado): PdfBuilder
    {
        return Pdf::view('certificados.pdf', ['certificado' => $certificado])
            ->format('a4')
            ->landscape()
            ->margins(0, 0, 0, 0)
            ->withBrowsershot(fn (Browsershot $browsershot) => $browsershot->setOption('preferCSSPageSize', true));
    }
}
