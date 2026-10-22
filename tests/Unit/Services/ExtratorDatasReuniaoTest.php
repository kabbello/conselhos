<?php

namespace Tests\Unit\Services;

use Modules\Reunioes\Services\ExtratorDatasReuniao;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class ExtratorDatasReuniaoTest extends TestCase
{
    private ExtratorDatasReuniao $extrator;

    protected function setUp(): void
    {
        parent::setUp();
        $this->extrator = new ExtratorDatasReuniao();
    }

    private function datas(string $texto, int $ano = 2027): array
    {
        return array_map(
            fn ($d) => $d['data'] . ($d['hora'] ? ' ' . $d['hora'] : ''),
            $this->extrator->extrairDeTexto($texto, $ano)
        );
    }

    #[Test]
    public function le_formatos_numericos(): void
    {
        $this->assertSame(
            ['2027-02-01', '2027-03-01', '2027-04-05', '2027-05-03', '2027-06-07'],
            $this->datas("01/02/2027\n1/3/27\n05-04-2027\n03.05.2027\n2027-06-07")
        );
    }

    #[Test]
    public function usa_ano_padrao_quando_falta_o_ano(): void
    {
        $this->assertSame(['2028-02-07'], $this->datas('07/02', 2028));
    }

    #[Test]
    public function le_datas_por_extenso(): void
    {
        $this->assertSame(
            ['2027-02-01', '2027-03-01', '2027-04-05'],
            $this->datas("1º de fevereiro de 2027\n01 MARÇO\n5 abr 2027")
        );
    }

    #[Test]
    public function le_horario_da_mesma_linha(): void
    {
        $this->assertSame(
            ['2027-02-01 15:00', '2027-03-01 14:30', '2027-04-05 09:00'],
            $this->datas("Segunda-feira, 01/02/2027 às 15h\n01/03/2027 - 14h30\n05/04/2027 | 09:00")
        );
    }

    #[Test]
    public function marca_extraordinaria(): void
    {
        $r = $this->extrator->extrairDeTexto("01/02/2027 Ordinária\n10/02/2027 Reunião Extraordinária", 2027);

        $this->assertFalse($r[0]['extraordinaria']);
        $this->assertTrue($r[1]['extraordinaria']);
    }

    #[Test]
    public function linha_de_tabela_com_varias_datas_gera_todas_sem_horario(): void
    {
        $this->assertSame(
            ['2027-02-01', '2027-03-01'],
            $this->datas('1º semestre | 01/02/2027 | 01/03/2027 | 15h')
        );
    }

    #[Test]
    public function ignora_numeros_que_nao_sao_datas(): void
    {
        $this->assertSame(
            ['2027-02-01'],
            $this->datas("Lei nº 4.688/2025\nTelefone 13 99712-0418\nReunião 1/2/2027\nItem 31/02/2027")
        );
    }

    #[Test]
    public function remove_duplicadas_e_ordena(): void
    {
        $this->assertSame(
            ['2027-02-01', '2027-03-01'],
            $this->datas("01/03/2027\n01/02/2027\n1 de fevereiro de 2027")
        );
    }
}
