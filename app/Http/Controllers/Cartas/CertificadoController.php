<?php

namespace App\Http\Controllers\Cartas;

use App\Http\Controllers\Controller;
use App\Models\Certificado;
use App\Services\CertificadoPdfService;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Spatie\LaravelPdf\PdfBuilder;

class CertificadoController extends Controller
{
    public function __construct(private readonly CertificadoPdfService $certificadoPdf) {}

    public function index(Request $request): View
    {
        $participanteId = $request->user()->participante?->id;

        $certificados = $participanteId === null
            ? collect()
            : Certificado::with('modelo')
                ->where('participante_id', $participanteId)
                ->orderByDesc('created_at')
                ->get();

        return view('cartas.certificados.index', compact('certificados'));
    }

    public function download(Request $request, Certificado $certificado): PdfBuilder
    {
        $participanteId = $request->user()->participante?->id;

        abort_unless(
            $participanteId !== null && (int) $certificado->participante_id === (int) $participanteId,
            403
        );

        $certificado->loadMissing('modelo');

        return $this->certificadoPdf
            ->gerar($certificado)
            ->download('certificado-'.$certificado->id.'.pdf');
    }
}
