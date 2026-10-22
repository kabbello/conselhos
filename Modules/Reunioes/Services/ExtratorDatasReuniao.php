<?php

namespace Modules\Reunioes\Services;

use DateTimeInterface;
use OpenSpout\Reader\CSV\Options as CsvOptions;
use OpenSpout\Reader\CSV\Reader as CsvReader;
use OpenSpout\Reader\ODS\Reader as OdsReader;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;
use RuntimeException;
use Smalot\PdfParser\Parser as PdfParser;
use ZipArchive;

/**
 * Lê um arquivo (planilha, PDF, Word ou texto) com o calendário de reuniões
 * do ano e devolve as datas encontradas.
 *
 * Reconhece, linha a linha:
 *   - 02/02/2027, 2/2/27, 02-02-2027, 02.02.2027, 2027-02-02
 *   - 02/02 (sem ano: usa o ano informado)
 *   - "2 de fevereiro de 2027", "2 de fevereiro", "02 fev 2027"
 *   - horário na mesma linha: 15h, 15h30, 15:00, 15hs
 *   - a palavra "extraordinária" marca a data como extraordinária
 */
class ExtratorDatasReuniao
{
    public const EXTENSOES = ['xlsx', 'ods', 'csv', 'pdf', 'docx', 'txt'];

    private const MESES = [
        'janeiro' => 1, 'jan' => 1,
        'fevereiro' => 2, 'fev' => 2,
        'março' => 3, 'marco' => 3, 'mar' => 3,
        'abril' => 4, 'abr' => 4,
        'maio' => 5, 'mai' => 5,
        'junho' => 6, 'jun' => 6,
        'julho' => 7, 'jul' => 7,
        'agosto' => 8, 'ago' => 8,
        'setembro' => 9, 'set' => 9,
        'outubro' => 10, 'out' => 10,
        'novembro' => 11, 'nov' => 11,
        'dezembro' => 12, 'dez' => 12,
    ];

    /**
     * @return list<array{data: string, hora: ?string, extraordinaria: bool, linha: string}>
     */
    public function extrairDeArquivo(string $caminho, string $extensao, int $anoPadrao): array
    {
        return $this->extrairDeTexto($this->lerTexto($caminho, strtolower($extensao)), $anoPadrao);
    }

    /**
     * @return list<array{data: string, hora: ?string, extraordinaria: bool, linha: string}>
     */
    public function extrairDeTexto(string $texto, int $anoPadrao): array
    {
        $resultado = [];
        $vistos = [];

        foreach (preg_split('/\R/u', $texto) as $linha) {
            $linha = trim(preg_replace('/\s+/u', ' ', $linha));
            if ($linha === '') {
                continue;
            }

            [$datas, $resto] = $this->datasDaLinha($linha, $anoPadrao);
            if (! $datas) {
                continue;
            }

            // Horário só é atribuído quando a linha tem uma única data,
            // para não espalhar o mesmo horário por várias datas de uma tabela.
            $hora = count($datas) === 1 ? $this->horaDaLinha($resto) : null;
            $extra = (bool) preg_match('/extraordin[aá]ria/iu', $linha);

            foreach ($datas as $data) {
                $chave = $data . ' ' . $hora;
                if (isset($vistos[$chave])) {
                    continue;
                }
                $vistos[$chave] = true;

                $resultado[] = [
                    'data'           => $data,
                    'hora'           => $hora,
                    'extraordinaria' => $extra,
                    'linha'          => mb_substr($linha, 0, 200),
                ];
            }
        }

        usort($resultado, fn ($a, $b) => [$a['data'], $a['hora']] <=> [$b['data'], $b['hora']]);

        return $resultado;
    }

    // ── Datas e horários ────────────────────────────────────────────────────

    /**
     * @return array{0: list<string>, 1: string}  datas (Y-m-d) e a linha sem as datas
     */
    private function datasDaLinha(string $linha, int $anoPadrao): array
    {
        $datas = [];
        $meses = implode('|', array_map(fn ($m) => preg_quote($m, '/'), array_keys(self::MESES)));

        $padroes = [
            // 2027-02-02
            '/(?<!\d)(\d{4})-(\d{1,2})-(\d{1,2})(?!\d)/u' => fn ($m) => [$m[3], $m[2], $m[1]],
            // 02/02/2027, 2/2/27, 02-02-2027, 02.02.2027, 02/02
            '/(?<![\d\/.\-])(\d{1,2})[\/.\-](\d{1,2})(?:[\/.\-](\d{4}|\d{2}))?(?![\d\/.\-]*\d)/u' => fn ($m) => [$m[1], $m[2], $m[3] ?? null],
            // 2 de fevereiro de 2027, 02 fev 2027, 1º de março
            '/(?<!\d)(\d{1,2})\s*(?:º|°|o)?\s*(?:de\s+)?(' . $meses . ')\.?(?![a-zç])(?:\s*(?:de\s+)?(\d{4}))?/iu' => fn ($m) => [$m[1], self::MESES[mb_strtolower($m[2])], $m[3] ?? null],
        ];

        foreach ($padroes as $regex => $partes) {
            $linha = preg_replace_callback($regex, function ($m) use ($partes, $anoPadrao, &$datas) {
                [$dia, $mes, $ano] = $partes($m);
                $ano = ($ano === null || $ano === '') ? $anoPadrao : (int) $ano;
                if ($ano < 100) {
                    $ano += 2000;
                }
                if (checkdate((int) $mes, (int) $dia, $ano)) {
                    $datas[] = sprintf('%04d-%02d-%02d', $ano, $mes, $dia);

                    return ' ';
                }

                return $m[0];
            }, $linha);
        }

        return [array_values(array_unique($datas)), $linha];
    }

    private function horaDaLinha(string $linha): ?string
    {
        if (preg_match('/(?<!\d)([01]?\d|2[0-3])(?::([0-5]\d)|\s?h(?:s|oras?)?\s?([0-5]\d)?)(?![\d])/iu', $linha, $m)) {
            $min = $m[2] ?? '';
            if ($min === '') {
                $min = $m[3] ?? '';
            }

            return sprintf('%02d:%02d', $m[1], $min === '' ? 0 : $min);
        }

        return null;
    }

    // ── Leitura de arquivos ─────────────────────────────────────────────────

    private function lerTexto(string $caminho, string $extensao): string
    {
        return match ($extensao) {
            'txt'                  => $this->paraUtf8((string) file_get_contents($caminho)),
            'csv'                  => $this->lerPlanilha(new CsvReader($this->opcoesCsv($caminho)), $caminho),
            'xlsx'                 => $this->lerPlanilha(new XlsxReader(), $caminho),
            'ods'                  => $this->lerPlanilha(new OdsReader(), $caminho),
            'docx'                 => $this->lerDocx($caminho),
            'pdf'                  => $this->lerPdf($caminho),
            'doc', 'xls'           => throw new RuntimeException('Formato antigo do Office (.' . $extensao . '). Salve o arquivo como .' . $extensao . 'x ou PDF e envie novamente.'),
            default                => throw new RuntimeException('Formato não suportado: .' . $extensao),
        };
    }

    private function lerPlanilha(\OpenSpout\Reader\ReaderInterface $reader, string $caminho): string
    {
        $linhas = [];
        $reader->open($caminho);

        try {
            foreach ($reader->getSheetIterator() as $aba) {
                foreach ($aba->getRowIterator() as $row) {
                    $celulas = [];
                    foreach ($row->getCells() as $cell) {
                        $valor = $cell->getValue();
                        if ($valor instanceof DateTimeInterface) {
                            $valor = $valor->format('H:i') === '00:00'
                                ? $valor->format('d/m/Y')
                                : $valor->format('d/m/Y H:i');
                        } elseif ($valor instanceof \DateInterval) {
                            $valor = $valor->format('%H:%I');
                        }
                        $celulas[] = trim((string) $valor);
                    }
                    $linhas[] = implode(' | ', array_filter($celulas, fn ($c) => $c !== ''));
                }
            }
        } finally {
            $reader->close();
        }

        return implode("\n", $linhas);
    }

    private function opcoesCsv(string $caminho): CsvOptions
    {
        $opcoes = new CsvOptions();
        $amostra = (string) file_get_contents($caminho, false, null, 0, 4096);
        // Excel em português salva CSV com ponto e vírgula
        $opcoes->FIELD_DELIMITER = substr_count($amostra, ';') > substr_count($amostra, ',') ? ';' : ',';
        if (! mb_check_encoding($amostra, 'UTF-8')) {
            $opcoes->ENCODING = 'Windows-1252';
        }

        return $opcoes;
    }

    private function lerDocx(string $caminho): string
    {
        $zip = new ZipArchive();
        if ($zip->open($caminho) !== true) {
            throw new RuntimeException('Não foi possível abrir o arquivo Word.');
        }
        $xml = (string) $zip->getFromName('word/document.xml');
        $zip->close();

        // Cada parágrafo, linha de tabela e quebra vira uma nova linha;
        // células da mesma linha ficam separadas por " | ".
        // Parágrafos dentro de uma célula não quebram a linha da tabela.
        $xml = preg_replace_callback('/<w:tc\b.*?<\/w:tc>/s', fn ($m) => preg_replace('/<\/w:p>|<w:br[^>]*\/>/', ' ', $m[0]), $xml);
        $xml = preg_replace(['/<\/w:p>|<w:br[^>]*\/>|<\/w:tr>/', '/<\/w:tc>/', '/<w:tab\/>/'], ["\n", ' | ', ' '], $xml);

        return html_entity_decode(strip_tags($xml), ENT_QUOTES | ENT_XML1, 'UTF-8');
    }

    private function lerPdf(string $caminho): string
    {
        try {
            return (new PdfParser())->parseFile($caminho)->getText();
        } catch (\Throwable $e) {
            throw new RuntimeException('Não foi possível ler o PDF. Se ele for uma imagem escaneada, envie uma planilha, Word ou texto.');
        }
    }

    private function paraUtf8(string $texto): string
    {
        $texto = preg_replace('/^\xEF\xBB\xBF/', '', $texto);

        return mb_check_encoding($texto, 'UTF-8') ? $texto : mb_convert_encoding($texto, 'UTF-8', 'Windows-1252');
    }
}
