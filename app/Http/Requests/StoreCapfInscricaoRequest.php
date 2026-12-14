<?php

namespace App\Http\Requests;

use App\Models\CapfParticipante;
use App\Models\Municipio;
use App\Services\CapfInscricaoService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreCapfInscricaoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        /** @var CapfInscricaoService $service */
        $service = app(CapfInscricaoService::class);

        $this->merge([
            'nome_completo' => $service->formatarNomeCompleto($this->input('nome_completo')),
            'cpf' => $service->normalizarDigitos($this->input('cpf')),
            'data_nascimento_raw' => trim((string) $this->input('data_nascimento', '')),
            'data_nascimento_iso' => $service->normalizarDataNascimento($this->input('data_nascimento')),
            'email' => mb_strtolower(trim((string) $this->input('email', '')), 'UTF-8'),
            'whatsapp' => $service->normalizarDigitos($this->input('whatsapp')),
            'tipo_organizacao' => trim((string) $this->input('tipo_organizacao', '')),
            'organizacao' => preg_replace('/\s+/u', ' ', trim((string) $this->input('organizacao', ''))) ?? '',
            'modalidade' => trim((string) $this->input('modalidade', '')),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'nome_completo' => ['required', 'string', 'max:255'],
            'cpf' => ['required', 'digits:11'],
            'data_nascimento' => ['required', 'string'],
            'email' => ['required', 'string', 'email', 'max:255'],
            'whatsapp' => ['required', 'regex:/^\d{10,11}$/'],
            'estado_id' => ['required', 'integer', 'exists:estados,id'],
            'municipio_id' => ['required', 'integer', 'exists:municipios,id'],
            'tipo_organizacao' => ['required', 'string', 'max:255', Rule::in(config('engaja.organizacoes'))],
            'organizacao' => ['required', 'string', 'max:255'],
            'modalidade' => ['required', 'string', Rule::in(array_keys(config('capf.modalidades')))],
            'aceite_termos' => ['accepted'],
            'website' => ['nullable', 'max:0'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'nome_completo.required' => 'Por favor, digite seu nome e sobrenome completo.',
            'nome_completo.max' => 'O nome completo deve ter no máximo 255 caracteres.',
            'cpf.required' => 'Informe um CPF válido.',
            'cpf.digits' => 'Informe um CPF válido.',
            'data_nascimento.required' => 'Informe sua data de nascimento.',
            'email.required' => 'Informe um endereço de e-mail válido.',
            'email.email' => 'Informe um endereço de e-mail válido.',
            'email.max' => 'O e-mail deve ter no máximo 255 caracteres.',
            'whatsapp.required' => 'Informe seu número de WhatsApp com DDD.',
            'whatsapp.regex' => 'O número de WhatsApp está incompleto. Informe DDD e número válido.',
            'estado_id.required' => 'Selecione o Estado.',
            'estado_id.integer' => 'Selecione um Estado válido.',
            'estado_id.exists' => 'Selecione um Estado válido.',
            'municipio_id.required' => 'Selecione a Cidade.',
            'municipio_id.integer' => 'Selecione uma Cidade válida.',
            'municipio_id.exists' => 'Selecione uma Cidade válida.',
            'tipo_organizacao.required' => 'Selecione o Tipo de Organização.',
            'tipo_organizacao.in' => 'Selecione um Tipo de Organização válido.',
            'organizacao.required' => 'Informe o nome da Organização.',
            'organizacao.max' => 'O nome da Organização deve ter no máximo 255 caracteres.',
            'modalidade.required' => 'Selecione a Modalidade do Curso.',
            'modalidade.in' => 'Selecione uma Modalidade do Curso válida.',
            'aceite_termos.accepted' => 'É necessário declarar que leu e concorda com os termos de uso para prosseguir.',
            'website.max' => 'Não foi possível validar o envio do formulário.',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            /** @var CapfInscricaoService $service */
            $service = app(CapfInscricaoService::class);

            if (! $service->validarTokenFormulario($this->input('_capf_token'))) {
                $validator->errors()->add(
                    '_capf_token',
                    'A sessão do formulário expirou. Atualize a página e tente novamente.'
                );

                return;
            }

            if (! $validator->errors()->has('nome_completo')
                && ! $service->possuiNomeESobrenome($this->input('nome_completo'))) {
                $validator->errors()->add(
                    'nome_completo',
                    'Por favor, digite seu nome e sobrenome completo.'
                );
            }

            $cpf = (string) $this->input('cpf', '');
            if (! $validator->errors()->has('cpf')) {
                if (! $service->validarCpf($cpf)) {
                    $validator->errors()->add('cpf', 'Informe um CPF válido.');
                } elseif (CapfParticipante::query()->where('cpf', $cpf)->exists()) {
                    $validator->errors()->add('cpf', 'Este CPF já está inscrito no curso.');
                }
            }

            if (! $validator->errors()->has('data_nascimento')
                && blank($this->input('data_nascimento_iso'))) {
                $validator->errors()->add(
                    'data_nascimento',
                    'Informe uma data de nascimento válida no formato dd/mm/aaaa.'
                );
            }

            $email = (string) $this->input('email', '');
            if (! $validator->errors()->has('email')
                && CapfParticipante::query()->where('email', $email)->exists()) {
                $validator->errors()->add('email', 'Este e-mail já está inscrito no curso.');
            }

            if (! $validator->errors()->has('estado_id') && ! $validator->errors()->has('municipio_id')) {
                $pertenceAoEstado = Municipio::query()
                    ->whereKey((int) $this->input('municipio_id'))
                    ->where('estado_id', (int) $this->input('estado_id'))
                    ->exists();

                if (! $pertenceAoEstado) {
                    $validator->errors()->add(
                        'municipio_id',
                        'A Cidade selecionada não pertence ao Estado informado.'
                    );
                }
            }

            if ($service->recaptchaAtivo() && $validator->errors()->isEmpty()) {
                $recaptchaToken = $this->input('g-recaptcha-response');

                if (! $service->verificarRecaptcha($recaptchaToken, $this->ip())) {
                    $validator->errors()->add(
                        'g-recaptcha-response',
                        'Por favor, confirme que você não é um robô.'
                    );
                }
            }
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function dadosParticipante(): array
    {
        return [
            'nome_completo' => (string) $this->input('nome_completo'),
            'cpf' => (string) $this->input('cpf'),
            'data_nascimento' => (string) $this->input('data_nascimento_iso'),
            'email' => (string) $this->input('email'),
            'whatsapp' => (string) $this->input('whatsapp'),
            'estado_id' => (int) $this->input('estado_id'),
            'municipio_id' => (int) $this->input('municipio_id'),
            'tipo_organizacao' => (string) $this->input('tipo_organizacao'),
            'organizacao' => (string) $this->input('organizacao'),
            'modalidade' => (string) $this->input('modalidade'),
            'aceite_termos' => true,
            'aceite_termos_em' => now(),
            'ip_address' => $this->ip(),
            'user_agent' => mb_substr((string) $this->userAgent(), 0, 1000),
        ];
    }
}
