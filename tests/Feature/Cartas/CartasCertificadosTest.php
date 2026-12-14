<?php

namespace Tests\Feature\Cartas;

use App\Mail\CartasCertificadoEmitidoMail;
use App\Mail\CertificadoEmitidoMail;
use App\Models\Atividade;
use App\Models\Certificado;
use App\Models\Evento;
use App\Models\Inscricao;
use App\Models\ModeloCertificado;
use App\Models\Presenca;
use App\Models\User;
use Database\Seeders\RolesPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Mockery;
use Spatie\LaravelPdf\Facades\Pdf;
use Spatie\LaravelPdf\PdfBuilder;
use Tests\TestCase;

class CartasCertificadosTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesPermissionsSeeder::class);
        config(['cartas.url' => 'https://cartas.example.test']);
    }

    private function voluntario(array $attributes = []): User
    {
        $user = User::factory()->create(array_merge([
            'sistema_origem' => User::SISTEMA_CARTAS,
            'email_verified_at' => now(),
            'cartas_terms_accepted_at' => now(),
        ], $attributes));

        $user->assignRole('cartas_voluntario');

        return $user;
    }

    private function adminEngaja(): User
    {
        $admin = User::factory()->create([
            'sistema_origem' => User::SISTEMA_ENGAJA,
            'email_verified_at' => now(),
        ]);

        $admin->assignRole('administrador');

        return $admin;
    }

    public function test_voluntario_cartas_verificado_ve_apenas_seus_proprios_certificados(): void
    {
        $voluntario = $this->voluntario(['name' => 'Maria Voluntária']);
        $outroVoluntario = $this->voluntario(['name' => 'João Outro']);

        $meuCertificado = Certificado::factory()->create([
            'participante_id' => $voluntario->participante->id,
            'evento_nome' => 'Cartas para Esperançar 2026',
            'carga_horaria' => 120,
        ]);

        Certificado::factory()->create([
            'participante_id' => $outroVoluntario->participante->id,
            'evento_nome' => 'Certificado de Outro Voluntário',
            'carga_horaria' => 60,
        ]);

        $response = $this->actingAs($voluntario)
            ->get(route('cartas.certificados.index'));

        $response->assertOk()
            ->assertSee('Meus certificados')
            ->assertSee('Cartas para Esperançar 2026')
            ->assertSee('2h')
            ->assertSee(route('cartas.certificados.download', $meuCertificado), false)
            ->assertDontSee('Certificado de Outro Voluntário');
    }

    public function test_voluntario_sem_certificados_ve_estado_vazio(): void
    {
        $voluntario = $this->voluntario();

        $this->actingAs($voluntario)
            ->get(route('cartas.certificados.index'))
            ->assertOk()
            ->assertSee('Você ainda não possui certificados emitidos.');
    }

    public function test_visitante_e_voluntario_nao_verificado_sao_redirecionados_no_dominio_cartas(): void
    {
        $this->get(route('cartas.certificados.index'))
            ->assertRedirect(route('cartas.login'));

        $naoVerificado = $this->voluntario(['email_verified_at' => null]);

        $this->actingAs($naoVerificado)
            ->get(route('cartas.certificados.index'))
            ->assertRedirect(route('cartas.verification.notice'));
    }

    public function test_voluntario_baixa_proprio_certificado_e_recebe_403_para_certificado_de_terceiro(): void
    {
        $voluntario = $this->voluntario();
        $outroVoluntario = $this->voluntario();

        $meuCertificado = Certificado::factory()->create([
            'participante_id' => $voluntario->participante->id,
            'evento_nome' => 'Cartas para Esperançar 2026',
            'carga_horaria' => 180,
        ]);

        $certificadoAlheio = Certificado::factory()->create([
            'participante_id' => $outroVoluntario->participante->id,
            'evento_nome' => 'Certificado Alheio',
            'carga_horaria' => 60,
        ]);

        $this->actingAs($voluntario)
            ->get(route('cartas.certificados.download', $certificadoAlheio))
            ->assertForbidden();

        $capturedFilename = null;
        $capturedCertificadoId = null;

        $builder = Mockery::mock(PdfBuilder::class);
        $builder->shouldReceive('format')->with('a4')->once()->andReturnSelf();
        $builder->shouldReceive('landscape')->once()->andReturnSelf();
        $builder->shouldReceive('margins')->with(0, 0, 0, 0)->once()->andReturnSelf();
        $builder->shouldReceive('withBrowsershot')->once()->andReturnSelf();
        $builder->shouldReceive('download')
            ->once()
            ->andReturnUsing(function (string $filename) use (&$capturedFilename, $builder) {
                $capturedFilename = $filename;

                return $builder;
            });
        $builder->shouldReceive('toResponse')->once()->andReturn(response('pdf-bytes', 200));

        Pdf::shouldReceive('view')
            ->once()
            ->with('certificados.pdf', Mockery::on(function (array $data) use (&$capturedCertificadoId) {
                $capturedCertificadoId = $data['certificado']->id ?? null;

                return isset($data['certificado']);
            }))
            ->andReturn($builder);

        $this->actingAs($voluntario)
            ->get(route('cartas.certificados.download', $meuCertificado))
            ->assertOk();

        $this->assertSame($meuCertificado->id, $capturedCertificadoId);
        $this->assertSame('certificado-'.$meuCertificado->id.'.pdf', $capturedFilename);
    }

    public function test_isolamento_entre_sistemas_e_validacao_publica_de_qrcode_para_usuario_cartas(): void
    {
        $voluntario = $this->voluntario();
        $usuarioEngaja = User::factory()->create([
            'sistema_origem' => User::SISTEMA_ENGAJA,
            'email_verified_at' => now(),
        ]);

        $certificado = Certificado::factory()->create([
            'participante_id' => $voluntario->participante->id,
            'evento_nome' => 'Cartas para Esperançar 2026',
            'carga_horaria' => 60,
        ]);

        // Usuário Engaja não acessa o espaço /cartas
        $this->actingAs($usuarioEngaja)
            ->get(route('cartas.certificados.index'))
            ->assertForbidden();

        // Usuário Cartas continua bloqueado nas rotas do Engaja
        $this->actingAs($voluntario)
            ->get(route('profile.certificados'))
            ->assertForbidden();

        $this->actingAs($voluntario)
            ->get(route('certificados.download', $certificado))
            ->assertForbidden();

        // Mas consegue abrir a validação pública do QR Code mesmo autenticado no Cartas
        $this->actingAs($voluntario)
            ->get(route('certificados.validacao', $certificado->codigo_validacao))
            ->assertOk()
            ->assertSee('Certificado válido');
    }

    public function test_emissao_mista_na_mesma_acao_envia_email_individualizado_por_sistema_origem(): void
    {
        Mail::fake();

        $admin = $this->adminEngaja();
        $modelo = ModeloCertificado::factory()->create();
        $evento = Evento::factory()->create([
            'nome' => 'Cartas para Esperançar 2026',
            'is_cartas' => true,
        ]);
        $atividade = Atividade::factory()->create([
            'evento_id' => $evento->id,
            'carga_horaria' => 120,
        ]);

        $usuarioEngaja = User::factory()->create([
            'name' => 'Educando Engaja',
            'email' => 'educando@engaja.test',
            'sistema_origem' => User::SISTEMA_ENGAJA,
        ]);
        $voluntarioCartas = $this->voluntario([
            'name' => 'Voluntária Cartas',
            'email' => 'voluntaria@cartas.test',
        ]);

        foreach ([$usuarioEngaja, $voluntarioCartas] as $user) {
            $inscricao = Inscricao::create([
                'evento_id' => $evento->id,
                'atividade_id' => $atividade->id,
                'participante_id' => $user->participante->id,
                'ouvinte' => false,
            ]);

            Presenca::create([
                'inscricao_id' => $inscricao->id,
                'atividade_id' => $atividade->id,
                'status' => 'presente',
                'certificado_emitido' => false,
            ]);
        }

        $this->actingAs($admin)
            ->post(route('certificados.emitir'), [
                'modelo_id' => $modelo->id,
                'eventos' => (string) $evento->id,
            ])
            ->assertRedirect(route('eventos.index'));

        Mail::assertQueued(CertificadoEmitidoMail::class, function (CertificadoEmitidoMail $mail) use ($usuarioEngaja) {
            if (! $mail->hasTo($usuarioEngaja->email)) {
                return false;
            }

            $html = $mail->render();

            return str_contains($html, route('profile.certificados'))
                && ! str_contains($html, '/cartas/meus-certificados');
        });

        Mail::assertQueued(CartasCertificadoEmitidoMail::class, function (CartasCertificadoEmitidoMail $mail) use ($voluntarioCartas) {
            if (! $mail->hasTo($voluntarioCartas->email)) {
                return false;
            }

            $html = $mail->render();

            return str_contains($html, 'https://cartas.example.test/cartas/meus-certificados')
                && str_contains($html, 'Voluntária Cartas')
                && str_contains($html, 'Cartas para Esperançar 2026')
                && ! str_contains($html, 'chat.whatsapp.com');
        });

        Mail::assertNotQueued(CartasCertificadoEmitidoMail::class, fn ($mail) => $mail->hasTo($usuarioEngaja->email));
        Mail::assertNotQueued(CertificadoEmitidoMail::class, fn ($mail) => $mail->hasTo($voluntarioCartas->email));
    }

    public function test_emissao_unificada_e_por_participantes_respeitam_sistema_origem_no_disparo(): void
    {
        Mail::fake();

        $admin = $this->adminEngaja();
        $modelo = ModeloCertificado::factory()->create();
        $evento = Evento::factory()->create(['nome' => 'Ação Unificada Cartas']);
        $atividade = Atividade::factory()->create([
            'evento_id' => $evento->id,
            'carga_horaria' => 60,
        ]);

        $voluntarioUnificado = $this->voluntario(['email' => 'unificado@cartas.test']);
        $inscricao1 = Inscricao::create([
            'evento_id' => $evento->id,
            'atividade_id' => $atividade->id,
            'participante_id' => $voluntarioUnificado->participante->id,
            'ouvinte' => false,
        ]);
        Presenca::create([
            'inscricao_id' => $inscricao1->id,
            'atividade_id' => $atividade->id,
            'status' => 'presente',
            'certificado_emitido' => false,
        ]);

        $this->actingAs($admin)
            ->post(route('certificados.emitir'), [
                'modelo_id' => $modelo->id,
                'eventos' => (string) $evento->id,
                'unificar' => true,
            ])
            ->assertRedirect(route('eventos.index'));

        Mail::assertQueued(CartasCertificadoEmitidoMail::class, fn ($mail) => $mail->hasTo('unificado@cartas.test'));

        $voluntarioPorParticipante = $this->voluntario(['email' => 'por-participante@cartas.test']);
        $inscricao2 = Inscricao::create([
            'evento_id' => $evento->id,
            'atividade_id' => $atividade->id,
            'participante_id' => $voluntarioPorParticipante->participante->id,
            'ouvinte' => false,
        ]);
        Presenca::create([
            'inscricao_id' => $inscricao2->id,
            'atividade_id' => $atividade->id,
            'status' => 'presente',
            'certificado_emitido' => false,
        ]);

        $this->actingAs($admin)
            ->post(route('usuarios.certificados.emitir'), [
                'modelo_id' => $modelo->id,
                'participantes' => [$voluntarioPorParticipante->participante->id],
            ])
            ->assertRedirect();

        Mail::assertQueued(CartasCertificadoEmitidoMail::class, fn ($mail) => $mail->hasTo('por-participante@cartas.test'));
    }
}
