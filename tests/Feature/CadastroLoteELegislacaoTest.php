<?php

namespace Tests\Feature;

use App\Jobs\EnviarConvocacaoJob;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Modules\Conselhos\Models\Conselho;
use Modules\Documentos\Filament\Resources\LegislacaoResource\Pages\CreateLegislacao;
use Modules\Documentos\Models\Legislacao;
use Modules\Municipios\Models\Municipio;
use Modules\Reunioes\Filament\Resources\ReuniaoResource\Pages\ListReunioes;
use Modules\Reunioes\Models\Reuniao;
use Modules\Reunioes\Models\TipoReuniao;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class CadastroLoteELegislacaoTest extends TestCase
{
    use RefreshDatabase;

    private Municipio $municipio;
    private Conselho $conselho;

    protected function setUp(): void
    {
        parent::setUp();

        $this->municipio = Municipio::factory()->create();
        $this->conselho  = Conselho::factory()->create(['municipio_id' => $this->municipio->id]);

        $user = User::factory()->create(['municipio_id' => $this->municipio->id]);
        $user->assignRole(Role::firstOrCreate(['name' => 'super_admin', 'guard_name' => 'web']));
        $this->actingAs($user);

        Filament::setCurrentPanel(Filament::getPanel('painel'));
        Filament::setTenant($this->municipio);
        Filament::bootCurrentPanel();
    }

    #[Test]
    public function cadastro_em_lote_le_arquivo_mostra_conferencia_e_cria_sem_convocar(): void
    {
        Bus::fake();
        $ordinaria = TipoReuniao::create(['municipio_id' => $this->municipio->id, 'nome' => 'Ordinária']);
        $extra     = TipoReuniao::create(['municipio_id' => $this->municipio->id, 'nome' => 'Extraordinária']);
        // Já existe reunião em 01/03: deve ser ignorada
        Reuniao::factory()->create(['conselho_id' => $this->conselho->id, 'data_hora' => '2027-03-01 15:00:00']);
        Bus::fake();

        $arquivo = UploadedFile::fake()->createWithContent('calendario.txt',
            "Calendário 2027\n01/02/2027 às 14h\n01/03/2027\n5 de abril de 2027 - Extraordinária\n");

        $lw = Livewire::test(ListReunioes::class)
            ->mountAction('cadastrar_em_lote')
            ->setActionData([
                'conselho_id'  => $this->conselho->id,
                'ano'          => 2027,
                'hora_padrao'  => '15:00',
                'tipo_id'      => $ordinaria->id,
                'local_padrao' => 'Sala 1',
            ])
            ->set('mountedActionsData.0.arquivo', [$arquivo])
            ->goToNextWizardStep(formName: 'mountedActionForm')
            ->assertHasNoActionErrors();

        $datas = array_values($lw->get('mountedActionsData.0.datas'));
        $this->assertCount(2, $datas, 'deve ignorar 01/03, que já existe');
        $this->assertSame('2027-02-01', $datas[0]['data']);
        $this->assertSame('14:00', $datas[0]['hora']);
        $this->assertSame($ordinaria->id, $datas[0]['tipo_id']);
        $this->assertSame('2027-04-05', $datas[1]['data']);
        $this->assertSame($extra->id, $datas[1]['tipo_id']);

        $lw->callMountedAction()->assertHasNoActionErrors();

        $criadas = Reuniao::where('conselho_id', $this->conselho->id)->where('convocacao_pendente', true)->orderBy('data_hora')->get();
        $this->assertCount(2, $criadas);
        $this->assertSame('2027-02-01 14:00', $criadas[0]->data_hora->format('Y-m-d H:i'));
        $this->assertSame('Sala 1', $criadas[0]->local);
        $this->assertSame('agendada', $criadas[0]->status);
        Bus::assertNotDispatched(EnviarConvocacaoJob::class);

        // Preencher a pauta não dispara aviso de alteração
        $lw = Livewire::test(ListReunioes::class)
            ->callTableAction('pauta', $criadas[0], data: ['pauta' => '<p>1. Abertura</p>'])
            ->assertHasNoTableActionErrors();
        $this->assertSame('<p>1. Abertura</p>', $criadas[0]->fresh()->pauta);
        Bus::assertNotDispatched(EnviarConvocacaoJob::class);

        // "Enviar convocação" dispara e libera os avisos futuros
        Livewire::test(ListReunioes::class)
            ->callTableAction('enviar_convocacao', $criadas[0])
            ->assertHasNoTableActionErrors();
        Bus::assertDispatched(EnviarConvocacaoJob::class, fn ($job) => $job->reuniaoId === $criadas[0]->id && $job->tipoNotif === 'convocacao_criada');
        $this->assertFalse($criadas[0]->fresh()->convocacao_pendente);
    }

    #[Test]
    public function reuniao_criada_manualmente_continua_convocando(): void
    {
        Bus::fake();
        Reuniao::factory()->create(['conselho_id' => $this->conselho->id]);
        Bus::assertDispatched(EnviarConvocacaoJob::class);
    }

    #[Test]
    public function base_legal_aceita_envio_de_arquivo(): void
    {
        Storage::fake('r2');

        Livewire::test(CreateLegislacao::class)
            ->fillForm([
                'conselho_id' => $this->conselho->id,
                'titulo'      => 'Lei de criação do conselho',
                'numero'      => '1.234/2001',
                'publico'     => true,
                'arquivo_path' => UploadedFile::fake()->createWithContent('lei.pdf', '%PDF-1.4 conteudo'),
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $lei = Legislacao::firstOrFail();
        $this->assertStringStartsWith('legislacao/', $lei->arquivo_path);
        Storage::disk('r2')->assertExists($lei->arquivo_path);
        $this->assertSame(hash('sha256', '%PDF-1.4 conteudo'), $lei->fresh()->hash_integridade);
        $this->assertStringContainsString($lei->arquivo_path, $lei->url_publica);
    }

    #[Test]
    public function comando_copia_para_o_r2_arquivos_que_estao_no_sistema_antigo(): void
    {
        Storage::fake('r2');
        \Illuminate\Support\Facades\Http::fake([
            'conselhos.perui.be/*' => \Illuminate\Support\Facades\Http::response('%PDF-1.4 lei', 200, ['Content-Type' => 'application/pdf']),
        ]);

        $antiga = Legislacao::create([
            'conselho_id' => $this->conselho->id,
            'titulo'      => 'Lei 4637',
            'link'        => 'http://leismunicipa.is/23j2v',
            'arquivo_url' => 'https://conselhos.perui.be/leis_conselhos/Lei%20Ordina%CC%81ria%204637%202025.pdf',
        ]);
        $jaMigrada = Legislacao::create([
            'conselho_id' => $this->conselho->id,
            'titulo'      => 'Outra',
            'arquivo_url' => 'https://r2.exemplo/outra.pdf',
        ]);

        $this->artisan('legislacao:migrar-legado', ['--dry-run' => true])->assertSuccessful();
        $this->assertStringContainsString('conselhos.perui.be', $antiga->fresh()->arquivo_url, 'dry-run não altera nada');

        $this->artisan('legislacao:migrar-legado')->assertSuccessful();

        $chave = "{$this->municipio->slug}/{$this->conselho->slug}/legislacao/lei-ordinaria-4637-2025.pdf";
        Storage::disk('r2')->assertExists($chave);
        $antiga->refresh();
        $this->assertStringNotContainsString('conselhos.perui.be', $antiga->arquivo_url);
        $this->assertSame(hash('sha256', '%PDF-1.4 lei'), $antiga->hash_integridade);
        $this->assertSame('https://r2.exemplo/outra.pdf', $jaMigrada->fresh()->arquivo_url);
        \Illuminate\Support\Facades\Http::assertSentCount(1);
    }

    #[Test]
    public function link_do_sistema_antigo_da_lugar_a_copia_migrada(): void
    {
        $base = ['conselho_id' => $this->conselho->id, 'titulo' => 'x'];

        $migrada = Legislacao::create($base + ['link' => 'https://conselhos.perui.be/leis_conselhos/a.pdf', 'arquivo_url' => 'https://r2.exemplo/a.pdf']);
        $this->assertSame('https://r2.exemplo/a.pdf', $migrada->url_publica);

        $externa = Legislacao::create($base + ['link' => 'http://leismunicipa.is/abc', 'arquivo_url' => 'https://r2.exemplo/b.pdf']);
        $this->assertSame('http://leismunicipa.is/abc', $externa->url_publica);

        $semCopia = Legislacao::create($base + ['link' => 'https://conselhos.perui.be/leis_conselhos/c.pdf', 'arquivo_url' => null]);
        $this->assertSame('https://conselhos.perui.be/leis_conselhos/c.pdf', $semCopia->url_publica);
    }
}
