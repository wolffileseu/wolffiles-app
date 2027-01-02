<div class="flex items-center gap-2 mt-2">
    <div class="h-1.5 flex-1 rounded-full bg-gray-700 overflow-hidden" role="progressbar" aria-label="{{ $label }}" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ (int) $percent }}" aria-valuetext="{{ $text }}">
        <div class="h-full rounded-full bg-amber-500" style="width:{{ max(0, min(100, (float) $percent)) }}%"></div>
    </div>
    <span class="text-xs text-gray-400 tabular-nums whitespace-nowrap" aria-hidden="true">{{ $text }}</span>
</div>
