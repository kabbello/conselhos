<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Composicao\Filament\Resources\ComposicaoResource;
use Modules\Composicao\Filament\Resources\ConselheiroResource;
use Modules\Composicao\Models\Composicao;
use Modules\Composicao\Models\Conselheiro;
use Modules\Conselhos\Models\Conselho;
use Modules\Documentos\Filament\Resources\DocumentoResource;
use Modules\Documentos\Filament\Resources\LegislacaoResource;
use Modules\Documentos\Models\Documento;
use Modules\Documentos\Models\Legislacao;
use Modules\Municipios\Models\Municipio;
use Modules\Reunioes\Models\Reuniao;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Regra de 15/12/2026: membro comum só vê; quem altera um conselho é o Presidente,
 * o Secretário ou o gestor atribuído, e só no próprio conselho; o administrador
 * municipal altera tudo no município.
 */
class PermissaoPorCargoTest extends TestCase
{
    use RefreshDatabase;

    private Municipio $municipio;
    private Conselho $a;
    private Conselho $b;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);

        $this->municipio = Municipio::factory()->create();
        $this->a = Conselho::factory()->create(['municipio_id' => $this->municipio->id, 'nome' => 'Conselho A']);
        $this->b = Conselho::factory()->create(['municipio_id' => $this->municipio->id, 'nome' => 'Conselho B']);
    }

    private function entrar(User $u): void
    {
        $this->actingAs($u);
        Filament::setCurrentPanel(Filament::getPanel('painel'));
        Filament::setTenant($this->municipio);
        Filament::bootCurrentPanel();
    }

    // ---------- apoio ----------

    private function usuario(string $papel, array $cargos = [], array $gestorDe = []): User
    {
        $user = User::factory()->create(['municipio_id' => $this->municipio->id]);
        $user->assignRole($papel);

        if ($cargos) {
            $c = Conselheiro::create([
                'municipio_id' => $this->municipio->id,
                'user_id'      => $user->id,
                'nome'         => $user->name,
                'email'        => $user->email,
                'ativo'        => true,
            ]);
            foreach ($cargos as $conselhoId => $tipo) {
                DB::table('composicao')->insert([
                    'conselho_id' => $conselhoId, 'conselheiro_id' => $c->id, 'tipo' => $tipo,
                    'ativo' => true, 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        }

        foreach ($gestorDe as $conselhoId) {
            DB::table('user_conselho_gestores')->insert([
                'user_id' => $user->id, 'conselho_id' => $conselhoId, 'atribuido_em' => now(),
            ]);
        }

        return $user->fresh();
    }

    private function documento(Conselho $c): Documento
    {
        return Documento::create(['conselho_id' => $c->id, 'titulo' => 'Ata '.$c->nome, 'publico' => false]);
    }

    private function membroDe(Conselho $c, string $tipo = 'MEMBRO'): Composicao
    {
        $outro = Conselheiro::create(['municipio_id' => $this->municipio->id, 'nome' => 'Fulano '.$tipo, 'ativo' => true]);
        $id = DB::table('composicao')->insertGetId([
            'conselho_id' => $c->id, 'conselheiro_id' => $outro->id, 'tipo' => $tipo,
            'ativo' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return Composicao::find($id);
    }

    private function editavelEm(User $u, Conselho $c): bool
    {
        $doc = $this->documento($c);
        $reuniao = Reuniao::factory()->create(['conselho_id' => $c->id]);
        $membro = $this->membroDe($c);

        return $u->can('update', $doc) && $u->can('delete', $doc) && $u->can('publicar', $doc)
            && $u->can('update', $reuniao) && $u->can('notificar', $reuniao)
            && $u->can('update', $membro) && $u->can('promover', $membro) && $u->can('inativar', $membro);
    }

    private function algumaAlteracaoEm(User $u, Conselho $c): bool
    {
        $doc = $this->documento($c);
        $reuniao = Reuniao::factory()->create(['conselho_id' => $c->id]);
        $membro = $this->membroDe($c);

        return $u->can('update', $doc) || $u->can('delete', $doc) || $u->can('publicar', $doc)
            || $u->can('update', $reuniao) || $u->can('notificar', $reuniao) || $u->can('gerenciarAnexos', $reuniao)
            || $u->can('update', $membro) || $u->can('promover', $membro) || $u->can('inativar', $membro)
            || $u->can('create', [Composicao::class, $c]);
    }

    // ---------- membro comum ----------

    #[Test]
    public function membro_comum_so_ve(): void
    {
        foreach (['MEMBRO', 'SUPLENTE', 'VICE_PRESIDENTE'] as $tipo) {
            $u = $this->usuario('conselheiro', [$this->a->id => $tipo]);
            $this->entrar($u);

            $this->assertTrue($u->can('view', $this->documento($this->a)), $tipo);
            $this->assertFalse($u->can('create', Documento::class), $tipo);
            $this->assertFalse($u->can('create', Legislacao::class), $tipo);
            $this->assertFalse($u->can('create', Reuniao::class), $tipo);
            $this->assertFalse($u->can('create', Composicao::class), $tipo);
            $this->assertFalse($u->can('create', Conselheiro::class), $tipo);
            $this->assertFalse($this->algumaAlteracaoEm($u, $this->a), $tipo);

            $this->assertFalse(DocumentoResource::canCreate(), $tipo);
            $this->assertFalse(LegislacaoResource::canCreate(), $tipo);
            $this->assertFalse(ConselheiroResource::canViewAny(), $tipo);
            $this->assertFalse(ComposicaoResource::canDelete($this->membroDe($this->a)), $tipo);
            $this->assertSame([], Conselho::editaveis()->pluck('id')->all(), $tipo);
        }
    }

    // ---------- presidente, secretário e gestor atribuído ----------

    #[Test]
    public function presidente_secretario_e_gestor_alteram_so_o_proprio_conselho(): void
    {
        $casos = [
            'presidente' => $this->usuario('conselheiro', [$this->a->id => 'PRESIDENTE']),
            'secretario' => $this->usuario('conselheiro', [$this->a->id => 'SECRETARIO']),
            'gestor'     => $this->usuario('gestor_conselho', [], [$this->a->id]),
        ];

        foreach ($casos as $nome => $u) {
            $this->entrar($u);

            $this->assertTrue($u->can('create', Documento::class), $nome);
            $this->assertTrue($u->can('create', Reuniao::class), $nome);
            $this->assertTrue($u->can('create', [Composicao::class, $this->a]), $nome);
            $this->assertTrue($this->editavelEm($u, $this->a), $nome);
            $this->assertFalse($this->algumaAlteracaoEm($u, $this->b), $nome);
            $this->assertSame([$this->a->id], Conselho::editaveis()->pluck('id')->all(), $nome);
            $this->assertTrue(DocumentoResource::canCreate(), $nome);
        }
    }

    #[Test]
    public function editor_nao_apaga_linha_da_composicao_nem_conselheiro(): void
    {
        $u = $this->usuario('conselheiro', [$this->a->id => 'PRESIDENTE']);
        $this->entrar($u);

        $this->assertFalse($u->can('delete', $this->membroDe($this->a)));
        $outro = Conselheiro::create(['municipio_id' => $this->municipio->id, 'nome' => 'Sem conselho', 'ativo' => true]);
        $this->assertTrue($u->can('update', $outro));
        $this->assertFalse($u->can('delete', $outro));
    }

    #[Test]
    public function editor_edita_conselheiro_do_proprio_conselho_e_nao_de_outro(): void
    {
        $u = $this->usuario('conselheiro', [$this->a->id => 'SECRETARIO']);
        $doA = $this->membroDe($this->a)->conselheiro;
        $doB = $this->membroDe($this->b)->conselheiro;

        $this->assertTrue($u->can('update', $doA));
        $this->assertFalse($u->can('update', $doB));
    }

    // ---------- os dois casos encontrados no sistema ----------

    #[Test]
    public function gestor_de_um_conselho_e_suplente_em_outro_so_ve_o_outro(): void
    {
        $u = $this->usuario('gestor_conselho', [$this->a->id => 'SECRETARIO', $this->b->id => 'SUPLENTE'], [$this->a->id]);
        $this->entrar($u);

        $this->assertTrue($this->editavelEm($u, $this->a));
        $this->assertTrue($u->can('view', $this->documento($this->b)));
        $this->assertFalse($this->algumaAlteracaoEm($u, $this->b));
        $this->assertSame([$this->a->id], Conselho::editaveis()->pluck('id')->all());
    }

    #[Test]
    public function papel_de_gestor_sem_vinculo_nao_altera_nada(): void
    {
        $u = $this->usuario('gestor_conselho', [$this->b->id => 'SUPLENTE']);
        $this->entrar($u);

        $this->assertTrue($u->can('view', $this->documento($this->b)));
        $this->assertFalse($u->can('create', Documento::class));
        $this->assertFalse($this->algumaAlteracaoEm($u, $this->b));
        $this->assertFalse(DocumentoResource::canCreate());
    }

    #[Test]
    public function mandato_encerrado_perde_a_edicao(): void
    {
        $u = $this->usuario('conselheiro', [$this->a->id => 'PRESIDENTE']);
        DB::table('composicao')->where('conselheiro_id', $u->conselheiro->id)->update(['ativo' => false]);
        $u = $u->fresh();

        $this->assertFalse($this->algumaAlteracaoEm($u, $this->a));
    }

    // ---------- administração ----------

    #[Test]
    public function administrador_municipal_altera_todos_os_conselhos_do_municipio(): void
    {
        $u = $this->usuario('admin_municipal');
        $this->entrar($u);

        $this->assertTrue($this->editavelEm($u, $this->a));
        $this->assertTrue($this->editavelEm($u, $this->b));
        $this->assertTrue($u->can('delete', $this->membroDe($this->a)));
        $this->assertEqualsCanonicalizing([$this->a->id, $this->b->id], Conselho::editaveis()->pluck('id')->all());

        $outroMunicipio = Conselho::factory()->create(['municipio_id' => Municipio::factory()->create()->id]);
        $this->assertFalse($this->algumaAlteracaoEm($u, $outroMunicipio));
    }
}
