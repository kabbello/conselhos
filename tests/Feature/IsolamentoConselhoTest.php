<?php

namespace Tests\Feature;

use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Modules\Conselhos\Models\Conselho;
use Modules\Municipios\Models\Municipio;
use Modules\Reunioes\Filament\Resources\ReuniaoResource;
use Modules\Reunioes\Filament\Resources\ReuniaoResource\Pages\CreateReuniao;
use Modules\Reunioes\Models\Reuniao;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Usuários vinculados a um conselho (gestor_conselho / conselheiro) só podem
 * ver e usar dados do próprio conselho — listagens, selects e acesso direto.
 */
class IsolamentoConselhoTest extends TestCase
{
    use RefreshDatabase;

    private Municipio $municipio;
    private Conselho $meuConselho;
    private Conselho $outroConselho;
    private User $gestor;

    protected function setUp(): void
    {
        parent::setUp();

        $this->municipio     = Municipio::factory()->create();
        $this->meuConselho   = Conselho::factory()->create(['municipio_id' => $this->municipio->id, 'nome' => 'Conselho A']);
        $this->outroConselho = Conselho::factory()->create(['municipio_id' => $this->municipio->id, 'nome' => 'Conselho B']);

        $role = Role::firstOrCreate(['name' => 'gestor_conselho', 'guard_name' => 'web']);
        foreach (['view.reunioes', 'create.reunioes', 'update.reunioes'] as $p) {
            $role->givePermissionTo(Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']));
        }

        $this->gestor = User::factory()->create(['municipio_id' => $this->municipio->id]);
        $this->gestor->assignRole($role);

        DB::table('user_conselho_gestores')->insert([
            'user_id'      => $this->gestor->id,
            'conselho_id'  => $this->meuConselho->id,
            'atribuido_em' => now(),
        ]);

        $this->actingAs($this->gestor);

        Filament::setCurrentPanel(Filament::getPanel('painel'));
        Filament::setTenant($this->municipio);
        Filament::bootCurrentPanel();
    }

    #[Test]
    public function gestor_so_enxerga_o_proprio_conselho(): void
    {
        $ids = Conselho::acessiveis()->pluck('id')->all();

        $this->assertSame([$this->meuConselho->id], $ids);
    }

    #[Test]
    public function listagem_de_reunioes_nao_mostra_outro_conselho(): void
    {
        $minha = Reuniao::factory()->create(['conselho_id' => $this->meuConselho->id]);
        $alheia = Reuniao::factory()->create(['conselho_id' => $this->outroConselho->id]);

        $ids = ReuniaoResource::getEloquentQuery()->pluck('id')->all();

        $this->assertContains($minha->id, $ids);
        $this->assertNotContains($alheia->id, $ids);
        $this->assertFalse($this->gestor->can('view', $alheia));
        $this->assertTrue($this->gestor->can('view', $minha));
    }

    #[Test]
    public function formulario_nao_aceita_conselho_alheio(): void
    {
        Livewire::test(CreateReuniao::class)
            ->fillForm([
                'conselho_id' => $this->outroConselho->id,
                'data_hora'   => now()->addWeek()->format('Y-m-d H:i:s'),
            ])
            ->call('create')
            ->assertHasFormErrors(['conselho_id']);

        $this->assertSame(0, Reuniao::where('conselho_id', $this->outroConselho->id)->count());
    }

    #[Test]
    public function admin_municipal_continua_vendo_todos_os_conselhos(): void
    {
        $admin = User::factory()->create(['municipio_id' => $this->municipio->id]);
        $admin->assignRole(Role::firstOrCreate(['name' => 'admin_municipal', 'guard_name' => 'web']));
        $this->actingAs($admin);

        $this->assertEqualsCanonicalizing(
            [$this->meuConselho->id, $this->outroConselho->id],
            Conselho::acessiveis()->pluck('id')->all()
        );
    }
}
