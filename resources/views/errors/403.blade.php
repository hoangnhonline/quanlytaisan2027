@php
    $user = auth()->user();
    $panel = request()->is('chu-nha', 'chu-nha/*') ? 'chu-nha' : 'quan-tri';
    $home = $user?->is_active ? ($user->role->isStaff() ? '/quan-tri' : '/chu-nha') : null;
@endphp
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Không mở được trang này</title>
    <style>
        body { font: 16px/1.6 system-ui, "Segoe UI", Arial, sans-serif; color: #18181b; background: #fafafa; margin: 0; min-height: 100vh; display: grid; place-items: center; }
        main { max-width: 30rem; padding: 2rem 1.25rem; } h1 { font-size: 1.4rem; margin: 0 0 .75rem; } p { margin: 0 0 1rem; }
        .actions { display: flex; flex-wrap: wrap; gap: .75rem; margin-top: 1.5rem; }
        a, button { font: inherit; padding: .5rem 1rem; border-radius: .5rem; border: 1px solid #a1a1aa; background: #fff; color: inherit; text-decoration: none; cursor: pointer; }
        .main { background: #86198f; border-color: #86198f; color: #fff; }
        @media (prefers-color-scheme: dark) { body { background: #18181b; color: #f4f4f5; } a, button { background: #27272a; } .main { background: #a21caf; } }
    </style>
</head>
<body>
<main>
    <h1>Tài khoản này không mở được trang này</h1>
    @if ($user && ! $user->is_active)
        <p>Tài khoản <strong>{{ $user->name }}</strong> đang bị khóa. Hãy liên hệ công ty để mở lại.</p>
    @elseif ($user)
        <p>Anh/chị đang đăng nhập bằng <strong>{{ $user->name }}</strong>, vai trò {{ mb_strtolower($user->role->getLabel()) }}.</p>
        @if ($panel === 'chu-nha' && $user->role->isStaff())
            <p>Cổng chủ nhà chỉ dành cho tài khoản chủ nhà. Muốn xem cả hai bên cùng lúc, hãy mở cổng này trong cửa sổ ẩn danh.</p>
        @else
            <p>Trang này cần quyền khác hoặc thuộc về người khác.</p>
        @endif
    @else
        <p>Đường dẫn đã hết hạn hoặc cần đăng nhập.</p>
    @endif
    <div class="actions">
        @if ($home)
            <a class="main" href="{{ url($home) }}">Về trang của tôi</a>
        @endif
        @if ($user)
            <form method="post" action="{{ route('switch-account') }}">@csrf<input type="hidden" name="cong" value="{{ $panel }}"><button type="submit">Đăng xuất để đổi tài khoản</button></form>
        @else
            <a class="main" href="{{ url('/') }}">Đăng nhập</a>
        @endif
    </div>
</main>
</body>
</html>
