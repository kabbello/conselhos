<?php

namespace Modules\Reunioes\Filament\Resources\ReuniaoResource\Actions;

use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms;
use Filament\Forms\Components\Wizard\Step;
use Filament\Forms\Get;
use Filament\Forms\Set;
use Filament\Notifications\Notification;
use Filament\Support\Exceptions\Halt;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Modules\Conselhos\Models\Conselho;
use Modules\Reunioes\Filament\Resources\ReuniaoResource;
use Modules\Reunioes\Models\Reuniao;
use Modules\Reunioes\Models\TipoReuniao;
use Modules\Reunioes\Services\ExtratorDatasReuniao;
use RuntimeException;

/**
 * Cadastra as reuniões do ano de uma vez a partir de um arquivo
 * (planilha, PDF, Word, texto) ou de datas coladas.
 *
 * As reuniões nascem "Agendadas", sem pauta e com a convocação pendente:
 * nada é enviado aos conselheiros até alguém clicar em "Enviar convocação".
 */
class CadastrarEmLoteAction
{
    public static function make(): Action
    {
        return Action::make('cadastrar_em_lote')
            ->label('Cadastrar em lote')
            ->icon('heroicon-o-calendar-days')
            ->color('gray')
            ->visible(fn () => ReuniaoResource::canCreate())
            ->modalHeading('Cadastrar reuniões do ano em lote')
            ->modalWidth('4xl')
            ->modalSubmitActionLabel('Cadastrar reuniões')
            ->steps([
                Step::make('Arquivo')
                    ->description('Envie o calendário do conselho')
                    ->schema([
                        Forms\Components\Select::make('conselho_id')
                            ->label('Conselho')
                            ->options(fn () => self::conselhos())
                            ->required()
                            ->searchable(),

                        Forms\Components\TextInput::make('ano')
                            ->label('Ano')
                            ->helperText('Usado quando a data no arquivo não tem ano (ex.: 05/02).')
                            ->numeric()
                            ->minValue(2000)
                            ->maxValue(2100)
                            ->default(fn () => now()->month >= 10 ? now()->year + 1 : now()->year)
                            ->required(),

                        Forms\Components\TimePicker::make('hora_padrao')
                            ->label('Horário padrão')
                            ->helperText('Usado quando a linha não informa o horário.')
                            ->seconds(false)
                            ->default('15:00')
                            ->required(),

                        Forms\Components\Select::make('tipo_id')
                            ->label('Tipo padrão')
                            ->options(fn () => self::tipos())
                            ->default(fn () => self::tipoPorNome('ordin', excluir: 'extraordin'))
                            ->helperText('Linhas com "extraordinária" usam o tipo Extraordinária, se existir.'),

                        Forms\Components\TextInput::make('local_padrao')
                            ->label('Local padrão')
                            ->maxLength(255)
                            ->columnSpanFull(),

                        Forms\Components\FileUpload::make('arquivo')
                            ->label('Arquivo com as datas')
                            ->helperText('Planilha (.xlsx, .ods, .csv), PDF, Word (.docx) ou texto (.txt). Uma data por linha ou por célula.')
                            ->storeFiles(false)
                            ->maxSize(10240)
                            ->acceptedFileTypes([
                                'application/pdf',
                                'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                                'application/vnd.oasis.opendocument.spreadsheet',
                                'application/vnd.ms-excel',
                                'text/csv',
                                'text/plain',
                            ])
                            ->columnSpanFull(),

                        Forms\Components\Textarea::make('texto')
                            ->label('…ou cole as datas aqui')
                            ->placeholder("02/02/2027 às 15h\n01/03/2027\n5 de abril de 2027 - Extraordinária")
                            ->rows(5)
                            ->columnSpanFull(),
                    ])
                    ->columns(2)
                    ->afterValidation(fn (Get $get, Set $set) => self::lerDatas($get, $set)),

                Step::make('Conferir')
                    ->description('Revise antes de salvar')
                    ->schema([
                        Forms\Components\Placeholder::make('resumo_texto')
                            ->hiddenLabel()
                            ->content(fn (Get $get) => $get('resumo')),

                        Forms\Components\Hidden::make('resumo'),

                        Forms\Components\Repeater::make('datas')
                            ->label('Reuniões que serão cadastradas')
                            ->schema([
                                Forms\Components\Hidden::make('origem'),
                                Forms\Components\DatePicker::make('data')
                                    ->label('Data')
                                    ->required(),
                                Forms\Components\TimePicker::make('hora')
                                    ->label('Horário')
                                    ->seconds(false)
                                    ->required(),
                                Forms\Components\Select::make('tipo_id')
                                    ->label('Tipo')
                                    ->options(fn () => self::tipos()),
                                Forms\Components\TextInput::make('local')
                                    ->label('Local')
                                    ->maxLength(255),
                            ])
                            ->columns(4)
                            ->itemLabel(fn (array $state) => $state['origem'] ?? null)
                            ->addActionLabel('Adicionar data')
                            ->reorderable(false)
                            ->collapsible()
                            ->minItems(1)
                            ->required(),
                    ]),
            ])
            ->action(fn (array $data) => self::cadastrar($data));
    }

    // ── Etapa 1 → 2: lê o arquivo e monta a lista para conferência ─────────

    private static function lerDatas(Get $get, Set $set): void
    {
        $extrator = new ExtratorDatasReuniao();
        $ano = (int) $get('ano');
        $encontradas = [];

        try {
            foreach ((array) $get('arquivo') as $arquivo) {
                if (! $arquivo instanceof TemporaryUploadedFile) {
                    continue;
                }
                $ext = strtolower($arquivo->getClientOriginalExtension());
                $tmp = tempnam(sys_get_temp_dir(), 'cal') . '.' . $ext;
                file_put_contents($tmp, $arquivo->get());
                try {
                    $encontradas = array_merge($encontradas, $extrator->extrairDeArquivo($tmp, $ext, $ano));
                } finally {
                    @unlink($tmp);
                }
            }

            if (filled($get('texto'))) {
                $encontradas = array_merge($encontradas, $extrator->extrairDeTexto($get('texto'), $ano));
            }
        } catch (RuntimeException $e) {
            Notification::make()->title('Não foi possível ler o arquivo')->body($e->getMessage())->danger()->send();
            throw new Halt();
        }

        if (! $encontradas) {
            Notification::make()
                ->title('Nenhuma data encontrada')
                ->body('Envie um arquivo ou cole as datas no formato 02/02/2027 ou "2 de fevereiro de 2027".')
                ->warning()
                ->send();
            throw new Halt();
        }

        // Ignora dias em que o conselho já tem reunião cadastrada.
        $existentes = Reuniao::where('conselho_id', $get('conselho_id'))
            ->where('status', '!=', 'cancelada')
            ->whereIn(DB::raw('DATE(data_hora)'), array_column($encontradas, 'data'))
            ->get()
            ->map(fn ($r) => $r->data_hora->format('Y-m-d'))
            ->all();

        $tipoExtra = self::tipoPorNome('extraordin');
        $linhas = [];
        $ignoradas = 0;

        foreach ($encontradas as $d) {
            // Uma reunião por dia: o cadastro também barra dois registros na mesma data.
            if (in_array($d['data'], $existentes, true) || isset($linhas[$d['data']])) {
                $ignoradas++;
                continue;
            }
            $linhas[$d['data']] = [
                'origem'  => Carbon::parse($d['data'])->translatedFormat('D, d/m/Y') . ' — ' . $d['linha'],
                'data'    => $d['data'],
                'hora'    => $d['hora'] ?? $get('hora_padrao'),
                'tipo_id' => $d['extraordinaria'] && $tipoExtra ? $tipoExtra : $get('tipo_id'),
                'local'   => $get('local_padrao'),
            ];
        }

        if (! $linhas) {
            Notification::make()->title('Todas as datas encontradas já estão cadastradas para este conselho.')->warning()->send();
            throw new Halt();
        }

        $resumo = count($linhas) . ' data(s) encontrada(s).';
        if ($ignoradas) {
            $resumo .= " {$ignoradas} ignorada(s) porque o conselho já tem reunião no mesmo dia ou estavam repetidas no arquivo.";
        }
        $resumo .= ' Confira, ajuste ou remova as datas abaixo. A pauta pode ser preenchida depois em cada reunião.';

        $set('resumo', $resumo);
        $set('datas', array_values($linhas));
    }

    // ── Salvar ──────────────────────────────────────────────────────────────

    private static function cadastrar(array $data): void
    {
        $conselho = Conselho::where('municipio_id', Filament::getTenant()->id)->findOrFail($data['conselho_id']);
        $criadas = 0;

        DB::transaction(function () use ($data, $conselho, &$criadas) {
            foreach ($data['datas'] ?? [] as $linha) {
                $dataHora = Carbon::parse($linha['data'] . ' ' . $linha['hora']);

                $jaExiste = Reuniao::where('conselho_id', $conselho->id)
                    ->where('status', '!=', 'cancelada')
                    ->whereDate('data_hora', $dataHora->toDateString())
                    ->exists();
                if ($jaExiste) {
                    continue;
                }

                Reuniao::create([
                    'conselho_id'         => $conselho->id,
                    'tipo_id'             => $linha['tipo_id'] ?: null,
                    'data_hora'           => $dataHora,
                    'local'               => $linha['local'] ?: null,
                    'status'              => 'agendada',
                    'convocacao_pendente' => true,
                    'created_by'          => auth()->id(),
                ]);
                $criadas++;
            }
        });

        Notification::make()
            ->title("{$criadas} reunião(ões) cadastrada(s) para {$conselho->sigla}")
            ->body('Nenhuma convocação foi enviada. Preencha a pauta e use "Enviar convocação" em cada reunião quando estiver pronta.')
            ->success()
            ->send();
    }

    // ── Apoio ───────────────────────────────────────────────────────────────

    private static function conselhos(): array
    {
        return Conselho::where('municipio_id', Filament::getTenant()->id)
            ->where('ativo', true)->orderBy('nome')->pluck('nome', 'id')->all();
    }

    private static function tipos(): array
    {
        return TipoReuniao::where('municipio_id', Filament::getTenant()->id)
            ->orderBy('nome')->pluck('nome', 'id')->all();
    }

    private static function tipoPorNome(string $contem, ?string $excluir = null): ?int
    {
        return TipoReuniao::where('municipio_id', Filament::getTenant()->id)
            ->where('nome', 'like', "%{$contem}%")
            ->when($excluir, fn ($q) => $q->where('nome', 'not like', "%{$excluir}%"))
            ->value('id');
    }
}
