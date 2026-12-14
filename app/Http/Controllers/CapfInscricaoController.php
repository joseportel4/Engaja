<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreCapfInscricaoRequest;
use App\Models\CapfParticipante;
use App\Models\Estado;
use App\Models\Municipio;
use App\Services\CapfInscricaoService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class CapfInscricaoController extends Controller
{
    public function __construct(
        private readonly CapfInscricaoService $service,
    ) {}

    public function create(): View
    {
        $estados = Estado::query()
            ->orderBy('nome')
            ->get(['id', 'nome', 'sigla']);

        $municipiosSelecionados = collect();
        $oldEstadoId = old('estado_id');

        if ($oldEstadoId) {
            $municipiosSelecionados = Municipio::query()
                ->where('estado_id', (int) $oldEstadoId)
                ->orderBy('nome')
                ->get(['id', 'nome']);
        }

        return view('capf.inscricao', [
            'estados' => $estados,
            'municipiosSelecionados' => $municipiosSelecionados,
            'tiposOrganizacao' => config('engaja.organizacoes'),
            'modalidades' => config('capf.modalidades'),
            'termosUrl' => $this->service->resolverUrlExterna(config('capf.termos_url')) ?? '#',
            'recaptchaSiteKey' => $this->service->recaptchaAtivo()
                ? config('capf.recaptcha.site_key')
                : null,
            'formToken' => $this->service->gerarTokenFormulario(),
            'mensagemConfirmacao' => config('capf.mensagem_confirmacao'),
        ]);
    }

    public function municipios(Estado $estado): JsonResponse
    {
        $municipios = Municipio::query()
            ->where('estado_id', $estado->id)
            ->orderBy('nome')
            ->get(['id', 'nome']);

        return response()->json($municipios);
    }

    public function store(StoreCapfInscricaoRequest $request): JsonResponse|RedirectResponse
    {
        $dados = $request->dadosParticipante();

        try {
            $participante = CapfParticipante::create($dados);
        } catch (UniqueConstraintViolationException) {
            $erros = [];

            if (CapfParticipante::query()->where('cpf', $dados['cpf'])->exists()) {
                $erros['cpf'] = ['Este CPF já está inscrito no curso.'];
            }

            if (CapfParticipante::query()->where('email', $dados['email'])->exists()) {
                $erros['email'] = ['Este e-mail já está inscrito no curso.'];
            }

            if (empty($erros)) {
                $erros['cpf'] = ['Já existe uma inscrição cadastrada com estes dados.'];
            }

            if ($request->expectsJson()) {
                $primeiraMensagem = collect($erros)->flatten()->first();

                return response()->json([
                    'message' => $primeiraMensagem,
                    'errors' => $erros,
                ], 422);
            }

            return redirect()
                ->route('capf.inscricao.create')
                ->withErrors($erros)
                ->withInput();
        }

        $redirectUrl = $this->service->resolverUrlExterna(
            config("capf.modalidades.{$participante->modalidade}.redirect_url")
        );

        $confirmacao = [
            'titulo' => config('capf.mensagem_confirmacao.titulo'),
            'descricao' => config('capf.mensagem_confirmacao.descricao'),
            'nome_completo' => $participante->nome_completo,
            'email' => $participante->email,
            'modalidade' => $participante->modalidade,
            'modalidade_label' => $participante->modalidade_label,
            'redirect_url' => $redirectUrl,
        ];

        if ($request->expectsJson()) {
            return response()->json([
                'message' => $confirmacao['titulo'],
                'confirmacao' => $confirmacao,
                'redirect_url' => $redirectUrl,
                'novo_token' => $this->service->gerarTokenFormulario(),
            ], 201);
        }

        return redirect()
            ->route('capf.inscricao.create')
            ->with('capf_sucesso', $confirmacao);
    }
}
