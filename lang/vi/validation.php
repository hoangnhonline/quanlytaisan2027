<?php

return [
    'boolean' => ':attribute phải là có hoặc không.',
    'confirmed' => ':attribute nhập lại không khớp.',
    'current_password' => 'Mật khẩu hiện tại không đúng.',
    'date' => ':attribute không phải ngày hợp lệ.',
    'email' => ':attribute không đúng định dạng email.',
    'enum' => ':attribute không hợp lệ.',
    'exists' => ':attribute không tồn tại.',
    'in' => ':attribute không hợp lệ.',
    'integer' => ':attribute phải là số nguyên.',
    'max' => [
        'numeric' => ':attribute không được lớn hơn :max.',
        'file' => ':attribute không được quá :max KB.',
        'string' => ':attribute không được quá :max ký tự.',
        'array' => ':attribute không được quá :max mục.',
    ],
    'min' => [
        'numeric' => ':attribute phải từ :min trở lên.',
        'file' => ':attribute phải từ :min KB trở lên.',
        'string' => ':attribute phải có ít nhất :min ký tự.',
        'array' => ':attribute phải có ít nhất :min mục.',
    ],
    'numeric' => ':attribute phải là số.',
    'password' => [
        'letters' => ':attribute phải có ít nhất một chữ cái.',
        'numbers' => ':attribute phải có ít nhất một chữ số.',
    ],
    'regex' => ':attribute không đúng định dạng.',
    'required' => 'Cần nhập :attribute.',
    'same' => ':attribute và :other phải giống nhau.',
    'string' => ':attribute phải là chữ.',
    'unique' => ':attribute đã được dùng.',
    'attributes' => [
        'name' => 'họ tên',
        'email' => 'email',
        'password' => 'mật khẩu',
    ],
];
