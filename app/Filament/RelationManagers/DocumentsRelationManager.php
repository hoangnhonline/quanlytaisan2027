<?php

namespace App\Filament\RelationManagers;

use App\Enums\DocumentKind;
use App\Models\Document;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Gate;

class DocumentsRelationManager extends RelationManager
{
    protected static string $relationship = 'documents';

    protected static ?string $title = 'Giấy tờ và ảnh';

    protected static ?string $modelLabel = 'giấy tờ';

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('kind')->label('Loại')->options(DocumentKind::class)->required(),
            TextInput::make('title')->label('Tên')->required()->maxLength(255),
            DatePicker::make('expires_at')->label('Ngày hết hạn')->native(false)->displayFormat('d/m/Y')->placeholder('ngày/tháng/năm')->helperText('Bỏ trống nếu không có hạn.'),
            FileUpload::make('path')->label('Tệp')->required()
                ->disk(Document::DISK)->directory('documents')->visibility('private')
                ->storeFileNamesIn('original_name')
                ->acceptedFileTypes(['application/pdf', 'image/jpeg', 'image/png', 'image/webp'])
                ->maxSize(10240)
                ->helperText('PDF, JPG, PNG hoặc WebP, tối đa 10 MB.'),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('uploader')->latest('id'))
            ->columns([
                TextColumn::make('kind')->label('Loại')->badge(),
                TextColumn::make('title')->label('Tên')->searchable(),
                TextColumn::make('expires_at')->label('Hết hạn')->date('d/m/Y')->placeholder('—')
                    ->color(fn (Document $record): ?string => $record->expires_at?->lte(today()->addDays(30)) ? 'danger' : null),
                TextColumn::make('uploader.name')->label('Người tải lên'),
            ])
            ->emptyStateHeading('Chưa có giấy tờ')
            ->headerActions([
                CreateAction::make()->label('Thêm giấy tờ')->modalHeading('Thêm giấy tờ')->createAnother(false)
                    ->mutateDataUsing(fn (array $data): array => [...$data, 'uploaded_by' => auth()->id()]),
            ])
            ->recordActions([
                Action::make('open')->label('Mở')->icon(Heroicon::OutlinedEye)
                    ->url(fn (Document $record): string => $record->temporaryUrl(), shouldOpenInNewTab: true)
                    ->authorize(fn (Document $record): bool => Gate::allows('view', $record)),
                DeleteAction::make(),
            ]);
    }
}
