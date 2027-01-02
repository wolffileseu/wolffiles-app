{{-- Bilder und YouTube-Video einer Datei. Das Video lädt erst nach dem Klick, vorher geht nichts an YouTube. --}}
@php
    $videoFile = $file->videoFile();
    $youtube = \App\Models\File::youtubeIdFrom($videoFile?->youtube_id);
@endphp
<div class="mb-6">
    <div id="fileStage" class="relative w-full rounded-lg border border-gray-700 overflow-hidden bg-gray-800" style="aspect-ratio: 16/9;">
        @if($file->primary_image_url)
            <img src="{{ $file->primary_image_url }}" alt="{{ __('seo.shot_alt', ['name' => $file->display_title, 'n' => 1]) }}" class="w-full h-full" id="mainImage" width="1280" height="720" fetchpriority="high" style="aspect-ratio: 16/9;">
        @endif
        @if($youtube)
            <button type="button" id="playVideo" data-youtube="{{ $youtube }}"
                    class="absolute inset-0 w-full h-full flex items-center justify-center group"
                    style="background: rgba(0, 0, 0, 0.25);" aria-label="{{ __('messages.watch_video') }}: {{ $file->title }}">
                <span class="inline-flex items-center gap-3 px-6 py-3 rounded-full text-white font-semibold shadow-lg transition-transform group-hover:scale-105" style="background: #dc2626;">
                    <span aria-hidden="true">▶</span> {{ __('messages.watch_video') }}
                </span>
            </button>
        @endif
    </div>
    @if($youtube || $file->screenshots->count() > 1)
        <div class="flex space-x-2 mt-4 overflow-x-auto">
            @if($youtube)
                <button type="button" id="videoThumb" class="relative shrink-0 w-24 h-16 rounded overflow-hidden border-2 border-transparent hover:border-amber-400 bg-gray-700" aria-label="{{ __('messages.watch_video') }}">
                    @if($file->thumbnail_url)<img loading="lazy" src="{{ $file->thumbnail_url }}" alt="" class="w-full h-full object-cover" width="96" height="64">@endif
                    <span class="absolute inset-0 flex items-center justify-center text-white text-xl" style="background: rgba(185, 28, 28, 0.55);" aria-hidden="true">▶</span>
                </button>
            @endif
            @foreach($file->screenshots as $screenshot)
                <img src="{{ $screenshot->thumbnail_url }}" alt="{{ __('seo.shot_alt', ['name' => $file->title, 'n' => $loop->iteration]) }}" data-full="{{ $screenshot->url }}"
                     class="file-thumb shrink-0 w-24 h-16 object-cover rounded cursor-pointer border-2 border-transparent hover:border-amber-400" width="96" height="64" loading="lazy">
            @endforeach
        </div>
    @endif
    @if($youtube && ! $videoFile->is($file))
        <p class="mt-2 text-sm text-gray-300">{!! __('messages.video_from_version', ['title' => '<a href="'.e(route('files.show', $videoFile)).'" class="text-amber-400 hover:underline">'.e($videoFile->display_title).'</a>']) !!}</p>
    @endif
    @if($youtube)
        <p class="mt-2 text-xs text-gray-500">
            {{ __('messages.video_privacy') }}
            <a href="https://www.youtube.com/watch?v={{ $youtube }}" target="_blank" rel="noopener" class="text-amber-400 hover:underline">{{ __('messages.watch_on_youtube') }}</a>
        </p>
    @endif
</div>
<script>
    (function () {
        const stage = document.getElementById('fileStage'), play = document.getElementById('playVideo');
        const image = document.getElementById('mainImage');
        let frame = null;
        function start() {
            if (frame) return;
            frame = document.createElement('iframe');
            frame.src = 'https://www.youtube-nocookie.com/embed/' + play.dataset.youtube + '?autoplay=1&rel=0';
            frame.title = @js($file->title);
            frame.allow = 'autoplay; encrypted-media; picture-in-picture; fullscreen';
            frame.allowFullscreen = true;
            frame.referrerPolicy = 'strict-origin-when-cross-origin';
            frame.style.cssText = 'position:absolute;inset:0;width:100%;height:100%;border:0';
            stage.appendChild(frame);
            play.style.display = 'none';
        }
        if (play) {
            play.addEventListener('click', start);
            document.getElementById('videoThumb').addEventListener('click', start);
        }
        document.querySelectorAll('.file-thumb').forEach(function (thumb) {
            thumb.addEventListener('click', function () {
                if (frame) { frame.remove(); frame = null; }
                if (play) play.style.display = 'none';
                if (image) image.src = thumb.dataset.full;
            });
        });
    })();
</script>
