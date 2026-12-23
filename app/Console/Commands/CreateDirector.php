<?php

namespace App\Console\Commands;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

class CreateDirector extends Command
{
    protected $signature = 'app:tao-giam-doc';

    protected $description = 'Tạo tài khoản giám đốc đầu tiên';

    public function handle(): int
    {
        $data = [
            'name' => $this->ask('Họ tên'),
            'email' => $this->ask('Email đăng nhập'),
            'password' => $this->secret('Mật khẩu (ít nhất 10 ký tự, có chữ và số)'),
        ];
        $data['password_confirmation'] = $this->secret('Nhập lại mật khẩu');

        $validator = Validator::make($data, [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'confirmed', Password::defaults()],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        DB::transaction(fn () => User::create([
            ...$validator->safe()->only(['name', 'email', 'password']),
            'role' => Role::GiamDoc,
        ]));

        $this->info('Đã tạo tài khoản. Đăng nhập tại '.url('/quan-tri'));

        return self::SUCCESS;
    }
}
