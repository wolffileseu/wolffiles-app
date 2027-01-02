{{-- Anhänge einer privaten Nachricht im Admin-Bereich. Jeder Download wird protokolliert. --}}
<ul style="display:grid;gap:8px;">
    @foreach($attachments as $file)
        @php($state = $file->state())
        <li style="border:1px solid #374151;border-radius:8px;padding:8px 12px;font-size:13px;overflow-wrap:anywhere;">
            <strong>{{ $file->original_filename ?: '#' . $file->id }}</strong> · {{ $file->sizeForHumans() }}
            @if($state === 'purged')
                · {{ __('site.message_expired_retention') }}
            @else
                · <span style="color:{{ ['clean' => '#22c55e', 'infected' => '#ef4444', 'waiting' => '#38bdf8'][$state] ?? '#f59e0b' }};">{{ __('messages.dm_file_' . $state) }}</span>
                @if($file->scan_result)({{ $file->scan_result }})@endif
                @if($canDownload && $state !== 'infected')
                    · <a href="{{ route('admin.pm-attachment', $file) }}" style="color:#f59e0b;text-decoration:underline;">{{ __('messages.dm_file_download') }}</a>
                @endif
            @endif
            <div style="opacity:.6;font-family:monospace;font-size:11px;">SHA-256 {{ $file->sha256 }}</div>
        </li>
    @endforeach
</ul>
