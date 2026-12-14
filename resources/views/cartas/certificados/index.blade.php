@extends('cartas.layouts.app')

@section('title', 'Meus certificados - Cartas para Esperançar')

@section('body')
    @include('cartas.shared._styles')

    <main class="cpe-page cpe-certificados-page">
        @include('cartas.shared._logo')

        <section class="cpe-certificados-shell">
            <header class="cpe-certificados-header">
                <div>
                    <h1 class="cpe-title">Meus certificados</h1>
                    <p>Consulte e baixe em PDF os certificados emitidos pela sua participação no Cartas para Esperançar.</p>
                </div>

                <a href="{{ route('cartas.dashboard') }}" class="cpe-button cpe-button--ghost">Voltar para cartas</a>
            </header>

            @if ($certificados->isEmpty())
                <div class="cpe-table-card cpe-certificados-empty">
                    <strong>Você ainda não possui certificados emitidos.</strong>
                    <p>Assim que um certificado estiver disponível para você, ele aparecerá aqui para download em PDF.</p>
                </div>
            @else
                <div class="cpe-table-card">
                    <table class="cpe-table">
                        <thead>
                            <tr>
                                <th>Ação pedagógica</th>
                                <th>Emitido em</th>
                                <th>Carga horária</th>
                                <th class="cpe-certificados-actions-col">Ações</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($certificados as $certificado)
                                @php($acaoNome = $certificado->evento_nome ?? $certificado->modelo?->nome ?? 'Evento')
                                <tr>
                                    <td>
                                        <span class="cpe-truncate cpe-certificados-acao" title="{{ $acaoNome }}">
                                            {{ $acaoNome }}
                                        </span>
                                    </td>
                                    <td>{{ $certificado->created_at?->format('d/m/Y H:i') }}</td>
                                    <td>{{ \App\Support\CargaHoraria::formatMinutos(isset($certificado->carga_horaria) ? (int) $certificado->carga_horaria : null) }}</td>
                                    <td class="cpe-certificados-actions-col">
                                        <a href="{{ route('cartas.certificados.download', $certificado) }}" class="cpe-button cpe-certificados-download">
                                            Baixar PDF
                                        </a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>

        @include('cartas.shared._user-menu')
    </main>

    @include('cartas.shared._scripts')

    <style>
        .cpe-certificados-page {
            padding: 0 24px 56px;
        }

        .cpe-certificados-shell {
            max-width: 980px;
            margin: 42px auto 0;
            display: flex;
            flex-direction: column;
            gap: 24px;
        }

        .cpe-certificados-header {
            display: flex;
            align-items: flex-end;
            justify-content: space-between;
            gap: 20px;
            flex-wrap: wrap;
        }

        .cpe-certificados-header p {
            margin: 8px 0 0;
            color: var(--cpe-muted);
            font-size: 14px;
            font-weight: 500;
        }

        .cpe-certificados-empty {
            padding: 40px 24px;
            text-align: center;
        }

        .cpe-certificados-empty strong {
            display: block;
            font-size: 16px;
            color: var(--cpe-ink);
            margin-bottom: 8px;
        }

        .cpe-certificados-empty p {
            margin: 0;
            color: var(--cpe-muted);
            font-size: 14px;
        }

        .cpe-certificados-acao {
            max-width: 360px;
            font-weight: 600;
        }

        .cpe-certificados-actions-col {
            text-align: right !important;
            white-space: nowrap;
        }

        .cpe-certificados-download {
            height: 34px;
            padding: 0 16px;
            font-size: 13px;
        }

        @media (max-width: 760px) {
            .cpe-certificados-shell {
                margin-top: 64px;
            }

            .cpe-certificados-header {
                align-items: stretch;
                flex-direction: column;
            }

            .cpe-certificados-acao {
                max-width: 220px;
            }
        }
    </style>
@endsection
