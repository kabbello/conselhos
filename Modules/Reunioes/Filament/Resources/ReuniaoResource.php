<?php

namespace Modules\Reunioes\Filament\Resources;

use Filament\Facades\Filament;
use Filament\Forms;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Section;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Actions\DeleteAction;
use Filament\Tables\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Modules\Reunioes\Filament\Resources\ReuniaoResource\Pages;
use Modules\Reunioes\Models\Reuniao;

class ReuniaoResource extends Resource
{
    protected static ?string $model = Reuniao::class;
    protected static bool $isScopedToTenant = false;

    protected static ?string $navigationIcon = 'heroicon-o-calendar-days';

    protected static ?string $navigationGroup = 'Reuniões';

    protected static ?string $navigationLabel = 'Reuniões do Conselho';

    protected static ?string $modelLabel = 'Reunião';

    protected static ?string $pluralModelLabel = 'Reuniões';

    protected static ?string $slug = 'reunioes';

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->whereHas('conselho', fn (Builder $q) => $q->acessiveis());
    }

    public static function form(Form $form): Form
    {
        return $form->schema([
            Select::make('conselho_id')
                ->label('Conselho')
                ->options(fn () => \Modules\Conselhos\Models\Conselho::editaveis()
                    ->where('ativo', true)->orderBy('nome')->pluck('nome', 'id')->all())
                ->in(fn () => \Modules\Conselhos\Models\Conselho::editaveis()->pluck('id')->all())
                ->required()->searchable(),

            TextInput::make('numero')
                ->label('Nº da Reunião')
                ->numeric()
                ->minValue(1)
                ->nullable(),

            Select::make('tipo_id')
                ->label('Tipo de Reunião')
                ->options(fn () => \Modules\Reunioes\Models\TipoReuniao::orderBy('nome')->pluck('nome', 'id')->all())
                ->searchable()->nullable(),

            DateTimePicker::make('data_hora')
                ->required()
                ->seconds(false)
                ->label('Data e Hora'),

            TextInput::make('local')
                ->maxLength(255)
                ->label('Local'),

            Select::make('status')
                ->options([
                    'agendada'  => 'Agendada',
                    'realizada' => 'Realizada',
                    'cancelada' => 'Cancelada',
                ])
                ->required()
                ->default('agendada')
                ->label('Status'),

            Textarea::make('observacoes')
                ->rows(2)
                ->columnSpanFull()
                ->label('Observações'),

            RichEditor::make('pauta')
                ->columnSpanFull()
                ->label('Pauta / Ordem do Dia')
                ->helperText('Registre os pontos de pauta antes da reunião'),

            Section::make('Ata da Reunião')
                ->schema([
                    RichEditor::make('ata_texto')
                        ->label('Texto da Ata')
                        ->helperText('Cole ou redija as anotações para a ata.')
                        ->columnSpanFull(),

                    Toggle::make('ata_aprovada')
                        ->label('Ata aprovada')
                        ->inline(false)
                        ->live(),

                    DateTimePicker::make('ata_aprovada_em')
                        ->label('Aprovada em')
                        ->seconds(false)
                        ->visible(fn (Forms\Get $get) => $get('ata_aprovada')),
                ])
                ->columns(2)
                ->collapsible(),
        ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('conselho.sigla')
                    ->label('Conselho')
                    ->sortable()
                    ->searchable(),

                TextColumn::make('numero')
                    ->label('Nº')
                    ->alignCenter()
                    ->sortable()
                    ->placeholder('—'),

                TextColumn::make('tipoReuniao.nome')
                    ->label('Tipo')
                    ->badge()
                    ->color('info'),

                TextColumn::make('data_hora')
                    ->label('Data/Hora')
                    ->dateTime('d/m/Y H:i')
                    ->sortable(),

                TextColumn::make('local')
                    ->label('Local')
                    ->limit(40),

                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->color(fn (string $state) => match ($state) {
                        'agendada'  => 'warning',
                        'realizada' => 'success',
                        'cancelada' => 'danger',
                        default     => 'gray',
                    })
                    ->formatStateUsing(fn (string $state) => match ($state) {
                        'agendada'  => 'Agendada',
                        'realizada' => 'Realizada',
                        'cancelada' => 'Cancelada',
                        default     => $state,
                    })
                    ->description(fn (Reuniao $record) => match (true) {
                        $record->status !== 'agendada' => null,
                        $record->convocacao_pendente && blank($record->pauta) => 'Sem pauta · convocação não enviada',
                        $record->convocacao_pendente => 'Convocação não enviada',
                        blank($record->pauta) => 'Sem pauta',
                        default => null,
                    }),

                TextColumn::make('presencas_count')
                    ->label('Presentes')
                    ->counts('presencas')
                    ->alignCenter()
                    ->toggleable(),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->options([
                        'agendada'  => 'Agendada',
                        'realizada' => 'Realizada',
                        'cancelada' => 'Cancelada',
                    ])
                    ->label('Status'),

                SelectFilter::make('conselho_id')
                    ->label('Conselho')
                    ->options(fn () => \Modules\Conselhos\Models\Conselho::acessiveis()
                        ->orderBy('nome')
                        ->pluck('nome', 'id')
                        ->all()
                    )
                    ->searchable(),

                Tables\Filters\Filter::make('sem_pauta')
                    ->label('Sem pauta')
                    ->query(fn (Builder $q) => $q->where(fn ($q) => $q->whereNull('pauta')->orWhere('pauta', ''))),

                Tables\Filters\Filter::make('convocacao_pendente')
                    ->label('Convocação não enviada')
                    ->query(fn (Builder $q) => $q->where('convocacao_pendente', true)),
            ])
            ->defaultSort('data_hora', 'desc')
            ->actions([
                EditAction::make(),

                Tables\Actions\Action::make('pauta')
                    ->label('Pauta')
                    ->icon('heroicon-o-list-bullet')
                    ->color('gray')
                    ->visible(fn (Reuniao $record) => $record->status === 'agendada')
                    ->authorize(fn (Reuniao $record) => auth()->user()->can('update', $record))
                    ->modalHeading(fn (Reuniao $record) => 'Pauta — ' . ($record->conselho->sigla ?? '') . ' ' . $record->data_hora?->format('d/m/Y H:i'))
                    ->fillForm(fn (Reuniao $record) => ['pauta' => $record->pauta])
                    ->form([
                        RichEditor::make('pauta')
                            ->label('Pauta / Ordem do Dia')
                            ->required(),
                    ])
                    ->action(function (Reuniao $record, array $data) {
                        $record->update(['pauta' => $data['pauta']]);
                        Notification::make()->title('Pauta salva')->success()->send();
                    }),

                Tables\Actions\Action::make('enviar_convocacao')
                    ->label('Enviar convocação')
                    ->icon('heroicon-o-paper-airplane')
                    ->color('warning')
                    ->visible(fn (Reuniao $record) => $record->status === 'agendada' && $record->convocacao_pendente)
                    ->authorize(fn (Reuniao $record) => auth()->user()->can('notificar', $record))
                    ->requiresConfirmation()
                    ->modalHeading('Enviar convocação')
                    ->modalDescription(fn (Reuniao $record) => blank($record->pauta)
                        ? 'Atenção: esta reunião ainda está sem pauta. Deseja enviar a convocação assim mesmo para os membros do conselho?'
                        : 'A convocação será enviada aos membros do conselho pelos canais configurados (e-mail e/ou WhatsApp).')
                    ->action(function (Reuniao $record) {
                        $record->updateQuietly(['convocacao_pendente' => false]);
                        \App\Jobs\EnviarConvocacaoJob::dispatch($record->id, 'convocacao_criada');
                        Notification::make()->title('Convocação enviada para a fila de envio')->success()->send();
                    }),

                Tables\Actions\Action::make('lista_presenca_pdf')
                    ->label('Lista de Presença')
                    ->icon('heroicon-o-document-text')
                    ->color('gray')
                    ->url(fn (Reuniao $record) => route('reunioes.lista-presenca-pdf', $record))
                    ->openUrlInNewTab(),

                Tables\Actions\Action::make('realizar')
                    ->label('Realizar Reunião')
                    ->authorize(fn (Reuniao $record) => auth()->user()->can('update', $record))
                    ->icon('heroicon-o-check-badge')
                    ->color('success')
                    ->visible(fn (Reuniao $record) => $record->status === 'agendada')
                    ->requiresConfirmation()
                    ->modalDescription('Confirma a realização desta reunião? O status será alterado para "Realizada".')
                    ->action(function (Reuniao $record) {
                        $record->update(['status' => 'realizada']);
                        Notification::make()->title('Reunião marcada como realizada')->success()->send();
                    }),

                Tables\Actions\Action::make('cancelar')
                    ->label('Cancelar Reunião')
                    ->authorize(fn (Reuniao $record) => auth()->user()->can('cancelar', $record))
                    ->icon('heroicon-o-x-circle')
                    ->color('danger')
                    ->visible(fn (Reuniao $record) => $record->status === 'agendada')
                    ->requiresConfirmation()
                    ->modalHeading('Cancelar Reunião')
                    ->modalDescription('Tem certeza que deseja cancelar esta reunião? Esta ação não poderá ser desfeita.')
                    ->modalSubmitActionLabel('Sim, cancelar')
                    ->action(function (Reuniao $record) {
                        $record->update(['status' => 'cancelada']);
                        Notification::make()->title('Reunião cancelada')->warning()->send();
                    }),

                Tables\Actions\Action::make('aprovar_ata')
                    ->label('Aprovar Ata')
                    ->authorize(fn (Reuniao $record) => auth()->user()->can('aprovarAta', $record))
                    ->icon('heroicon-o-document-check')
                    ->color('info')
                    ->visible(fn (Reuniao $record) => $record->status === 'realizada' && ! $record->ata_aprovada)
                    ->requiresConfirmation()
                    ->modalDescription('Confirma a aprovação da ata desta reunião?')
                    ->action(function (Reuniao $record) {
                        $record->update([
                            'ata_aprovada'    => true,
                            'ata_aprovada_em' => now(),
                        ]);
                        Notification::make()->title('Ata aprovada com sucesso')->success()->send();
                    }),

                Tables\Actions\Action::make('notificar')
                    ->label('Notificar')
                    ->icon('heroicon-o-bell')
                    ->color('info')
                    ->authorize(fn (Reuniao $record) => auth()->user()->can('notificar', $record))
                    ->form([
                        Forms\Components\TextInput::make('assunto')
                            ->label('Assunto')
                            ->required()
                            ->default(fn (Reuniao $r) => 'Reunião agendada: ' . ($r->conselho->nome ?? ''))
                            ->maxLength(255),
                        Forms\Components\Textarea::make('corpo')
                            ->label('Mensagem')
                            ->required()
                            ->rows(4)
                            ->default('Lembramos que há uma reunião agendada. Por favor, confirme sua presença.'),
                    ])
                    ->action(function (Reuniao $record, array $data) {
                        $resultado = \Modules\Reunioes\Observers\ReuniaoObserver::enviarParaComposicao(
                            $record, $data['assunto'], $data['corpo']
                        );
                        $msg = "Enviados: {$resultado['enviados']} | Sem e-mail: {$resultado['sem_email']} | Erros: {$resultado['erros']}";
                        Notification::make()->title('Notificação enviada')->body($msg)->success()->send();
                    }),

                DeleteAction::make(),
            ]);
    }

    public static function getRelationManagers(): array
    {
        return [
            ReuniaoResource\RelationManagers\PresencasRelationManager::class,
            ReuniaoResource\RelationManagers\AnexosRelationManager::class,
            ReuniaoResource\RelationManagers\LinksRelationManager::class,
            ReuniaoResource\RelationManagers\NotificacoesRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index'  => Pages\ListReunioes::route('/'),
            'create' => Pages\CreateReuniao::route('/create'),
            'edit'   => Pages\EditReuniao::route('/{record}/edit'),
        ];
    }
}
