<?php

namespace App\Filament\Support;

use Filament\Forms\Components\TextInput;
use Filament\Support\RawJs;

class Money
{
    public static function format(?int $amount): string
    {
        return number_format((int) $amount, 0, ',', '.').' đ';
    }

    /** Ô nhập tiền: hiện dấu chấm ngăn hàng nghìn, lưu số nguyên đồng. */
    public static function input(string $name): TextInput
    {
        return TextInput::make($name)
            // Nháy đơn bên trong: nháy kép làm hỏng thuộc tính HTML, dấu chấm sẽ không hiện.
            ->mask(RawJs::make("\$money(\$input, ',', '.', 0)"))
            ->stripCharacters('.')
            ->integer()
            ->minValue(0)
            ->maxValue(999_999_999_999)
            ->suffix('đ');
    }
}
