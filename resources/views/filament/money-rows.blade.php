{{-- Danh sách "tên, số tiền" gọn trên cả điện thoại. Dòng tổng in đậm. --}}
<div style="font-size: .875rem; line-height: 1.4">
    @foreach ($rows as [$name, $amount, $strong])
        <div style="display: flex; justify-content: space-between; gap: 1rem; padding: .5rem 0; border-top: 1px solid rgb(128 128 128 / .2); {{ $strong ? 'font-weight: 600' : '' }}">
            <span>{{ $name }}</span>
            <span style="white-space: nowrap; font-variant-numeric: tabular-nums">{{ $amount }}</span>
        </div>
    @endforeach
</div>
