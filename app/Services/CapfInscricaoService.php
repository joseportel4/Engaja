<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

class CapfInscricaoService
{
    /**
     * Partículas mantidas em minúsculo quando não iniciam o nome completo.
     *
     * @var array<int, string>
     */
    private const PARTICULAS_MINUSCULAS = [
        'da',
        'das',
        'de',
        'do',
        'dos',
        'e',
    ];

    /**
     * Padroniza o nome completo com iniciais maiúsculas e o restante minúsculo.
     */
    public function formatarNomeCompleto(?string $nome): string
    {
        $limpo = preg_replace('/\s+/u', ' ', trim((string) $nome)) ?? '';

        if ($limpo === '') {
            return '';
        }

        $palavras = explode(' ', mb_strtolower($limpo, 'UTF-8'));

        $formatadas = array_map(function (string $palavra, int $indice): string {
            if ($indice > 0 && in_array($palavra, self::PARTICULAS_MINUSCULAS, true)) {
                return $palavra;
            }

            return mb_strtoupper(mb_substr($palavra, 0, 1, 'UTF-8'), 'UTF-8')
                .mb_substr($palavra, 1, null, 'UTF-8');
        }, $palavras, array_keys($palavras));

        return implode(' ', $formatadas);
    }

    public function possuiNomeESobrenome(?string $nome): bool
    {
        $limpo = preg_replace('/\s+/u', ' ', trim((string) $nome)) ?? '';

        if ($limpo === '') {
            return false;
        }

        $palavras = array_values(array_filter(
            explode(' ', $limpo),
            fn (string $parte): bool => preg_match('/\p{L}/u', $parte) === 1
        ));

        return count($palavras) >= 2;
    }

    public function normalizarDigitos(?string $valor): string
    {
        return preg_replace('/\D+/', '', (string) $valor) ?? '';
    }

    public function validarCpf(?string $cpf): bool
    {
        $digitos = $this->normalizarDigitos($cpf);

        if (strlen($digitos) !== 11 || preg_match('/^(\d)\1{10}$/', $digitos)) {
            return false;
        }

        for ($t = 9; $t < 11; $t++) {
            $soma = 0;
            for ($c = 0; $c < $t; $c++) {
                $soma += ((int) $digitos[$c]) * (($t + 1) - $c);
            }
            $digito = ((10 * $soma) % 11) % 10;
            if ((int) $digitos[$t] !== $digito) {
                return false;
            }
        }

        return true;
    }

    /**
     * Aceita dd/mm/aaaa, dd/mm/aa ou Y-m-d e retorna Y-m-d caso seja uma data válida no passado.
     */
    public function normalizarDataNascimento(?string $valor): ?string
    {
        $bruto = trim((string) $valor);

        if ($bruto === '') {
            return null;
        }

        $data = null;

        try {
            if (preg_match('/^(\d{2})\/(\d{2})\/(\d{4})$/', $bruto, $matches)) {
                $dia = (int) $matches[1];
                $mes = (int) $matches[2];
                $ano = (int) $matches[3];
                if (checkdate($mes, $dia, $ano)) {
                    $data = Carbon::createFromDate($ano, $mes, $dia)->startOfDay();
                }
            } elseif (preg_match('/^(\d{2})\/(\d{2})\/(\d{2})$/', $bruto, $matches)) {
                $dia = (int) $matches[1];
                $mes = (int) $matches[2];
                $anoCurto = (int) $matches[3];
                $anoAtualCurto = (int) now()->format('y');
                $ano = $anoCurto > $anoAtualCurto ? 1900 + $anoCurto : 2000 + $anoCurto;
                if (checkdate($mes, $dia, $ano)) {
                    $data = Carbon::createFromDate($ano, $mes, $dia)->startOfDay();
                }
            } elseif (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $bruto, $matches)) {
                $ano = (int) $matches[1];
                $mes = (int) $matches[2];
                $dia = (int) $matches[3];
                if (checkdate($mes, $dia, $ano)) {
                    $data = Carbon::createFromDate($ano, $mes, $dia)->startOfDay();
                }
            }
        } catch (Throwable) {
            return null;
        }

        if (! $data || $data->isFuture() || $data->year < 1900) {
            return null;
        }

        return $data->format('Y-m-d');
    }

    public function gerarTokenFormulario(): string
    {
        $timestamp = (string) now()->timestamp;
        $nonce = Str::random(16);
        $payload = "{$timestamp}.{$nonce}";
        $signature = hash_hmac('sha256', $payload, $this->signingKey());

        return base64_encode("{$payload}.{$signature}");
    }

    public function validarTokenFormulario(?string $token): bool
    {
        if (! is_string($token) || trim($token) === '') {
            return false;
        }

        $decoded = base64_decode($token, true);
        if (! is_string($decoded)) {
            return false;
        }

        $parts = explode('.', $decoded);
        if (count($parts) !== 3) {
            return false;
        }

        [$timestamp, $nonce, $signature] = $parts;

        if (! ctype_digit($timestamp) || $nonce === '') {
            return false;
        }

        $expected = hash_hmac('sha256', "{$timestamp}.{$nonce}", $this->signingKey());
        if (! hash_equals($expected, $signature)) {
            return false;
        }

        $ttlSeconds = max(60, (int) config('capf.token_ttl_minutes') * 60);
        $age = now()->timestamp - (int) $timestamp;

        return $age >= -60 && $age <= $ttlSeconds;
    }

    public function recaptchaAtivo(): bool
    {
        return filled(config('capf.recaptcha.site_key'))
            && filled(config('capf.recaptcha.secret_key'));
    }

    /**
     * Resolve URLs externas configuradas com placeholder {CAPF_IFRAME_ALLOWED_ORIGINS},
     * caminho relativo (/...) ou URL absoluta (https://...).
     */
    public function resolverUrlExterna(?string $valor): ?string
    {
        $bruto = trim((string) ($valor ?? ''));

        if ($bruto === '' || $bruto === '#') {
            return null;
        }

        $allowedOrigins = config('capf.iframe_allowed_origins');
        $primeiraOrigem = is_array($allowedOrigins) && ! empty($allowedOrigins)
            ? (string) $allowedOrigins[0]
            : (string) config('capf.default_origin');
        $baseOrigin = rtrim($primeiraOrigem, '/');

        $resolvida = str_replace(
            ['{CAPF_IFRAME_ALLOWED_ORIGINS}', '${CAPF_IFRAME_ALLOWED_ORIGINS}'],
            $baseOrigin,
            $bruto
        );

        if (preg_match('/^https?:\/\//i', $resolvida)) {
            return $resolvida;
        }

        if ($baseOrigin === '') {
            return null;
        }

        return $baseOrigin.'/'.ltrim($resolvida, '/');
    }

    public function verificarRecaptcha(?string $responseToken, ?string $ip = null): bool
    {
        if (! $this->recaptchaAtivo()) {
            return true;
        }

        if (! is_string($responseToken) || trim($responseToken) === '') {
            return false;
        }

        try {
            $payload = [
                'secret' => config('capf.recaptcha.secret_key'),
                'response' => $responseToken,
            ];

            if (filled($ip)) {
                $payload['remoteip'] = $ip;
            }

            $response = Http::asForm()
                ->timeout(10)
                ->post(config('capf.recaptcha.verify_url'), $payload);

            return $response->successful() && (bool) $response->json('success', false);
        } catch (Throwable) {
            return false;
        }
    }

    private function signingKey(): string
    {
        $key = (string) config('app.key');

        if (str_starts_with($key, 'base64:')) {
            $decoded = base64_decode(substr($key, 7), true);
            if (is_string($decoded)) {
                return $decoded;
            }
        }

        return $key;
    }
}
