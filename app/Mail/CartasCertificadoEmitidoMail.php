<?php

namespace App\Mail;

use App\Support\CartasUrl;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class CartasCertificadoEmitidoMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(
        public string $nome,
        public string $acao,
        public int $certificadoId,
    ) {}

    public function build(): self
    {
        $url = CartasUrl::route('cartas.certificados.index');

        return $this->subject('Cartas para Esperançar - Seu certificado está disponível!')
            ->view('emails.cartas.certificado-emitido', [
                'voluntarioNome' => $this->nome,
                'acao' => $this->acao,
                'url' => $url,
            ]);
    }
}
