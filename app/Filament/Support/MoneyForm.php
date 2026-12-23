<?php

namespace App\Filament\Support;

use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\TextInput;
use Illuminate\Support\Str;

class MoneyForm
{
    /** Các ô chung của mọi khoản thu, chi qua ngân hàng. */
    public static function schema(?int $max = null): array
    {
        return [
            // Mỗi lần mở form có một khóa riêng, nên bấm hai lần chỉ ghi một lần.
            Hidden::make('key')->default(fn (): string => (string) Str::uuid()),
            Money::input('amount')->label('Số tiền')->required()->minValue(1)->default($max)
                ->when($max !== null, fn (TextInput $input) => $input->maxValue($max)->helperText('Tối đa '.Money::format($max))),
            ...self::bank(),
        ];
    }

    /** Ngày và mã giao dịch, dùng khi số tiền đã được duyệt trước. */
    public static function bank(): array
    {
        return [
            DatePicker::make('paid_at')->label('Ngày giao dịch')->native(false)->displayFormat('d/m/Y')->placeholder('ngày/tháng/năm')
                ->default(today())->maxDate(today())->required(),
            TextInput::make('bank_ref')->label('Mã giao dịch ngân hàng')->required()->maxLength(100),
        ];
    }
}
