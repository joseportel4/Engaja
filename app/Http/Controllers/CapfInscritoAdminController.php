<?php

namespace App\Http\Controllers;

use App\Exports\CapfParticipantesExport;
use App\Models\CapfParticipante;
use App\Models\Estado;
use App\Models\Evento;
use App\Services\CapfImportacaoService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Maatwebsite\Excel\Excel as ExcelWriter;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class CapfInscritoAdminController extends Controller
{
    public function index(Request $request): View
    {
        $filtros = $this->extrairFiltros($request);
        $baseQuery = $this->buildFilteredQuery($filtros);

        $totalFiltrado = (clone $baseQuery)->count();
        $totalImportados = (clone $baseQuery)->where('importado', true)->count();
        $totalRejeitados = (clone $baseQuery)->where('rejeitado', true)->count();
        $totalNaoImportados = (clone $baseQuery)
            ->where('importado', false)
            ->where('rejeitado', false)
            ->count();
        $totalInterativa = (clone $baseQuery)
            ->where('modalidade', CapfParticipante::MODALIDADE_INTERATIVA)
            ->count();
        $totalAutoformacao = (clone $baseQuery)
            ->where('modalidade', CapfParticipante::MODALIDADE_AUTOFORMACAO)
            ->count();

        $perPage = (int) $request->query('per_page', 15);
        if (! in_array($perPage, [10, 15, 25, 50, 100], true)) {
            $perPage = 15;
        }

        $inscritos = $baseQuery
            ->with(['estado:id,nome,sigla', 'municipio:id,nome', 'importadoEvento:id,nome', 'rejeitadoPor:id,name'])
            ->latest('created_at')
            ->paginate($perPage)
            ->appends($request->query());

        $estados = Estado::query()
            ->orderBy('nome')
            ->get(['id', 'nome', 'sigla']);

        $eventos = Evento::query()
            ->withCount('atividades')
            ->orderByDesc('data_inicio')
            ->orderBy('nome')
            ->get(['id', 'nome', 'data_inicio']);

        return view('capf.inscritos.index', [
            'inscritos' => $inscritos,
            'perPage' => $perPage,
            'filtros' => $filtros,
            'estados' => $estados,
            'eventos' => $eventos,
            'tiposOrganizacao' => config('engaja.organizacoes'),
            'modalidades' => config('capf.modalidades'),
            'tagCapf' => config('capf.participante_tag'),
            'totalFiltrado' => $totalFiltrado,
            'totalImportados' => $totalImportados,
            'totalRejeitados' => $totalRejeitados,
            'totalNaoImportados' => $totalNaoImportados,
            'totalInterativa' => $totalInterativa,
            'totalAutoformacao' => $totalAutoformacao,
            'iframeUrl' => route('capf.inscricao.create'),
        ]);
    }

    public function export(Request $request): BinaryFileResponse
    {
        $filtros = $this->extrairFiltros($request);
        $formato = strtolower((string) $request->query('formato', 'xlsx'));
        $isCsv = $formato === 'csv';

        $extensao = $isCsv ? 'csv' : 'xlsx';
        $writerType = $isCsv ? ExcelWriter::CSV : ExcelWriter::XLSX;
        $arquivo = 'capf_inscritos_'.now()->format('Ymd_His').'.'.$extensao;

        return Excel::download(
            new CapfParticipantesExport($this->buildFilteredQuery($filtros)),
            $arquivo,
            $writerType
        );
    }

    public function importar(Request $request, CapfImportacaoService $importacaoService): RedirectResponse
    {
        $validated = $request->validate([
            'evento_id' => [
                'required',
                'integer',
                Rule::exists('eventos', 'id')->whereNull('deleted_at'),
            ],
            'escopo' => ['required', 'string', Rule::in(['selecionados', 'todos'])],
            'ids' => ['required_if:escopo,selecionados', 'array'],
            'ids.*' => ['integer', 'exists:capf_participantes,id'],
        ], [
            'evento_id.required' => 'Selecione a ação pedagógica de destino.',
            'evento_id.exists' => 'A ação pedagógica selecionada não foi encontrada.',
            'escopo.required' => 'Escolha se deseja importar os selecionados ou todos os pendentes.',
            'escopo.in' => 'Escopo de importação inválido.',
            'ids.required_if' => 'Selecione ao menos um inscrito não importado na tabela.',
        ]);

        $evento = Evento::query()->findOrFail((int) $validated['evento_id']);
        $filtros = $this->extrairFiltros($request);

        if ($validated['escopo'] === 'selecionados') {
            $ids = array_values(array_unique(array_map('intval', $validated['ids'] ?? [])));

            $registros = CapfParticipante::query()
                ->whereIn('id', $ids)
                ->where('importado', false)
                ->where('rejeitado', false)
                ->orderBy('id')
                ->get();
        } else {
            $registros = $this->buildFilteredQuery($filtros)
                ->where('importado', false)
                ->where('rejeitado', false)
                ->orderBy('id')
                ->get();
        }

        $stats = $importacaoService->importarParaEvento($registros, $evento, $request->user());

        $mensagem = sprintf(
            'Importação concluída para "%s": %d inscrito(s) importado(s) (%d usuário(s) novo(s), %d existente(s)), %d inscrição(ões) adicionada(s) em %d momento(s).',
            $evento->nome,
            $stats['participantes_importados'],
            $stats['usuarios_criados'],
            $stats['usuarios_existentes'],
            $stats['inscricoes_criadas'],
            $stats['momentos_total'],
        );

        if ($stats['inscricoes_ignoradas'] > 0) {
            $mensagem .= sprintf(' %d inscrição(ões) já existente(s) foram mantidas.', $stats['inscricoes_ignoradas']);
        }

        return redirect()
            ->route('capf.inscritos.index', $this->buildRedirectQuery($request, $filtros))
            ->with('success', $mensagem);
    }

    public function rejeitar(Request $request, CapfParticipante $capfParticipante): RedirectResponse
    {
        $filtros = $this->extrairFiltros($request);
        $redirectQuery = $this->buildRedirectQuery($request, $filtros);

        $resultado = DB::transaction(function () use ($capfParticipante, $request): string {
            $registro = CapfParticipante::query()
                ->whereKey($capfParticipante->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($registro->importado) {
                return 'ja_importado';
            }

            if ($registro->rejeitado) {
                return 'ja_rejeitado';
            }

            $registro->update([
                'rejeitado' => true,
                'rejeitado_em' => now(),
                'rejeitado_por_user_id' => $request->user()?->id,
            ]);

            return 'rejeitado';
        });

        if ($resultado === 'ja_importado') {
            return redirect()
                ->route('capf.inscritos.index', $redirectQuery)
                ->withErrors(['rejeitar' => 'Este inscrito já foi importado e não pode ser rejeitado.']);
        }

        if ($resultado === 'ja_rejeitado') {
            return redirect()
                ->route('capf.inscritos.index', $redirectQuery)
                ->withErrors(['rejeitar' => 'Este inscrito já está marcado como rejeitado.']);
        }

        return redirect()
            ->route('capf.inscritos.index', $redirectQuery)
            ->with('success', sprintf('Inscrito "%s" marcado como rejeitado.', $capfParticipante->nome_completo));
    }

    public function rejeitarLote(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'escopo' => ['required', 'string', Rule::in(['selecionados', 'todos'])],
            'ids' => ['required_if:escopo,selecionados', 'array'],
            'ids.*' => ['integer', 'exists:capf_participantes,id'],
        ], [
            'escopo.required' => 'Escolha quais inscritos deseja rejeitar.',
            'escopo.in' => 'Escopo de rejeição inválido.',
            'ids.required_if' => 'Selecione ao menos um inscrito não importado na tabela.',
        ]);

        $filtros = $this->extrairFiltros($request);
        $redirectQuery = $this->buildRedirectQuery($request, $filtros);

        $quantidadeRejeitada = DB::transaction(function () use ($validated, $filtros, $request): int {
            if ($validated['escopo'] === 'selecionados') {
                $ids = array_values(array_unique(array_map('intval', $validated['ids'] ?? [])));

                $idsElegiveis = CapfParticipante::query()
                    ->whereIn('id', $ids)
                    ->where('importado', false)
                    ->where('rejeitado', false)
                    ->lockForUpdate()
                    ->pluck('id')
                    ->all();
            } else {
                $idsElegiveis = $this->buildFilteredQuery($filtros)
                    ->where('importado', false)
                    ->where('rejeitado', false)
                    ->lockForUpdate()
                    ->pluck('id')
                    ->all();
            }

            if ($idsElegiveis === []) {
                return 0;
            }

            CapfParticipante::query()
                ->whereIn('id', $idsElegiveis)
                ->update([
                    'rejeitado' => true,
                    'rejeitado_em' => now(),
                    'rejeitado_por_user_id' => $request->user()?->id,
                ]);

            return count($idsElegiveis);
        });

        if ($quantidadeRejeitada === 0) {
            return redirect()
                ->route('capf.inscritos.index', $redirectQuery)
                ->withErrors(['rejeitar' => 'Nenhum inscrito pendente elegível para rejeição foi encontrado para a seleção informada.']);
        }

        return redirect()
            ->route('capf.inscritos.index', $redirectQuery)
            ->with('success', sprintf('%d inscrito(s) marcado(s) como rejeitado(s).', $quantidadeRejeitada));
    }

    public function restaurar(Request $request, CapfParticipante $capfParticipante): RedirectResponse
    {
        $filtros = $this->extrairFiltros($request);
        $redirectQuery = $this->buildRedirectQuery($request, $filtros);

        $resultado = DB::transaction(function () use ($capfParticipante): string {
            $registro = CapfParticipante::query()
                ->whereKey($capfParticipante->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($registro->importado) {
                return 'ja_importado';
            }

            if (! $registro->rejeitado) {
                return 'nao_rejeitado';
            }

            $registro->update([
                'rejeitado' => false,
                'rejeitado_em' => null,
                'rejeitado_por_user_id' => null,
            ]);

            return 'restaurado';
        });

        if ($resultado === 'ja_importado') {
            return redirect()
                ->route('capf.inscritos.index', $redirectQuery)
                ->withErrors(['rejeitar' => 'Este inscrito já foi importado.']);
        }

        if ($resultado === 'nao_rejeitado') {
            return redirect()
                ->route('capf.inscritos.index', $redirectQuery)
                ->withErrors(['rejeitar' => 'Este inscrito não está marcado como rejeitado.']);
        }

        return redirect()
            ->route('capf.inscritos.index', $redirectQuery)
            ->with('success', sprintf('Rejeição desfeita para "%s".', $capfParticipante->nome_completo));
    }

    /**
     * @param  array{
     *     search: string,
     *     modalidade: string,
     *     estado_id: string,
     *     tipo_organizacao: string,
     *     importado: string,
     *     de: string,
     *     ate: string
     * }  $filtros
     * @return array<string, int|string>
     */
    private function buildRedirectQuery(Request $request, array $filtros): array
    {
        $queryFiltros = array_filter($filtros, fn (string $valor): bool => $valor !== '');

        $perPage = (int) $request->input('per_page', 0);
        if (in_array($perPage, [10, 15, 25, 50, 100], true)) {
            $queryFiltros['per_page'] = $perPage;
        }

        $page = (int) $request->input('page', 0);
        if ($page > 1) {
            $queryFiltros['page'] = $page;
        }

        return $queryFiltros;
    }

    /**
     * @return array{
     *     search: string,
     *     modalidade: string,
     *     estado_id: string,
     *     tipo_organizacao: string,
     *     importado: string,
     *     de: string,
     *     ate: string
     * }
     */
    private function extrairFiltros(Request $request): array
    {
        $importado = trim((string) $request->input('importado', ''));
        if (! in_array($importado, ['', '0', '1', 'rejeitado'], true)) {
            $importado = '';
        }

        return [
            'search' => trim((string) $request->input('search', '')),
            'modalidade' => trim((string) $request->input('modalidade', '')),
            'estado_id' => trim((string) $request->input('estado_id', '')),
            'tipo_organizacao' => trim((string) $request->input('tipo_organizacao', '')),
            'importado' => $importado,
            'de' => trim((string) $request->input('de', '')),
            'ate' => trim((string) $request->input('ate', '')),
        ];
    }

    /**
     * @param  array{
     *     search: string,
     *     modalidade: string,
     *     estado_id: string,
     *     tipo_organizacao: string,
     *     importado: string,
     *     de: string,
     *     ate: string
     * }  $filtros
     * @return Builder<CapfParticipante>
     */
    private function buildFilteredQuery(array $filtros): Builder
    {
        return CapfParticipante::query()
            ->when($filtros['search'] !== '', function (Builder $query) use ($filtros): void {
                $termo = mb_strtolower($filtros['search'], 'UTF-8');
                $digitos = preg_replace('/\D+/', '', $filtros['search']) ?? '';

                $query->where(function (Builder $sub) use ($termo, $digitos): void {
                    $sub->whereRaw('LOWER(nome_completo) LIKE ?', ["%{$termo}%"])
                        ->orWhereRaw('LOWER(email) LIKE ?', ["%{$termo}%"])
                        ->orWhereRaw('LOWER(organizacao) LIKE ?', ["%{$termo}%"]);

                    if ($digitos !== '') {
                        $sub->orWhere('cpf', 'like', "%{$digitos}%")
                            ->orWhere('whatsapp', 'like', "%{$digitos}%");
                    }
                });
            })
            ->when(
                $filtros['modalidade'] !== '',
                fn (Builder $query) => $query->where('modalidade', $filtros['modalidade'])
            )
            ->when(
                $filtros['estado_id'] !== '' && ctype_digit($filtros['estado_id']),
                fn (Builder $query) => $query->where('estado_id', (int) $filtros['estado_id'])
            )
            ->when(
                $filtros['tipo_organizacao'] !== '',
                fn (Builder $query) => $query->where('tipo_organizacao', $filtros['tipo_organizacao'])
            )
            ->when(
                $filtros['importado'] !== '',
                function (Builder $query) use ($filtros): void {
                    if ($filtros['importado'] === '1') {
                        $query->where('importado', true);
                    } elseif ($filtros['importado'] === 'rejeitado') {
                        $query->where('rejeitado', true);
                    } else {
                        $query->where('importado', false)->where('rejeitado', false);
                    }
                }
            )
            ->when(
                $filtros['de'] !== '',
                fn (Builder $query) => $query->whereDate('created_at', '>=', $filtros['de'])
            )
            ->when(
                $filtros['ate'] !== '',
                fn (Builder $query) => $query->whereDate('created_at', '<=', $filtros['ate'])
            );
    }
}
